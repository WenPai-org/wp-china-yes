<?php
/**
 * Operating mode resolver (`standard`, `minimal`, `agent`), priority matrix,
 * 30-minute temporary human unlock, and Safe Mode escape hatch.
 *
 * Strict priority order:
 * 1. `wp-config.php` constants (`WPCY_AGENT_LOCK` / `WPCY_UI_MODE`)
 * 2. OEM White-Label (`wl_hide_links` strips official WenPai/Weixiaoduo promos even in `agent` mode)
 * 3. Persisted `admin.ui_mode` option (`standard` | `minimal` | `agent`)
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin;

use WenPai\ChinaYes\Config\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves effective UI operating mode, Agent soft-lock state, and Safe Mode reset links.
 */
final class UiMode {

	public const MODE_STANDARD           = 'standard';
	public const MODE_MINIMAL            = 'minimal';
	public const MODE_AGENT              = 'agent';
	public const MODES                   = array(
		self::MODE_STANDARD,
		self::MODE_MINIMAL,
		self::MODE_AGENT,
	);
	public const UNLOCK_TRANSIENT_PREFIX = 'wpcy_agent_unlock_';
	public const UNLOCK_TTL              = 1800;
	public const SAFE_RESET_ACTION       = 'wpcy_reset_ui_mode';
	public const SAFE_RESET_NONCE_ACTION = 'wpcy_reset_ui_mode_action';

	/**
	 * Resolve complete effective mode state for a settings snapshot.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param int                  $user_id  Optional user ID (defaults to current user).
	 * @return array{
	 *     mode: string,
	 *     stored_mode: string,
	 *     source: string,
	 *     hard_locked: bool,
	 *     constant_locked: bool,
	 *     oem_enabled: bool,
	 *     oem_hide_links: bool,
	 *     temp_unlocked: bool,
	 *     remaining_unlock_minutes: int,
	 *     soft_locked: bool
	 * }
	 */
	public static function resolve( array $settings = array(), int $user_id = 0 ): array {
		$stored_raw  = isset( $settings['admin']['ui_mode'] ) && is_string( $settings['admin']['ui_mode'] )
			? strtolower( trim( $settings['admin']['ui_mode'] ) )
			: self::MODE_STANDARD;
		$stored_mode = self::normalize_mode( $stored_raw );

		$env_override = self::resolve_constant_override();
		$hard_locked  = $env_override['agent_lock'];
		$const_mode   = $env_override['ui_mode'];

		$source          = 'option';
		$mode            = $stored_mode;
		$constant_locked = false;

		if ( $hard_locked ) {
			$mode            = self::MODE_AGENT;
			$source          = 'constant_lock';
			$constant_locked = true;
		} elseif ( '' !== $const_mode ) {
			$mode            = $const_mode;
			$source          = 'constant';
			$constant_locked = true;
		}

		$wl             = WhiteLabel::resolve( $settings );
		$oem_enabled    = ! empty( $wl['enabled'] );
		$oem_hide_links = $oem_enabled && ! empty( $wl['hide_links'] );

		$remaining     = $hard_locked ? 0 : self::remaining_unlock_minutes( $user_id );
		$temp_unlocked = self::MODE_AGENT === $mode && ! $hard_locked && $remaining > 0;
		$soft_locked   = self::MODE_AGENT === $mode && ( $hard_locked || ! $temp_unlocked );

		return array(
			'mode'                     => $mode,
			'stored_mode'              => $stored_mode,
			'source'                   => $source,
			'hard_locked'              => $hard_locked,
			'constant_locked'          => $constant_locked,
			'oem_enabled'              => $oem_enabled,
			'oem_hide_links'           => $oem_hide_links,
			'temp_unlocked'            => $temp_unlocked,
			'remaining_unlock_minutes' => $remaining,
			'soft_locked'              => $soft_locked,
		);
	}

	/**
	 * Effective mode enum (`standard`, `minimal`, or `agent`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function effective_mode( array $settings = array() ): string {
		return self::resolve( $settings )['mode'];
	}

	/**
	 * Whether Minimal Mode is active.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function is_minimal( array $settings = array() ): bool {
		return self::MODE_MINIMAL === self::effective_mode( $settings );
	}

	/**
	 * Whether Agent Mode is active.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function is_agent( array $settings = array() ): bool {
		return self::MODE_AGENT === self::effective_mode( $settings );
	}

	/**
	 * Whether `WPCY_AGENT_LOCK` constant hard-locks Agent Mode.
	 */
	public static function is_hard_locked(): bool {
		return self::resolve_constant_override()['agent_lock'];
	}

	/**
	 * Whether any `wp-config.php` constant locks the operating mode.
	 */
	public static function is_constant_locked(): bool {
		$env = self::resolve_constant_override();
		return $env['agent_lock'] || '' !== $env['ui_mode'];
	}

	/**
	 * Whether human configuration controls are currently soft-locked in Agent Mode.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param int                  $user_id  Optional user ID.
	 */
	public static function is_soft_locked( array $settings = array(), int $user_id = 0 ): bool {
		return self::resolve( $settings, $user_id )['soft_locked'];
	}

	/**
	 * Remaining minutes for the current user's 30-minute temporary human unlock.
	 *
	 * @param int $user_id Optional user ID (defaults to current user).
	 */
	public static function remaining_unlock_minutes( int $user_id = 0 ): int {
		if ( self::is_hard_locked() || ! function_exists( 'get_transient' ) ) {
			return 0;
		}
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 ) {
			return 0;
		}
		$stored = get_transient( self::unlock_transient_key( $uid ) );
		if ( ! is_numeric( $stored ) ) {
			return 0;
		}
		$remaining_sec = (int) $stored - time();
		if ( $remaining_sec <= 0 ) {
			return 0;
		}
		return max( 1, (int) ceil( $remaining_sec / 60 ) );
	}

	/**
	 * Grant a 30-minute temporary human unlock unless hard-locked by `WPCY_AGENT_LOCK`.
	 *
	 * @param int $user_id Optional user ID (defaults to current user).
	 */
	public static function grant_temp_unlock( int $user_id = 0 ): bool {
		if ( self::is_hard_locked() || ! function_exists( 'set_transient' ) ) {
			return false;
		}
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 ) {
			return false;
		}
		return (bool) set_transient( self::unlock_transient_key( $uid ), time() + self::UNLOCK_TTL, self::UNLOCK_TTL );
	}

	/**
	 * Clear the temporary human unlock transient for the given user.
	 *
	 * @param int $user_id Optional user ID (defaults to current user).
	 */
	public static function clear_temp_unlock( int $user_id = 0 ): bool {
		if ( ! function_exists( 'delete_transient' ) ) {
			return false;
		}
		$uid = self::resolve_user_id( $user_id );
		if ( $uid <= 0 ) {
			return false;
		}
		return (bool) delete_transient( self::unlock_transient_key( $uid ) );
	}

	/**
	 * Reset persisted `admin.ui_mode` to `standard` and clear any temporary unlock.
	 *
	 * @param Repository $repository Settings repository.
	 * @param int        $user_id    Optional user ID.
	 */
	public static function reset_to_standard( Repository $repository, int $user_id = 0 ): bool {
		if ( self::is_constant_locked() ) {
			return false;
		}
		$repository->set( 'admin.ui_mode', self::MODE_STANDARD );
		self::clear_temp_unlock( $user_id );
		return true;
	}

	/**
	 * Build the per-user transient key for temporary human unlock.
	 *
	 * @param int $user_id User ID.
	 */
	public static function unlock_transient_key( int $user_id ): string {
		return self::UNLOCK_TRANSIENT_PREFIX . $user_id;
	}

	/**
	 * Required capability for mode changes and Safe Mode reset (network-aware on multisite).
	 */
	public static function required_capability(): string {
		return ( function_exists( 'is_multisite' ) && is_multisite() )
			? 'manage_network_options'
			: 'manage_options';
	}

	/**
	 * Build the native WordPress Plugins list Safe Mode reset link HTML, or empty string if not needed.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function plugin_action_reset_link( array $settings ): string {
		$state = self::resolve( $settings );
		if ( self::MODE_STANDARD === $state['mode'] && self::MODE_STANDARD === $state['stored_mode'] ) {
			return '';
		}
		if ( $state['constant_locked'] ) {
			return '';
		}
		$cap = self::required_capability();
		if ( function_exists( 'current_user_can' ) && ! current_user_can( $cap ) ) {
			return '';
		}
		$base_url = ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'network_admin_url' ) )
			? network_admin_url( 'plugins.php' )
			: ( function_exists( 'admin_url' ) ? admin_url( 'plugins.php' ) : 'plugins.php' );
		$raw_url  = function_exists( 'add_query_arg' )
			? (string) add_query_arg( array( 'action' => self::SAFE_RESET_ACTION ), $base_url )
			: $base_url . '?action=' . self::SAFE_RESET_ACTION;
		$nonce    = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( self::SAFE_RESET_NONCE_ACTION ) : '';
		$url      = function_exists( 'wp_nonce_url' )
			? (string) wp_nonce_url( $raw_url, self::SAFE_RESET_NONCE_ACTION )
			: ( '' !== $nonce ? $raw_url . '&_wpnonce=' . rawurlencode( $nonce ) : $raw_url );

		$label = function_exists( '__' ) ? __( '重置界面模式', 'wp-china-yes' ) : '重置界面模式';
		return '<a href="' . esc_url( $url ) . '" data-wpcy-safe-reset="1">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Process a verified Safe Mode reset request from `plugins.php?action=wpcy_reset_ui_mode`.
	 *
	 * @param Repository           $repository Settings repository.
	 * @param array<string, mixed> $query      Optional query array (defaults to `$_GET`).
	 * @return bool True when reset executed cleanly.
	 */
	public static function handle_safe_mode_reset_request( Repository $repository, ?array $query = null ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified immediately below via wp_verify_nonce().
		$params = null !== $query ? $query : $_GET;
		$action = isset( $params['action'] ) && is_string( $params['action'] ) ? sanitize_key( $params['action'] ) : '';
		if ( self::SAFE_RESET_ACTION !== $action ) {
			return false;
		}
		$cap = self::required_capability();
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( $cap ) ) {
			return false;
		}
		$nonce = isset( $params['_wpnonce'] ) && is_string( $params['_wpnonce'] ) ? trim( $params['_wpnonce'] ) : '';
		if ( '' === $nonce || ! function_exists( 'wp_verify_nonce' ) || false === wp_verify_nonce( $nonce, self::SAFE_RESET_NONCE_ACTION ) ) {
			return false;
		}

		return self::reset_to_standard( $repository );
	}

	/**
	 * Localized display name for a mode enum value.
	 *
	 * @param string $mode Mode slug.
	 */
	public static function mode_label( string $mode ): string {
		switch ( self::normalize_mode( $mode ) ) {
			case self::MODE_MINIMAL:
				return function_exists( '__' ) ? __( '极简模式', 'wp-china-yes' ) : '极简模式';
			case self::MODE_AGENT:
				return function_exists( '__' ) ? __( 'Agent 模式', 'wp-china-yes' ) : 'Agent 模式';
			default:
				return function_exists( '__' ) ? __( '标准模式', 'wp-china-yes' ) : '标准模式';
		}
	}

	/**
	 * Normalize a mode candidate string into one of `standard|minimal|agent`.
	 *
	 * @param string $raw Raw mode value.
	 */
	public static function normalize_mode( string $raw ): string {
		$val = strtolower( trim( $raw ) );
		return in_array( $val, self::MODES, true ) ? $val : self::MODE_STANDARD;
	}

	/**
	 * Whether a candidate mode string is a valid mode enum.
	 *
	 * @param string $raw Candidate mode.
	 */
	public static function is_valid_mode( string $raw ): bool {
		return in_array( strtolower( trim( $raw ) ), self::MODES, true );
	}

	/**
	 * Resolve `WPCY_AGENT_LOCK` and `WPCY_UI_MODE` constants (plus test filter hook).
	 *
	 * @return array{agent_lock: bool, ui_mode: string}
	 */
	private static function resolve_constant_override(): array {
		$agent_lock = defined( 'WPCY_AGENT_LOCK' ) && (bool) constant( 'WPCY_AGENT_LOCK' );
		$ui_mode    = '';
		if ( defined( 'WPCY_UI_MODE' ) && is_string( constant( 'WPCY_UI_MODE' ) ) ) {
			$candidate = strtolower( trim( (string) constant( 'WPCY_UI_MODE' ) ) );
			if ( in_array( $candidate, self::MODES, true ) ) {
				$ui_mode = $candidate;
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters(
				'wpcy_ui_mode_constant_override',
				array(
					'agent_lock' => $agent_lock,
					'ui_mode'    => $ui_mode,
				)
			);
			if ( is_array( $filtered ) ) {
				$agent_lock = ! empty( $filtered['agent_lock'] );
				$cand       = isset( $filtered['ui_mode'] ) && is_string( $filtered['ui_mode'] )
					? strtolower( trim( $filtered['ui_mode'] ) )
					: '';
				$ui_mode    = in_array( $cand, self::MODES, true ) ? $cand : '';
			}
		}

		return array(
			'agent_lock' => $agent_lock,
			'ui_mode'    => $ui_mode,
		);
	}

	/**
	 * Resolve active user ID (defaults to `get_current_user_id()`, fallback 1 in unit stubs).
	 *
	 * @param int $user_id Explicit user ID.
	 */
	private static function resolve_user_id( int $user_id ): int {
		if ( $user_id > 0 ) {
			return $user_id;
		}
		if ( function_exists( 'get_current_user_id' ) ) {
			return max( 0, (int) get_current_user_id() );
		}
		return 0;
	}
}
