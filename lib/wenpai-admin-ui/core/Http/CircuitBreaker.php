<?php
/**
 * Domain-level HTTP circuit breaker (5 consecutive failures -> 30s open cooldown).
 *
 * @package WenPai\PluginCore\Http
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Http;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Per-host consecutive-failure circuit breaker state machine.
 */
final class CircuitBreaker {

	public const DEFAULT_FAIL_LIMIT    = 5;
	public const DEFAULT_COOLDOWN_SECS = 30;
	public const TRANSIENT_PREFIX      = 'wenpai_cb_';

	/**
	 * Consecutive failure threshold before opening the circuit.
	 *
	 * @var int
	 */
	private int $fail_limit;

	/**
	 * Cooldown duration in seconds while circuit remains open.
	 *
	 * @var int
	 */
	private int $cooldown_secs;

	/**
	 * Optional clock callback fn(): int for deterministic offline tests.
	 *
	 * @var callable|null
	 */
	private $clock;

	/**
	 * Local process fallback store when WordPress transients are unavailable.
	 *
	 * @var array<string, array{failures: int, opened_at: int, half_open: bool}>
	 */
	private array $memory_store = array();

	/**
	 * Constructor.
	 *
	 * @param int           $fail_limit    Consecutive failures to trip (default 5).
	 * @param int           $cooldown_secs Open state cooldown in seconds (default 30).
	 * @param callable|null $clock         Optional clock fn(): int.
	 */
	public function __construct(
		int $fail_limit = self::DEFAULT_FAIL_LIMIT,
		int $cooldown_secs = self::DEFAULT_COOLDOWN_SECS,
		$clock = null
	) {
		$this->fail_limit    = max( 1, $fail_limit );
		$this->cooldown_secs = max( 1, $cooldown_secs );
		$this->clock         = is_callable( $clock ) ? $clock : null;
	}

	/**
	 * Check whether a request to $host is currently permitted (closed or half-open after cooldown).
	 *
	 * @param string $host Normalized target host or custom circuit key.
	 * @return bool
	 */
	public function allow_request( string $host ): bool {
		$key   = $this->normalize_key( $host );
		$state = $this->read_state( $key );
		if ( 0 === $state['opened_at'] ) {
			return true;
		}
		if ( ( $this->now() - $state['opened_at'] ) < $this->cooldown_secs ) {
			return false;
		}

		$state['half_open'] = true;
		$this->write_state( $key, $state );
		return true;
	}

	/**
	 * Whether the circuit for $host is actively blocking requests right now.
	 *
	 * @param string $host Target host or circuit key.
	 * @return bool
	 */
	public function is_open( string $host ): bool {
		$state = $this->read_state( $this->normalize_key( $host ) );
		return 0 !== $state['opened_at'] && ( $this->now() - $state['opened_at'] ) < $this->cooldown_secs;
	}

	/**
	 * Record an HTTP-level response (2xx/3xx/4xx) and reset consecutive failure state.
	 *
	 * @param string $host Target host or circuit key.
	 * @return void
	 */
	public function record_success( string $host ): void {
		$key = $this->normalize_key( $host );
		unset( $this->memory_store[ $key ] );
		if ( function_exists( 'delete_site_transient' ) ) {
			delete_site_transient( $this->transient_key( $key ) );
		}
	}

	/**
	 * Record a network error, timeout, or 5xx upstream failure.
	 *
	 * @param string $host Target host or circuit key.
	 * @return array{failures: int, opened_at: int, half_open: bool}
	 */
	public function record_failure( string $host ): array {
		$key   = $this->normalize_key( $host );
		$state = $this->read_state( $key );
		++$state['failures'];
		if ( $state['half_open'] || $state['failures'] >= $this->fail_limit ) {
			$state['opened_at'] = $this->now();
			$state['half_open'] = false;
		}
		$this->write_state( $key, $state );
		return $state;
	}

	/**
	 * Inspect current circuit state for diagnostics and tests.
	 *
	 * @param string $host Target host or circuit key.
	 * @return array{status: string, failures: int, opened_at: int, remaining_secs: int}
	 */
	public function get_status( string $host ): array {
		$state = $this->read_state( $this->normalize_key( $host ) );
		if ( 0 === $state['opened_at'] ) {
			return array(
				'status'         => 'closed',
				'failures'       => $state['failures'],
				'opened_at'      => 0,
				'remaining_secs' => 0,
			);
		}
		$rem = $this->cooldown_secs - ( $this->now() - $state['opened_at'] );
		return array(
			'status'         => $rem > 0 ? 'open' : 'half_open',
			'failures'       => $state['failures'],
			'opened_at'      => $state['opened_at'],
			'remaining_secs' => max( 0, $rem ),
		);
	}

	/**
	 * Read persisted state for normalized key.
	 *
	 * @param string $key Normalized key.
	 * @return array{failures: int, opened_at: int, half_open: bool}
	 */
	private function read_state( string $key ): array {
		$raw = function_exists( 'get_site_transient' ) ? get_site_transient( $this->transient_key( $key ) ) : null;
		if ( ! is_array( $raw ) && isset( $this->memory_store[ $key ] ) ) {
			$raw = $this->memory_store[ $key ];
		}
		if ( ! is_array( $raw ) ) {
			return array(
				'failures'  => 0,
				'opened_at' => 0,
				'half_open' => false,
			);
		}
		return array(
			'failures'  => isset( $raw['failures'] ) ? max( 0, (int) $raw['failures'] ) : 0,
			'opened_at' => isset( $raw['opened_at'] ) ? max( 0, (int) $raw['opened_at'] ) : 0,
			'half_open' => ! empty( $raw['half_open'] ),
		);
	}

	/**
	 * Write state to memory and site transient.
	 *
	 * @param string                                                $key   Normalized key.
	 * @param array{failures: int, opened_at: int, half_open: bool} $state State array.
	 * @return void
	 */
	private function write_state( string $key, array $state ): void {
		$this->memory_store[ $key ] = $state;
		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient( $this->transient_key( $key ), $state, max( 60, $this->cooldown_secs * 4 ) );
		}
	}

	/**
	 * Normalize circuit key.
	 *
	 * @param string $host Host or key.
	 * @return string
	 */
	private function normalize_key( string $host ): string {
		$clean = strtolower( trim( $host ) );
		return '' !== $clean ? $clean : 'default';
	}

	/**
	 * Build 16-char hashed transient key.
	 *
	 * @param string $key Normalized host key.
	 * @return string
	 */
	private function transient_key( string $key ): string {
		return self::TRANSIENT_PREFIX . substr( md5( $key ), 0, 16 );
	}

	/**
	 * Return current Unix timestamp.
	 *
	 * @return int
	 */
	private function now(): int {
		return null !== $this->clock ? (int) call_user_func( $this->clock ) : time();
	}
}
