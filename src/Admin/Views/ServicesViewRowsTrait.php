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

trait ServicesViewRowsTrait {
	/**
	 * Render curated 1-click scenario starter bundles on the Services screen.
	 *
	 * @param string                              $profile       Active site profile.
	 * @param array<string, array<string, mixed>> $plugin_states Detected plugin states keyed by catalog id.
	 */
	private static function render_scenario_bundles_card( string $profile, array $plugin_states ): void {
		$can_install = ! function_exists( 'current_user_can' ) || current_user_can( 'install_plugins' );
		$slug_labels = array(
			'wpbridge'             => __( '文派云桥', 'wp-china-yes' ), // wenpai-lint-disable-line copy-hard-bans.
			'wpmind'               => __( '文派心思', 'wp-china-yes' ),
			'wpsss'                => __( '文派智储', 'wp-china-yes' ),
			'wpavatar'             => __( '文派头像', 'wp-china-yes' ),
			'wpslug'               => __( '文派素格', 'wp-china-yes' ),
			'wpcomments'           => __( '文派品注', 'wp-china-yes' ),
			'wp-chinese-converter' => __( '文派译词', 'wp-china-yes' ),
		);
		$slug_to_id  = array(
			'wpbridge'             => 'wporg',
			'wpmind'               => 'ai',
			'wpsss'                => 'storage',
			'wpavatar'             => 'cravatar',
			'wpslug'               => 'slug',
			'wpcomments'           => 'noise',
			'wp-chinese-converter' => 'converter',
		);

		$bundles = array(
			array(
				'id'      => 'domestic',
				'match'   => 'domestic',
				'icon'    => 'home',
				'title'   => __( '国内企业与官网组合', 'wp-china-yes' ),
				'summary' => __( '生态更新通道 + AI 协同助手 + 头像本地化', 'wp-china-yes' ),
				'slugs'   => array( 'wpbridge', 'wpmind', 'wpavatar' ),
			),
			array(
				'id'      => 'content',
				'match'   => 'mixed',
				'icon'    => 'sparkle',
				'title'   => __( '内容与社区组合', 'wp-china-yes' ),
				'summary' => __( '生态更新通道 + AI 协同助手 + 对象存储 + 头像加速', 'wp-china-yes' ),
				'slugs'   => array( 'wpbridge', 'wpmind', 'wpsss', 'wpavatar' ),
			),
			array(
				'id'      => 'crossborder',
				'match'   => 'crossborder',
				'icon'    => 'cloud',
				'title'   => __( '外贸与跨境组合', 'wp-china-yes' ),
				'summary' => __( '对象存储加速 + AI 协同与 GEO 搜索优化', 'wp-china-yes' ),
				'slugs'   => array( 'wpsss', 'wpmind' ),
			),
		);

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '场景推荐装机包', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array( 'data-wpcy-bundles' => '1' ),
			)
		);

		foreach ( $bundles as $bundle ) {
			$missing = array();
			$active  = 0;
			$names   = array();
			foreach ( $bundle['slugs'] as $slug ) {
				$names[] = $slug_labels[ $slug ];
				$cat_id  = $slug_to_id[ $slug ];
				$is_act  = ! empty( $plugin_states[ $cat_id ]['active'] )
					|| ConflictDetector::is_companion_active( $slug );
				if ( $is_act ) {
					++$active;
				} else {
					$missing[] = $slug;
				}
			}

			$total     = count( $bundle['slugs'] );
			$is_match  = $profile === $bundle['match'];
			$all_ready = array() === $missing;

			if ( $all_ready ) {
				$pill_text  = __( '已全部启用', 'wp-china-yes' );
				$pill_state = 'ok';
			} elseif ( $is_match ) {
				$pill_text  = sprintf( /* translators: 1: active count, 2: total count */ __( '推荐 %1$d/%2$d', 'wp-china-yes' ), $active, $total );
				$pill_state = '';
			} else {
				$pill_text  = sprintf( /* translators: 1: active count, 2: total count */ __( '已启用 %1$d/%2$d', 'wp-china-yes' ), $active, $total );
				$pill_state = 'mute';
			}

			$control_html = '';
			if ( ! $all_ready && $can_install ) {
				$control_html = \Wenpai_Admin_UI::button_html(
					array(
						'label'   => sprintf( /* translators: %d: remaining plugin count */ __( '安装剩余 %d 款', 'wp-china-yes' ), count( $missing ) ),
						'type'    => 'button',
						'variant' => $is_match ? 'primary' : 'secondary',
						'size'    => 'sm',
						'attrs'   => array(
							'data-wpcy-bundle-install' => implode( ',', $missing ),
							'data-wpcy-bundle-id'      => $bundle['id'],
						),
					)
				);
			}

			\Wenpai_Admin_UI::row(
				array(
					'icon'         => $bundle['icon'],
					'title'        => $bundle['title'],
					'desc'         => implode( '、', $names ) . '：' . $bundle['summary'],
					'pill'         => array(
						'text'  => $pill_text,
						'state' => $pill_state,
					),
					'control_html' => $control_html,
					'attrs'        => array( 'data-wpcy-bundle-row' => $bundle['id'] ),
				)
			);
		}

		\Wenpai_Admin_UI::card_close();
	}

	/**
	 * Render one ecosystem extension row inside the Services card.
	 *
	 * @param string                                                $id           Service id.
	 * @param array<string, string>                                 $spec         Service catalog entry.
	 * @param array{installed: bool, active: bool, version: string} $plugin_state Companion plugin state.
	 * @param array<string, string>                                 $report       Optional status report.
	 */
	private static function render_extension_row( string $id, array $spec, array $plugin_state, array $report ): void {
		$detail_url = KitUi::page_url( 'wpcy-services', false, array( 'service' => $id ) );

		if ( ! empty( $report['pill'] ) ) {
			$pill      = array(
				'text'  => (string) $report['pill'],
				'state' => ! empty( $report['state'] ) ? (string) $report['state'] : 'ok',
			);
			$row_state = 'ok' === $pill['state'] ? 'ok' : '';
		} elseif ( $plugin_state['active'] ) {
			$pill      = array(
				'text'  => __( '已接管', 'wp-china-yes' ),
				'state' => 'ok',
			);
			$row_state = 'ok';
		} elseif ( $plugin_state['installed'] ) {
			$pill      = array(
				'text'  => __( '未启用', 'wp-china-yes' ),
				'state' => 'warn',
			);
			$row_state = 'warn';
		} else {
			$pill      = array(
				'text'  => __( '未安装', 'wp-china-yes' ),
				'state' => 'mute',
			);
			$row_state = '';
		}

		$row_desc    = ! empty( $report['summary'] ) ? (string) $report['summary'] : $spec['short_desc'];
		$can_install = ! function_exists( 'current_user_can' ) || current_user_can( 'install_plugins' );
		$can_act     = ! function_exists( 'current_user_can' ) || current_user_can( 'activate_plugins' );

		if ( $plugin_state['active'] ) {
			$settings_url = ! empty( $report['action_url'] )
				? $report['action_url']
				: ConflictDetector::resolve_companion_admin_url( $spec['plugin_slug'], $spec['plugin_file'] );
			$action_ctl   = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '打开设置', 'wp-china-yes' ),
					'href'    => $settings_url,
					'variant' => 'secondary',
					'size'    => 'sm',
				)
			);
		} elseif ( $plugin_state['installed'] && $can_act ) {
			$action_ctl = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '详情', 'wp-china-yes' ),
					'href'    => $detail_url,
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			) . ' ' . \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '启用', 'wp-china-yes' ),
					'type'    => 'button',
					'variant' => 'secondary',
					'size'    => 'sm',
					'attrs'   => array(
						'data-wpcy-provision-slug' => $spec['plugin_slug'],
						'data-wpcy-provision-name' => $spec['plugin_name'],
						'data-wpcy-suite-state'    => 'installed',
					),
				)
			);
		} elseif ( ! $plugin_state['installed'] && $can_install && $can_act && ConflictDetector::is_companion_installable( $spec['plugin_slug'] ) ) {
			$action_ctl = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '详情', 'wp-china-yes' ),
					'href'    => $detail_url,
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			) . ' ' . \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '安装插件', 'wp-china-yes' ),
					'type'    => 'button',
					'variant' => 'secondary',
					'size'    => 'sm',
					'attrs'   => array(
						'data-wpcy-provision-slug' => $spec['plugin_slug'],
						'data-wpcy-provision-name' => $spec['plugin_name'],
						'data-wpcy-suite-state'    => 'missing',
					),
				)
			);
		} else {
			$action_ctl = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '查看详情', 'wp-china-yes' ),
					'href'    => $detail_url,
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
		}

		$brand_key = (string) ( $spec['brand_icon'] ?? $spec['plugin_slug'] ?? $id );
		$brand_svg = BrandIcons::ui_svg( $brand_key, 'wpcy-brand-svg wpcy-brand-svg--row' );
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => $spec['icon'],
				'icon_html'    => $brand_svg,
				'state'        => $row_state,
				'title'        => $spec['title'],
				'desc'         => $row_desc,
				'pill'         => $pill,
				'control_html' => $action_ctl,
			)
		);
	}
}
