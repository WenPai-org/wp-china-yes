<?php
/**
 * Ed25519 signature and schema verifier for admincdn.mirror-manifest/v1.
 *
 * Strictly aligned with admincdn M1 golden verifier (canonical UTF-8 JSON,
 * Gregorian UTC calendar bounds, sub-second TTL comparisons, and keyring window checks).
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\PublicAssets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verifies signed admincdn mirror manifests fail-closed.
 */
final class ManifestVerifier {

	use ManifestVerifierHelpersTrait;

	/**
	 * Supported manifest schema identifier.
	 */
	public const SCHEMA = 'admincdn.mirror-manifest/v1';

	/**
	 * Detached Ed25519 signature prefix.
	 */
	public const SIG_PREFIX = 'ed25519:'; // wenpai-lint-disable-line copy-hard-bans.

	/**
	 * Maximum allowed clock skew in seconds for future issuedAt timestamps.
	 */
	public const MAX_FUTURE_SKEW_SECONDS = 300;

	/**
	 * Allowed class health states.
	 *
	 * @var list<string>
	 */
	public const HEALTH_STATES = array( 'ok', 'degraded', 'down' );

	/**
	 * Built-in production Ed25519 trust keyring for admincdn.mirror-manifest/v1.
	 *
	 * Production key provisioned on updates.wenpai.net (2026-11-26); private half
	 * never leaves the signing host. Only public keys belong in this map.
	 *
	 * @since 4.1.0
	 * @var array<string, array{keyId: string, publicKeyB64: string, status: string, notBefore?: string, notAfter?: string}>
	 */
	public const DEFAULT_KEYRING = array(
		'ed25519-2026-11' => array( // wenpai-lint-disable-line copy-hard-bans.
			'keyId'        => 'ed25519-2026-11', // wenpai-lint-disable-line copy-hard-bans.
			'publicKeyB64' => 'NjI6q59iLFO72n6J+KhIeJbPTbVP6KUBVV2W5IjJOoo=',
			'status'       => 'active',
			'notBefore'    => '2026-11-01T00:00:00Z',
		),
	);

	/**
	 * Return the built-in production keyring map (`keyId => entry`).
	 *
	 * @since 4.1.0
	 *
	 * @return array<string, array{keyId: string, publicKeyB64: string, status: string, notBefore?: string, notAfter?: string}>
	 */
	public static function default_keyring(): array {
		return self::DEFAULT_KEYRING;
	}

	/**
	 * Verify a decoded manifest and return a structured result.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed       $payload     Decoded JSON object (stdClass recommended) or map.
	 * @param mixed       $keyring     Keyring object/map or `keys` map (`keyId => entry`); null uses DEFAULT_KEYRING.
	 * @param string|null $eval_now    Optional UTC RFC3339 evaluation timestamp.
	 * @param bool        $enforce_ttl Whether to enforce issuedAt + ttl expiry against eval_now/current UTC.
	 * @return array{ok: bool, code: string, detail: string}
	 */
	public static function verify_detailed( $payload, $keyring = null, ?string $eval_now = null, bool $enforce_ttl = false ): array {
		if ( ! is_object( $payload ) && ( ! is_array( $payload ) || self::is_list( $payload ) ) ) {
			return self::fail( 'invalid_payload', 'Manifest must be a JSON object.' );
		}

		$obj        = is_object( $payload ) ? clone $payload : self::array_to_object( $payload );
		$vars       = get_object_vars( $obj );
		$schema_err = self::validate_schema( $obj );
		if ( null !== $schema_err ) {
			return $schema_err;
		}

		$key_id = isset( $vars['keyId'] ) && is_string( $vars['keyId'] ) ? $vars['keyId'] : '';
		if ( '' === $key_id ) {
			return self::fail( 'missing_keyid', 'Missing or empty keyId.' );
		}

		$sig_raw = isset( $vars['sig'] ) && is_string( $vars['sig'] ) ? $vars['sig'] : '';
		$sig_bin = self::decode_signature( $sig_raw );
		if ( null === $sig_bin ) {
			return self::fail( 'malformed_sig', 'Signature must match ed25519:<88-char-base64>.' ); // wenpai-lint-disable-line copy-hard-bans.
		}

		$keys = self::normalize_keyring( null === $keyring ? self::DEFAULT_KEYRING : $keyring );
		if ( ! isset( $keys[ $key_id ] ) ) {
			return self::fail( 'unknown_key', 'Unknown keyId: ' . $key_id );
		}

		$key_entry = $keys[ $key_id ];
		$status    = isset( $key_entry['status'] ) && is_string( $key_entry['status'] ) ? $key_entry['status'] : '';
		if ( 'revoked' === $status ) {
			return self::fail( 'revoked_key', 'Key is revoked: ' . $key_id );
		}
		if ( 'active' !== $status && 'retiring' !== $status ) {
			return self::fail( 'invalid_key_status', 'Unsupported key status: ' . $status );
		}

		$issued_at = isset( $vars['issuedAt'] ) && is_string( $vars['issuedAt'] ) ? $vars['issuedAt'] : '';
		$issued_ts = self::parse_utc_timestamp( $issued_at );
		if ( null === $issued_ts ) {
			return self::fail( 'invalid_timestamp', 'Invalid issuedAt UTC timestamp.' );
		}

		if ( null !== $eval_now ) {
			$now_ts = self::parse_utc_timestamp( $eval_now );
			if ( null === $now_ts ) {
				return self::fail( 'invalid_eval_now', 'Invalid evaluation UTC timestamp.' );
			}
		} elseif ( $enforce_ttl ) {
			$now_ts = array( time(), 0 );
		} else {
			$now_ts = $issued_ts;
		}

		if ( ! self::key_in_window( $key_entry, $now_ts ) ) {
			return self::fail( 'key_outside_window', 'Signing key is outside validity window.' );
		}

		$pub_b64 = isset( $key_entry['publicKeyB64'] ) && is_string( $key_entry['publicKeyB64'] ) ? $key_entry['publicKeyB64'] : '';
		$pub_bin = self::decode_base64_exact( $pub_b64, defined( 'SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES' ) ? SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES : 32 );
		if ( null === $pub_bin ) {
			return self::fail( 'malformed_public_key', 'Invalid Ed25519 public key encoding.' ); // wenpai-lint-disable-line copy-hard-bans.
		}

		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return self::fail( 'missing_sodium', 'Sodium extension is required for Ed25519 verification.' ); // wenpai-lint-disable-line copy-hard-bans.
		}

		$unsigned = clone $obj;
		unset( $unsigned->sig );
		$canonical = self::canonical_json( $unsigned );
		if ( '' === $canonical ) {
			return self::fail( 'canonicalization_failed', 'Failed to encode canonical JSON.' );
		}

		if ( ! sodium_crypto_sign_verify_detached( $sig_bin, $canonical, $pub_bin ) ) {
			return self::fail( 'invalid_signature', 'Ed25519 detached signature mismatch.' ); // wenpai-lint-disable-line copy-hard-bans.
		}

		if ( $enforce_ttl ) {
			$max_future = self::add_seconds_ts( $now_ts, self::MAX_FUTURE_SKEW_SECONDS );
			if ( self::compare_ts( $issued_ts, $max_future ) > 0 ) {
				return self::fail( 'future_issued_at', 'Manifest issuedAt exceeds clock skew limit.' );
			}

			$ttl        = isset( $obj->ttl ) && is_int( $obj->ttl ) ? $obj->ttl : 0;
			$expires_ts = self::add_seconds_ts( $issued_ts, $ttl );
			if ( self::compare_ts( $now_ts, $expires_ts ) > 0 ) {
				return self::fail( 'expired', 'Manifest TTL has elapsed.' );
			}
		}

		return array(
			'ok'     => true,
			'code'   => 'ok',
			'detail' => '',
		);
	}

	/**
	 * Verify a decoded manifest as a boolean.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed       $payload     Decoded JSON object or map.
	 * @param mixed       $keyring     Keyring object/map or `keys` map; null uses DEFAULT_KEYRING.
	 * @param string|null $eval_now    Optional UTC RFC3339 evaluation timestamp.
	 * @param bool        $enforce_ttl Whether to enforce TTL expiry.
	 */
	public static function verify( $payload, $keyring = null, ?string $eval_now = null, bool $enforce_ttl = false ): bool {
		$res = self::verify_detailed( $payload, $keyring, $eval_now, $enforce_ttl );
		return $res['ok'];
	}

	/**
	 * Encode canonical UTF-8 JSON with sorted object keys and preserved array order.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $value Value to canonicalize.
	 */
	public static function canonical_json( $value ): string {
		$sorted = self::sort_for_canonical( $value );
		$flags  = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		if ( defined( 'JSON_THROW_ON_ERROR' ) ) {
			$flags |= JSON_THROW_ON_ERROR;
		}
		try {
			$encoded = json_encode( $sorted, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- canonical bytes must not pass through wp_json_encode filters.
		} catch ( \Throwable $e ) {
			unset( $e );
			return '';
		}
		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * Parse strict RFC3339 UTC timestamp into [epoch_seconds, frac9].
	 *
	 * Rejects non-UTC offsets, invalid calendar dates (e.g. Feb 30, non-leap Feb 29),
	 * leap seconds (:60), and trailing dots without fractional digits.
	 *
	 * @since 4.1.0
	 *
	 * @param string $ts UTC RFC3339 timestamp.
	 * @return array{0: int, 1: int}|null
	 */
	public static function parse_utc_timestamp( string $ts ): ?array {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d+))?Z\z/', $ts, $m ) ) {
			return null;
		}

		$year  = (int) $m[1];
		$month = (int) $m[2];
		$day   = (int) $m[3];
		$hour  = (int) $m[4];
		$min   = (int) $m[5];
		$sec   = (int) $m[6];
		$frac  = $m[7] ?? '';

		if ( ! checkdate( $month, $day, $year ) ) {
			return null;
		}
		if ( $hour > 23 || $min > 59 || $sec > 59 ) {
			return null;
		}

		$epoch = gmmktime( $hour, $min, $sec, $month, $day, $year );
		if ( false === $epoch ) {
			return null;
		}

		$frac9 = '' === $frac ? 0 : (int) substr( str_pad( $frac, 9, '0', STR_PAD_RIGHT ), 0, 9 );
		return array( $epoch, $frac9 );
	}

	/**
	 * Compare two [epoch_seconds, frac9] tuples.
	 *
	 * @param array{0: int, 1: int} $a Left tuple.
	 * @param array{0: int, 1: int} $b Right tuple.
	 */
	public static function compare_ts( array $a, array $b ): int {
		if ( $a[0] !== $b[0] ) {
			return $a[0] < $b[0] ? -1 : 1;
		}
		if ( $a[1] !== $b[1] ) {
			return $a[1] < $b[1] ? -1 : 1;
		}
		return 0;
	}

	/**
	 * Add integer seconds to a [epoch_seconds, frac9] tuple.
	 *
	 * @param array{0: int, 1: int} $ts      Timestamp tuple.
	 * @param int                   $seconds Seconds offset.
	 * @return array{0: int, 1: int}
	 */
	public static function add_seconds_ts( array $ts, int $seconds ): array {
		return array( $ts[0] + $seconds, $ts[1] );
	}
}
