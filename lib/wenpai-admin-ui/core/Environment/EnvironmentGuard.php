<?php
/**
 * Read-only runtime environment, safe-mode, and site-URL drift guard.
 *
 * Zero runtime overhead when unused (lazy-loaded on demand via core/load.php).
 *
 * @package WenPai\PluginCore\Environment
 * @since   0.3.0
 */

namespace WenPai\PluginCore\Environment;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Static read-only guard for safe mode, offline mode, per-plugin kill switches,
 * non-production detection, and site URL migration detection.
 */
final class EnvironmentGuard {

	/**
	 * Non-production WordPress environment types.
	 *
	 * @var array<int, string>
	 */
	private const NON_PROD_TYPES = array( 'local', 'development', 'staging' );

	/**
	 * Determine whether global WenPai safe mode is enabled.
	 *
	 * Checks `WENPAI_SAFE_MODE` (constant or environment variable) and passes the
	 * result through the `wenpai_core_safe_mode` filter.
	 *
	 * @return bool
	 */
	public static function is_safe_mode(): bool {
		$enabled = self::read_bool_flag( 'WENPAI_SAFE_MODE' );
		if ( function_exists( 'apply_filters' ) ) {
			$enabled = (bool) apply_filters( 'wenpai_core_safe_mode', $enabled );
		}
		return $enabled;
	}

	/**
	 * Determine whether a specific WenPai plugin is disabled via `WENPAI_DISABLE_<UPPER_SLUG>`.
	 *
	 * @param string $slug Plugin slug (e.g. 'wpsss', 'wp-china-yes', 'wpmind').
	 * @return bool
	 */
	public static function is_plugin_disabled( string $slug ): bool {
		$normalized = strtoupper( (string) preg_replace( '/[^a-zA-Z0-9]+/', '_', trim( $slug ) ) );
		$normalized = trim( $normalized, '_' );
		if ( '' === $normalized ) {
			return false;
		}
		return self::read_bool_flag( 'WENPAI_DISABLE_' . $normalized );
	}

	/**
	 * Determine whether global offline mode is active via `WENPAI_OFFLINE_MODE`.
	 *
	 * @return bool
	 */
	public static function is_offline_mode(): bool {
		return self::read_bool_flag( 'WENPAI_OFFLINE_MODE' );
	}

	/**
	 * Resolve normalized WordPress environment type (defaults to 'production').
	 *
	 * @return string
	 */
	public static function environment_type(): string {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			$type = strtolower( trim( (string) wp_get_environment_type() ) );
			if ( '' !== $type ) {
				return $type;
			}
		}
		return 'production';
	}

	/**
	 * Whether the current WordPress environment is non-production (`local`, `development`, or `staging`).
	 *
	 * @return bool
	 */
	public static function is_non_production(): bool {
		return in_array( self::environment_type(), self::NON_PROD_TYPES, true );
	}

	/**
	 * Compute canonical SHA-256 hash for a site URL (lowercased, trailing slash stripped).
	 *
	 * @param string|null $url Optional URL override; falls back to home_url() / site_url().
	 * @return string Empty string when URL cannot be resolved.
	 */
	public static function hash_site_url( ?string $url = null ): string {
		$normalized = self::normalize_url( self::resolve_site_url( $url ) );
		return '' !== $normalized ? hash( 'sha256', $normalized ) : '';
	}

	/**
	 * Detect whether the current site URL differs from a previously stored SHA-256 URL hash.
	 *
	 * Returns false when `$stored_hash` is empty or the current URL cannot be determined.
	 *
	 * @param string      $stored_hash Previously stored SHA-256 hex digest of site URL.
	 * @param string|null $current_url Optional current URL override for testing or custom contexts.
	 * @return bool True when a URL change is detected.
	 */
	public static function detect_site_url_change( string $stored_hash, ?string $current_url = null ): bool {
		$expected = strtolower( trim( $stored_hash ) );
		if ( '' === $expected ) {
			return false;
		}
		$raw        = trim( self::resolve_site_url( $current_url ) );
		$normalized = self::normalize_url( $raw );
		if ( '' === $normalized ) {
			return false;
		}
		if ( hash_equals( hash( 'sha256', $normalized ), $expected ) ) {
			return false;
		}
		$raw_lower = strtolower( $raw );
		if ( $raw_lower !== $normalized && hash_equals( hash( 'sha256', $raw_lower ), $expected ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Determine whether outbound mutations / external writes should be blocked.
	 *
	 * Blocks when offline mode, safe mode, per-plugin kill switch, or non-production
	 * environment is active. Offline mode is a hard gate; other conditions may be
	 * filtered via `wenpai_core_block_external_writes`.
	 *
	 * @param string $slug Optional plugin slug to check against `WENPAI_DISABLE_<UPPER_SLUG>`.
	 * @return bool
	 */
	public static function should_block_external_writes( string $slug = '' ): bool {
		if ( self::is_offline_mode() ) {
			return true;
		}
		$blocked = self::is_safe_mode()
			|| ( '' !== $slug && self::is_plugin_disabled( $slug ) )
			|| self::is_non_production();
		if ( function_exists( 'apply_filters' ) ) {
			return (bool) apply_filters( 'wenpai_core_block_external_writes', $blocked, $slug );
		}
		return $blocked;
	}

	/**
	 * Resolve current site URL from explicit override or WordPress helpers.
	 *
	 * @param string|null $url Explicit URL or null.
	 * @return string
	 */
	private static function resolve_site_url( ?string $url ): string {
		if ( null !== $url ) {
			return $url;
		}
		if ( function_exists( 'home_url' ) ) {
			$home = (string) home_url();
			if ( '' !== trim( $home ) ) {
				return $home;
			}
		}
		if ( function_exists( 'site_url' ) ) {
			$site = (string) site_url();
			if ( '' !== trim( $site ) ) {
				return $site;
			}
		}
		if ( function_exists( 'get_option' ) ) {
			$opt = get_option( 'home', '' );
			if ( is_string( $opt ) && '' !== trim( $opt ) ) {
				return $opt;
			}
			$opt = get_option( 'siteurl', '' );
			if ( is_string( $opt ) && '' !== trim( $opt ) ) {
				return $opt;
			}
		}
		return '';
	}

	/**
	 * Normalize a site URL for deterministic comparison.
	 *
	 * @param string $url Raw URL string.
	 * @return string
	 */
	private static function normalize_url( string $url ): string {
		return strtolower( rtrim( trim( $url ), '/' ) );
	}

	/**
	 * Read a boolean flag from a PHP constant (highest priority) or environment variable.
	 *
	 * @param string $name Constant / env var name.
	 * @return bool
	 */
	private static function read_bool_flag( string $name ): bool {
		if ( defined( $name ) ) {
			return self::is_truthy( constant( $name ) );
		}
		$env = getenv( $name );
		return false !== $env && self::is_truthy( $env );
	}

	/**
	 * Evaluate whether a constant or environment value is truthy.
	 *
	 * @param mixed $value Raw flag value.
	 * @return bool
	 */
	private static function is_truthy( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return 0 !== (int) $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return false;
	}
}
