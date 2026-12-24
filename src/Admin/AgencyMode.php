<?php
/**
 * White-label Agency Mode: hide WPCY sidebar menu and gate admin access behind a secret entry URL.
 *
 * Supports `wp-config.php` constants `WPCY_AGENCY_MODE`, `WPCY_AGENCY_KEY`, and emergency
 * lockout bypass `WPCY_AGENCY_UNLOCK`.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin;

use WenPai\ChinaYes\Admin\Views\KitUi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages agency-mode stealth menu hiding, constant-time access key verification, and 12h sessions.
 */
final class AgencyMode {

	/**
	 * Query string parameter carrying the secret entry key.
	 *
	 * @var string
	 */
	public const QUERY_PARAM = 'wpcy_access';

	/**
	 * Session transient TTL in seconds (12 hours).
	 *
	 * @var int
	 */
	public const SESSION_TTL = 43200;

	/**
	 * Transient prefix for per-user agency unlock sessions.
	 *
	 * @var string
	 */
	private const TRANSIENT_PREFIX = 'wpcy_agency_sess_';

	/**
	 * URL-safe alphabet for generated agency access keys.
	 *
	 * @var string
	 */
	private const KEY_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_-';

	/**
	 * Whether emergency lockout recovery (`WPCY_AGENCY_UNLOCK`) is active in `wp-config.php`.
	 *
	 * @return bool
	 */
	public static function is_emergency_unlocked(): bool {
		return defined( 'WPCY_AGENCY_UNLOCK' ) && (bool) constant( 'WPCY_AGENCY_UNLOCK' );
	}

	/**
	 * Validate that an agency key is 16–64 URL-safe `[A-Za-z0-9_-]` characters.
	 *
	 * @param string $key Candidate key.
	 * @return bool
	 */
	public static function is_valid_key( string $key ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $key );
	}

	/**
	 * Generate a cryptographically secure URL-safe access key (16–24 characters).
	 *
	 * @param int $length Desired length (clamped to 16..24, default 20).
	 * @return string
	 */
	public static function generate_key( int $length = 20 ): string {
		$length   = max( 16, min( 24, $length ) );
		$alphabet = self::KEY_ALPHABET;
		$max_idx  = strlen( $alphabet ) - 1;
		$key      = '';

		for ( $i = 0; $i < $length; ++$i ) {
			$key .= $alphabet[ random_int( 0, $max_idx ) ];
		}

		return $key;
	}

	/**
	 * Whether Agency Mode enforcement is currently active for the given settings snapshot.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return bool
	 */
	public static function is_active( array $settings ): bool {
		if ( self::is_emergency_unlocked() ) {
			return false;
		}
		$wl = WhiteLabel::resolve( $settings );
		return $wl['enabled'] && $wl['agency_mode'] && self::is_valid_key( $wl['agency_key'] );
	}

	/**
	 * Build the per-user transient key storing the active agency session hash.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string
	 */
	public static function session_transient_key( int $user_id ): string {
		return self::TRANSIENT_PREFIX . $user_id;
	}

	/**
	 * Grant a 12-hour agency unlock session transient for the given administrator.
	 *
	 * @param string $agency_key Active agency access key.
	 * @param int    $user_id    WordPress user ID (defaults to current user).
	 * @return bool
	 */
	public static function grant_session( string $agency_key, int $user_id = 0 ): bool {
		if ( ! self::is_valid_key( $agency_key ) || ! function_exists( 'set_transient' ) ) {
			return false;
		}
		$uid = $user_id > 0 ? $user_id : ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
		if ( $uid <= 0 ) {
			return false;
		}
		return (bool) set_transient( self::session_transient_key( $uid ), hash( 'sha256', $agency_key ), self::SESSION_TTL );
	}

	/**
	 * Check whether the current (or specified) administrator holds a valid agency session.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param int                  $user_id  Optional user ID (defaults to current user).
	 * @return bool
	 */
	public static function has_valid_session( array $settings, int $user_id = 0 ): bool {
		if ( ! self::is_active( $settings ) ) {
			return true;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( ! function_exists( 'get_transient' ) ) {
			return false;
		}
		$uid = $user_id > 0 ? $user_id : ( function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0 );
		if ( $uid <= 0 ) {
			return false;
		}
		$stored = get_transient( self::session_transient_key( $uid ) );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return false;
		}
		$wl       = WhiteLabel::resolve( $settings );
		$expected = hash( 'sha256', $wl['agency_key'] );
		return hash_equals( $expected, $stored );
	}

	/**
	 * Verify a `?wpcy_access=<key>` parameter in constant time and issue a 12-hour session.
	 *
	 * @param array<string, mixed> $settings     Settings snapshot.
	 * @param string               $provided_key Raw key from query string.
	 * @param int                  $user_id      Optional user ID (defaults to current user).
	 * @return bool True when key matched and session was written.
	 */
	public static function try_unlock_from_request( array $settings, string $provided_key, int $user_id = 0 ): bool {
		if ( ! self::is_active( $settings ) ) {
			return false;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$provided = trim( $provided_key );
		if ( '' === $provided ) {
			return false;
		}
		$wl = WhiteLabel::resolve( $settings );
		if ( ! hash_equals( $wl['agency_key'], $provided ) ) {
			return false;
		}
		return self::grant_session( $wl['agency_key'], $user_id );
	}

	/**
	 * Whether the WPCY sidebar menu and direct admin pages should be hidden for the current user.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param int                  $user_id  Optional user ID (defaults to current user).
	 * @return bool
	 */
	public static function should_hide_menu( array $settings, int $user_id = 0 ): bool {
		return self::is_active( $settings ) && ! self::has_valid_session( $settings, $user_id );
	}

	/**
	 * Build the full administrator secret entry URL carrying `wpcy_access=<key>`.
	 *
	 * @param string $agency_key Active agency key.
	 * @return string
	 */
	public static function entry_url( string $agency_key ): string {
		return KitUi::page_url( 'wpcy', false, array( self::QUERY_PARAM => $agency_key ) );
	}

	/**
	 * Build the clean redirect URL with `wpcy_access` stripped from the query string.
	 *
	 * @param string $page Target WPCY page slug.
	 * @return string
	 */
	public static function clean_redirect_url( string $page = 'wpcy' ): string {
		$slug = function_exists( 'sanitize_key' ) ? sanitize_key( $page ) : preg_replace( '/[^a-z0-9_-]/', '', strtolower( $page ) );
		$safe = is_string( $slug ) && '' !== $slug ? $slug : 'wpcy';
		return KitUi::page_url( $safe );
	}
}
