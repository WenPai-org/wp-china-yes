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
 * Pure allowlist sanitizers for wallet snapshots, account labels, scopes, service slugs, and card codes.
 */
final class ServiceProvisioningSanitizer {

	/**
	 * Canonical central checkout URL for quick credit top-ups.
	 *
	 * @since 4.1.0
	 */
	public const DEFAULT_TOPUP_URL = 'https://wenpai.net/checkout/credits?source=wp-china-yes';

	/**
	 * Declared official WenPai ecosystem service slugs allowed to request or read scoped tokens.
	 *
	 * @since 4.1.1
	 *
	 * @var list<string>
	 */
	public const ALLOWED_SERVICE_SLUGS = array(
		'wpmind',
		'bisheng',
		'wordyeah',
		'motusnap',
		'motumap',
		'wpmaps',
		'wpbee',
		'wpbridge',
		'wpsss',
		'wpavatar',
		'wpfonts',
		'wpicp',
		'wpslug',
		'wpcomments',
		'wpcaptcha',
		'wpphoto',
		'wpdocs',
		'wpdate',
		'wp-chinese-converter',
		'wpcc',
		'xunlu',
		'feimail-smtp',
		'feimail',
		'cyberforums-connect',
		'wenpai-ambient',
		'wp-china-yes',
		'wpcy',
	);

	/**
	 * Services whose multisite profile is strictly `network_only` (require `manage_network_options`).
	 *
	 * @since 4.1.1
	 *
	 * @var list<string>
	 */
	public const NETWORK_ONLY_SERVICES = array(
		'wpbridge',
		'wpbee',
	);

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
	 * Check whether `$slug` is an exact, declared WenPai service slug on the allowlist.
	 *
	 * Rejects whitespace/uppercase fuzzing, path traversal, and undeclared third-party slugs.
	 *
	 * @since 4.1.1
	 *
	 * @param mixed $slug Candidate service slug.
	 * @return bool
	 */
	public static function is_allowed_service_slug( $slug ): bool {
		if ( ! is_string( $slug ) || '' === $slug ) {
			return false;
		}
		$normalized = self::sanitize_service_slug( $slug );
		if ( '' === $normalized || $normalized !== $slug ) {
			return false;
		}

		return in_array( $normalized, self::ALLOWED_SERVICE_SLUGS, true );
	}

	/**
	 * Whether `$slug` requires `manage_network_options` on multisite installations.
	 *
	 * @since 4.1.1
	 *
	 * @param string $slug Canonical service slug.
	 * @return bool
	 */
	public static function is_network_only_service( string $slug ): bool {
		return in_array( $slug, self::NETWORK_ONLY_SERVICES, true );
	}

	/**
	 * Allowed plugin directory names that own `$slug` for caller-isolation verification.
	 *
	 * @since 4.1.1
	 *
	 * @param string $slug Canonical service slug.
	 * @return list<string>
	 */
	public static function allowed_plugin_dirs_for_slug( string $slug ): array {
		if ( ! self::is_allowed_service_slug( $slug ) ) {
			return array();
		}

		$aliases = array(
			'wpcc'                 => array( 'wp-chinese-converter', 'wpcc' ),
			'wp-chinese-converter' => array( 'wp-chinese-converter', 'wpcc' ),
			'feimail'              => array( 'feimail-smtp', 'feimail' ),
			'feimail-smtp'         => array( 'feimail-smtp', 'feimail' ),
			'wpcy'                 => array( 'wp-china-yes', 'wpcy' ),
			'wp-china-yes'         => array( 'wp-china-yes', 'wpcy' ),
		);

		return $aliases[ $slug ] ?? array( $slug );
	}

	/**
	 * Normalize a recharge card code using Crockford Base32 rules.
	 *
	 * Format: `WP-(CASH|GIFT|PROMO)-XXXX-XXXX-XXXX` (12 Crockford Base32 chars).
	 * Strips whitespace/hyphens/underscores/dashes, uppercases, maps O->0 and I/L->1, rejects U or invalid lengths.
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
	 * Validate a checkout `topup_url` strictly against `https://wenpai.net/`.
	 *
	 * @since 4.1.1
	 *
	 * @param mixed  $raw      Candidate URL.
	 * @param string $fallback Fallback checkout URL.
	 * @return string
	 */
	public static function sanitize_topup_url( $raw, string $fallback = self::DEFAULT_TOPUP_URL ): string {
		if ( ! is_string( $raw ) ) {
			return $fallback;
		}
		$trimmed = trim( $raw );
		if ( 0 !== strpos( $trimmed, 'https://wenpai.net/' ) ) {
			return $fallback;
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $trimmed ) : parse_url( $trimmed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap fallback.
		if ( ! is_array( $parts ) ) {
			return $fallback;
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		if ( 'https' !== $scheme || 'wenpai.net' !== $host || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $fallback;
		}

		return $trimmed;
	}

	/**
	 * Safe empty wallet status v2 snapshot.
	 *
	 * @since 4.1.0
	 *
	 * @return array<string, mixed>
	 */
	public static function default_wallet_status(): array {
		return array(
			'configured'            => false,
			'billing_mode'          => 'wallet',
			'service_slug'          => '',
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
			'monthly_commitment'    => 0,
			'estimated_days_left'   => null,
			'low_balance_threshold' => 2000,
			'monthly_cap'           => null,
			'overage_enabled'       => false,
			'auto_pause_on_empty'   => true,
			'status'                => 'unconfigured',
			'grace_until'           => null,
			'can_subscribe'         => false,
			'shortfall_for_monthly' => 0,
			'recommended_pack'      => null,
			'topup_url'             => self::DEFAULT_TOPUP_URL,
			'redeem_supported'      => true,
		);
	}

	/**
	 * Sanitize a `wallet_status` v2 payload against a strict allowlist (zero secrets/emails).
	 *
	 * Preserves v2 level-machine, budget-guard, shortfall, and recommended-pack fields.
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

		$configured   = ! empty( $raw['configured'] );
		$allowed_mode = array( 'wallet', 'free', 'byok' );
		$billing_mode = isset( $raw['billing_mode'] ) && is_string( $raw['billing_mode'] ) && in_array( $raw['billing_mode'], $allowed_mode, true )
			? $raw['billing_mode']
			: 'wallet';
		$service_slug = isset( $raw['service_slug'] ) && is_string( $raw['service_slug'] )
			? self::sanitize_service_slug( $raw['service_slug'] )
			: '';

		$balance   = isset( $raw['balance'] ) && is_numeric( $raw['balance'] ) ? max( 0, (int) $raw['balance'] ) : 0;
		$available = isset( $raw['available_for_service'] ) && is_numeric( $raw['available_for_service'] )
			? max( 0, (int) $raw['available_for_service'] )
			: $balance;

		$raw_bd  = isset( $raw['breakdown'] ) && is_array( $raw['breakdown'] ) ? $raw['breakdown'] : array();
		$cash    = isset( $raw_bd['cash'] ) && is_numeric( $raw_bd['cash'] ) ? max( 0, (int) $raw_bd['cash'] ) : 0;
		$gift    = isset( $raw_bd['gift'] ) && is_numeric( $raw_bd['gift'] ) ? max( 0, (int) $raw_bd['gift'] ) : 0;
		$promo   = isset( $raw_bd['scoped_promo'] ) && is_numeric( $raw_bd['scoped_promo'] ) ? max( 0, (int) $raw_bd['scoped_promo'] ) : 0;
		$exp_amt = isset( $raw_bd['next_expiring_amount'] ) && is_numeric( $raw_bd['next_expiring_amount'] )
			? max( 0, (int) $raw_bd['next_expiring_amount'] )
			: 0;
		$exp_at  = self::sanitize_iso_timestamp( $raw_bd['next_expiring_at'] ?? null );

		$allowed_status = array( 'healthy', 'low', 'critical', 'insufficient', 'unconfigured' );
		$status         = isset( $raw['status'] ) && is_string( $raw['status'] ) && in_array( $raw['status'], $allowed_status, true )
			? $raw['status']
			: ( $configured ? 'healthy' : 'unconfigured' );

		$rate               = isset( $raw['currency_rate'] ) && is_numeric( $raw['currency_rate'] ) ? max( 1, (int) $raw['currency_rate'] ) : 1000;
		$monthly_commitment = isset( $raw['monthly_commitment'] ) && is_numeric( $raw['monthly_commitment'] )
			? max( 0, (int) $raw['monthly_commitment'] )
			: 0;
		$estimated_days     = isset( $raw['estimated_days_left'] ) && is_numeric( $raw['estimated_days_left'] )
			? max( 0, (int) $raw['estimated_days_left'] )
			: null;
		$low_threshold      = isset( $raw['low_balance_threshold'] ) && is_numeric( $raw['low_balance_threshold'] )
			? max( 0, (int) $raw['low_balance_threshold'] )
			: 2000;
		$monthly_cap        = isset( $raw['monthly_cap'] ) && is_numeric( $raw['monthly_cap'] )
			? max( 0, (int) $raw['monthly_cap'] )
			: null;
		$overage_enabled    = ! empty( $raw['overage_enabled'] );
		$auto_pause         = ! array_key_exists( 'auto_pause_on_empty', $raw ) || ! empty( $raw['auto_pause_on_empty'] );
		$grace_until        = self::sanitize_iso_timestamp( $raw['grace_until'] ?? null );
		$can_subscribe      = array_key_exists( 'can_subscribe', $raw ) ? ! empty( $raw['can_subscribe'] ) : $configured;
		$shortfall          = isset( $raw['shortfall_for_monthly'] ) && is_numeric( $raw['shortfall_for_monthly'] )
			? max( 0, (int) $raw['shortfall_for_monthly'] )
			: 0;
		$recommended_pack   = self::sanitize_recommended_pack( $raw['recommended_pack'] ?? null );
		$topup              = self::sanitize_topup_url( $raw['topup_url'] ?? null );

		return array(
			'configured'            => $configured,
			'billing_mode'          => $billing_mode,
			'service_slug'          => $service_slug,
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
			'monthly_commitment'    => $monthly_commitment,
			'estimated_days_left'   => $estimated_days,
			'low_balance_threshold' => $low_threshold,
			'monthly_cap'           => $monthly_cap,
			'overage_enabled'       => $overage_enabled,
			'auto_pause_on_empty'   => $auto_pause,
			'status'                => $status,
			'grace_until'           => $grace_until,
			'can_subscribe'         => $can_subscribe,
			'shortfall_for_monthly' => $shortfall,
			'recommended_pack'      => $recommended_pack,
			'topup_url'             => $topup,
			'redeem_supported'      => ! array_key_exists( 'redeem_supported', $raw ) || ! empty( $raw['redeem_supported'] ),
		);
	}

	/**
	 * Sanitize `recommended_pack` (`{sku, points, price_cny}`) with strict field allowlist.
	 *
	 * @param mixed $raw Raw recommended_pack value.
	 * @return array{sku: string, points: int, price_cny: int|float}|null
	 */
	private static function sanitize_recommended_pack( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$sku    = isset( $raw['sku'] ) && is_string( $raw['sku'] ) ? trim( $raw['sku'] ) : '';
		$points = isset( $raw['points'] ) && is_numeric( $raw['points'] ) ? max( 0, (int) $raw['points'] ) : 0;
		if ( '' === $sku || 1 !== preg_match( '/^[a-zA-Z0-9._-]{1,64}$/', $sku ) || $points <= 0 ) {
			return null;
		}
		$price_raw = isset( $raw['price_cny'] ) && is_numeric( $raw['price_cny'] ) ? max( 0.0, (float) $raw['price_cny'] ) : 0.0;
		$price     = floor( $price_raw ) === $price_raw ? (int) $price_raw : round( $price_raw, 2 );

		return array(
			'sku'       => $sku,
			'points'    => $points,
			'price_cny' => $price,
		);
	}

	/**
	 * Sanitize an optional ISO-8601 timestamp field so emails or tokens cannot smuggle through.
	 *
	 * @param mixed $raw Raw timestamp candidate.
	 * @return string|null
	 */
	private static function sanitize_iso_timestamp( $raw ): ?string {
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$clean = trim( $raw );
		if ( '' === $clean || strlen( $clean ) > 64 || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}[T0-9:.+\-Z ]*$/', $clean ) ) {
			return null;
		}

		return $clean;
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
