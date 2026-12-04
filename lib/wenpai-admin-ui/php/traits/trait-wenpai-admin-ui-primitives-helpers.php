<?php
/**
 * Task list, log list, confirmation attributes, and wizard shell UI primitives.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Primitives_Helpers', false ) ) {
	/**
	 * Task list, log list, confirmation attributes, and wizard shell UI primitives.
	 */
	trait Wenpai_Admin_UI_Primitives_Helpers {

		/**
		 * Echo an async task block (progress + counts + live meta).
		 *
		 * @param array $args Arguments.
		 */
		public static function task( $args = array() ) {
			self::emit( self::task_html( $args ) );
		}

		/**
		 * Return task block markup. Product wraps it in card_open / card_foot.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type int    $now    Current progress value.
		 *     @type int    $total  Maximum value.
		 *     @type bool   $stopped Bar turns warn (paused / stalled).
		 *     @type bool   $bad    Bar turns bad (failed batch).
		 *     @type array  $counts Pill argument arrays (ok / pending / failed / state).
		 *     @type string $meta   Live region sentence (aria-live polite).
		 *     @type string $meta_html Same sentence as HTML (kses post), wins over meta:
		 *                         e.g. numbers in <b>.
		 *     @type bool   $bar    false drops the progress bar (counts and sentence only).
		 *     @type string $class  Extra classes on .wenpai-task.
		 *     @type array  $attrs  Extra attributes.
		 * }
		 * @return string
		 */
		public static function task_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::task' );
			$now   = (int) ( isset( $args['now'] ) ? $args['now'] : 0 );
			$total = (int) ( isset( $args['total'] ) ? $args['total'] : 0 );
			$pct   = $total > 0 ? min( 100, (int) round( $now * 100 / $total ) ) : 0;
			$bar   = 'wenpai-task-bar';
			if ( ! empty( $args['stopped'] ) ) {
				$bar .= ' is-stopped';
			}
			if ( ! empty( $args['bad'] ) ) {
				$bar .= ' is-bad';
			}
			$now      = (int) ( isset( $args['now'] ) ? $args['now'] : 0 );
			$total    = (int) ( isset( $args['total'] ) ? $args['total'] : 0 );
			$pct      = $total > 0 ? min( 100, (int) round( $now * 100 / $total ) ) : 0;
			$bar_html = '<div class="' . esc_attr( $bar ) . '" role="progressbar" aria-valuemin="0" aria-valuemax="' . esc_attr( (string) $total ) . '" aria-valuenow="' . esc_attr( (string) $now ) . '"><i style="width:' . $pct . '%"></i></div>';
			if ( array_key_exists( 'bar', $args ) && false === $args['bar'] ) {
				$bar_html = '';
			}
			$counts = isset( $args['counts'] ) && is_array( $args['counts'] ) ? $args['counts'] : array();
			$html   = '<div class="' . esc_attr( self::classes( array( 'wenpai-task', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>' . $bar_html;
			if ( array() !== $counts ) {
				$html .= '<div class="wenpai-task-counts">';
				foreach ( $counts as $pill ) {
					if ( is_array( $pill ) ) {
						$html .= self::pill_html( $pill );
					}
				}
				$html .= '</div>';
			}
			if ( isset( $args['meta_html'] ) && '' !== (string) $args['meta_html'] ) {
				$html .= '<p class="wenpai-task-meta" aria-live="polite">' . self::kses( (string) $args['meta_html'], 'post' ) . '</p>';
			} elseif ( isset( $args['meta'] ) && '' !== (string) $args['meta'] ) {
				$html .= '<p class="wenpai-task-meta" aria-live="polite">' . esc_html( (string) $args['meta'] ) . '</p>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo a read-only log list.
		 *
		 * @param array $args Arguments.
		 */
		public static function log_list( $args = array() ) {
			self::emit( self::log_list_html( $args ) );
		}

		/**
		 * Return log list markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array $items array of array{ tone, label, count?, when?, detail }.
		 *                        Optional item keys:
		 *                        'logo' / 'logo_html' brand mark before the label
		 *                        (logo_html: svg or img, kses logo; wins over logo);
		 *                        'pill' => false prints the label as plain text, no pill;
		 *                        'meta' plain text after the label (e.g. #128);
		 *                        'aside' list of plain strings in a right column
		 *                        (tokens, latency).
		 *     @type array $empty Optional empty_state arguments when items is empty.
		 *     @type string $class Extra classes on ul.wenpai-log.
		 *     @type array $attrs  Extra attributes.
		 * }
		 * @return string
		 */
		public static function log_list_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::log_list' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( array() === $items ) {
				return isset( $args['empty'] ) && is_array( $args['empty'] ) ? self::empty_state_html( $args['empty'] ) : '';
			}
			$html = '<ul class="' . esc_attr( self::classes( array( 'wenpai-log', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$aside = array();
				if ( isset( $item['aside'] ) ) {
					foreach ( (array) $item['aside'] as $bit ) {
						if ( is_scalar( $bit ) && '' !== (string) $bit ) {
							$aside[] = '<span>' . esc_html( (string) $bit ) . '</span>';
						}
					}
				}
				$html .= array() === $aside ? '<li><div class="n">' : '<li class="has-aside"><div class="n">';
				$html .= self::logo_slot( $item, 'sm' );
				$label = isset( $item['label'] ) ? (string) $item['label'] : '';
				if ( array_key_exists( 'pill', $item ) && false === $item['pill'] ) {
					$html .= '<span class="wenpai-log__label">' . esc_html( $label ) . '</span>';
				} else {
					$html .= self::pill_html(
						array(
							'state' => isset( $item['tone'] ) ? (string) $item['tone'] : '',
							'text'  => $label,
						)
					);
				}
				if ( ! empty( $item['count'] ) && 1 < (int) $item['count'] ) {
					$html .= '<span class="meta"> ×' . (int) $item['count'] . '</span>';
				}
				if ( isset( $item['meta'] ) && '' !== (string) $item['meta'] ) {
					$html .= '<span class="meta">' . esc_html( (string) $item['meta'] ) . '</span>';
				}
				$html .= '</div>';
				if ( array() !== $aside ) {
					$html .= '<div class="wenpai-log__aside">' . implode( '', $aside ) . '</div>';
				}
				if ( isset( $item['when'] ) && '' !== (string) $item['when'] ) {
					$html .= '<div class="when">' . esc_html( (string) $item['when'] ) . '</div>';
				}
				$html .= '<div class="p">' . esc_html( isset( $item['detail'] ) ? (string) $item['detail'] : '' ) . '</div></li>';
			}
			return $html . '</ul>';
		}

		/**
		 * Attributes that wire an element to the kit confirm dialog (0.5.3).
		 *
		 * @param string $text Confirmation sentence shown in the dialog body.
		 * @param array  $args Optional. title / gate / danger / primary / ok_label / cancel_label / more_label / more_url.
		 * @return string Escaped attribute string with a leading space.
		 */
		public static function confirm_attrs( $text, $args = array() ) {
			$out  = ' data-wenpai-confirm="' . esc_attr( (string) $text ) . '"';
			$args = is_array( $args ) ? $args : array();
			if ( ! empty( $args['title'] ) ) {
				$out .= ' data-wenpai-confirm-title="' . esc_attr( (string) $args['title'] ) . '"';
			}
			if ( ! empty( $args['gate'] ) ) {
				$out .= ' data-wenpai-confirm-gate="' . esc_attr( (string) $args['gate'] ) . '"';
			}
			if ( ! empty( $args['danger'] ) ) {
				$out .= ' data-wenpai-confirm-danger="1"';
			}
			if ( ! empty( $args['primary'] ) ) {
				$out .= ' data-wenpai-confirm-primary="1"';
			}
			if ( ! empty( $args['ok_label'] ) ) {
				$out .= ' data-wenpai-confirm-ok="' . esc_attr( (string) $args['ok_label'] ) . '"';
			}
			if ( ! empty( $args['cancel_label'] ) ) {
				$out .= ' data-wenpai-confirm-cancel="' . esc_attr( (string) $args['cancel_label'] ) . '"';
			}
			if ( ! empty( $args['more_label'] ) && ! empty( $args['more_url'] ) ) {
				$out .= ' data-wenpai-confirm-more-label="' . esc_attr( (string) $args['more_label'] ) . '"';
				$out .= ' data-wenpai-confirm-more-url="' . esc_url( (string) $args['more_url'] ) . '"';
			}
			return $out;
		}

		/**
		 * Open a wizard page shell (narrow column + steps + optional jump notice).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $steps  steps() items.
		 *     @type int    $current Current step index for steps().
		 *     @type string $notice Optional jump-back sentence (kit notice, info).
		 *     @type string $class  Extra classes on .wenpai-wizard.
		 * }
		 * @return void
		 */
		public static function wizard_open( $args = array() ) {
			$class = self::classes( array( 'wenpai-wizard', self::extra_class( $args ) ) );
			echo '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- extra_attrs escapes each value.
			if ( isset( $args['steps'] ) && is_array( $args['steps'] ) ) {
				self::steps(
					array(
						'items'   => $args['steps'],
						'current' => isset( $args['current'] ) ? (int) $args['current'] : 0,
					)
				);
			}
			if ( isset( $args['notice'] ) && '' !== (string) $args['notice'] ) {
				self::notice(
					array(
						'level' => 'info',
						'text'  => (string) $args['notice'],
						'wrap'  => false,
					)
				);
			}
		}

		/**
		 * Close the wizard shell.
		 *
		 * @return void
		 */
		public static function wizard_close() {
			echo '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static closing tag.
		}
	}
}
