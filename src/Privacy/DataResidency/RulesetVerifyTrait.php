<?php
/**
 * Extracted helper trait for Ruleset.php.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Privacy\DataResidency;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait RulesetVerifyTrait {

	/**
	 * Canonical JSON: UTF-8, dictionary-sorted keys, no extra whitespace.
	 *
	 * List arrays keep document order. Used as the Ed25519 message.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $value Decoded JSON value.
	 * @return string Canonical bytes, or '' when $value cannot be encoded.
	 */
	public static function canonicalize( $value ): string {
		$sorted = self::sort_keys( $value );
		$flags  = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		if ( defined( 'JSON_THROW_ON_ERROR' ) ) {
			$flags |= JSON_THROW_ON_ERROR;
		}
		try {
			$encoded = json_encode( $sorted, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- canonical bytes must not go through wp_json_encode filters.
		} catch ( \JsonException $e ) {
			// Not encodable as canonical JSON (INF/NaN such as a decoded 1e999,
			// malformed UTF-8, nesting deeper than 512). Such a payload cannot
			// carry a valid signature; '' makes verification fail closed.
			unset( $e );
			return '';
		}
		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * Recursively sort object keys; leave JSON arrays in order.
	 *
	 * @param mixed $value Node.
	 * @return mixed
	 */
	private static function sort_keys( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		if ( self::is_list( $value ) ) {
			$out = array();
			foreach ( $value as $item ) {
				$out[] = self::sort_keys( $item );
			}
			return $out;
		}

		ksort( $value, SORT_STRING );
		foreach ( $value as $key => $item ) {
			$value[ $key ] = self::sort_keys( $item );
		}
		return $value;
	}

	/**
	 * PHP 7.4 stand-in for array_is_list().
	 *
	 * @param array<mixed> $value Array.
	 */
	private static function is_list( array $value ): bool {
		if ( array() === $value ) {
			return true;
		}
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Read, verify, and keep the document. Failed verify leaves an empty table.
	 */
	private function load(): void {
		if ( ! is_readable( $this->path ) ) {
			return;
		}

		$raw = file_get_contents( $this->path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local shipped ruleset, not a remote URL.
		if ( ! is_string( $raw ) || '' === $raw ) {
			return;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return;
		}

		$signature = isset( $decoded['signature'] ) && is_string( $decoded['signature'] ) ? $decoded['signature'] : '';
		unset( $decoded['signature'] );

		if ( ! $this->require_signature ) {
			$this->document = $decoded;
			$this->verified = false;
			return;
		}

		if ( '' === $signature || ! $this->verify( $decoded, $signature ) ) {
			return;
		}

		$this->document = $decoded;
		$this->verified = true;
	}

	/**
	 * Verify Ed25519 over the canonical payload.
	 *
	 * When the payload has a non-empty `kid`, the matching public key is used.
	 * Unknown kid fails closed. Missing kid uses the constructor public key.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $payload   Document without signature.
	 * @param string               $signature Base64 signature.
	 * @return bool
	 */
	private function verify( array $payload, string $signature ): bool {
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}

		$public_key = $this->resolve_public_key( $payload );
		if ( '' === $public_key ) {
			return false;
		}

		try {
			$pk  = sodium_base642bin( $public_key, SODIUM_BASE64_VARIANT_ORIGINAL );
			$sig = sodium_base642bin( $signature, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \SodiumException $e ) {
			unset( $e );
			return false;
		}

		$message = self::canonicalize( $payload );
		if ( '' === $message
			|| SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pk )
			|| SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) ) {
			return false;
		}

		return sodium_crypto_sign_verify_detached( $sig, $message, $pk );
	}

	/**
	 * Public key for this payload: kid map when `kid` is present, else constructor key.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $payload Document without signature.
	 * @return string Base64 public key, or empty (verification fails) when none is configured.
	 */
	private function resolve_public_key( array $payload ): string {
		if ( ! isset( $payload['kid'] ) || ! is_string( $payload['kid'] ) || '' === $payload['kid'] ) {
			return $this->public_key;
		}

		if ( ! isset( $this->keys_by_kid[ $payload['kid'] ] ) ) {
			return '';
		}

		return $this->keys_by_kid[ $payload['kid'] ];
	}

	/**
	 * Whether $host matches one rule.
	 *
	 * @param string               $host Request host (lowercase).
	 * @param array<string, mixed> $rule Rule.
	 */
	private function host_matches( string $host, array $rule ): bool {
		$needle = isset( $rule['host'] ) && is_string( $rule['host'] ) ? strtolower( $rule['host'] ) : '';
		if ( '' === $needle ) {
			return false;
		}
		if ( '*' === $needle ) {
			return true;
		}

		$match = isset( $rule['match'] ) && is_string( $rule['match'] ) ? $rule['match'] : 'exact';
		if ( 'suffix' === $match ) {
			return $host === $needle || substr( $host, -strlen( '.' . $needle ) ) === '.' . $needle;
		}

		return $host === $needle;
	}

	/**
	 * Normalize a host/match pair.
	 *
	 * @param array<string, mixed> $rule Raw rule.
	 * @return array{host: string, match: string}
	 */
	private function normalize_host_rule( array $rule ): array {
		$host  = isset( $rule['host'] ) && is_string( $rule['host'] ) ? strtolower( $rule['host'] ) : '';
		$match = isset( $rule['match'] ) && is_string( $rule['match'] ) ? $rule['match'] : 'exact';
		if ( 'suffix' !== $match ) {
			$match = 'exact';
		}

		return array(
			'host'  => $host,
			'match' => $match,
		);
	}

	/**
	 * Dedup key for a host rule.
	 *
	 * @param array<string, mixed> $rule Rule.
	 */
	private function host_key( array $rule ): string {
		$host  = isset( $rule['host'] ) && is_string( $rule['host'] ) ? strtolower( $rule['host'] ) : '';
		$match = isset( $rule['match'] ) && is_string( $rule['match'] ) ? $rule['match'] : 'exact';

		return $host . "\0" . $match;
	}

	/**
	 * C-tier catch-all when present.
	 *
	 * @return array<string, mixed>|null
	 */
	private function first_wildcard() {
		$rules = isset( $this->document['tiers']['C'] ) && is_array( $this->document['tiers']['C'] )
			? $this->document['tiers']['C']
			: array();
		foreach ( $rules as $rule ) {
			if ( is_array( $rule ) && isset( $rule['host'] ) && '*' === $rule['host'] ) {
				return $rule;
			}
		}
		return null;
	}
}
