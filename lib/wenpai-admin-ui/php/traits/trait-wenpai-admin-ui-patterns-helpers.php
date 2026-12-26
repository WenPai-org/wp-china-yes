<?php
/**
 * Logo, chart frame, and module grid UI pattern helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Patterns_Helpers', false ) ) {
	/**
	 * Logo, chart frame, and module grid UI pattern helpers.
	 */
	trait Wenpai_Admin_UI_Patterns_Helpers {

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
		 *     @type int    $cols       Column count on wide screens: 3 (default) or 2; auto-selects 2 for 2 or 4 items when omitted.
		 *     @type string $icon_style Optional icon style ('bare'|'tile'|'none'); inherits Shell row_icon_style when omitted.
		 *     @type string $class      Extra classes on grid wrapper.
		 *     @type array  $attrs      Extra attributes on grid wrapper.
		 * }
		 * @return string
		 */
		public static function module_grid_html( $args = array() ) {
			$args        = self::args( $args, 'Wenpai_Admin_UI::module_grid' );
			$items       = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$valid_items = array();
			foreach ( $items as $raw_item ) {
				if ( is_array( $raw_item ) ) {
					$valid_items[] = $raw_item;
				}
			}
			if ( array() === $valid_items ) {
				return '';
			}
			if ( isset( $args['cols'] ) ) {
				$cols = 2 === (int) $args['cols'] ? 2 : 3;
			} elseif ( in_array( count( $valid_items ), array( 2, 4 ), true ) ) {
				$cols = 2;
			} else {
				$cols = 3;
			}
			$grid_icon_style = self::resolve_icon_style( $args, true, 'Wenpai_Admin_UI::module_grid' );
			$gcls            = self::classes( array( 'wenpai-module-grid', 2 === $cols ? 'wenpai-module-grid--2' : '', self::extra_class( $args ) ) );
			$html            = '<div class="' . esc_attr( $gcls ) . '"' . self::extra_attrs( $args ) . '>';

			foreach ( $valid_items as $raw_item ) {
				$title      = isset( $raw_item['title'] ) ? (string) $raw_item['title'] : '';
				$desc       = isset( $raw_item['desc'] ) ? (string) $raw_item['desc'] : '';
				$icon_style = isset( $raw_item['icon_style'] ) && '' !== (string) $raw_item['icon_style']
					? self::resolve_icon_style( $raw_item, false, 'Wenpai_Admin_UI::module_grid' )
					: $grid_icon_style;
				$mark       = self::logo_slot( $raw_item, '' );
				if ( '' === $mark && ( ! empty( $raw_item['icon'] ) || ! empty( $raw_item['icon_html'] ) ) ) {
					if ( 'bare' === $icon_style || 'none' === $icon_style ) {
						$bare_state = isset( $raw_item['tone'] ) ? (string) $raw_item['tone'] : '';
						$mark       = self::row_icon_html(
							array(
								'state'     => $bare_state,
								'icon'      => isset( $raw_item['icon'] ) ? (string) $raw_item['icon'] : '',
								'icon_html' => isset( $raw_item['icon_html'] ) ? (string) $raw_item['icon_html'] : '',
							),
							$icon_style
						);
					} else {
						$tone = isset( $raw_item['tone'] ) ? (string) $raw_item['tone'] : 'accent';
						$mark = self::tile_html(
							array(
								'state'     => $tone,
								'icon'      => isset( $raw_item['icon'] ) ? (string) $raw_item['icon'] : '',
								'icon_html' => isset( $raw_item['icon_html'] ) ? (string) $raw_item['icon_html'] : '',
							)
						);
					}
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
				$tip   = self::item_tip_html( $raw_item, $title );
				$html .= '<div class="wenpai-module-card__lead">' . $mark . '<div class="wenpai-module-card__body">';
				$html .= '<h3 class="wenpai-module-card__title">' . esc_html( $title ) . $tip . '</h3>';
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

		/**
		 * Echo a standalone collapsible disclosure card (kit 0.15.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function disclosure( $args = array() ) {
			self::emit( self::disclosure_html( $args ) );
		}

		/**
		 * Return standalone collapsible disclosure card markup: details.card.wenpai-disclosure.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title        Summary heading (required).
		 *     @type string $desc         Optional muted caption below title.
		 *     @type string $meta         Optional right-side non-wrapping summary text.
		 *     @type string $icon         Optional Wenpai_Admin_Icons semantic name.
		 *     @type string $icon_html    Optional raw inline SVG (kses svg), wins over icon.
		 *     @type string $icon_style   Icon style: 'bare' (default), 'tile', or 'none'.
		 *     @type string $state        Optional icon tone (ok|warn|bad|accent|'').
		 *     @type bool   $open         Start expanded. Default false.
		 *     @type string $body_html    Expanded body HTML (kses post).
		 *     @type string $control_html Optional action/form control HTML (kses control).
		 *     @type string $note         Optional muted footer note text inside body.
		 *     @type string $class        Extra classes on details.
		 *     @type array  $attrs        Extra attributes on details.
		 * }
		 * @return string
		 */
		public static function disclosure_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::disclosure' );
			$title = isset( $args['title'] ) ? (string) $args['title'] : '';
			$desc  = isset( $args['desc'] ) ? (string) $args['desc'] : '';
			$meta  = isset( $args['meta'] ) ? (string) $args['meta'] : '';
			$open  = ! empty( $args['open'] );

			$has_icon  = ( isset( $args['icon_html'] ) && '' !== (string) $args['icon_html'] ) || ( isset( $args['icon'] ) && '' !== (string) $args['icon'] );
			$lead_html = '';
			if ( $has_icon ) {
				$resolved_style = self::resolve_icon_style( $args, true, 'Wenpai_Admin_UI::disclosure' );
				$icon_style     = '' !== $resolved_style ? $resolved_style : 'bare';
				$lead_html      = self::row_icon_html(
					array(
						'icon'      => isset( $args['icon'] ) ? (string) $args['icon'] : '',
						'icon_html' => isset( $args['icon_html'] ) ? (string) $args['icon_html'] : '',
						'state'     => isset( $args['state'] ) ? (string) $args['state'] : '',
					),
					$icon_style
				);
			}

			$chevron = '';
			if ( class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( 'chevron-down' ) ) {
				$chevron = Wenpai_Admin_Icons::svg( 'chevron-down', 'wenpai-ico wenpai-fold__chevron' );
			}

			$cls   = self::classes( array( 'card', 'wenpai-disclosure', self::extra_class( $args ) ) );
			$html  = '<details class="' . esc_attr( $cls ) . '"' . ( $open ? ' open' : '' ) . self::extra_attrs( $args ) . '>';
			$html .= '<summary class="wenpai-disclosure__summary">';
			$html .= $lead_html;
			$html .= '<span class="wenpai-disclosure__head"><span class="wenpai-disclosure__title">' . esc_html( $title ) . '</span>';
			if ( '' !== $desc ) {
				$html .= '<span class="wenpai-disclosure__desc">' . esc_html( $desc ) . '</span>';
			}
			$html .= '</span>';
			if ( '' !== $meta ) {
				$html .= '<span class="wenpai-disclosure__meta">' . esc_html( $meta ) . '</span>';
			}
			$html .= $chevron . '</summary>';

			$body = '';
			if ( isset( $args['body_html'] ) && '' !== (string) $args['body_html'] ) {
				$body .= self::kses( (string) $args['body_html'], 'post' );
			}
			if ( isset( $args['panel_html'] ) && '' !== (string) $args['panel_html'] ) {
				$body .= '<div class="wenpai-disclosure__panel">' . self::kses( (string) $args['panel_html'], 'control' ) . '</div>';
			}
			$has_ctrl = isset( $args['control_html'] ) && '' !== (string) $args['control_html'];
			$has_note = isset( $args['note'] ) && '' !== (string) $args['note'];
			if ( $has_ctrl || $has_note ) {
				$body .= '<div class="wenpai-disclosure__foot">';
				if ( $has_note ) {
					$body .= '<p class="meta">' . esc_html( (string) $args['note'] ) . '</p>';
				}
				if ( $has_ctrl ) {
					$body .= '<div class="wenpai-disclosure__actions">' . self::kses( (string) $args['control_html'], 'control' ) . '</div>';
				}
				$body .= '</div>';
			}
			$html .= '<div class="wenpai-disclosure__body">' . $body . '</div>';
			return $html . '</details>';
		}

		/**
		 * Classify a KPI display value for statbar / stat_hub / metric_tiles / stat_area auto-routing (v0.18.0+).
		 *
		 * Rules:
		 *  - empty (explicit empty=true, "", null, "-", "--", "—"): em-dash "—" + .is-empty
		 *  - text (value_type="text" or contains Han characters /\p{Han}/u): downgraded 16px text class
		 *  - zero (numeric 0 / 0.0 / 0%): large tabular-nums + .is-zero muted color
		 *  - number (non-zero numeric): standard large tabular-nums
		 *
		 * @since 0.18.0
		 *
		 * @param array $item KPI item array.
		 * @return array{kind: string, display: string}
		 */
		private static function classify_kpi_value( array $item ) {
			$raw = array_key_exists( 'value', $item ) && null !== $item['value']
				? trim( (string) $item['value'] )
				: '';

			if ( ! empty( $item['empty'] ) || '' === $raw || in_array( $raw, array( '—', '-', '--', '–' ), true ) ) {
				return array(
					'kind'    => 'empty',
					'display' => '—',
				);
			}

			$explicit_type = isset( $item['value_type'] ) && is_scalar( $item['value_type'] )
				? strtolower( trim( (string) $item['value_type'] ) )
				: '';
			if ( 'text' === $explicit_type || 1 === preg_match( '/\p{Han}/u', $raw ) ) {
				return array(
					'kind'    => 'text',
					'display' => $raw,
				);
			}

			if ( 1 === preg_match( '/^[+-]?0+(?:\.0+)?(?:\s*%|\s*ms|\s*s|\s*px)?$/i', $raw ) ) {
				return array(
					'kind'    => 'zero',
					'display' => $raw,
				);
			}

			return array(
				'kind'    => 'number',
				'display' => $raw,
			);
		}
	}
}
