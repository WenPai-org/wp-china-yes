<?php
/**
 * Menu registration and canonical page URLs.
 *
 * Lightweight utility plugins register under Settings (`add_options_page`);
 * multi-module hub plugins pass `'top_level' => true` (`add_menu_page` +
 * optional `submenus`), and `url()` / `maybe_redirect_canonical()` keep
 * `admin.php` vs `options-general.php` URLs consistent.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wenpai_Admin_Menu', false ) ) {
	/**
	 * Thin wrapper over add_options_page / add_menu_page so plugins cannot drift.
	 */
	class Wenpai_Admin_Menu {

		/**
		 * Page slugs registered through register(), for asset scoping (kit 0.9.2).
		 *
		 * @var array<string, true>
		 */
		private static $pages = array();

		/**
		 * Top-level hub slugs and their submenu slugs mapped to required capability (kit 0.12.0).
		 *
		 * @var array<string, string>
		 */
		private static $top_pages = array();

		/**
		 * Network Admin page slugs registered through register() (kit 0.18.2).
		 *
		 * @var array<string, true>
		 */
		private static $network_pages = array();

		/**
		 * Network Admin top-level hub / grouped submenu slugs mapped to capability (kit 0.18.2).
		 *
		 * @var array<string, string>
		 */
		private static $network_top_pages = array();

		/**
		 * Legacy 3.x page slugs mapped to canonical 4.0 slug (kit 0.12.0).
		 *
		 * @var array<string, string>
		 */
		private static $legacy_aliases = array();

		/**
		 * Registered WordPress hook suffixes per slug (kit 0.12.2).
		 *
		 * @var array<string, string>
		 */
		private static $hooks = array();

		/**
		 * Whether canonical redirect hooks have been attached.
		 *
		 * @var bool
		 */
		private static $redirect_hooked = false;

		/**
		 * Register a plugin admin menu (Settings submenu by default, or top-level hub when top_level is true).
		 *
		 * @param array $args {
		 *     Page arguments.
		 *
		 *     @type string     $slug         Page slug (wpslug / wpsss / wpcy).
		 *     @type string     $label        Menu label, already translated.
		 *     @type string     $title        Optional browser title. Defaults to label.
		 *     @type string     $capability   Defaults to manage_options.
		 *     @type callable   $render       Page callback.
		 *     @type bool       $top_level    True for multi-module hub top-level menu (0.12.0+).
		 *     @type bool       $network      True when registering in network_admin_menu (0.12.0+).
		 *     @type string     $icon         Data-URI SVG or dashicon for top-level menu.
		 *     @type int|float  $position     Optional menu position for top-level menu.
		 *     @type array      $submenus     Optional submenu items for top-level hub:
		 *                                    array of array{ slug, label, title?, capability?, render?, parent? }.
		 *     @type string[]   $legacy_slugs Optional legacy slugs redirected to $slug (0.12.0+).
		 * }
		 * @return string|false Hook suffix.
		 */
		public static function register( $args ) {
			$slug  = isset( $args['slug'] ) ? sanitize_key( $args['slug'] ) : '';
			$label = isset( $args['label'] ) ? $args['label'] : $slug;
			$title = isset( $args['title'] ) ? $args['title'] : $label;
			$cap   = isset( $args['capability'] ) ? $args['capability'] : 'manage_options';
			$cb    = isset( $args['render'] ) ? $args['render'] : '__return_null';
			if ( '' === $slug ) {
				return false;
			}
			self::$pages[ $slug ] = true;

			if ( ! empty( $args['legacy_slugs'] ) && is_array( $args['legacy_slugs'] ) ) {
				foreach ( $args['legacy_slugs'] as $old ) {
					$old_key = sanitize_key( (string) $old );
					if ( '' !== $old_key && $old_key !== $slug ) {
						self::$legacy_aliases[ $old_key ] = $slug;
					}
				}
				self::ensure_redirect_hooks();
			}

			if ( ! empty( $args['network'] ) ) {
				self::$network_pages[ $slug ] = true;
				if ( ! empty( $args['top_level'] ) ) {
					self::$top_pages[ $slug ]         = $cap;
					self::$network_top_pages[ $slug ] = $cap;
					self::ensure_redirect_hooks();
					$icon = isset( $args['icon'] ) ? (string) $args['icon'] : '';
					$pos  = isset( $args['position'] ) ? $args['position'] : null;
					$hook = function_exists( 'add_menu_page' ) ? add_menu_page( $title, $label, $cap, $slug, $cb, $icon, $pos ) : false;
					if ( is_string( $hook ) && '' !== $hook ) {
						self::$hooks[ $slug ] = $hook;
					}
					if ( ! empty( $args['submenus'] ) && is_array( $args['submenus'] ) && function_exists( 'add_submenu_page' ) ) {
						foreach ( $args['submenus'] as $sub ) {
							if ( ! is_array( $sub ) || empty( $sub['slug'] ) ) {
								continue;
							}
							$sub_slug  = sanitize_key( (string) $sub['slug'] );
							$sub_label = isset( $sub['label'] ) ? (string) $sub['label'] : $sub_slug;
							$sub_title = isset( $sub['title'] ) ? (string) $sub['title'] : $sub_label;
							$sub_cap   = isset( $sub['capability'] ) ? (string) $sub['capability'] : $cap;
							$sub_cb    = isset( $sub['render'] ) ? $sub['render'] : $cb;
							$parent    = array_key_exists( 'parent', $sub ) ? $sub['parent'] : $slug;
							if ( '' === $sub_slug ) {
								continue;
							}
							self::$pages[ $sub_slug ]             = true;
							self::$network_pages[ $sub_slug ]     = true;
							self::$top_pages[ $sub_slug ]         = $sub_cap;
							self::$network_top_pages[ $sub_slug ] = $sub_cap;
							$sub_hook                             = add_submenu_page( $parent, $sub_title, $sub_label, $sub_cap, $sub_slug, $sub_cb );
							if ( is_string( $sub_hook ) && '' !== $sub_hook ) {
								self::$hooks[ $sub_slug ] = $sub_hook;
							}
						}
					}
					return $hook;
				}

				$network_parent = '';
				if ( function_exists( 'apply_filters' ) ) {
					$network_parent = sanitize_key( (string) apply_filters( 'wenpai_admin_ui_network_parent_slug', '', $slug, $args ) );
				}
				if ( '' !== $network_parent && $network_parent !== $slug && function_exists( 'add_submenu_page' ) ) {
					self::$top_pages[ $slug ]         = $cap;
					self::$network_top_pages[ $slug ] = $cap;
					self::ensure_redirect_hooks();
					$hook = add_submenu_page( $network_parent, $title, $label, $cap, $slug, $cb );
					if ( is_string( $hook ) && '' !== $hook ) {
						self::$hooks[ $slug ] = $hook;
					}
					return $hook;
				}
				if ( function_exists( 'add_submenu_page' ) ) {
					$hook = add_submenu_page( 'settings.php', $title, $label, $cap, $slug, $cb );
					if ( is_string( $hook ) && '' !== $hook ) {
						self::$hooks[ $slug ] = $hook;
					}
					return $hook;
				}
				return false;
			}

			if ( ! empty( $args['top_level'] ) ) {
				self::$top_pages[ $slug ] = $cap;
				self::ensure_redirect_hooks();
				$icon = isset( $args['icon'] ) ? (string) $args['icon'] : '';
				$pos  = isset( $args['position'] ) ? $args['position'] : null;
				$hook = function_exists( 'add_menu_page' ) ? add_menu_page( $title, $label, $cap, $slug, $cb, $icon, $pos ) : false;
				if ( is_string( $hook ) && '' !== $hook ) {
					self::$hooks[ $slug ] = $hook;
				}
				if ( ! empty( $args['submenus'] ) && is_array( $args['submenus'] ) && function_exists( 'add_submenu_page' ) ) {
					foreach ( $args['submenus'] as $sub ) {
						if ( ! is_array( $sub ) || empty( $sub['slug'] ) ) {
							continue;
						}
						$sub_slug  = sanitize_key( (string) $sub['slug'] );
						$sub_label = isset( $sub['label'] ) ? (string) $sub['label'] : $sub_slug;
						$sub_title = isset( $sub['title'] ) ? (string) $sub['title'] : $sub_label;
						$sub_cap   = isset( $sub['capability'] ) ? (string) $sub['capability'] : $cap;
						$sub_cb    = isset( $sub['render'] ) ? $sub['render'] : $cb;
						$parent    = array_key_exists( 'parent', $sub ) ? $sub['parent'] : $slug;
						if ( '' === $sub_slug ) {
							continue;
						}
						self::$pages[ $sub_slug ]     = true;
						self::$top_pages[ $sub_slug ] = $sub_cap;
						$sub_hook                     = add_submenu_page( $parent, $sub_title, $sub_label, $sub_cap, $sub_slug, $sub_cb );
						if ( is_string( $sub_hook ) && '' !== $sub_hook ) {
							self::$hooks[ $sub_slug ] = $sub_hook;
						}
					}
				}
				return $hook;
			}

			$suite_parent = '';
			if ( function_exists( 'apply_filters' ) ) {
				$suite_parent = sanitize_key( (string) apply_filters( 'wenpai_admin_ui_suite_parent_slug', '', $slug, $args ) );
			}
			if ( '' !== $suite_parent && $suite_parent !== $slug && function_exists( 'add_submenu_page' ) ) {
				self::$top_pages[ $slug ] = $cap;
				self::ensure_redirect_hooks();
				$hook = add_submenu_page( $suite_parent, $title, $label, $cap, $slug, $cb );
				if ( is_string( $hook ) && '' !== $hook ) {
					self::$hooks[ $slug ] = $hook;
				}
				return $hook;
			}

			$hook = add_options_page( $title, $label, $cap, $slug, $cb );
			if ( is_string( $hook ) && '' !== $hook ) {
				self::$hooks[ $slug ] = $hook;
			}
			return $hook;
		}

		/**
		 * Whether a `page` query arg belongs to a kit-registered plugin page.
		 * Submenu pages share the `{slug}-` / `{slug}_` prefix convention.
		 *
		 * @param string $page `$_GET['page']` value.
		 * @return bool
		 */
		public static function owns_page( $page ) {
			$page = sanitize_key( (string) $page );
			if ( '' === $page ) {
				return false;
			}
			foreach ( array_keys( self::$pages ) as $slug ) {
				if ( $page === $slug || 0 === strpos( $page, $slug . '-' ) || 0 === strpos( $page, $slug . '_' ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Whether a page slug belongs to a top-level hub menu (`admin.php`) rather than Settings (`options-general.php`).
		 *
		 * @param string $slug Page slug.
		 * @return bool
		 */
		public static function is_top_level( $slug ) {
			$slug = sanitize_key( (string) $slug );
			if ( '' === $slug ) {
				return false;
			}
			if ( isset( self::$top_pages[ $slug ] ) ) {
				return true;
			}
			foreach ( array_keys( self::$top_pages ) as $top ) {
				if ( 0 === strpos( $slug, $top . '-' ) || 0 === strpos( $slug, $top . '_' ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Canonical admin URL for a registered plugin page.
		 *
		 * Uses `admin.php` for top-level hub pages and `options-general.php` for Settings submenus.
		 *
		 * @param string $slug Page slug.
		 * @param array  $args Extra query args (module, service, view, section, etc.).
		 * @return string
		 */
		public static function url( $slug, $args = array() ) {
			$clean = sanitize_key( (string) $slug );
			if ( isset( self::$legacy_aliases[ $clean ] ) ) {
				$clean = self::$legacy_aliases[ $clean ];
			}
			$is_net       = isset( self::$network_pages[ $clean ] ) || isset( self::$network_top_pages[ $clean ] );
			$default_base = $is_net
				? ( isset( self::$network_top_pages[ $clean ] ) || self::is_top_level( $clean ) ? 'admin.php' : 'settings.php' )
				: ( self::is_top_level( $clean ) ? 'admin.php' : 'options-general.php' );
			$base         = $default_base;
			$parent_pages = isset( $GLOBALS['_parent_pages'] ) && is_array( $GLOBALS['_parent_pages'] ) ? $GLOBALS['_parent_pages'] : array();
			if ( array_key_exists( $clean, $parent_pages ) && is_string( $parent_pages[ $clean ] ) ) {
				$parent = trim( $parent_pages[ $clean ] );
				if ( '' !== $parent && 1 === preg_match( '/^[a-z0-9_-]+\.php$/i', $parent ) ) {
					$base = $parent;
				}
			}
			$query  = array_merge( array( 'page' => $clean ), (array) $args );
			$target = ( $is_net && function_exists( 'network_admin_url' ) ) ? network_admin_url( $base ) : admin_url( $base );
			return add_query_arg( $query, $target );
		}

		/**
		 * Resolve the live WordPress admin settings URL for another WenPai or partner plugin.
		 *
		 * Looks up canonical `menu_slug` from the shared ecosystem catalog and inspects WordPress
		 * `$_parent_pages` so cross-plugin links work regardless of whether suite menu grouping is on.
		 *
		 * @since 0.15.0
		 *
		 * @param string $slug Plugin directory slug or registered menu slug (e.g. `wpmind`, `wp-china-yes`, `wpavatar`).
		 * @param array  $args Optional extra query parameters.
		 * @return string Canonical admin URL, or empty string if `$slug` is empty.
		 */
		public static function plugin_url( $slug, $args = array() ) {
			$clean = sanitize_key( (string) $slug );
			if ( '' === $clean ) {
				return '';
			}
			$menu_slug = $clean;
			if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'affiliated_plugins_catalog' ) ) {
				$catalog = Wenpai_Admin_UI::affiliated_plugins_catalog();
				if ( isset( $catalog[ $clean ]['menu_slug'] ) && '' !== (string) $catalog[ $clean ]['menu_slug'] ) {
					$menu_slug = sanitize_key( (string) $catalog[ $clean ]['menu_slug'] );
				} elseif ( method_exists( 'Wenpai_Admin_UI', 'partner_plugins_catalog' ) ) {
					$partners = Wenpai_Admin_UI::partner_plugins_catalog();
					if ( isset( $partners[ $clean ]['menu_slug'] ) && '' !== (string) $partners[ $clean ]['menu_slug'] ) {
						$menu_slug = sanitize_key( (string) $partners[ $clean ]['menu_slug'] );
					}
				}
			}
			if ( isset( self::$legacy_aliases[ $menu_slug ] ) ) {
				$menu_slug = self::$legacy_aliases[ $menu_slug ];
			}
			$candidates = array( $menu_slug );
			if ( $clean !== $menu_slug ) {
				$candidates[] = $clean;
			}
			$parent_pages = isset( $GLOBALS['_parent_pages'] ) && is_array( $GLOBALS['_parent_pages'] ) ? $GLOBALS['_parent_pages'] : array();
			$in_network   = function_exists( 'is_network_admin' ) && is_network_admin();
			foreach ( $candidates as $cand ) {
				if ( array_key_exists( $cand, $parent_pages ) ) {
					$parent = is_string( $parent_pages[ $cand ] ) ? $parent_pages[ $cand ] : '';
					$base   = ( '' !== $parent && '.php' === substr( $parent, -4 ) ) ? $parent : 'admin.php';
					$query  = array_merge( array( 'page' => $cand ), (array) $args );
					$use_nt = isset( self::$network_pages[ $cand ] ) || $in_network;
					$prefix = ( $use_nt && function_exists( 'network_admin_url' ) ) ? network_admin_url( $base ) : admin_url( $base );
					return add_query_arg( $query, $prefix );
				}
			}
			return self::url( $menu_slug, $args );
		}

		/**
		 * Hook suffix WordPress assigns to the page.
		 *
		 * @param string $slug Page slug.
		 * @return string
		 */
		public static function hook( $slug ) {
			$clean = sanitize_key( (string) $slug );
			if ( isset( self::$hooks[ $clean ] ) && '' !== self::$hooks[ $clean ] ) {
				return self::$hooks[ $clean ];
			}
			$pref = self::is_top_level( $clean ) ? 'toplevel_page_' : 'settings_page_';
			return $pref . $clean;
		}

		/**
		 * Redirect top-level hub pages opened via `options-general.php?page=...` or legacy 3.x slugs to `admin.php?page=...`.
		 */
		public static function maybe_redirect_canonical() {
			$in_network = function_exists( 'is_network_admin' ) && is_network_admin();
			$page       = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
			if ( '' === $page ) {
				return;
			}

			$target = '';
			if ( isset( self::$legacy_aliases[ $page ] ) ) {
				$target = self::$legacy_aliases[ $page ];
			} else {
				$script = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
				if ( '' === $script && isset( $_SERVER['SCRIPT_NAME'] ) ) {
					$script = basename( sanitize_text_field( wp_unslash( (string) $_SERVER['SCRIPT_NAME'] ) ) );
				}
				if ( $in_network ) {
					if ( 'settings.php' === $script && isset( self::$network_top_pages[ $page ] ) ) {
						$target = $page;
					}
				} elseif ( 'options-general.php' === $script && self::is_top_level( $page ) ) {
					$target = $page;
				}
			}

			if ( '' === $target ) {
				return;
			}

			$default_cap = $in_network ? 'manage_network_options' : 'manage_options';
			$cap         = isset( self::$top_pages[ $target ] ) ? self::$top_pages[ $target ] : $default_cap;
			if ( function_exists( 'current_user_can' ) && ! current_user_can( $cap ) ) {
				return;
			}

			$extra = array();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- preserving safe read-only navigation query args across canonical 302.
			foreach ( $_GET as $key => $val ) {
				$clean_key = sanitize_key( (string) $key );
				if ( '' === $clean_key || 'page' === $clean_key || ! is_scalar( $val ) ) {
					continue;
				}
				$extra[ $clean_key ] = sanitize_text_field( wp_unslash( (string) $val ) );
			}

			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( self::url( $target, $extra ) );
				exit;
			}
		}

		/**
		 * Register a child submenu page under a Network Admin top-level hub with WP 7.2 route compatibility (KIT-07).
		 *
		 * Automatically attaches canonical/legacy redirect hooks (including `wp_admin_page_not_found`).
		 *
		 * @since 0.19.0
		 *
		 * @param array $args {
		 *     Network hub child arguments.
		 *
		 *     @type string   $parent_slug  Parent network top-level menu slug (e.g. 'wpmultisite-core').
		 *     @type string   $slug         Child page slug.
		 *     @type string   $label        Menu label.
		 *     @type string   $title        Page title. Defaults to $label.
		 *     @type string   $capability   Required capability. Default 'manage_network_options'.
		 *     @type callable $render       Render callback.
		 *     @type string[] $legacy_slugs Optional legacy page slugs to redirect to $slug.
		 * }
		 * @return string|false Hook suffix.
		 */
		public static function register_network_hub_child( array $args ) {
			$parent = isset( $args['parent_slug'] ) && is_scalar( $args['parent_slug'] ) ? sanitize_key( (string) $args['parent_slug'] ) : '';
			$slug   = isset( $args['slug'] ) && is_scalar( $args['slug'] ) ? sanitize_key( (string) $args['slug'] ) : '';
			if ( '' === $parent || '' === $slug ) {
				return false;
			}
			$label = isset( $args['label'] ) && is_scalar( $args['label'] ) ? (string) $args['label'] : $slug;
			$title = isset( $args['title'] ) && is_scalar( $args['title'] ) ? (string) $args['title'] : $label;
			$cap   = isset( $args['capability'] ) && is_scalar( $args['capability'] ) && '' !== trim( (string) $args['capability'] )
				? (string) $args['capability']
				: 'manage_network_options';
			$cb    = isset( $args['render'] ) ? $args['render'] : '__return_null';

			self::$pages[ $slug ]             = true;
			self::$network_pages[ $slug ]     = true;
			self::$network_top_pages[ $slug ] = $cap;
			self::$top_pages[ $slug ]         = $cap;
			if ( ! empty( $args['legacy_slugs'] ) && is_array( $args['legacy_slugs'] ) ) {
				foreach ( $args['legacy_slugs'] as $old ) {
					$old_key = is_scalar( $old ) ? sanitize_key( (string) $old ) : '';
					if ( '' !== $old_key && $old_key !== $slug ) {
						self::$legacy_aliases[ $old_key ] = $slug;
					}
				}
			}
			self::ensure_redirect_hooks();
			$hook = function_exists( 'add_submenu_page' )
				? add_submenu_page( $parent, $title, $label, $cap, $slug, $cb )
				: false;
			if ( is_string( $hook ) && '' !== $hook ) {
				self::$hooks[ $hook ] = true;
			}
			return $hook;
		}

		/**
		 * Reset static state between unit tests.
		 *
		 * @internal
		 */
		public static function reset_for_tests() {
			self::$pages             = array();
			self::$top_pages         = array();
			self::$network_pages     = array();
			self::$network_top_pages = array();
			self::$legacy_aliases    = array();
			self::$hooks             = array();
			self::$redirect_hooked   = false;
		}

		/**
		 * Attach canonical redirect listeners once.
		 */
		private static function ensure_redirect_hooks() {
			if ( self::$redirect_hooked || ! function_exists( 'add_action' ) ) {
				return;
			}
			self::$redirect_hooked = true;
			add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_canonical' ), 1 );
			add_action( 'admin_page_access_denied', array( __CLASS__, 'maybe_redirect_canonical' ), 1 );
			add_action( 'wp_admin_page_not_found', array( __CLASS__, 'maybe_redirect_canonical' ), 1 );
		}
	}
}
