<?php
/**
 * Page patterns: fold list, statbar, meter, sortable, logo, chart frame, and module grid.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-patterns-helpers.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Patterns', false ) ) {
	/**
	 * Page patterns: fold list, statbar, meter, sortable, logo, chart frame, and module grid.
	 */
	trait Wenpai_Admin_UI_Patterns {
		use Wenpai_Admin_UI_Patterns_Helpers;

		/**
		 * Echo a fold list (page pattern).
		 *
		 * @param array $args Arguments.
		 */
		public static function fold_list( $args = array() ) {
			self::emit( self::fold_list_html( $args ) );
		}

		/**
		 * Return fold list markup: .wenpai-folds > details.wenpai-fold rows.
		 *
		 * One row per object of the same kind (providers, channels). Collapsed
		 * rows show title, desc and one status pill; the body holds the settings.
		 * The chevron is the kit's own (decisions.md D-31).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items array of array(
		 *                        'title'     => row title,
		 *                        'desc'      => one-line summary under the title,
		 *                        'logo'      => one or two characters for the brand mark,
		 *                        'logo_html' => svg / img for the brand mark (kses post), wins over logo,
		 *                        'pill'      => array( 'label', 'tone' ) status pill (tone: ''|ok|warn|bad|mute),
		 *                        'body_html' => expanded content (kses control: post tags + form controls),
		 *                        'open'      => bool, start expanded,
		 *                        'id'        => id on the details element,
		 *                      ).
		 *     @type string $class Extra classes on .wenpai-folds.
		 *     @type array  $attrs Extra attributes on .wenpai-folds.
		 * }
		 * @return string
		 */
		public static function fold_list_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::fold_list' );
			$items   = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$chevron = '';
			if ( class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( 'chevron-down' ) ) {
				$chevron = Wenpai_Admin_Icons::svg( 'chevron-down', 'wenpai-ico wenpai-fold__chevron' );
			}
			$list_style = self::resolve_icon_style( $args, true, 'Wenpai_Admin_UI::fold_list' );
			$html       = '<div class="' . esc_attr( self::classes( array( 'wenpai-folds', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$item_style = isset( $item['icon_style'] ) && '' !== (string) $item['icon_style']
					? self::resolve_icon_style( $item, false, 'Wenpai_Admin_UI::fold_list' )
					: $list_style;
				$has_logo   = ( isset( $item['logo_html'] ) && '' !== (string) $item['logo_html'] ) || ( isset( $item['logo'] ) && '' !== (string) $item['logo'] );
				$has_icon   = ( isset( $item['icon_html'] ) && '' !== (string) $item['icon_html'] ) || ( isset( $item['icon'] ) && '' !== (string) $item['icon'] );
				$lead_html  = '';
				$is_bare    = false;
				if ( $has_logo ) {
					$lead_html = self::logo_html(
						array(
							'text' => isset( $item['logo'] ) ? (string) $item['logo'] : '',
							'html' => isset( $item['logo_html'] ) ? (string) $item['logo_html'] : '',
						)
					);
				} elseif ( $has_icon ) {
					$lead_html = self::row_icon_html(
						array(
							'icon'      => isset( $item['icon'] ) ? (string) $item['icon'] : '',
							'icon_html' => isset( $item['icon_html'] ) ? (string) $item['icon_html'] : '',
							'state'     => isset( $item['state'] ) ? (string) $item['state'] : '',
						),
						$item_style
					);
					$is_bare   = 'bare' === $item_style && '' !== $lead_html;
				}
				$fold_cls = self::classes( array( 'wenpai-fold', $is_bare ? 'wenpai-fold--bare' : '' ) );
				$title    = isset( $item['title'] ) ? (string) $item['title'] : '';
				$tip      = self::item_tip_html( $item, $title );
				$html    .= '<details class="' . esc_attr( $fold_cls ) . '"' . self::id_attr( $item, 'id' ) . ( empty( $item['open'] ) ? '' : ' open' ) . '><summary>';
				$html    .= $lead_html;
				$html    .= '<span class="wenpai-fold__text"><span class="wenpai-fold__title">' . esc_html( $title ) . $tip . '</span>';
				if ( isset( $item['desc'] ) && '' !== (string) $item['desc'] ) {
					$html .= '<span class="wenpai-fold__desc">' . esc_html( (string) $item['desc'] ) . '</span>';
				}
				$html .= '</span>';
				$side  = '';
				if ( isset( $item['meta'] ) && '' !== (string) $item['meta'] ) {
					$side .= '<span class="wenpai-fold__meta">' . esc_html( (string) $item['meta'] ) . '</span>';
				}
				if ( isset( $item['pill'] ) && is_array( $item['pill'] ) ) {
					$side .= self::pill_html( self::pill_args( $item['pill'] ) );
				}
				if ( '' !== $side ) {
					$html .= '<span class="wenpai-fold__side">' . $side . '</span>';
				}
				$html .= $chevron . '</summary><div class="wenpai-fold__body">';
				if ( isset( $item['body_html'] ) ) {
					$html .= self::kses( (string) $item['body_html'], 'control' );
				}
				$html .= '</div></details>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo a stat bar (page pattern).
		 *
		 * @param array $args Arguments.
		 */
		public static function statbar( $args = array() ) {
			self::emit( self::statbar_html( $args ) );
		}

		/**
		 * Return stat bar markup: dl.wenpai-statbar with three to five peer numbers.
		 *
		 * No trend line here; a number with a sparkline belongs to stat_area().
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items      array of array(
		 *                             'label'      => what the number is (dt),
		 *                             'value'      => the number, already formatted,
		 *                             'unit'       => optional unit beside the value,
		 *                             'desc'       => optional note under the number,
		 *                             'empty'      => bool, no data yet: empty_text replaces value and unit,
		 *                             'empty_text' => per-item override of the empty text,
		 *                           ).
		 *     @type string $empty_text Text for empty items. Default 「还没有数据」.
		 *     @type array  $strings    Override kit strings (statbar_empty).
		 *     @type string $class      Extra classes on dl.
		 *     @type array  $attrs      Extra attributes on dl.
		 * }
		 * @return string
		 */
		public static function statbar_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::statbar' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$none  = isset( $args['empty_text'] ) && '' !== (string) $args['empty_text'] ? (string) $args['empty_text'] : self::ui_string( $args, 'statbar_empty', '还没有数据' );
			$html  = '<dl class="' . esc_attr( self::classes( array( 'wenpai-statbar', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$label     = isset( $item['label'] ) ? (string) $item['label'] : '';
				$tip       = self::item_tip_html( $item, $label );
				$html     .= '<div class="wenpai-statbar__item"><dt>' . esc_html( $label ) . $tip . '</dt>';
				$val_attrs = isset( $item['value_attrs'] ) && is_array( $item['value_attrs'] ) ? self::extra_attrs( array( 'attrs' => $item['value_attrs'] ) ) : '';
				$kpi       = self::classify_kpi_value( $item );
				$desc      = isset( $item['desc'] ) && '' !== (string) $item['desc'] ? (string) $item['desc'] : '';
				if ( 'empty' === $kpi['kind'] ) {
					$html .= '<dd class="is-empty"' . $val_attrs . '>—</dd>';
					if ( isset( $item['empty_text'] ) && '' !== (string) $item['empty_text'] ) {
						$empty_note = (string) $item['empty_text'];
					} elseif ( ! empty( $item['empty'] ) && '' === $desc ) {
						$empty_note = $none;
					} elseif ( ! empty( $item['empty'] ) && isset( $args['empty_text'] ) && '' !== (string) $args['empty_text'] ) {
						$empty_note = (string) $args['empty_text'];
					} else {
						$empty_note = '';
					}
					if ( '' !== $empty_note && '' === $desc ) {
						$desc = $empty_note;
					} elseif ( '' !== $empty_note && $empty_note !== $desc ) {
						$desc = $empty_note . ' · ' . $desc;
					}
				} else {
					$dd_cls = '';
					if ( 'text' === $kpi['kind'] ) {
						$dd_cls = ' class="wenpai-stat__val--text"';
					} elseif ( 'zero' === $kpi['kind'] ) {
						$dd_cls = ' class="is-zero"';
					}
					$html .= '<dd' . $dd_cls . $val_attrs . '>' . esc_html( $kpi['display'] );
					if ( isset( $item['unit'] ) && '' !== (string) $item['unit'] ) {
						$html .= ' <small>' . esc_html( (string) $item['unit'] ) . '</small>';
					}
					$html .= '</dd>';
				}
				if ( '' !== $desc ) {
					$html .= '<p>' . esc_html( $desc ) . '</p>';
				}
				$html .= '</div>';
			}
			return $html . '</dl>';
		}

		/**
		 * Echo a meter list (page pattern).
		 *
		 * @param array $args Arguments.
		 */
		public static function meter( $args = array() ) {
			self::emit( self::meter_html( $args ) );
		}

		/**
		 * Return meter list markup: rows of name + proportion bar + value.
		 *
		 * The value text is always printed; the bar is decoration (aria-hidden).
		 * The bar width is data, so it is the one inline style the kit prints.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items  array of array(
		 *                         'name'    => row name,
		 *                         'value'   => display text, e.g. 「92 分」,
		 *                         'percent' => bar width 0–100; out-of-range values are clamped,
		 *                         'top'     => bool, highlight the rank badge (ranked lists),
		 *                       ).
		 *     @type bool   $ranked True → ol with rank badges; false → ul without. Default false.
		 *     @type string $class  Extra classes on the list.
		 *     @type array  $attrs  Extra attributes on the list.
		 * }
		 * @return string
		 */
		public static function meter_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::meter' );
			$items  = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$ranked = ! empty( $args['ranked'] );
			$tag    = $ranked ? 'ol' : 'ul';
			$rank   = 0;
			$html   = '<' . $tag . ' class="' . esc_attr( self::classes( array( 'wenpai-meter', self::extra_class( $args ) ) ) ) . '" role="list"' . self::extra_attrs( $args, array( 'role' ) ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				++$rank;
				$percent = isset( $item['percent'] ) && is_numeric( $item['percent'] ) ? (float) $item['percent'] : 0.0;
				$percent = max( 0.0, min( 100.0, $percent ) );
				$width   = rtrim( rtrim( sprintf( '%.2F', $percent ), '0' ), '.' );
				$html   .= '<li class="wenpai-meter__row' . ( $ranked && ! empty( $item['top'] ) ? ' is-top' : '' ) . '">';
				if ( $ranked ) {
					$html .= '<span class="wenpai-meter__rank">' . $rank . '</span>';
				}
				$html .= '<span class="wenpai-meter__name">' . esc_html( isset( $item['name'] ) ? (string) $item['name'] : '' ) . '</span>';
				$html .= '<span class="wenpai-meter__bar" aria-hidden="true"><i style="inline-size:' . esc_attr( $width ) . '%"></i></span>';
				$html .= '<span class="wenpai-meter__value">' . esc_html( isset( $item['value'] ) ? (string) $item['value'] : '' ) . '</span></li>';
			}
			return $html . '</' . $tag . '>';
		}

		/**
		 * Echo a sortable list (page pattern).
		 *
		 * @param array $args Arguments.
		 */
		public static function sortable( $args = array() ) {
			self::emit( self::sortable_html( $args ) );
		}

		/**
		 * Return sortable list markup: a hidden input carrying the order plus
		 * ol.wenpai-sortable with move-up / move-down buttons per item.
		 *
		 * The hidden input holds the item ids joined by commas, in list order.
		 * Kit JS swaps neighbours on click and rewrites the input, the index
		 * numbers and the first/last disabled states. Without JS the buttons do
		 * nothing and the form still submits the rendered order. No drag handle
		 * is printed: dragging is not implemented.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $name    Name of the hidden order input (required).
		 *     @type string $id      Id of the hidden input. Default derived from name.
		 *     @type array  $items   array of array(
		 *                          'id'    => stable item id (no commas),
		 *                          'title' => item title,
		 *                          'desc'  => optional note under the title,
		 *                        ).
		 *     @type array  $strings Override kit strings (sortable_move_up,
		 *                          sortable_move_down, sortable_moved).
		 *     @type string $class   Extra classes on ol.
		 *     @type array  $attrs   Extra attributes on ol.
		 * }
		 * @return string
		 */
		public static function sortable_html( $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::sortable' );
			$name = isset( $args['name'] ) ? (string) $args['name'] : '';
			if ( '' === $name ) {
				self::doing_it_wrong( 'sortable needs name.', 'Wenpai_Admin_UI::sortable' );
				return '';
			}
			$items = array();
			foreach ( isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array() as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$id = isset( $item['id'] ) ? (string) $item['id'] : '';
				if ( '' === $id || false !== strpos( $id, ',' ) ) {
					self::doing_it_wrong( 'sortable item id must be non-empty and contain no comma.', 'Wenpai_Admin_UI::sortable' );
					continue;
				}
				$items[ $id ] = $item;
			}
			$input_id = isset( $args['id'] ) && '' !== (string) $args['id'] ? (string) $args['id'] : 'wenpai-sortable-' . trim( (string) preg_replace( '/[^A-Za-z0-9_-]+/', '-', $name ), '-' );
			$up_label = self::ui_string( $args, 'sortable_move_up', '把 %s 上移' );
			$dn_label = self::ui_string( $args, 'sortable_move_down', '把 %s 下移' );
			$up_icon  = self::icon_svg( 'arrow-up' );
			$dn_icon  = self::icon_svg( 'arrow-down' );
			$last     = count( $items ) - 1;
			$index    = 0;
			$html     = '<input type="hidden" id="' . esc_attr( $input_id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( implode( ',', array_map( 'strval', array_keys( $items ) ) ) ) . '" />';
			$html    .= '<ol class="' . esc_attr( self::classes( array( 'wenpai-sortable', self::extra_class( $args ) ) ) ) . '" role="list" data-wenpai-sortable="' . esc_attr( $input_id ) . '"';
			$html    .= ' data-wenpai-sortable-moved="' . esc_attr( self::ui_string( $args, 'sortable_moved', '%1$s 已移到第 %2$d 位，共 %3$d 项' ) ) . '"';
			$html    .= self::extra_attrs( $args, array( 'role', 'data-wenpai-sortable', 'data-wenpai-sortable-moved' ) ) . '>';
			foreach ( $items as $id => $item ) {
				$title = isset( $item['title'] ) ? (string) $item['title'] : '';
				$html .= '<li class="wenpai-sortable__item" data-wenpai-sortable-item="' . esc_attr( (string) $id ) . '">';
				$html .= '<span class="wenpai-sortable__index">' . ( $index + 1 ) . '</span>';
				$html .= '<span class="wenpai-sortable__text"><span class="wenpai-sortable__title">' . esc_html( $title ) . '</span>';
				if ( isset( $item['desc'] ) && '' !== (string) $item['desc'] ) {
					$html .= '<span class="wenpai-sortable__desc">' . esc_html( (string) $item['desc'] ) . '</span>';
				}
				$html .= '</span><span class="wenpai-sortable__moves">';
				$html .= '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-sortable-up aria-label="' . esc_attr( str_replace( '%s', $title, $up_label ) ) . '"' . ( 0 === $index ? ' disabled' : '' ) . '>' . $up_icon . '</button>';
				$html .= '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-sortable-down aria-label="' . esc_attr( str_replace( '%s', $title, $dn_label ) ) . '"' . ( $last === $index ? ' disabled' : '' ) . '>' . $dn_icon . '</button>';
				$html .= '</span></li>';
				++$index;
			}
			return $html . '</ol>';
		}
	}
}
