<?php
/**
 * Cross-engine atomic mutex lock and chunk progress helper.
 *
 * Uses atomic `wp_cache_add` when an external persistent object cache is active,
 * otherwise atomic `add_option` / `add_site_option` (compatible with MySQL,
 * MariaDB, and SQLite unique-key constraints) with per-instance owner tokens.
 *
 * @package WenPai\PluginCore\Jobs
 * @since   0.2.0
 */

namespace WenPai\PluginCore\Jobs;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Site- or network-scoped atomic TTL mutex lock and chunk progress store.
 */
final class BatchLock {

	private const CACHE_GROUP = 'wenpai_locks';

	/**
	 * Tuple: [0 => lock_option, 1 => progress_option, 2 => is_network].
	 *
	 * @var array<int, mixed>
	 */
	private array $cfg;

	/**
	 * Per-instance random lock ownership token.
	 *
	 * @var string
	 */
	private string $owner_token;

	/**
	 * Constructor.
	 *
	 * @param string $key     Job key.
	 * @param bool   $network True for network site_options.
	 */
	public function __construct( string $key, bool $network = false ) {
		$c                 = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $key ) ) );
		$c                 = '' !== $c ? substr( $c, 0, 48 ) : 'job';
		$this->cfg         = array( 'wenpai_core_lock_' . $c, 'wenpai_core_prog_' . $c, $network );
		$this->owner_token = self::generate_owner_token();
	}

	/**
	 * Return this instance random owner token.
	 *
	 * @return string
	 */
	public function owner_token(): string {
		return $this->owner_token;
	}

	/**
	 * Atomically acquire mutex lock if unlocked or expired.
	 *
	 * @param int      $ttl Lock lifetime in seconds.
	 * @param int|null $now Optional Unix timestamp override.
	 * @return bool
	 */
	public function acquire( int $ttl = 120, ?int $now = null ): bool {
		$ts       = null !== $now ? $now : time();
		$safe_ttl = max( 1, $ttl );
		$payload  = array(
			'token'      => $this->owner_token,
			'expires_at' => $ts + $safe_ttl,
		);

		if ( $this->use_ext_object_cache() ) {
			return $this->acquire_via_cache( $payload, $safe_ttl, $ts );
		}

		return $this->acquire_via_option( $payload, $ts );
	}

	/**
	 * Release mutex lock only if owned by this instance (unless `$force` is true).
	 *
	 * @param bool $force Optional true to bypass owner-token verification.
	 * @return bool
	 */
	public function release( bool $force = false ): bool {
		if ( $this->use_ext_object_cache() ) {
			$cache_key = $this->cache_key();
			if ( ! $force ) {
				$parsed = self::parse_lock_payload( wp_cache_get( $cache_key, self::CACHE_GROUP ) );
				if ( null === $parsed || '' === $parsed['token'] || ! hash_equals( $parsed['token'], $this->owner_token ) ) {
					return false;
				}
			}
			return (bool) wp_cache_delete( $cache_key, self::CACHE_GROUP );
		}

		if ( ! $force ) {
			$parsed = self::parse_lock_payload( $this->read_option_raw() );
			if ( null === $parsed || '' === $parsed['token'] || ! hash_equals( $parsed['token'], $this->owner_token ) ) {
				return false;
			}
		}

		return $this->delete_option_raw();
	}

	/**
	 * Check whether lock is held and unexpired.
	 *
	 * @param int|null $now Optional Unix timestamp override.
	 * @return bool
	 */
	public function is_locked( ?int $now = null ): bool {
		$ts  = null !== $now ? $now : time();
		$raw = $this->use_ext_object_cache()
			? wp_cache_get( $this->cache_key(), self::CACHE_GROUP )
			: $this->read_option_raw();

		$parsed = self::parse_lock_payload( $raw );
		return null !== $parsed && $parsed['expires_at'] > $ts;
	}

	/**
	 * Persist chunk progress state (autoload=false).
	 *
	 * @param array<string, mixed> $state Progress payload.
	 * @param int|null             $now   Optional Unix timestamp override.
	 * @return bool
	 */
	public function save_progress( array $state, ?int $now = null ): bool {
		$state['updated_at'] = null !== $now ? $now : time();
		return $this->cfg[2]
			? ( function_exists( 'update_site_option' ) && ( get_site_option( (string) $this->cfg[1], null ) === $state || (bool) update_site_option( (string) $this->cfg[1], $state ) ) )
			: ( function_exists( 'update_option' ) && ( get_option( (string) $this->cfg[1], null ) === $state || (bool) update_option( (string) $this->cfg[1], $state, false ) ) );
	}

	/**
	 * Read stored chunk progress state.
	 *
	 * @return array<string, mixed>
	 */
	public function get_progress(): array {
		$raw = $this->cfg[2]
			? ( function_exists( 'get_site_option' ) ? get_site_option( (string) $this->cfg[1], false ) : false )
			: ( function_exists( 'get_option' ) ? get_option( (string) $this->cfg[1], false ) : false );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Clear stored chunk progress state.
	 *
	 * @return bool
	 */
	public function clear_progress(): bool {
		return $this->cfg[2]
			? ( function_exists( 'delete_site_option' ) && (bool) delete_site_option( (string) $this->cfg[1] ) )
			: ( function_exists( 'delete_option' ) && (bool) delete_option( (string) $this->cfg[1] ) );
	}

	/**
	 * Acquire lock atomically via external object cache.
	 *
	 * @param array<string, mixed> $payload  Lock payload with token and expires_at.
	 * @param int                  $safe_ttl TTL in seconds (>= 1).
	 * @param int                  $now      Current Unix timestamp.
	 * @return bool
	 */
	private function acquire_via_cache( array $payload, int $safe_ttl, int $now ): bool {
		$cache_key = $this->cache_key();
		if ( wp_cache_add( $cache_key, $payload, self::CACHE_GROUP, $safe_ttl ) ) {
			return true;
		}

		$existing = self::parse_lock_payload( wp_cache_get( $cache_key, self::CACHE_GROUP ) );
		if ( null !== $existing && $existing['expires_at'] > $now ) {
			return false;
		}

		wp_cache_delete( $cache_key, self::CACHE_GROUP );
		return (bool) wp_cache_add( $cache_key, $payload, self::CACHE_GROUP, $safe_ttl );
	}

	/**
	 * Acquire lock atomically via WordPress option / site_option unique constraint.
	 *
	 * @param array<string, mixed> $payload Lock payload with token and expires_at.
	 * @param int                  $now     Current Unix timestamp.
	 * @return bool
	 */
	private function acquire_via_option( array $payload, int $now ): bool {
		if ( $this->add_option_raw( $payload ) ) {
			return true;
		}

		$existing = self::parse_lock_payload( $this->read_option_raw() );
		if ( null !== $existing && $existing['expires_at'] > $now ) {
			return false;
		}

		$this->delete_option_raw();
		return $this->add_option_raw( $payload );
	}

	/**
	 * Determine whether an external persistent object cache is active and usable.
	 *
	 * @return bool
	 */
	private function use_ext_object_cache(): bool {
		return function_exists( 'wp_using_ext_object_cache' )
			&& wp_using_ext_object_cache()
			&& function_exists( 'wp_cache_add' )
			&& function_exists( 'wp_cache_get' )
			&& function_exists( 'wp_cache_delete' );
	}

	/**
	 * Build scope-isolated cache key for external object cache storage.
	 *
	 * @return string
	 */
	private function cache_key(): string {
		return $this->cfg[2] ? ( (string) $this->cfg[0] . ':network' ) : (string) $this->cfg[0];
	}

	/**
	 * Atomically insert lock option or site_option (autoload=false on single site).
	 *
	 * @param array<string, mixed> $payload Lock payload.
	 * @return bool
	 */
	private function add_option_raw( array $payload ): bool {
		if ( $this->cfg[2] ) {
			return function_exists( 'add_site_option' ) && (bool) add_site_option( (string) $this->cfg[0], $payload );
		}
		return function_exists( 'add_option' ) && (bool) add_option( (string) $this->cfg[0], $payload, '', false );
	}

	/**
	 * Read raw stored lock option or site_option value.
	 *
	 * @return mixed
	 */
	private function read_option_raw() {
		if ( $this->cfg[2] ) {
			return function_exists( 'get_site_option' ) ? get_site_option( (string) $this->cfg[0], false ) : false;
		}
		return function_exists( 'get_option' ) ? get_option( (string) $this->cfg[0], false ) : false;
	}

	/**
	 * Delete lock option or site_option.
	 *
	 * @return bool
	 */
	private function delete_option_raw(): bool {
		if ( $this->cfg[2] ) {
			return function_exists( 'delete_site_option' ) && (bool) delete_site_option( (string) $this->cfg[0] );
		}
		return function_exists( 'delete_option' ) && (bool) delete_option( (string) $this->cfg[0] );
	}

	/**
	 * Parse structured lock payload or legacy integer expiration timestamp.
	 *
	 * @param mixed $raw Raw stored value.
	 * @return array{token: string, expires_at: int}|null
	 */
	private static function parse_lock_payload( $raw ): ?array {
		if ( is_array( $raw ) && isset( $raw['expires_at'] ) && is_numeric( $raw['expires_at'] ) ) {
			return array(
				'token'      => isset( $raw['token'] ) && is_string( $raw['token'] ) ? $raw['token'] : '',
				'expires_at' => (int) $raw['expires_at'],
			);
		}
		if ( is_numeric( $raw ) ) {
			return array(
				'token'      => '',
				'expires_at' => (int) $raw,
			);
		}
		return null;
	}

	/**
	 * Generate a 16-hex-char random owner token with deterministic fallback.
	 *
	 * @return string
	 */
	private static function generate_owner_token(): string {
		try {
			return bin2hex( random_bytes( 8 ) );
		} catch ( \Throwable $e ) {
			unset( $e );
			$entropy = uniqid( (string) getmypid() . '|', true ) . '|' . microtime( true );
			return substr( hash( 'sha256', $entropy ), 0, 16 );
		}
	}
}
