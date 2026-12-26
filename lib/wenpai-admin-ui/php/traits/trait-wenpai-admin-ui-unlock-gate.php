<?php
/**
 * Native S2 ecosystem unlock gate component for WPCY.COM and WPMind linkage.
 *
 * @package Wenpai_Admin_UI
 * @since   0.18.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Unlock_Gate', false ) ) {
	/**
	 * S2 ecosystem unlock gate renderer and dependency activation detector.
	 */
	trait Wenpai_Admin_UI_Unlock_Gate {

		/**
		 * Detect whether a required ecosystem plugin (e.g. wp-china-yes or wpmind) is active.
		 *
		 * Exposes the `wenpai_is_<slug>_active` filter hook (plus underscore alias when slug
		 * contains hyphens) so plugins and tests can override live detection cleanly.
		 *
		 * @since 0.18.0
		 *
		 * @param string $slug Target plugin slug (e.g. wp-china-yes, wpmind).
		 * @param array  $args Optional context args (supports explicit bool `active` override).
		 * @return bool
		 */
		public static function is_required_plugin_active( $slug, array $args = array() ) {
			$clean = sanitize_key( (string) $slug );
			if ( array_key_exists( 'active', $args ) && null !== $args['active'] ) {
				return (bool) $args['active'];
			}
			if ( '' === $clean ) {
				return false;
			}

			$active  = false;
			$catalog = self::affiliated_plugins_catalog();
			if ( isset( $catalog[ $clean ] ) ) {
				$active = ! empty( $catalog[ $clean ]['active'] );
			} else {
				$partners = self::partner_plugins_catalog();
				if ( isset( $partners[ $clean ] ) ) {
					$active = ! empty( $partners[ $clean ]['active'] );
				} else {
					$active = self::affiliated_plugin_is_active(
						array(
							'detect_files' => array( $clean . '/' . $clean . '.php' ),
						)
					);
				}
			}

			if ( function_exists( 'apply_filters' ) ) {
				$active = (bool) apply_filters( 'wenpai_is_' . $clean . '_active', $active, $clean, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Documented per-plugin S2 unlock gate hook (wenpai_is_<slug>_active).
				$alt    = str_replace( '-', '_', $clean );
				if ( $alt !== $clean ) {
					$active = (bool) apply_filters( 'wenpai_is_' . $alt . '_active', $active, $clean, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound,WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Underscore alias for per-plugin S2 unlock gate hook.
				}
			}

			return $active;
		}

		/**
		 * Echo an S2 ecosystem unlock gate row.
		 *
		 * @since 0.18.0
		 *
		 * @param array $args See unlock_gate_html().
		 */
		public static function unlock_gate( array $args = array() ) {
			self::emit( self::unlock_gate_html( $args ) );
		}

		/**
		 * Return S2 ecosystem unlock gate HTML.
		 *
		 * Renders a restrained locked pill + secondary/ghost button when the required hub
		 * plugin is inactive, or automatically switches to a semantic green linked pill +
		 * management link when active. Suppresses official external links under white-label.
		 *
		 * @since 0.18.0
		 *
		 * @param array $args {
		 *     Unlock gate options.
		 *
		 *     @type string $requires_plugin     Target plugin slug: wp-china-yes, wpmind, or custom.
		 *     @type string $feature_title       Optional feature title.
		 *     @type string $feature_desc        Optional feature description (locked state, or fallback when active_desc is empty).
		 *     @type string $active_desc         Optional status description shown instead of $feature_desc when active.
		 *     @type string $cta_label           Optional CTA button label when locked.
		 *     @type string $cta_url             Optional CTA button URL when locked.
		 *     @type string $cta_variant         Button variant when locked: secondary or ghost.
		 *     @type bool   $active              Optional explicit active override.
		 *     @type string $active_status_label Semantic green pill label when active. Default '已联动'.
		 *     @type string $manage_url          Optional management link URL when active.
		 *     @type string $manage_label        Optional management link label. Default '打开设置'.
		 *     @type bool   $whitelabel          Explicit white-label flag.
		 *     @type string|false $icon          Optional leading bare icon key (defaults to target plugin icon: wpcy/wpmind/catalog/link; false or 'none' omits icon).
		 *     @type bool   $inline              Compact inline rendering for settings fields.
		 *     @type string $class               Extra CSS classes.
		 *     @type array  $attrs               Extra HTML attributes.
		 * }
		 * @return string
		 */
		public static function unlock_gate_html( array $args = array() ): string {
			$args = self::args( $args, 'Wenpai_Admin_UI::unlock_gate' );
			$slug = isset( $args['requires_plugin'] ) && is_scalar( $args['requires_plugin'] )
				? sanitize_key( (string) $args['requires_plugin'] )
				: 'wp-china-yes';
			if ( '' === $slug ) {
				$slug = 'wp-china-yes';
			}

			$catalog = self::affiliated_plugins_catalog();
			$entry   = isset( $catalog[ $slug ] ) ? $catalog[ $slug ] : null;
			if ( null === $entry ) {
				$partners = self::partner_plugins_catalog();
				if ( isset( $partners[ $slug ] ) ) {
					$entry = $partners[ $slug ];
				}
			}

			$meta       = self::unlock_gate_defaults( $slug, $entry );
			$is_active  = self::is_required_plugin_active( $slug, $args );
			$whitelabel = self::whitelabel_hide_links( $args );
			$inline     = ! empty( $args['inline'] );

			$caller_slug = '';
			if ( isset( $args['caller_slug'] ) && is_scalar( $args['caller_slug'] ) ) {
				$caller_slug = sanitize_key( (string) $args['caller_slug'] );
			} elseif ( isset( $args['source_slug'] ) && is_scalar( $args['source_slug'] ) ) {
				$caller_slug = sanitize_key( (string) $args['source_slug'] );
			}
			$campaign_slug = '' !== $caller_slug ? $caller_slug : $slug;

			$feature_title = '';
			if ( isset( $args['feature_title'] ) && is_scalar( $args['feature_title'] ) ) {
				$feature_title = trim( (string) $args['feature_title'] );
			} elseif ( isset( $args['feature'] ) && is_scalar( $args['feature'] ) ) {
				$feature_title = trim( (string) $args['feature'] );
			}
			$feature_desc = '';
			if ( isset( $args['feature_desc'] ) && is_scalar( $args['feature_desc'] ) ) {
				$feature_desc = trim( (string) $args['feature_desc'] );
			} elseif ( isset( $args['desc'] ) && is_scalar( $args['desc'] ) ) {
				$feature_desc = trim( (string) $args['desc'] );
			}
			$active_desc = isset( $args['active_desc'] ) && is_scalar( $args['active_desc'] )
				? trim( (string) $args['active_desc'] )
				: '';

			$is_ready = true;
			if ( $is_active && array_key_exists( 'requires_ready', $args ) ) {
				$req_ready = $args['requires_ready'];
				$is_ready  = is_callable( $req_ready ) ? (bool) call_user_func( $req_ready ) : (bool) $req_ready;
			}

			// KIT-04: inline gates stay silent when active+ready without custom active_desc unless opted out.
			$hide_when_active = array_key_exists( 'hide_when_active', $args )
				? (bool) $args['hide_when_active']
				: ( $inline && '' === $active_desc && $is_ready );
			if ( $is_active && $is_ready && $hide_when_active ) {
				return '';
			}

			// Never fall back to locked-state $feature_desc when $is_active === true (KIT-04).
			$display_desc = $is_active ? $active_desc : $feature_desc;

			$classes = array(
				'wenpai-unlock-gate',
				$is_active ? 'is-unlocked' : 'is-locked',
				$inline ? 'wenpai-unlock-gate--inline' : '',
				self::extra_class( $args ),
			);

			$actions = '';
			if ( $is_active ) {
				$default_state = $is_ready ? 'ok' : 'warn';
				$status_state  = isset( $args['active_status_state'] ) && is_scalar( $args['active_status_state'] )
					? sanitize_key( (string) $args['active_status_state'] )
					: $default_state;
				if ( ! in_array( $status_state, array( 'ok', 'warn', 'bad', 'mute', '' ), true ) ) {
					$status_state = $default_state;
				}
				$default_label = $is_ready ? '已联动' : '待配置';
				$status_label  = isset( $args['active_status_label'] ) && is_scalar( $args['active_status_label'] ) && '' !== trim( (string) $args['active_status_label'] )
					? trim( (string) $args['active_status_label'] )
					: $default_label;
				$actions      .= self::pill_html(
					array(
						'text'  => $status_label,
						'state' => $status_state,
					)
				);

				$manage_url = isset( $args['manage_url'] ) && is_scalar( $args['manage_url'] )
					? trim( (string) $args['manage_url'] )
					: '';
				if ( '' === $manage_url && is_array( $entry ) && ! empty( $entry['settings_url'] ) ) {
					$manage_url = (string) $entry['settings_url'];
				}
				$safe_manage = '' !== $manage_url ? self::ms_safe_url( $manage_url ) : '';
				if ( '' !== $safe_manage && ( ! $whitelabel || ! self::unlock_gate_is_official_url( $manage_url ) ) ) {
					$manage_label = isset( $args['manage_label'] ) && is_scalar( $args['manage_label'] ) && '' !== trim( (string) $args['manage_label'] )
						? trim( (string) $args['manage_label'] )
						: '打开设置';
					$btn_args     = array(
						'label'   => $manage_label,
						'href'    => $manage_url,
						'variant' => 'ghost',
						'size'    => 'sm',
					);
					if ( self::unlock_gate_is_official_url( $manage_url ) ) {
						$btn_args['href']   = self::outbound_url( $manage_url, $campaign_slug, 'unlock_gate', array( 'whitelabel' => $whitelabel ) );
						$btn_args['target'] = '_blank';
					}
					$actions .= self::button_html( $btn_args );
				}
			} else {
				$lock_pill = $meta['lock_pill'];
				$actions  .= self::pill_html(
					array(
						'text'  => $lock_pill,
						'state' => 'mute',
					)
				);

				$cta_url  = isset( $args['cta_url'] ) && is_scalar( $args['cta_url'] )
					? trim( (string) $args['cta_url'] )
					: $meta['cta_url'];
				$safe_cta = '' !== $cta_url ? self::ms_safe_url( $cta_url ) : '';
				if ( '' !== $safe_cta && ( ! $whitelabel || ! self::unlock_gate_is_official_url( $cta_url ) ) ) {
					$cta_label   = isset( $args['cta_label'] ) && is_scalar( $args['cta_label'] ) && '' !== trim( (string) $args['cta_label'] )
						? trim( (string) $args['cta_label'] )
						: $meta['cta_label'];
					$raw_variant = isset( $args['cta_variant'] ) && is_scalar( $args['cta_variant'] )
						? sanitize_key( (string) $args['cta_variant'] )
						: ( $inline ? 'ghost' : 'secondary' );
					$variant     = in_array( $raw_variant, array( 'secondary', 'ghost' ), true ) ? $raw_variant : 'secondary';
					$is_official = self::unlock_gate_is_official_url( $cta_url );
					$btn_args    = array(
						'label'   => $cta_label,
						'href'    => $is_official
							? self::outbound_url( $cta_url, $campaign_slug, 'unlock_gate', array( 'whitelabel' => $whitelabel ) )
							: $cta_url,
						'variant' => $variant,
						'size'    => 'sm',
					);
					if ( $is_official ) {
						$btn_args['target'] = '_blank';
					}
					$actions .= self::button_html( $btn_args );
				}
			}

			$icon_name = self::unlock_gate_icon_name( $slug, $entry, $args, $whitelabel );
			$icon_svg  = '' !== $icon_name ? self::icon_svg( $icon_name ) : '';

			$html = '<div class="' . esc_attr( self::classes( $classes ) ) . '"'
				. ' data-wenpai-unlock-gate="' . esc_attr( $slug ) . '"'
				. ' data-wenpai-unlock-state="' . ( $is_active ? 'unlocked' : 'locked' ) . '"'
				. self::extra_attrs( $args, array( 'data-wenpai-unlock-gate', 'data-wenpai-unlock-state' ) )
				. '>';

			if ( '' !== $icon_svg ) {
				$html .= '<span class="wenpai-unlock-gate__ico" aria-hidden="true">' . $icon_svg . '</span>';
			}

			if ( '' !== $feature_title || '' !== $display_desc ) {
				$html .= '<div class="wenpai-unlock-gate__body">';
				if ( '' !== $feature_title ) {
					$html .= '<div class="wenpai-unlock-gate__title">' . esc_html( $feature_title ) . '</div>';
				}
				if ( '' !== $display_desc ) {
					$html .= '<div class="wenpai-unlock-gate__desc">' . esc_html( $display_desc ) . '</div>';
				}
				$html .= '</div>';
			}

			$html .= '<div class="wenpai-unlock-gate__actions">' . $actions . '</div>';
			return $html . '</div>';
		}

		/**
		 * Echo the canonical overview ecosystem linkage card (D-58).
		 *
		 * @since 0.18.11
		 *
		 * @param array $items List of unlock_gate() item argument arrays.
		 * @param array $args  Optional card options; see ecosystem_card_html().
		 */
		public static function ecosystem_card( array $items, array $args = array() ) {
			self::emit( self::ecosystem_card_html( $items, $args ) );
		}

		/**
		 * Return the canonical overview ecosystem linkage card HTML (D-58).
		 *
		 * Renders ONE uniform card at the bottom of Overview with default title '生态联动'
		 * (`tile => false`) and each linkage item as a crisp borderless unlock_gate() row
		 * (`inline => false`, default `cta_variant => 'ghost'`). Returns empty string cleanly
		 * when $items is empty or all items are suppressed under white-label.
		 *
		 * @since 0.18.11
		 *
		 * @param array $items List of unlock_gate() argument arrays.
		 * @param array $args {
		 *     Optional card options.
		 *
		 *     @type string $title      Card title. Default '生态联动'.
		 *     @type string $sub        Optional subtitle.
		 *     @type string $tip        Optional on-demand ? help popover text beside title.
		 *     @type int    $heading    Heading level (1-6). Default 2.
		 *     @type bool   $whitelabel Explicit white-label flag.
		 *     @type string $class      Extra CSS classes on section.card.
		 *     @type array  $attrs      Extra HTML attributes on section.card.
		 * }
		 * @return string
		 */
		public static function ecosystem_card_html( array $items, array $args = array() ): string {
			$args = self::args( $args, 'Wenpai_Admin_UI::ecosystem_card' );
			if ( array() === $items ) {
				return '';
			}

			$card_wl = self::whitelabel_hide_links( $args );
			$rows    = '';

			foreach ( $items as $item ) {
				if ( ! is_array( $item ) || array() === $item ) {
					continue;
				}
				$item_args           = $item;
				$item_args['inline'] = false;
				if ( ! array_key_exists( 'cta_variant', $item_args ) ) {
					$item_args['cta_variant'] = 'ghost';
				}
				if ( $card_wl && ! array_key_exists( 'whitelabel', $item_args ) ) {
					$item_args['whitelabel'] = true;
				}
				if ( ! isset( $item_args['caller_slug'] ) && ! isset( $item_args['source_slug'] ) ) {
					$card_caller = isset( $args['caller_slug'] ) && is_scalar( $args['caller_slug'] )
						? sanitize_key( (string) $args['caller_slug'] )
						: ( isset( $args['slug'] ) && is_scalar( $args['slug'] ) ? sanitize_key( (string) $args['slug'] ) : '' );
					if ( '' !== $card_caller ) {
						$item_args['caller_slug'] = $card_caller;
					}
				}

				$item_wl = self::whitelabel_hide_links( $item_args );
				if ( $item_wl ) {
					if ( ! empty( $item_args['hide_on_whitelabel'] ) ) {
						continue;
					}
					$slug = isset( $item_args['requires_plugin'] ) && is_scalar( $item_args['requires_plugin'] )
						? sanitize_key( (string) $item_args['requires_plugin'] )
						: 'wp-china-yes';
					if ( '' === $slug ) {
						$slug = 'wp-china-yes';
					}
					$is_active = self::is_required_plugin_active( $slug, $item_args );
					if ( ! $is_active ) {
						$cta_url = isset( $item_args['cta_url'] ) && is_scalar( $item_args['cta_url'] )
							? trim( (string) $item_args['cta_url'] )
							: '';
						if ( '' === $cta_url || self::unlock_gate_is_official_url( $cta_url ) ) {
							continue;
						}
					}
				}

				$row = self::unlock_gate_html( $item_args );
				if ( '' !== $row ) {
					$rows .= $row;
				}
			}

			if ( '' === $rows ) {
				return '';
			}

			$title     = isset( $args['title'] ) && is_scalar( $args['title'] ) && '' !== trim( (string) $args['title'] )
				? trim( (string) $args['title'] )
				: '生态联动';
			$card_args = array(
				'title'   => $title,
				'tile'    => false,
				'heading' => isset( $args['heading'] ) ? (int) $args['heading'] : 2,
				'class'   => self::classes( array( 'wenpai-ecosystem-card', self::extra_class( $args ) ) ),
			);
			if ( isset( $args['sub'] ) && is_scalar( $args['sub'] ) && '' !== trim( (string) $args['sub'] ) ) {
				$card_args['sub'] = trim( (string) $args['sub'] );
			}
			if ( isset( $args['tip'] ) && is_scalar( $args['tip'] ) && '' !== trim( (string) $args['tip'] ) ) {
				$card_args['tip'] = trim( (string) $args['tip'] );
			}
			if ( isset( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
				$card_args['attrs'] = $args['attrs'];
			}

			return self::card_open_html( $card_args ) . $rows . self::card_close_html();
		}

		/**
		 * Resolve leading bare 17px icon name for an unlock gate row.
		 *
		 * Maps wp-china-yes to wpcy, wpmind to wpmind, falls back to catalog icon or link,
		 * and neutralizes brand marks to link under white-label unless caller overrides icon.
		 *
		 * @since 0.18.9
		 *
		 * @param string     $slug       Normalized plugin slug.
		 * @param array|null $entry      Optional catalog entry.
		 * @param array      $args       Helper arguments.
		 * @param bool       $whitelabel Whether white-label mode is active.
		 * @return string Semantic icon name, or empty string when explicitly suppressed.
		 */
		private static function unlock_gate_icon_name( $slug, $entry, array $args, $whitelabel ) {
			if ( array_key_exists( 'icon', $args ) ) {
				if ( false === $args['icon'] || 'none' === $args['icon'] ) {
					return '';
				}
				if ( is_scalar( $args['icon'] ) ) {
					$custom = sanitize_key( (string) $args['icon'] );
					if ( '' !== $custom && Wenpai_Admin_Icons::has( $custom ) ) {
						return $custom;
					}
				}
			}
			if ( $whitelabel ) {
				return 'link';
			}
			$brand_map = array(
				'wp-china-yes' => 'wpcy',
				'wpmind'       => 'wpmind',
				'wpbee'        => 'wpbee',
				'wpbridge'     => 'wpbridge',
				'bisheng'      => 'bisheng',
				'wpavatar'     => 'cravatar',
				'wpfonts'      => 'windfonts',
				'wpphoto'      => 'motucloud',
			);
			if ( isset( $brand_map[ $slug ] ) && Wenpai_Admin_Icons::has( $brand_map[ $slug ] ) ) {
				return $brand_map[ $slug ];
			}
			if ( is_array( $entry ) && ! empty( $entry['icon'] ) && is_scalar( $entry['icon'] ) ) {
				$entry_icon = sanitize_key( (string) $entry['icon'] );
				if ( '' !== $entry_icon && Wenpai_Admin_Icons::has( $entry_icon ) ) {
					return $entry_icon;
				}
			}
			return 'link';
		}

		/**
		 * Resolve default Chinese product copy and official URL for an unlock gate slug.
		 *
		 * @param string     $slug  Normalized plugin slug.
		 * @param array|null $entry Optional catalog entry.
		 * @return array{lock_pill: string, cta_label: string, cta_url: string}
		 */
		private static function unlock_gate_defaults( $slug, $entry ) {
			if ( 'wp-china-yes' === $slug ) {
				return array(
					'lock_pill' => '启用文派叶子后解锁',
					'cta_label' => '了解文派叶子',
					'cta_url'   => 'https://wpcy.com',
				);
			}
			if ( 'wpmind' === $slug ) {
				return array(
					'lock_pill' => '启用文派心思后解锁',
					'cta_label' => '了解文派心思',
					'cta_url'   => 'https://wpcy.com/mind',
				);
			}

			$name = is_array( $entry ) && ! empty( $entry['label'] ) ? (string) $entry['label'] : $slug;
			$url  = is_array( $entry ) && ! empty( $entry['url'] ) ? (string) $entry['url'] : '';
			return array(
				'lock_pill' => sprintf( '启用%s后解锁', $name ),
				'cta_label' => sprintf( '了解%s', $name ),
				'cta_url'   => $url,
			);
		}

		/**
		 * Whether a URL points to an external official WenPai/partner site (hidden under white-label).
		 *
		 * @param string $url Candidate URL.
		 * @return bool
		 */
		private static function unlock_gate_is_official_url( $url ) {
			$raw = trim( (string) $url );
			if ( '' === $raw || ! preg_match( '#^https?://([^/:]+)#i', $raw, $m ) ) {
				return false;
			}
			$host = strtolower( (string) $m[1] );
			if ( function_exists( 'admin_url' ) ) {
				$admin_base = (string) admin_url();
				if ( preg_match( '#^https?://([^/:]+)#i', $admin_base, $am ) && strtolower( (string) $am[1] ) === $host ) {
					return false;
				}
			}
			$official_hosts = array(
				'wpcy.com',
				'wenpai.org',
				'wenpai.net',
				'wenpai.cn',
				'weixiaoduo.com',
				'motucloud.com',
				'windfonts.com',
				'cravatar.com',
				'wpbee.com',
				'wpmultisite.com',
				'feimail.com',
				'cyberforums.com',
			);
			foreach ( $official_hosts as $domain ) {
				if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
					return true;
				}
			}
			return false;
		}
	}
}
