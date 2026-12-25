<?php
/**
 * Multi-channel Cloud Compliance state manager, read-only request headers,
 * and optional integrity verification for WPCY.COM (wp-china-yes).
 *
 * Strictly respects GNU GPLv3+ code freedom (never obfuscates code, breaks frontend,
 * or locks wp-admin) while presenting clear, consistent compliance payloads across
 * Admin UI, REST API, WP-CLI, and WordPress Abilities when upstream WenPai free cloud
 * services report domain-unbinding, grace warning, or suspension.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical compliance payloads, upstream response ingestion, headers, and integrity checks.
 */
final class CloudCompliance {

	public const STATE_OPTION             = 'wpcy_cloud_compliance_state';
	public const CODE_DOMAIN_UNBOUND      = 'WPCY_OEM_DOMAIN_UNBOUND';
	public const CODE_GRACE_WARNING       = 'WPCY_OEM_GRACE_WARNING';
	public const CODE_CLOUD_SUSPENDED     = 'WPCY_UNLICENSED_OEM_CLOUD_SUSPENDED';
	public const INTEGRITY_FILE           = 'wpcy-integrity.json';
	public const INTEGRITY_SCHEMA_VERSION = 1;

	/**
	 * Core licensing, white-label, compliance, and bootstrap PHP files covered by
	 * `wpcy-integrity.json`. Shared verbatim with `scripts/generate-integrity-manifest.php`.
	 *
	 * @var list<string>
	 */
	public const COVERED_FILES = array(
		'src/Admin/AgencyMode.php',
		'src/Admin/Views/LicensesView.php',
		'src/Admin/Views/WhiteLabelView.php',
		'src/Admin/WhiteLabel.php',
		'src/Apps/CachedEntitlements.php',
		'src/Apps/EntitlementsClient.php',
		'src/Apps/ExhaustedEntitlements.php',
		'src/Apps/ManifestVerifier.php',
		'src/Cli/IntegrityCommand.php',
		'src/Core/CloudCompliance.php',
		'src/Core/EcoServices.php',
		'src/Core/InstallRegistration.php',
		'src/Core/Plugin.php',
		'src/Core/SelfUpdater.php',
		'src/Services/Entitlements/Client.php',
		'src/Services/Entitlements/Degrade.php',
		'src/Services/Entitlements/EntitlementsCacheTrait.php',
		'src/Services/Entitlements/EntitlementsModule.php',
		'src/Services/SiteBinding/ChallengeClient.php',
		'src/Services/SiteBinding/CredentialStore.php',
		'src/Services/SiteBinding/ProvisioningClient.php',
		'src/Services/SiteBinding/ProvisioningHttpTrait.php',
		'src/Services/SiteBinding/ServiceProvisioningModule.php',
		'src/Services/SiteBinding/SiteBindingHelpersTrait.php',
		'src/Services/SiteBinding/SiteBindingModule.php',
		'wp-china-yes.php',
	);

	public const KNOWN_CODES = array(
		self::CODE_DOMAIN_UNBOUND,
		self::CODE_GRACE_WARNING,
		self::CODE_CLOUD_SUSPENDED,
	);

	/**
	 * Resolve the site's read-only brand state (`default`, `oem_signed`, `oem_cache_cold`, or `oem_unsigned`).
	 *
	 * Avoids false-positive `oem_unsigned` reports when white-label is disabled (even if draft fields remain saved)
	 * or when a bound site's entitlement transients are cold and pending refresh.
	 *
	 * @param array<string, mixed> $settings Effective settings snapshot.
	 */
	public static function brand_state( array $settings = array() ): string {
		$raw = isset( $settings['admin']['whitelabel'] ) && is_array( $settings['admin']['whitelabel'] )
			? $settings['admin']['whitelabel']
			: array();

		$wl       = WhiteLabel::resolve( $settings );
		$wants_wl = ! empty( $raw['enabled'] ) || ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) );

		if ( $wl['enabled'] && $wl['entitled'] ) {
			return 'oem_signed';
		}
		if ( $wants_wl && ! $wl['entitled'] ) {
			if ( self::is_entitlement_cache_cold_for_bound_site() ) {
				return 'oem_cache_cold';
			}
			return 'oem_unsigned';
		}
		return 'default';
	}

	/**
	 * Whether this site is bound to WenPai Cloud and both fresh and stale entitlement transients are absent.
	 */
	private static function is_entitlement_cache_cold_for_bound_site(): bool {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'get_transient' ) ) {
			return false;
		}
		$identity = get_option( Schema::SITE_IDENTITY, array() );
		$bound    = is_array( $identity )
			&& isset( $identity['binding'] )
			&& is_array( $identity['binding'] )
			&& 'bound' === (string) ( $identity['binding']['status'] ?? '' );
		if ( ! $bound ) {
			return false;
		}
		$fresh = get_transient( EntitlementsModule::TRANSIENT_FRESH );
		$stale = get_transient( EntitlementsModule::TRANSIENT_STALE );
		return false === $fresh && false === $stale;
	}

	/**
	 * Build read-only compliance headers attached to WPCY's own WenPai API requests.
	 *
	 * Zero PII. Skipped completely in offline mode or recovery mode.
	 *
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return array<string, string>
	 */
	public static function request_headers( ?array $settings = null ): array {
		if ( EcoServices::is_offline_mode() ) {
			return array();
		}

		$effective = is_array( $settings ) ? $settings : self::read_settings_safe();
		if ( ! empty( $effective['recovery_mode'] ) ) {
			return array();
		}

		$uuid = self::read_site_uuid();
		if ( '' === $uuid ) {
			return array();
		}

		$headers = array(
			'X-WPCY-Site-UUID'   => $uuid,
			'X-WPCY-Brand-State' => self::brand_state( $effective ),
		);

		$build_sig = self::read_build_signature();
		if ( '' !== $build_sig ) {
			$headers['X-WPCY-Build-Sig'] = $build_sig;
		}

		return $headers;
	}

	/**
	 * Build the canonical structured compliance payload shared across UI, REST, CLI, and Abilities.
	 *
	 * @param string               $code         One of `KNOWN_CODES`.
	 * @param array<string, mixed> $server_extra Optional metadata from upstream JSON body.
	 * @return array<string, mixed>|null
	 */
	public static function payload_for_code( string $code, array $server_extra = array() ): ?array {
		$code = strtoupper( trim( $code ) );
		if ( ! in_array( $code, self::KNOWN_CODES, true ) ) {
			return null;
		}

		$detected_at = isset( $server_extra['detected_at'] ) && is_string( $server_extra['detected_at'] ) && '' !== $server_extra['detected_at']
			? $server_extra['detected_at']
			: gmdate( 'Y-m-d\TH:i:s\Z' );
		$grace_until = isset( $server_extra['grace_ends_at'] ) && is_string( $server_extra['grace_ends_at'] )
			? sanitize_text_field( $server_extra['grace_ends_at'] )
			: '';

		if ( self::CODE_DOMAIN_UNBOUND === $code ) {
			return array(
				'code'               => self::CODE_DOMAIN_UNBOUND,
				'status'             => 200,
				'severity'           => 'info',
				'title'              => function_exists( '__' )
					? __( '检测到授权域名变更，请前往授权台换绑或增购席位', 'wp-china-yes' )
					: '检测到授权域名变更，请前往授权台换绑或增购席位',
				'message'            => function_exists( '__' )
					? __( '当前站点核心文件完整，属于整站迁移或模板复制产生的域名变更。请前往文派授权台重新绑定当前域名或为新站点增加授权席位。', 'wp-china-yes' )
					: '当前站点核心文件完整，属于整站迁移或模板复制产生的域名变更。请前往文派授权台重新绑定当前域名或为新站点增加授权席位。',
				'resolution_options' => array(
					array(
						'action' => 'rebind_domain',
						'label'  => function_exists( '__' )
							? __( '前往授权台换绑域名或增购席位', 'wp-china-yes' )
							: '前往授权台换绑域名或增购席位',
						'url'    => 'https://wpcy.com/go/oem',
					),
					array(
						'action' => 'restore_official_build',
						'label'  => function_exists( '__' )
							? __( '切回默认官方品牌署名继续使用免费云服务', 'wp-china-yes' )
							: '切回默认官方品牌署名继续使用免费云服务',
						'url'    => 'https://wpcy.com/download',
					),
				),
				'agent_guidance'     => 'Official plugin files are intact; only the site domain changed (e.g., template clone or staging migration). Guide the site owner to rebind the domain or add an OEM seat.',
				'detected_at'        => $detected_at,
			);
		}

		if ( self::CODE_GRACE_WARNING === $code ) {
			$msg = function_exists( '__' )
				? __( '云端检测到当前站点在未持有有效商业白标（OEM）授权时偏离了官方署名或授权校验。当前处于 7 天宽限预警期，请运行完整性自检、恢复官方原版或补购 OEM 授权，以免到期后暂停免费云端加速与 API 服务。', 'wp-china-yes' )
				: '云端检测到当前站点在未持有有效商业白标（OEM）授权时偏离了官方署名或授权校验。当前处于 7 天宽限预警期，请运行完整性自检、恢复官方原版或补购 OEM 授权，以免到期后暂停免费云端加速与 API 服务。';
			return array(
				'code'               => self::CODE_GRACE_WARNING,
				'status'             => 200,
				'severity'           => 'warn',
				'title'              => function_exists( '__' )
					? __( '云端合规 7 天预警：请核查插件文件完整性或授权状态', 'wp-china-yes' )
					: '云端合规 7 天预警：请核查插件文件完整性或授权状态',
				'message'            => $msg,
				'grace_ends_at'      => $grace_until,
				'resolution_options' => self::three_official_options(),
				'agent_guidance'     => 'A 7-day compliance grace warning is active. Do not bypass license checks or spoof headers. Ask the owner to run `wp wpcy integrity check`, restore the official build, or purchase an OEM/self-hosted license.',
				'detected_at'        => $detected_at,
			);
		}

		return array(
			'code'               => self::CODE_CLOUD_SUSPENDED,
			'status'             => 403,
			'severity'           => 'bad',
			'title'              => function_exists( '__' )
				? __( '本站文派免费公共云端 API 服务已暂停', 'wp-china-yes' )
				: '本站文派免费公共云端 API 服务已暂停',
			'message'            => function_exists( '__' )
				? __( '当前站点在未持有商业白标（OEM）授权的情况下修改了品牌署名或白标授权校验。依据 GNU GPLv3+ 协议您可自由修改代码，但文派免费公共云端加速与 API 服务仅面向保留官方署名的免费站点或商业授权客户提供，本站免费云端 API 已暂停。恢复原版或补购授权后可自动恢复。', 'wp-china-yes' )
				: '当前站点在未持有商业白标（OEM）授权的情况下修改了品牌署名或白标授权校验。依据 GNU GPLv3+ 协议您可自由修改代码，但文派免费公共云端加速与 API 服务仅面向保留官方署名的免费站点或商业授权客户提供，本站免费云端 API 已暂停。恢复原版或补购授权后可自动恢复。',
			'resolution_options' => self::three_official_options(),
			'agent_guidance'     => 'Server-side cloud access is suspended for unlicensed white-label modification. Do not attempt to bypass server checks or spoof headers. Present the three official resolution options above to the site owner.',
			'detected_at'        => $detected_at,
		);
	}

	/**
	 * Parse an upstream `updates.wenpai.net` or `license.wenpai.net` HTTP response,
	 * updating or clearing `wpcy_cloud_compliance_state` automatically.
	 *
	 * @param mixed $response Raw `wp_remote_*` response array or WP_Error.
	 * @return array<string, mixed>|null Active compliance payload, or null when clean/recovered.
	 */
	public static function ingest_response( $response ): ?array {
		if ( ! is_array( $response ) ) {
			return null;
		}

		$status_code = self::extract_status_code( $response );
		$raw_body    = self::extract_body( $response );
		$decoded     = '' !== trim( $raw_body ) ? json_decode( $raw_body, true ) : null;
		$code        = is_array( $decoded ) ? self::extract_compliance_code( $decoded ) : '';

		if ( '' !== $code ) {
			$extra = array();
			if ( is_array( $decoded ) && isset( $decoded['grace_ends_at'] ) && is_string( $decoded['grace_ends_at'] ) ) {
				$extra['grace_ends_at'] = $decoded['grace_ends_at'];
			} elseif ( is_array( $decoded ) && isset( $decoded['compliance']['grace_ends_at'] ) && is_string( $decoded['compliance']['grace_ends_at'] ) ) {
				$extra['grace_ends_at'] = $decoded['compliance']['grace_ends_at'];
			}
			$payload = self::payload_for_code( $code, $extra );
			if ( null !== $payload ) {
				self::save_state( $payload );
				return $payload;
			}
		}

		// A valid 2xx JSON response without any compliance code confirms recovery and clears stale state.
		if ( $status_code >= 200 && $status_code < 300 && is_array( $decoded ) ) {
			self::clear_state();
		}

		return null;
	}

	/**
	 * Read currently cached cloud compliance state, or null when clean.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function current_state(): ?array {
		if ( ! function_exists( 'get_option' ) ) {
			return null;
		}
		$raw = get_option( self::STATE_OPTION, null );
		if ( ! is_array( $raw ) || empty( $raw['code'] ) || ! is_string( $raw['code'] ) ) {
			return null;
		}
		if ( ! in_array( $raw['code'], self::KNOWN_CODES, true ) ) {
			return null;
		}
		return $raw;
	}

	/**
	 * Persist a structured compliance state payload (autoload=false).
	 *
	 * @param array<string, mixed> $payload Normalized payload from `payload_for_code()`.
	 */
	public static function save_state( array $payload ): void {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::STATE_OPTION, $payload, false );
		}
	}

	/**
	 * Clear cached compliance state (called automatically on valid recovery response).
	 */
	public static function clear_state(): void {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::STATE_OPTION );
		} elseif ( function_exists( 'update_option' ) ) {
			update_option( self::STATE_OPTION, array(), false );
		}
	}

	/**
	 * Verify core plugin files against optional `wpcy-integrity.json` when present.
	 *
	 * Reports clean `dev_checkout` status when running from a source checkout without
	 * a release manifest.
	 *
	 * @param string|null $plugin_root Optional plugin directory path override (for tests).
	 * @return array{
	 *     status: string,
	 *     clean: bool,
	 *     manifest_present: bool,
	 *     checked_files: int,
	 *     mismatches: list<string>,
	 *     missing: list<string>,
	 *     message: string
	 * }
	 */
	public static function check_integrity( ?string $plugin_root = null ): array {
		$root          = null !== $plugin_root
			? rtrim( $plugin_root, '/\\' )
			: ( defined( 'CHINA_YES_PLUGIN_PATH' ) ? rtrim( (string) CHINA_YES_PLUGIN_PATH, '/\\' ) : dirname( __DIR__, 2 ) );
		$manifest_path = $root . '/' . self::INTEGRITY_FILE;

		if ( ! is_readable( $manifest_path ) ) {
			return array(
				'status'           => 'dev_checkout',
				'clean'            => true,
				'manifest_present' => false,
				'checked_files'    => 0,
				'mismatches'       => array(),
				'missing'          => array(),
				'message'          => function_exists( '__' )
					? __( '当前运行在开发源码目录，未附带发布包完整性清单，核心检查正常通过。', 'wp-china-yes' )
					: '当前运行在开发源码目录，未附带发布包完整性清单，核心检查正常通过。',
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading local plugin integrity manifest.
		$raw     = file_get_contents( $manifest_path );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		$files   = is_array( $decoded ) && isset( $decoded['files'] ) && is_array( $decoded['files'] )
			? $decoded['files']
			: array();

		$checked          = 0;
		$mismatches       = array();
		$missing          = array();
		$normalized_files = array();

		foreach ( $files as $rel_path => $expected_hash ) {
			if ( ! is_string( $rel_path ) || ! is_string( $expected_hash ) ) {
				continue;
			}
			$rel = ltrim( str_replace( '\\', '/', $rel_path ), '/' );
			if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
				continue;
			}
			$expected_norm            = strtolower( trim( $expected_hash ) );
			$normalized_files[ $rel ] = $expected_norm;
			++$checked;
			$abs = $root . '/' . $rel;
			if ( ! is_readable( $abs ) ) {
				$missing[] = $rel;
				continue;
			}
			$actual = hash_file( 'sha256', $abs );
			if ( ! is_string( $actual ) || ! hash_equals( $expected_norm, strtolower( $actual ) ) ) {
				$mismatches[] = $rel;
			}
		}

		if ( is_array( $decoded ) && isset( $decoded['schema_version'] ) ) {
			$declared_sig = isset( $decoded['build_sig'] ) && is_string( $decoded['build_sig'] )
				? strtolower( trim( $decoded['build_sig'] ) )
				: '';
			$expected_sig = self::compute_build_sig( $normalized_files );
			if ( '' === $declared_sig || ! hash_equals( $expected_sig, $declared_sig ) ) {
				$mismatches[] = self::INTEGRITY_FILE;
			}
		}

		$is_clean = array() === $mismatches && array() === $missing;

		return array(
			'status'           => $is_clean ? 'ok' : 'modified',
			'clean'            => $is_clean,
			'manifest_present' => true,
			'checked_files'    => $checked,
			'mismatches'       => $mismatches,
			'missing'          => $missing,
			'message'          => $is_clean
				? ( function_exists( '__' )
					? sprintf( /* translators: %d: verified file count */ __( '完整性校验通过，已核验 %d 个核心文件。', 'wp-china-yes' ), $checked )
					: sprintf( '完整性校验通过，已核验 %d 个核心文件。', $checked ) )
				: ( function_exists( '__' )
					? sprintf(
						/* translators: 1: modified file count, 2: missing file count */
						__( '检测到 %1$d 个核心文件与官方发布包存在差异，%2$d 个文件缺失。', 'wp-china-yes' ),
						count( $mismatches ),
						count( $missing )
					)
					: sprintf( '检测到 %1$d 个核心文件与官方发布包存在差异，%2$d 个文件缺失。', count( $mismatches ), count( $missing ) ) ),
		);
	}

	/**
	 * Three official resolution options shared across grace warning and suspension payloads.
	 *
	 * @return list<array{action: string, label: string, url: string}>
	 */
	private static function three_official_options(): array {
		return array(
			array(
				'action' => 'restore_official_build',
				'label'  => function_exists( '__' )
					? __( '恢复官方原版插件以重新启用免费云服务', 'wp-china-yes' )
					: '恢复官方原版插件以重新启用免费云服务',
				'url'    => 'https://wpcy.com/download',
			),
			array(
				'action' => 'purchase_oem_license',
				'label'  => function_exists( '__' )
					? __( '订购建站机构 OEM 商业白标授权（合规换标并恢复全套云服务）', 'wp-china-yes' )
					: '订购建站机构 OEM 商业白标授权（合规换标并恢复全套云服务）',
				'url'    => 'https://wpcy.com/go/oem',
			),
			array(
				'action' => 'purchase_self_hosted',
				'label'  => function_exists( '__' )
					? __( '采购企业自托管方案，自行搭建私有更新源与各项云端 API 服务器', 'wp-china-yes' )
					: '采购企业自托管方案，自行搭建私有更新源与各项云端 API 服务器',
				'url'    => 'https://wpcy.com/go/self-hosted',
			),
		);
	}

	/**
	 * Extract a known compliance error code from a decoded upstream JSON response.
	 *
	 * @param array<string, mixed> $decoded Decoded response body.
	 */
	private static function extract_compliance_code( array $decoded ): string {
		$candidates = array();
		if ( isset( $decoded['code'] ) && is_string( $decoded['code'] ) ) {
			$candidates[] = $decoded['code'];
		}
		if ( isset( $decoded['error']['code'] ) && is_string( $decoded['error']['code'] ) ) {
			$candidates[] = $decoded['error']['code'];
		}
		if ( isset( $decoded['compliance']['code'] ) && is_string( $decoded['compliance']['code'] ) ) {
			$candidates[] = $decoded['compliance']['code'];
		}
		foreach ( $candidates as $cand ) {
			$norm = strtoupper( trim( $cand ) );
			if ( in_array( $norm, self::KNOWN_CODES, true ) ) {
				return $norm;
			}
		}
		return '';
	}

	/**
	 * Compute deterministic SHA-256 build signature over sorted `rel-path:sha256\n` lines.
	 *
	 * @param array<int|string, mixed> $files Relative path to SHA-256 hex digest map.
	 * @return string 64-character lowercase SHA-256 hex digest.
	 */
	public static function compute_build_sig( array $files ): string {
		$normalized = array();
		foreach ( $files as $rel_path => $digest ) {
			if ( ! is_string( $rel_path ) || ! is_string( $digest ) ) {
				continue;
			}
			$rel = ltrim( str_replace( '\\', '/', $rel_path ), '/' );
			if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
				continue;
			}
			$normalized[ $rel ] = strtolower( trim( $digest ) );
		}
		ksort( $normalized, SORT_STRING );

		$canonical = '';
		foreach ( $normalized as $rel => $digest ) {
			$canonical .= $rel . ':' . $digest . "\n";
		}

		return hash( 'sha256', $canonical );
	}

	/**
	 * Build deterministic canonical JSON string for optional Ed25519 manifest signing.
	 *
	 * @param array<string, mixed> $manifest Manifest array (any `signature` key is excluded).
	 * @return string Canonical JSON payload.
	 */
	public static function canonical_manifest_payload( array $manifest ): string {
		unset( $manifest['signature'] );
		$sorted = self::sort_manifest_recursive( $manifest );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- deterministic canonical JSON for build manifest signing outside WP runtime.
		$encoded = json_encode( $sorted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * Read optional build signature from local `wpcy-integrity.json` if present.
	 *
	 * @param string|null $plugin_root Optional plugin directory path override (for tests).
	 */
	public static function read_build_sig( ?string $plugin_root = null ): string {
		$root = null !== $plugin_root
			? rtrim( $plugin_root, '/\\' )
			: ( defined( 'CHINA_YES_PLUGIN_PATH' ) ? rtrim( (string) CHINA_YES_PLUGIN_PATH, '/\\' ) : dirname( __DIR__, 2 ) );
		$path = $root . '/' . self::INTEGRITY_FILE;
		if ( ! is_readable( $path ) ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading local plugin build signature.
		$raw     = file_get_contents( $path );
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( is_array( $decoded ) && isset( $decoded['build_sig'] ) && is_string( $decoded['build_sig'] ) ) {
			return trim( $decoded['build_sig'] );
		}
		return '';
	}

	/**
	 * Read optional build signature from local `wpcy-integrity.json` if present.
	 */
	private static function read_build_signature(): string {
		return self::read_build_sig();
	}

	/**
	 * Recursively sort associative array keys for deterministic manifest canonicalization.
	 *
	 * @param array<int|string, mixed> $data Input array.
	 * @return array<int|string, mixed>
	 */
	private static function sort_manifest_recursive( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = self::sort_manifest_recursive( $value );
			}
		}
		if ( array() !== $data && array_keys( $data ) !== range( 0, count( $data ) - 1 ) ) {
			ksort( $data, SORT_STRING );
		}
		return $data;
	}

	/**
	 * Read effective settings without throwing.
	 *
	 * @return array<string, mixed>
	 */
	private static function read_settings_safe(): array {
		if ( ! class_exists( Repository::class ) || ! function_exists( 'get_option' ) ) {
			return array();
		}
		try {
			return ( new Repository() )->all();
		} catch ( \Throwable $e ) {
			unset( $e );
			return array();
		}
	}

	/**
	 * Read persisted site UUID without mutating options when absent.
	 */
	private static function read_site_uuid(): string {
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		$identity = get_option( 'wpcy_site_identity', array() );
		if ( is_array( $identity ) && ! empty( $identity['site_uuid'] ) && is_string( $identity['site_uuid'] ) ) {
			return trim( $identity['site_uuid'] );
		}
		$record = get_option( InstallRegistration::RECORD_OPTION, array() );
		if ( is_array( $record ) && ! empty( $record['site_uuid'] ) && is_string( $record['site_uuid'] ) ) {
			return trim( $record['site_uuid'] );
		}
		return '';
	}

	/**
	 * Extract HTTP status code from a WordPress HTTP response array.
	 *
	 * @param array<string, mixed> $response Response array.
	 */
	private static function extract_status_code( array $response ): int {
		if ( function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return (int) wp_remote_retrieve_response_code( $response );
		}
		if ( isset( $response['response']['code'] ) && is_numeric( $response['response']['code'] ) ) {
			return (int) $response['response']['code'];
		}
		return 0;
	}

	/**
	 * Extract response body string from a WordPress HTTP response array.
	 *
	 * @param array<string, mixed> $response Response array.
	 */
	private static function extract_body( array $response ): string {
		if ( function_exists( 'wp_remote_retrieve_body' ) ) {
			return (string) wp_remote_retrieve_body( $response );
		}
		if ( isset( $response['body'] ) && is_string( $response['body'] ) ) {
			return $response['body'];
		}
		return '';
	}
}
