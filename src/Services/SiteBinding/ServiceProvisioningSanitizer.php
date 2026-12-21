<?php
/**
 * Sanitization and Crockford Base32 normalization helpers for WPCY service provisioning.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure allowlist sanitizers for wallet snapshots, account labels, scopes, and card codes.
 */
final class ServiceProvisioningSanitizer {

	/**
	 * Canonical central checkout URL for quick credit top-ups.
	 *
	 * @since 4.1.0
	 */
	public const DEFAULT_TOPUP_URL = 'https://wenpai.net/checkout/credits?source=wp-china-yes';

	/**
	 * Validate and normalize a service slug (`^[a-z0-9][a-z0-9_-]{0,63}$`).
	 *
	 * @since 4.1.0
	 *
	 * @param string $slug Raw service slug.
	 * @return string Normalized slug or empty string when invalid.
	 */
	public static function sanitize_service_slug( string $slug ): string {
		$clean = strtolower( trim( $slug ) );
		if ( 1 !== preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $clean ) ) {
			return '';
		}

		return $clean;
	}

	/**
	 * Normalize a recharge card code using Crockford Base32 rules.
	 *
	 * Format: `WP-(CASH|GIFT|PROMO)-XXXX-XXXX-XXXX` (12 Crockford Base32 chars).
	 * Strips whitespace/hyphens, uppercases, maps O->0 and I/L->1, rejects U or invalid lengths.
	 *
	 * @since 4.1.0
	 *
	 * @param string $raw Raw user input.
	 * @return string Canonical `WP-<KIND>-XXXX-XXXX-XXXX` code, or empty string when invalid.
	 */
	public static function normalize_card_code( string $raw ): string {
		$stripped = strtoupper( trim( $raw ) );
		$compact  = (string) preg_replace( '/[\s\-_\x{2013}\x{2014}]+/u', '', $stripped );

		if ( 1 !== preg_match( '/^WP(CASH|GIFT|PROMO)([A-Z0-9]{12})$/', $compact, $matches ) ) {
			return '';
		}

		$kind = $matches[1];
		$body = strtr(
			$matches[2],
			array(
				'O' => '0',
				'I' => '1',
				'L' => '1',
			)
		);

		if ( 1 !== preg_match( '/^[0-9A-HJKMNP-TV-Z]{12}$/', $body ) ) {
			return '';
		}

		return 'WP-' . $kind . '-' . substr( $body, 0, 4 ) . '-' . substr( $body, 4, 4 ) . '-' . substr( $body, 8, 4 );
	}

	/**
	 * Extract non-secret card kind (`CASH`, `GIFT`, `PROMO`) from a normalized code.
	 *
	 * @since 4.1.0
	 *
	 * @param string $normalized Normalized code.
	 */
	public static function card_kind( string $normalized ): string {
		if ( 1 === preg_match( '/^WP-(CASH|GIFT|PROMO)-/', $normalized, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	/**
	 * Safe empty wallet status snapshot.
	 *
	 * @since 4.1.0
	 *
	 * @return array<string, mixed>
	 */
	public static function default_wallet_status(): array {
		return array(
			'configured'            => false,
			'balance'               => 0,
			'available_for_service' => 0,
			'breakdown'             => array(
				'cash'                 => 0,
				'gift'                 => 0,
				'scoped_promo'         => 0,
				'next_expiring_amount' => 0,
				'next_expiring_at'     => null,
			),
			'currency_rate'         => 1000,
			'status'                => 'unconfigured',
			'topup_url'             => self::DEFAULT_TOPUP_URL,
			'redeem_supported'      => true,
		);
	}

	/**
	 * Sanitize a `wallet_status` v2 payload against a strict allowlist (zero secrets/emails).
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $raw Raw wallet payload.
	 * @return array<string, mixed>
	 */
	public static function sanitize_wallet_status( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return self::default_wallet_status();
		}

		$configured = ! empty( $raw['configured'] );
		$balance    = isset( $raw['balance'] ) && is_numeric( $raw['balance'] ) ? max( 0, (int) $raw['balance'] ) : 0;
		$available  = isset( $raw['available_for_service'] ) && is_numeric( $raw['available_for_service'] )
			? max( 0, (int) $raw['available_for_service'] )
			: $balance;

		$raw_bd  = isset( $raw['breakdown'] ) && is_array( $raw['breakdown'] ) ? $raw['breakdown'] : array();
		$cash    = isset( $raw_bd['cash'] ) && is_numeric( $raw_bd['cash'] ) ? max( 0, (int) $raw_bd['cash'] ) : 0;
		$gift    = isset( $raw_bd['gift'] ) && is_numeric( $raw_bd['gift'] ) ? max( 0, (int) $raw_bd['gift'] ) : 0;
		$promo   = isset( $raw_bd['scoped_promo'] ) && is_numeric( $raw_bd['scoped_promo'] ) ? max( 0, (int) $raw_bd['scoped_promo'] ) : 0;
		$exp_amt = isset( $raw_bd['next_expiring_amount'] ) && is_numeric( $raw_bd['next_expiring_amount'] )
			? max( 0, (int) $raw_bd['next_expiring_amount'] )
			: 0;
		$exp_at  = isset( $raw_bd['next_expiring_at'] ) && is_string( $raw_bd['next_expiring_at'] ) && '' !== trim( $raw_bd['next_expiring_at'] )
			? trim( $raw_bd['next_expiring_at'] )
			: null;
		$allowed = array( 'healthy', 'low', 'critical', 'insufficient', 'unconfigured' );
		$status  = isset( $raw['status'] ) && is_string( $raw['status'] ) && in_array( $raw['status'], $allowed, true )
			? $raw['status']
			: ( $configured ? 'healthy' : 'unconfigured' );
		$rate    = isset( $raw['currency_rate'] ) && is_numeric( $raw['currency_rate'] ) ? max( 1, (int) $raw['currency_rate'] ) : 1000;
		$topup   = isset( $raw['topup_url'] ) && is_string( $raw['topup_url'] ) && 0 === strpos( $raw['topup_url'], 'https://wenpai.net/' )
			? $raw['topup_url']
			: self::DEFAULT_TOPUP_URL;

		return array(
			'configured'            => $configured,
			'balance'               => $balance,
			'available_for_service' => $available,
			'breakdown'             => array(
				'cash'                 => $cash,
				'gift'                 => $gift,
				'scoped_promo'         => $promo,
				'next_expiring_amount' => $exp_amt,
				'next_expiring_at'     => $exp_at,
			),
			'currency_rate'         => $rate,
			'status'                => $status,
			'topup_url'             => $topup,
			'redeem_supported'      => ! array_key_exists( 'redeem_supported', $raw ) || ! empty( $raw['redeem_supported'] ),
		);
	}

	/**
	 * Sanitize `account_label` so raw emails, tokens, or control characters are never exposed.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $raw Raw label.
	 */
	public static function sanitize_account_label( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$clean = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', $raw ) );
		if ( '' === $clean ) {
			return '';
		}
		if ( false !== strpos( $clean, '@' ) || 1 === preg_match( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $clean ) ) {
			return '';
		}
		if ( 1 === preg_match( '/\bwpw_[a-z0-9_-]+_/i', $clean ) ) {
			return '';
		}

		return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, 64, 'UTF-8' ) : substr( $clean, 0, 64 );
	}

	/**
	 * Sanitize scope strings into a deduplicated list.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $raw Raw scopes list.
	 * @return list<string>
	 */
	public static function sanitize_scopes( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$clean = array();
		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$scope = trim( $item );
			if ( '' !== $scope && 1 === preg_match( '/^[a-zA-Z0-9:._-]{1,64}$/', $scope ) ) {
				$clean[] = $scope;
			}
		}

		return array_values( array_unique( $clean ) );
	}
}
