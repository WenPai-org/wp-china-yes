<?php
/**
 * Services screen renderer (`?page=wpcy-services`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\AppsView;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Services hub: active cloud/plugin cards, ecosystem catalog, bundles, and micro-apps.
 */
final class ServicesView {
	use ServicesViewRowsTrait;


	/**
	 * Render Services screen (`?page=wpcy-services`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are locked.
	 */
	public static function render( array $settings, bool $locked = false ): void {
		$locked        = $locked || UiMode::is_soft_locked( $settings );
		$wl            = WhiteLabel::resolve( $settings );
		$wl_on         = ! empty( $wl['enabled'] );
		$hide_unlinked = $wl_on && ! empty( $wl['hide_links'] );
		$raw_app       = isset( $_GET['app'] ) ? (string) wp_unslash( $_GET['app'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by regex below.
		$app_id        = (string) preg_replace( '/[^a-zA-Z0-9_.-]/', '', $raw_app );
		if ( '' !== $app_id && ! $hide_unlinked ) {
			AppsView::render_host( $app_id, KitUi::page_url( 'wpcy-services', false, array( 'section' => 'apps' ) ) );
			return;
		}

		$service = isset( $_GET['service'] ) ? sanitize_key( wp_unslash( (string) $_GET['service'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only detail routing.
		$catalog = ServiceCatalog::catalog( $wl_on );
		$reports = ServiceCatalog::status_reports( $settings );
		if ( '' !== $service && isset( $catalog[ $service ] ) ) {
			ServiceDetailView::render( $service, $catalog[ $service ], $settings, $locked, $reports[ $service ] ?? array() );
			return;
		}

		$profile   = (string) ( $settings['profile'] ?? 'domestic' );
		$conn      = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror    = KitUi::conn_mirror( $conn );
		$scope     = KitUi::conn_scope( $settings, $conn );
		$avatar    = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
		$heartbeat = 'on' === (string) ( $conn['heartbeat'] ?? 'off' );
		$feeds     = 'block' === (string) ( $conn['dashboard_feeds'] ?? 'allow' );

		$builtin_active = array(
			'wporg'    => 'off' !== $mirror,
			'admincdn' => 'off' !== $scope,
			'cravatar' => 'off' !== $avatar,
			'noise'    => $heartbeat || $feeds,
		);

		$scope_labels    = array(
			'both'     => __( '后台与前台同时加速', 'wp-china-yes' ),
			'admin'    => __( '仅后台加速', 'wp-china-yes' ),
			'frontend' => __( '仅前台加速', 'wp-china-yes' ),
			'off'      => __( '未开启', 'wp-china-yes' ),
		);
		$avatar_labels   = array(
			'cravatar_cn'     => $wl_on ? __( '国内加速线路', 'wp-china-yes' ) : __( 'Cravatar 中国线路', 'wp-china-yes' ),
			'cravatar_global' => $wl_on ? __( '国际加速线路', 'wp-china-yes' ) : __( 'Cravatar 国际线路', 'wp-china-yes' ),
			'off'             => __( '未开启（原始 Gravatar）', 'wp-china-yes' ),
		);
		$builtin_metrics = array(
			'wporg'    => 'off' === $mirror
				? __( '直连 WordPress.org 官方源', 'wp-china-yes' )
				: ( $wl_on ? __( '国内加速镜像 · 异常自动回退', 'wp-china-yes' ) : __( 'WenPai.org 镜像 · 异常自动回退', 'wp-china-yes' ) ),
			'admincdn' => $scope_labels[ $scope ] ?? $scope_labels['both'],
			'cravatar' => $avatar_labels[ $avatar ] ?? $avatar_labels['cravatar_cn'],
			'noise'    => ( $heartbeat || $feeds ) ? __( '心跳降频或外部源屏蔽已生效', 'wp-china-yes' ) : __( '保持 WordPress 默认行为', 'wp-china-yes' ),
		);

		$scene_recommended = array(
			'domestic'    => array( 'ai', 'storage', 'bisheng' ),
			'crossborder' => array( 'ai', 'storage', 'wpcaptcha' ),
			'mixed'       => array( 'ai', 'storage', 'wpbee' ),
		);
		$recommended_ids   = $scene_recommended[ $profile ] ?? $scene_recommended['domestic'];
		$profile_label     = KitUi::profile_label( $profile );

		$plugin_states = array();
		foreach ( $catalog as $id => $spec ) {
			$plugin_states[ $id ] = ServiceCatalog::detect_companion_plugin( $spec['plugin_file'], $spec['plugin_slug'] );
		}

		// $wl and $hide_unlinked resolved above before AppsView/ServiceDetailView routing.

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only section routing.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : 'ecosystem';
		if ( $hide_unlinked || ! in_array( $section, array( 'ecosystem', 'partners', 'bundles', 'apps' ), true ) ) {
			$section = 'ecosystem';
		}

		$is_bound     = KitUi::is_site_bound();
		$licenses_url = KitUi::page_url( 'wpcy-licenses' );
		if ( $hide_unlinked ) {
			$head_action = '';
		} elseif ( $is_bound ) {
			$head_action = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '查看通行证', 'wp-china-yes' ),
					'href'    => $licenses_url,
					'variant' => 'secondary',
				)
			);
		} else {
			$head_action = \Wenpai_Admin_UI::button_html(
				array(
					'label'    => __( '绑定本站', 'wp-china-yes' ),
					'variant'  => 'primary',
					'disabled' => $locked,
					'attrs'    => array(
						'data-wpcy-action'       => 'bind',
						'data-wpcy-bound'        => '0',
						'data-wpcy-bind-mode'    => 'services-head',
						'data-wpcy-licenses-url' => $licenses_url,
					),
				)
			);
		}
		\Wenpai_Admin_Shell::page_head(
			__( '服务', 'wp-china-yes' ),
			'',
			$head_action
		);

		if ( ! $hide_unlinked ) {
			\Wenpai_Admin_UI::subnav(
				array(
					'label'   => __( '服务分区', 'wp-china-yes' ),
					'current' => $section,
					'items'   => array(
						array(
							'id'    => 'ecosystem',
							'label' => $wl_on ? __( '配套组件', 'wp-china-yes' ) : __( '文派开源', 'wp-china-yes' ),
							'href'  => KitUi::page_url( 'wpcy-services', false, array( 'section' => 'ecosystem' ) ),
						),
						array(
							'id'    => 'partners',
							'label' => __( '生态伙伴', 'wp-china-yes' ),
							'href'  => KitUi::page_url( 'wpcy-services', false, array( 'section' => 'partners' ) ),
						),
						array(
							'id'    => 'bundles',
							'label' => __( '场景装机包', 'wp-china-yes' ),
							'href'  => KitUi::page_url( 'wpcy-services', false, array( 'section' => 'bundles' ) ),
						),
						array(
							'id'    => 'apps',
							'label' => __( '轻便应用', 'wp-china-yes' ),
							'href'  => KitUi::page_url( 'wpcy-services', false, array( 'section' => 'apps' ) ),
						),
					),
				)
			);
		}

		echo '<div class="wenpai-stack" data-wpcy-screen="services" data-wpcy-services-section="' . esc_attr( $section ) . '">';
		AgentViewHelpers::render_agent_lock_banner( $settings );

		if ( 'partners' === $section ) {
			self::render_partners_section( $wl );
			echo '</div>';
			return;
		}

		if ( 'bundles' === $section ) {
			self::render_scenario_bundles_card( $profile, $plugin_states );
			echo '</div>';
			return;
		}

		if ( 'apps' === $section ) {
			self::render_apps_section( $wl );
			echo '</div>';
			return;
		}

		$builtin_items        = array();
		$companion_attention  = array();
		$companion_ok         = array();
		$companion_other      = array();
		$rendered_service_ids = array();
		foreach ( $catalog as $id => $spec ) {
			$is_builtin   = 'builtin' === ( $spec['group'] ?? 'ext' );
			$plugin_state = $plugin_states[ $id ];
			if ( ! $is_builtin && ! $plugin_state['active'] ) {
				continue;
			}
			$report     = $reports[ $id ] ?? array();
			$detail_url = KitUi::page_url( 'wpcy-services', false, array( 'service' => $id ) );
			$is_on      = $is_builtin ? ! empty( $builtin_active[ $id ] ) : true;

			if ( ! empty( $report['pill'] ) ) {
				$pill_text  = (string) $report['pill'];
				$pill_state = ! empty( $report['state'] ) ? (string) $report['state'] : 'ok';
			} elseif ( $plugin_state['active'] ) {
				$pill_text  = __( '已接管', 'wp-china-yes' );
				$pill_state = 'ok';
			} else {
				$pill_text  = $is_on ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' );
				$pill_state = $is_on ? 'ok' : 'mute';
			}

			$short_plugin_name = trim( (string) preg_replace( '/[（(].*$/u', '', (string) ( $spec['plugin_name'] ?? '' ) ) );
			$short_takeover    = '' !== $short_plugin_name
				/* translators: %s: companion plugin short name */
				? sprintf( __( '已由%s接管', 'wp-china-yes' ), $short_plugin_name )
				: __( '已由独立插件接管', 'wp-china-yes' );

			$metric_text = ! empty( $report['summary'] )
				? (string) $report['summary']
				: ( $plugin_state['active'] ? $short_takeover : ( $is_builtin ? ( $builtin_metrics[ $id ] ?? '' ) : $short_takeover ) );

			$ctl_html = ( ! $is_builtin || $plugin_state['active'] )
				? \Wenpai_Admin_UI::pill_html(
					array(
						'text'  => $pill_text,
						'state' => $pill_state,
					)
				)
				: KitUi::switch_control( 'core_' . $id, $is_on, $locked, array( 'data-wpcy-service-toggle' => $id ), false );

			$card_action_url   = $detail_url;
			$card_action_label = $is_builtin ? __( '设置', 'wp-china-yes' ) : __( '管理', 'wp-china-yes' );
			if ( $plugin_state['active'] ) {
				$card_action_url   = ! empty( $report['action_url'] )
					? $report['action_url']
					: ConflictDetector::resolve_companion_admin_url( $spec['plugin_slug'], $spec['plugin_file'] );
				$card_action_label = ! empty( $report['action_label'] ) ? $report['action_label'] : __( '打开设置', 'wp-china-yes' );
			}

			if ( 'warn' === $pill_state ) {
				$icon_tone   = 'warn';
				$status_tone = 'warn';
			} elseif ( 'bad' === $pill_state ) {
				$icon_tone   = 'bad';
				$status_tone = 'bad';
			} elseif ( 'ok' === $pill_state ) {
				$icon_tone   = 'accent';
				$status_tone = '';
			} else {
				$icon_tone   = '';
				$status_tone = 'mute';
			}

			$brand_key = (string) ( $spec['brand_icon'] ?? $spec['plugin_slug'] ?? $id );
			$brand_svg = BrandIcons::ui_svg( $brand_key, 'wpcy-brand-svg wpcy-brand-svg--card' );
			$card_item = array(
				'title'          => $spec['title'],
				'desc'           => $spec['short_desc'],
				'icon'           => $spec['icon'],
				'icon_html'      => $brand_svg,
				'tone'           => $icon_tone,
				'control_html'   => $ctl_html,
				'status'         => $metric_text,
				'status_tone'    => $status_tone,
				'status_attrs'   => '' !== $metric_text
					? array(
						'data-wpcy-core-metric-text' => $id,
						'title'                      => $metric_text,
					)
					: array( 'data-wpcy-core-metric-text' => $id ),
				'action_label'   => $card_action_label,
				'action_url'     => $card_action_url,
				'action_variant' => 'ghost',
				'attrs'          => array( 'data-wpcy-core-card' => $id ),
			);

			if ( ! $is_builtin && $plugin_state['active'] ) {
				$rendered_service_ids[] = $id;
			}
			if ( $is_builtin ) {
				$builtin_items[] = $card_item;
			} elseif ( 'bad' === $pill_state || 'warn' === $pill_state ) {
				$companion_attention[] = $card_item;
			} elseif ( 'ok' === $pill_state ) {
				$companion_ok[] = $card_item;
			} else {
				$companion_other[] = $card_item;
			}
		}
		$svc_items = array_merge( $builtin_items, $companion_attention, $companion_ok, $companion_other );
		\Wenpai_Admin_UI::module_grid( array( 'items' => $svc_items ) );

		$featured_ext = array();
		$other_ext    = array();
		foreach ( $catalog as $id => $spec ) {
			if ( 'ext' !== ( $spec['group'] ?? 'ext' ) ) {
				continue;
			}
			$st = $plugin_states[ $id ];
			if ( $st['active'] ) {
				continue;
			}
			if ( $hide_unlinked && ! $st['installed'] ) {
				continue;
			}
			if ( $st['installed'] || in_array( $id, $recommended_ids, true ) ) {
				$featured_ext[ $id ] = $spec;
			} else {
				$other_ext[ $id ] = $spec;
			}
		}

		if ( ! empty( $featured_ext ) || ! empty( $other_ext ) ) {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => $hide_unlinked
						? __( '已安装待启用的生态插件', 'wp-china-yes' )
						: ( $wl_on ? __( '配套扩展目录', 'wp-china-yes' ) : __( '文派生态目录', 'wp-china-yes' ) ),
					'sub'   => $hide_unlinked
						? ''
						: sprintf( /* translators: %s: site scene label */ __( '适合「%s」场景', 'wp-china-yes' ), $profile_label ),
					'tile'  => false,
				)
			);
			foreach ( $featured_ext as $id => $spec ) {
				self::render_extension_row( $id, $spec, $plugin_states[ $id ], $reports[ $id ] ?? array() );
			}

			if ( ! empty( $other_ext ) ) {
				$cat_labels   = array(
					'all'     => __( '全部', 'wp-china-yes' ),
					'ai'      => __( 'AI 与出海', 'wp-china-yes' ),
					'media'   => __( '媒体与设计', 'wp-china-yes' ),
					'chinese' => __( '中文体验', 'wp-china-yes' ),
					'ops'     => __( '合规与运维', 'wp-china-yes' ),
				);
				$present_cats = array();
				$other_titles = array();
				foreach ( $other_ext as $other_spec ) {
					$other_titles[] = $other_spec['title'];
					$cat_key        = (string) ( $other_spec['category'] ?? 'ops' );
					if ( isset( $cat_labels[ $cat_key ] ) ) {
						$present_cats[ $cat_key ] = $cat_labels[ $cat_key ];
					}
				}

				ob_start();
				echo '<div data-wpcy-catalog-filter="1">';
				if ( count( $present_cats ) > 1 ) {
					echo '<div class="wpcy-chips wpcy-chips--flush">';
					echo '<button type="button" class="wpcy-chip is-active" data-wpcy-cat="all">' . esc_html( $cat_labels['all'] ) . '</button>';
					foreach ( $present_cats as $cat_key => $cat_label ) {
						echo '<button type="button" class="wpcy-chip" data-wpcy-cat="' . esc_attr( $cat_key ) . '">' . esc_html( $cat_label ) . '</button>';
					}
					echo '</div>';
				}
				foreach ( $other_ext as $id => $spec ) {
					$cat_key = (string) ( $spec['category'] ?? 'ops' );
					echo '<div data-wpcy-cat-item="' . esc_attr( $cat_key ) . '">';
					self::render_extension_row( $id, $spec, $plugin_states[ $id ], $reports[ $id ] ?? array() );
					echo '</div>';
				}
				echo '</div>';
				$other_html = (string) ob_get_clean();

				\Wenpai_Admin_UI::fold_list(
					array(
						'items' => array(
							array(
								'icon'      => 'sparkle',
								'title'     => sprintf(
									/* translators: %d: count of hidden extensions */
									$wl_on ? __( '浏览更多配套扩展插件（%d 款）', 'wp-china-yes' ) : __( '浏览更多文派生态插件（%d 款）', 'wp-china-yes' ),
									count( $other_ext )
								),
								'desc'      => implode( ' / ', array_slice( $other_titles, 0, 5 ) ) . ( count( $other_titles ) > 5 ? ' …' : '' ),
								'body_html' => $other_html,
							),
						),
					)
				);
			}
			\Wenpai_Admin_UI::card_close();
		}

		WorkspaceSection::render_services_card( $settings, $rendered_service_ids );

		echo '</div>';
	}

	/**
	 * Render the Lightweight Apps sub-section (`section=apps`): WenPai Shuju free apps + cloud mini-app sandbox.
	 *
	 * @param array<string, mixed> $wl Resolved WhiteLabel state.
	 */
	private static function render_apps_section( array $wl ): void {
		$apps_base = KitUi::page_url( 'wpcy-services', false, array( 'section' => 'apps' ) );

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '文派数聚轻便应用', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array( 'data-wpcy-shuju-apps' => '1' ),
			)
		);

		$shuju_items = array(
			array(
				'icon'       => 'shield-check',
				'title'      => __( '运行时与安全自检', 'wp-china-yes' ),
				'tip'        => __( '基于文派数聚静态安全规则，在本地离线核验 PHP 生命周期、WordPress 核心文件完整性与常见依赖漏洞，无需上传站点清单。', 'wp-china-yes' ),
				'pill_text'  => __( '本地离线', 'wp-china-yes' ),
				'pill_state' => 'ok',
				'btn_label'  => __( '运行自检', 'wp-china-yes' ),
				'href'       => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'security' ) ),
				'variant'    => 'secondary',
				'target'     => '',
			),
			array(
				'icon'       => 'link',
				'brand'      => 'admincdn',
				'title'      => __( 'adminCDN 外链体检', 'wp-china-yes' ),
				'tip'        => __( '检测任意网页中的海外慢资源、失联脚本与字体外链，并给出国内镜像替代建议。', 'wp-china-yes' ),
				'pill_text'  => __( '免费公开', 'wp-china-yes' ),
				'pill_state' => 'mute',
				'btn_label'  => __( '打开工具', 'wp-china-yes' ),
				'href'       => 'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=services_apps',
				'variant'    => 'ghost',
				'target'     => '_blank',
			),
			array(
				'icon'       => 'server',
				'brand'      => 'wenpai',
				'title'      => __( '文派数聚开放数据', 'wp-china-yes' ),
				'tip'        => __( '提供 WordPress 版本、中文语言包、PHP 生命周期与安全摘要等公开静态数据接口。', 'wp-china-yes' ),
				'pill_text'  => __( '免费公开', 'wp-china-yes' ),
				'pill_state' => 'mute',
				'btn_label'  => __( '访问数聚', 'wp-china-yes' ),
				'href'       => 'https://data.wenpai.net/?utm_source=wpcy_plugin&utm_medium=services_apps',
				'variant'    => 'ghost',
				'target'     => '_blank',
			),
			array(
				'icon'       => 'layout',
				'title'      => __( 'WordPress 中文在线沙箱', 'wp-china-yes' ),
				'tip'        => __( '在浏览器内快速启动隔离的 WordPress 测试站点，用于零风险试用主题与插件。', 'wp-china-yes' ),
				'pill_text'  => __( '免费公开', 'wp-china-yes' ),
				'pill_state' => 'mute',
				'btn_label'  => __( '打开沙箱', 'wp-china-yes' ),
				'href'       => 'https://play.wenpai.net/?utm_source=wpcy_plugin&utm_medium=services_apps',
				'variant'    => 'ghost',
				'target'     => '_blank',
			),
			array(
				'icon'       => 'sparkle',
				'brand'      => 'motucloud',
				'title'      => __( '墨图爱可矢量图标库', 'wp-china-yes' ),
				'tip'        => __( '免费检索开源 SVG 矢量图标，支持复制代码或按品牌配色导出。', 'wp-china-yes' ),
				'pill_text'  => __( '免费公开', 'wp-china-yes' ),
				'pill_state' => 'mute',
				'btn_label'  => __( '浏览图标', 'wp-china-yes' ),
				'href'       => 'https://icons.motucloud.com/?utm_source=wpcy_plugin&utm_medium=services_apps',
				'variant'    => 'ghost',
				'target'     => '_blank',
			),
		);

		foreach ( $shuju_items as $item ) {
			$btn_args = array(
				'label'   => $item['btn_label'],
				'href'    => $item['href'],
				'variant' => $item['variant'],
				'size'    => 'sm',
			);
			if ( '' !== $item['target'] ) {
				$btn_args['target'] = $item['target'];
			}
			$app_brand_svg = ! empty( $item['brand'] )
				? BrandIcons::ui_svg( (string) $item['brand'], 'wpcy-brand-svg wpcy-brand-svg--row' )
				: '';
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => $item['icon'],
					'icon_html'    => $app_brand_svg,
					'title'        => $item['title'],
					'tip'          => $item['tip'],
					'pill'         => array(
						'text'  => $item['pill_text'],
						'state' => $item['pill_state'],
					),
					'control_html' => \Wenpai_Admin_UI::button_html( $btn_args ),
				)
			);
		}
		\Wenpai_Admin_UI::card_close();

		if ( KitUi::is_site_bound() ) {
			AppsView::render_services_card( $wl, $apps_base );
		} else {
			\Wenpai_Admin_UI::card_open(
				array(
					'title'             => __( '云端轻便工具箱', 'wp-china-yes' ),
					'tile'              => false,
					'head_control_html' => \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '打开通行证', 'wp-china-yes' ),
							'href'    => KitUi::page_url( 'wpcy-licenses' ),
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					),
					'attrs'             => array(
						'data-wpcy-apps-section' => '1',
						'data-wpcy-services-url' => $apps_base,
					),
				)
			);
			echo '<div class="wpcy-card-body">';
			AppsView::render_services_body( $wl );
			echo '</div>';
			\Wenpai_Admin_UI::card_foot(
				array(
					'meta' => __( '商业扩展授权与更新源已独立至顶栏「通行证」页管理', 'wp-china-yes' ),
				)
			);
			\Wenpai_Admin_UI::card_close();
		}
	}

	/**
	 * Render the 「生态伙伴插件」 section with bundled brand icons (`feimail`, `cyberforums`).
	 *
	 * Respects white-label `hide_links` and the active icon style (`brand` vs `font`).
	 *
	 * @param array<string, mixed> $wl Resolved white-label state.
	 * @return void
	 */
	private static function render_partners_section( array $wl ): void {
		$hide_unlinked = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );
		$partners      = array(
			array(
				'slug'  => 'feimail-smtp',
				'file'  => 'feimail-smtp/feimail-smtp.php',
				'brand' => 'feimail',
				'icon'  => 'feedback',
				'title' => __( '菲邮 SMTP', 'wp-china-yes' ),
				'desc'  => __( '稳定事务邮件与 SMTP 通道配置，解决注册、找回密码与订单邮件丢信。', 'wp-china-yes' ),
				'url'   => 'https://feimail.com',
			),
			array(
				'slug'  => 'cyberforums-connect',
				'file'  => 'cyberforums-connect/cyberforums-connect.php',
				'brand' => 'cyberforums',
				'icon'  => 'link',
				'title' => __( '赛博论坛 CyberForums', 'wp-china-yes' ),
				'desc'  => __( '高级连接器让 WordPress 与 Discourse 社区同步、话题嵌入与身份桥接。', 'wp-china-yes' ),
				'url'   => 'https://meta.cyberforums.com',
			),
		);

		$visible = array();
		foreach ( $partners as $partner ) {
			$state = ServiceCatalog::detect_companion_plugin( $partner['file'], $partner['slug'] );
			if ( $hide_unlinked && ! $state['installed'] && ! $state['active'] ) {
				continue;
			}
			$partner['state'] = $state;
			$visible[]        = $partner;
		}

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '生态伙伴插件', 'wp-china-yes' ),
				'tile'  => false,
			)
		);

		if ( array() === $visible ) {
			\Wenpai_Admin_UI::notice(
				array(
					'tone' => 'info',
					'text' => __( '当前站点未安装生态伙伴插件。', 'wp-china-yes' ),
				)
			);
			\Wenpai_Admin_UI::card_close();
			return;
		}

		foreach ( $visible as $item ) {
			$pstate    = $item['state'];
			$brand_svg = BrandIcons::ui_svg( $item['brand'], 'wpcy-brand-svg wpcy-brand-svg--row' );
			if ( ! empty( $pstate['active'] ) ) {
				$pill     = array(
					'text'  => __( '已启用', 'wp-china-yes' ),
					'state' => 'ok',
				);
				$ctl_html = \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '打开设置', 'wp-china-yes' ),
						'href'    => \WenPai\ChinaYes\Diagnostics\ConflictDetector::resolve_companion_admin_url( $item['slug'], $item['file'] ),
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				);
			} elseif ( ! empty( $pstate['installed'] ) ) {
				$pill     = array(
					'text'  => __( '已安装', 'wp-china-yes' ),
					'state' => 'warn',
				);
				$ctl_html = \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '去启用', 'wp-china-yes' ),
						'href'    => KitUi::wp_admin_link( 'plugins.php' ),
						'variant' => 'secondary',
						'size'    => 'sm',
					)
				);
			} else {
				$pill     = array(
					'text'  => __( '未安装', 'wp-china-yes' ),
					'state' => 'mute',
				);
				$ctl_html = $hide_unlinked
					? ''
					: \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '了解 ↗', 'wp-china-yes' ),
							'href'    => $item['url'],
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
			}

			\Wenpai_Admin_UI::row(
				array(
					'icon'         => $item['icon'],
					'icon_html'    => $brand_svg,
					'state'        => ! empty( $pstate['active'] ) ? 'ok' : '',
					'title'        => $item['title'],
					'desc'         => $item['desc'],
					'pill'         => $pill,
					'control_html' => $ctl_html,
				)
			);
		}

		\Wenpai_Admin_UI::card_close();
	}
}
