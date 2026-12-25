<?php
/**
 * Local brand SVG icon registry and safe renderer for WPCY.COM admin surfaces.
 *
 * Loads bundled static SVG assets from `assets/icons/brand/` (synced from
 * `motu-wenpai-ecosystem`) with zero external hotlinks and per-request caching.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves and renders bundled WenPai ecosystem brand SVG icons.
 */
final class BrandIcons {

	/**
	 * WordPress 7.2+ icon collection slug shared by WenPai ecosystem plugins.
	 *
	 * @var string
	 */
	public const WP_ICON_COLLECTION = 'wenpai';

	/**
	 * WordPress 7.2+ namespaced admin sidebar icon name for WPCY.COM.
	 *
	 * @var string
	 */
	public const WP_MENU_ICON_NAME = 'wenpai/wpcy';

	/**
	 * Canonical brand keys supported by bundled local assets.
	 *
	 * @var list<string>
	 */
	private const BRANDS = array(
		'wpcy',
		'wapuu',
		'cravatar',
		'windfonts',
		'admincdn',
		'yudi',
		'cyberforums',
		'feimail',
		'wpmind',
		'bisheng',
		'wpmultisite',
		'wpbee',
		'modiqi',
		'wptea',
		'wpbridge',
		'wenpai',
		'feibisi',
		'weixiaoduo',
		'motucloud',
		'xunlu',
		'wpcc',
		'feicode',
	);

	/**
	 * Allowed local SVG asset variants.
	 *
	 * @var list<string>
	 */
	private const VARIANTS = array(
		'mark',
		'rounded',
		'outline',
		'menu',
		'menu-wp72',
	);

	/**
	 * Brands that use the steady `rounded` badge variant at 20–24px inside plugin cards/rows/grids.
	 *
	 * Brands with strong self-contained silhouettes (`wpcy`, `wpmind`, `bisheng`,
	 * `wpbee`, `wapuu`) default to `mark`.
	 *
	 * @var list<string>
	 */
	private const ROUNDED_UI_BRANDS = array(
		'wpbridge',
		'windfonts',
		'motucloud',
		'cravatar',
		'modiqi',
		'weixiaoduo',
		'xunlu',
		'wpcc',
		'feicode',
	);

	/**
	 * Map service ids and companion plugin slugs to canonical brand keys.
	 *
	 * @var array<string, string>
	 */
	private const ALIASES = array(
		'wpcy'                   => 'wpcy',
		'wp-china-yes'           => 'wpcy',
		'wapuu'                  => 'wapuu',
		'wpbridge'               => 'wpbridge',
		'wporg'                  => 'wpbridge',
		'cravatar'               => 'cravatar',
		'wpavatar'               => 'cravatar',
		'windfonts'              => 'windfonts',
		'wpfonts'                => 'windfonts',
		'admincdn'               => 'admincdn',
		'wpstatic'               => 'admincdn',
		'yudi'                   => 'yudi',
		'cyberforums'            => 'cyberforums',
		'cyberforums-connect'    => 'cyberforums',
		'feimail'                => 'feimail',
		'feimail-smtp'           => 'feimail',
		'wpmind'                 => 'wpmind',
		'ai'                     => 'wpmind',
		'bisheng'                => 'bisheng',
		'wpmultisite'            => 'wpmultisite',
		'wp-multisite-dashboard' => 'wpmultisite',
		'wpbee'                  => 'wpbee',
		'modiqi'                 => 'modiqi',
		'modiqi-seo'             => 'modiqi',
		'wptea'                  => 'wptea',
		'wenpai'                 => 'wenpai',
		'feibisi'                => 'feibisi',
		'weixiaoduo'             => 'weixiaoduo',
		'wxd'                    => 'weixiaoduo',
		'motucloud'              => 'motucloud',
		'motuicons'              => 'motucloud',
		'wpphoto'                => 'motucloud',
		'xunlu'                  => 'xunlu',
		'sharecms'               => 'xunlu',
		'xunlu-geo'              => 'xunlu',
		'wpcc'                   => 'wpcc',
		'wp-chinese-converter'   => 'wpcc',
		'feicode'                => 'feicode',
	);

	/**
	 * Optional fallback brand key when a dedicated asset is not yet bundled.
	 *
	 * @var array<string, string>
	 */
	private const FALLBACKS = array(
		'wpbridge' => 'wapuu',
	);

	/**
	 * Per-request raw SVG file cache keyed by `<brand>-<variant>`.
	 *
	 * @var array<string, string>
	 */
	private static array $cache = array();

	/**
	 * Optional per-request UI icon style override (`brand` or `font`).
	 *
	 * @var string|null
	 */
	private static ?string $icon_style = null;

	/**
	 * Resolve a brand key, service id, or companion plugin slug to a canonical brand key.
	 *
	 * @param string $key Brand key, service id, or plugin slug.
	 * @return string Canonical brand key or empty string when no brand icon is mapped.
	 */
	public static function resolve( string $key ): string {
		$normalized = strtolower( trim( $key ) );
		if ( '' === $normalized ) {
			return '';
		}
		return self::ALIASES[ $normalized ] ?? '';
	}

	/**
	 * Return the preferred in-page UI variant (`rounded` or `mark`) for a brand key/slug.
	 *
	 * @param string $key Brand key, service id, or plugin slug.
	 * @return string `'rounded'` or `'mark'`.
	 */
	public static function preferred_variant( string $key ): string {
		$brand = self::resolve( $key );
		if ( '' !== $brand && in_array( $brand, self::ROUNDED_UI_BRANDS, true ) ) {
			return 'rounded';
		}
		return 'mark';
	}

	/**
	 * Render an inline SVG using each brand's preferred in-page UI variant (`rounded` vs `mark`).
	 *
	 * @param string $key       Brand key, service id, or plugin slug.
	 * @param string $css_class CSS class list attached to the root `<svg>` element.
	 * @return string Sanitized inline SVG markup, or empty string if unavailable.
	 */
	/**
	 * Set the active UI icon style (`brand` or `font`) for the current admin render pass.
	 *
	 * @param string $style `'brand'` or `'font'`.
	 */
	public static function set_icon_style( string $style ): void {
		self::$icon_style = 'font' === strtolower( trim( $style ) ) ? 'font' : 'brand';
	}

	/**
	 * Resolve the active UI icon style (`brand` or `font`), reading WhiteLabel state lazily when unset.
	 *
	 * @return string `'brand'` or `'font'`.
	 */
	public static function effective_icon_style(): string {
		if ( null !== self::$icon_style ) {
			return self::$icon_style;
		}
		if ( function_exists( 'get_option' ) ) {
			$stored = get_option( 'wpcy_settings', array() );
			if ( is_array( $stored ) ) {
				$wl = \WenPai\ChinaYes\Admin\WhiteLabel::resolve( $stored );
				return $wl['icon_style'];
			}
		}
		return 'brand';
	}

	/**
	 * Render an inline SVG using each brand's preferred in-page UI variant (`rounded` vs `mark`).
	 *
	 * Returns empty string when white-label icon style is set to `font`.
	 *
	 * @param string $key       Brand key, service id, or plugin slug.
	 * @param string $css_class CSS class list attached to the root `<svg>` element.
	 * @return string Sanitized inline SVG markup, or empty string if unavailable.
	 */
	public static function ui_svg( string $key, string $css_class = 'wpcy-brand-svg' ): string {
		if ( 'font' === self::effective_icon_style() ) {
			return '';
		}
		return self::svg( $key, self::preferred_variant( $key ), $css_class );
	}

	/**
	 * Check whether a bundled local SVG exists for the given key and variant.
	 *
	 * @param string $key     Brand key, service id, or plugin slug.
	 * @param string $variant Variant (`mark`, `rounded`, `outline`, or `menu`).
	 * @return bool
	 */
	public static function has( string $key, string $variant = 'mark' ): bool {
		return '' !== self::load_raw( $key, $variant );
	}

	/**
	 * Render an inline SVG string for use in kit `mark_html` / `icon_html` slots.
	 *
	 * @param string $key       Brand key, service id, or plugin slug.
	 * @param string $variant   Variant (`mark`, `rounded`, `outline`, or `menu`).
	 * @param string $css_class CSS class list attached to the root `<svg>` element.
	 * @return string Sanitized inline SVG markup, or empty string if unavailable.
	 */
	public static function svg( string $key, string $variant = 'mark', string $css_class = 'wpcy-brand-svg' ): string {
		$raw = self::load_raw( $key, $variant );
		if ( '' === $raw ) {
			return '';
		}

		$svg = self::clean_svg( $raw );
		if ( '' === $svg ) {
			return '';
		}

		$safe_class = self::escape_attr( trim( $css_class ) );
		$inject     = ( '' !== $safe_class ? ' class="' . $safe_class . '"' : '' )
			. ' aria-hidden="true" focusable="false"';
		$svg        = (string) preg_replace( '/<svg\b/', '<svg' . $inject, $svg, 1 );

		if ( class_exists( '\Wenpai_Admin_UI', false ) && function_exists( 'wp_kses' ) ) {
			return (string) \Wenpai_Admin_UI::kses( $svg, 'svg' );
		}

		return $svg;
	}

	/**
	 * WordPress `init` hook wrapper for registering the native WP 7.2+ sidebar icon.
	 *
	 * @return void
	 */
	public static function register_wp_menu_icon_hook(): void {
		self::register_wp_menu_icon();
	}

	/**
	 * Register the native WordPress 7.2+ `wenpai/wpcy` admin sidebar icon via `WP_Icons_Registry`.
	 *
	 * Requires WordPress 7.2+ (`wp_is_valid_icon_name()` and namespaced menu icons in `menu-header.php`).
	 * Safe to call repeatedly across `init` and `admin_menu`; returns `false` on WP < 7.2.
	 *
	 * @return bool True when `wenpai/wpcy` is registered and ready for `Wenpai_Admin_Menu::register()`.
	 */
	public static function register_wp_menu_icon(): bool {
		if (
			! function_exists( 'wp_is_valid_icon_name' )
			|| ! function_exists( 'wp_register_icon_collection' )
			|| ! function_exists( 'wp_register_icon' )
			|| ! function_exists( 'wp_get_icon' )
		) {
			return false;
		}

		if ( self::is_wp_menu_icon_registered() ) {
			return true;
		}

		if ( ! self::is_wp72_registry_item_registered( '\\WP_Icon_Collections_Registry', self::WP_ICON_COLLECTION ) ) {
			self::call_wp72_function(
				'wp_register_icon_collection',
				array(
					self::WP_ICON_COLLECTION,
					array(
						'label'  => 'WenPai',
						'public' => false,
					),
				)
			);
		}

		$raw = self::load_raw( 'wpcy', 'menu-wp72' );
		$svg = '' !== $raw ? self::clean_svg( $raw ) : '';
		if ( '' === $svg ) {
			return false;
		}

		$registered = (bool) self::call_wp72_function(
			'wp_register_icon',
			array(
				self::WP_MENU_ICON_NAME,
				array(
					'label'   => 'WPCY.COM',
					'content' => $svg,
				),
			)
		);

		return $registered;
	}

	/**
	 * Check whether the native WordPress 7.2+ `wenpai/wpcy` sidebar icon is currently registered.
	 *
	 * @return bool
	 */
	public static function is_wp_menu_icon_registered(): bool {
		if ( ! function_exists( 'wp_is_valid_icon_name' ) || ! function_exists( 'wp_get_icon' ) ) {
			return false;
		}

		if ( self::is_wp72_registry_item_registered( '\\WP_Icons_Registry', self::WP_MENU_ICON_NAME ) ) {
			return true;
		}

		$markup = self::call_wp72_function( 'wp_get_icon', array( self::WP_MENU_ICON_NAME ) );
		return is_string( $markup ) && '' !== $markup;
	}

	/**
	 * Resolve the WordPress admin sidebar menu icon argument for `Wenpai_Admin_Menu::register()`.
	 *
	 * Returns `wenpai/wpcy` on WordPress 7.2+ (rendered natively as `.wp-menu-image.svg-icon > svg`),
	 * and falls back directly to the monochrome white data-URI SVG on WordPress < 7.2.
	 *
	 * @return string Namespaced icon name or base64 SVG data URI.
	 */
	public static function wp_menu_icon(): string {
		if ( self::register_wp_menu_icon() && self::is_wp_menu_icon_registered() ) {
			return self::WP_MENU_ICON_NAME;
		}

		return self::menu_icon_data_uri( 'wpcy' );
	}

	/**
	 * Invoke a WordPress 7.2+ global Icons API function dynamically when available at runtime.
	 *
	 * @param string            $func Global function name.
	 * @param array<int, mixed> $args Positional arguments.
	 * @return mixed
	 */
	private static function call_wp72_function( string $func, array $args = array() ) {
		if ( ! is_callable( $func ) ) {
			return null;
		}
		return call_user_func_array( $func, $args );
	}

	/**
	 * Check whether a WordPress 7.2+ icon registry singleton already contains the given key.
	 *
	 * @param string $class_name Fully-qualified registry class name.
	 * @param string $key        Collection slug or namespaced icon name.
	 * @return bool
	 */
	private static function is_wp72_registry_item_registered( string $class_name, string $key ): bool {
		$getter = array( $class_name, 'get_instance' );
		if ( ! class_exists( $class_name ) || ! is_callable( $getter ) ) {
			return false;
		}
		$registry = call_user_func( $getter );
		if ( ! is_object( $registry ) ) {
			return false;
		}
		$checker = array( $registry, 'is_registered' );
		return is_callable( $checker ) && (bool) call_user_func( $checker, $key );
	}

	/**
	 * Build a monochrome white `data:image/svg+xml;base64,...` URI for WP admin sidebar menu.
	 *
	 * WordPress `svg-painter.js` replaces every `fill="..."` attribute (including `fill="none"`)
	 * with the active admin color scheme and ignores `stroke` attributes. We prefer a dedicated
	 * bold `fill="white" fill-rule="evenodd"` hollow outline (`*-menu.svg` or a `fill-only`
	 * `*-outline.svg` without `fill="none"`), matching WP 7.2 sidebar icon stroke weight.
	 *
	 * @param string $brand Canonical brand key (default `wpcy`).
	 * @return string Data URI string, or empty string if unavailable.
	 */
	public static function menu_icon_data_uri( string $brand = 'wpcy' ): string {
		$menu_raw = self::load_raw( $brand, 'menu' );
		if ( '' !== $menu_raw ) {
			$svg = self::normalize_wp_menu_svg( $menu_raw );
			if ( '' !== $svg ) {
				return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI, not obfuscation.
			}
		}

		$outline_raw = self::load_raw( $brand, 'outline' );
		if ( '' !== $outline_raw && false === stripos( $outline_raw, 'fill="none"' ) ) {
			$svg = self::normalize_wp_menu_svg( $outline_raw );
			if ( '' !== $svg ) {
				return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI, not obfuscation.
			}
		}

		return '';
	}

	/**
	 * Resolve a local bundled rounded brand SVG URL for the native WordPress `文派` plugin install tab.
	 *
	 * Falls back to `wenpai-rounded.svg` when the slug has no dedicated bundled icon.
	 *
	 * @param string $slug Plugin slug or brand alias.
	 * @return string Public plugin asset URL, or empty string outside WordPress runtime.
	 */
	public static function install_tab_icon_url( string $slug ): string {
		if ( ! function_exists( 'plugins_url' ) || ! defined( 'CHINA_YES_PLUGIN_FILE' ) ) {
			return '';
		}

		$brand = self::resolve( $slug );
		if ( '' === $brand || ! in_array( $brand, self::BRANDS, true ) ) {
			$brand = 'wenpai';
		}

		$dir      = dirname( __DIR__, 3 ) . '/assets/icons/brand/';
		$filename = $brand . '-rounded.svg';
		if ( ! is_readable( $dir . $filename ) ) {
			$filename = 'wenpai-rounded.svg';
		}

		return plugins_url( 'assets/icons/brand/' . $filename, CHINA_YES_PLUGIN_FILE );
	}

	/**
	 * Return all canonical brand keys registered in this module.
	 *
	 * @return list<string>
	 */
	public static function brands(): array {
		return self::BRANDS;
	}

	/**
	 * Clear the per-request SVG cache (primarily for unit tests).
	 */
	public static function clear_cache(): void {
		self::$cache      = array();
		self::$icon_style = null;
	}

	/**
	 * Normalize a filled-outline SVG for WordPress `svg-painter.js` (`currentColor` -> `white`).
	 *
	 * @param string $raw Raw SVG file contents.
	 * @return string
	 */
	private static function normalize_wp_menu_svg( string $raw ): string {
		$svg = self::clean_svg( $raw );
		if ( '' === $svg ) {
			return '';
		}
		$svg = (string) preg_replace( '/\bcurrentColor\b/i', 'white', $svg );
		if ( false === stripos( $svg, 'fill=' ) ) {
			$svg = (string) preg_replace( '/<svg\b/', '<svg fill="white"', $svg, 1 );
		}
		return $svg;
	}

	/**
	 * Read raw SVG file bytes from `assets/icons/brand/` with strict path containment.
	 *
	 * @param string $key     Brand key, service id, or plugin slug.
	 * @param string $variant Asset variant.
	 * @return string
	 */
	private static function load_raw( string $key, string $variant ): string {
		$brand = self::resolve( $key );
		if ( '' === $brand || ! in_array( $brand, self::BRANDS, true ) ) {
			return '';
		}
		if ( ! in_array( $variant, self::VARIANTS, true ) ) {
			return '';
		}

		$bytes = self::read_bundled_file( $brand, $variant );
		if ( '' !== $bytes ) {
			return $bytes;
		}

		if ( isset( self::FALLBACKS[ $brand ] ) ) {
			return self::read_bundled_file( self::FALLBACKS[ $brand ], $variant );
		}

		return '';
	}

	/**
	 * Read a single bundled SVG asset from disk with per-request caching.
	 *
	 * @param string $brand   Canonical brand key.
	 * @param string $variant Asset variant.
	 * @return string
	 */
	private static function read_bundled_file( string $brand, string $variant ): string {
		$cache_key = $brand . '-' . $variant;
		if ( array_key_exists( $cache_key, self::$cache ) ) {
			return self::$cache[ $cache_key ];
		}

		$dir  = dirname( __DIR__, 3 ) . '/assets/icons/brand/';
		$path = $dir . $cache_key . '.svg';
		if ( ! is_readable( $path ) ) {
			self::$cache[ $cache_key ] = '';
			return '';
		}

		$bytes                     = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled static SVG asset.
		self::$cache[ $cache_key ] = is_string( $bytes ) ? $bytes : '';
		return self::$cache[ $cache_key ];
	}

	/**
	 * Strip XML prologue and HTML comments and verify root `<svg` tag.
	 *
	 * @param string $raw Raw SVG file contents.
	 * @return string
	 */
	private static function clean_svg( string $raw ): string {
		$svg = (string) preg_replace( '/<\?xml[^>]*\?>\s*/i', '', $raw );
		$svg = (string) preg_replace( '/<!--.*?-->/s', '', $svg );
		$svg = trim( $svg );
		if ( 0 !== strpos( $svg, '<svg' ) ) {
			return '';
		}
		return $svg;
	}

	/**
	 * Escape an HTML attribute value cleanly in both WordPress and standalone test contexts.
	 *
	 * @param string $value Raw attribute value.
	 * @return string
	 */
	private static function escape_attr( string $value ): string {
		if ( function_exists( 'esc_attr' ) ) {
			return (string) esc_attr( $value );
		}
		return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}
}
