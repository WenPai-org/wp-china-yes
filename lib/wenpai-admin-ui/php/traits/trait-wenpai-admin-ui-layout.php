<?php
/**
 * Native screen modules, section titles, rows, next/empty states, stat area, progressbar, and button.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Layout', false ) ) {
	/**
	 * Native screen modules, section titles, rows, next/empty states, stat area, progressbar, and button.
	 */
	trait Wenpai_Admin_UI_Layout {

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
		 *     @type string $title   Title.
		 *     @type string $desc    Optional description.
		 *     @type string $desc_html Optional description HTML (kses post), wins over $desc.
		 *     @type int    $heading Level, default 2.
		 *     @type string $class   Extra classes on the heading.
		 *     @type array  $attrs   Extra attributes on the heading.
		 * }
		 * @return string
		 */
		public static function section_title_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::section_title' );
			$heading = self::heading( isset( $args['heading'] ) ? $args['heading'] : 2, 'Wenpai_Admin_UI::section_title' );
			$title   = isset( $args['title'] ) ? (string) $args['title'] : '';
			$class   = self::classes( array( 'section-title', self::extra_class( $args ) ) );
			$html    = '<h' . $heading . ' class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . esc_html( $title ) . '</h' . $heading . '>';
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
		 *     @type string $icon       Tile icon.
		 *     @type string $state      Tile state.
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
			$mod   = '' !== $href ? 'is-action' : 'is-static';
			$mod   = $control ? '' : $mod;
			$class = self::classes( array( 'simple-row', $mod, self::extra_class( $args ) ) );
			$tile  = self::logo_slot( $args, '' );
			if ( '' === $tile ) {
				$tile = self::tile_html(
					array(
						'icon'      => isset( $args['icon'] ) ? $args['icon'] : '',
						'state'     => isset( $args['state'] ) ? $args['state'] : '',
						'icon_html' => isset( $args['icon_html'] ) ? $args['icon_html'] : '',
					)
				);
			}
			$d_cls = ! empty( $args['desc_is_url'] ) ? 'd is-url' : 'd';
			$body  = '<div>';
			if ( isset( $args['title_html'] ) && '' !== (string) $args['title_html'] ) {
				$body .= '<div class="t"' . self::id_attr( $args, 'title_id' ) . '>' . self::kses( (string) $args['title_html'], 'post' ) . '</div>';
			} elseif ( isset( $args['title'] ) && '' !== (string) $args['title'] ) {
				$body .= '<div class="t"' . self::id_attr( $args, 'title_id' ) . '>' . esc_html( (string) $args['title'] ) . '</div>';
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
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $text   Main line.
		 *     @type string $meta   Secondary line.
		 *     @type string $icon   Optional tile.
		 *     @type array  $action Optional button args.
		 *     @type string $class  Extra classes.
		 *     @type array  $attrs  Extra attributes.
		 * }
		 * @return string
		 */
		public static function empty_state_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::empty_state' );
			$class = self::classes( array( 'empty', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			if ( isset( $args['icon'] ) && '' !== (string) $args['icon'] ) {
				$html .= self::tile_html(
					array(
						'icon'      => $args['icon'],
						'state'     => isset( $args['state'] ) ? $args['state'] : '',
						'icon_html' => isset( $args['icon_html'] ) ? $args['icon_html'] : '',
					)
				);
			}
			$html .= '<p>' . esc_html( isset( $args['text'] ) ? (string) $args['text'] : '' ) . '</p>';
			if ( isset( $args['meta'] ) && '' !== (string) $args['meta'] ) {
				$html .= '<p class="meta">' . esc_html( (string) $args['meta'] ) . '</p>';
			}
			if ( isset( $args['action'] ) && is_array( $args['action'] ) ) {
				$html .= self::button_html( $args['action'] );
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
		 * Return StatArea markup. Area only (no Chart.js). SVG when !empty and points>=2.
		 *
		 * @param array $args {
		 *     Arguments for the StatArea card.
		 *     @type string $label  Visible label.
		 *     @type string $value  Big number or empty-state text.
		 *     @type string $unit   Optional unit beside value.
		 *     @type string $delta  Optional positive delta text (.delta; color --wenpai-ok-ink).
		 *     @type string $desc   Description (.d); when empty, say when data appears.
		 *     @type array  $points Number list for Area sparkline.
		 *     @type bool   $empty  True → .v.none, no SVG.
		 *     @type bool   $busy   True → .is-busy + spin line (no .btn.is-loading).
		 *     @type string $icon   Optional icon name for .k.
		 *     @type string $class  Extra classes.
		 *     @type array  $attrs  Extra attributes.
		 * }
		 * @return string
		 */
		public static function stat_area_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::stat_area' );
			$empty = ! empty( $args['empty'] );
			$busy  = ! empty( $args['busy'] );
			$class = self::classes(
				array(
					'card',
					'stat-a',
					$busy ? 'is-busy' : '',
					self::extra_class( $args ),
				)
			);
			$attrs = $args;
			if ( $busy ) {
				if ( ! isset( $attrs['attrs'] ) || ! is_array( $attrs['attrs'] ) ) {
					$attrs['attrs'] = array();
				}
				$attrs['attrs']['aria-busy'] = 'true';
			}
			$html  = '<article class="' . esc_attr( $class ) . '"' . self::extra_attrs( $attrs ) . '>';
			$html .= '<div class="k">';
			if ( isset( $args['icon'] ) && '' !== (string) $args['icon'] ) {
				$html .= self::icon_svg( (string) $args['icon'] );
			}
			$html .= esc_html( isset( $args['label'] ) ? (string) $args['label'] : '' );
			$html .= '</div>';

			$value = isset( $args['value'] ) ? (string) $args['value'] : '';
			if ( $empty ) {
				$html .= '<div class="v none">' . esc_html( $value ) . '</div>';
			} else {
				$html .= '<div class="v">' . esc_html( $value );
				if ( isset( $args['unit'] ) && '' !== (string) $args['unit'] ) {
					$html .= '<small>' . esc_html( (string) $args['unit'] ) . '</small>';
				}
				if ( isset( $args['delta'] ) && '' !== (string) $args['delta'] ) {
					$html .= '<span class="delta">' . esc_html( (string) $args['delta'] ) . '</span>';
				}
				$html .= '</div>';
			}

			$html .= '<div class="d">' . esc_html( isset( $args['desc'] ) ? (string) $args['desc'] : '' ) . '</div>';

			if ( $busy ) {
				$html .= '<div class="stat-a-busy"><span class="spin" aria-hidden="true"></span>' . esc_html( '正在…' ) . '</div>';
			}

			$points = isset( $args['points'] ) && is_array( $args['points'] ) ? $args['points'] : array();
			if ( ! $empty && count( $points ) >= 2 ) {
				$html .= self::area_svg_html( $points );
			}

			return $html . '</article>';
		}

		/**
		 * Inline Area sparkline SVG (viewBox 300×44). Trusted path math; kses for safety.
		 *
		 * @param array $points Numbers.
		 * @return string
		 */
		private static function area_svg_html( array $points ) {
			$w  = 300;
			$h  = 44;
			$n  = count( $points );
			$mx = 0.0;
			foreach ( $points as $p ) {
				$v = (float) $p;
				if ( $v > $mx ) {
					$mx = $v;
				}
			}
			if ( $mx <= 0 ) {
				$mx = 1.0;
			}
			$coords = array();
			for ( $i = 0; $i < $n; $i++ ) {
				$x        = ( 1 === $n ) ? 0.0 : ( $i * $w ) / ( $n - 1 );
				$y        = $h - 6 - ( ( (float) $points[ $i ] ) / $mx ) * ( $h - 12 );
				$coords[] = sprintf( '%.1f,%.1f', $x, $y );
			}
			$d    = 'M' . implode( ' L', $coords );
			$fill = $d . ' L' . $w . ',' . $h . ' L0,' . $h . ' Z';
			$gid  = 'wenpai-area-' . substr( md5( $d ), 0, 8 );
			$svg  = '<svg class="area" viewBox="0 0 300 44" preserveAspectRatio="none" aria-hidden="true">';
			$svg .= '<defs><linearGradient id="' . esc_attr( $gid ) . '" x1="0" y1="0" x2="0" y2="1">';
			$svg .= '<stop offset="0" stop-color="var(--wenpai-accent)" stop-opacity=".18" />';
			$svg .= '<stop offset="1" stop-color="var(--wenpai-accent)" stop-opacity="0" />';
			$svg .= '</linearGradient></defs>';
			$svg .= '<path d="' . esc_attr( $fill ) . '" fill="url(#' . esc_attr( $gid ) . ')" />';
			$svg .= '<path d="' . esc_attr( $d ) . '" fill="none" stroke="var(--wenpai-accent)" stroke-width="1.75" stroke-linejoin="round" />';
			$svg .= '</svg>';
			return self::kses( $svg, 'svg' );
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
		 * Return progressbar markup. role=progressbar + aria-valuenow/min/max.
		 *
		 * Batch-task tick loops stay in the product (ARCHITECTURE §1.11).
		 * This helper is display only.
		 *
		 * @param array $args {
		 *     Arguments for the progressbar.
		 *     @type float  $value          Current occupancy. Ignored if indeterminate.
		 *     @type float  $min            Default 0.
		 *     @type float  $max            Default 100.
		 *     @type string $state          ''|warn|bad.
		 *     @type string $label          aria-label (e.g. 预算占用).
		 *     @type string $text           Visible percent; default derived from value/max.
		 *     @type bool   $indeterminate  True → omit aria-valuenow; .is-indeterminate.
		 *     @type string $class          Extra classes on .progress.
		 *     @type array  $attrs          Extra attributes on the progressbar node.
		 * }
		 * @return string
		 */
		public static function progressbar_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::progressbar' );
			$state = self::state( isset( $args['state'] ) ? $args['state'] : '', self::$progress_states, '', 'Wenpai_Admin_UI::progressbar' );
			$min   = isset( $args['min'] ) ? (float) $args['min'] : 0.0;
			$max   = isset( $args['max'] ) ? (float) $args['max'] : 100.0;
			if ( $max <= $min ) {
				self::doing_it_wrong( 'max must be greater than min.', 'Wenpai_Admin_UI::progressbar' );
				$max = $min + 1.0;
			}
			$indet = ! empty( $args['indeterminate'] );
			$value = isset( $args['value'] ) ? (float) $args['value'] : 0.0;
			$span  = $max - $min;
			$raw   = $indet ? 0.0 : ( ( $value - $min ) / $span ) * 100.0;
			$fill  = max( 0.0, min( 100.0, $raw ) );
			$now   = max( $min, min( $max, $value ) );
			if ( array_key_exists( 'text', $args ) ) {
				$text = (string) $args['text'];
			} elseif ( $indet ) {
				$text = '';
			} else {
				$text = ( abs( $raw - round( $raw ) ) < 0.05 )
					? (string) (int) round( $raw ) . '%'
					: rtrim( rtrim( sprintf( '%.1F', $raw ), '0' ), '.' ) . '%';
			}
			$class = self::classes(
				array(
					'progress',
					$state,
					$indet ? 'is-indeterminate' : '',
					self::extra_class( $args ),
				)
			);
			$aria  = ' role="progressbar"';
			$aria .= ' aria-valuemin="' . esc_attr( self::progress_number( $min ) ) . '"';
			$aria .= ' aria-valuemax="' . esc_attr( self::progress_number( $max ) ) . '"';
			if ( ! $indet ) {
				$aria .= ' aria-valuenow="' . esc_attr( self::progress_number( $now ) ) . '"';
				if ( '' !== $text ) {
					$aria .= ' aria-valuetext="' . esc_attr( $text ) . '"';
				}
			}
			if ( isset( $args['label'] ) && '' !== (string) $args['label'] ) {
				$aria .= ' aria-label="' . esc_attr( (string) $args['label'] ) . '"';
			}
			$html  = '<div class="progress-wrap">';
			$html .= '<div class="' . esc_attr( $class ) . '"' . $aria . self::extra_attrs( $args, array( 'role' ) ) . '>';
			if ( $indet ) {
				$html .= '<i aria-hidden="true"></i>';
			} else {
				$html .= '<i aria-hidden="true" style="width:' . esc_attr( self::progress_number( $fill ) ) . '%"></i>';
			}
			$html .= '</div>';
			if ( '' !== $text ) {
				$html .= '<span class="progress-pct">' . esc_html( $text ) . '</span>';
			}
			return $html . '</div>';
		}

		/**
		 * Format a number for attributes (dot decimal, trim trailing zeros).
		 *
		 * @param float $n Number.
		 * @return string
		 */
		private static function progress_number( $n ) {
			if ( abs( $n - round( $n ) ) < 0.0005 ) {
				return (string) (int) round( $n );
			}
			return rtrim( rtrim( sprintf( '%.2F', $n ), '0' ), '.' );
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
		 * Return button markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $label      Button text.
		 *     @type string $variant    primary|secondary|ghost|danger. Default secondary.
		 *     @type string $size       ''|sm|xs. Default ''.
		 *     @type string $href       Output <a> when set.
		 *     @type string $target     For <a>; _blank adds rel and screen-reader hint.
		 *     @type string $type       button|submit for <button>. Default button.
		 *     @type string $name       <button> name.
		 *     @type string $value      <button> value.
		 *     @type bool   $disabled   Disabled. With href: <a role="link" aria-disabled="true"
		 *                              tabindex="-1"> and no href, target or rel.
		 *     @type bool   $need_apply data-wenpai-need-apply.
		 *     @type string $busy_label data-wenpai-busy.
		 *     @type string $new_tab_label Screen-reader hint after a target="_blank" link.
		 *                                 Default 「（在新标签页打开）」 (same as Shell new_tab_label
		 *                                 and Settings strings['new_tab']); '' prints none.
		 *     @type string $class      Extra classes.
		 *     @type array  $attrs      Extra attributes.
		 * }
		 * @return string
		 */
		public static function button_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::button' );
			$variant = isset( $args['variant'] ) ? (string) $args['variant'] : 'secondary';
			if ( ! in_array( $variant, self::$button_variants, true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid button variant 「%s」.', $variant ), 'Wenpai_Admin_UI::button' );
				$variant = 'secondary';
			}
			$size = isset( $args['size'] ) ? (string) $args['size'] : '';
			if ( '' !== $size && ! in_array( $size, array( 'sm', 'xs' ), true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid button size 「%s」.', $size ), 'Wenpai_Admin_UI::button' );
				$size = '';
			}
			$label = isset( $args['label'] ) ? (string) $args['label'] : '';
			$class = self::classes( array( 'btn', 'btn-' . $variant, '' !== $size ? 'btn-' . $size : '', self::extra_class( $args ) ) );
			$href  = isset( $args['href'] ) ? (string) $args['href'] : '';
			$skip  = array();
			$extra = '';
			if ( ! empty( $args['need_apply'] ) ) {
				$extra .= ' data-wenpai-need-apply';
			}
			if ( isset( $args['busy_label'] ) && '' !== (string) $args['busy_label'] ) {
				$extra .= ' data-wenpai-busy="' . esc_attr( (string) $args['busy_label'] ) . '"';
			}
			if ( '' !== $href ) {
				$target = isset( $args['target'] ) ? trim( (string) $args['target'] ) : '';
				if ( in_array( strtolower( $target ), array( '_blank', '_self', '_parent', '_top' ), true ) ) {
					$target = strtolower( $target );
				}
				if ( ! empty( $args['disabled'] ) ) {
					// No href, out of the Tab order: a disabled link must not navigate or take focus.
					// Styled by .btn[aria-disabled="true"]. Without permission, do not call button() at all.
					return '<a class="' . esc_attr( $class ) . '" role="link" aria-disabled="true" tabindex="-1"' . self::extra_attrs( $args, array( 'role', 'aria-disabled' ) ) . '>' . esc_html( $label ) . '</a>';
				}
				$html = '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '"';
				if ( '' !== $target ) {
					$html .= ' target="' . esc_attr( $target ) . '"';
				}
				$hint = '';
				if ( '_blank' === $target ) {
					$html .= ' rel="noopener noreferrer"';
					$tab   = array_key_exists( 'new_tab_label', $args ) ? (string) $args['new_tab_label'] : '（在新标签页打开）';
					$hint  = '' === $tab ? '' : '<span class="screen-reader-text">' . esc_html( $tab ) . '</span>';
				}
				$html .= $extra . self::extra_attrs( $args, $skip ) . '>' . esc_html( $label ) . $hint . '</a>';
				return $html;
			}
			$type = isset( $args['type'] ) ? (string) $args['type'] : 'button';
			if ( ! in_array( $type, array( 'button', 'submit' ), true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid button type 「%s」.', $type ), 'Wenpai_Admin_UI::button' );
				$type = 'button';
			}
			$html = '<button type="' . esc_attr( $type ) . '" class="' . esc_attr( $class ) . '"';
			if ( isset( $args['name'] ) && '' !== (string) $args['name'] ) {
				$html .= ' name="' . esc_attr( (string) $args['name'] ) . '"';
			}
			$form_id = '';
			if ( isset( $args['form'] ) && '' !== (string) $args['form'] ) {
				$form_id = (string) $args['form'];
			} elseif ( isset( $args['attrs']['form'] ) && is_scalar( $args['attrs']['form'] ) && '' !== (string) $args['attrs']['form'] ) {
				$form_id = (string) $args['attrs']['form'];
			}
			if ( '' !== $form_id ) {
				$html .= ' form="' . esc_attr( $form_id ) . '"';
			}
			if ( array_key_exists( 'value', $args ) ) {
				$html .= ' value="' . esc_attr( (string) $args['value'] ) . '"';
			}
			if ( ! empty( $args['disabled'] ) ) {
				$html .= ' disabled';
			}
			$html .= $extra . self::extra_attrs( $args, $skip ) . '>' . esc_html( $label ) . '</button>';
			return $html;
		}
	}
}
