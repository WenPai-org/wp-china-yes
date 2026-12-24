<?php
/**
 * Diagnose, Help, and Conflict/Synergy row renderers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\MaintenanceModule;
use WenPai\ChinaYes\Admin\ManifestStatusCard;
use WenPai\ChinaYes\Admin\NoticeControl\PromoRules;
use WenPai\ChinaYes\Admin\ProbeSnapshot;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Diagnostics\HealthAudit;
use WenPai\ChinaYes\Diagnostics\OnlineToolLinks;
use WenPai\ChinaYes\Diagnostics\SecurityIntel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Diagnose screen (`?page=wpcy-diagnose`), Help screen, and conflict/synergy rows.
 */
final class DiagnoseView {

	/**
	 * Built-in Help screen (`?page=wpcy&view=help`).
	 *
	 * @param array<string, mixed> $links    External links.
	 * @param array<string, mixed> $settings Optional settings snapshot.
	 * @param string               $version  Optional plugin version string.
	 */
	public static function render_help( array $links, array $settings = array(), string $version = '4.0.0' ): void {
		$support_url   = ! empty( $links['help'] ) ? (string) $links['help'] : 'https://wpcy.com/go/support';
		$doc_url       = ! empty( $links['docs'] ) ? (string) $links['docs'] : 'https://wpcy.com/document';
		$wl            = WhiteLabel::resolve( $settings );
		$conn          = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror        = KitUi::conn_mirror( $conn );
		$scope         = KitUi::conn_scope( $settings, $conn );
		$avatar        = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
		$profile_label = KitUi::profile_label( (string) ( $settings['profile'] ?? 'domestic' ) );

		$wp_ver = '未知';
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) && '' !== $GLOBALS['wp_version'] ) {
			$wp_ver = $GLOBALS['wp_version'];
		} elseif ( function_exists( 'get_bloginfo' ) ) {
			$candidate_ver = (string) get_bloginfo( 'version' );
			if ( '' !== $candidate_ver && 0 !== strpos( $candidate_ver, 'http' ) ) {
				$wp_ver = $candidate_ver;
			}
		}

		$channel_parts = array(
			'off' === $mirror ? __( 'WP.org 直连', 'wp-china-yes' ) : __( 'WP.org 镜像', 'wp-china-yes' ),
			'off' === $scope ? __( 'adminCDN 未开启', 'wp-china-yes' ) : 'adminCDN',
			'off' === $avatar ? __( 'Cravatar 未开启', 'wp-china-yes' ) : 'Cravatar',
		);
		$channels_text = implode( ' · ', $channel_parts );
		$env_runtime   = sprintf( 'WP %s / PHP %s', $wp_ver, PHP_VERSION );
		$diag_items    = array(
			array(
				'label' => __( '当前版本', 'wp-china-yes' ),
				'value' => $version,
			),
			array(
				'label' => 'WordPress / PHP',
				'value' => $env_runtime,
			),
			array(
				'label' => __( '站点场景', 'wp-china-yes' ),
				'value' => $profile_label,
			),
			array(
				'label' => __( '核心通道', 'wp-china-yes' ),
				'value' => $channels_text,
			),
		);
		$copy_lines    = array(
			'Plugin: WPCY ' . $version,
			'Runtime: ' . $env_runtime,
			'Profile: ' . $profile_label,
			'Channels: ' . $channels_text,
		);
		$raw_entries   = class_exists( '\Wenpai_Admin_UI', false )
			? \Wenpai_Admin_UI::site_diagnostics_collect()
			: array();
		$companions    = array();
		foreach ( $raw_entries as $entry ) {
			if ( 'wp-china-yes' === $entry['slug'] || 'wpcy' === $entry['slug'] ) {
				continue;
			}
			$companions[] = $entry;
			$diag_items[] = array(
				'label' => $entry['label'],
				'value' => '' !== $entry['summary']
					? ( '' !== $entry['version'] ? sprintf( '%s · %s', $entry['version'], $entry['summary'] ) : $entry['summary'] )
					: $entry['version'],
			);
			$copy_lines[] = sprintf(
				'%s: %s%s',
				$entry['plugin_name'],
				$entry['version'],
				'' !== $entry['summary'] ? ' (' . $entry['summary'] . ')' : ''
			);
		}
		$copy_text = implode( "\n", $copy_lines );
		$diag_meta = count( $companions ) > 0
			? sprintf(
				/* translators: 1: WPCY version, 2: PHP version, 3: companion WenPai plugin count */
				__( 'WPCY %1$s · PHP %2$s · 含 %3$d 款文派插件', 'wp-china-yes' ),
				$version,
				PHP_VERSION,
				count( $companions )
			)
			: sprintf( 'WPCY %s · PHP %s', $version, PHP_VERSION );

		\Wenpai_Admin_Shell::page_head(
			__( '帮助与支持', 'wp-china-yes' ),
			'',
			\Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '打开诊断', 'wp-china-yes' ),
					'href'    => KitUi::page_url( 'wpcy-diagnose' ),
					'variant' => 'secondary',
				)
			)
		);

		\Wenpai_Admin_UI::help_page(
			array(
				'slug'        => 'wp-china-yes',
				'whitelabel'  => ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] ),
				'quick_links' => array(
					array(
						'icon'  => 'settings',
						'title' => __( '基础设置', 'wp-china-yes' ),
						'desc'  => __( '站点场景与核心加速通道配置', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-connect' ),
					),
					array(
						'icon'  => 'tools',
						'title' => __( '诊断与体检', 'wp-china-yes' ),
						'desc'  => __( '国内化评分与双向连通性测速', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-diagnose' ),
					),
					array(
						'icon'     => 'external',
						'title'    => __( '使用文档', 'wp-china-yes' ),
						'desc'     => __( '查阅配置说明与常见问题解答', 'wp-china-yes' ),
						'href'     => $doc_url,
						'target'   => '_blank',
						'official' => true,
					),
				),
				'groups'      => array(
					array(
						'title' => __( '站点场景与自动回退', 'wp-china-yes' ),
						'icon'  => 'cloud',
						'desc'  => __( '如何按服务器与访客位置选择场景，以及镜像异常时的保护机制。', 'wp-china-yes' ),
						'open'  => true,
						'steps' => array(
							array(
								'title' => __( '国内站、跨境站与混合站该如何选择？', 'wp-china-yes' ),
								'body'  => __( '服务器和主要访客都在中国大陆时选「国内站」，前后台均走国内高速节点；面向海外买家的外贸或出海站点选「跨境站」，前台保持原始海外连接以确保支付与物流顺畅，仅加速国内运营团队使用的后台；国内外访客兼顾的站点选「混合站」，可按需在高级线路里分别设定。', 'wp-china-yes' ),
							),
							array(
								'title' => __( '国内镜像临时波动时会阻碍插件或系统更新吗？', 'wp-china-yes' ),
								'body'  => __( '不会。文派叶子内置连通性健康巡检，一旦检测到镜像响应超时或异常，会自动将下载请求回退至 WordPress.org 官方源，并在概览页运行记录中留存说明。', 'wp-china-yes' ),
							),
						),
					),
					array(
						'title' => __( '「功能」与「服务」的分工', 'wp-china-yes' ),
						'icon'  => 'sparkle',
						'desc'  => __( '文派叶子内置能力与文派生态独立插件如何协同工作。', 'wp-china-yes' ),
						'open'  => false,
						'steps' => array(
							array(
								'title' => __( '「功能」与「服务」两个页面有什么区别？', 'wp-china-yes' ),
								'body'  => __( '「功能」汇聚文派叶子自身携带的本地治理模块（前后台语言分离、后台减噪、资讯与公告源、外链治理与全套白标）；「服务」负责管理云端加速通道，并与文派智储、文派心思、文派素格、文派头像、文派字库等独立插件联动。', 'wp-china-yes' ),
							),
							array(
								'title' => __( '安装独立插件后会与文派叶子的基础加速冲突吗？', 'wp-china-yes' ),
								'body'  => __( '不会。文派叶子提供底层网络通道与连通性检测，启用对应独立插件后，「服务」页会自动将其置顶显示为「已接管」，由独立插件接手细粒度业务配置。', 'wp-china-yes' ),
							),
						),
					),
					array(
						'title' => __( '全套白标与交付锁定', 'wp-china-yes' ),
						'icon'  => 'settings',
						'desc'  => __( '如何为客户站点统一替换品牌名称并锁定后台配置。', 'wp-china-yes' ),
						'open'  => false,
						'steps' => array(
							array(
								'title' => __( '全套白标会修改插件源码或影响后续升级吗？', 'wp-china-yes' ),
								'body'  => __( '不会。全套白标通过统一的显示接口替换全站文派系列插件的品牌名、帮助链接、文档链接与插件列表署名，插件目录名与在线更新通道保持完好；交付客户站时还可在 wp-config.php 中定义 WPCY_WHITELABEL 常量固定配置。', 'wp-china-yes' ),
							),
						),
					),
				),
				'links'       => array(
					array(
						'label'    => __( '技术支持↗', 'wp-china-yes' ),
						'href'     => $support_url,
						'new_tab'  => true,
						'official' => true,
					),
				),
				'diagnostics' => array(
					'title'     => __( '环境与支持信息', 'wp-china-yes' ),
					'meta'      => $diag_meta,
					'items'     => $diag_items,
					'copy_text' => $copy_text,
					'note'      => __( '提交支持工单时可复制附带，不含站点密钥。', 'wp-china-yes' ),
				),
			)
		);
	}

	/**
	 * Diagnose screen (`?page=wpcy-diagnose`), split into focused sub-sections via `subnav()`.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are network-locked.
	 */
	public static function render( array $settings, bool $locked = false ): void {
		$recovery = ! empty( $settings['recovery_mode'] );
		$probes   = array();
		if ( function_exists( 'get_transient' ) ) {
			$raw_probes = get_transient( Checker::STORE_KEY );
			if ( is_array( $raw_probes ) ) {
				$probes = $raw_probes;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only section routing.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : 'audit';
		if ( ! in_array( $section, array( 'audit', 'network', 'security', 'env', 'tools' ), true ) ) {
			$section = 'audit';
		}

		$scan                 = ConflictDetector::scan();
		$conflict_count       = count( $scan['conflicts'] );
		$sec_snapshot         = SecurityIntel::cached_snapshot();
		$security_alert_count = count( $sec_snapshot['findings'] );
		$head_cta             = '';
		if ( 'network' === $section ) {
			$head_cta = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '开始检测', 'wp-china-yes' ),
					'variant' => 'primary',
					'attrs'   => array( 'data-wpcy-action' => 'diagnose' ),
				)
			);
		} elseif ( 'security' === $section ) {
			$head_cta = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '运行安全自检', 'wp-china-yes' ),
					'variant' => 'primary',
					'attrs'   => array( 'data-wpcy-action' => 'security-scan' ),
				)
			);
		}

		\Wenpai_Admin_Shell::page_head(
			__( '诊断', 'wp-china-yes' ),
			'',
			$head_cta
		);

		\Wenpai_Admin_UI::subnav(
			array(
				'label'   => __( '诊断分区', 'wp-china-yes' ),
				'current' => $section,
				'items'   => array(
					array(
						'id'    => 'audit',
						'label' => __( '体检与修复', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'audit' ) ),
					),
					array(
						'id'    => 'network',
						'label' => __( '连通性测速', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'network' ) ),
					),
					array(
						'id'    => 'security',
						'label' => __( '安全自检', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'security' ) ),
						'badge' => $security_alert_count > 0 ? $security_alert_count : 0,
					),
					array(
						'id'    => 'env',
						'label' => __( '组件与冲突', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'env' ) ),
						'badge' => $conflict_count > 0 ? $conflict_count : 0,
					),
					array(
						'id'    => 'tools',
						'label' => __( '常用工具', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'tools' ) ),
					),
				),
			)
		);

		echo '<div class="wenpai-stack" data-wpcy-screen="diagnose" data-wpcy-diagnose-section="' . esc_attr( $section ) . '">';
		AgentViewHelpers::render_compliance_banner();
		AgentViewHelpers::render_minimal_mode_bar( $settings );
		AgentViewHelpers::render_agent_lock_banner( $settings );
		$effective_locked = $locked || UiMode::is_soft_locked( $settings );

		if ( 'audit' === $section ) {
			self::render_audit_section( $settings, $probes, $effective_locked, $recovery );
		} elseif ( 'network' === $section ) {
			self::render_network_section();
		} elseif ( 'security' === $section ) {
			self::render_security_section( $settings, $sec_snapshot );
		} elseif ( 'tools' === $section ) {
			self::render_tools_section( $settings, $effective_locked );
		} else {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '组件互联与冲突检测', 'wp-china-yes' ),
					'tile'  => false,
					'attrs' => array( 'data-wpcy-conflict-card' => '1' ),
				)
			);
			self::render_conflict_and_synergy_rows( $scan );
			\Wenpai_Admin_UI::card_close();
		}

		echo '</div>';
	}

	/**
	 * Render the Audit & Recovery sub-section (`section=audit`).
	 *
	 * @param array<string, mixed>             $settings Settings snapshot.
	 * @param array<int, array<string, mixed>> $probes   Cached probe snapshot.
	 * @param bool                             $locked   Whether settings are network-locked.
	 * @param bool                             $recovery Whether recovery mode is active.
	 */
	private static function render_audit_section( array $settings, array $probes, bool $locked, bool $recovery ): void {
		$wl          = WhiteLabel::resolve( $settings );
		$hide_brand  = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );
		$audit       = HealthAudit::evaluate( $settings, $probes );
		$audit_score = $audit['score'];
		$audit_tone  = $audit['status'];
		$fix_count   = $audit['fixable_count'];
		$score_pill  = sprintf(
			/* translators: %d: numeric score out of 100 */
			__( '%d 分', 'wp-china-yes' ),
			$audit_score
		);

		$audit_head_actions  = '<div class="wenpai-row wenpai-row--tight">';
		$audit_head_actions .= \Wenpai_Admin_UI::pill_html(
			array(
				'text'  => $score_pill,
				'state' => $audit_tone,
				'attrs' => array( 'data-wpcy-audit-score' => '1' ),
			)
		);
		if ( ! $locked ) {
			$audit_head_actions .= \Wenpai_Admin_UI::button_html(
				array(
					'label'    => $fix_count > 0
						? sprintf( /* translators: %d: fixable count */ __( '一键修复（%d 项）', 'wp-china-yes' ), $fix_count )
						: __( '已全部优化', 'wp-china-yes' ),
					'type'     => 'button',
					'variant'  => $fix_count > 0 ? 'primary' : 'secondary',
					'size'     => 'sm',
					'disabled' => 0 === $fix_count,
					'attrs'    => array( 'data-wpcy-audit-fix' => '1' ),
				)
			);
		}
		$audit_head_actions .= '</div>';

		\Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '国内化体检与一键修复', 'wp-china-yes' ),
				'tile'              => false,
				'head_control_html' => $audit_head_actions,
				'attrs'             => array(
					'id'                   => 'wpcy-audit',
					'data-wpcy-audit-card' => '1',
				),
			)
		);
		foreach ( $audit['items'] as $item ) {
			$row_control = '';
			if ( 'wporg' === $item['id'] && ! $hide_brand ) {
				$row_control = \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '接口测试', 'wp-china-yes' ),
						'href'    => OnlineToolLinks::wpcy_checker_url( 'wporg' ),
						'target'  => '_blank',
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				);
			} elseif ( 'public_assets' === $item['id'] && ! $hide_brand ) {
				$row_control = \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '资源体检', 'wp-china-yes' ),
						'href'    => OnlineToolLinks::link_auditor_url( null, 'public_assets' ),
						'target'  => '_blank',
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				);
			} elseif ( 'avatar' === $item['id'] && ! $hide_brand ) {
				$row_control = \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '头像体检', 'wp-china-yes' ),
						'href'    => OnlineToolLinks::cravatar_site_audit_url(),
						'target'  => '_blank',
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				);
			} elseif ( 'conflicts' === $item['id'] ) {
				if ( 'ok' !== $item['status'] ) {
					$conflict_btns = array();
					if ( function_exists( 'admin_url' ) ) {
						$conflict_btns[] = \Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '查看冲突', 'wp-china-yes' ),
								'href'    => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'env' ) ),
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						);
					}
					if ( ! $hide_brand ) {
						$conflict_btns[] = \Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '速度体检', 'wp-china-yes' ),
								'href'    => OnlineToolLinks::modiqi_tool_url( 'wp-speed-fonts', 'conflicts' ),
								'target'  => '_blank',
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						);
					}
					$row_control = implode( ' ', $conflict_btns );
				} elseif ( ! $hide_brand ) {
					$row_control = \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '速度体检', 'wp-china-yes' ),
							'href'    => OnlineToolLinks::modiqi_tool_url( 'wp-speed-fonts', 'conflicts' ),
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
				}
			} elseif ( 'probes' === $item['id'] && ! $hide_brand ) {
				$row_control = \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '节点测试', 'wp-china-yes' ),
						'href'    => OnlineToolLinks::wpcy_checker_url( 'probes' ),
						'target'  => '_blank',
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				);
			}
			$is_item_ok = 'ok' === $item['status'];
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => $item['icon'],
					'title'        => $item['label'],
					'desc'         => $is_item_ok ? '' : $item['detail'],
					'tip'          => $is_item_ok ? $item['detail'] : '',
					'pill'         => array(
						'text'  => $item['pill'],
						'state' => $item['status'],
					),
					'control_html' => $row_control,
					'attrs'        => array( 'data-wpcy-audit-item' => $item['id'] ),
				)
			);
		}
		if ( ! empty( $audit['slow_resource_ruleset'] ) ) {
			$sr = $audit['slow_resource_ruleset'];
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => (string) ( $sr['icon'] ?? 'link' ),
					'title'        => (string) ( $sr['label'] ?? '' ),
					'tip'          => (string) ( $sr['detail'] ?? '' ),
					'pill'         => array(
						'text'  => (string) ( $sr['pill'] ?? '' ),
						'state' => (string) ( $sr['status'] ?? 'mute' ),
					),
					'control_html' => ! $hide_brand
						? \Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '外链体检', 'wp-china-yes' ),
								'href'    => (string) ( $sr['auditor_url'] ?? '' ),
								'target'  => '_blank',
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						)
						: '',
					'attrs'        => array( 'data-wpcy-audit-item' => 'slow_resource_ruleset' ),
				)
			);
		}
		if ( ! empty( $audit['smtp'] ) ) {
			$smtp      = $audit['smtp'];
			$smtp_warn = 'warn' === (string) ( $smtp['severity'] ?? '' );
			$smtp_ctl  = ! $hide_brand
				? \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '发信检测', 'wp-china-yes' ),
						'href'    => OnlineToolLinks::email_domain_checker_url(),
						'target'  => '_blank',
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				)
				: '';
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => (string) ( $smtp['icon'] ?? 'inbox' ),
					'title'        => (string) ( $smtp['label'] ?? '' ),
					'desc'         => $smtp_warn ? (string) ( $smtp['detail'] ?? '' ) : '',
					'tip'          => $smtp_warn ? '' : (string) ( $smtp['detail'] ?? '' ),
					'pill'         => array(
						'text'  => (string) ( $smtp['pill'] ?? '' ),
						'state' => (string) ( $smtp['status'] ?? 'mute' ),
					),
					'control_html' => $smtp_ctl,
					'attrs'        => array( 'data-wpcy-audit-item' => 'smtp' ),
				)
			);
		}
		$ad_detected = PromoRules::detect_active_ad_plugins();
		$hide_promo  = ! isset( $settings['admin']['hide_promo'] ) || (bool) $settings['admin']['hide_promo'];
		if ( $ad_detected['plugin_count'] >= 1 ) {
			if ( ! $hide_promo ) {
				$ad_ctl = $locked
					? ''
					: \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '一键开启去广告', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'secondary',
							'size'    => 'sm',
							'attrs'   => array( 'data-wpcy-enable-hide-promo' => '1' ),
						)
					);
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'shield-check',
						'title'        => __( '第三方插件后台去广告', 'wp-china-yes' ),
						'desc'         => PromoRules::advisory_message( $ad_detected ),
						'pill'         => array(
							'text'  => __( '建议开启', 'wp-china-yes' ),
							'state' => 'warn',
						),
						'control_html' => $ad_ctl,
						'attrs'        => array( 'data-wpcy-audit-item' => 'promo_adblock' ),
					)
				);
			} else {
				\Wenpai_Admin_UI::row(
					array(
						'icon'  => 'shield-check',
						'title' => __( '第三方插件后台去广告', 'wp-china-yes' ),
						'tip'   => PromoRules::matched_summary_message( $ad_detected ),
						'pill'  => array(
							'text'  => sprintf(
								/* translators: %d: matched promo rule count */
								__( '已匹配 %d 条', 'wp-china-yes' ),
								$ad_detected['rule_count']
							),
							'state' => 'ok',
						),
						'attrs' => array( 'data-wpcy-audit-item' => 'promo_adblock' ),
					)
				);
			}
		}
		self::render_site_advisory_audit_rows( $hide_brand );
		WorkspaceSection::render_diagnose_row( $settings );
		\Wenpai_Admin_UI::card_foot(
			array(
				'meta'    => $fix_count > 0
					? sprintf( /* translators: %d: count of auto-fixable items */ __( '发现 %d 项可自动优化的国内化配置，一键修复不影响第三方插件。', 'wp-china-yes' ), $fix_count )
					: __( '国内化核心配置已就绪，修复动作始终可逆。', 'wp-china-yes' ),
				'attrs'   => array( 'data-wpcy-audit-summary' => '1' ),
				'actions' => array(
					array(
						'label'   => __( '重新体检', 'wp-china-yes' ),
						'type'    => 'button',
						'variant' => 'ghost',
						'attrs'   => array( 'data-wpcy-audit-refresh' => '1' ),
					),
				),
			)
		);
		\Wenpai_Admin_UI::card_close();

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '安全恢复模式', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'tools',
				'state'        => $recovery ? 'warn' : '',
				'title'        => $recovery ? __( '恢复正常加速', 'wp-china-yes' ) : __( '临时暂停全部加速规则', 'wp-china-yes' ),
				'desc'         => $recovery ? __( '当前处于安全恢复模式，所有加速规则已暂停。', 'wp-china-yes' ) : '',
				'tip'          => $recovery
					? __( '退出恢复模式并重新应用已保存的镜像与加速设置。', 'wp-china-yes' )
					: __( '切回 WordPress 默认直连以排查冲突，原有配置完整保留。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => $recovery ? __( '恢复正常运行', 'wp-china-yes' ) : __( '进入恢复模式', 'wp-china-yes' ),
						'variant' => $recovery ? 'secondary' : 'danger',
						'size'    => 'sm',
						'attrs'   => $recovery
							? array( 'data-wpcy-action' => 'recovery-off' )
							: array(
								'data-wpcy-action'    => 'recovery-on',
								'data-wenpai-confirm' => __( '确认暂停全部镜像与静态资源加速并切回默认直连吗？原有设置不会丢失。', 'wp-china-yes' ),
							),
					)
				),
			)
		);
		\Wenpai_Admin_UI::card_close();

		AgentViewHelpers::render_diagnose_agent_tools( $locked );
	}

	/**
	 * Render 3 real local-status advisory diagnostic rows inside `#wpcy-audit`
	 * (HTTPS & security headers, search visibility & Sitemap, AI crawlers & llms.txt).
	 *
	 * @param bool $hide_brand Whether OEM white-label `hide_links` suppresses external tool buttons.
	 */
	private static function render_site_advisory_audit_rows( bool $hide_brand ): void {
		$is_https = ( function_exists( 'is_ssl' ) && is_ssl() )
			|| 0 === stripos( (string) ( function_exists( 'home_url' ) ? home_url( '/' ) : '' ), 'https://' );

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'shield-check',
				'title'        => __( 'HTTPS 与安全响应头', 'wp-china-yes' ),
				'tip'          => __( '核查站点 HTTPS 加密状态，并可在线检测 HSTS、CSP 与 X-Frame-Options 等 HTTP 安全响应头。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => $is_https ? __( '已启用 HTTPS', 'wp-china-yes' ) : __( '建议启用 HTTPS', 'wp-china-yes' ),
					'state' => $is_https ? 'ok' : 'warn',
				),
				'control_html' => ! $hide_brand
					? \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '安全头体检', 'wp-china-yes' ),
							'href'    => OnlineToolLinks::modiqi_tool_url( 'http-security', 'http_security' ),
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					)
					: '',
				'attrs'        => array( 'data-wpcy-audit-item' => 'https_security' ),
			)
		);

		$blog_public = '0' !== (string) ( function_exists( 'get_option' ) ? get_option( 'blog_public', '1' ) : '1' );

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'search',
				'title'        => __( '搜索引擎收录与 Sitemap', 'wp-china-yes' ),
				'tip'          => __( '检测 WordPress「对搜索引擎的可见性」开关状态，并可核验 wp-sitemap.xml 站点地图索引。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => $blog_public ? __( '允许收录', 'wp-china-yes' ) : __( '已禁止索引', 'wp-china-yes' ),
					'state' => $blog_public ? 'ok' : 'warn',
				),
				'control_html' => ! $hide_brand
					? \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '收录体检', 'wp-china-yes' ),
							'href'    => OnlineToolLinks::modiqi_tool_url( 'sitemap', 'sitemap' ),
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					)
					: '',
				'attrs'        => array( 'data-wpcy-audit-item' => 'seo_sitemap' ),
			)
		);

		$ai_ready = is_readable( rtrim( (string) ABSPATH, '/\\' ) . '/llms.txt' )
			|| ConflictDetector::is_companion_active( 'wpmind' );

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'sparkle',
				'title'        => __( 'AI 爬虫与 llms.txt 可见度', 'wp-china-yes' ),
				'tip'          => $hide_brand
					? __( '核查站点根目录 llms.txt 配置状态，用于向主流 AI 检索爬虫声明可抓取内容结构。', 'wp-china-yes' )
					: __( '核查站点根目录 llms.txt 或文派心思（WPMind）配置状态，并可检测主流 AI 爬虫抓取可见度。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => $ai_ready ? __( '已就绪', 'wp-china-yes' ) : __( '未配置', 'wp-china-yes' ),
					'state' => $ai_ready ? 'ok' : 'mute',
				),
				'control_html' => ! $hide_brand
					? \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( 'AI 爬虫检测', 'wp-china-yes' ),
							'href'    => OnlineToolLinks::modiqi_tool_url( 'ai-crawlers', 'ai_crawlers' ),
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					)
					: '',
				'attrs'        => array( 'data-wpcy-audit-item' => 'ai_crawlers' ),
			)
		);
	}

	/**
	 * Render the Network connectivity & edge manifest sub-section (`section=network`).
	 */
	private static function render_network_section(): void {
		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '服务器出站连通性', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		\Wenpai_Admin_UI::status_list(
			array(
				'compact' => true,
				'attrs'   => array( 'data-wpcy-diag-server' => '1' ),
				'items'   => array(
					array(
						'label' => __( 'WP.org 国内镜像接口', 'wp-china-yes' ),
						'value' => __( '等待检测', 'wp-china-yes' ),
					),
					array(
						'label' => __( '安装包国内下载源', 'wp-china-yes' ),
						'value' => __( '等待检测', 'wp-china-yes' ),
					),
					array(
						'label' => __( 'Cravatar 头像服务', 'wp-china-yes' ),
						'value' => __( '等待检测', 'wp-china-yes' ),
					),
					array(
						'label' => __( 'adminCDN 公共前端库', 'wp-china-yes' ),
						'value' => __( '等待检测', 'wp-china-yes' ),
					),
				),
			)
		);
		\Wenpai_Admin_UI::card_close();

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '当前浏览器连通性', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		\Wenpai_Admin_UI::status_list(
			array(
				'compact' => true,
				'attrs'   => array( 'data-wpcy-diag-browser' => '1' ),
				'items'   => ProbeSnapshot::diagnose_browser_items(),
			)
		);
		\Wenpai_Admin_UI::card_close();

		ManifestStatusCard::render();
	}

	/**
	 * Render the zero-privacy Security Self-Check sub-section (`section=security`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param array<string, mixed> $snapshot Cached or baseline SecurityIntel snapshot.
	 */
	private static function render_security_section( array $settings, array $snapshot ): void {
		$wl           = WhiteLabel::resolve( $settings );
		$hide_brand   = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );
		$checked_at   = isset( $snapshot['checked_at'] ) && is_string( $snapshot['checked_at'] ) ? $snapshot['checked_at'] : '';
		$checked_text = '' !== $checked_at
			? sprintf( /* translators: %s: timestamp */ __( '上次自检：%s', 'wp-china-yes' ), $checked_at )
			: __( '尚未执行在线核验', 'wp-china-yes' );

		$items    = isset( $snapshot['items'] ) && is_array( $snapshot['items'] ) ? $snapshot['items'] : array();
		$findings = isset( $snapshot['findings'] ) && is_array( $snapshot['findings'] ) ? $snapshot['findings'] : array();

		\Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '运行时与安全自检', 'wp-china-yes' ),
				'tile'              => false,
				'head_control_html' => '<span class="meta" data-wpcy-security-checked="1">' . esc_html( $checked_text ) . '</span>',
				'attrs'             => array(
					'id'                      => 'wpcy-security',
					'data-wpcy-security-card' => '1',
				),
			)
		);

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$row_id   = (string) ( $item['id'] ?? '' );
			$row_icon = (string) ( $item['icon'] ?? 'shield-check' );
			if ( class_exists( '\Wenpai_Admin_Icons', false ) && ! \Wenpai_Admin_Icons::has( $row_icon ) ) {
				$row_icon = 'shield-check';
			}
			$row_val   = (string) ( $item['value'] ?? '' );
			$row_pill  = (string) ( $item['pill'] ?? '' );
			$row_state = (string) ( $item['state'] ?? 'mute' );
			$right     = '<span class="meta">' . esc_html( $row_val ) . '</span>'
				. \Wenpai_Admin_UI::pill_html(
					array(
						'text'  => $row_pill,
						'state' => $row_state,
					)
				);
			$row_args  = array(
				'icon'       => $row_icon,
				'title'      => (string) ( $item['label'] ?? '' ),
				'tip'        => (string) ( $item['tip'] ?? '' ),
				'right_html' => $right,
				'attrs'      => array( 'data-wpcy-security-item' => $row_id ),
			);
			if ( ! $hide_brand ) {
				$tool_url = OnlineToolLinks::security_tool_url( $row_id );
				if ( '' !== $tool_url ) {
					$row_args['control_html'] = \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '在线核验', 'wp-china-yes' ),
							'href'    => $tool_url,
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
				}
			}
			\Wenpai_Admin_UI::row( $row_args );
		}

		\Wenpai_Admin_UI::card_foot(
			array(
				'meta'    => $hide_brand
					? __( '全部校验在本地完成，仅拉取公开哈希数据文件，无需上传站点清单。', 'wp-china-yes' )
					: __( '由文派数聚提供本地离线核验，无需上传站点清单。', 'wp-china-yes' ),
				'actions' => array(
					array(
						'label'   => __( '重新自检', 'wp-china-yes' ),
						'type'    => 'button',
						'variant' => 'ghost',
						'attrs'   => array( 'data-wpcy-action' => 'security-scan' ),
					),
				),
			)
		);
		\Wenpai_Admin_UI::card_close();

		echo '<div data-wpcy-security-findings="1">';
		if ( array() !== $findings ) {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => sprintf(
						/* translators: %d: security finding count */
						__( '待核查安全明细（%d 项）', 'wp-china-yes' ),
						count( $findings )
					),
					'tile'  => false,
				)
			);
			foreach ( $findings as $finding ) {
				if ( ! is_array( $finding ) ) {
					continue;
				}
				$cat = (string) ( $finding['category'] ?? '' );
				\Wenpai_Admin_UI::row(
					array(
						'icon'  => 'wp_integrity' === $cat ? 'shield-check' : 'warn',
						'state' => 'bad',
						'title' => (string) ( $finding['target'] ?? '' ),
						'desc'  => (string) ( $finding['summary'] ?? '' ),
						'pill'  => array(
							'text'  => 'wp_integrity' === $cat ? __( '核心文件差异', 'wp-china-yes' ) : __( '依赖漏洞告警', 'wp-china-yes' ),
							'state' => 'bad',
						),
					)
				);
			}
			\Wenpai_Admin_UI::card_close();
		}
		echo '</div>';
	}

	/**
	 * Render the Site Maintenance Tools sub-section (`section=tools`).
	 *
	 * Consolidates low-level site maintenance actions moved out of Overview.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are network-locked.
	 */
	private static function render_tools_section( array $settings, bool $locked ): void {
		$wl          = WhiteLabel::resolve( $settings );
		$hide_brand  = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );
		$maint_on    = MaintenanceModule::is_enabled();
		$maint_attrs = array(
			'data-wpcy-tool'        => 'toggle-maintenance',
			'data-wpcy-maint-state' => $maint_on ? '1' : '0',
		);
		if ( ! $maint_on ) {
			$maint_attrs['data-wenpai-confirm']         = __( '开启后，未登录的前台访客将看到 HTTP 503 维护提示；管理员登录、后台、REST API 与计划任务不受影响。确定现在开启？', 'wp-china-yes' );
			$maint_attrs['data-wenpai-confirm-title']   = __( '开启前台维护模式', 'wp-china-yes' );
			$maint_attrs['data-wenpai-confirm-ok']      = __( '开启维护', 'wp-china-yes' );
			$maint_attrs['data-wenpai-confirm-primary'] = '1';
		}

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '缓存与站点维护', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array( 'data-wpcy-tools-card' => '1' ),
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'refresh',
				'title'        => __( '刷新更新与目录缓存', 'wp-china-yes' ),
				'tip'          => __( '清除 WordPress 更新检查缓存、文派目录缓存并重新探测核心加速节点。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'    => __( '立即刷新', 'wp-china-yes' ),
						'type'     => 'button',
						'variant'  => 'secondary',
						'size'     => 'sm',
						'disabled' => $locked,
						'attrs'    => array( 'data-wpcy-tool' => 'flush-updates' ),
					)
				),
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'flash',
				'title'        => __( '清理过期瞬态缓存', 'wp-china-yes' ),
				'tip'          => __( '删除数据库中已过期的 transient 缓存条目，并刷新当前对象缓存。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'    => __( '清理瞬态', 'wp-china-yes' ),
						'type'     => 'button',
						'variant'  => 'secondary',
						'size'     => 'sm',
						'disabled' => $locked,
						'attrs'    => array( 'data-wpcy-tool' => 'clear-transients' ),
					)
				),
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'shield-check',
				'title'        => __( '重置镜像回退锁定', 'wp-china-yes' ),
				'tip'          => __( '立即解除因网络临时波动触发的镜像回退锁定，并重新检测镜像连通性。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'    => __( '重置并重测', 'wp-china-yes' ),
						'type'     => 'button',
						'variant'  => 'secondary',
						'size'     => 'sm',
						'disabled' => $locked,
						'attrs'    => array( 'data-wpcy-tool' => 'reset-fallback' ),
					)
				),
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'tools',
				'state'        => $maint_on ? 'warn' : '',
				'title'        => __( '前台维护模式', 'wp-china-yes' ),
				'tip'          => __( '开启后未登录前台访客将看到 HTTP 503 维护提示；管理员登录、后台、REST API 与计划任务不受影响。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => $maint_on ? __( '维护中', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
					'state' => $maint_on ? 'warn' : 'mute',
					'attrs' => array( 'data-wpcy-maint-pill' => '1' ),
				),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'    => $maint_on ? __( '关闭维护', 'wp-china-yes' ) : __( '开启维护', 'wp-china-yes' ),
						'type'     => 'button',
						'variant'  => $maint_on ? 'secondary' : 'danger',
						'size'     => 'sm',
						'disabled' => $locked,
						'attrs'    => $maint_attrs,
					)
				),
				'attrs'        => array( 'data-wpcy-maint-row' => '1' ),
			)
		);

		\Wenpai_Admin_UI::card_close();

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '环境快照与诊断导出', 'wp-china-yes' ),
				'tile'  => false,
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'server',
				'title'        => __( '脱敏环境快照', 'wp-china-yes' ),
				'tip'          => __( '生成 WordPress、PHP、已启用插件数与核心节点探测的脱敏文本，自动排除站点密钥与敏感配置。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '复制快照', 'wp-china-yes' ),
						'type'    => 'button',
						'variant' => 'secondary',
						'size'    => 'sm',
						'attrs'   => array( 'data-wpcy-tool' => 'site-snapshot' ),
					)
				),
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'help',
				'title'        => __( '全站文派插件诊断汇总', 'wp-china-yes' ),
				'tip'          => __( '在帮助与支持页查看所有已安装文派系列插件的版本与状态汇总。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '查看汇总', 'wp-china-yes' ),
						'href'    => KitUi::page_url( 'wpcy', false, array( 'view' => 'help' ) ) . '#wenpai-diagnostics',
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				),
			)
		);

		\Wenpai_Admin_UI::card_close();

		if ( ! $hide_brand ) {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '站外开放诊断工具', 'wp-china-yes' ),
					'tile'  => false,
					'attrs' => array( 'data-wpcy-open-tools-card' => '1' ),
				)
			);
			foreach ( OnlineToolLinks::modiqi_tools_catalog() as $tool ) {
				$tool_brand_svg = '' !== $tool['brand']
					? BrandIcons::ui_svg( $tool['brand'], 'wpcy-brand-svg wpcy-brand-svg--row' )
					: '';
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => $tool['icon'],
						'icon_html'    => $tool_brand_svg,
						'title'        => $tool['title'],
						'tip'          => $tool['tip'],
						'pill'         => array(
							'text'  => __( '免费公开', 'wp-china-yes' ),
							'state' => 'mute',
						),
						'control_html' => \Wenpai_Admin_UI::button_html(
							array(
								'label'   => $tool['btn_label'],
								'href'    => $tool['href'],
								'target'  => '_blank',
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						),
						'attrs'        => array( 'data-wpcy-open-tool' => $tool['id'] ),
					)
				);
			}
			\Wenpai_Admin_UI::card_close();
		}

		AgentViewHelpers::render_diagnose_agent_tools( $locked );
	}

	/**
	 * Render conflict & WenPai companion synergy rows inside Diagnose or Onboarding Wizard.
	 *
	 * @param array<string, mixed> $scan Scan snapshot from `ConflictDetector::scan()`.
	 * @phpstan-param array{
	 *     conflicts: list<array{id: string, slug: string, file: string, name: string, level: string, reason: string}>,
	 *     synergies: list<array{slug: string, file: string, name: string, admin: string, url: string, synergy: string}>
	 * } $scan
	 */
	public static function render_conflict_and_synergy_rows( array $scan ): void {
		$plugins_base = KitUi::wp_admin_link( 'plugins.php' );
		if ( array() === $scan['conflicts'] ) {
			\Wenpai_Admin_UI::row(
				array(
					'icon'  => 'shield-check',
					'state' => 'ok',
					'title' => __( '未检测到同类改写或失效镜像冲突', 'wp-china-yes' ),
					'tip'   => __( '当前站点未同时启用重复的镜像、字体或头像替换插件；与文派系列组件自动协同让渡。', 'wp-china-yes' ),
					'pill'  => array(
						'text'  => __( '环境正常', 'wp-china-yes' ),
						'state' => 'ok',
					),
				)
			);
		} else {
			foreach ( $scan['conflicts'] as $conf ) {
				$state      = 'bad' === $conf['level'] ? 'bad' : 'warn';
				$manage_url = function_exists( 'add_query_arg' )
					? (string) add_query_arg( array( 's' => $conf['slug'] ), $plugins_base )
					: $plugins_base;
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'warn',
						'state'        => $state,
						'title'        => $conf['name'],
						'desc'         => $conf['reason'],
						'pill'         => array(
							'text'  => 'bad' === $state ? __( '失效节点冲突', 'wp-china-yes' ) : __( '同类重复改写', 'wp-china-yes' ),
							'state' => $state,
						),
						'control_html' => \Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '管理插件', 'wp-china-yes' ),
								'href'    => $manage_url,
								'variant' => 'secondary',
								'size'    => 'sm',
							)
						),
					)
				);
			}
		}

		foreach ( $scan['synergies'] as $syn ) {
			$syn_slug      = $syn['slug'];
			$syn_brand_svg = BrandIcons::ui_svg( $syn_slug, 'wpcy-brand-svg wpcy-brand-svg--row' );
			$syn_icon      = ( '' !== $syn_slug && class_exists( '\Wenpai_Admin_Icons', false ) && \Wenpai_Admin_Icons::has( $syn_slug ) )
				? $syn_slug
				: 'wpcy';
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => $syn_icon,
					'icon_html'    => $syn_brand_svg,
					'state'        => 'ok',
					'title'        => $syn['name'],
					'tip'          => $syn['synergy'],
					'pill'         => array(
						'text'  => __( '协同接管', 'wp-china-yes' ),
						'state' => 'ok',
					),
					'control_html' => \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '组件设置', 'wp-china-yes' ),
							'href'    => KitUi::wp_admin_link( $syn['admin'] ),
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					),
				)
			);
		}
	}
}
