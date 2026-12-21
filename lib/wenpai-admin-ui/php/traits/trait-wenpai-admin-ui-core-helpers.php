<?php
/**
 * KSES tag helpers, attribute builders, icon rendering, and UI string helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Core_Helpers', false ) ) {
	/**
	 * KSES tag helpers, attribute builders, icon rendering, and UI string helpers.
	 */
	trait Wenpai_Admin_UI_Core_Helpers {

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
			$html        = '';
			$has_dev_src = false;
			$has_dev_ui  = false;
			if ( isset( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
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
					if ( 'data-wenpai-src' === $name ) {
						$has_dev_src = true;
					} elseif ( 'data-wenpai-ui' === $name ) {
						$has_dev_ui = true;
					}
					$bool = ( true === $value || '' === $value || ( 'hidden' === $name && $value ) );
					if ( $bool ) {
						$html .= ' ' . $name;
						continue;
					}
					$html .= ' ' . $name . '="' . esc_attr( is_scalar( $value ) ? (string) $value : '' ) . '"';
				}
			}
			if ( ! $has_dev_src && ! in_array( 'data-wenpai-src', $skip, true ) && self::dev_audit_enabled() ) {
				$omit_ui = $has_dev_ui || in_array( 'data-wenpai-ui', $skip, true );
				$html   .= self::dev_audit_attrs( $omit_ui ? false : '' );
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
		 * Whether white-label link hiding is active for official Wenpai links.
		 *
		 * @param array $args Optional context args ('whitelabel', 'slug').
		 * @return bool
		 */
		public static function whitelabel_hide_links( $args = array() ) {
			$args = is_array( $args ) ? $args : array();
			$slug = isset( $args['slug'] ) && is_string( $args['slug'] ) ? sanitize_key( $args['slug'] ) : '';
			$hide = ! empty( $args['whitelabel'] )
				|| ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );

			if ( function_exists( 'apply_filters' ) ) {
				$wl_defaults = array(
					'active'     => $hide,
					'hide_links' => $hide,
				);
				$wl_config   = apply_filters( 'wenpai_admin_ui_whitelabel_config', $wl_defaults, $slug, $args );
				if ( is_array( $wl_config ) && ( ! empty( $wl_config['hide_links'] ) || ! empty( $wl_config['active'] ) ) ) {
					$hide = true;
				}

				$display_defaults = array(
					'brand'      => '',
					'whitelabel' => false,
					'hide_links' => false,
				);
				$display          = apply_filters( 'wenpai_plugin_display', $display_defaults, $slug ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide display contract defined in docs/design/wenpai-admin-ui/display-names.md.
				if ( is_array( $display ) && ( ! empty( $display['hide_links'] ) || ! empty( $display['whitelabel'] ) ) ) {
					$hide = true;
				}
			}

			return $hide;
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
