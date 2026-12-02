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
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-layout.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-navigation.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-data.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-widgets.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-patterns.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-ui-overview.php';

if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
	/**
	 * Static HTML helpers. foo() echoes, foo_html() returns the same string.
	 */
	class Wenpai_Admin_UI {

		use Wenpai_Admin_UI_Primitives;
		use Wenpai_Admin_UI_Layout;
		use Wenpai_Admin_UI_Navigation;
		use Wenpai_Admin_UI_Data;
		use Wenpai_Admin_UI_Widgets;
		use Wenpai_Admin_UI_Patterns;
		use Wenpai_Admin_UI_Overview;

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
			if ( 'control' === $context || 'pane' === $context ) {
				$allowed = array_merge( $allowed, self::control_tags() );
			}
			if ( 'chart' === $context || 'pane' === $context ) {
				$allowed = array_merge( $allowed, self::chart_tags( $paint ) );
				foreach ( array( 'path', 'line', 'polyline', 'polygon', 'circle', 'ellipse', 'rect' ) as $tag ) {
					$allowed[ $tag ]['vector-effect'] = true;
				}
			}
			return wp_kses( $html, $allowed );
		}

		/**
		 * Form controls for kses( …, 'control' ): what Settings::render_control_html()
		 * prints (switch, inputs, selects, textareas) plus the kit's data-* and aria-* hooks.
		 *
		 * @return array<string, array<string, bool>>
		 */
		private static function control_tags() {
			$common = array_fill_keys(
				array( 'class', 'id', 'role', 'hidden', 'inert', 'title', 'dir', 'lang', 'tabindex', 'style', 'data-*', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-invalid', 'aria-checked', 'aria-selected', 'aria-disabled', 'aria-expanded', 'aria-controls', 'aria-live', 'aria-busy', 'aria-required', 'aria-pressed', 'aria-valuenow', 'aria-valuemin', 'aria-valuemax', 'aria-valuetext' ),
				true
			);
			$tags   = array(
				'a'        => array_fill_keys( array( 'href', 'target', 'rel' ), true ),
				'span'     => array(),
				'div'      => array(),
				'label'    => array( 'for' => true ),
				'input'    => array_fill_keys( array( 'type', 'name', 'value', 'checked', 'disabled', 'readonly', 'required', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'placeholder', 'autocomplete', 'inputmode', 'size', 'list', 'multiple', 'accept', 'form', 'spellcheck' ), true ),
				'select'   => array_fill_keys( array( 'name', 'disabled', 'required', 'multiple', 'size', 'autocomplete', 'form' ), true ),
				'option'   => array_fill_keys( array( 'value', 'selected', 'disabled', 'label' ), true ),
				'optgroup' => array_fill_keys( array( 'label', 'disabled' ), true ),
				'textarea' => array_fill_keys( array( 'name', 'rows', 'cols', 'disabled', 'readonly', 'required', 'placeholder', 'maxlength', 'spellcheck', 'autocomplete', 'wrap' ), true ),
				'button'   => array_fill_keys( array( 'type', 'name', 'value', 'disabled', 'form' ), true ),
				'form'     => array_fill_keys( array( 'method', 'action', 'enctype', 'target' ), true ),
				'fieldset' => array_fill_keys( array( 'disabled', 'name' ), true ),
				'legend'   => array(),
				'noscript' => array(),
			);
			foreach ( $tags as $tag => $attrs ) {
				$tags[ $tag ] = array_merge( $common, $attrs );
			}
			return $tags;
		}

		/**
		 * Extra tags for kses( …, 'chart' ): what a chart_frame() plot needs on top
		 * of post tags and kit SVG. canvas for script-drawn charts, svg text labels.
		 *
		 * @param array<string, bool> $paint SVG paint attributes shared with kses().
		 * @return array<string, array<string, bool>>
		 */
		private static function chart_tags( array $paint ) {
			$text = array_merge(
				$paint,
				array_fill_keys( array( 'class', 'x', 'y', 'dx', 'dy', 'text-anchor', 'dominant-baseline', 'font-size' ), true )
			);
			return array(
				'canvas' => array_fill_keys( array( 'class', 'id', 'width', 'height', 'role', 'aria-label', 'aria-hidden', 'data-*' ), true ),
				'text'   => $text,
				'tspan'  => $text,
			);
		}

		/**
		 * Echo already-escaped helper HTML.
		 *
		 * @param string $html Markup from *_html().
		 */
		private static function emit( $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit-escaped.
		}

		/**
		 * Brand mark slot shared by row() and log_list(): 'logo' (one or two
		 * characters) or 'logo_html' (svg / img, kses logo; wins), printed as
		 * span.wenpai-logo. '' when neither key is set.
		 *
		 * @param array  $args Helper args or item.
		 * @param string $size ''|sm|xs.
		 * @return string
		 */
		private static function logo_slot( array $args, $size ) {
			$inner = isset( $args['logo_html'] ) ? self::kses( (string) $args['logo_html'], 'logo' ) : '';
			if ( '' === $inner && isset( $args['logo'] ) ) {
				$inner = esc_html( (string) $args['logo'] );
			}
			if ( '' === $inner ) {
				return '';
			}
			return '<span class="' . esc_attr( self::classes( array( 'wenpai-logo', '' !== $size ? 'wenpai-logo--' . $size : '' ) ) ) . '">' . $inner . '</span>';
		}

		/**
		 * Pill arguments from a pattern item: label/tone, or pill()'s own text/state.
		 *
		 * @param array $pill Caller pill.
		 * @return array
		 */
		private static function pill_args( array $pill ) {
			$text  = isset( $pill['label'] ) ? $pill['label'] : ( isset( $pill['text'] ) ? $pill['text'] : ( isset( $pill[0] ) ? $pill[0] : '' ) );
			$state = isset( $pill['tone'] ) ? $pill['tone'] : ( isset( $pill['state'] ) ? $pill['state'] : ( isset( $pill[1] ) ? $pill[1] : '' ) );
			return array(
				'text'  => (string) $text,
				'state' => (string) $state,
			);
		}

		/**
		 * One kit string: $args['strings'][ $key ], then the Settings default, then $fallback.
		 *
		 * The UI helpers have no instance to carry strings, so a caller passes its
		 * translated copy per call; the Settings defaults keep the wording in one place.
		 *
		 * @param array  $args     Helper args with optional strings.
		 * @param string $key      String key (strings.json).
		 * @param string $fallback Used when Settings is not loaded.
		 * @return string
		 */
		private static function ui_string( array $args, $key, $fallback ) {
			if ( isset( $args['strings'] ) && is_array( $args['strings'] ) && isset( $args['strings'][ $key ] ) && '' !== (string) $args['strings'][ $key ] ) {
				return (string) $args['strings'][ $key ];
			}
			if ( class_exists( 'Wenpai_Admin_Settings', false ) ) {
				$defaults = Wenpai_Admin_Settings::default_strings();
				if ( isset( $defaults[ $key ] ) ) {
					return (string) $defaults[ $key ];
				}
			}
			return $fallback;
		}

		/**
		 * Coerce $args to an array.
		 *
		 * @param mixed  $args  Caller args.
		 * @param string $where Function name for _doing_it_wrong.
		 * @return array
		 */
		private static function args( $args, $where ) {
			if ( is_array( $args ) ) {
				return $args;
			}
			self::doing_it_wrong( 'Arguments must be an array.', $where );
			return array();
		}

		/**
		 * Normalize a state token.
		 *
		 * @param mixed    $value         Caller value.
		 * @param string[] $allowed       Allowed tokens.
		 * @param string   $fallback      Fallback.
		 * @param string   $where         Function name.
		 * @param bool     $mute_to_empty tile(): mute becomes ''.
		 * @return string
		 */
		private static function state( $value, array $allowed, $fallback, $where, $mute_to_empty = false ) {
			$value = is_scalar( $value ) ? (string) $value : '';
			if ( $mute_to_empty && 'mute' === $value ) {
				return '';
			}
			if ( in_array( $value, $allowed, true ) ) {
				return $value;
			}
			self::doing_it_wrong( sprintf( 'Invalid state 「%s」.', $value ), $where );
			return $fallback;
		}

		/**
		 * Heading level 1–6, default 2.
		 *
		 * @param mixed  $heading Caller value.
		 * @param string $where   Function name.
		 * @return int
		 */
		private static function heading( $heading, $where ) {
			$level = (int) $heading;
			if ( $level < 1 || $level > 6 ) {
				self::doing_it_wrong( 'heading must be 1–6.', $where );
				return 2;
			}
			return $level;
		}

		/**
		 * Extra class string from args['class'].
		 *
		 * @param array $args Args.
		 * @return string
		 */
		private static function extra_class( array $args ) {
			if ( ! isset( $args['class'] ) ) {
				return '';
			}
			if ( is_array( $args['class'] ) ) {
				return implode( ' ', $args['class'] );
			}
			return (string) $args['class'];
		}

		/**
		 * Join sanitized class names, dropping empties.
		 *
		 * @param array $parts Class fragments (strings or arrays).
		 * @return string
		 */
		private static function classes( array $parts ) {
			$out = array();
			foreach ( $parts as $p ) {
				$list = is_array( $p ) ? $p : preg_split( '/\s+/', trim( (string) $p ) );
				foreach ( (array) $list as $c ) {
					$c = sanitize_html_class( (string) $c );
					if ( '' !== $c && ! in_array( $c, $out, true ) ) {
						$out[] = $c;
					}
				}
			}
			return implode( ' ', $out );
		}

		/**
		 * Extra attributes: id, data-*, aria-*, role, hidden.
		 *
		 * @param array    $args Args with optional attrs.
		 * @param string[] $skip Names already printed.
		 * @return string
		 */
		private static function extra_attrs( array $args, array $skip = array() ) {
			if ( ! isset( $args['attrs'] ) || ! is_array( $args['attrs'] ) ) {
				return '';
			}
			$html = '';
			foreach ( $args['attrs'] as $name => $value ) {
				$name = strtolower( (string) $name );
				if ( in_array( $name, $skip, true ) ) {
					continue;
				}
				$ok = ( 'id' === $name || 'role' === $name || 'hidden' === $name
					|| 0 === strpos( $name, 'data-' ) || 0 === strpos( $name, 'aria-' ) );
				if ( ! $ok ) {
					continue;
				}
				if ( false === $value || null === $value ) {
					continue;
				}
				$bool = ( true === $value || '' === $value || ( 'hidden' === $name && $value ) );
				if ( $bool ) {
					$html .= ' ' . $name;
					continue;
				}
				$html .= ' ' . $name . '="' . esc_attr( is_scalar( $value ) ? (string) $value : '' ) . '"';
			}
			return $html;
		}

		/**
		 * ' id="…"' from $args[ $key ], or ''.
		 *
		 * @param array  $args Args.
		 * @param string $key  Arg holding the id.
		 * @return string
		 */
		private static function id_attr( array $args, $key ) {
			if ( ! isset( $args[ $key ] ) || '' === (string) $args[ $key ] ) {
				return '';
			}
			return ' id="' . esc_attr( (string) $args[ $key ] ) . '"';
		}

		/**
		 * Read keyed or positional item fields.
		 *
		 * @param array    $item Caller item.
		 * @param string[] $keys Field names in positional order.
		 * @return array
		 */
		private static function item_kv( array $item, array $keys ) {
			$out = array();
			foreach ( $keys as $i => $k ) {
				if ( array_key_exists( $k, $item ) ) {
					$out[ $k ] = $item[ $k ];
				} elseif ( array_key_exists( $i, $item ) ) {
					$out[ $k ] = $item[ $i ];
				} else {
					$out[ $k ] = '';
				}
			}
			return $out;
		}

		/**
		 * Inline SVG for a known icon name. Unknown names return ''.
		 *
		 * Icons::svg() falls back to info; helpers must not.
		 *
		 * @param string $name Icon name.
		 * @return string
		 */
		private static function icon_svg( $name ) {
			if ( ! class_exists( 'Wenpai_Admin_Icons', false ) || ! Wenpai_Admin_Icons::has( $name ) ) {
				return '';
			}
			return Wenpai_Admin_Icons::svg( (string) $name );
		}

		/**
		 * Developer notice, only with WP_DEBUG on.
		 *
		 * @param string $message Message.
		 * @param string $where   Function to name.
		 */
		private static function doing_it_wrong( $message, $where ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( '_doing_it_wrong' ) ) {
				_doing_it_wrong( $where, $message, '0.3.4' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain developer text; core escapes it when displaying.
			}
		}
	}
}
