<?php
/**
 * StatArea sparkline, progressbar, and button render implementations.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Layout_Metrics', false ) ) {
	/**
	 * StatArea sparkline, progressbar, and button render implementations.
	 */
	trait Wenpai_Admin_UI_Layout_Metrics {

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
		 *     @type array  $points     Number list for Area sparkline.
		 *     @type bool   $empty      True → .v.none.is-empty with em-dash "—", no SVG.
		 *     @type string $empty_text Optional fallback note for .d when empty and desc is blank.
		 *     @type string $value_type Optional explicit KPI value type ("text" forces downgraded display).
		 *     @type bool   $busy       True → .is-busy + spin line (no .btn.is-loading).
		 *     @type string $icon       Optional icon name for .k.
		 *     @type string $class      Extra classes.
		 *     @type array  $attrs      Extra attributes.
		 * }
		 * @return string
		 */
		private static function render_stat_area_html( $args = array() ) {
			$args     = self::args( $args, 'Wenpai_Admin_UI::stat_area' );
			$kpi      = self::classify_kpi_value( $args );
			$is_empty = 'empty' === $kpi['kind'];
			$busy     = ! empty( $args['busy'] );
			$class    = self::classes(
				array(
					'card',
					'stat-a',
					$busy ? 'is-busy' : '',
					self::extra_class( $args ),
				)
			);
			$attrs    = $args;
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

			if ( $is_empty ) {
				$html .= '<div class="v none is-empty">' . esc_html( $kpi['display'] ) . '</div>';
			} else {
				$val_class = self::classes(
					array(
						'v',
						'text' === $kpi['kind'] ? 'wenpai-stat__val--text' : '',
						'zero' === $kpi['kind'] ? 'is-zero' : '',
					)
				);
				$html     .= '<div class="' . esc_attr( $val_class ) . '">' . esc_html( $kpi['display'] );
				if ( isset( $args['unit'] ) && '' !== (string) $args['unit'] ) {
					$html .= '<small>' . esc_html( (string) $args['unit'] ) . '</small>';
				}
				if ( isset( $args['delta'] ) && '' !== (string) $args['delta'] ) {
					$html .= '<span class="delta">' . esc_html( (string) $args['delta'] ) . '</span>';
				}
				$html .= '</div>';
			}

			$desc = isset( $args['desc'] ) ? (string) $args['desc'] : '';
			if ( $is_empty && '' === $desc && isset( $args['empty_text'] ) && '' !== (string) $args['empty_text'] ) {
				$desc = (string) $args['empty_text'];
			}
			$html .= '<div class="d">' . esc_html( $desc ) . '</div>';

			if ( $busy ) {
				$html .= '<div class="stat-a-busy"><span class="spin" aria-hidden="true"></span>' . esc_html( '正在…' ) . '</div>';
			}

			$points = isset( $args['points'] ) && is_array( $args['points'] ) ? $args['points'] : array();
			if ( ! $is_empty && count( $points ) >= 2 ) {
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
		private static function render_progressbar_html( $args = array() ) {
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
		private static function render_button_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::button' );
			$variant = isset( $args['variant'] ) && is_scalar( $args['variant'] ) ? (string) $args['variant'] : 'secondary';
			if ( ! in_array( $variant, self::$button_variants, true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid button variant 「%s」.', $variant ), 'Wenpai_Admin_UI::button' );
				$variant = 'secondary';
			}
			$size = isset( $args['size'] ) && is_scalar( $args['size'] ) ? (string) $args['size'] : '';
			if ( '' !== $size && ! in_array( $size, array( 'sm', 'xs' ), true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid button size 「%s」.', $size ), 'Wenpai_Admin_UI::button' );
				$size = '';
			}
			$label = isset( $args['label'] ) && is_scalar( $args['label'] ) ? (string) $args['label'] : '';
			$class = self::classes( array( 'btn', 'btn-' . $variant, '' !== $size ? 'btn-' . $size : '', self::extra_class( $args ) ) );
			$href  = isset( $args['href'] ) && is_scalar( $args['href'] ) ? (string) $args['href'] : '';
			$skip  = array();
			$extra = '';
			if ( ! empty( $args['need_apply'] ) ) {
				$extra .= ' data-wenpai-need-apply';
			}
			if ( isset( $args['busy_label'] ) && '' !== (string) $args['busy_label'] ) {
				$extra .= ' data-wenpai-busy="' . esc_attr( (string) $args['busy_label'] ) . '"';
			}
			if ( '' !== $href ) {
				$target   = isset( $args['target'] ) && is_scalar( $args['target'] ) ? trim( (string) $args['target'] ) : '';
				$explicit = ! empty( $args['external'] );
				if ( '' === $target && $explicit ) {
					$target = '_blank';
				}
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
				$hint  = '';
				$arrow = '';
				if ( '_blank' === $target ) {
					$html      .= ' rel="noopener noreferrer"';
					$tab        = array_key_exists( 'new_tab_label', $args ) && is_scalar( $args['new_tab_label'] ) ? (string) $args['new_tab_label'] : '（在新标签页打开）';
					$hint       = '' === $tab ? '' : '<span class="screen-reader-text">' . esc_html( $tab ) . '</span>';
					$show_arrow = array_key_exists( 'external', $args ) ? ! empty( $args['external'] ) : true;
					if ( $show_arrow && false === strpos( $label, '↗' ) ) {
						$arrow = '<span aria-hidden="true"> ↗</span>';
					}
				}
				$html .= $extra . self::extra_attrs( $args, $skip ) . '>' . esc_html( $label ) . $arrow . $hint . '</a>';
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
			if ( array_key_exists( 'value', $args ) && is_scalar( $args['value'] ) ) {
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
