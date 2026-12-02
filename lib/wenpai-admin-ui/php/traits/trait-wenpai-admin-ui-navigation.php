<?php
/**
 * Confirmation gate, mode switch, section visibility, subnav, segmented radio, and steps.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Navigation', false ) ) {
	/**
	 * Confirmation gate, mode switch, section visibility, subnav, segmented radio, and steps.
	 */
	trait Wenpai_Admin_UI_Navigation {

		/**
		 * Echo a confirmation gate.
		 *
		 * @param array $args Arguments.
		 */
		public static function gate( $args = array() ) {
			self::emit( self::gate_html( $args ) );
		}

		/**
		 * Return confirmation gate markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $name  Checkbox name.
		 *     @type string $label Confirmation sentence.
		 *     @type string $note  Optional p.meta after the gate.
		 *     @type string $text_id Wraps the label text in <span id>; point the button's
		 *                           aria-describedby here (settings-0.3.0.md §8).
		 *     @type string $id    Optional id on the checkbox itself.
		 *     @type string $class Extra classes on .wenpai-gate.
		 *     @type array  $attrs Extra attributes on the checkbox.
		 * }
		 * @return string
		 */
		public static function gate_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::gate' );
			$name  = isset( $args['name'] ) ? (string) $args['name'] : '';
			$label = isset( $args['label'] ) ? (string) $args['label'] : '';
			$id    = isset( $args['id'] ) ? (string) $args['id'] : '';
			$class = self::classes( array( 'wenpai-gate', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '"><label><input type="checkbox"';
			if ( '' !== $name ) {
				$html .= ' name="' . esc_attr( $name ) . '"';
			}
			$html .= ' value="1"';
			if ( '' !== $id ) {
				$html .= ' id="' . esc_attr( $id ) . '"';
			}
			$text = esc_html( $label );
			if ( isset( $args['text_id'] ) && '' !== (string) $args['text_id'] ) {
				$text = '<span id="' . esc_attr( (string) $args['text_id'] ) . '">' . $text . '</span>';
			}
			$html .= self::extra_attrs( $args, array( 'id' ) ) . '> ' . $text . '</label></div>';
			if ( isset( $args['note'] ) && '' !== (string) $args['note'] ) {
				$html .= '<p class="meta">' . esc_html( (string) $args['note'] ) . '</p>';
			}
			return $html;
		}

		/**
		 * Echo a simple/advanced switch.
		 *
		 * @param array $args Arguments.
		 */
		public static function mode_switch( $args = array() ) {
			self::emit( self::mode_switch_html( $args ) );
		}

		/**
		 * Return mode switch markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items array of array( label, href, current ).
		 *     @type string $icon  Optional icon before .seg.
		 *     @type string $label aria-label; also adds role="group" so it is announced.
		 *     @type bool   $wrap  Output outer .mode. Default true.
		 *     @type string $class Extra classes on .mode (or .seg when wrap is false).
		 *     @type array  $attrs Extra attributes on that element.
		 * }
		 * @return string
		 */
		public static function mode_switch_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::mode_switch' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$links = '';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$row = self::item_kv( $item, array( 'label', 'href', 'current' ) );
				if ( '' === (string) $row['href'] ) {
					self::doing_it_wrong( 'mode_switch item needs href.', 'Wenpai_Admin_UI::mode_switch' );
					continue;
				}
				$on     = ! empty( $row['current'] );
				$links .= '<a href="' . esc_url( (string) $row['href'] ) . '"';
				if ( $on ) {
					$links .= ' class="on" aria-current="page"';
				}
				$links .= '>' . esc_html( (string) $row['label'] ) . '</a>';
			}
			$icon = '';
			if ( isset( $args['icon'] ) && '' !== (string) $args['icon'] ) {
				$icon = self::icon_svg( (string) $args['icon'] );
			}
			$aria = '';
			$skip = array();
			if ( isset( $args['label'] ) && '' !== (string) $args['label'] ) {
				// aria-label is ignored on a role-less div/span; group makes screen readers announce it.
				$aria = ' role="group" aria-label="' . esc_attr( (string) $args['label'] ) . '"';
				$skip = array( 'role', 'aria-label' );
			}
			$wrap = ! array_key_exists( 'wrap', $args ) || $args['wrap'];
			if ( ! $wrap ) {
				$class = self::classes( array( 'seg', self::extra_class( $args ) ) );
				return $icon . '<span class="' . esc_attr( $class ) . '"' . $aria . self::extra_attrs( $args, $skip ) . '>' . $links . '</span>';
			}
			$class = self::classes( array( 'mode', self::extra_class( $args ) ) );
			return '<div class="' . esc_attr( $class ) . '"' . $aria . self::extra_attrs( $args, $skip ) . '>' . $icon . '<span class="seg">' . $links . '</span></div>';
		}

		/**
		 * Current display mode from ?mode= (0.9). Only 「simple」 and
		 * 「advanced」 exist; anything else (or no param) is 「simple」.
		 *
		 * @return string 'simple'|'advanced'
		 */
		public static function mode() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$mode = isset( $_GET['mode'] ) ? sanitize_key( (string) wp_unslash( $_GET['mode'] ) ) : '';
			return 'advanced' === $mode ? 'advanced' : 'simple';
		}

		/**
		 * Attribute string for hand-written markup that belongs to one display
		 * mode (0.9). Always prints data-wenpai-mode; when $mode is not the
		 * current mode also prints data-wenpai-view-hidden + hidden, so the
		 * block stays hidden without JS and kit JS keeps it hidden when
		 * depends_on re-evaluates.
		 *
		 * Usage: <div class="x"<?php echo Wenpai_Admin_UI::mode_attrs( 'advanced' ); ?>>
		 * The element still submits its inputs (hidden, not disabled).
		 *
		 * @param string $mode 'simple'|'advanced'.
		 * @return string
		 */
		public static function mode_attrs( $mode ) {
			$mode = 'advanced' === $mode ? 'advanced' : 'simple';
			$out  = ' data-wenpai-mode="' . $mode . '"';
			if ( self::mode() !== $mode ) {
				$out .= ' data-wenpai-view-hidden hidden';
			}
			return $out;
		}

		/**
		 * Resolve the current ?section= against a group's id list (0.9).
		 *
		 * With $groups (id => label map): an unknown or missing section falls
		 * back to $fallback when it is a valid id, else the first key.
		 * Without $groups: returns the sanitized raw section, or $fallback.
		 *
		 * @param array  $groups   Optional id => label map of valid sections.
		 * @param string $fallback Fallback section id.
		 * @return string
		 */
		public static function section( $groups = array(), $fallback = '' ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw = isset( $_GET['section'] ) ? sanitize_key( (string) wp_unslash( $_GET['section'] ) ) : '';
			if ( ! is_array( $groups ) || array() === $groups ) {
				return '' !== $raw ? $raw : (string) $fallback;
			}
			if ( isset( $groups[ $raw ] ) ) {
				return $raw;
			}
			if ( '' !== (string) $fallback && isset( $groups[ (string) $fallback ] ) ) {
				return (string) $fallback;
			}
			$ids = array_keys( $groups );
			return (string) reset( $ids );
		}

		/**
		 * Attribute string for one group panel inside a [data-wenpai-groups]
		 * container (0.9). Pass the section id resolved by section(); when it
		 * differs from $current the panel prints data-wenpai-view-hidden +
		 * hidden (hidden without JS, kept hidden by kit JS). An empty $current
		 * means "no constraint": the group attr prints without hiding.
		 *
		 * Usage:
		 *   <div data-wenpai-groups data-wenpai-groups-default="connect">
		 *     <div class="x"<?php echo Wenpai_Admin_UI::group_attrs( 'connect', $section ); ?>>…</div>
		 *   </div>
		 * Pair with subnav_html( array( 'slug' => …, 'current' => $section ) )
		 * or explicit item urls carrying ?section=id.
		 *
		 * @param string $id      Group id (sanitized).
		 * @param string $current Current section id from section().
		 * @return string
		 */
		public static function group_attrs( $id, $current ) {
			$id      = sanitize_key( (string) $id );
			$current = sanitize_key( (string) $current );
			$out     = ' data-wenpai-group="' . esc_attr( $id ) . '"';
			if ( '' !== $current && $current !== $id ) {
				$out .= ' data-wenpai-view-hidden hidden';
			}
			return $out;
		}

		/**
		 * Echo in-tab secondary navigation (D-24 / Track A).
		 *
		 * Real links with ?section= (via Menu::url when slug is set). Not role=tablist.
		 *
		 * @param array $args Arguments.
		 */
		public static function subnav( $args = array() ) {
			self::emit( self::subnav_html( $args ) );
		}

		/**
		 * Return in-tab secondary navigation markup.
		 *
		 * Shell tabs scale on demand by product IA; intra-tab sub-sections use this .seg chain under the active tab.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items   array of array( id, label, url|href?, badge?, current? ). Positional id/label/url ok.
		 *                           badge: int count or array( count, label ) for a screen-reader suffix (0.10).
		 *                           When url/href empty and $slug is set, builds Menu::url( $slug, query+section ).
		 *     @type string $current Current section id. Also honors item['current'].
		 *     @type string $slug    Optional page slug for Wenpai_Admin_Menu::url.
		 *     @type array  $query   Extra query args preserved on each Menu::url link (e.g. tab).
		 *     @type string $label   nav aria-label. Default 「二级导航」; '' prints none.
		 *     @type string $class   Extra classes on nav.wenpai-subnav.
		 *     @type array  $attrs   Extra attributes on nav.
		 * }
		 * @return string
		 */
		public static function subnav_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::subnav' );
			$items   = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$current = isset( $args['current'] ) ? (string) $args['current'] : '';
			$slug    = isset( $args['slug'] ) ? sanitize_key( (string) $args['slug'] ) : '';
			$query   = isset( $args['query'] ) && is_array( $args['query'] ) ? $args['query'] : array();
			$links   = '';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$row = self::item_kv( $item, array( 'id', 'label', 'url' ) );
				if ( '' === (string) $row['url'] && array_key_exists( 'href', $item ) ) {
					$row['url'] = $item['href'];
				}
				$id  = sanitize_key( (string) $row['id'] );
				$url = (string) $row['url'];
				if ( '' === $url ) {
					if ( '' === $slug || '' === $id || ! class_exists( 'Wenpai_Admin_Menu', false ) ) {
						self::doing_it_wrong( 'subnav item needs url/href, or slug+id with Wenpai_Admin_Menu.', 'Wenpai_Admin_UI::subnav' );
						continue;
					}
					$url = Wenpai_Admin_Menu::url( $slug, array_merge( $query, array( 'section' => $id ) ) );
				}
				$on     = ! empty( $item['current'] ) || ( '' !== $current && sanitize_key( $current ) === $id );
				$links .= '<a href="' . esc_url( $url ) . '"';
				if ( $on ) {
					$links .= ' class="on" aria-current="page"';
				}
				$links .= '>' . esc_html( (string) $row['label'] );
				// 0.10: optional attention badge (e.g. per-tab error count from
				// Wenpai_Admin_Settings::visible_tabs()['errors']). `badge` is an
				// int, or array( 'count' => n, 'label' => screen-reader text ).
				$badge = isset( $item['badge'] ) ? $item['badge'] : 0;
				$bn    = is_array( $badge ) ? ( isset( $badge['count'] ) ? (int) $badge['count'] : 0 ) : (int) $badge;
				if ( $bn > 0 ) {
					$blabel = is_array( $badge ) && isset( $badge['label'] ) ? (string) $badge['label'] : '';
					$links .= ' <span class="wenpai-subnav__badge" aria-hidden="true">' . $bn . '</span>';
					if ( '' !== $blabel ) {
						$links .= '<span class="screen-reader-text"> ' . esc_html( $blabel ) . '</span>';
					}
				}
				$links .= '</a>';
			}
			$class = self::classes( array( 'wenpai-subnav', self::extra_class( $args ) ) );
			$aria  = '';
			$skip  = array();
			if ( ! array_key_exists( 'label', $args ) ) {
				$args['label'] = '二级导航';
			}
			if ( '' !== (string) $args['label'] ) {
				$aria = ' aria-label="' . esc_attr( (string) $args['label'] ) . '"';
				$skip = array( 'aria-label' );
			}
			return '<nav class="' . esc_attr( $class ) . '"' . $aria . self::extra_attrs( $args, $skip ) . '><span class="seg">' . $links . '</span></nav>';
		}

		/**
		 * Echo a segmented radio group.
		 *
		 * @param array $args Arguments.
		 */
		public static function seg_radio( $args = array() ) {
			self::emit( self::seg_radio_html( $args ) );
		}

		/**
		 * Return a segmented radio group: native radios drawn as .seg (D-33).
		 *
		 * For two to four mutually exclusive options that read best side by
		 * side. Arrow keys, screen readers and form submit come from the native
		 * radios; no JS. Navigation stays mode_switch() / subnav().
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $name     Input name. Required.
		 *     @type string $value    Checked value. Unknown or '' checks nothing.
		 *     @type array  $items    value => label, or a list of array( value, label, disabled? ).
		 *     @type string $label    Group name (role=radiogroup + aria-label). '' prints
		 *                            neither, for use inside a fieldset with a legend.
		 *     @type bool   $disabled Disable every option.
		 *     @type string $class    Extra classes on .seg.
		 *     @type array  $attrs    Extra attributes on .seg.
		 * }
		 * @return string
		 */
		public static function seg_radio_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::seg_radio' );
			$name  = isset( $args['name'] ) ? (string) $args['name'] : '';
			$value = isset( $args['value'] ) ? (string) $args['value'] : '';
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( '' === $name ) {
				self::doing_it_wrong( 'seg_radio needs a name.', 'Wenpai_Admin_UI::seg_radio' );
			}
			$label = isset( $args['label'] ) ? (string) $args['label'] : '';
			$aria  = '' !== $label ? ' role="radiogroup" aria-label="' . esc_attr( $label ) . '"' : '';
			$off   = ! empty( $args['disabled'] );
			$class = self::classes( array( 'seg', 'seg--radio', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '"' . $aria . self::extra_attrs( $args, '' !== $label ? array( 'role', 'aria-label' ) : array() ) . '>';
			foreach ( $items as $key => $item ) {
				if ( is_array( $item ) ) {
					$kv   = self::item_kv( $item, array( 'value', 'label', 'disabled' ) );
					$val  = (string) $kv['value'];
					$text = (string) $kv['label'];
					$dis  = $off || ! empty( $kv['disabled'] );
				} else {
					$val  = (string) $key;
					$text = (string) $item;
					$dis  = $off;
				}
				$html .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"'
					. ( '' !== $value && $val === $value ? ' checked' : '' )
					. ( $dis ? ' disabled' : '' ) . '><span>' . esc_html( $text ) . '</span></label>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo wizard steps.
		 *
		 * @param array $args Arguments.
		 */
		public static function steps( $args = array() ) {
			self::emit( self::steps_html( $args ) );
		}

		/**
		 * Return wizard steps markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items   Labels, or array( label, 'no' => step mark ) where 'no'
		 *                           replaces the number on a step that is not done (e.g. ↩).
		 *     @type int    $current 0-based current index. -1: nothing started yet (or the
		 *                           run was cancelled), every step pending.
		 *     @type string $label   nav aria-label. Default 「设置向导步骤」; '' prints none.
		 *     @type string $done_label Screen-reader text after a done step's ✓ (aria-hidden).
		 *                              Default 「已完成」; '' prints none.
		 *     @type string $class   Extra classes.
		 *     @type array  $attrs   Extra attributes.
		 * }
		 * @return string
		 */
		public static function steps_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::steps' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? array_values( $args['items'] ) : array();
			$n     = count( $items );
			$cur   = isset( $args['current'] ) ? (int) $args['current'] : 0;
			if ( $n > 0 && ( $cur < -1 || $cur >= $n ) ) {
				self::doing_it_wrong( 'steps current is out of range.', 'Wenpai_Admin_UI::steps' );
				$cur = max( 0, min( $n - 1, $cur ) );
			}
			$class = self::classes( array( 'steps', self::extra_class( $args ) ) );
			$name  = array_key_exists( 'label', $args ) ? (string) $args['label'] : '设置向导步骤';
			$aria  = '' !== $name ? ' aria-label="' . esc_attr( $name ) . '"' : '';
			$done  = array_key_exists( 'done_label', $args ) ? (string) $args['done_label'] : '已完成';
			$tick  = '<span aria-hidden="true">✓</span>' . ( '' !== $done ? '<span class="screen-reader-text">' . esc_html( $done ) . '</span>' : '' );
			$html  = '<nav class="' . esc_attr( $class ) . '"' . $aria . self::extra_attrs( $args, array( 'aria-label' ) ) . '>';
			foreach ( $items as $i => $item ) {
				if ( $i > 0 ) {
					$html .= '<span class="bar" aria-hidden="true"></span>';
				}
				$label = is_array( $item ) ? (string) ( isset( $item['label'] ) ? $item['label'] : ( isset( $item[0] ) ? $item[0] : '' ) ) : (string) $item;
				$st    = 'st';
				$num   = esc_html( (string) ( $i + 1 ) );
				if ( is_array( $item ) && isset( $item['no'] ) && '' !== (string) $item['no'] ) {
					$num = esc_html( (string) $item['no'] );
				}
				$now = '';
				if ( $i < $cur ) {
					$st .= ' done';
					$num = $tick;
				} elseif ( $i === $cur ) {
					$st .= ' cur';
					$now = ' aria-current="step"';
				}
				$html .= '<span class="' . esc_attr( $st ) . '"' . $now . '><span class="n">' . $num . '</span><span>' . esc_html( $label ) . '</span></span>';
			}
			return $html . '</nav>';
		}
	}
}
