<?php
/**
 * Unified Credits v2.0 `wallet_status` sanitizer, A/B1/B2 bucket normalizer,
 * FEFO formatter, 402 builder, and response header parser (ARCH-STD-2026-15 §2.3).
 *
 * @package WenPai\PluginCore\Wallet
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Wallet;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Pure allowlist parser and formatter for WalletClient snapshots and credit headers.
 */
final class WalletStatusParser {

	public const DEFAULT_TOPUP_URL = 'https://wenpai.net/checkout/credits';

	/**
	 * Build a safe unconfigured `wallet_status` v2 baseline snapshot.
	 *
	 * @param string $service_slug Service slug.
	 * @return array<string, mixed>
	 */
	public static function default_status( string $service_slug = '' ): array {
		$fallback_url = '' !== $service_slug ? ( self::DEFAULT_TOPUP_URL . '?source=' . rawurlencode( $service_slug ) ) : self::DEFAULT_TOPUP_URL;

		return array(
			'configured'            => false,
			'billing_mode'          => 'wallet',
			'service_slug'          => $service_slug,
			'balance'               => 0,
			'available_for_service' => 0,
			'breakdown'             => array(
				'cash'                 => 0,
				'gift'                 => 0,
				'scoped_promo'         => 0,
				'next_expiring_amount' => 0,
				'next_expiring_at'     => null,
			),
			'currency_rate'         => WalletClient::CURRENCY_RATE,
			'monthly_commitment'    => 0,
			'estimated_days_left'   => null,
			'low_balance_threshold' => WalletClient::DEFAULT_LOW_LINE,
			'monthly_cap'           => null,
			'overage_enabled'       => false,
			'auto_pause_on_empty'   => true,
			'status'                => 'unconfigured',
			'grace_until'           => null,
			'can_subscribe'         => false,
			'shortfall_for_monthly' => 0,
			'recommended_pack'      => null,
			'topup_url'             => $fallback_url,
			'redeem_supported'      => true,
		);
	}

	/**
	 * Sanitize an arbitrary `wallet_status` payload strictly against the v2 allowlist.
	 *
	 * @param mixed  $raw          Raw upstream or cached status array.
	 * @param string $service_slug Current service slug.
	 * @return array<string, mixed>
	 */
	public static function sanitize_status( $raw, string $service_slug = '' ): array {
		$base = self::default_status( $service_slug );
		if ( ! is_array( $raw ) ) {
			return $base;
		}

		$configured = array_key_exists( 'configured', $raw ) ? ! empty( $raw['configured'] ) : isset( $raw['balance'] );
		$breakdown  = self::normalize_breakdown( $raw ) ?? $base['breakdown'];
		$bucket_sum = $breakdown['cash'] + $breakdown['gift'] + $breakdown['scoped_promo'];
		$balance    = isset( $raw['balance'] ) && is_numeric( $raw['balance'] ) ? max( 0, (int) $raw['balance'] ) : $bucket_sum;
		$available  = isset( $raw['available_for_service'] ) && is_numeric( $raw['available_for_service'] ) ? max( 0, (int) $raw['available_for_service'] ) : $balance;

		$allowed_st = array( 'healthy', 'low', 'critical', 'insufficient', 'unconfigured' );
		$status     = isset( $raw['status'] ) && is_string( $raw['status'] ) && in_array( $raw['status'], $allowed_st, true )
			? $raw['status']
			: ( $configured ? 'healthy' : 'unconfigured' );

		$pack = null;
		if ( isset( $raw['recommended_pack'] ) && is_array( $raw['recommended_pack'] ) ) {
			$rp   = $raw['recommended_pack'];
			$pack = array(
				'sku'       => isset( $rp['sku'] ) && is_string( $rp['sku'] ) ? (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $rp['sku'] ) : '',
				'points'    => isset( $rp['points'] ) && is_numeric( $rp['points'] ) ? max( 0, (int) $rp['points'] ) : 0,
				'price_cny' => isset( $rp['price_cny'] ) && is_numeric( $rp['price_cny'] ) ? max( 0.0, (float) $rp['price_cny'] ) : 0.0,
			);
		}

		$slug_out = isset( $raw['service_slug'] ) && is_string( $raw['service_slug'] ) && '' !== trim( $raw['service_slug'] )
			? (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $raw['service_slug'] ) ) )
			: $service_slug;

		return array(
			'configured'            => $configured,
			'billing_mode'          => isset( $raw['billing_mode'] ) && is_string( $raw['billing_mode'] ) && in_array( $raw['billing_mode'], array( 'wallet', 'byok', 'free' ), true ) ? $raw['billing_mode'] : 'wallet',
			'service_slug'          => $slug_out,
			'balance'               => $balance,
			'available_for_service' => $available,
			'breakdown'             => $breakdown,
			'currency_rate'         => isset( $raw['currency_rate'] ) && is_numeric( $raw['currency_rate'] ) ? max( 1, (int) $raw['currency_rate'] ) : WalletClient::CURRENCY_RATE,
			'monthly_commitment'    => isset( $raw['monthly_commitment'] ) && is_numeric( $raw['monthly_commitment'] ) ? max( 0, (int) $raw['monthly_commitment'] ) : 0,
			'estimated_days_left'   => isset( $raw['estimated_days_left'] ) && is_numeric( $raw['estimated_days_left'] ) ? max( 0, (int) $raw['estimated_days_left'] ) : null,
			'low_balance_threshold' => isset( $raw['low_balance_threshold'] ) && is_numeric( $raw['low_balance_threshold'] ) ? max( 0, (int) $raw['low_balance_threshold'] ) : WalletClient::DEFAULT_LOW_LINE,
			'monthly_cap'           => isset( $raw['monthly_cap'] ) && is_numeric( $raw['monthly_cap'] ) ? max( 0, (int) $raw['monthly_cap'] ) : null,
			'overage_enabled'       => ! empty( $raw['overage_enabled'] ),
			'auto_pause_on_empty'   => ! array_key_exists( 'auto_pause_on_empty', $raw ) || ! empty( $raw['auto_pause_on_empty'] ),
			'status'                => $status,
			'grace_until'           => isset( $raw['grace_until'] ) && is_string( $raw['grace_until'] ) && '' !== trim( $raw['grace_until'] ) ? trim( $raw['grace_until'] ) : null,
			'can_subscribe'         => ! empty( $raw['can_subscribe'] ),
			'shortfall_for_monthly' => isset( $raw['shortfall_for_monthly'] ) && is_numeric( $raw['shortfall_for_monthly'] ) ? max( 0, (int) $raw['shortfall_for_monthly'] ) : 0,
			'recommended_pack'      => $pack,
			'topup_url'             => self::sanitize_topup_url( isset( $raw['topup_url'] ) ? $raw['topup_url'] : '', $base['topup_url'] ),
			'redeem_supported'      => ! array_key_exists( 'redeem_supported', $raw ) || ! empty( $raw['redeem_supported'] ),
		);
	}

	/**
	 * Normalize nested or flat A (`cash`) / B1 (`gift`) / B2 (`scoped_promo`) bucket breakdown.
	 *
	 * @param mixed $raw Nested `['breakdown' => ...]` or flat bucket array.
	 * @return array{cash: int, gift: int, scoped_promo: int, next_expiring_amount: int, next_expiring_at: string|null}|null
	 */
	public static function normalize_breakdown( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$src        = isset( $raw['breakdown'] ) && is_array( $raw['breakdown'] ) ? $raw['breakdown'] : $raw;
		$known_keys = array( 'cash', 'cash_points', 'cash_balance', 'bucket_a', 'gift', 'gift_points', 'gift_balance', 'bucket_b1', 'scoped_promo', 'scoped_promo_points', 'promo_points', 'promo_balance', 'bucket_b2' );
		$found      = false;
		foreach ( $known_keys as $k ) {
			if ( array_key_exists( $k, $src ) ) {
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			return null;
		}

		$exp_t = null;
		foreach ( array( 'next_expiring_at', 'expiring_at' ) as $tk ) {
			if ( isset( $src[ $tk ] ) && is_string( $src[ $tk ] ) && '' !== trim( $src[ $tk ] ) ) {
				$exp_t = trim( $src[ $tk ] );
				break;
			}
		}

		return array(
			'cash'                 => self::first_int( $src, array( 'cash', 'cash_points', 'cash_balance', 'bucket_a' ) ),
			'gift'                 => self::first_int( $src, array( 'gift', 'gift_points', 'gift_balance', 'bucket_b1' ) ),
			'scoped_promo'         => self::first_int( $src, array( 'scoped_promo', 'scoped_promo_points', 'promo_points', 'promo_balance', 'bucket_b2' ) ),
			'next_expiring_amount' => self::first_int( $src, array( 'next_expiring_amount', 'expiring_points' ) ),
			'next_expiring_at'     => $exp_t,
		);
	}

	/**
	 * Format FEFO-ordered breakdown display string.
	 *
	 * @param array<string, mixed> $breakdown Normalized or raw breakdown array.
	 * @return string
	 */
	public static function format_breakdown_text( array $breakdown ): string {
		$norm  = self::normalize_breakdown( $breakdown ) ?? array(
			'cash'                 => 0,
			'gift'                 => 0,
			'scoped_promo'         => 0,
			'next_expiring_amount' => 0,
			'next_expiring_at'     => null,
		);
		$total = $norm['scoped_promo'] + $norm['gift'] + $norm['cash'];
		$parts = array();
		if ( $norm['scoped_promo'] > 0 ) {
			$parts[] = '定向体验 ' . number_format( $norm['scoped_promo'] );
		}
		if ( $norm['gift'] > 0 ) {
			$parts[] = '通用赠送 ' . number_format( $norm['gift'] );
		}
		if ( $norm['cash'] > 0 ) {
			$parts[] = '通用实付 ' . number_format( $norm['cash'] );
		}

		$summary = '可用总积分：' . number_format( $total );
		if ( array() === $parts ) {
			return $summary;
		}
		$detail = '含' . implode( ' + ', $parts );
		if ( ! empty( $norm['next_expiring_at'] ) && is_string( $norm['next_expiring_at'] ) ) {
			$date = substr( trim( $norm['next_expiring_at'] ), 0, 10 );
			if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$detail .= '，最近到期 ' . $date;
			}
		}
		return $summary . '（' . $detail . '）';
	}

	/**
	 * Build standard HTTP 402 shortfall comparison modal payload.
	 *
	 * @param string                           $service_slug     Service slug.
	 * @param int                              $required_points  Points required.
	 * @param array<string, mixed>             $clean_status     Sanitized wallet_status.
	 * @param string                           $topup_url        Validated topup URL.
	 * @param array<int, array<string, mixed>> $fallback_options Equal-footing free/half-price fallback choices.
	 * @return array<string, mixed>
	 */
	public static function build_402(
		string $service_slug,
		int $required_points,
		array $clean_status,
		string $topup_url,
		array $fallback_options = array()
	): array {
		$req       = max( 0, $required_points );
		$avail     = (int) $clean_status['available_for_service'];
		$shortfall = max( 0, $req - $avail );
		$pack      = is_array( $clean_status['recommended_pack'] ) && (int) $clean_status['recommended_pack']['points'] >= $shortfall
			? $clean_status['recommended_pack']
			: self::recommend_pack( $shortfall );

		if ( array() === $fallback_options ) {
			$fallback_options = array(
				array(
					'id'    => 'continue_free_tier',
					'label' => '继续使用免费基础包',
				),
			);
		}

		return array(
			'http_status'      => 402,
			'error_code'       => 'wenpai_insufficient_credits',
			'service_slug'     => $service_slug,
			'required_points'  => $req,
			'available_points' => $avail,
			'shortfall_points' => $shortfall,
			'shortfall_cny'    => round( $shortfall / WalletClient::CURRENCY_RATE, 2 ),
			'currency_rate'    => WalletClient::CURRENCY_RATE,
			'breakdown'        => $clean_status['breakdown'],
			'breakdown_text'   => self::format_breakdown_text( $clean_status['breakdown'] ),
			'recommended_pack' => $pack,
			'topup_url'        => $topup_url,
			'redeem_supported' => true,
			'fallback_options' => array_values( $fallback_options ),
		);
	}

	/**
	 * Validate checkout topup URL strictly against `https://wenpai.net/`.
	 *
	 * @param mixed  $raw      Candidate URL.
	 * @param string $fallback Fallback URL.
	 * @return string
	 */
	public static function sanitize_topup_url( $raw, string $fallback = self::DEFAULT_TOPUP_URL ): string {
		if ( ! is_string( $raw ) ) {
			return $fallback;
		}
		$trimmed = trim( $raw );
		if ( 0 !== strpos( $trimmed, 'https://wenpai.net/' ) && 'https://wenpai.net' !== $trimmed ) {
			return $fallback;
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $trimmed ) : parse_url( $trimmed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline CLI fallback.
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || 'wenpai.net' !== strtolower( (string) ( $parts['host'] ?? '' ) ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $fallback;
		}
		return $trimmed;
	}

	/**
	 * Extract passive credit headers from array, Traversable, ArrayAccess, or Requests dictionary.
	 *
	 * @param mixed $headers HTTP response headers container.
	 * @return array{remaining: int|null, limit: int|null, charged: int|null}|null
	 */
	public static function extract_header_credits( $headers ): ?array {
		$flat = array();
		if ( is_array( $headers ) ) {
			$iter = $headers;
		} elseif ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$all  = $headers->getAll();
			$iter = is_array( $all ) ? $all : array();
		} elseif ( $headers instanceof \Traversable ) {
			$iter = iterator_to_array( $headers );
		} else {
			$iter = array();
		}

		foreach ( $iter as $k => $v ) {
			if ( is_array( $v ) ) {
				$v = reset( $v );
			}
			if ( is_scalar( $v ) ) {
				$flat[ strtolower( trim( (string) $k ) ) ] = trim( (string) $v );
			}
		}

		if ( array() === $flat && $headers instanceof \ArrayAccess ) {
			$probes = array(
				'x-wenpai-credits-remaining',
				'x-wenpai-credits-limit',
				'x-wenpai-credits-charged',
				'x-mind-credits-remaining',
				'x-mind-credits-limit',
				'x-mind-credits-charged',
				'x-wpmind-credits-remaining',
				'x-wpmind-credits-limit',
				'x-wpmind-credits-charged',
			);
			foreach ( $probes as $p ) {
				if ( isset( $headers[ $p ] ) && is_scalar( $headers[ $p ] ) ) {
					$flat[ $p ] = trim( (string) $headers[ $p ] );
				}
			}
		}

		$rem = self::pick_header_int( $flat, array( 'x-wenpai-credits-remaining', 'x-wpmind-credits-remaining', 'x-mind-credits-remaining' ) );
		$lim = self::pick_header_int( $flat, array( 'x-wenpai-credits-limit', 'x-wpmind-credits-limit', 'x-mind-credits-limit' ) );
		$chg = self::pick_header_int( $flat, array( 'x-wenpai-credits-charged', 'x-wpmind-credits-charged', 'x-mind-credits-charged' ) );
		return ( null === $rem && null === $lim && null === $chg ) ? null : array(
			'remaining' => $rem,
			'limit'     => $lim,
			'charged'   => $chg,
		);
	}

	/**
	 * Recommend smallest standard pack covering shortfall (`5000` / `20000` / `80000`).
	 *
	 * @param int $shortfall_points Required additional points.
	 * @return array{sku: string, points: int, price_cny: float}
	 */
	public static function recommend_pack( int $shortfall_points ): array {
		$tiers = array(
			array(
				'sku'       => 'wenpai-credits-5000',
				'points'    => 5000,
				'price_cny' => 5.0,
			),
			array(
				'sku'       => 'wenpai-credits-20000',
				'points'    => 20000,
				'price_cny' => 20.0,
			),
			array(
				'sku'       => 'wenpai-credits-80000',
				'points'    => 80000,
				'price_cny' => 80.0,
			),
		);
		foreach ( $tiers as $tier ) {
			if ( $tier['points'] >= max( 1, $shortfall_points ) ) {
				return $tier;
			}
		}
		return $tiers[2];
	}

	/**
	 * Evaluate L0-L3 balance level state machine from a sanitized wallet_status array.
	 *
	 * @param array<string, mixed> $clean         Sanitized wallet_status.
	 * @param int                  $req           Required points for active operation.
	 * @param int                  $now           Current Unix timestamp.
	 * @param bool                 $low_dismissed Whether L1 notice is snoozed.
	 * @param bool                 $allow_l2_bell Whether L2 72h dedupe permits bell emission.
	 * @return array<string, mixed>
	 */
	public static function evaluate_level( array $clean, int $req, int $now, bool $low_dismissed, bool $allow_l2_bell ): array {
		if ( empty( $clean['configured'] ) ) {
			return self::build_level_row( 'unconfigured', 'NONE', false, null, $req, false, false );
		}

		$avail       = (int) $clean['available_for_service'];
		$commit      = (int) $clean['monthly_commitment'];
		$low_line    = max( 0, (int) $clean['low_balance_threshold'] );
		$days_left   = $clean['estimated_days_left'];
		$grace_until = is_string( $clean['grace_until'] ) ? $clean['grace_until'] : null;
		$grace_ts    = null !== $grace_until ? strtotime( $grace_until ) : false;
		$in_grace    = ( false !== $grace_ts && $grace_ts > $now && ( $grace_ts - $now ) <= WalletClient::GRACE_PERIOD_SECONDS * 2 );

		if ( ( $req > 0 && $avail < $req ) || 'insufficient' === $clean['status'] || $in_grace ) {
			$shortfall = $req > 0 ? max( 0, $req - $avail ) : max( 0, (int) $clean['shortfall_for_monthly'] );
			return self::build_level_row( 'insufficient', 'L3', $in_grace, $grace_until, $shortfall, true, ! $in_grace );
		}
		if ( ( $commit > 0 && $avail < $commit ) || ( is_int( $days_left ) && $days_left < 3 ) ) {
			return self::build_level_row( 'critical', 'L2', false, null, max( 0, $commit - $avail ), true, $allow_l2_bell );
		}
		if ( $avail < max( 2 * $commit, $low_line ) || ( is_int( $days_left ) && $days_left < 7 ) ) {
			return self::build_level_row( 'low', 'L1', false, null, 0, ! $low_dismissed, false );
		}
		return self::build_level_row( 'healthy', 'L0', false, null, 0, false, false );
	}

	/**
	 * Build level evaluation result row.
	 *
	 * @param string      $level     Level slug.
	 * @param string      $tier_code Tier code.
	 * @param bool        $in_grace  In grace flag.
	 * @param string|null $grace     Grace timestamp.
	 * @param int         $shortfall Points shortfall.
	 * @param bool        $inline    Inline notice flag.
	 * @param bool        $bell      Bell alert flag.
	 * @return array<string, mixed>
	 */
	private static function build_level_row( string $level, string $tier_code, bool $in_grace, ?string $grace, int $shortfall, bool $inline, bool $bell ): array {
		return array(
			'level'                     => $level,
			'tier_code'                 => $tier_code,
			'in_grace'                  => $in_grace,
			'grace_until'               => $grace,
			'shortfall'                 => $shortfall,
			'should_show_inline_notice' => $inline,
			'should_notify_bell'        => $bell,
		);
	}

	/**
	 * Pick first non-negative numeric integer from candidate keys.
	 *
	 * @param array<string, mixed> $src  Source array.
	 * @param array<int, string>   $keys Candidate keys.
	 * @return int
	 */
	private static function first_int( array $src, array $keys ): int {
		foreach ( $keys as $k ) {
			if ( isset( $src[ $k ] ) && is_numeric( $src[ $k ] ) ) {
				return max( 0, (int) $src[ $k ] );
			}
		}
		return 0;
	}

	/**
	 * Pick optional non-negative header integer.
	 *
	 * @param array<string, string> $flat Lowercase headers map.
	 * @param array<int, string>    $keys Candidate header names.
	 * @return int|null
	 */
	private static function pick_header_int( array $flat, array $keys ): ?int {
		foreach ( $keys as $k ) {
			if ( isset( $flat[ $k ] ) && '' !== $flat[ $k ] && is_numeric( $flat[ $k ] ) ) {
				return max( 0, (int) $flat[ $k ] );
			}
		}
		return null;
	}
}
