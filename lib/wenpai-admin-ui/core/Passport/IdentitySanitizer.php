<?php
/**
 * Allowlist sanitizers and helpers for WenPai Passport service slugs, labels, scopes, and UUIDs.
 *
 * @package WenPai\PluginCore\Passport
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Passport;

use WenPai\PluginCore\Wallet\WalletStatusParser;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Stateless allowlist sanitizers for PassportClient.
 */
final class IdentitySanitizer {

	public const NETWORK_ONLY_SERVICES = array( 'wpbridge', 'wpbee' );

	/**
	 * Validate a canonical lowercase service slug (`^[a-z0-9][a-z0-9_-]{0,63}$`).
	 *
	 * @param string $slug Candidate service slug.
	 * @return string Validated slug or '' when invalid.
	 */
	public static function validate_strict_slug( string $slug ): string {
		return 1 === preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug ) ? $slug : '';
	}

	/**
	 * Normalize and validate a service slug.
	 *
	 * @param string $slug Raw service slug.
	 * @return string
	 */
	public static function sanitize_service_slug( string $slug ): string {
		return self::validate_strict_slug( strtolower( trim( $slug ) ) );
	}

	/**
	 * Whether $slug requires `manage_network_options` on Multisite.
	 *
	 * @param string $slug Canonical service slug.
	 * @return bool
	 */
	public static function is_network_only_service( string $slug ): bool {
		return in_array( $slug, self::NETWORK_ONLY_SERVICES, true );
	}

	/**
	 * Sanitize `account_label` so raw emails, tokens, and control characters never leak.
	 *
	 * @param mixed $raw Candidate account label.
	 * @return string
	 */
	public static function sanitize_account_label( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$clean = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', '', $raw ) );
		if ( '' === $clean || false !== strpos( $clean, '@' ) || 1 === preg_match( '/\b(?:wpw_|wmc_|sk-)[a-z0-9_-]+/i', $clean ) ) {
			return '';
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, 64, 'UTF-8' ) : substr( $clean, 0, 64 );
	}

	/**
	 * Sanitize site_uuid string.
	 *
	 * @param mixed $raw Raw site UUID.
	 * @return string
	 */
	public static function sanitize_site_uuid( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$clean = trim( $raw );
		return 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]{7,95}$/', $clean ) ? $clean : '';
	}

	/**
	 * Sanitize requested or returned token scopes into a deduplicated list.
	 *
	 * @param mixed $raw Raw scopes array.
	 * @return array<int, string>
	 */
	public static function sanitize_scopes( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$clean = array();
		foreach ( $raw as $item ) {
			if ( is_string( $item ) ) {
				$scope = trim( $item );
				if ( '' !== $scope && 1 === preg_match( '/^[a-zA-Z0-9:._-]{1,64}$/', $scope ) ) {
					$clean[] = $scope;
				}
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * Build non-sensitive token prefix (max 16 chars, never exposing full secret).
	 *
	 * @param string $token           Full token.
	 * @param string $explicit_prefix Optional explicit prefix from WPCY.
	 * @return string
	 */
	public static function build_token_prefix( string $token, string $explicit_prefix = '' ): string {
		$candidate = trim( $explicit_prefix );
		if ( '' !== $candidate && strlen( $candidate ) < strlen( $token ) && strlen( $candidate ) <= 24 ) {
			return $candidate;
		}
		$trimmed = trim( $token );
		return '' === $trimmed ? '' : substr( $trimmed, 0, min( 16, max( 4, (int) floor( strlen( $trimmed ) / 2 ) ) ) );
	}

	/**
	 * Sanitize token issuance response metadata, unconditionally stripping any plaintext `token`/`secret`.
	 *
	 * @param array<string, mixed> $raw          Raw issuance response from wenpai_request_service_token.
	 * @param string               $service_slug Bound service slug.
	 * @return array<string, mixed>
	 */
	public static function sanitize_issued_metadata( array $raw, string $service_slug ): array {
		$cred_id    = isset( $raw['credential_id'] ) && is_string( $raw['credential_id'] ) ? (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $raw['credential_id'] ) : '';
		$raw_token  = isset( $raw['token'] ) && is_string( $raw['token'] ) ? $raw['token'] : '';
		$raw_prefix = isset( $raw['prefix'] ) && is_string( $raw['prefix'] ) ? $raw['prefix'] : '';
		$prefix     = '' !== $raw_prefix ? substr( (string) preg_replace( '/[^A-Za-z0-9_-]/', '', $raw_prefix ), 0, 24 ) : self::build_token_prefix( $raw_token );
		$expires_at = isset( $raw['expires_at'] ) && is_string( $raw['expires_at'] ) && '' !== trim( $raw['expires_at'] ) ? trim( $raw['expires_at'] ) : null;
		$cap        = isset( $raw['monthly_cap_points'] ) && is_numeric( $raw['monthly_cap_points'] ) ? max( 0, (int) $raw['monthly_cap_points'] ) : null;

		return array(
			'credential_id'      => $cred_id,
			'service_slug'       => $service_slug,
			'prefix'             => $prefix,
			'scopes'             => self::sanitize_scopes( isset( $raw['scopes'] ) ? $raw['scopes'] : array() ),
			'expires_at'         => $expires_at,
			'monthly_cap_points' => $cap,
			'wallet_status'      => WalletStatusParser::sanitize_status( isset( $raw['wallet_status'] ) ? $raw['wallet_status'] : null, $service_slug ),
		);
	}

	/**
	 * Extract token from legacy `wenpai_sign_cloud_request` filter payload.
	 *
	 * @param mixed $signed Filter return value.
	 * @return string
	 */
	public static function extract_legacy_sign_token( $signed ): string {
		if ( is_string( $signed ) ) {
			return trim( $signed );
		}
		if ( ! is_array( $signed ) ) {
			return '';
		}
		if ( isset( $signed['token'] ) && is_string( $signed['token'] ) && '' !== trim( $signed['token'] ) ) {
			return trim( $signed['token'] );
		}
		$headers = isset( $signed['headers'] ) && is_array( $signed['headers'] ) ? $signed['headers'] : array();
		foreach ( $headers as $k => $v ) {
			if ( 'authorization' === strtolower( (string) $k ) && is_string( $v ) && 1 === preg_match( '/^Bearer\s+(.+)$/i', trim( $v ), $m ) ) {
				return trim( $m[1] );
			}
		}
		return '';
	}

	/**
	 * Generate RFC 4122 UUIDv4.
	 *
	 * @return string
	 */
	public static function generate_uuid_v4(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		$hex      = bin2hex( $bytes );
		return sprintf( '%s-%s-%s-%s-%s', substr( $hex, 0, 8 ), substr( $hex, 8, 4 ), substr( $hex, 12, 4 ), substr( $hex, 16, 4 ), substr( $hex, 20, 12 ) );
	}
}
