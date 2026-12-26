<?php
/**
 * Extracted helper trait for ManifestVerifier.php.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\PublicAssets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ManifestVerifierHelpersTrait {

	/**
	 * Validate structural requirements of admincdn.mirror-manifest/v1.
	 *
	 * @param \stdClass $obj Manifest object.
	 * @return array{ok: bool, code: string, detail: string}|null
	 */
	private static function validate_schema( \stdClass $obj ): ?array {
		$vars = get_object_vars( $obj );
		if ( ! isset( $vars['schema'] ) || self::SCHEMA !== $vars['schema'] ) {
			return self::fail( 'invalid_schema', 'Schema must equal ' . self::SCHEMA );
		}
		if ( ! isset( $vars['version'] ) || ! is_int( $vars['version'] ) || $vars['version'] < 1 ) {
			return self::fail( 'invalid_schema', 'Manifest version must be a positive integer.' );
		}
		if ( ! isset( $vars['ttl'] ) || ! is_int( $vars['ttl'] ) || $vars['ttl'] < 1 ) {
			return self::fail( 'invalid_schema', 'Manifest ttl must be a positive integer.' );
		}
		if ( ! isset( $vars['killSwitch'] ) || ! is_bool( $vars['killSwitch'] ) ) {
			return self::fail( 'invalid_schema', 'Manifest killSwitch must be boolean.' );
		}
		if ( ! isset( $vars['classes'] ) || ! is_object( $vars['classes'] ) ) {
			return self::fail( 'invalid_schema', 'Manifest classes must be an object.' );
		}

		foreach ( get_object_vars( $vars['classes'] ) as $cls_name => $cls_val ) {
			if ( ! is_object( $cls_val ) ) {
				return self::fail( 'invalid_schema', 'Class entry must be an object: ' . $cls_name );
			}
			$cls_vars = get_object_vars( $cls_val );
			if ( ! isset( $cls_vars['state'] ) || ! in_array( $cls_vars['state'], self::HEALTH_STATES, true ) ) {
				return self::fail( 'invalid_schema', 'Invalid state on class: ' . $cls_name );
			}
			if ( ! isset( $cls_vars['primary'] ) || ! is_string( $cls_vars['primary'] ) || 1 !== preg_match( '/^https?:\/\/\S+$/', $cls_vars['primary'] ) ) {
				return self::fail( 'invalid_schema', 'Invalid primary URL on class: ' . $cls_name );
			}
			if ( ! isset( $cls_vars['clientFallbacks'] ) || ! is_array( $cls_vars['clientFallbacks'] ) ) {
				return self::fail( 'invalid_schema', 'clientFallbacks must be an array on class: ' . $cls_name );
			}
			foreach ( $cls_vars['clientFallbacks'] as $fb ) {
				if ( ! is_string( $fb ) || 1 !== preg_match( '/^https?:\/\/\S+$/', $fb ) ) {
					return self::fail( 'invalid_schema', 'Invalid clientFallback URL on class: ' . $cls_name );
				}
			}
			if ( 'wpstatic' === (string) $cls_name ) {
				$wpstatic_host = function_exists( 'wp_parse_url' )
					? wp_parse_url( $cls_vars['primary'], PHP_URL_HOST )
					: parse_url( $cls_vars['primary'], PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap may not load WordPress.
				if ( ! is_string( $wpstatic_host ) || 'wpstatic.admincdn.com' !== strtolower( $wpstatic_host ) ) {
					return self::fail( 'invalid_schema', 'wpstatic primary must use wpstatic.admincdn.com.' );
				}
				foreach ( $cls_vars['clientFallbacks'] as $wpstatic_fb ) {
					$fb_host = function_exists( 'wp_parse_url' )
						? wp_parse_url( $wpstatic_fb, PHP_URL_HOST )
						: parse_url( $wpstatic_fb, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap may not load WordPress.
					if ( ! is_string( $fb_host ) || ! in_array( strtolower( $fb_host ), AssetMap::WPSTATIC_BACKUP_HOSTS, true ) ) {
						return self::fail( 'invalid_schema', 'wpstatic clientFallbacks may only use owned backup hosts.' );
					}
				}
			}
		}

		return null;
	}

	/**
	 * Normalize keyring input into keyId => associative array.
	 *
	 * @param mixed $keyring Raw keyring wrapper or keys map.
	 * @return array<string, array<string, mixed>>
	 */
	private static function normalize_keyring( $keyring ): array {
		if ( is_object( $keyring ) ) {
			$vars = get_object_vars( $keyring );
			if ( isset( $vars['keys'] ) && ( is_object( $vars['keys'] ) || is_array( $vars['keys'] ) ) ) {
				$keyring = $vars['keys'];
			} else {
				$keyring = $vars;
			}
		} elseif ( is_array( $keyring ) && isset( $keyring['keys'] ) && ( is_array( $keyring['keys'] ) || is_object( $keyring['keys'] ) ) ) {
			$keyring = $keyring['keys'];
		}

		if ( is_object( $keyring ) ) {
			$keyring = get_object_vars( $keyring );
		}
		if ( ! is_array( $keyring ) ) {
			return array();
		}

		$out = array();
		foreach ( $keyring as $k => $entry ) {
			if ( is_object( $entry ) ) {
				$entry = get_object_vars( $entry );
			}
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$id = isset( $entry['keyId'] ) && is_string( $entry['keyId'] ) ? $entry['keyId'] : (string) $k;
			if ( '' !== $id ) {
				$out[ $id ] = $entry;
			}
		}

		return $out;
	}

	/**
	 * Check whether key notBefore/notAfter bounds cover evaluation timestamp.
	 *
	 * @param array<string, mixed>  $key_entry Normalized keyring entry.
	 * @param array{0: int, 1: int} $now_ts    Evaluation timestamp tuple.
	 */
	private static function key_in_window( array $key_entry, array $now_ts ): bool {
		if ( isset( $key_entry['notBefore'] ) && is_string( $key_entry['notBefore'] ) && '' !== $key_entry['notBefore'] ) {
			$nb = self::parse_utc_timestamp( $key_entry['notBefore'] );
			if ( null === $nb || self::compare_ts( $now_ts, $nb ) < 0 ) {
				return false;
			}
		}
		if ( isset( $key_entry['notAfter'] ) && is_string( $key_entry['notAfter'] ) && '' !== $key_entry['notAfter'] ) {
			$na = self::parse_utc_timestamp( $key_entry['notAfter'] );
			if ( null === $na || self::compare_ts( $now_ts, $na ) > 0 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Decode ed25519:<base64> signature strictly.
	 *
	 * @param string $sig Raw signature string.
	 */
	private static function decode_signature( string $sig ): ?string {
		if ( 1 !== preg_match( '/^ed25519:([A-Za-z0-9+\/]{86}==)$/', $sig, $m ) ) { // wenpai-lint-disable-line copy-hard-bans.
			return null;
		}
		$sig_len = defined( 'SODIUM_CRYPTO_SIGN_BYTES' ) ? SODIUM_CRYPTO_SIGN_BYTES : 64;
		return self::decode_base64_exact( $m[1], $sig_len );
	}

	/**
	 * Strictly decode Base64 with roundtrip check and exact byte length.
	 *
	 * @param string $b64            Base64 string.
	 * @param int    $expected_bytes Expected decoded length.
	 */
	private static function decode_base64_exact( string $b64, int $expected_bytes ): ?string {
		if ( '' === $b64 || ! function_exists( 'sodium_base642bin' ) ) {
			return null;
		}
		try {
			$bin = sodium_base642bin( $b64, SODIUM_BASE64_VARIANT_ORIGINAL );
		} catch ( \Throwable $e ) {
			unset( $e );
			return null;
		}
		if ( strlen( $bin ) !== $expected_bytes ) {
			return null;
		}
		if ( sodium_bin2base64( $bin, SODIUM_BASE64_VARIANT_ORIGINAL ) !== $b64 ) {
			return null;
		}
		return $bin;
	}

	/**
	 * Recursively sort object properties for canonical JSON while preserving list order.
	 *
	 * @param mixed $value Node.
	 * @return mixed
	 */
	private static function sort_for_canonical( $value ) {
		if ( is_object( $value ) ) {
			$vars = get_object_vars( $value );
			ksort( $vars, SORT_STRING );
			$sorted = new \stdClass();
			foreach ( $vars as $k => $v ) {
				$sorted->$k = self::sort_for_canonical( $v );
			}
			return $sorted;
		}
		if ( is_array( $value ) ) {
			if ( self::is_list( $value ) ) {
				$out = array();
				foreach ( $value as $item ) {
					$out[] = self::sort_for_canonical( $item );
				}
				return $out;
			}
			ksort( $value, SORT_STRING );
			$sorted = new \stdClass();
			foreach ( $value as $k => $v ) {
				$key          = (string) $k;
				$sorted->$key = self::sort_for_canonical( $v );
			}
			return $sorted;
		}
		return $value;
	}

	/**
	 * Convert associative arrays recursively to stdClass while preserving lists.
	 *
	 * @param array<mixed> $arr Input array.
	 */
	private static function array_to_object( array $arr ): \stdClass {
		$obj = new \stdClass();
		foreach ( $arr as $k => $v ) {
			$key = (string) $k;
			if ( is_array( $v ) && ! self::is_list( $v ) ) {
				$obj->$key = self::array_to_object( $v );
			} elseif ( is_array( $v ) ) {
				$obj->$key = array_map(
					static function ( $item ) {
						return is_array( $item ) && ! self::is_list( $item ) ? self::array_to_object( $item ) : $item;
					},
					$v
				);
			} else {
				$obj->$key = $v;
			}
		}
		return $obj;
	}

	/**
	 * PHP 8.0-compatible array_is_list() check.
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
	 * Build failure tuple.
	 *
	 * @param string $code   Error code.
	 * @param string $detail Human-readable detail.
	 * @return array{ok: bool, code: string, detail: string}
	 */
	private static function fail( string $code, string $detail ): array {
		return array(
			'ok'     => false,
			'code'   => $code,
			'detail' => $detail,
		);
	}
}
