<?php
/**
 * Standardized, white-label-aware WenPai affiliated plugins & ecosystem partner
 * plugins cards (white-label filtering & rendering layer).
 *
 * Catalog metadata and active-state detection live in
 * `trait-wenpai-admin-ui-affiliated-catalog.php` (v0.18.0 split).
 *
 * @package Wenpai_Admin_UI
 * @since   0.14.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-affiliated-catalog.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Affiliated', false ) ) {
	/**
	 * Official WenPai affiliated plugins and ecosystem partner plugins renderer.
	 */
	trait Wenpai_Admin_UI_Affiliated {


		/**
		 * Echo the standardized, white-label-aware WenPai affiliated plugins card
		 * (and optional ecosystem partner plugins card when `show_partners` is true).
		 *
		 * @param array $args See affiliated_plugins_html().
		 */
		public static function affiliated_plugins( array $args = array() ) {
			self::emit( self::affiliated_plugins_html( $args ) );
		}

		/**
		 * Echo a standardized WenPai Passport connection & offline-fallback status row.
		 *
		 * @since 0.15.0
		 *
		 * @param array $args See passport_row_html().
		 */
		public static function passport_row( array $args = array() ) {
			self::emit( self::passport_row_html( $args ) );
		}

		/**
		 * Return markup for a standardized WenPai Passport status row (Direction-1 density).
		 *
		 * Reads `wenpai_site_binding` and `wenpai_site_entitlements` filters without any outbound
		 * HTTP calls, surfacing honest offline fallback guidance when WPCY.COM is absent or unbound.
		 *
		 * @since 0.15.0
		 *
		 * @param array $args {
		 *     Passport row options.
		 *
		 *     @type string $title        Row title. Default `'文派通行证'`.
		 *     @type string $icon         Icon name. Default `'user'`.
		 *     @type string $tip          Optional `?` popover explanation.
		 *     @type string $offline_note Optional concise offline capability note when unbound.
		 *     @type string $bind_url     Optional override URL for binding. Defaults to WPCY licenses page.
		 *     @type string $meta         Optional extra value/balance text when bound.
		 *     @type bool   $whitelabel   Hide WenPai vendor links when true.
		 * }
		 * @return string
		 */
		public static function passport_row_html( array $args = array() ) {
			$binding      = function_exists( 'apply_filters' ) ? apply_filters( 'wenpai_site_binding', array() ) : array(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide site binding contract.
			$binding      = is_array( $binding ) ? $binding : array();
			$is_bound     = ! empty( $binding['bound'] ) || ( isset( $binding['status'] ) && 'bound' === (string) $binding['status'] );
			$catalog      = self::affiliated_plugins_catalog();
			$wpcy_active  = ! empty( $catalog['wp-china-yes']['active'] );
			$whitelabel   = ! empty( $args['whitelabel'] )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
			$title        = isset( $args['title'] ) && '' !== (string) $args['title'] ? (string) $args['title'] : '文派通行证';
			$icon         = isset( $args['icon'] ) && '' !== (string) $args['icon'] ? (string) $args['icon'] : 'user';
			$offline_note = isset( $args['offline_note'] ) ? trim( (string) $args['offline_note'] ) : '';
			$tip          = isset( $args['tip'] ) && '' !== (string) $args['tip']
				? (string) $args['tip']
				: ( '' !== $offline_note
					? '绑定文派通行证后可跨插件共享云端服务与统一积分；' . $offline_note
					: '在文派叶子绑定一次文派通行证，全站文派插件即可自动复用身份与云端服务，未绑定时本地核心功能仍可正常使用。' );
			$bind_url     = isset( $args['bind_url'] ) ? trim( (string) $args['bind_url'] ) : '';
			if ( '' === $bind_url && $wpcy_active && class_exists( 'Wenpai_Admin_Menu', false ) ) {
				$bind_url = Wenpai_Admin_Menu::plugin_url( 'wpcy-licenses' );
			}
			$meta = isset( $args['meta'] ) ? trim( (string) $args['meta'] ) : '';

			if ( $is_bound ) {
				$pill     = array(
					'text'  => '已复用',
					'state' => 'ok',
				);
				$ctl_html = '';
				if ( '' !== $meta ) {
					$ctl_html .= '<span class="meta">' . esc_html( $meta ) . '</span>';
				}
				if ( '' !== $bind_url ) {
					$ctl_html .= self::button_html(
						array(
							'label'   => '查看通行证',
							'href'    => $bind_url,
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
				}
			} elseif ( $wpcy_active ) {
				$pill     = array(
					'text'  => '未绑定',
					'state' => 'mute',
				);
				$ctl_html = '' !== $bind_url
					? self::button_html(
						array(
							'label'   => '去绑定',
							'href'    => $bind_url,
							'variant' => 'secondary',
							'size'    => 'sm',
						)
					)
					: '';
			} else {
				$pill     = array(
					'text'  => '本地运行',
					'state' => 'mute',
				);
				$ctl_html = $whitelabel
					? ''
					: self::button_html(
						array(
							'label'   => '了解文派叶子',
							'href'    => 'https://wpcy.com',
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
			}

			return self::row_html(
				array(
					'icon'         => $icon,
					'title'        => $title,
					'tip'          => $tip,
					'pill'         => $pill,
					'control_html' => $ctl_html,
				)
			);
		}

		/**
		 * Echo the standardized, white-label-aware ecosystem partner plugins card.
		 *
		 * @since 0.15.0
		 *
		 * @param array $args See partner_plugins_html().
		 */
		public static function partner_plugins( array $args = array() ) {
			self::emit( self::partner_plugins_html( $args ) );
		}

		/**
		 * Return the standardized, white-label-aware WenPai affiliated plugins card HTML.
		 *
		 * @param array $args {
		 *     Optional arguments.
		 *
		 *     @type string       $current_slug     Calling plugin slug to exclude.
		 *     @type string       $title            Card title. Default `'文派联属插件'`.
		 *     @type string       $sub              Optional card subtitle. Default `''`.
		 *     @type string       $icon             Card tile icon. Default `'plug'`.
		 *     @type array        $synergies        Optional `slug => custom_desc` map.
		 *     @type string[]     $only             Optional slug allowlist rendered directly in order.
		 *     @type bool         $show_all_drawer  Fold remaining official catalog entries into an expandable drawer. Default `false`.
		 *     @type bool         $show_partners    Append a separate 「生态伙伴插件」 card below. Default `false`.
		 *     @type bool         $hide_uninstalled Hide uninstalled plugins. Default `false`.
		 *     @type bool         $show_learn_more  Show ghost 「了解」 link on uninstalled rows when allowed. Default `true`.
		 *     @type bool         $whitelabel       Explicit white-label flag. Default `false`.
		 *     @type int          $heading          Card heading level (1-6). Default `2`.
		 *     @type bool         $tight            Compact card style. Default `false`.
		 *     @type string|array $class            Extra classes on section.card.
		 *     @type array        $attrs            Extra attributes on section.card.
		 * }
		 * @return string Card HTML, or `''` when no visible items remain.
		 */
		public static function affiliated_plugins_html( array $args = array() ) {
			$raw_current      = isset( $args['current_slug'] ) && is_scalar( $args['current_slug'] )
				? (string) $args['current_slug']
				: ( isset( $args['current'] ) && is_scalar( $args['current'] ) ? (string) $args['current'] : '' );
			$current_slug     = sanitize_key( $raw_current );
			$title            = isset( $args['title'] ) && is_scalar( $args['title'] ) && '' !== trim( (string) $args['title'] )
				? (string) $args['title']
				: '文派联属插件';
			$icon             = array_key_exists( 'icon', $args ) && is_scalar( $args['icon'] ) ? (string) $args['icon'] : 'plug';
			$synergies        = isset( $args['synergies'] ) && is_array( $args['synergies'] ) ? $args['synergies'] : array();
			$only             = isset( $args['only'] ) && is_array( $args['only'] ) ? $args['only'] : array();
			$show_all_drawer  = ! empty( $args['show_all_drawer'] );
			$show_partners    = ! empty( $args['show_partners'] );
			$hide_uninstalled = ! empty( $args['hide_uninstalled'] );
			$show_learn_more  = ! array_key_exists( 'show_learn_more', $args ) || ! empty( $args['show_learn_more'] );
			$hide_links       = self::affiliated_plugins_hide_links( $current_slug, $args );

			if ( $hide_links ) {
				$hide_uninstalled = true;
				$show_learn_more  = false;
				$show_all_drawer  = false;
			}

			$catalog = self::affiliated_plugins_catalog(
				array(
					'current_slug' => $current_slug,
					'synergies'    => $synergies,
				)
			);
			$items   = self::select_affiliated_plugins( $catalog, $current_slug, $only, $hide_uninstalled );

			$drawer_items = array();
			if ( $show_all_drawer && ! $hide_uninstalled ) {
				$shown_slugs = array();
				foreach ( $items as $shown ) {
					$shown_slugs[ $shown['slug'] ] = true;
				}
				foreach ( $catalog as $slug => $entry ) {
					if ( $slug === $current_slug || isset( $shown_slugs[ $slug ] ) ) {
						continue;
					}
					if ( ! empty( $entry['active'] ) || ! empty( $entry['installed'] ) ) {
						$items[]              = $entry;
						$shown_slugs[ $slug ] = true;
					} elseif ( ! isset( $entry['public_catalog'] ) || false !== $entry['public_catalog'] ) {
						$drawer_items[] = $entry;
					}
				}
			}

			$html = '';
			if ( array() !== $items || array() !== $drawer_items ) {
				$card_args = self::build_plugin_card_args( $title, $icon, $args );
				$html     .= self::card_open_html( $card_args );
				foreach ( $items as $item ) {
					$html .= self::render_ecosystem_plugin_row_html( $item, $show_learn_more, $hide_links, $current_slug );
				}
				if ( array() !== $drawer_items ) {
					$drawer_html = '';
					$names       = array();
					foreach ( $drawer_items as $extra ) {
						$names[]      = preg_replace( '/（[^）]*）/', '', (string) $extra['label'] );
						$drawer_html .= self::render_ecosystem_plugin_row_html( $extra, $show_learn_more, $hide_links, $current_slug );
					}
					$preview = implode( ' / ', array_slice( $names, 0, 5 ) ) . ( count( $names ) > 5 ? ' …' : '' );
					$html   .= self::fold_list_html(
						array(
							'items' => array(
								array(
									'icon'      => 'sparkle',
									'title'     => sprintf( '浏览更多文派联属插件（%d 款）', count( $drawer_items ) ),
									'desc'      => $preview,
									'body_html' => $drawer_html,
								),
							),
						)
					);
				}
				$html .= self::card_close_html();
			}

			if ( $show_partners ) {
				$partner_args = array(
					'current_slug'     => $current_slug,
					'hide_uninstalled' => $hide_uninstalled,
					'show_learn_more'  => $show_learn_more,
					'whitelabel'       => ! empty( $args['whitelabel'] ),
					'icon'             => '',
				);
				if ( isset( $args['heading'] ) ) {
					$partner_args['heading'] = $args['heading'];
				}
				$html .= self::partner_plugins_html( $partner_args );
			}

			return $html;
		}

		/**
		 * Return the standardized, white-label-aware ecosystem partner plugins card HTML.
		 *
		 * Active partners and site-context-matched recommendations appear directly; remaining
		 * partner plugins fold cleanly into an expandable drawer so cards stay breathable.
		 *
		 * @since 0.15.0
		 *
		 * @param array $args Optional arguments (same contract as affiliated_plugins_html()).
		 * @return string Card HTML, or `''` when no visible items remain.
		 */
		public static function partner_plugins_html( array $args = array() ) {
			$current_slug     = isset( $args['current_slug'] ) && is_scalar( $args['current_slug'] )
				? sanitize_key( (string) $args['current_slug'] )
				: '';
			$title            = isset( $args['title'] ) && is_scalar( $args['title'] ) && '' !== trim( (string) $args['title'] )
				? (string) $args['title']
				: '生态伙伴插件';
			$icon             = array_key_exists( 'icon', $args ) && is_scalar( $args['icon'] ) ? (string) $args['icon'] : '';
			$synergies        = isset( $args['synergies'] ) && is_array( $args['synergies'] ) ? $args['synergies'] : array();
			$only             = isset( $args['only'] ) && is_array( $args['only'] ) ? $args['only'] : array();
			$hide_uninstalled = ! empty( $args['hide_uninstalled'] );
			$show_learn_more  = array_key_exists( 'show_learn_more', $args ) ? ! empty( $args['show_learn_more'] ) : true;
			$hide_links       = self::affiliated_plugins_hide_links( $current_slug, $args );

			if ( $hide_links ) {
				$hide_uninstalled = true;
				$show_learn_more  = false;
			}

			$catalog = self::partner_plugins_catalog(
				array(
					'current_slug' => $current_slug,
					'synergies'    => $synergies,
				)
			);
			$all     = self::select_affiliated_plugins( $catalog, $current_slug, $only, $hide_uninstalled );
			if ( array() === $all ) {
				return '';
			}

			$ctx      = self::site_context();
			$is_shop  = ! empty( $ctx['is_shop'] );
			$featured = array();
			$others   = array();
			foreach ( $all as $item ) {
				$reqs          = isset( $item['requires_plugins'] ) && is_array( $item['requires_plugins'] ) ? $item['requires_plugins'] : array();
				$is_shop_entry = 'shop' === (string) ( $item['category'] ?? '' ) || in_array( 'woocommerce', $reqs, true );
				if ( $is_shop_entry && ! $is_shop && empty( $item['active'] ) && array() === $only ) {
					continue;
				}
				if ( ! empty( $item['active'] ) || ! empty( $item['recommended'] ) || array() !== $only ) {
					$featured[] = $item;
				} else {
					$others[] = $item;
				}
			}
			if ( array() === $featured && array() === $others ) {
				return '';
			}
			if ( array() === $featured ) {
				$featured = array_slice( $others, 0, 2 );
				$others   = array_slice( $others, 2 );
			}

			$card_args = self::build_plugin_card_args( $title, $icon, $args );
			if ( empty( $card_args['sub'] ) && ! $hide_uninstalled ) {
				$card_args['sub'] = $is_shop
					? '已按当前电商站点场景优先推荐支付、账户与通知组件'
					: '按当前站点场景推荐事务邮件与社区配套组件';
			}

			$html = self::card_open_html( $card_args );
			foreach ( $featured as $item ) {
				$html .= self::render_ecosystem_plugin_row_html( $item, $show_learn_more, $hide_links, $current_slug );
			}
			if ( array() !== $others && ! $hide_uninstalled ) {
				$drawer_html = '';
				$names       = array();
				foreach ( $others as $extra ) {
					$names[]      = preg_replace( '/（[^）]*）/', '', (string) $extra['label'] );
					$drawer_html .= self::render_ecosystem_plugin_row_html( $extra, $show_learn_more, $hide_links, $current_slug );
				}
				$preview = implode( ' / ', array_slice( $names, 0, 5 ) ) . ( count( $names ) > 5 ? ' …' : '' );
				$html   .= self::fold_list_html(
					array(
						'items' => array(
							array(
								'icon'      => 'plug',
								'title'     => sprintf( '浏览更多生态伙伴插件（%d 款）', count( $others ) ),
								'desc'      => $preview,
								'body_html' => $drawer_html,
							),
						),
					)
				);
			}
			return $html . self::card_close_html();
		}

		/**
		 * Render a single affiliated or partner plugin row using pure kit primitives.
		 *
		 * @param array<string, mixed> $item            Normalized catalog entry.
		 * @param bool                 $show_learn_more Show 「了解」 action for uninstalled rows.
		 * @param bool                 $hide_links      Whether white-label hides outbound links.
		 * @param string               $current_slug    Optional calling plugin slug for outbound attribution.
		 * @return string
		 */
		private static function render_ecosystem_plugin_row_html( array $item, $show_learn_more, $hide_links, $current_slug = '' ) {
			$is_active    = ! empty( $item['active'] );
			$is_installed = $is_active || ! empty( $item['installed'] );
			$pill_text    = $is_active ? '已启用' : ( $is_installed ? '已安装' : '未安装' );
			$pill_state   = $is_active ? 'ok' : ( $is_installed ? 'warn' : 'mute' );
			$right_html   = self::pill_html(
				array(
					'text'  => $pill_text,
					'state' => $pill_state,
				)
			);
			if ( $is_active && '' !== $item['settings_url'] ) {
				$right_html .= self::button_html(
					array(
						'label'   => '设置',
						'variant' => 'ghost',
						'size'    => 'sm',
						'href'    => $item['settings_url'],
					)
				);
			} elseif ( ! $is_active && $is_installed ) {
				$is_net      = function_exists( 'is_network_admin' ) && is_network_admin();
				$can_act     = ! function_exists( 'current_user_can' ) || current_user_can( $is_net ? 'manage_network_plugins' : 'activate_plugins' );
				$plugins_url = ( $is_net && function_exists( 'network_admin_url' ) ) ? network_admin_url( 'plugins.php' ) : ( function_exists( 'admin_url' ) ? admin_url( 'plugins.php' ) : '' );
				$inst_file   = isset( $item['installed_file'] ) && is_string( $item['installed_file'] ) ? $item['installed_file'] : '';
				if ( $can_act && '' !== $plugins_url ) {
					$act_href = $plugins_url;
					if ( '' !== $inst_file && function_exists( 'wp_nonce_url' ) && function_exists( 'add_query_arg' ) ) {
						$q        = array(
							'action' => 'activate',
							'plugin' => $inst_file,
						);
						$act_href = wp_nonce_url( add_query_arg( $q, $plugins_url ), 'activate-plugin_' . $inst_file );
					}
					$right_html .= self::button_html(
						array(
							'label'   => '启用',
							'variant' => 'ghost',
							'size'    => 'sm',
							'href'    => $act_href,
						)
					);
				}
			} elseif ( ! $is_active && $show_learn_more && ! $hide_links && '' !== $item['url'] ) {
				$utm_slug    = '' !== $current_slug ? $current_slug : (string) $item['slug'];
				$learn_href  = self::outbound_url( $item['url'], $utm_slug, 'affiliated', array( 'hide_links' => $hide_links ) );
				$right_html .= self::button_html(
					array(
						'label'   => '了解',
						'variant' => 'ghost',
						'size'    => 'sm',
						'href'    => $learn_href,
						'target'  => '_blank',
					)
				);
			}

			return self::row_html(
				array(
					'title'      => $item['label'],
					'desc'       => $item['desc'],
					'icon'       => $item['icon'],
					'right_html' => $right_html,
				)
			);
		}

		/**
		 * Determine whether white-label link hiding is active for affiliated plugins.
		 *
		 * @param string $current_slug Calling plugin slug.
		 * @param array  $args         Caller args.
		 * @return bool
		 */
		private static function affiliated_plugins_hide_links( $current_slug, array $args ) {
			$hide_links = ! empty( $args['whitelabel'] )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );

			if ( function_exists( 'apply_filters' ) ) {
				$wl_defaults = array(
					'active'     => $hide_links,
					'hide_links' => $hide_links,
				);
				$wl_config   = apply_filters( 'wenpai_admin_ui_whitelabel_config', $wl_defaults, $current_slug, $args );
				if ( is_array( $wl_config ) && ! empty( $wl_config['hide_links'] ) ) {
					$hide_links = true;
				}

				$display_defaults = array(
					'brand'      => '',
					'whitelabel' => false,
					'hide_links' => false,
				);
				$display          = apply_filters( 'wenpai_plugin_display', $display_defaults, $current_slug ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide display contract defined in docs/design/wenpai-admin-ui/display-names.md.
				if ( is_array( $display ) && ( ! empty( $display['hide_links'] ) || ! empty( $display['whitelabel'] ) ) ) {
					$hide_links = true;
				}
			}

			return $hide_links;
		}
	}
}
