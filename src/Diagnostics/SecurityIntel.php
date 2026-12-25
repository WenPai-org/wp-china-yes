<?php
/**
 * Zero-privacy site security & runtime self-check backed by WenPai Public Static APIs (文派数聚):
 *   1. `/eol/v1/`：PHP & WordPress runtime lifecycle + CISA KEV awareness
 *   2. `/wp-integrity/v1/`：WordPress core dual-hash (`sha256` / `sha256_squash`) file integrity check
 *   3. `/pkg-vuln/v1/`：2-hex SHA-256 k-Anonymity Composer dependency vulnerability check (zero site upload)
 *
 * Strictly non-blocking on page render: `cached_snapshot()` reads local transient only;
 * `run()` executes on explicit admin action and caches results for 12 hours.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates runtime EOL, WP core integrity, and k-Anonymity dependency advisories via static shards.
 */
final class SecurityIntel {

	public const SNAPSHOT_KEY        = 'wpcy_shuju_security_snapshot';
	private const SNAPSHOT_TTL       = 43200;
	private const MAX_PREFIX_FETCHES = 12;

	/**
	 * Static shard client.
	 *
	 * @var StaticApiClient
	 */
	private StaticApiClient $client;

	/**
	 * Runtime PHP version override (for tests).
	 *
	 * @var string
	 */
	private string $php_version;

	/**
	 * Runtime WordPress version override (for tests).
	 *
	 * @var string
	 */
	private string $wp_version;

	/**
	 * WordPress root directory override (for tests).
	 *
	 * @var string
	 */
	private string $abspath;

	/**
	 * Plugins directory override (for tests).
	 *
	 * @var string
	 */
	private string $plugins_dir;

	/**
	 * Constructor.
	 *
	 * @param StaticApiClient|null $client      Static API client.
	 * @param string|null          $php_version PHP version string.
	 * @param string|null          $wp_version  WordPress version string.
	 * @param string|null          $abspath     WordPress root path.
	 * @param string|null          $plugins_dir Plugins root directory.
	 */
	public function __construct(
		?StaticApiClient $client = null,
		?string $php_version = null,
		?string $wp_version = null,
		?string $abspath = null,
		?string $plugins_dir = null
	) {
		$this->client      = $client ?? new StaticApiClient();
		$this->php_version = $php_version ?? PHP_VERSION;
		$this->wp_version  = $wp_version ?? self::detect_wp_version();
		$this->abspath     = rtrim( $abspath ?? ( defined( 'ABSPATH' ) ? (string) ABSPATH : '' ), '/' );
		$this->plugins_dir = rtrim( $plugins_dir ?? ( defined( 'WP_PLUGIN_DIR' ) ? (string) WP_PLUGIN_DIR : '' ), '/' );
	}

	/**
	 * Read the latest cached security snapshot without performing any outbound HTTP calls.
	 *
	 * @return array{
	 *     checked_at: string,
	 *     source: string,
	 *     items: list<array{id: string, label: string, icon: string, value: string, pill: string, state: string, tip: string}>,
	 *     findings: list<array{category: string, target: string, summary: string}>
	 * }
	 */
	public static function cached_snapshot(): array {
		if ( function_exists( 'get_transient' ) ) {
			$raw = get_transient( self::SNAPSHOT_KEY );
			if ( is_array( $raw ) && isset( $raw['items'] ) && is_array( $raw['items'] ) ) {
				return $raw;
			}
		}
		return self::offline_baseline();
	}

	/**
	 * Return an honest zero-network baseline snapshot before the admin triggers a live check.
	 *
	 * @return array{
	 *     checked_at: string,
	 *     source: string,
	 *     items: list<array{id: string, label: string, icon: string, value: string, pill: string, state: string, tip: string}>,
	 *     findings: list<array{category: string, target: string, summary: string}>
	 * }
	 */
	public static function offline_baseline(): array {
		$php_cycle = self::major_minor( PHP_VERSION );
		$wp_ver    = self::detect_wp_version();
		$php_ok    = version_compare( $php_cycle, '8.1', '>=' );
		return array(
			'checked_at' => '',
			'source'     => 'offline_baseline',
			'items'      => array(
				array(
					'id'    => 'php_eol',
					'label' => __( 'PHP 运行时生命周期', 'wp-china-yes' ),
					'icon'  => 'server',
					'value' => 'PHP ' . PHP_VERSION,
					'pill'  => $php_ok ? __( '基线正常', 'wp-china-yes' ) : __( '建议升级', 'wp-china-yes' ),
					'state' => $php_ok ? 'ok' : 'warn',
					'tip'   => self::is_whitelabel()
						? __( '点击右上角「运行安全自检」，从公共安全数据索引核对最新官方支持周期与安全公告。', 'wp-china-yes' )
						: __( '点击右上角「运行安全自检」，从文派数聚 /eol/v1/ 核对最新官方支持周期与安全公告。', 'wp-china-yes' ),
				),
				array(
					'id'    => 'wp_eol',
					'label' => __( 'WordPress 核心版本', 'wp-china-yes' ),
					'icon'  => 'tools',
					'value' => '' !== $wp_ver ? 'WP ' . $wp_ver : __( '未知版本', 'wp-china-yes' ),
					'pill'  => __( '待检测', 'wp-china-yes' ),
					'state' => 'mute',
					'tip'   => __( '点击「运行安全自检」核对 WordPress 官方支持周期与已知在野利用漏洞（CISA KEV）。', 'wp-china-yes' ),
				),
				array(
					'id'    => 'wp_integrity',
					'label' => __( 'WordPress 核心文件完整性', 'wp-china-yes' ),
					'icon'  => 'shield-check',
					'value' => __( '尚未校验', 'wp-china-yes' ),
					'pill'  => __( '待检测', 'wp-china-yes' ),
					'state' => 'mute',
					'tip'   => self::is_whitelabel()
						? __( '通过公开双哈希校验树在本地核验核心文件是否被篡改。', 'wp-china-yes' )
						: __( '通过文派数聚 /wp-integrity/v1/ 双哈希校验树在本地核验核心文件是否被篡改。', 'wp-china-yes' ),
				),
				array(
					'id'    => 'pkg_vuln',
					'label' => __( '组件依赖供应链安全（OSV）', 'wp-china-yes' ),
					'icon'  => 'plug',
					'value' => __( '尚未比对', 'wp-china-yes' ),
					'pill'  => __( '待检测', 'wp-china-yes' ),
					'state' => 'mute',
					'tip'   => __( '本地计算组件名的 2 位 SHA-256 哈希前缀并拉取对应公开数据文件比对，绝不上传站点插件列表。', 'wp-china-yes' ),
				),
			),
			'findings'   => array(),
		);
	}

	/**
	 * Execute all three P0 checks against WenPai Public Static APIs and cache the snapshot.
	 *
	 * @param bool $force_refresh Bypass shard cache when true.
	 * @return array{
	 *     checked_at: string,
	 *     source: string,
	 *     items: list<array{id: string, label: string, icon: string, value: string, pill: string, state: string, tip: string}>,
	 *     findings: list<array{category: string, target: string, summary: string}>
	 * }
	 */
	public function run( bool $force_refresh = true ): array {
		$findings = array();
		$php_item = $this->check_eol_product( 'php', $this->php_version, __( 'PHP 运行时生命周期', 'wp-china-yes' ), 'server', '8.1', '8.3', $force_refresh );
		// phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- API product slug matches /eol/v1/products/wordpress.json.
		$wp_item    = $this->check_eol_product( 'wordpress', $this->wp_version, __( 'WordPress 核心版本', 'wp-china-yes' ), 'tools', '6.4', '6.7', $force_refresh );
		$int_res    = $this->check_wp_integrity( $force_refresh );
		$vuln_res   = $this->check_pkg_vuln( $force_refresh );
		$findings   = array_merge( $int_res['findings'], $vuln_res['findings'] );
		$checked_at = function_exists( 'current_time' ) ? (string) current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );

		$snapshot = array(
			'checked_at' => $checked_at,
			'source'     => 'wenpai_shuju',
			'items'      => array(
				$php_item,
				$wp_item,
				$int_res['item'],
				$vuln_res['item'],
			),
			'findings'   => $findings,
		);

		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::SNAPSHOT_KEY, $snapshot, self::SNAPSHOT_TTL );
		}
		return $snapshot;
	}

	/**
	 * Evaluate PHP or WordPress against `/eol/v1/products/<slug>.json`.
	 *
	 * @param string $product          Product slug (`php` or `wordpress`).
	 * @param string $current_version  Installed runtime version.
	 * @param string $label            Row label.
	 * @param string $icon             Icon key.
	 * @param string $fallback_min     Offline fallback minimum supported cycle.
	 * @param string $fallback_rec     Offline fallback recommended cycle.
	 * @param bool   $force_refresh    Force shard refresh.
	 * @return array{id: string, label: string, icon: string, value: string, pill: string, state: string, tip: string}
	 */
	private function check_eol_product(
		string $product,
		string $current_version,
		string $label,
		string $icon,
		string $fallback_min,
		string $fallback_rec,
		bool $force_refresh
	): array {
		$id     = 'php' === $product ? 'php_eol' : 'wp_eol';
		$prefix = 'php' === $product ? 'PHP ' : 'WP ';
		$cycle  = self::major_minor( $current_version );
		$shard  = $this->client->get_shard( 'eol', 'products/' . $product . '.json', $force_refresh );

		$min_cycle = $fallback_min;
		$rec_cycle = $fallback_rec;
		$kev_count = 0;
		$online    = is_array( $shard );
		if ( is_array( $shard ) ) {
			$policy = isset( $shard['wenpai_policy'] ) && is_array( $shard['wenpai_policy'] ) ? $shard['wenpai_policy'] : array();
			if ( ! empty( $policy['minimum_supported_cycle'] ) && is_string( $policy['minimum_supported_cycle'] ) ) {
				$min_cycle = $policy['minimum_supported_cycle'];
			}
			if ( ! empty( $policy['recommended_cycle'] ) && is_string( $policy['recommended_cycle'] ) ) {
				$rec_cycle = $policy['recommended_cycle'];
			}
			$kev_count = isset( $shard['cisa_kev_count'] ) ? (int) $shard['cisa_kev_count'] : 0;
		}

		if ( '' === $cycle ) {
			return array(
				'id'    => $id,
				'label' => $label,
				'icon'  => $icon,
				'value' => __( '未知版本', 'wp-china-yes' ),
				'pill'  => __( '无法识别', 'wp-china-yes' ),
				'state' => 'mute',
				'tip'   => __( '未能读取当前版本号。', 'wp-china-yes' ),
			);
		}

		if ( version_compare( $cycle, $min_cycle, '<' ) ) {
			$state = 'bad';
			$pill  = __( '已停止支持', 'wp-china-yes' );
			$tip   = sprintf(
				/* translators: 1: current cycle, 2: minimum supported cycle, 3: recommended cycle */
				__( '当前版本 %1$s 低于安全支持底线 %2$s，请尽快升级至 %3$s 及以上版本。', 'wp-china-yes' ),
				$prefix . $current_version,
				$min_cycle,
				$rec_cycle
			);
		} elseif ( version_compare( $cycle, $rec_cycle, '<' ) ) {
			$state = 'warn';
			$pill  = __( '建议升级', 'wp-china-yes' );
			$tip   = self::is_whitelabel()
				? sprintf(
					/* translators: 1: current version, 2: recommended cycle */
					__( '当前版本 %1$s 仍在支持期内，建议择机升级至推荐版本 %2$s 以获得更优性能与安全补丁。', 'wp-china-yes' ),
					$prefix . $current_version,
					$rec_cycle
				)
				: sprintf(
					/* translators: 1: current version, 2: recommended cycle */
					__( '当前版本 %1$s 仍在支持期内，建议择机升级至文派推荐版本 %2$s 以获得更优性能与安全补丁。', 'wp-china-yes' ),
					$prefix . $current_version,
					$rec_cycle
				);
		} else {
			$state = 'ok';
			$pill  = __( '安全支持中', 'wp-china-yes' );
			if ( $online ) {
				$tip = self::is_whitelabel()
					? sprintf(
						/* translators: 1: recommended cycle, 2: CISA KEV tracked count */
						__( '符合安全支持基线（推荐 %1$s+）；已收录该生态 %2$d 条 CISA KEV 历史在野利用记录。', 'wp-china-yes' ),
						$rec_cycle,
						$kev_count
					)
					: sprintf(
						/* translators: 1: recommended cycle, 2: CISA KEV tracked count */
						__( '符合文派安全支持基线（推荐 %1$s+）；文派数聚已收录该生态 %2$d 条 CISA KEV 历史在野利用记录。', 'wp-china-yes' ),
						$rec_cycle,
						$kev_count
					);
			} else {
				$tip = sprintf(
					/* translators: %s: recommended cycle */
					__( '当前离线按内置基线评估（推荐 %s+），网络恢复后可再次检测获取最新安全公告。', 'wp-china-yes' ),
					$rec_cycle
				);
			}
		}

		return array(
			'id'    => $id,
			'label' => $label,
			'icon'  => $icon,
			'value' => $prefix . $current_version,
			'pill'  => $pill,
			'state' => $state,
			'tip'   => $tip,
		);
	}

	/**
	 * Verify WordPress core files on disk against `/wp-integrity/v1/`.
	 *
	 * @param bool $force_refresh Force shard refresh.
	 * @return array{item: array{id: string, label: string, icon: string, value: string, pill: string, state: string, tip: string}, findings: list<array{category: string, target: string, summary: string}>}
	 */
	private function check_wp_integrity( bool $force_refresh ): array {
		$findings = array();
		$index    = $this->client->get_shard( 'wp-integrity', 'index.json', $force_refresh );
		if ( ! is_array( $index ) ) {
			return array(
				'item'     => array(
					'id'    => 'wp_integrity',
					'label' => __( 'WordPress 核心文件完整性', 'wp-china-yes' ),
					'icon'  => 'shield-check',
					'value' => __( '离线暂不可用', 'wp-china-yes' ),
					'pill'  => __( '连接失败', 'wp-china-yes' ),
					'state' => 'mute',
					'tip'   => self::is_whitelabel()
						? __( '未能拉取公开校验树索引，请检查服务器出站连通性后重试。', 'wp-china-yes' )
						: __( '未能从文派数聚拉取校验树索引，请检查服务器出站连通性后重试。', 'wp-china-yes' ),
				),
				'findings' => $findings,
			);
		}

		$core_versions = isset( $index['core_versions'] ) && is_array( $index['core_versions'] ) ? $index['core_versions'] : array();
		if ( '' === $this->wp_version || ! in_array( $this->wp_version, $core_versions, true ) ) {
			$listed = implode( '、', array_slice( array_map( 'strval', $core_versions ), 0, 5 ) );
			return array(
				'item'     => array(
					'id'    => 'wp_integrity',
					'label' => __( 'WordPress 核心文件完整性', 'wp-china-yes' ),
					'icon'  => 'shield-check',
					'value' => sprintf( /* translators: %s: WP version */ __( 'WP %s 等待基线同步', 'wp-china-yes' ), $this->wp_version ),
					'pill'  => __( '同步中', 'wp-china-yes' ),
					'state' => 'mute',
					'tip'   => '' !== $listed
						? sprintf( /* translators: %s: indexed WP versions */ __( '当前校验树已覆盖 %s；新版本校验基线同步完成后将自动启用核验。', 'wp-china-yes' ), $listed )
						: __( '当前核心版本尚未进入静态校验树。', 'wp-china-yes' ),
				),
				'findings' => $findings,
			);
		}

		$tree  = $this->client->get_shard( 'wp-integrity', 'core/' . $this->wp_version . '.json', $force_refresh );
		$files = ( is_array( $tree ) && isset( $tree['files'] ) && is_array( $tree['files'] ) ) ? $tree['files'] : array();
		if ( array() === $files || '' === $this->abspath || ! is_dir( $this->abspath ) ) {
			return array(
				'item'     => array(
					'id'    => 'wp_integrity',
					'label' => __( 'WordPress 核心文件完整性', 'wp-china-yes' ),
					'icon'  => 'shield-check',
					'value' => __( '校验树为空', 'wp-china-yes' ),
					'pill'  => __( '暂未收录', 'wp-china-yes' ),
					'state' => 'mute',
					'tip'   => __( '未能读取该版本的核心文件哈希清单。', 'wp-china-yes' ),
				),
				'findings' => $findings,
			);
		}

		$checked  = 0;
		$modified = 0;
		foreach ( $files as $rel_path => $hashes ) {
			if ( ! is_string( $rel_path ) || ! is_array( $hashes ) || false !== strpos( $rel_path, '..' ) ) {
				continue;
			}
			$full = $this->abspath . '/' . ltrim( $rel_path, '/' );
			if ( ! is_file( $full ) || ! is_readable( $full ) ) {
				continue;
			}
			++$checked;
			$expected_raw    = isset( $hashes['sha256'] ) && is_string( $hashes['sha256'] ) ? strtolower( $hashes['sha256'] ) : '';
			$expected_squash = isset( $hashes['sha256_squash'] ) && is_string( $hashes['sha256_squash'] ) ? strtolower( $hashes['sha256_squash'] ) : '';
			$actual_raw      = hash_file( 'sha256', $full );
			if ( false === $actual_raw ) {
				continue;
			}
			if ( '' !== $expected_raw && hash_equals( $expected_raw, $actual_raw ) ) {
				continue;
			}
			if ( '' !== $expected_squash ) {
				$raw_bytes = file_get_contents( $full ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local WP core file hash verification.
				if ( is_string( $raw_bytes ) ) {
					$squashed = hash( 'sha256', str_replace( "\r\n", "\n", $raw_bytes ) );
					if ( hash_equals( $expected_squash, $squashed ) ) {
						continue;
					}
				}
			}
			++$modified;
			if ( count( $findings ) < 20 ) {
				$findings[] = array(
					'category' => 'wp_integrity',
					'target'   => $rel_path,
					'summary'  => __( '文件内容与官方核心哈希不一致，请核对是否被手动修改或异常篡改。', 'wp-china-yes' ),
				);
			}
		}

		if ( $modified > 0 ) {
			return array(
				'item'     => array(
					'id'    => 'wp_integrity',
					'label' => __( 'WordPress 核心文件完整性', 'wp-china-yes' ),
					'icon'  => 'shield-check',
					'value' => sprintf( /* translators: 1: modified count, 2: checked count */ __( '发现 %1$d 处差异（共核验 %2$d 个文件）', 'wp-china-yes' ), $modified, $checked ),
					'pill'  => __( '发现差异', 'wp-china-yes' ),
					'state' => 'bad',
					'tip'   => __( '请展开下方异常明细逐一核对，或通过仪表盘「更新」重新安装 WordPress 核心文件。', 'wp-china-yes' ),
				),
				'findings' => $findings,
			);
		}

		return array(
			'item'     => array(
				'id'    => 'wp_integrity',
				'label' => __( 'WordPress 核心文件完整性', 'wp-china-yes' ),
				'icon'  => 'shield-check',
				'value' => sprintf( /* translators: %d: verified core file count */ __( '已核验 %d 个核心文件', 'wp-china-yes' ), $checked ),
				'pill'  => __( '完整无篡改', 'wp-china-yes' ),
				'state' => 'ok',
				'tip'   => __( '本地核心文件 SHA-256（含换行符归一化双哈希）与官方发布树完全一致。', 'wp-china-yes' ),
			),
			'findings' => $findings,
		);
	}

	/**
	 * Perform zero-privacy 2-hex SHA-256 k-Anonymity Composer dependency vulnerability lookup.
	 *
	 * @param bool $force_refresh Force shard refresh.
	 * @return array{item: array{id: string, label: string, icon: string, value: string, pill: string, state: string, tip: string}, findings: list<array{category: string, target: string, summary: string}>}
	 */
	private function check_pkg_vuln( bool $force_refresh ): array {
		$findings = array();
		$packages = $this->discover_composer_packages();
		if ( array() === $packages ) {
			return array(
				'item'     => array(
					'id'    => 'pkg_vuln',
					'label' => __( '组件依赖供应链安全（OSV）', 'wp-china-yes' ),
					'icon'  => 'plug',
					'value' => __( '未发现第三方 Composer 依赖', 'wp-china-yes' ),
					'pill'  => __( '无需比对', 'wp-china-yes' ),
					'state' => 'ok',
					'tip'   => __( '已扫描插件目录中的 vendor/composer/installed.json，未检出外部 Composer 依赖包。', 'wp-china-yes' ),
				),
				'findings' => $findings,
			);
		}

		$index = $this->client->get_shard( 'pkg-vuln', 'index.json', $force_refresh );
		if ( ! is_array( $index ) ) {
			return array(
				'item'     => array(
					'id'    => 'pkg_vuln',
					'label' => __( '组件依赖供应链安全（OSV）', 'wp-china-yes' ),
					'icon'  => 'plug',
					'value' => sprintf( /* translators: %d: discovered package count */ __( '本地发现 %d 个依赖（离线）', 'wp-china-yes' ), count( $packages ) ),
					'pill'  => __( '连接失败', 'wp-china-yes' ),
					'state' => 'mute',
					'tip'   => self::is_whitelabel()
						? __( '未能拉取公开漏洞数据索引，请检查出站连接后重试。', 'wp-china-yes' )
						: __( '未能拉取文派数聚 /pkg-vuln/v1/ 数据索引，请检查出站连接后重试。', 'wp-china-yes' ),
				),
				'findings' => $findings,
			);
		}

		$active_prefixes = isset( $index['active_prefixes'] ) && is_array( $index['active_prefixes'] )
			? array_flip( array_map( 'strval', $index['active_prefixes'] ) )
			: array();

		$by_prefix = array();
		foreach ( $packages as $pkg ) {
			$hash = hash( 'sha256', $pkg['name'] );
			$pfx  = substr( $hash, 0, 2 );
			if ( ! isset( $active_prefixes[ $pfx ] ) ) {
				continue;
			}
			$by_prefix[ $pfx ][] = array(
				'hash'    => $hash,
				'name'    => $pkg['name'],
				'version' => $pkg['version'],
				'plugin'  => $pkg['plugin'],
			);
		}

		$fetched = 0;
		foreach ( $by_prefix as $pfx => $candidates ) {
			if ( $fetched >= self::MAX_PREFIX_FETCHES ) {
				break;
			}
			++$fetched;
			$shard   = $this->client->get_shard( 'pkg-vuln', 'prefixes/' . $pfx . '.json', $force_refresh );
			$pkg_map = ( is_array( $shard ) && isset( $shard['packages'] ) && is_array( $shard['packages'] ) ) ? $shard['packages'] : array();
			foreach ( $candidates as $cand ) {
				if ( ! isset( $pkg_map[ $cand['hash'] ]['advisories'] ) || ! is_array( $pkg_map[ $cand['hash'] ]['advisories'] ) ) {
					continue;
				}
				foreach ( $pkg_map[ $cand['hash'] ]['advisories'] as $adv ) {
					if ( ! is_array( $adv ) || ! self::advisory_affects_version( $adv, $cand['version'] ) ) {
						continue;
					}
					$adv_id     = ! empty( $adv['cve'] ) ? (string) $adv['cve'] : (string) ( $adv['id'] ?? 'OSV' );
					$title      = (string) ( $adv['title'] ?? '' );
					$findings[] = array(
						'category' => 'pkg_vuln',
						'target'   => $cand['plugin'] . ' · ' . $cand['name'] . '@' . $cand['version'],
						'summary'  => trim( $adv_id . ( '' !== $title ? '：' . $title : '' ) ),
					);
				}
			}
		}

		if ( array() !== $findings ) {
			return array(
				'item'     => array(
					'id'    => 'pkg_vuln',
					'label' => __( '组件依赖供应链安全（OSV）', 'wp-china-yes' ),
					'icon'  => 'plug',
					'value' => sprintf( /* translators: 1: vuln count, 2: checked package count */ __( '命中 %1$d 条安全通告（已比对 %2$d 个依赖）', 'wp-china-yes' ), count( $findings ), count( $packages ) ),
					'pill'  => __( '存在风险', 'wp-china-yes' ),
					'state' => 'bad',
					'tip'   => __( '已通过 2 位哈希前缀离线比对，请展开下方明细更新对应插件或依赖组件。', 'wp-china-yes' ),
				),
				'findings' => $findings,
			);
		}

		return array(
			'item'     => array(
				'id'    => 'pkg_vuln',
				'label' => __( '组件依赖供应链安全（OSV）', 'wp-china-yes' ),
				'icon'  => 'plug',
				'value' => sprintf( /* translators: %d: checked package count */ __( '已离线比对 %d 个依赖组件', 'wp-china-yes' ), count( $packages ) ),
				'pill'  => __( '未发现漏洞', 'wp-china-yes' ),
				'state' => 'ok',
				'tip'   => __( '仅通过 2 位 SHA-256 前缀拉取公开数据文件并在本地比对，站点插件清单未离开本机。', 'wp-china-yes' ),
			),
			'findings' => $findings,
		);
	}

	/**
	 * Discover Composer runtime packages from plugin `vendor/composer/installed.json` files.
	 *
	 * @return list<array{name: string, version: string, plugin: string}>
	 */
	private function discover_composer_packages(): array {
		if ( '' === $this->plugins_dir || ! is_dir( $this->plugins_dir ) ) {
			return array();
		}
		$dirs = glob( $this->plugins_dir . '/*/vendor/composer/installed.json' );
		if ( ! is_array( $dirs ) ) {
			return array();
		}
		$seen = array();
		$out  = array();
		foreach ( array_slice( $dirs, 0, 32 ) as $json_file ) {
			$raw = file_get_contents( $json_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin vendor metadata read.
			if ( ! is_string( $raw ) ) {
				continue;
			}
			$doc = json_decode( $raw, true );
			if ( ! is_array( $doc ) ) {
				continue;
			}
			$list      = isset( $doc['packages'] ) && is_array( $doc['packages'] ) ? $doc['packages'] : $doc;
			$dev_names = array();
			if ( isset( $doc['dev-package-names'] ) && is_array( $doc['dev-package-names'] ) ) {
				foreach ( $doc['dev-package-names'] as $dev_name ) {
					if ( is_string( $dev_name ) && '' !== $dev_name ) {
						$dev_names[ strtolower( trim( $dev_name ) ) ] = true;
					}
				}
			}
			$plugin = basename( dirname( $json_file, 3 ) );
			foreach ( $list as $pkg ) {
				if ( ! is_array( $pkg ) || empty( $pkg['name'] ) || empty( $pkg['version'] ) ) {
					continue;
				}
				$name = strtolower( trim( (string) $pkg['name'] ) );
				$ver  = ltrim( trim( (string) $pkg['version'] ), 'vV' );
				if ( '' === $name || '' === $ver || false === strpos( $name, '/' ) || isset( $dev_names[ $name ] ) ) {
					continue;
				}
				$dedupe = $plugin . ':' . $name . '@' . $ver;
				if ( isset( $seen[ $dedupe ] ) ) {
					continue;
				}
				$seen[ $dedupe ] = true;
				$out[]           = array(
					'name'    => $name,
					'version' => $ver,
					'plugin'  => $plugin,
				);
			}
		}
		return $out;
	}

	/**
	 * Evaluate whether a FriendsOfPHP advisory branches list matches an installed semver string.
	 *
	 * @param array<string, mixed> $advisory Advisory payload.
	 * @param string               $version  Installed version (without leading `v`).
	 */
	public static function advisory_affects_version( array $advisory, string $version ): bool {
		if ( ! preg_match( '/^\d+(?:\.\d+){1,3}/', $version, $m ) ) {
			return false;
		}
		$clean_ver = $m[0];
		$branches  = isset( $advisory['branches'] ) && is_array( $advisory['branches'] ) ? $advisory['branches'] : array();
		foreach ( $branches as $branch ) {
			if ( ! is_array( $branch ) || empty( $branch['versions'] ) || ! is_array( $branch['versions'] ) ) {
				continue;
			}
			$all_match = true;
			foreach ( $branch['versions'] as $constraint ) {
				if ( ! is_string( $constraint ) ) {
					continue;
				}
				foreach ( explode( ',', $constraint ) as $part ) {
					$part = trim( $part );
					if ( '' === $part ) {
						continue;
					}
					if ( preg_match( '/^(<=|>=|<|>|=)?\s*v?(\d+(?:\.\d+){0,3})/', $part, $cm ) ) {
						$op  = '' !== $cm[1] ? $cm[1] : '=';
						$tgt = $cm[2];
						if ( ! version_compare( $clean_ver, $tgt, $op ) ) {
							$all_match = false;
							break 2;
						}
					} else {
						$all_match = false;
						break 2;
					}
				}
			}
			if ( $all_match ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Extract `major.minor` cycle string from a full version string.
	 *
	 * @param string $version Version string.
	 */
	private static function major_minor( string $version ): string {
		if ( preg_match( '/^(\d+\.\d+)/', trim( $version ), $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Detect current WordPress version safely.
	 */
	private static function detect_wp_version(): string {
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) && '' !== $GLOBALS['wp_version'] ) {
			return $GLOBALS['wp_version'];
		}
		if ( function_exists( 'get_bloginfo' ) ) {
			$ver = (string) get_bloginfo( 'version' );
			if ( '' !== $ver && 0 !== strpos( $ver, 'http' ) ) {
				return $ver;
			}
		}
		return '';
	}

	/**
	 * Whether active white-label mode should neutralize WenPai brand mentions in audit descriptions.
	 */
	private static function is_whitelabel(): bool {
		$settings = function_exists( 'get_option' ) ? ( new Repository() )->all() : array();
		$wl       = WhiteLabel::resolve( $settings );
		return ! empty( $wl['enabled'] );
	}
}
