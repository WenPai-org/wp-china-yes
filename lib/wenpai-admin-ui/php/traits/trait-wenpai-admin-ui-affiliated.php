<?php
/**
 * Standardized, white-label-aware WenPai affiliated plugins & ecosystem partner
 * plugins cards, backed by the unified SSOT catalog (`php/data/ecosystem-catalog.php`).
 *
 * @package Wenpai_Admin_UI
 * @since   0.14.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Affiliated', false ) ) {
	/**
	 * Official WenPai affiliated plugins and ecosystem partner plugins renderer.
	 */
	trait Wenpai_Admin_UI_Affiliated {

		/**
		 * Append standardized WenPai UTM query parameters to an external HTTPS URL.
		 *
		 * Returns the URL untouched when empty, non-HTTPS, already carrying utm_source=,
		 * or when white-label / hide_links suppression is active.
		 *
		 * @since 0.16.2
		 *
		 * @param string $url     Target URL.
		 * @param string $slug    Calling or target plugin slug for utm_campaign.
		 * @param string $slot    UI placement slot for utm_medium (e.g. help, affiliated).
		 * @param array  $display Optional display flags (whitelabel, hide_links).
		 * @return string
		 */
		public static function outbound_url( $url, $slug = '', $slot = 'help', $display = array() ) {
			$raw = is_scalar( $url ) ? trim( (string) $url ) : '';
			if ( '' === $raw || 0 !== stripos( $raw, 'https://' ) || false !== stripos( $raw, 'utm_source=' ) ) {
				return $raw;
			}
			$display = is_array( $display ) ? $display : array();
			if ( ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] ) ) {
				return $raw;
			}
			if ( ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) )
				|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) ) ) {
				return $raw;
			}

			$clean_slot = function_exists( 'sanitize_key' )
				? sanitize_key( (string) $slot )
				: (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( (string) $slot ) ) );
			$clean_slug = function_exists( 'sanitize_key' )
				? sanitize_key( (string) $slug )
				: (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( (string) $slug ) ) );
			if ( '' === $clean_slot ) {
				$clean_slot = 'help';
			}
			$params = array(
				'utm_source' => 'wp-plugin',
				'utm_medium' => $clean_slot,
			);
			if ( '' !== $clean_slug ) {
				$params['utm_campaign'] = $clean_slug;
			}

			if ( function_exists( 'add_query_arg' ) ) {
				return (string) add_query_arg( $params, $raw );
			}
			$frag_pos = strpos( $raw, '#' );
			$fragment = false !== $frag_pos ? substr( $raw, $frag_pos ) : '';
			$base     = false !== $frag_pos ? substr( $raw, 0, $frag_pos ) : $raw;
			$sep      = false !== strpos( $base, '?' ) ? '&' : '?';
			return $base . $sep . http_build_query( $params, '', '&' ) . $fragment;
		}

		/**
		 * Detect local WordPress site context for context-aware plugin recommendations.
		 *
		 * Pure local signals (zero outbound HTTP): WPCY scene profile, WooCommerce store
		 * detection, multisite, and community signals.
		 *
		 * @since 0.15.0
		 *
		 * @return array{scene: string, is_shop: bool, is_multisite: bool, is_community: bool, tags: string[]}
		 */
		public static function site_context() {
			$scene = 'domestic';
			if ( function_exists( 'apply_filters' ) ) {
				$from_filter = sanitize_key( (string) apply_filters( 'wenpai_site_region_profile', '' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide region profile contract.
				if ( in_array( $from_filter, array( 'domestic', 'crossborder', 'mixed' ), true ) ) {
					$scene = $from_filter;
				}
			}
			if ( 'domestic' === $scene && function_exists( 'get_option' ) ) {
				$wpcy_settings = get_option( 'wpcy_settings', array() );
				if ( is_array( $wpcy_settings ) && ! empty( $wpcy_settings['profile'] ) && is_string( $wpcy_settings['profile'] ) ) {
					$candidate = sanitize_key( $wpcy_settings['profile'] );
					if ( in_array( $candidate, array( 'domestic', 'crossborder', 'mixed' ), true ) ) {
						$scene = $candidate;
					}
				}
			}

			$is_shop = class_exists( 'WooCommerce', false )
				|| class_exists( 'Easy_Digital_Downloads', false )
				|| class_exists( 'SureCart', false )
				|| class_exists( 'FluentCart\\App\\App', false )
				|| self::affiliated_plugin_is_active(
					array(
						'detect_files'     => array(
							'woocommerce/woocommerce.php',
							'easy-digital-downloads/easy-digital-downloads.php',
							'easy-digital-downloads-pro/easy-digital-downloads.php',
							'surecart/surecart.php',
							'fluent-cart/fluent-cart.php',
							'bigcommerce/bigcommerce.php',
							'wp-e-commerce/wp-shopping-cart.php',
						),
						'detect_classes'   => array(
							'WooCommerce',
							'Easy_Digital_Downloads',
							'SureCart',
							'FluentCart\\App\\App',
							'BigCommerce\\Plugin',
							'WP_eCommerce',
						),
						'detect_constants' => array( 'WC_VERSION', 'EDD_VERSION', 'SURECART_PLUGIN_FILE', 'FLUENTCART_VERSION' ),
					)
				);

			$is_multisite = function_exists( 'is_multisite' ) && is_multisite();
			$is_community = class_exists( 'bbPress', false ) || class_exists( 'BuddyPress', false );

			$tags = array( 'all', $scene, 'content', 'enterprise' );
			if ( $is_shop ) {
				$tags[] = 'shop';
			}
			if ( $is_multisite ) {
				$tags[] = 'multisite';
			}
			if ( $is_community ) {
				$tags[] = 'community';
			}
			$tags = array_values( array_unique( $tags ) );

			$context = array(
				'scene'        => $scene,
				'is_shop'      => $is_shop,
				'is_multisite' => $is_multisite,
				'is_community' => $is_community,
				'tags'         => $tags,
			);

			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'wenpai_admin_ui_site_context', $context );
				if ( is_array( $filtered ) ) {
					return array_merge( $context, $filtered );
				}
			}
			return $context;
		}

		/**
		 * Return the normalized official WenPai affiliated plugins catalog with live active status.
		 *
		 * Excludes non-WenPai internal forks such as git-it-write.
		 *
		 * @param array $overrides Optional overrides/context (`current_slug`, `synergies`, or `slug => array|string`).
		 * @return array<string, array<string, mixed>> Normalized catalog keyed by plugin slug.
		 */
		public static function affiliated_plugins_catalog( array $overrides = array() ) {
			return self::build_ecosystem_catalog( 'wenpai', 'wenpai_affiliated_plugins_catalog', $overrides );
		}

		/**
		 * Return the normalized ecosystem partner plugins catalog (FeiMail, Weixiaoduo, CyberForums, etc.).
		 *
		 * @since 0.15.0
		 *
		 * @param array $overrides Optional overrides/context (`current_slug`, `synergies`, or `slug => array|string`).
		 * @return array<string, array<string, mixed>> Normalized catalog keyed by plugin slug.
		 */
		public static function partner_plugins_catalog( array $overrides = array() ) {
			return self::build_ecosystem_catalog( 'partners', 'wenpai_partner_plugins_catalog', $overrides );
		}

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
		 * HTTP calls, surfacing honest offline fallback guidance when WP-China-Yes is absent or unbound.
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
		 *     @type bool         $show_learn_more  Show ghost 「了解」 link on uninstalled rows when allowed. Default `false`.
		 *     @type bool         $whitelabel       Explicit white-label flag. Default `false`.
		 *     @type int          $heading          Card heading level (1-6). Default `2`.
		 *     @type bool         $tight            Compact card style. Default `false`.
		 *     @type string|array $class            Extra classes on section.card.
		 *     @type array        $attrs            Extra attributes on section.card.
		 * }
		 * @return string Card HTML, or `''` when no visible items remain.
		 */
		public static function affiliated_plugins_html( array $args = array() ) {
			$current_slug     = isset( $args['current_slug'] ) && is_scalar( $args['current_slug'] )
				? sanitize_key( (string) $args['current_slug'] )
				: '';
			$title            = isset( $args['title'] ) && is_scalar( $args['title'] ) && '' !== trim( (string) $args['title'] )
				? (string) $args['title']
				: '文派联属插件';
			$icon             = array_key_exists( 'icon', $args ) && is_scalar( $args['icon'] ) ? (string) $args['icon'] : 'plug';
			$synergies        = isset( $args['synergies'] ) && is_array( $args['synergies'] ) ? $args['synergies'] : array();
			$only             = isset( $args['only'] ) && is_array( $args['only'] ) ? $args['only'] : array();
			$show_all_drawer  = ! empty( $args['show_all_drawer'] );
			$show_partners    = ! empty( $args['show_partners'] );
			$hide_uninstalled = ! empty( $args['hide_uninstalled'] );
			$show_learn_more  = ! empty( $args['show_learn_more'] );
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
					if ( ! empty( $entry['active'] ) ) {
						$items[]              = $entry;
						$shown_slugs[ $slug ] = true;
					} else {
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
		 * Build normalized catalog for a given group (`wenpai` or `partners`).
		 *
		 * @param string $group       Catalog group key.
		 * @param string $filter_name WordPress filter hook name.
		 * @param array  $overrides   Caller overrides/context.
		 * @return array<string, array<string, mixed>>
		 */
		private static function build_ecosystem_catalog( $group, $filter_name, array $overrides ) {
			$current_slug = isset( $overrides['current_slug'] ) && is_scalar( $overrides['current_slug'] )
				? sanitize_key( (string) $overrides['current_slug'] )
				: '';
			$synergies    = isset( $overrides['synergies'] ) && is_array( $overrides['synergies'] )
				? $overrides['synergies']
				: array();
			$catalog      = self::ecosystem_source_catalog( $group );

			foreach ( $overrides as $key => $val ) {
				if ( 'current_slug' === $key || 'synergies' === $key ) {
					continue;
				}
				$slug = sanitize_key( (string) $key );
				if ( '' === $slug ) {
					continue;
				}
				if ( is_array( $val ) ) {
					$base             = isset( $catalog[ $slug ] ) ? $catalog[ $slug ] : array( 'slug' => $slug );
					$catalog[ $slug ] = array_merge( $base, $val );
				} elseif ( is_scalar( $val ) && isset( $catalog[ $slug ] ) && '' !== trim( (string) $val ) ) {
					$catalog[ $slug ]['desc'] = trim( (string) $val );
				}
			}

			foreach ( $synergies as $slug_key => $desc_val ) {
				$slug = sanitize_key( (string) $slug_key );
				if ( '' !== $slug && isset( $catalog[ $slug ] ) && is_scalar( $desc_val ) && '' !== trim( (string) $desc_val ) ) {
					$catalog[ $slug ]['desc'] = trim( (string) $desc_val );
				}
			}

			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( $filter_name, $catalog, $current_slug ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Shared suite-wide catalog hook (`wenpai_affiliated_plugins_catalog` / `wenpai_partner_plugins_catalog`).
				if ( is_array( $filtered ) ) {
					$catalog = $filtered;
				}
			}

			$context    = self::site_context();
			$normalized = array();
			foreach ( $catalog as $key => $raw ) {
				if ( ! is_array( $raw ) ) {
					continue;
				}
				$entry = self::normalize_affiliated_plugin_entry( $key, $raw, $context );
				if ( null !== $entry ) {
					$normalized[ $entry['slug'] ] = $entry;
				}
			}

			return $normalized;
		}

		/**
		 * Load raw entries from the SSOT ecosystem catalog file (`php/data/ecosystem-catalog.php`).
		 *
		 * @param string $group Group key (`wenpai` or `partners`).
		 * @return array<string, array<string, mixed>>
		 */
		private static function ecosystem_source_catalog( $group ) {
			static $source = null;
			if ( null === $source ) {
				$file   = dirname( __DIR__ ) . '/data/ecosystem-catalog.php';
				$loaded = is_readable( $file ) ? include $file : array();
				$source = is_array( $loaded ) ? $loaded : array();
			}
			return isset( $source[ $group ] ) && is_array( $source[ $group ] ) ? $source[ $group ] : array();
		}

		/**
		 * Build card_open_html() args from caller args.
		 *
		 * @param string $title Card title.
		 * @param string $icon  Optional icon key.
		 * @param array  $args  Caller args.
		 * @return array<string, mixed>
		 */
		private static function build_plugin_card_args( $title, $icon, array $args ) {
			$card_args = array( 'title' => $title );
			if ( '' === $icon ) {
				$card_args['tile'] = false;
			} else {
				$card_args['icon'] = $icon;
			}
			foreach ( array( 'sub', 'heading', 'class' ) as $opt ) {
				if ( isset( $args[ $opt ] ) && '' !== $args[ $opt ] ) {
					$card_args[ $opt ] = $args[ $opt ];
				}
			}
			if ( ! empty( $args['tight'] ) ) {
				$card_args['tight'] = true;
			}
			if ( isset( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
				$card_args['attrs'] = $args['attrs'];
			}
			return $card_args;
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
			$is_active  = ! empty( $item['active'] );
			$right_html = self::pill_html(
				array(
					'text'  => $is_active ? '已启用' : '未安装',
					'state' => $is_active ? 'ok' : 'mute',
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
		 * Normalize a catalog entry and resolve its live active state, recommendation flag, and settings URL.
		 *
		 * @param string|int           $key     Key from catalog array.
		 * @param array                $raw     Raw entry definition.
		 * @param array<string, mixed> $context Current site_context().
		 * @return array<string, mixed>|null
		 */
		private static function normalize_affiliated_plugin_entry( $key, array $raw, array $context = array() ) {
			$slug = sanitize_key( isset( $raw['slug'] ) && is_scalar( $raw['slug'] ) ? (string) $raw['slug'] : (string) $key );
			if ( '' === $slug ) {
				return null;
			}

			$label        = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? trim( (string) $raw['label'] ) : '';
			$icon         = isset( $raw['icon'] ) && is_scalar( $raw['icon'] ) ? trim( (string) $raw['icon'] ) : '';
			$menu_slug    = isset( $raw['menu_slug'] ) && is_scalar( $raw['menu_slug'] ) ? sanitize_key( (string) $raw['menu_slug'] ) : '';
			$default_desc = isset( $raw['default_desc'] ) && is_scalar( $raw['default_desc'] ) ? trim( (string) $raw['default_desc'] ) : '';
			$desc         = isset( $raw['desc'] ) && is_scalar( $raw['desc'] ) && '' !== trim( (string) $raw['desc'] )
				? trim( (string) $raw['desc'] )
				: $default_desc;
			$url          = isset( $raw['url'] ) && is_scalar( $raw['url'] ) ? trim( (string) $raw['url'] ) : '';
			if ( '' !== $url && ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
				$url = '';
			}

			$scenes   = self::normalize_string_list( isset( $raw['scenes'] ) ? $raw['scenes'] : array( 'all' ) );
			$requires = self::normalize_string_list( isset( $raw['requires_plugins'] ) ? $raw['requires_plugins'] : array() );
			$group    = isset( $raw['group'] ) && is_scalar( $raw['group'] ) ? sanitize_key( (string) $raw['group'] ) : 'wenpai';
			$partner  = isset( $raw['partner'] ) && is_scalar( $raw['partner'] ) ? trim( (string) $raw['partner'] ) : '';
			$category = isset( $raw['category'] ) && is_scalar( $raw['category'] ) ? sanitize_key( (string) $raw['category'] ) : 'ops';

			$entry  = array(
				'slug'             => $slug,
				'label'            => '' !== $label ? $label : $slug,
				'group'            => '' !== $group ? $group : 'wenpai',
				'partner'          => $partner,
				'category'         => '' !== $category ? $category : 'ops',
				'scenes'           => $scenes,
				'requires_plugins' => $requires,
				'icon'             => $icon,
				'menu_slug'        => $menu_slug,
				'url'              => $url,
				'default_desc'     => $default_desc,
				'desc'             => $desc,
				'detect_files'     => self::normalize_string_list( isset( $raw['detect_files'] ) ? $raw['detect_files'] : array() ),
				'detect_classes'   => self::normalize_string_list( isset( $raw['detect_classes'] ) ? $raw['detect_classes'] : array() ),
				'detect_constants' => self::normalize_string_list( isset( $raw['detect_constants'] ) ? $raw['detect_constants'] : array() ),
			);
			$active = array_key_exists( 'active', $raw ) && is_bool( $raw['active'] )
				? $raw['active']
				: self::affiliated_plugin_is_active( $entry );

			$settings_url = '';
			if ( isset( $raw['settings_url'] ) && is_scalar( $raw['settings_url'] ) ) {
				$settings_url = trim( (string) $raw['settings_url'] );
			} elseif ( $active && '' !== $menu_slug && class_exists( 'Wenpai_Admin_Menu', false ) && function_exists( 'admin_url' ) && function_exists( 'add_query_arg' ) ) {
				if ( ! function_exists( 'current_user_can' ) || current_user_can( 'manage_options' ) ) {
					$settings_url = Wenpai_Admin_Menu::url( $menu_slug );
				}
			}

			$entry['active']       = $active;
			$entry['recommended']  = self::is_plugin_recommended_for_site( $entry, $context );
			$entry['settings_url'] = $settings_url;
			return $entry;
		}

		/**
		 * Evaluate whether a catalog entry matches the current site context.
		 *
		 * @param array<string, mixed> $entry   Normalized catalog entry.
		 * @param array<string, mixed> $context Current site_context().
		 * @return bool
		 */
		private static function is_plugin_recommended_for_site( array $entry, array $context ) {
			$requires = isset( $entry['requires_plugins'] ) && is_array( $entry['requires_plugins'] ) ? $entry['requires_plugins'] : array();
			if ( in_array( 'woocommerce', $requires, true ) && empty( $context['is_shop'] ) ) {
				return false;
			}
			$tags   = isset( $context['tags'] ) && is_array( $context['tags'] ) ? $context['tags'] : array( 'all' );
			$scenes = isset( $entry['scenes'] ) && is_array( $entry['scenes'] ) ? $entry['scenes'] : array( 'all' );
			foreach ( $scenes as $scene_tag ) {
				if ( in_array( $scene_tag, $tags, true ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Normalize a mixed value into a clean list of non-empty strings.
		 *
		 * @param mixed $value Candidate list.
		 * @return string[]
		 */
		private static function normalize_string_list( $value ) {
			$items = is_string( $value ) ? array( $value ) : ( is_array( $value ) ? $value : array() );
			$out   = array();
			foreach ( $items as $item ) {
				$str = is_scalar( $item ) ? trim( (string) $item ) : '';
				if ( '' !== $str && ! in_array( $str, $out, true ) ) {
					$out[] = $str;
				}
			}
			return $out;
		}

		/**
		 * Detect whether an affiliated or partner plugin is currently active.
		 *
		 * @param array<string, mixed> $entry Entry with detect_files, detect_classes, detect_constants.
		 * @return bool
		 */
		private static function affiliated_plugin_is_active( array $entry ) {
			$files = isset( $entry['detect_files'] ) && is_array( $entry['detect_files'] ) ? $entry['detect_files'] : array();
			if ( array() !== $files ) {
				$active_plugins  = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
				$network_plugins = ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) )
					? get_site_option( 'active_sitewide_plugins', array() )
					: array();

				foreach ( $files as $file ) {
					if ( function_exists( 'is_plugin_active' ) && is_plugin_active( $file ) ) {
						return true;
					}
					if ( is_array( $active_plugins ) && in_array( $file, $active_plugins, true ) ) {
						return true;
					}
					if ( is_array( $network_plugins ) && array_key_exists( $file, $network_plugins ) ) {
						return true;
					}
				}
			}

			$classes = isset( $entry['detect_classes'] ) && is_array( $entry['detect_classes'] ) ? $entry['detect_classes'] : array();
			foreach ( $classes as $class_name ) {
				if ( '' !== $class_name && class_exists( $class_name, false ) ) {
					return true;
				}
			}

			$constants = isset( $entry['detect_constants'] ) && is_array( $entry['detect_constants'] ) ? $entry['detect_constants'] : array();
			foreach ( $constants as $const_name ) {
				if ( '' !== $const_name && defined( $const_name ) ) {
					return true;
				}
			}
			return false;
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

		/**
		 * Filter and order catalog entries according to current_slug, only, and hide_uninstalled.
		 *
		 * @param array<string, array<string, mixed>> $catalog          Normalized catalog.
		 * @param string                              $current_slug     Calling plugin slug to exclude.
		 * @param array                               $only             Optional allowlist in desired order.
		 * @param bool                                $hide_uninstalled Whether to keep active items only.
		 * @return array<int, array<string, mixed>>
		 */
		private static function select_affiliated_plugins( array $catalog, $current_slug, array $only, $hide_uninstalled ) {
			$selected = array();
			if ( array() !== $only ) {
				$seen = array();
				foreach ( $only as $raw_slug ) {
					$slug = is_scalar( $raw_slug ) ? sanitize_key( (string) $raw_slug ) : '';
					if ( '' === $slug || $slug === $current_slug || isset( $seen[ $slug ] ) || ! isset( $catalog[ $slug ] ) ) {
						continue;
					}
					$seen[ $slug ] = true;
					$selected[]    = $catalog[ $slug ];
				}
			} else {
				foreach ( $catalog as $slug => $item ) {
					if ( $slug !== $current_slug ) {
						$selected[] = $item;
					}
				}
			}

			if ( ! $hide_uninstalled ) {
				return $selected;
			}
			return array_values(
				array_filter(
					$selected,
					static function ( array $item ) {
						return ! empty( $item['active'] );
					}
				)
			);
		}
	}
}
