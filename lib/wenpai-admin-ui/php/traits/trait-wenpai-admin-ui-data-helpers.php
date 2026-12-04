<?php
/**
 * Suggest output, live preview, and contextual help UI helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Data_Helpers', false ) ) {
	/**
	 * Suggest output, live preview, and contextual help UI helpers.
	 */
	trait Wenpai_Admin_UI_Data_Helpers {

		/**
		 * Echo a suggest dropdown box (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function suggest_out( $args = array() ) {
			self::emit( self::suggest_out_html( $args ) );
		}

		/**
		 * Return suggest dropdown markup. The product owns the input and the
		 * fetch; this is the result slot. Kit JS moves .is-active with
		 * ArrowUp/ArrowDown and activates the item on Enter.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items array of array( label, meta?, html?, active? ).
		 *                        'html' items pass kses control.
		 *     @type string $empty Empty-state text (shown when no items).
		 *     @type string $empty_html Empty-state HTML (kses post), wins over $empty.
		 *     @type bool   $hidden Start hidden (default false).
		 *     @type string $id    Element id (for aria-controls).
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function suggest_out_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::suggest_out' );
			$items  = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$hid    = empty( $args['hidden'] ) ? '' : ' hidden';
			$idattr = self::id_attr( $args, 'id' );
			$class  = self::classes( array( 'wenpai-suggest__out', self::extra_class( $args ) ) );
			$html   = '<div class="' . esc_attr( $class ) . '"' . $idattr . $hid . ' aria-live="polite"' . self::extra_attrs( $args, array( 'id' ) ) . '>';
			$has    = false;
			$html  .= '<ul class="wenpai-suggest__list">';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$has    = true;
				$active = ! empty( $item['active'] ) ? ' class="is-active"' : '';
				$html  .= '<li' . $active . '>';
				if ( isset( $item['html'] ) ) {
					$html .= self::kses( (string) $item['html'], 'control' );
				} else {
					$label = isset( $item['label'] ) ? (string) $item['label'] : '';
					$meta  = isset( $item['meta'] ) ? (string) $item['meta'] : '';
					$html .= '<button type="button" class="wenpai-suggest__item">' . esc_html( $label );
					if ( '' !== $meta ) {
						$html .= '<span class="wenpai-suggest__meta">' . esc_html( $meta ) . '</span>';
					}
					$html .= '</button>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
			if ( ! $has ) {
				if ( isset( $args['empty_html'] ) && '' !== (string) $args['empty_html'] ) {
					$html .= '<p class="wenpai-suggest__empty">' . self::kses( (string) $args['empty_html'], 'post' ) . '</p>';
				} elseif ( isset( $args['empty'] ) && '' !== (string) $args['empty'] ) {
					$html .= '<p class="wenpai-suggest__empty">' . esc_html( (string) $args['empty'] ) . '</p>';
				}
			}
			return $html . '</div>';
		}

		/**
		 * Echo a preview output block (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function preview( $args = array() ) {
			self::emit( self::preview_html( $args ) );
		}

		/**
		 * Return preview output markup: key/value rows (or a single text/html line) inside a state frame.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $state '', 'ok' or 'bad'.
		 *     @type array  $rows  array of array( k, v, v_html? ). v_html is kses post.
		 *     @type string $text  Single-line content (escaped). Wins over $rows.
		 *     @type string $html  Single-line content, kses post. Wins over $rows.
		 *     @type string $variant '', 'line' (dashed frame, no fill; for single-value previews).
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function preview_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::preview' );
			$state = isset( $args['state'] ) ? (string) $args['state'] : '';
			if ( ! in_array( $state, array( '', 'ok', 'bad' ), true ) ) {
				self::doing_it_wrong( 'preview state must be ok or bad.', 'Wenpai_Admin_UI::preview' );
				$state = '';
			}
			$rows    = isset( $args['rows'] ) && is_array( $args['rows'] ) ? $args['rows'] : array();
			$variant = isset( $args['variant'] ) ? (string) $args['variant'] : '';
			if ( ! in_array( $variant, array( '', 'line' ), true ) ) {
				self::doing_it_wrong( 'preview variant must be line.', 'Wenpai_Admin_UI::preview' );
				$variant = '';
			}
			$class = self::classes( array( 'wenpai-preview', 'line' === $variant ? 'wenpai-preview--line' : '', '' !== $state ? 'is-' . $state : '', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '" aria-live="polite"' . self::extra_attrs( $args ) . '>';
			if ( isset( $args['html'] ) && '' !== (string) $args['html'] ) {
				$html .= '<p class="wenpai-preview__text">' . self::kses( (string) $args['html'], 'post' ) . '</p>';
			} elseif ( isset( $args['text'] ) && '' !== (string) $args['text'] ) {
				$html .= '<p class="wenpai-preview__text">' . esc_html( (string) $args['text'] ) . '</p>';
			} else {
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$kv    = self::item_kv( $row, array( 'k', 'v' ) );
					$html .= '<div class="wenpai-preview__row"><span class="wenpai-preview__k">' . esc_html( (string) $kv['k'] ) . '</span><span class="wenpai-preview__v">';
					if ( isset( $row['v_html'] ) && '' !== (string) $row['v_html'] ) {
						$html .= self::kses( (string) $row['v_html'], 'post' );
					} else {
						$html .= esc_html( (string) $kv['v'] );
					}
					$html .= '</span></div>';
				}
			}
			return $html . '</div>';
		}

		/**
		 * Echo a help page skeleton (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function help( $args = array() ) {
			self::emit( self::help_html( $args ) );
		}

		/**
		 * Return help page markup: titled groups of numbered steps plus links.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $groups array of array( title, numbered?, steps ).
		 *                        steps: array of array( title, body?, body_html?, no? ).
		 *                        Steps auto-number inside a numbered group;
		 *                        'no' overrides, numbered=false prints 「·」.
		 *                        Optional group keys: 'icon' / 'icon_html' (tile before
		 *                        the title, as tile()), 'desc' (plain subtitle),
		 *                        'collapsible' (group becomes details, title row is the
		 *                        summary and ends with the kit chevron, D-31), 'open'
		 *                        (start expanded; collapsible only).
		 *     @type array        $links    array of array( label, href ) or strings (label only).
		 *     @type string|array $feedback Optional feedback link (URL string or Wenpai_Admin_Shell::feedback_url()
		 *                                  config array plus optional 'label'); hidden automatically in white-label
		 *                                  mode unless a custom URL is provided.
		 *     @type string       $class    Extra classes.
		 *     @type array        $attrs    Extra attributes.
		 * }
		 * @return string
		 */
		public static function help_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::help' );
			$groups = isset( $args['groups'] ) && is_array( $args['groups'] ) ? $args['groups'] : array();
			$class  = self::classes( array( 'wenpai-help', self::extra_class( $args ) ) );
			$html   = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $groups as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$title    = isset( $group['title'] ) ? (string) $group['title'] : '';
				$numbered = ! isset( $group['numbered'] ) || $group['numbered'];
				$steps    = isset( $group['steps'] ) && is_array( $group['steps'] ) ? $group['steps'] : array();
				$fold     = ! empty( $group['collapsible'] );
				$icon     = ( isset( $group['icon'] ) && '' !== (string) $group['icon'] ) || ( isset( $group['icon_html'] ) && '' !== (string) $group['icon_html'] );
				$desc     = isset( $group['desc'] ) ? (string) $group['desc'] : '';
				if ( $fold ) {
					$html .= '<details class="wenpai-help__group is-fold"' . ( empty( $group['open'] ) ? '' : ' open' ) . '><summary class="wenpai-help__head">';
				} else {
					$html .= '<div class="wenpai-help__group">';
					if ( $icon || '' !== $desc ) {
						$html .= '<div class="wenpai-help__head">';
					}
				}
				if ( $icon ) {
					$html .= self::tile_html(
						array(
							'icon'      => isset( $group['icon'] ) ? $group['icon'] : '',
							'icon_html' => isset( $group['icon_html'] ) ? $group['icon_html'] : '',
						)
					);
				}
				if ( '' !== $title ) {
					$html .= '<h3>' . esc_html( $title ) . '</h3>';
				}
				if ( '' !== $desc ) {
					$html .= '<span class="wenpai-help__desc">' . esc_html( $desc ) . '</span>';
				}
				if ( $fold ) {
					if ( class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( 'chevron-down' ) ) {
						$html .= Wenpai_Admin_Icons::svg( 'chevron-down', 'wenpai-ico wenpai-fold__chevron' );
					}
					$html .= '</summary><div class="wenpai-help__steps">';
				} elseif ( $icon || '' !== $desc ) {
					$html .= '</div>';
				}
				$i = 0;
				foreach ( $steps as $step ) {
					if ( ! is_array( $step ) ) {
						continue;
					}
					++$i;
					$no = $numbered ? (string) $i : '·';
					if ( isset( $step['no'] ) && '' !== (string) $step['no'] ) {
						$no = (string) $step['no'];
					}
					$html .= '<div class="wenpai-help__step"><span class="wenpai-help__no">' . esc_html( $no ) . '</span><div class="wenpai-help__body">';
					if ( isset( $step['title'] ) && '' !== (string) $step['title'] ) {
						$html .= '<h4>' . esc_html( (string) $step['title'] ) . '</h4>';
					}
					if ( isset( $step['body_html'] ) && '' !== (string) $step['body_html'] ) {
						$html .= self::kses( (string) $step['body_html'], 'post' );
					} elseif ( isset( $step['body'] ) && '' !== (string) $step['body'] ) {
						$html .= '<p>' . esc_html( (string) $step['body'] ) . '</p>';
					}
					$html .= '</div></div>';
				}
				$html .= $fold ? '</div></details>' : '</div>';
			}
			$links = isset( $args['links'] ) && is_array( $args['links'] ) ? $args['links'] : array();
			if ( isset( $args['feedback'] ) && class_exists( 'Wenpai_Admin_Shell', false ) ) {
				$fb = Wenpai_Admin_Shell::resolve_feedback( $args['feedback'], $args );
				if ( '' !== $fb['url'] ) {
					$links[] = array(
						'href'    => $fb['url'],
						'label'   => $fb['label'],
						'new_tab' => true,
					);
				}
			}
			if ( array() !== $links ) {
				$html .= '<div class="wenpai-help__links">';
				foreach ( $links as $link ) {
					if ( is_string( $link ) ) {
						$html .= '<span>' . esc_html( $link ) . '</span>';
						continue;
					}
					if ( ! is_array( $link ) || empty( $link['href'] ) ) {
						continue;
					}
					$new_tab = ! empty( $link['new_tab'] );
					$tgt     = $new_tab ? ' target="_blank" rel="noopener noreferrer"' : '';
					$hint    = '';
					if ( $new_tab ) {
						$nt_label = isset( $args['new_tab_label'] ) ? (string) $args['new_tab_label'] : '（在新标签页打开）';
						if ( '' !== $nt_label ) {
							$hint = '<span class="screen-reader-text">' . esc_html( $nt_label ) . '</span>';
						}
					}
					$html .= '<a href="' . esc_url( (string) $link['href'] ) . '"' . $tgt . '>' . esc_html( isset( $link['label'] ) ? (string) $link['label'] : (string) $link['href'] ) . $hint . '</a>';
				}
				$html .= '</div>';
			}
			return $html . '</div>';
		}
	}
}
