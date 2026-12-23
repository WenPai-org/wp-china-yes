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
		'motucloud',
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
	);

	/**
	 * Brands that use the steady `rounded` badge variant at 20–24px inside plugin cards/rows/grids.
	 *
	 * Brands with strong self-contained silhouettes (`wpcy`, `wpbridge`, `wpmind`, `bisheng`,
	 * `wpbee`, `wapuu`) default to `mark`.
	 *
	 * @var list<string>
	 */
	private const ROUNDED_UI_BRANDS = array(
		'windfonts',
		'motucloud',
		'cravatar',
	);

	/**
	 * Map service ids and companion plugin slugs to canonical brand keys.
	 *
	 * @var array<string, string>
	 */
	private const ALIASES = array(
		'wpcy'                => 'wpcy',
		'wp-china-yes'        => 'wpcy',
		'wapuu'               => 'wapuu',
		'wpbridge'            => 'wpbridge',
		'wporg'               => 'wpbridge',
		'cravatar'            => 'cravatar',
		'wpavatar'            => 'cravatar',
		'windfonts'           => 'windfonts',
		'wpfonts'             => 'windfonts',
		'admincdn'            => 'admincdn',
		'wpstatic'            => 'admincdn',
		'yudi'                => 'yudi',
		'cyberforums'         => 'cyberforums',
		'cyberforums-connect' => 'cyberforums',
		'feimail'             => 'feimail',
		'feimail-smtp'        => 'feimail',
		'wpmind'              => 'wpmind',
		'ai'                  => 'wpmind',
		'bisheng'             => 'bisheng',
		'wpmultisite'         => 'wpmultisite',
		'wpbee'               => 'wpbee',
		'modiqi'              => 'modiqi',
		'modiqi-seo'          => 'modiqi',
		'wptea'               => 'wptea',
		'wenpai'              => 'wenpai',
		'feibisi'             => 'feibisi',
		'motucloud'           => 'motucloud',
		'motuicons'           => 'motucloud',
		'wpphoto'             => 'motucloud',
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
	public static function ui_svg( string $key, string $css_class = 'wpcy-brand-svg' ): string {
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

		$evenodd = self::build_evenodd_menu_svg( $brand );
		if ( '' !== $evenodd ) {
			return 'data:image/svg+xml;base64,' . base64_encode( $evenodd ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI, not obfuscation.
		}

		return '';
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
		self::$cache = array();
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
	 * Merge a two-path outer+cavity mark (such as `wpcy-mark.svg`) into a WP-safe evenodd outline.
	 *
	 * @param string $brand Canonical brand key.
	 * @return string SVG string or empty string when not applicable.
	 */
	private static function build_evenodd_menu_svg( string $brand ): string {
		if ( 'wpcy' !== self::resolve( $brand ) ) {
			return '';
		}

		$raw = self::load_raw( 'wpcy', 'mark' );
		if ( '' === $raw ) {
			return '';
		}

		$svg = self::clean_svg( $raw );
		if ( '' === $svg ) {
			return '';
		}

		if ( 1 !== preg_match( '/<g\b[^>]*\btransform="([^"]+)"[^>]*>/', $svg, $g_match ) ) {
			return '';
		}
		if ( ! preg_match_all( '/<path\b[^>]*\bd="([^"]+)"[^>]*>/', $svg, $p_matches ) || count( $p_matches[1] ) < 2 ) {
			return '';
		}

		$transform = self::escape_attr( $g_match[1] );
		$combined  = self::escape_attr( trim( $p_matches[1][0] ) . ' ' . trim( $p_matches[1][1] ) );

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64" width="64" height="64">'
			. '<g transform="' . $transform . '">'
			. '<path d="' . $combined . '" fill="white" fill-rule="evenodd"/>'
			. '</g></svg>';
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
