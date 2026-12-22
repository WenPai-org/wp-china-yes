<?php
/**
 * Lightweight non-intrusive mutex and chunk progress helper.
 *
 * @package WenPai\PluginCore\Jobs
 */

namespace WenPai\PluginCore\Jobs;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Site- or network-scoped TTL mutex lock and chunk progress store.
 */
final class BatchLock {

	/**
	 * Tuple: [0 => lock_option, 1 => progress_option, 2 => is_network].
	 *
	 * @var array<int, mixed>
	 */
	private array $cfg;

	/**
	 * Constructor.
	 *
	 * @param string $key     Job key.
	 * @param bool   $network True for network site_options.
	 */
	public function __construct( string $key, bool $network = false ) {
		$c         = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $key ) ) );
		$c         = '' !== $c ? substr( $c, 0, 48 ) : 'job';
		$this->cfg = array( 'wenpai_core_lock_' . $c, 'wenpai_core_prog_' . $c, $network );
	}
	/**
	 * Acquire mutex lock if unlocked or expired.
	 *
	 * @param int      $ttl Lock lifetime in seconds.
	 * @param int|null $now Optional Unix timestamp override.
	 * @return bool
	 */
	public function acquire( int $ttl = 120, ?int $now = null ): bool {
		$ts  = null !== $now ? $now : time();
		$exp = $ts + max( 1, $ttl );
		return ! $this->is_locked( $ts ) && ( $this->cfg[2] ? ( function_exists( 'update_site_option' ) && ( get_site_option( (string) $this->cfg[0], null ) === $exp || (bool) update_site_option( (string) $this->cfg[0], $exp ) ) ) : ( function_exists( 'update_option' ) && ( get_option( (string) $this->cfg[0], null ) === $exp || (bool) update_option( (string) $this->cfg[0], $exp, false ) ) ) );
	}
	/**
	 * Release active mutex lock.
	 *
	 * @return bool
	 */
	public function release(): bool {
		return $this->cfg[2] ? ( function_exists( 'delete_site_option' ) && (bool) delete_site_option( (string) $this->cfg[0] ) ) : ( function_exists( 'delete_option' ) && (bool) delete_option( (string) $this->cfg[0] ) );
	}
	/**
	 * Check whether lock is held and unexpired.
	 *
	 * @param int|null $now Optional Unix timestamp override.
	 * @return bool
	 */
	public function is_locked( ?int $now = null ): bool {
		$raw = $this->cfg[2] ? ( function_exists( 'get_site_option' ) ? get_site_option( (string) $this->cfg[0], false ) : false ) : ( function_exists( 'get_option' ) ? get_option( (string) $this->cfg[0], false ) : false );
		return is_numeric( $raw ) && (int) $raw > ( null !== $now ? $now : time() );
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
		return $this->cfg[2] ? ( function_exists( 'update_site_option' ) && ( get_site_option( (string) $this->cfg[1], null ) === $state || (bool) update_site_option( (string) $this->cfg[1], $state ) ) ) : ( function_exists( 'update_option' ) && ( get_option( (string) $this->cfg[1], null ) === $state || (bool) update_option( (string) $this->cfg[1], $state, false ) ) );
	}
	/**
	 * Read stored chunk progress state.
	 *
	 * @return array<string, mixed>
	 */
	public function get_progress(): array {
		$raw = $this->cfg[2] ? ( function_exists( 'get_site_option' ) ? get_site_option( (string) $this->cfg[1], false ) : false ) : ( function_exists( 'get_option' ) ? get_option( (string) $this->cfg[1], false ) : false );
		return is_array( $raw ) ? $raw : array();
	}
	/**
	 * Clear stored chunk progress state.
	 *
	 * @return bool
	 */
	public function clear_progress(): bool {
		return $this->cfg[2] ? ( function_exists( 'delete_site_option' ) && (bool) delete_site_option( (string) $this->cfg[1] ) ) : ( function_exists( 'delete_option' ) && (bool) delete_option( (string) $this->cfg[1] ) );
	}
}
