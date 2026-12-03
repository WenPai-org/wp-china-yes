<?php
/**
 * Extracted internal helpers for EntitlementsModule.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\Entitlements;

use WenPai\ChinaYes\Core\Environment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait EntitlementsCacheTrait {

	/**
	 * Contact the license server when outbound is allowed and the site is bound.
	 *
	 * @return list<array<string, mixed>>|null Null on failure (caller may use stale).
	 */
	private function refresh() {
		$identity = $this->repository->get_identity();
		$binding  = isset( $identity['binding'] ) && is_array( $identity['binding'] ) ? $identity['binding'] : array();
		$status   = isset( $binding['status'] ) && is_string( $binding['status'] ) ? $binding['status'] : '';
		if ( 'bound' !== $status ) {
			return null;
		}

		$hash = $this->site_hash();
		if ( '' === $hash ) {
			return null;
		}

		if ( ! $this->client->outbound_allowed() ) {
			return null;
		}

		$credential = $this->repository->get_credential();
		$envelope   = $this->client->fetch_envelope( $hash, is_string( $credential ) ? $credential : '' );
		if ( is_wp_error( $envelope ) ) {
			return null;
		}

		$this->store( $envelope['entitlements'], $envelope['mind'] );
		return $envelope['entitlements'];
	}

	/**
	 * Persist fresh (1h) and stale (72h) copies.
	 *
	 * @param list<array<string, mixed>>                                                          $items Normalized rows.
	 * @param array{credits_balance: int, credits_limit_month: int, credits_used_month: int}|null $mind  Optional Mind credits snapshot.
	 */
	private function store( array $items, $mind = null ): void {
		$payload = array(
			'fetched_at'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'entitlements' => $items,
		);
		if ( is_array( $mind ) ) {
			$payload['mind'] = $mind;
		}
		call_user_func( $this->set_transient, self::TRANSIENT_FRESH, $payload, self::TTL_FRESH );
		call_user_func( $this->set_transient, self::TRANSIENT_STALE, $payload, self::TTL_STALE );
		$this->clear_backoff();
	}

	/**
	 * Whether preconditions for an outbound refresh are satisfied (bound + hash + outbound allowed).
	 */
	private function can_attempt_refresh(): bool {
		$identity = $this->repository->get_identity();
		$binding  = isset( $identity['binding'] ) && is_array( $identity['binding'] ) ? $identity['binding'] : array();
		$status   = isset( $binding['status'] ) && is_string( $binding['status'] ) ? $binding['status'] : '';
		if ( 'bound' !== $status || '' === $this->site_hash() ) {
			return false;
		}

		return $this->client->outbound_allowed();
	}

	/**
	 * Whether a recent failed guarded refresh placed us in short negative backoff.
	 */
	private function in_backoff(): bool {
		return ! empty( call_user_func( $this->get_transient, self::TRANSIENT_BACKOFF ) );
	}

	/**
	 * Record a short negative-backoff transient after an upstream refresh failure.
	 */
	private function set_backoff(): void {
		call_user_func( $this->set_transient, self::TRANSIENT_BACKOFF, 1, self::TTL_BACKOFF );
	}

	/**
	 * Clear any active negative-backoff transient.
	 */
	private function clear_backoff(): void {
		if ( 'get_transient' === $this->get_transient && function_exists( 'delete_transient' ) ) {
			delete_transient( self::TRANSIENT_BACKOFF );
			return;
		}
		call_user_func( $this->set_transient, self::TRANSIENT_BACKOFF, 0, 1 );
	}

	/**
	 * Mind credits snapshot from a transient, or null when absent / malformed.
	 *
	 * @param string $key Transient name.
	 * @return array{credits_balance: int, credits_limit_month: int, credits_used_month: int}|null
	 */
	private function read_mind( string $key ) {
		$stored = call_user_func( $this->get_transient, $key );
		if ( ! is_array( $stored ) || ! isset( $stored['mind'] ) || ! is_array( $stored['mind'] ) ) {
			return null;
		}
		$raw = $stored['mind'];
		if ( ! isset( $raw['credits_balance'] ) || ! is_numeric( $raw['credits_balance'] ) ) {
			return null;
		}

		return array(
			'credits_balance'     => max( 0, (int) $raw['credits_balance'] ),
			'credits_limit_month' => isset( $raw['credits_limit_month'] ) && is_numeric( $raw['credits_limit_month'] )
				? max( 0, (int) $raw['credits_limit_month'] )
				: 0,
			'credits_used_month'  => isset( $raw['credits_used_month'] ) && is_numeric( $raw['credits_used_month'] )
				? max( 0, (int) $raw['credits_used_month'] )
				: 0,
		);
	}

	/**
	 * Entitlements list from a transient, or null when missing / malformed.
	 *
	 * @param string $key Transient name.
	 * @return list<array<string, mixed>>|null
	 */
	private function read_list( string $key ) {
		$stored = call_user_func( $this->get_transient, $key );
		if ( ! is_array( $stored ) ) {
			return null;
		}
		$source = isset( $stored['entitlements'] ) && is_array( $stored['entitlements'] )
			? $stored['entitlements']
			: ( array_key_exists( 'entitlements', $stored ) ? null : $stored );
		if ( ! is_array( $source ) ) {
			return null;
		}

		$items = array();
		foreach ( $source as $row ) {
			if ( is_array( $row ) ) {
				$items[] = $row;
			}
		}

		return $items;
	}

	/**
	 * Bound site_hash or empty.
	 */
	private function site_hash(): string {
		$identity = $this->repository->get_identity();
		$binding  = isset( $identity['binding'] ) && is_array( $identity['binding'] ) ? $identity['binding'] : array();
		$hash     = isset( $binding['site_hash'] ) && is_string( $binding['site_hash'] ) ? $binding['site_hash'] : '';

		return Client::sanitize_hash( $hash );
	}
}
