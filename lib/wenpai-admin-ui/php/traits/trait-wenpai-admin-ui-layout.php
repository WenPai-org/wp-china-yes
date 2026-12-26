<?php
/**
 * Native screen modules, section titles, rows, next/empty states, stat area, progressbar, and button.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-layout-metrics.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Layout', false ) ) {
	/**
	 * Native screen modules, section titles, rows, next/empty states, stat area, progressbar, and button.
	 */
	trait Wenpai_Admin_UI_Layout {

		use Wenpai_Admin_UI_Layout_Metrics;

		/**
		 * Echo a media-library column cell (pill + one-line key).
		 *
		 * @param array $args Arguments.
		 */
		public static function native_column( $args = array() ) {
			self::emit( self::native_column_html( $args ) );
		}

		/**
		 * Return column cell markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $pill Pill arguments (text, state).
		 *     @type string $code Optional object key shown as one-line code chip.
		 *     @type string $meta Optional extra meta line.
		 * }
		 * @return string
		 */
		public static function native_column_html( $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::native_column' );
			$html = '<div class="wenpai-native wenpai-native-col">';
			if ( isset( $args['pill'] ) && is_array( $args['pill'] ) ) {
				$html .= self::pill_html( $args['pill'] );
			}
			if ( isset( $args['code'] ) && '' !== (string) $args['code'] ) {
				$html .= '<code>' . esc_html( (string) $args['code'] ) . '</code>';
			}
			if ( isset( $args['meta'] ) && '' !== (string) $args['meta'] ) {
				$html .= '<span class="meta">' . esc_html( (string) $args['meta'] ) . '</span>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo an attachment metabox body (status + lines + actions + note).
		 *
		 * @param array $args Arguments.
		 */
		public static function native_metabox( $args = array() ) {
			self::emit( self::native_metabox_html( $args ) );
		}

		/**
		 * Return metabox body markup. Product registers the metabox itself.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $pill    Status pill arguments.
		 *     @type array  $lines   array of array{ kind: meta|code|link, text, href? }.
		 *     @type array  $actions Button argument arrays (href renders <a>).
		 *     @type string $note    Closing warning sentence.
		 * }
		 * @return string
		 */
		public static function native_metabox_html( $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::native_metabox' );
			$html = '<div class="wenpai-native wenpai-native-metabox">';
			if ( isset( $args['pill'] ) && is_array( $args['pill'] ) ) {
				$html .= '<div class="head">' . self::pill_html( $args['pill'] ) . '</div>';
			}
			$lines = isset( $args['lines'] ) && is_array( $args['lines'] ) ? $args['lines'] : array();
			foreach ( $lines as $line ) {
				if ( ! is_array( $line ) ) {
					continue;
				}
				$kind = isset( $line['kind'] ) ? (string) $line['kind'] : 'meta';
				$text = isset( $line['text'] ) ? (string) $line['text'] : '';
				if ( 'code' === $kind ) {
					$html .= '<p class="meta"><code>' . esc_html( $text ) . '</code></p>';
				} elseif ( 'link' === $kind && ! empty( $line['href'] ) ) {
					$html .= '<p class="meta"><a href="' . esc_url( (string) $line['href'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a></p>';
				} else {
					$html .= '<p class="meta">' . esc_html( $text ) . '</p>';
				}
			}
			$actions = isset( $args['actions'] ) && is_array( $args['actions'] ) ? $args['actions'] : array();
			if ( array() !== $actions ) {
				$html .= '<div class="actions">';
				foreach ( $actions as $btn ) {
					if ( is_array( $btn ) ) {
						$html .= self::button_html( $btn );
					}
				}
				$html .= '</div>';
			}
			if ( isset( $args['note'] ) && '' !== (string) $args['note'] ) {
				$html .= '<p class="meta">' . esc_html( (string) $args['note'] ) . '</p>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo a section title.
		 *
		 * @param array $args Arguments.
		 */
		public static function section_title( $args = array() ) {
			self::emit( self::section_title_html( $args ) );
		}

		/**
		 * Return section title markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title     Title.
		 *     @type string $desc      Optional description.
		 *     @type string $desc_html Optional description HTML (kses post), wins over $desc.
		 *     @type string $tip       Optional on-demand ? help popover text beside title (0.15.0+).
		 *     @type string $tip_html  Optional on-demand ? help popover HTML (kses post).
		 *     @type int    $heading   Level, default 2.
		 *     @type string $class     Extra classes on the heading.
		 *     @type array  $attrs     Extra attributes on the heading.
		 * }
		 * @return string
		 */
		public static function section_title_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::section_title' );
			$heading = self::heading( isset( $args['heading'] ) ? $args['heading'] : 2, 'Wenpai_Admin_UI::section_title' );
			$title   = isset( $args['title'] ) ? (string) $args['title'] : '';
			$tip     = self::item_tip_html( $args, $title );
			$class   = self::classes( array( 'section-title', self::extra_class( $args ) ) );
			$ctl     = isset( $args['control_html'] ) && is_scalar( $args['control_html'] ) && '' !== trim( (string) $args['control_html'] )
				? '<span class="section-title__ctl">' . self::kses( (string) $args['control_html'], 'control' ) . '</span>'
				: '';
			$html    = '<h' . $heading . ' class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . esc_html( $title ) . $tip . $ctl . '</h' . $heading . '>';
			if ( isset( $args['desc_html'] ) && '' !== (string) $args['desc_html'] ) {
				$html .= '<p class="section-desc">' . self::kses( (string) $args['desc_html'], 'post' ) . '</p>';
			} elseif ( isset( $args['desc'] ) && '' !== (string) $args['desc'] ) {
				$html .= '<p class="section-desc">' . esc_html( (string) $args['desc'] ) . '</p>';
			}
			return $html;
		}

		/**
		 * Echo a status row.
		 *
		 * @param array $args Arguments.
		 */
		public static function row( $args = array() ) {
			self::emit( self::row_html( $args ) );
		}

		/**
		 * Return status row markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title      .t text.
		 *     @type string $title_html .t HTML (kses post), wins over title: name plus
		 *                              a pill and a version, e.g. 「GEO <pill>核心</pill> v1.2」.
		 *     @type string $desc       .d text.
		 *     @type string $desc_html  .d HTML (kses post), wins over desc.
		 *     @type bool   $desc_is_url The description is a URL or path: .d.is-url, no
		 *                              46ch cap, breaks anywhere. Default false.
		 *     @type string $icon       Tile or bare icon name.
		 *     @type string $state      Icon/tile state.
		 *     @type string $icon_style 'tile'|'bare'|'none' (0.15.0+). Inherits Shell row_icon_style when omitted.
		 *     @type string $tip        Optional on-demand ? help popover text beside title (non-link rows only).
		 *     @type string $tip_html   Optional on-demand ? help popover HTML (kses post).
		 *     @type string $logo       Brand mark text (one or two characters) instead of the tile.
		 *     @type string $logo_html  Brand mark svg / img (kses logo) instead of the tile;
		 *                              wins over logo. A brand mark says who, the tile says state.
		 *     @type array  $pill       array( text, state ) or keyed.
		 *     @type string $title_id   id on .t, for the control's aria-labelledby.
		 *     @type string $desc_id    id on .d, for the control's aria-describedby.
		 *     @type string $right_html Extra .r HTML (kses post: form controls are stripped).
		 *     @type string $control_html Control row: control in .r, kses with form
		 *                                controls kept (e.g. $fw->render_control_html()).
		 *                                Outputs a bare .simple-row; href is ignored.
		 *     @type string $href       Whole row is a link (.is-action); else .is-static.
		 *     @type string $class      Extra classes.
		 *     @type array  $attrs      Extra attributes.
		 * }
		 * @return string
		 */
		public static function row_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::row' );
			$href    = isset( $args['href'] ) ? (string) $args['href'] : '';
			$control = array_key_exists( 'control_html', $args );
			if ( $control && '' !== $href ) {
				self::doing_it_wrong( 'row control_html and href cannot be combined; href is ignored.', 'Wenpai_Admin_UI::row' );
				$href = '';
			}
			$mod        = '' !== $href ? 'is-action' : 'is-static';
			$mod        = $control ? '' : $mod;
			$icon_style = self::resolve_icon_style( $args, true, 'Wenpai_Admin_UI::row' );
			$tile       = self::logo_slot( $args, '' );
			$used_bare  = false;
			if ( '' === $tile ) {
				$tile      = self::row_icon_html( $args, $icon_style );
				$used_bare = 'bare' === $icon_style && '' !== $tile;
			}
			$row_icon_cls = $used_bare ? 'simple-row--bare' : ( '' === $tile ? 'simple-row--no-icon' : '' );
			$class        = self::classes( array( 'simple-row', $mod, $row_icon_cls, self::extra_class( $args ) ) );
			$tip          = '';
			if ( ( isset( $args['tip'] ) && '' !== (string) $args['tip'] ) || ( isset( $args['tip_html'] ) && '' !== (string) $args['tip_html'] ) ) {
				if ( '' !== $href ) {
					self::doing_it_wrong( 'row tip cannot be combined with href (interactive button inside link).', 'Wenpai_Admin_UI::row' );
				} else {
					$tip_title = isset( $args['title'] ) ? (string) $args['title'] : '';
					$tip       = self::item_tip_html( $args, $tip_title );
				}
			}
			$d_cls = ! empty( $args['desc_is_url'] ) ? 'd is-url' : 'd';
			$body  = '<div>';
			if ( isset( $args['title_html'] ) && '' !== (string) $args['title_html'] ) {
				$body .= '<div class="t"' . self::id_attr( $args, 'title_id' ) . '>' . self::kses( (string) $args['title_html'], 'post' ) . $tip . '</div>';
			} elseif ( isset( $args['title'] ) && '' !== (string) $args['title'] ) {
				$body .= '<div class="t"' . self::id_attr( $args, 'title_id' ) . '>' . esc_html( (string) $args['title'] ) . $tip . '</div>';
			}
			if ( array_key_exists( 'desc_html', $args ) && '' !== (string) $args['desc_html'] ) {
				$body .= '<div class="' . $d_cls . '"' . self::id_attr( $args, 'desc_id' ) . '>' . self::kses( (string) $args['desc_html'], 'post' ) . '</div>';
			} elseif ( isset( $args['desc'] ) && '' !== (string) $args['desc'] ) {
				$body .= '<div class="' . $d_cls . '"' . self::id_attr( $args, 'desc_id' ) . '>' . esc_html( (string) $args['desc'] ) . '</div>';
			}
			$body .= '</div>';
			$right = '';
			if ( isset( $args['pill'] ) && is_array( $args['pill'] ) ) {
				$pill   = self::item_kv( $args['pill'], array( 'text', 'state' ) );
				$right .= self::pill_html( $pill );
			}
			if ( isset( $args['right_html'] ) ) {
				$right .= self::kses( (string) $args['right_html'], 'post' );
			}
			if ( $control ) {
				$right .= self::kses( (string) $args['control_html'], 'control' );
			}
			if ( '' !== $right ) {
				$body .= '<div class="r">' . $right . '</div>';
			}
			if ( '' !== $href ) {
				return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '"' . self::extra_attrs( $args ) . '>' . $tile . $body . '</a>';
			}
			return '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . $tile . $body . '</div>';
		}

		/**
		 * Echo a next-step bar.
		 *
		 * @param array $args Arguments.
		 */
		public static function next( $args = array() ) {
			self::emit( self::next_html( $args ) );
		}

		/**
		 * Return next-step bar markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title   Strong text.
		 *     @type string $desc    .meta text.
		 *     @type string $icon    Tile icon.
		 *     @type array  $actions Button argument arrays.
		 *     @type string $class   Extra classes.
		 *     @type array  $attrs   Extra attributes.
		 * }
		 * @return string
		 */
		public static function next_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::next' );
			$class = self::classes( array( 'next', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			$html .= self::tile_html(
				array(
					'icon'      => isset( $args['icon'] ) ? $args['icon'] : '',
					'state'     => isset( $args['state'] ) ? $args['state'] : '',
					'icon_html' => isset( $args['icon_html'] ) ? $args['icon_html'] : '',
				)
			);
			$html .= '<div>';
			if ( isset( $args['title'] ) && '' !== (string) $args['title'] ) {
				$html .= '<strong>' . esc_html( (string) $args['title'] ) . '</strong>';
			}
			if ( isset( $args['desc'] ) && '' !== (string) $args['desc'] ) {
				$html .= '<div class="meta">' . esc_html( (string) $args['desc'] ) . '</div>';
			}
			$html .= '</div>';
			if ( isset( $args['actions'] ) && is_array( $args['actions'] ) && array() !== $args['actions'] ) {
				$html .= '<div class="next-actions">';
				foreach ( $args['actions'] as $btn ) {
					if ( is_array( $btn ) ) {
						$html .= self::button_html( $btn );
					}
				}
				$html .= '</div>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo an empty state.
		 *
		 * @param array $args Arguments.
		 */
		public static function empty_state( $args = array() ) {
			self::emit( self::empty_state_html( $args ) );
		}

		/**
		 * Return empty state markup.
		 *
		 * Supports an optional bundled illustration slot (kit 0.17.0) with automatic
		 * fallback to icon tile when omitted, invalid, or under white-label mode.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $text                Main line.
		 *     @type string $meta                Secondary line.
		 *     @type string $icon                Optional tile icon (also used as fallback).
		 *     @type string $illustration        Optional local safe SVG markup or image URL (0.18.0+).
		 *     @type string $illustration_url    Optional bundled illustration image URL (0.17.0+).
		 *     @type string $illustration_alt    Optional illustration alt text. Default ''.
		 *     @type int    $illustration_width  Explicit width for zero CLS. Default 180.
		 *     @type int    $illustration_height Explicit height for zero CLS. Default 120.
		 *     @type string $whitelabel_icon     Monochrome neutral fallback icon under white-label. Default 'inbox'.
		 *     @type bool   $whitelabel          Suppress illustration and fall back to neutral icon.
		 *     @type array  $action              Optional button args.
		 *     @type string $class               Extra classes.
		 *     @type array  $attrs               Extra attributes.
		 * }
		 * @return string
		 */
		public static function empty_state_html( $args = array() ) {
			$args          = self::args( $args, 'Wenpai_Admin_UI::empty_state' );
			$class         = self::classes( array( 'empty', self::extra_class( $args ) ) );
			$html          = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			$is_whitelabel = self::whitelabel_hide_links( $args );
			$raw_illus     = isset( $args['illustration'] ) && is_scalar( $args['illustration'] )
				? trim( (string) $args['illustration'] )
				: '';
			$raw_illus_url = isset( $args['illustration_url'] ) && is_scalar( $args['illustration_url'] )
				? trim( (string) $args['illustration_url'] )
				: '';
			$has_illus_arg = '' !== $raw_illus || '' !== $raw_illus_url;

			$illus_svg = '';
			$illus_url = '';
			if ( ! $is_whitelabel ) {
				if ( '' !== $raw_illus ) {
					if ( false !== stripos( $raw_illus, '<svg' ) ) {
						$sanitized = self::kses( $raw_illus, 'svg' );
						if ( false !== stripos( $sanitized, '<svg' ) ) {
							$illus_svg = $sanitized;
						}
					} else {
						$illus_url = self::ms_safe_url( $raw_illus );
					}
				}
				if ( '' === $illus_svg && '' === $illus_url && '' !== $raw_illus_url ) {
					$illus_url = self::ms_safe_url( $raw_illus_url );
				}
			}

			if ( '' !== $illus_svg ) {
				$html .= '<figure class="wenpai-empty__illustration wenpai-empty__illustration--svg" aria-hidden="true">'
					. $illus_svg
					. '</figure>';
			} elseif ( '' !== $illus_url ) {
				$illus_alt = isset( $args['illustration_alt'] ) ? (string) $args['illustration_alt'] : '';
				$illus_w   = isset( $args['illustration_width'] ) ? max( 1, min( 360, (int) $args['illustration_width'] ) ) : 180;
				$illus_h   = isset( $args['illustration_height'] ) ? max( 1, min( 240, (int) $args['illustration_height'] ) ) : 120;
				$html     .= '<figure class="wenpai-empty__illustration">'
					. '<img class="wenpai-empty__img"'
					. ' src="' . $illus_url . '"'
					. ' alt="' . esc_attr( $illus_alt ) . '"'
					. ' width="' . esc_attr( (string) $illus_w ) . '"'
					. ' height="' . esc_attr( (string) $illus_h ) . '"'
					. ' loading="lazy" decoding="async"'
					. ( '' === $illus_alt ? ' aria-hidden="true"' : '' )
					. ' />'
					. '</figure>';
			} else {
				$wl_icon    = isset( $args['whitelabel_icon'] ) && is_scalar( $args['whitelabel_icon'] ) && '' !== trim( (string) $args['whitelabel_icon'] )
					? sanitize_key( (string) $args['whitelabel_icon'] )
					: 'inbox';
				$raw_icon   = isset( $args['icon'] ) ? (string) $args['icon'] : '';
				$brand_keys = array( 'wpcy', 'wpmind', 'bisheng', 'wpbee', 'wpbridge', 'cravatar', 'windfonts', 'motucloud', 'weixiaoduo' );
				$use_icon   = $raw_icon;
				if ( $is_whitelabel ) {
					if ( $has_illus_arg || in_array( $raw_icon, $brand_keys, true ) ) {
						// Honor explicit icon when non-brand and no explicit whitelabel_icon was passed, otherwise use neutral whitelabel_icon (default inbox).
						if ( ! empty( $args['whitelabel_icon'] ) || '' === $raw_icon || in_array( $raw_icon, $brand_keys, true ) ) {
							$use_icon = $wl_icon;
						}
					}
				}
				if ( '' !== $use_icon ) {
					$tile_args = array(
						'icon'  => $use_icon,
						'state' => isset( $args['state'] ) ? $args['state'] : '',
					);
					if ( ! $is_whitelabel && isset( $args['icon_html'] ) ) {
						$tile_args['icon_html'] = $args['icon_html'];
					}
					$html .= self::tile_html( $tile_args );
				}
			}
			$text_val = '';
			if ( isset( $args['text'] ) && is_scalar( $args['text'] ) && '' !== (string) $args['text'] ) {
				$text_val = (string) $args['text'];
			} elseif ( isset( $args['title'] ) && is_scalar( $args['title'] ) && '' !== (string) $args['title'] ) {
				$text_val = (string) $args['title'];
			}
			$meta_val = '';
			if ( isset( $args['meta'] ) && is_scalar( $args['meta'] ) && '' !== (string) $args['meta'] ) {
				$meta_val = (string) $args['meta'];
			} elseif ( isset( $args['desc'] ) && is_scalar( $args['desc'] ) && '' !== (string) $args['desc'] ) {
				$meta_val = (string) $args['desc'];
			}
			$html .= '<p>' . esc_html( $text_val ) . '</p>';
			if ( '' !== $meta_val ) {
				$html .= '<p class="meta">' . esc_html( $meta_val ) . '</p>';
			}
			if ( isset( $args['action'] ) && is_array( $args['action'] ) ) {
				$html .= self::button_html( $args['action'] );
			} elseif ( isset( $args['action_html'] ) && is_scalar( $args['action_html'] ) && '' !== trim( (string) $args['action_html'] ) ) {
				$html .= self::kses( (string) $args['action_html'], 'control' );
			}
			return $html . '</div>';
		}

		/**
		 * Echo a StatArea card (P2-charts: label + value + desc + optional Area SVG).
		 *
		 * @param array $args Arguments.
		 */
		public static function stat_area( $args = array() ) {
			self::emit( self::stat_area_html( $args ) );
		}

		/**
		 * Delegate to render_stat_area_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function stat_area_html( $args = array() ) {
			return self::render_stat_area_html( $args );
		}

		/**
		 * Echo a progressbar (Track E / E14 · P2x). Budget occupancy display.
		 * Not StatArea. Ban ProgressCard.
		 *
		 * @param array $args Arguments.
		 */
		public static function progressbar( $args = array() ) {
			self::emit( self::progressbar_html( $args ) );
		}

		/**
		 * Delegate to render_progressbar_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function progressbar_html( $args = array() ) {
			return self::render_progressbar_html( $args );
		}

		/**
		 * Echo a button or button-styled link.
		 *
		 * @param array $args Arguments.
		 */
		public static function button( $args = array() ) {
			self::emit( self::button_html( $args ) );
		}

		/**
		 * Return the standard minimalist external-link arrow with screen-reader hint (copy.md #19881).
		 *
		 * @since 0.18.2
		 *
		 * @param string $sr_text Screen-reader hint text.
		 * @return string
		 */
		public static function external_arrow_html( $sr_text = '（在新标签页打开）' ) {
			$out = '<span aria-hidden="true"> ↗</span>';
			if ( '' !== (string) $sr_text ) {
				$out .= '<span class="screen-reader-text">' . esc_html( (string) $sr_text ) . '</span>';
			}
			return $out;
		}

		/**
		 * Return an accessible cross-site external action link with trailing `↗` arrow.
		 *
		 * @since 0.18.2
		 *
		 * @param string $url   Destination URL.
		 * @param string $label Visible link text.
		 * @param array  $args  Optional attributes: class, sr_text.
		 * @return string
		 */
		public static function external_link_html( $url, $label, $args = array() ) {
			$args    = is_array( $args ) ? $args : array();
			$safe_u  = is_scalar( $url ) ? (string) $url : '';
			$safe_l  = is_scalar( $label ) ? (string) $label : '';
			$class   = isset( $args['class'] ) && is_scalar( $args['class'] ) ? trim( (string) $args['class'] ) : '';
			$sr_text = isset( $args['sr_text'] ) && is_scalar( $args['sr_text'] ) ? (string) $args['sr_text'] : '（在新标签页打开）';
			$attr    = '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '';
			return '<a' . $attr . ' href="' . esc_url( $safe_u ) . '" target="_blank" rel="noopener noreferrer">'
				. esc_html( $safe_l )
				. self::external_arrow_html( $sr_text )
				. '</a>';
		}

		/**
		 * Delegate to render_button_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function button_html( $args = array() ) {
			return self::render_button_html( $args );
		}
	}
}
