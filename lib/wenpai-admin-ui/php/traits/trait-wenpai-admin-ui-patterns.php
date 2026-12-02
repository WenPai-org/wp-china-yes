<?php
/**
 * Page patterns: fold list, statbar, meter, sortable, logo, chart frame, and module grid.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Patterns', false ) ) {
	/**
	 * Page patterns: fold list, statbar, meter, sortable, logo, chart frame, and module grid.
	 */
	trait Wenpai_Admin_UI_Patterns {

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
			$html = '<div class="' . esc_attr( self::classes( array( 'wenpai-folds', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$html .= '<details class="wenpai-fold"' . self::id_attr( $item, 'id' ) . ( empty( $item['open'] ) ? '' : ' open' ) . '><summary>';
				if ( ( isset( $item['logo_html'] ) && '' !== (string) $item['logo_html'] ) || ( isset( $item['logo'] ) && '' !== (string) $item['logo'] ) ) {
					$html .= self::logo_html(
						array(
							'text' => isset( $item['logo'] ) ? (string) $item['logo'] : '',
							'html' => isset( $item['logo_html'] ) ? (string) $item['logo_html'] : '',
						)
					);
				} elseif ( ( isset( $item['icon_html'] ) && '' !== (string) $item['icon_html'] ) || ( isset( $item['icon'] ) && '' !== (string) $item['icon'] ) ) {
					$html .= self::tile_html(
						array(
							'icon'  => isset( $item['icon'] ) ? (string) $item['icon'] : '',
							'html'  => isset( $item['icon_html'] ) ? (string) $item['icon_html'] : '',
							'state' => isset( $item['state'] ) ? (string) $item['state'] : '',
						)
					);
				}
				$html .= '<span class="wenpai-fold__text"><span class="wenpai-fold__title">' . esc_html( isset( $item['title'] ) ? (string) $item['title'] : '' ) . '</span>';
				if ( isset( $item['desc'] ) && '' !== (string) $item['desc'] ) {
					$html .= '<span class="wenpai-fold__desc">' . esc_html( (string) $item['desc'] ) . '</span>';
				}
				$html .= '</span>';
				if ( isset( $item['pill'] ) && is_array( $item['pill'] ) ) {
					$html .= '<span class="wenpai-fold__side">' . self::pill_html( self::pill_args( $item['pill'] ) ) . '</span>';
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
				$html     .= '<div class="wenpai-statbar__item"><dt>' . esc_html( isset( $item['label'] ) ? (string) $item['label'] : '' ) . '</dt>';
				$val_attrs = isset( $item['value_attrs'] ) && is_array( $item['value_attrs'] ) ? self::extra_attrs( array( 'attrs' => $item['value_attrs'] ) ) : '';
				if ( ! empty( $item['empty'] ) ) {
					$text  = isset( $item['empty_text'] ) && '' !== (string) $item['empty_text'] ? (string) $item['empty_text'] : $none;
					$html .= '<dd class="is-none"' . $val_attrs . '>' . esc_html( $text ) . '</dd>';
				} else {
					$html .= '<dd' . $val_attrs . '>' . esc_html( isset( $item['value'] ) ? (string) $item['value'] : '' );
					if ( isset( $item['unit'] ) && '' !== (string) $item['unit'] ) {
						$html .= ' <small>' . esc_html( (string) $item['unit'] ) . '</small>';
					}
					$html .= '</dd>';
				}
				if ( isset( $item['desc'] ) && '' !== (string) $item['desc'] ) {
					$html .= '<p>' . esc_html( (string) $item['desc'] ) . '</p>';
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

		/**
		 * Echo a brand mark (page pattern).
		 *
		 * @param array $args Arguments.
		 */
		public static function logo( $args = array() ) {
			self::emit( self::logo_html( $args ) );
		}

		/**
		 * Return brand mark markup: span.wenpai-logo for a third-party vendor.
		 *
		 * It says who something is. Status belongs to tile().
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $text  One or two characters when there is no image.
		 *     @type string $html  svg or img (kses post), wins over text.
		 *     @type string $size  ''|sm|xs → 36 / 24 / 20 px.
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function logo_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::logo' );
			$size  = self::state( isset( $args['size'] ) ? $args['size'] : '', array( '', 'sm', 'xs' ), '', 'Wenpai_Admin_UI::logo' );
			$class = self::classes( array( 'wenpai-logo', '' !== $size ? 'wenpai-logo--' . $size : '', self::extra_class( $args ) ) );
			if ( isset( $args['html'] ) && '' !== (string) $args['html'] ) {
				$inner = self::kses( (string) $args['html'], 'post' );
			} else {
				$inner = esc_html( isset( $args['text'] ) ? (string) $args['text'] : '' );
			}
			return '<span class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . $inner . '</span>';
		}

		/**
		 * Echo a chart frame (page pattern).
		 *
		 * @param array $args Arguments.
		 */
		public static function chart_frame( $args = array() ) {
			self::emit( self::chart_frame_html( $args ) );
		}

		/**
		 * Return chart frame markup: figure.wenpai-chart with a caption, a
		 * fixed-height plot area, an empty state and an optional data table.
		 *
		 * The kit owns the frame only; the product draws the chart.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title      Caption (figcaption).
		 *     @type string $plot_html  The chart: inline svg or a canvas (kses chart).
		 *     @type string $empty_text When set, the empty state is printed and
		 *                              plot_html / table_html are not.
		 *     @type string $aria_label Text alternative; puts role="img" on the plot.
		 *     @type string $table_html Same data as a table (kses post), inside
		 *                              details.wenpai-chart__data.
		 *     @type array  $strings    Override kit strings (chart_data).
		 *     @type string $class      Extra classes on figure.
		 *     @type array  $attrs      Extra attributes on figure.
		 * }
		 * @return string
		 */
		public static function chart_frame_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::chart_frame' );
			$empty = isset( $args['empty_text'] ) ? (string) $args['empty_text'] : '';
			$html  = '<figure class="' . esc_attr( self::classes( array( 'wenpai-chart', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>';
			if ( isset( $args['title'] ) && '' !== (string) $args['title'] ) {
				$html .= '<figcaption>' . esc_html( (string) $args['title'] ) . '</figcaption>';
			}
			if ( '' !== $empty ) {
				return $html . '<div class="wenpai-chart__plot is-empty"><p>' . esc_html( $empty ) . '</p></div></figure>';
			}
			$html .= '<div class="wenpai-chart__plot"';
			if ( isset( $args['aria_label'] ) && '' !== (string) $args['aria_label'] ) {
				$html .= ' role="img" aria-label="' . esc_attr( (string) $args['aria_label'] ) . '"';
			}
			$html .= '>' . ( isset( $args['plot_html'] ) ? self::kses( (string) $args['plot_html'], 'chart' ) : '' ) . '</div>';
			if ( isset( $args['table_html'] ) && '' !== (string) $args['table_html'] ) {
				$html .= '<details class="wenpai-chart__data"><summary>' . esc_html( self::ui_string( $args, 'chart_data', '查看数据' ) ) . '</summary>';
				$html .= self::kses( (string) $args['table_html'], 'post' ) . '</details>';
			}
			return $html . '</figure>';
		}

		/**
		 * Echo an equal-height 3-column (or 2-column) module/service hub card grid (kit 0.12.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function module_grid( $args = array() ) {
			self::emit( self::module_grid_html( $args ) );
		}

		/**
		 * Return equal-height module/service hub card grid markup (kit 0.12.0, D-38).
		 *
		 * Pairs with fold_list() below it on multi-module hub tabs (Features / Services / Modules):
		 * up to 3 semantic-tinted featured cards on top, muted single-line list below.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items Array of card items: {
		 *         @type string $title          Card heading (14px regular).
		 *         @type string $desc           Concise summary (12px muted).
		 *         @type string $icon           Wenpai_Admin_Icons semantic name.
		 *         @type string $icon_html      Raw inline SVG (kses svg), wins over icon.
		 *         @type string $logo           1–2 char brand fallback.
		 *         @type string $logo_html      Brand SVG/img (kses logo).
		 *         @type string $tone           Tile state: accent|ok|warn|bad|mute|'' (default accent).
		 *         @type string $control_html   Top-right control markup (switch_html / pill_html; kses control).
		 *         @type array  $pill           Alternative top-right pill args (label/text + tone/state).
		 *         @type string $status         Bottom-left status summary text.
		 *         @type string $status_tone    Status dot tone: ok|warn|bad|mute|'' ('' omits dot unless status_dot is true).
		 *         @type bool   $status_dot     Force a neutral dot when status_tone is ''.
		 *         @type array  $status_attrs   Extra attributes on the status text span (e.g. data-* for live latency).
		 *         @type string $action_label   Bottom-right link button label (verb/entry, e.g. 配置 / 查看 / 了解与开通).
		 *         @type string $action_url     Bottom-right link URL.
		 *         @type string $action_variant ghost|secondary|primary (default ghost per D-38).
		 *         @type string $action_target  Optional '_blank' for external links.
		 *         @type string $action_html    Custom bottom-right action markup (kses control); wins over action_label.
		 *         @type string $class          Extra classes on card section.
		 *         @type array  $attrs          Extra attributes on card section.
		 *     }
		 *     @type int    $cols  Column count on wide screens: 3 (default) or 2.
		 *     @type string $class Extra classes on grid wrapper.
		 *     @type array  $attrs Extra attributes on grid wrapper.
		 * }
		 * @return string
		 */
		public static function module_grid_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::module_grid' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( array() === $items ) {
				return '';
			}
			$cols = isset( $args['cols'] ) && 2 === (int) $args['cols'] ? 2 : 3;
			$gcls = self::classes( array( 'wenpai-module-grid', 2 === $cols ? 'wenpai-module-grid--2' : '', self::extra_class( $args ) ) );
			$html = '<div class="' . esc_attr( $gcls ) . '"' . self::extra_attrs( $args ) . '>';

			foreach ( $items as $raw_item ) {
				if ( ! is_array( $raw_item ) ) {
					continue;
				}
				$title = isset( $raw_item['title'] ) ? (string) $raw_item['title'] : '';
				$desc  = isset( $raw_item['desc'] ) ? (string) $raw_item['desc'] : '';
				$tone  = isset( $raw_item['tone'] ) ? (string) $raw_item['tone'] : 'accent';
				$mark  = self::logo_slot( $raw_item, '' );
				if ( '' === $mark && ( ! empty( $raw_item['icon'] ) || ! empty( $raw_item['icon_html'] ) ) ) {
					$mark = self::tile_html(
						array(
							'state'     => $tone,
							'icon'      => isset( $raw_item['icon'] ) ? (string) $raw_item['icon'] : '',
							'icon_html' => isset( $raw_item['icon_html'] ) ? (string) $raw_item['icon_html'] : '',
						)
					);
				}

				$ctl = '';
				if ( isset( $raw_item['control_html'] ) && '' !== (string) $raw_item['control_html'] ) {
					$ctl = self::kses( (string) $raw_item['control_html'], 'control' );
				} elseif ( isset( $raw_item['pill'] ) && is_array( $raw_item['pill'] ) ) {
					$ctl = self::pill_html( self::pill_args( $raw_item['pill'] ) );
				}

				$status      = isset( $raw_item['status'] ) ? (string) $raw_item['status'] : '';
				$status_tone = self::state( isset( $raw_item['status_tone'] ) ? $raw_item['status_tone'] : '', array( '', 'ok', 'warn', 'bad', 'mute' ), '', 'Wenpai_Admin_UI::module_grid' );
				$show_dot    = '' !== $status_tone || ! empty( $raw_item['status_dot'] );
				$s_attrs     = isset( $raw_item['status_attrs'] ) && is_array( $raw_item['status_attrs'] ) ? self::extra_attrs( array( 'attrs' => $raw_item['status_attrs'] ) ) : '';

				$act = '';
				if ( isset( $raw_item['action_html'] ) && '' !== (string) $raw_item['action_html'] ) {
					$act = self::kses( (string) $raw_item['action_html'], 'control' );
				} elseif ( isset( $raw_item['action_label'], $raw_item['action_url'] ) && '' !== (string) $raw_item['action_label'] && '' !== (string) $raw_item['action_url'] ) {
					$variant = isset( $raw_item['action_variant'] ) ? (string) $raw_item['action_variant'] : 'ghost';
					$btn_arg = array(
						'label'   => (string) $raw_item['action_label'],
						'href'    => (string) $raw_item['action_url'],
						'variant' => $variant,
					);
					if ( ! empty( $raw_item['action_target'] ) ) {
						$btn_arg['target'] = (string) $raw_item['action_target'];
					}
					$act = self::button_html( $btn_arg );
				}

				$ccls  = self::classes( array( 'card', 'wenpai-module-card', self::extra_class( $raw_item ) ) );
				$html .= '<section class="' . esc_attr( $ccls ) . '"' . self::extra_attrs( $raw_item ) . '>';
				$html .= '<div class="wenpai-module-card__head">';
				$html .= '<div class="wenpai-module-card__lead">' . $mark . '<div class="wenpai-module-card__body">';
				$html .= '<h3 class="wenpai-module-card__title">' . esc_html( $title ) . '</h3>';
				$html .= '</div></div>';
				if ( '' !== $ctl ) {
					$html .= '<div class="wenpai-module-card__ctl">' . $ctl . '</div>';
				}
				$html .= '</div>';
				if ( '' !== $desc ) {
					$html .= '<p class="wenpai-module-card__desc">' . esc_html( $desc ) . '</p>';
				}

				if ( '' !== $status || '' !== $act ) {
					$html .= '<div class="wenpai-module-card__foot">';
					$html .= '<span class="wenpai-module-card__status">';
					if ( $show_dot ) {
						$dot_cls = self::classes( array( 'wenpai-module-card__dot', ( '' !== $status_tone && 'mute' !== $status_tone ) ? 'is-' . $status_tone : '' ) );
						$html   .= '<i class="' . esc_attr( $dot_cls ) . '" aria-hidden="true"></i>';
					}
					$html .= '<span' . $s_attrs . '>' . esc_html( $status ) . '</span></span>';
					$html .= $act;
					$html .= '</div>';
				}
				$html .= '</section>';
			}

			return $html . '</div>';
		}
	}
}
