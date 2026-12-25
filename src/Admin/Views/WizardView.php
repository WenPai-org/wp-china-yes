<?php
/**
 * Onboarding wizard screen renderer (`?page=wpcy-onboarding` or `?page=wpcy&view=wizard`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the 3-step onboarding wizard: scene choice, conflict check, and starter bundle.
 */
final class WizardView {

	/**
	 * Render Onboarding wizard screen.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param array<string, mixed> $links    Links map.
	 * @param string               $version  Plugin version string.
	 */
	public static function render( array $settings, array $links, string $version = '4.0.0' ): void {
		$profile                  = (string) ( $settings['profile'] ?? 'domestic' );
		$wl                       = WhiteLabel::resolve( $settings );
		$hide_eco                 = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );
		$home_url                 = KitUi::page_url( 'wpcy' );
		$wl_on                    = ! empty( $wl['enabled'] );
		$brand                    = $wl_on
			? ( '' !== $wl['brand_name'] ? $wl['brand_name'] : __( '站点加速', 'wp-china-yes' ) )
			: WhiteLabel::brand_name( $settings );
		$scan                     = ConflictDetector::scan( null, $wl_on );
		$shell                    = KitUi::shell_args( '', $version, $links, false, $settings );
		$shell['tabs']            = array();
		$shell['head_right_html'] = \Wenpai_Admin_UI::button_html(
			array(
				'label'   => __( '退出向导', 'wp-china-yes' ),
				'href'    => $home_url,
				'variant' => 'ghost',
			)
		);

		$wiz_steps = $hide_eco
			? array(
				__( '选择站点场景', 'wp-china-yes' ),
				__( '环境与冲突检测', 'wp-china-yes' ),
			)
			: array(
				__( '选择站点场景', 'wp-china-yes' ),
				__( '环境与冲突检测', 'wp-china-yes' ),
				__( '装机组件推荐', 'wp-china-yes' ),
			);

		\Wenpai_Admin_Shell::open( $shell );
		\Wenpai_Admin_UI::wizard_open(
			array(
				'steps'   => $wiz_steps,
				'current' => 0,
				'attrs'   => array( 'data-wpcy-wizard-shell' => '1' ),
			)
		);
		echo '<form id="wpcy-wizard-form" class="wenpai-stack" data-wpcy-screen="wizard" data-wpcy-home="' . esc_url( $home_url ) . '">';

		echo '<div data-wpcy-wiz-step="0">';
		echo '<div class="wenpai-wizard__hero">';
		echo '<h1>' . esc_html( sprintf( /* translators: %s: active brand name */ __( '欢迎使用%s', 'wp-china-yes' ), $brand ) ) . '</h1>';
		echo '<p>' . esc_html__( '选择站点部署场景，自动配置推荐加速策略。', 'wp-china-yes' ) . '</p>';
		echo '</div>';
		\Wenpai_Admin_UI::card_open( array( 'tile' => false ) );
		echo '<div class="choice-cards">';
		$scenes     = KitUi::scene_descriptions();
		$scene_meta = array(
			'domestic'    => array(
				'hint' => __( '推荐', 'wp-china-yes' ),
				'caps' => __( '国内全速', 'wp-china-yes' ),
			),
			'crossborder' => array(
				'hint' => '',
				'caps' => __( '仅加速后台', 'wp-china-yes' ),
			),
			'mixed'       => array(
				'hint' => '',
				'caps' => __( '按需分流', 'wp-china-yes' ),
			),
		);
		foreach ( $scenes as $key => $info ) {
			$is_on = $profile === $key;
			$cls   = $is_on ? 'choice is-on' : 'choice';
			$meta  = $scene_meta[ $key ] ?? array(
				'hint' => '',
				'caps' => '',
			);
			echo '<label class="' . esc_attr( $cls ) . '"><input type="radio" name="profile" value="' . esc_attr( $key ) . '"';
			checked( $is_on );
			echo '><span class="choice__body"><span class="choice__title"><span class="t">' . esc_html( $info[0] ) . '</span>';
			if ( '' !== $meta['hint'] ) {
				$hint_pill = \Wenpai_Admin_UI::pill_html(
					array(
						'text'  => $meta['hint'],
						'state' => 'ok',
					)
				);
				echo $hint_pill; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit pill_html.
			}
			echo '</span><span class="d">' . esc_html( $info[1] ) . '</span></span>';
			if ( '' !== $meta['caps'] ) {
				echo '<span class="choice__meta">' . esc_html( $meta['caps'] ) . '</span>';
			}
			echo '</label>';
		}
		echo '</div>';
		AgentViewHelpers::render_mode_selector_row( $settings, false, true );
		\Wenpai_Admin_UI::card_foot(
			array(
				'start'     => true,
				'meta_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '跳过向导', 'wp-china-yes' ),
						'href'    => $home_url,
						'variant' => 'ghost',
					)
				),
				'actions'   => array(
					array(
						'label'   => __( '下一步：环境检测', 'wp-china-yes' ),
						'type'    => 'button',
						'variant' => 'primary',
						'attrs'   => array( 'data-wpcy-wiz-goto' => '1' ),
					),
				),
			)
		);
		\Wenpai_Admin_UI::card_close();
		echo '</div>';

		echo '<div data-wpcy-wiz-step="1" hidden>';
		echo '<div class="wenpai-wizard__hero">';
		echo '<h1>' . esc_html__( '环境与冲突检测', 'wp-china-yes' ) . '</h1>';
		echo '<p>' . esc_html( $wl_on ? __( '核查同类改写插件与配套扩展组件的协同状态。', 'wp-china-yes' ) : __( '核查同类改写插件与文派生态组件的协同状态。', 'wp-china-yes' ) ) . '</p>';
		echo '</div>';
		\Wenpai_Admin_UI::card_open( array( 'tile' => false ) );
		DiagnoseView::render_conflict_and_synergy_rows( $scan, $wl_on );
		\Wenpai_Admin_UI::card_foot(
			array(
				'start'     => true,
				'meta_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '上一步', 'wp-china-yes' ),
						'type'    => 'button',
						'variant' => 'ghost',
						'attrs'   => array( 'data-wpcy-wiz-goto' => '0' ),
					)
				),
				'actions'   => array(
					$hide_eco
						? array(
							'label'   => __( '应用方案并进入概览', 'wp-china-yes' ),
							'type'    => 'submit',
							'variant' => 'primary',
						)
						: array(
							'label'   => __( '下一步：装机推荐', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'primary',
							'attrs'   => array( 'data-wpcy-wiz-goto' => '2' ),
						),
				),
			)
		);
		\Wenpai_Admin_UI::card_close();
		echo '</div>';

		if ( ! $hide_eco ) {
			echo '<div data-wpcy-wiz-step="2" hidden>';
			echo '<div class="wenpai-wizard__hero">';
			echo '<h1>' . esc_html__( '装机组件推荐', 'wp-china-yes' ) . '</h1>';
			echo '<p>' . esc_html( sprintf( /* translators: %s: active brand name */ __( '按需开启常用开源组件，启用后自动与%s协同。', 'wp-china-yes' ), $brand ) ) . '</p>';
			echo '</div>';
			\Wenpai_Admin_UI::card_open( array( 'tile' => false ) );
			$starters = ConflictDetector::wizard_starter_items( $profile, $wl_on );
			foreach ( $starters as $starter ) {
				$slug      = $starter['slug'];
				$pstate    = ServiceCatalog::detect_companion_plugin( $starter['file'], $slug );
				$brand_svg = BrandIcons::ui_svg( $slug, 'wpcy-brand-svg wpcy-brand-svg--row' );
				if ( $pstate['active'] ) {
					\Wenpai_Admin_UI::row(
						array(
							'icon'         => $starter['icon'],
							'icon_html'    => $brand_svg,
							'state'        => 'ok',
							'title'        => $starter['name'],
							'tip'          => $starter['short_desc'],
							'pill'         => array(
								'text'  => __( '已启用', 'wp-china-yes' ),
								'state' => 'ok',
							),
							'control_html' => KitUi::switch_control( 'suite_done_' . $slug, true, true, array(), false ),
						)
					);
				} else {
					$rec_dom   = in_array( $slug, array( 'wpavatar', 'wpslug', 'wpbridge' ), true ) ? '1' : '0';
					$rec_cross = in_array( $slug, array( 'wpslug', 'wp-chinese-converter' ), true ) ? '1' : '0';
					$rec_mixed = in_array( $slug, array( 'wpavatar', 'wpslug', 'wpbridge' ), true ) ? '1' : '0';
					$checked   = $pstate['installed'] || $starter['recommended'];
					$pill      = $pstate['installed']
						? array(
							'text'  => __( '已安装待启用', 'wp-china-yes' ),
							'state' => 'warn',
						)
						: ( $starter['recommended']
							? array(
								'text'  => __( '场景推荐', 'wp-china-yes' ),
								'state' => 'ok',
							)
							: array(
								'text'  => __( '按需选装', 'wp-china-yes' ),
								'state' => 'mute',
							) );
					\Wenpai_Admin_UI::row(
						array(
							'icon'         => $starter['icon'],
							'icon_html'    => $brand_svg,
							'state'        => $pstate['installed'] ? 'warn' : '',
							'title'        => $starter['name'],
							'tip'          => $starter['short_desc'],
							'pill'         => $pill,
							'attrs'        => array( 'data-wpcy-starter-row' => $slug ),
							'control_html' => KitUi::switch_control(
								'suite_slug',
								$checked,
								false,
								array(
									'data-wpcy-starter-slug' => $slug,
									'data-wpcy-installed' => $pstate['installed'] ? '1' : '0',
									'data-wpcy-rec-domestic' => $rec_dom,
									'data-wpcy-rec-crossborder' => $rec_cross,
									'data-wpcy-rec-mixed' => $rec_mixed,
								),
								false
							),
						)
					);
				}
			}
			\Wenpai_Admin_UI::card_foot(
				array(
					'start'     => true,
					'meta_html' => \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '上一步', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'ghost',
							'attrs'   => array( 'data-wpcy-wiz-goto' => '1' ),
						)
					),
					'actions'   => array(
						array(
							'label'   => __( '仅保存加速配置', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'secondary',
							'attrs'   => array( 'data-wpcy-wiz-skip-suite' => '1' ),
						),
						array(
							'label'   => __( '应用方案并配置组件', 'wp-china-yes' ),
							'type'    => 'submit',
							'variant' => 'primary',
							'attrs'   => array( 'data-wpcy-wiz-submit' => '1' ),
						),
					),
				)
			);
			\Wenpai_Admin_UI::card_close();
			echo '</div>';
		}

		echo '</form>';
		\Wenpai_Admin_UI::wizard_close();
		\Wenpai_Admin_Shell::close( $shell );
	}
}
