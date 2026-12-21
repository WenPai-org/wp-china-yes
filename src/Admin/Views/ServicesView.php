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
		$raw_app = isset( $_GET['app'] ) ? (string) wp_unslash( $_GET['app'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by regex below.
		$app_id  = (string) preg_replace( '/[^a-zA-Z0-9_.-]/', '', $raw_app );
		if ( '' !== $app_id ) {
			AppsView::render_host( $app_id, KitUi::page_url( 'wpcy-services' ) );
			return;
		}

		$service = isset( $_GET['service'] ) ? sanitize_key( wp_unslash( (string) $_GET['service'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only detail routing.
		$catalog = ServiceCatalog::catalog();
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
			'cravatar_cn'     => __( 'Cravatar 中国线路', 'wp-china-yes' ),
			'cravatar_global' => __( 'Cravatar 国际线路', 'wp-china-yes' ),
			'off'             => __( '未开启（原始 Gravatar）', 'wp-china-yes' ),
		);
		$builtin_metrics = array(
			'wporg'    => 'off' === $mirror ? __( '直连 WordPress.org 官方源', 'wp-china-yes' ) : __( 'WenPai.org 镜像 · 异常自动回退', 'wp-china-yes' ),
			'admincdn' => $scope_labels[ $scope ] ?? $scope_labels['both'],
			'cravatar' => $avatar_labels[ $avatar ] ?? $avatar_labels['cravatar_cn'],
			'noise'    => ( $heartbeat || $feeds ) ? __( '心跳降频或外部源屏蔽已生效', 'wp-china-yes' ) : __( '保持 WordPress 默认行为', 'wp-china-yes' ),
		);

		$scene_recommended = array(
			'domestic'    => array( 'compliance', 'slug', 'windfonts' ),
			'crossborder' => array( 'converter', 'ai', 'storage' ),
			'mixed'       => array( 'ai', 'storage', 'converter' ),
		);
		$recommended_ids   = $scene_recommended[ $profile ] ?? $scene_recommended['domestic'];
		$profile_label     = KitUi::profile_label( $profile );

		$plugin_states = array();
		foreach ( $catalog as $id => $spec ) {
			$plugin_states[ $id ] = ServiceCatalog::detect_companion_plugin( $spec['plugin_file'], $spec['plugin_slug'] );
		}

		$wl            = WhiteLabel::resolve( $settings );
		$hide_unlinked = $wl['enabled'] && $wl['hide_links'];

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only section routing.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( (string) $_GET['section'] ) ) : 'ecosystem';
		if ( $hide_unlinked || ! in_array( $section, array( 'ecosystem', 'partners', 'bundles' ), true ) ) {
			$section = 'ecosystem';
		}

		\Wenpai_Admin_Shell::page_head(
			__( '服务', 'wp-china-yes' ),
			'',
			\Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '绑定本站', 'wp-china-yes' ),
					'variant' => 'primary',
					'attrs'   => array( 'data-wpcy-action' => 'bind' ),
				)
			)
		);

		if ( ! $hide_unlinked ) {
			\Wenpai_Admin_UI::subnav(
				array(
					'label'   => __( '服务分区', 'wp-china-yes' ),
					'current' => $section,
					'items'   => array(
						array(
							'id'    => 'ecosystem',
							'label' => __( '文派生态', 'wp-china-yes' ),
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
					),
				)
			);
		}

		echo '<div class="wenpai-stack" data-wpcy-screen="services" data-wpcy-services-section="' . esc_attr( $section ) . '">';

		if ( 'partners' === $section ) {
			if ( class_exists( '\Wenpai_Admin_UI', false ) ) {
				\Wenpai_Admin_UI::partner_plugins(
					array(
						'title'           => __( '生态伙伴插件', 'wp-china-yes' ),
						'show_all_drawer' => true,
					)
				);
			}
			echo '</div>';
			return;
		}

		if ( 'bundles' === $section ) {
			self::render_scenario_bundles_card( $profile, $plugin_states );
			echo '</div>';
			return;
		}

		$svc_items = array();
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
			if ( ! $is_builtin && $plugin_state['active'] ) {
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

			$svc_items[] = array(
				'title'          => $spec['title'],
				'desc'           => $spec['short_desc'],
				'icon'           => $spec['icon'],
				'tone'           => $icon_tone,
				'control_html'   => $ctl_html,
				'status'         => $metric_text,
				'status_tone'    => $status_tone,
				'status_attrs'   => array( 'data-wpcy-core-metric-text' => $id ),
				'action_label'   => $card_action_label,
				'action_url'     => $card_action_url,
				'action_variant' => 'ghost',
				'attrs'          => array( 'data-wpcy-core-card' => $id ),
			);
		}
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
						: __( '文派生态目录', 'wp-china-yes' ),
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
								'title'     => sprintf( /* translators: %d: count of hidden extensions */ __( '浏览更多文派生态插件（%d 款）', 'wp-china-yes' ), count( $other_ext ) ),
								'desc'      => implode( ' / ', array_slice( $other_titles, 0, 5 ) ) . ( count( $other_titles ) > 5 ? ' …' : '' ),
								'body_html' => $other_html,
							),
						),
					)
				);
			}
			\Wenpai_Admin_UI::card_close();
		}

		if ( KitUi::is_site_bound() ) {
			AppsView::render_services_card( $wl, KitUi::page_url( 'wpcy-services' ) );
		} elseif ( ! $hide_unlinked ) {
			ob_start();
			AppsView::render_services_body( $wl );
			$apps_body_html = (string) ob_get_clean();

			\Wenpai_Admin_UI::disclosure(
				array(
					'icon'         => 'sparkle',
					'title'        => __( '轻便工具箱', 'wp-china-yes' ),
					'desc'         => __( '绑定文派通行证后自动同步云端运维与内容小工具', 'wp-china-yes' ),
					'body_html'    => $apps_body_html,
					'note'         => __( '商业扩展授权与更新源已独立至顶栏「通行证」页管理', 'wp-china-yes' ),
					'control_html' => \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '打开通行证', 'wp-china-yes' ),
							'href'    => KitUi::page_url( 'wpcy-licenses' ),
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					),
					'attrs'        => array(
						'data-wpcy-apps-section' => '1',
						'data-wpcy-services-url' => KitUi::page_url( 'wpcy-services' ),
					),
				)
			);
		}

		echo '</div>';
	}
}
