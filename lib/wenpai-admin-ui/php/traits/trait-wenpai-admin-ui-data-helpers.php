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
			$args            = self::args( $args, 'Wenpai_Admin_UI::help' );
			$groups          = isset( $args['groups'] ) && is_array( $args['groups'] ) ? $args['groups'] : array();
			$list_icon_style = self::resolve_icon_style( $args, true, 'Wenpai_Admin_UI::help' );
			$class           = self::classes( array( 'wenpai-help', self::extra_class( $args ) ) );
			$html            = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $groups as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$title            = isset( $group['title'] ) ? (string) $group['title'] : '';
				$numbered         = ! isset( $group['numbered'] ) || $group['numbered'];
				$steps            = isset( $group['steps'] ) && is_array( $group['steps'] )
					? $group['steps']
					: ( isset( $group['items'] ) && is_array( $group['items'] ) ? $group['items'] : array() );
				$fold             = ! empty( $group['collapsible'] );
				$icon             = ( isset( $group['icon'] ) && '' !== (string) $group['icon'] ) || ( isset( $group['icon_html'] ) && '' !== (string) $group['icon_html'] );
				$desc             = isset( $group['desc'] ) ? (string) $group['desc'] : '';
				$group_icon_style = isset( $group['icon_style'] ) && '' !== (string) $group['icon_style']
					? self::resolve_icon_style( $group, false, 'Wenpai_Admin_UI::help' )
					: $list_icon_style;
				if ( $fold ) {
					$html .= '<details class="wenpai-help__group is-fold"' . ( empty( $group['open'] ) ? '' : ' open' ) . '><summary class="wenpai-help__head">';
				} else {
					$html .= '<div class="wenpai-help__group">';
					if ( $icon || '' !== $desc ) {
						$html .= '<div class="wenpai-help__head">';
					}
				}
				if ( $icon ) {
					if ( 'bare' === $group_icon_style || 'none' === $group_icon_style ) {
						$html .= self::row_icon_html(
							array(
								'icon'      => isset( $group['icon'] ) ? $group['icon'] : '',
								'icon_html' => isset( $group['icon_html'] ) ? $group['icon_html'] : '',
								'state'     => isset( $group['state'] ) ? $group['state'] : '',
							),
							$group_icon_style
						);
					} else {
						$html .= self::tile_html(
							array(
								'icon'      => isset( $group['icon'] ) ? $group['icon'] : '',
								'icon_html' => isset( $group['icon_html'] ) ? $group['icon_html'] : '',
							)
						);
					}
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
					$has_custom_no = isset( $step['no'] ) && '' !== (string) $step['no'];
					$no            = $has_custom_no ? (string) $step['no'] : ( $numbered ? (string) $i : '·' );
					$step_cls      = ( ! $numbered && ! $has_custom_no ) ? 'wenpai-help__step is-plain' : 'wenpai-help__step';
					$html         .= '<div class="' . esc_attr( $step_cls ) . '"><span class="wenpai-help__no">' . esc_html( $no ) . '</span><div class="wenpai-help__body">';
					$step_title    = '';
					if ( isset( $step['title'] ) && is_scalar( $step['title'] ) && '' !== (string) $step['title'] ) {
						$step_title = (string) $step['title'];
					} elseif ( isset( $step['q'] ) && is_scalar( $step['q'] ) && '' !== (string) $step['q'] ) {
						$step_title = (string) $step['q'];
					}
					if ( '' !== $step_title ) {
						$html .= '<h4>' . esc_html( $step_title ) . '</h4>';
					}
					if ( isset( $step['body_html'] ) && is_scalar( $step['body_html'] ) && '' !== (string) $step['body_html'] ) {
						$html .= self::kses( (string) $step['body_html'], 'post' );
					} elseif ( isset( $step['body'] ) && is_scalar( $step['body'] ) && '' !== (string) $step['body'] ) {
						$html .= '<p>' . esc_html( (string) $step['body'] ) . '</p>';
					} elseif ( isset( $step['a'] ) && is_scalar( $step['a'] ) && '' !== (string) $step['a'] ) {
						$html .= '<p>' . esc_html( (string) $step['a'] ) . '</p>';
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

		/**
		 * Check whether WenPai Yezi (wp-china-yes) hub plugin is active on this site.
		 *
		 * @return bool
		 */
		public static function wpcy_hub_active() {
			if ( defined( 'WPCY_VERSION' ) || class_exists( 'WenPai\\ChinaYes\\Plugin', false ) || class_exists( 'WP_China_Yes', false ) ) {
				return true;
			}
			if ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'wp-china-yes/wp-china-yes.php' ) ) {
				return true;
			}
			$active = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
			if ( is_array( $active ) && in_array( 'wp-china-yes/wp-china-yes.php', $active, true ) ) {
				return true;
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
				$network = get_site_option( 'active_sitewide_plugins', array() );
				if ( is_array( $network ) && array_key_exists( 'wp-china-yes/wp-china-yes.php', $network ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Collect normalized site-wide WenPai plugin diagnostic entries via the shared
		 * `wenpai_site_diagnostics` filter so WenPai Yezi (wp-china-yes) can display and
		 * copy all installed WenPai plugins in one unified card (D-54).
		 *
		 * Each plugin contributes:
		 * `array( 'slug' => 'bisheng', 'label' => '笔笙编辑器', 'plugin_name' => 'Bisheng', 'version' => '1.0.0', 'summary' => '前台编辑已开启' )`.
		 *
		 * @return array<int, array{slug: string, label: string, plugin_name: string, version: string, summary: string}>
		 */
		public static function site_diagnostics_collect() {
			$raw = array();
			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'wenpai_site_diagnostics', $raw ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide diagnostics collector contract (D-54).
				if ( is_array( $filtered ) ) {
					$raw = $filtered;
				}
			}
			$seen = array();
			$out  = array();
			foreach ( $raw as $key => $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				$slug = isset( $entry['slug'] ) && is_scalar( $entry['slug'] )
					? sanitize_key( (string) $entry['slug'] )
					: ( is_string( $key ) ? sanitize_key( $key ) : '' );
				if ( '' === $slug || isset( $seen[ $slug ] ) ) {
					continue;
				}
				$seen[ $slug ] = true;
				$label         = isset( $entry['label'] ) && is_scalar( $entry['label'] ) ? trim( (string) $entry['label'] ) : $slug;
				$plugin_name   = isset( $entry['plugin_name'] ) && is_scalar( $entry['plugin_name'] ) ? trim( (string) $entry['plugin_name'] ) : $label;
				$version       = isset( $entry['version'] ) && is_scalar( $entry['version'] ) ? trim( (string) $entry['version'] ) : '';
				$summary       = isset( $entry['summary'] ) && is_scalar( $entry['summary'] ) ? trim( (string) $entry['summary'] ) : '';
				$out[]         = array(
					'slug'        => $slug,
					'label'       => '' !== $label ? $label : $slug,
					'plugin_name' => '' !== $plugin_name ? $plugin_name : $slug,
					'version'     => $version,
					'summary'     => $summary,
				);
			}
			return $out;
		}

		/**
		 * Echo a universal Wenpai plugin help page (kit 0.15.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function help_page( $args = array() ) {
			self::emit( self::help_page_html( $args ) );
		}

		/**
		 * Return universal help page markup: optional quick_bar, collapsible FAQ/guide card,
		 * and optional collapsed diagnostics disclosure card with 1-click copy.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array        $quick_links      Optional 2-3 quick_bar items (icon, icon_html, title, desc, href, target, official?).
		 *                                          Items with official => true are automatically hidden when whitelabel_hide_links() is active.
		 *     @type int          $quick_columns    Optional quick_bar column count override (2|3|4).
		 *     @type string       $quick_aria_label Accessible label for quick_bar. Default 「快速入口」.
		 *     @type array        $groups           FAQ/guide groups passed to help_html(). Defaults per group:
		 *                                          numbered => false, collapsible => true, icon_style => 'bare'.
		 *     @type string       $faq_title        Optional card title above FAQ groups. Default ''.
		 *     @type array        $links            Optional bottom support/doc links inside the FAQ card.
		 *                                          Omit when $quick_links already covers doc and feedback URLs to avoid duplication.
		 *     @type string|array $feedback         Optional feedback link config forwarded to help_html().
		 *     @type array        $diagnostics      Optional collapsed diagnostics disclosure card:
		 *     @type array        $telemetry_opt_in Optional D-54 opt-in zero-PII telemetry toggle config (enabled, option_name, action_url, nonce, endpoint_label, whitelabel).
		 *                                          array( title?, desc?, meta?, icon?, open?, items?, body_html?, copy_text?, copy_label?, note? ).
		 *     @type string       $slug             Optional plugin slug for white-label filter resolution.
		 *     @type bool         $whitelabel       Optional explicit white-label flag.
		 *     @type string       $icon_style       Optional icon_style override for FAQ groups. Default 'bare'.
		 *     @type bool         $wrap             Wrap sections in div.wenpai-stack.wenpai-help-page. Default true.
		 *     @type string       $class            Extra classes on wrapper.
		 *     @type array        $attrs            Extra attributes on wrapper.
		 * }
		 * @return string
		 */
		public static function help_page_html( $args = array() ) {
			$args       = self::args( $args, 'Wenpai_Admin_UI::help_page' );
			$hide_links = self::whitelabel_hide_links( $args );
			$sections   = '';

			// 1. Optional quick_bar (filters out official items under white-label).
			$caller_slug = isset( $args['slug'] ) && is_scalar( $args['slug'] ) ? sanitize_key( (string) $args['slug'] ) : '';
			$raw_quick   = isset( $args['quick_links'] ) && is_array( $args['quick_links'] ) ? $args['quick_links'] : array();
			$quick_items = array();
			foreach ( $raw_quick as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$qhref       = isset( $item['href'] ) && is_scalar( $item['href'] ) ? trim( (string) $item['href'] ) : '';
				$is_official = ! empty( $item['official'] ) || ( '' !== $qhref && self::unlock_gate_is_official_url( $qhref ) );
				if ( $hide_links && $is_official ) {
					continue;
				}
				if ( '' !== $qhref && $is_official && ! $hide_links && '' !== $caller_slug ) {
					$item['href'] = self::outbound_url( $qhref, $caller_slug, 'help', array( 'whitelabel' => false ) );
				}
				$quick_items[] = $item;
			}
			if ( array() !== $quick_items ) {
				$qcount    = count( $quick_items );
				$qcols     = isset( $args['quick_columns'] ) ? (int) $args['quick_columns'] : ( $qcount >= 2 && $qcount <= 4 ? $qcount : 3 );
				$qlabel    = isset( $args['quick_aria_label'] ) && '' !== (string) $args['quick_aria_label'] ? (string) $args['quick_aria_label'] : '快速入口';
				$sections .= self::quick_bar_html(
					array(
						'items'      => $quick_items,
						'columns'    => $qcols,
						'aria_label' => $qlabel,
					)
				);
			}

			// 2. FAQ / Guide card (collapsible, dotless, bare icons by default).
			$raw_groups = isset( $args['groups'] ) && is_array( $args['groups'] ) ? $args['groups'] : array();
			$icon_style = isset( $args['icon_style'] ) && '' !== (string) $args['icon_style'] ? (string) $args['icon_style'] : 'bare';
			$groups     = array();
			foreach ( $raw_groups as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				if ( ! array_key_exists( 'numbered', $group ) ) {
					$group['numbered'] = false;
				}
				if ( ! array_key_exists( 'collapsible', $group ) ) {
					$group['collapsible'] = true;
				}
				if ( ! array_key_exists( 'icon_style', $group ) ) {
					$group['icon_style'] = $icon_style;
				}
				$groups[] = $group;
			}

			$raw_links = isset( $args['links'] ) && is_array( $args['links'] ) ? $args['links'] : array();
			$links     = array();
			foreach ( $raw_links as $link ) {
				if ( is_array( $link ) && $hide_links && ! empty( $link['official'] ) ) {
					continue;
				}
				$links[] = $link;
			}

			$has_feedback = isset( $args['feedback'] ) && '' !== $args['feedback'] && array() !== $args['feedback'];
			if ( array() !== $groups || array() !== $links || $has_feedback ) {
				$help_args = array(
					'groups'     => $groups,
					'links'      => $links,
					'icon_style' => $icon_style,
				);
				if ( $has_feedback ) {
					$help_args['feedback'] = $args['feedback'];
				}
				if ( isset( $args['slug'] ) ) {
					$help_args['slug'] = $args['slug'];
				}
				if ( isset( $args['whitelabel'] ) ) {
					$help_args['whitelabel'] = $args['whitelabel'];
				}
				if ( isset( $args['new_tab_label'] ) ) {
					$help_args['new_tab_label'] = $args['new_tab_label'];
				}
				$faq_title = isset( $args['faq_title'] ) ? (string) $args['faq_title'] : '';
				$sections .= self::card_open_html(
					array(
						'title' => $faq_title,
						'tile'  => false,
					)
				);
				$sections .= self::help_html( $help_args );
				$sections .= self::card_close_html();
			}

			// 3. Optional collapsed diagnostics disclosure card with compact status_list + 1-click copy.
			// When WenPai Yezi (wp-china-yes) is active and caller is a companion plugin, delegate to
			// Yezi's unified diagnostics hub instead of repeating WP/PHP/theme collection on every page (D-54).
			$diag = isset( $args['diagnostics'] ) && is_array( $args['diagnostics'] ) ? $args['diagnostics'] : array();
			if ( array() !== $diag ) {
				$diag_title = isset( $diag['title'] ) && '' !== (string) $diag['title'] ? (string) $diag['title'] : '环境与支持信息';
				$delegate   = ! empty( $diag['delegate_to_wpcy'] ) || ( ! array_key_exists( 'force_local', $diag ) || empty( $diag['force_local'] ) );
				$is_wpcy    = 'wp-china-yes' === $caller_slug || 'wpcy' === $caller_slug;
				if ( $delegate && ! $is_wpcy && self::wpcy_hub_active() ) {
					$hub_url = '';
					if ( function_exists( 'is_network_admin' ) && is_network_admin() && function_exists( 'network_admin_url' ) ) {
						$hub_url = network_admin_url( 'admin.php?page=wpcy' );
					} elseif ( class_exists( 'Wenpai_Admin_Menu', false ) && function_exists( 'admin_url' ) ) {
						$hub_url = Wenpai_Admin_Menu::url( 'wpcy' );
					} elseif ( function_exists( 'admin_url' ) ) {
						$hub_url = admin_url( 'admin.php?page=wpcy' );
					}
					if ( '' !== $hub_url ) {
						$hub_url = ( function_exists( 'add_query_arg' ) ? add_query_arg( 'view', 'help', $hub_url ) : $hub_url . '&view=help' ) . '#wenpai-diagnostics';
					}
					$hub_ctl   = '' !== $hub_url
						? self::button_html(
							array(
								'label'   => '查看汇总',
								'href'    => $hub_url,
								'variant' => 'secondary',
								'size'    => 'sm',
							)
						)
						: '';
					$sections .= self::card_open_html(
						array(
							'tight' => true,
							'class' => 'wenpai-help-hub-card',
						)
					);
					$sections .= self::row_html(
						array(
							'icon'         => isset( $diag['icon'] ) && '' !== (string) $diag['icon'] ? (string) $diag['icon'] : 'info',
							'icon_style'   => 'bare',
							'title'        => $diag_title,
							'desc'         => '已安装文派叶子，全站环境与已装文派插件诊断信息已由文派叶子统一汇总。',
							'control_html' => $hub_ctl,
						)
					);
					$sections .= self::card_close_html();
				} else {
					$diag_items = isset( $diag['items'] ) && is_array( $diag['items'] ) ? $diag['items'] : array();
					$copy_text  = isset( $diag['copy_text'] ) ? (string) $diag['copy_text'] : '';
					$diag_body  = isset( $diag['body_html'] ) ? (string) $diag['body_html'] : '';
					if ( array() !== $diag_items ) {
						$diag_body = self::status_list_html(
							array(
								'compact' => true,
								'items'   => $diag_items,
							)
						) . $diag_body;
					}
					if ( '' !== $diag_body || '' !== $copy_text ) {
						$diag_attrs = isset( $diag['attrs'] ) && is_array( $diag['attrs'] ) ? $diag['attrs'] : array();
						if ( $is_wpcy && ! isset( $diag_attrs['id'] ) ) {
							$diag_attrs['id'] = 'wenpai-diagnostics';
						}
						$diag_args = array(
							'title'     => $diag_title,
							'desc'      => isset( $diag['desc'] ) ? (string) $diag['desc'] : '',
							'meta'      => isset( $diag['meta'] ) ? (string) $diag['meta'] : '',
							'icon'      => isset( $diag['icon'] ) ? (string) $diag['icon'] : 'info',
							'open'      => ! empty( $diag['open'] ),
							'body_html' => $diag_body,
							'note'      => isset( $diag['note'] ) ? (string) $diag['note'] : '',
							'attrs'     => $diag_attrs,
						);
						if ( '' !== $copy_text ) {
							$copy_label                = isset( $diag['copy_label'] ) && '' !== (string) $diag['copy_label'] ? (string) $diag['copy_label'] : '复制环境信息';
							$diag_args['control_html'] = self::copy_button_html(
								array(
									'text'    => $copy_text,
									'label'   => $copy_label,
									'variant' => 'secondary',
									'class'   => 'btn-sm',
								)
							);
						}
						$sections .= self::disclosure_html( $diag_args );
					}
				}
			}

			// 4. Optional D-54 opt-in zero-PII usage statistics toggle (suppressed under white-label).
			$telemetry = isset( $args['telemetry_opt_in'] ) && is_array( $args['telemetry_opt_in'] ) ? $args['telemetry_opt_in'] : array();
			if ( array() !== $telemetry ) {
				$sections .= self::help_page_telemetry_html( $telemetry, $hide_links, $caller_slug );
			}

			// 5. Optional affiliated plugins slot (KIT-07, automatically respects white-label).
			if ( isset( $args['affiliated_plugins'] ) && is_array( $args['affiliated_plugins'] ) && array() !== $args['affiliated_plugins'] ) {
				$aff_args = $args['affiliated_plugins'];
				if ( '' !== $caller_slug && ! isset( $aff_args['current_slug'] ) ) {
					$aff_args['current_slug'] = $caller_slug;
				}
				if ( array_key_exists( 'whitelabel', $args ) && ! array_key_exists( 'whitelabel', $aff_args ) ) {
					$aff_args['whitelabel'] = $args['whitelabel'];
				}
				$sections .= self::affiliated_plugins_html( $aff_args );
			}

			if ( '' === $sections ) {
				return '';
			}
			$wrap = ! array_key_exists( 'wrap', $args ) || $args['wrap'];
			if ( ! $wrap ) {
				return $sections;
			}
			$cls = self::classes( array( 'wenpai-stack', 'wenpai-help-page', self::extra_class( $args ) ) );
			return '<div class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '>' . $sections . '</div>';
		}
	}
}
