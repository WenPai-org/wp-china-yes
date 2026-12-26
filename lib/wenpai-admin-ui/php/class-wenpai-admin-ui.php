<?php
/**
 * Markup helpers for kit surfaces (tile, pill, notice, card, …).
 *
 * @package Wenpai_Admin_UI
 * @since 0.3.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/traits/trait-wenpai-admin-ui-primitives.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-primitives-helpers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-layout.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-navigation.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-data.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-data-helpers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-widgets.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-widgets-helpers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-patterns.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-patterns-helpers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-overview.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-core-helpers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-dev-audit.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-affiliated-catalog.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-affiliated.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-unlock-gate.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-ecosystem-services.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-wallet.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-control-mode.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-multisite.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-multisite-pickers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-help-telemetry.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-forms.php';

if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
	/**
	 * Static HTML helpers. foo() echoes, foo_html() returns the same string.
	 */
	class Wenpai_Admin_UI {
		use Wenpai_Admin_UI_Core_Helpers;
		use Wenpai_Admin_UI_Dev_Audit;
		use Wenpai_Admin_UI_Primitives;
		use Wenpai_Admin_UI_Primitives_Helpers;
		use Wenpai_Admin_UI_Layout;
		use Wenpai_Admin_UI_Navigation;
		use Wenpai_Admin_UI_Data;
		use Wenpai_Admin_UI_Data_Helpers;
		use Wenpai_Admin_UI_Widgets;
		use Wenpai_Admin_UI_Widgets_Helpers;
		use Wenpai_Admin_UI_Patterns;
		use Wenpai_Admin_UI_Patterns_Helpers;
		use Wenpai_Admin_UI_Overview;
		use Wenpai_Admin_UI_Affiliated_Catalog;
		use Wenpai_Admin_UI_Affiliated;
		use Wenpai_Admin_UI_Unlock_Gate;
		use Wenpai_Admin_UI_Ecosystem_Services;
		use Wenpai_Admin_UI_Wallet;
		use Wenpai_Admin_UI_Control_Mode;
		use Wenpai_Admin_UI_Multisite;
		use Wenpai_Admin_UI_Multisite_Pickers;
		use Wenpai_Admin_UI_Help_Telemetry;
		use Wenpai_Admin_UI_Forms;

		/**
		 * Tile / pill / notice states from the interface.
		 *
		 * @var string[]
		 */
		private static $tile_states = array( '', 'ok', 'warn', 'bad', 'accent' );

		/**
		 * Pill states. mute is pill-only.
		 *
		 * @var string[]
		 */
		private static $pill_states = array( '', 'ok', 'warn', 'bad', 'mute' );

		/**
		 * Progressbar states (Track E / E14). Ban ProgressCard.
		 *
		 * @var string[]
		 */
		private static $progress_states = array( '', 'warn', 'bad' );

		/**
		 * Notice levels.
		 *
		 * @var string[]
		 */
		private static $notice_levels = array( 'info', 'ok', 'warn', 'bad' );

		/**
		 * Button variants.
		 *
		 * @var string[]
		 */
		private static $button_variants = array( 'primary', 'secondary', 'ghost', 'danger' );

		/**
		 * Dashboard widget ids already registered by dashboard_widget() (0.8).
		 * Repeat calls with the same id are ignored so the helper is idempotent.
		 *
		 * @var array<string, bool>
		 */
		private static $dashboard_widgets = array();

		/**
		 * Filter caller HTML: post tags plus kit icon SVG, or SVG only.
		 *
		 * Same allowlist Settings used to keep as private kses(). Without
		 * wp_kses (outside WP) the string is escaped.
		 *
		 * @param string $html    Caller HTML.
		 * @param string $context 'svg', 'post', 'control' (post + form controls),
		 *                        'chart' (post + canvas and svg text) or 'logo'
		 *                        (kit SVG plus img with src/alt/width/height/class/
		 *                        loading/decoding only: brand marks).
		 * @return string
		 */
		public static function kses( $html, $context ) {
			if ( ! function_exists( 'wp_kses' ) ) {
				return esc_html( $html );
			}
			$svg   = array(
				'svg'            => array(
					'class'               => true,
					'viewbox'             => true,
					'width'               => true,
					'height'              => true,
					'fill'                => true,
					'stroke'              => true,
					'stroke-width'        => true,
					'stroke-linecap'      => true,
					'stroke-linejoin'     => true,
					'aria-hidden'         => true,
					'focusable'           => true,
					'role'                => true,
					'xmlns'               => true,
					'preserveaspectratio' => true,
				),
				'g'              => array(
					'fill'      => true,
					'stroke'    => true,
					'transform' => true,
				),
				'path'           => array(
					'd'               => true,
					'fill'            => true,
					'fill-rule'       => true,
					'clip-rule'       => true,
					'stroke'          => true,
					'stroke-width'    => true,
					'stroke-linecap'  => true,
					'stroke-linejoin' => true,
				),
				'circle'         => array(
					'cx' => true,
					'cy' => true,
					'r'  => true,
				),
				'ellipse'        => array(
					'cx' => true,
					'cy' => true,
					'rx' => true,
					'ry' => true,
				),
				'rect'           => array(
					'x'      => true,
					'y'      => true,
					'width'  => true,
					'height' => true,
					'rx'     => true,
					'ry'     => true,
				),
				'line'           => array(
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				),
				'polyline'       => array( 'points' => true ),
				'polygon'        => array( 'points' => true ),
				'title'          => array(),
				'defs'           => array(),
				'lineargradient' => array(
					'id' => true,
					'x1' => true,
					'y1' => true,
					'x2' => true,
					'y2' => true,
				),
				'stop'           => array(
					'offset'       => true,
					'stop-color'   => true,
					'stop-opacity' => true,
				),
			);
			$paint = array(
				'fill'            => true,
				'fill-opacity'    => true,
				'fill-rule'       => true,
				'opacity'         => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-opacity'  => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'transform'       => true,
			);
			foreach ( array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'lineargradient', 'stop' ) as $tag ) {
				$svg[ $tag ] = array_merge( $svg[ $tag ], $paint );
			}
			if ( 'logo' === $context ) {
				$svg['img'] = array_fill_keys( array( 'src', 'alt', 'width', 'height', 'class', 'loading', 'decoding' ), true );
				return wp_kses( $html, $svg );
			}
			$allowed = 'svg' === $context ? $svg : array_merge( wp_kses_allowed_html( 'post' ), $svg );
			if ( 'svg' !== $context && isset( $allowed['span'] ) && is_array( $allowed['span'] ) ) {
				$allowed['span']['aria-hidden'] = true;
			}
			if ( 'control' === $context || 'pane' === $context ) {
				$allowed = array_merge( $allowed, self::control_tags() );
			}
			if ( 'chart' === $context || 'pane' === $context ) {
				$allowed = array_merge( $allowed, self::chart_tags( $paint ) );
				foreach ( array( 'path', 'line', 'polyline', 'polygon', 'circle', 'ellipse', 'rect' ) as $tag ) {
					$allowed[ $tag ]['vector-effect'] = true;
				}
			}
			if ( 'svg' !== $context && self::dev_audit_enabled() ) {
				$dev_attrs = array(
					'data-wenpai-src'        => true,
					'data-wenpai-ui'         => true,
					'data-wenpai-option'     => true,
					'data-wenpai-render-src' => true,
					'data-wenpai-field-src'  => true,
				);
				foreach ( $allowed as $tag => $tag_attrs ) {
					if ( is_array( $tag_attrs ) ) {
						$allowed[ $tag ] = array_merge( $tag_attrs, $dev_attrs );
					}
				}
			}
			return wp_kses( $html, $allowed );
		}
	}
}
