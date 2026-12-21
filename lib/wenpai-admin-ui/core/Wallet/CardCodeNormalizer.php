<?php
/**
 * Schema v16 Crockford Base32 recharge card normalizer, validator, masker, and redeem formatter.
 *
 * @package WenPai\PluginCore\Wallet
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Wallet;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Stateless Crockford Base32 card code normalizer, masker, and redeem response formatter.
 */
final class CardCodeNormalizer {

	/**
	 * Normalize user-entered recharge card code into canonical `WP-<KIND>-XXXX-XXXX-XXXX`.
	 *
	 * @param string $raw Raw user input.
	 * @return string Canonical code, or '' when invalid.
	 */
	public static function normalize( string $raw ): string {
		$upper   = strtoupper( trim( $raw ) );
		$compact = (string) preg_replace( '/[\s\-_\x{2010}-\x{2015}\x{2212}\x{FF0D}\x{3000}]+/u', '', $upper );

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

		return sprintf( 'WP-%s-%s-%s-%s', $kind, substr( $body, 0, 4 ), substr( $body, 4, 4 ), substr( $body, 8, 4 ) );
	}

	/**
	 * Check whether raw or canonical card code is valid under Schema v16 Crockford Base32.
	 *
	 * @param string $code Raw or canonical card code.
	 * @return bool
	 */
	public static function is_valid( string $code ): bool {
		return '' !== self::normalize( $code );
	}

	/**
	 * Extract non-secret card kind ('CASH' | 'GIFT' | 'PROMO'), or '' when invalid.
	 *
	 * @param string $code Raw or canonical card code.
	 * @return string
	 */
	public static function kind( string $code ): string {
		$canonical = self::normalize( $code );
		return 1 === preg_match( '/^WP-(CASH|GIFT|PROMO)-/', $canonical, $matches ) ? $matches[1] : '';
	}

	/**
	 * Mask a card code into safe display hint `WP-<KIND>-****-XXXX` (or `WP-***` if invalid).
	 *
	 * @param string $code Raw or canonical card code.
	 * @return string
	 */
	public static function mask( string $code ): string {
		$canonical = self::normalize( $code );
		if ( '' === $canonical ) {
			return 'WP-***';
		}
		$parts = explode( '-', $canonical );
		return 'WP-' . $parts[1] . '-****-' . $parts[4];
	}

	/**
	 * Format sanitized card redemption response without retaining raw card secrets.
	 *
	 * @param array<string, mixed> $raw              Raw redeem response.
	 * @param string               $canonical        Canonical normalized card code.
	 * @param array<string, mixed> $sanitized_wallet Sanitized wallet_status snapshot.
	 * @return array<string, mixed>
	 */
	public static function format_redeem_result( array $raw, string $canonical, array $sanitized_wallet ): array {
		$kind           = self::kind( $canonical );
		$breakdown      = WalletStatusParser::normalize_breakdown( $sanitized_wallet );
		$default_bucket = 'CASH' === $kind ? 'cash' : ( 'GIFT' === $kind ? 'gift' : 'scoped_promo' );

		return array(
			'redeemed'              => ! array_key_exists( 'redeemed', $raw ) || ! empty( $raw['redeemed'] ),
			'card_kind'             => $kind,
			'code_hint'             => self::mask( $canonical ),
			'points_added'          => isset( $raw['points_added'] ) && is_numeric( $raw['points_added'] ) ? max( 0, (int) $raw['points_added'] ) : 0,
			'bucket_type'           => isset( $raw['bucket_type'] ) && is_string( $raw['bucket_type'] ) ? trim( $raw['bucket_type'] ) : $default_bucket,
			'available_for_service' => (int) $sanitized_wallet['available_for_service'],
			'breakdown'             => $breakdown,
			'breakdown_text'        => null !== $breakdown ? WalletStatusParser::format_breakdown_text( $breakdown ) : '',
			'wallet_status'         => $sanitized_wallet,
		);
	}
}
