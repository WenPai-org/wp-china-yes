<?php
/**
 * Static ecosystem catalog metadata, site context detection, selection, and plugin active-state
 * resolution backed by the unified SSOT catalog (`php/data/ecosystem-catalog.php`).
 *
 * Split from `trait-wenpai-admin-ui-affiliated.php` in v0.18.0 for modularity (< 500 lines).
 *
 * @package Wenpai_Admin_UI
 * @since   0.18.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Affiliated_Catalog', false ) ) {
	/**
	 * Ecosystem catalog loader, outbound UTM helper, site context, and active-state detection.
	 */
	trait Wenpai_Admin_UI_Affiliated_Catalog {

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
			$raw_slug   = is_scalar( $slug ) ? (string) $slug : '';
			$raw_slot   = is_scalar( $slot ) ? (string) $slot : 'help';
			$clean_slot = function_exists( 'sanitize_key' ) ? sanitize_key( $raw_slot ) : (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $raw_slot ) ) );
			$clean_slug = function_exists( 'sanitize_key' ) ? sanitize_key( $raw_slug ) : (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $raw_slug ) ) );

			$display = is_array( $display ) ? $display : array();
			if ( ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] ) ) {
				return $raw;
			}
			$wl_args = array( 'slug' => $clean_slug );
			if ( array_key_exists( 'whitelabel', $display ) ) {
				$wl_args['whitelabel'] = (bool) $display['whitelabel'];
			}
			if ( self::whitelabel_hide_links( $wl_args ) ) {
				return $raw;
			}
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
						'detect_files'     => array( 'woocommerce/woocommerce.php', 'easy-digital-downloads/easy-digital-downloads.php', 'easy-digital-downloads-pro/easy-digital-downloads.php', 'surecart/surecart.php', 'fluent-cart/fluent-cart.php', 'bigcommerce/bigcommerce.php', 'wp-e-commerce/wp-shopping-cart.php' ),
						'detect_classes'   => array( 'WooCommerce', 'Easy_Digital_Downloads', 'SureCart', 'FluentCart\\App\\App', 'BigCommerce\\Plugin', 'WP_eCommerce' ),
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
		 * Return the normalized WPMultisite suite catalog with live active status.
		 *
		 * @since 0.18.2
		 *
		 * @param array $overrides Optional overrides/context.
		 * @return array<string, array<string, mixed>> Normalized catalog keyed by plugin slug.
		 */
		public static function multisite_plugins_catalog( array $overrides = array() ) {
			return self::build_ecosystem_catalog( 'multisite', 'wenpai_multisite_plugins_catalog', $overrides );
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

			$card_args[ '' === $icon ? 'tile' : 'icon' ] = '' === $icon ? false : $icon;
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
			$desc         = ( isset( $raw['desc'] ) && is_scalar( $raw['desc'] ) && '' !== trim( (string) $raw['desc'] ) ) ? trim( (string) $raw['desc'] ) : $default_desc;
			$url          = isset( $raw['url'] ) && is_scalar( $raw['url'] ) ? trim( (string) $raw['url'] ) : '';
			if ( '' !== $url && ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
				$url = '';
			}
			$scenes           = self::normalize_string_list( isset( $raw['scenes'] ) ? $raw['scenes'] : array( 'all' ) );
			$requires         = self::normalize_string_list( isset( $raw['requires_plugins'] ) ? $raw['requires_plugins'] : array() );
			$group            = isset( $raw['group'] ) && is_scalar( $raw['group'] ) ? sanitize_key( (string) $raw['group'] ) : 'wenpai';
			$partner          = isset( $raw['partner'] ) && is_scalar( $raw['partner'] ) ? trim( (string) $raw['partner'] ) : '';
			$category         = isset( $raw['category'] ) && is_scalar( $raw['category'] ) ? sanitize_key( (string) $raw['category'] ) : 'ops';
			$is_wenpai_prefix = 0 === strpos( $slug, 'wenpai-' );
			$distribution     = isset( $raw['distribution'] ) && is_scalar( $raw['distribution'] ) ? sanitize_key( (string) $raw['distribution'] ) : '';
			if ( ! in_array( $distribution, array( 'public', 'internal_first' ), true ) ) {
				$distribution = $is_wenpai_prefix ? 'internal_first' : 'public';
			}
			$public_catalog = $is_wenpai_prefix ? ( isset( $raw['public_catalog'] ) && true === $raw['public_catalog'] ) : ( array_key_exists( 'public_catalog', $raw ) && is_bool( $raw['public_catalog'] ) ? $raw['public_catalog'] : 'internal_first' !== $distribution );
			$entry          = array(
				'slug'             => $slug,
				'label'            => '' !== $label ? $label : $slug,
				'group'            => '' !== $group ? $group : 'wenpai',
				'distribution'     => $distribution,
				'public_catalog'   => $public_catalog,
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
			$active         = array_key_exists( 'active', $raw ) && is_bool( $raw['active'] ) ? $raw['active'] : self::affiliated_plugin_is_active( $entry );
			$settings_url   = '';
			if ( isset( $raw['settings_url'] ) && is_scalar( $raw['settings_url'] ) ) {
				$settings_url = trim( (string) $raw['settings_url'] );
			} elseif ( $active && '' !== $menu_slug && class_exists( 'Wenpai_Admin_Menu', false ) && function_exists( 'admin_url' ) && function_exists( 'add_query_arg' ) ) {
				if ( ! function_exists( 'current_user_can' ) || current_user_can( 'manage_options' ) ) {
					$settings_url = Wenpai_Admin_Menu::url( $menu_slug );
				}
			}
			$installed_file = '';
			if ( defined( 'WP_PLUGIN_DIR' ) ) {
				foreach ( $entry['detect_files'] as $df ) {
					$rel = ltrim( (string) $df, '/\\' );
					if ( '' !== $rel && is_file( rtrim( (string) WP_PLUGIN_DIR, '/\\' ) . '/' . $rel ) ) {
						$installed_file = $rel;
						break;
					}
				}
			}
			$entry['active']         = $active;
			$entry['installed']      = array_key_exists( 'installed', $raw ) && is_bool( $raw['installed'] ) ? $raw['installed'] : ( $active || '' !== $installed_file );
			$entry['installed_file'] = $installed_file;
			$entry['recommended']    = self::is_plugin_recommended_for_site( $entry, $context );
			$entry['settings_url']   = $settings_url;
			return $entry;
		}

		/**
		 * Evaluate whether a catalog entry matches the current site context.
		 *
		 * @param array $entry   Normalized catalog entry.
		 * @param array $context Current site_context().
		 * @return bool
		 */
		private static function is_plugin_recommended_for_site( array $entry, array $context ) {
			if ( isset( $entry['public_catalog'] ) && false === $entry['public_catalog'] ) {
				return false;
			}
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
		 * @param array $entry Entry with detect_files, detect_classes, detect_constants.
		 * @return bool
		 */
		private static function affiliated_plugin_is_active( array $entry ) {
			$files = isset( $entry['detect_files'] ) && is_array( $entry['detect_files'] ) ? $entry['detect_files'] : array();
			if ( array() !== $files ) {
				$active_plugins  = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
				$network_plugins = ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) ? get_site_option( 'active_sitewide_plugins', array() ) : array();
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
					if ( $slug !== $current_slug && ( ! empty( $item['active'] ) || ! empty( $item['installed'] ) || ! isset( $item['public_catalog'] ) || false !== $item['public_catalog'] ) ) {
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
