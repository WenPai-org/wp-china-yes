<?php
/**
 * Canonical HMAC-SHA256 replay-protected request signer and Bearer header builder.
 *
 * Byte-for-byte compatible with wp-china-yes ProvisioningHttpTrait and
 * license.wenpai.net Schema v16 authentication.
 *
 * @package WenPai\PluginCore\Http
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Http;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Builds canonical HMAC-SHA256 signed headers, Bearer headers, and deterministic idempotency keys.
 */
final class SignedRequestBuilder {

	/**
	 * Build replay-protected HMAC-SHA256 headers matching ProvisioningHttpTrait.
	 *
	 * Canonical string:
	 * `"{$method}\n{$path}\n{$timestamp}\n{$nonce}\n" . hash( 'sha256', $payload )`
	 *
	 * @param string      $method          HTTP method (e.g. 'POST' or 'GET').
	 * @param string      $url             Absolute target URL.
	 * @param string      $payload         Raw JSON body string ('' for GET).
	 * @param string      $site_uuid       Site UUID.
	 * @param string      $site_credential Plaintext site grant credential.
	 * @param string|null $idempotency_key Optional custom Idempotency-Key.
	 * @param string|null $request_id      Optional X-Request-Id override.
	 * @param int|null    $timestamp       Optional Unix timestamp override (for deterministic unit tests).
	 * @param string|null $nonce           Optional 32-hex nonce override (for deterministic unit tests).
	 * @return array<string, string>
	 */
	public static function build_hmac_headers(
		string $method,
		string $url,
		string $payload,
		string $site_uuid,
		string $site_credential,
		?string $idempotency_key = null,
		?string $request_id = null,
		?int $timestamp = null,
		?string $nonce = null
	): array {
		$verb      = strtoupper( trim( $method ) );
		$path      = self::extract_path( $url );
		$ts        = null !== $timestamp ? (string) $timestamp : (string) time();
		$nonce_val = ( null !== $nonce && '' !== $nonce ) ? $nonce : bin2hex( random_bytes( 16 ) );
		$req_id    = ( null !== $request_id && '' !== $request_id ) ? $request_id : self::new_request_id();
		$idem_key  = ( null !== $idempotency_key && '' !== $idempotency_key ) ? $idempotency_key : $req_id;

		$canonical = self::canonical_string( $verb, $path, $ts, $nonce_val, $payload );
		$signature = hash_hmac( 'sha256', $canonical, $site_credential );

		return array(
			'Content-Type'       => 'application/json',
			'Authorization'      => 'Bearer ' . $site_credential,
			'X-WenPai-Site-UUID' => $site_uuid,
			'X-WenPai-Timestamp' => $ts,
			'X-WenPai-Nonce'     => $nonce_val,
			'X-WenPai-Signature' => $signature,
			'Idempotency-Key'    => $idem_key,
			'X-Request-Id'       => $req_id,
		);
	}

	/**
	 * Build canonical string for HMAC-SHA256 verification.
	 *
	 * @param string $method    Uppercase HTTP verb.
	 * @param string $path      URL path component (defaults to '/').
	 * @param string $timestamp Unix timestamp string.
	 * @param string $nonce     Hex nonce string.
	 * @param string $payload   Raw request body.
	 * @return string
	 */
	public static function canonical_string(
		string $method,
		string $path,
		string $timestamp,
		string $nonce,
		string $payload
	): string {
		$norm_path = '' !== $path ? $path : '/';
		return strtoupper( $method ) . "\n" . $norm_path . "\n" . $timestamp . "\n" . $nonce . "\n" . hash( 'sha256', $payload );
	}

	/**
	 * Build Bearer authentication headers for a scoped `wpw_<slug>_*` service token.
	 *
	 * @param string      $service_token   Scoped service token.
	 * @param string|null $idempotency_key Optional Idempotency-Key.
	 * @param string|null $request_id      Optional X-Request-Id.
	 * @return array<string, string>
	 */
	public static function build_bearer_headers(
		string $service_token,
		?string $idempotency_key = null,
		?string $request_id = null
	): array {
		$req_id   = ( null !== $request_id && '' !== $request_id ) ? $request_id : self::new_request_id();
		$idem_key = ( null !== $idempotency_key && '' !== $idempotency_key ) ? $idempotency_key : $req_id;

		return array(
			'Accept'          => 'application/json',
			'Content-Type'    => 'application/json',
			'Authorization'   => 'Bearer ' . $service_token,
			'Idempotency-Key' => $idem_key,
			'X-Request-Id'    => $req_id,
		);
	}

	/**
	 * Build a deterministic, secret-free Idempotency-Key using HMAC-SHA256.
	 *
	 * Prevents leaking raw recharge card codes in HTTP Idempotency-Key headers
	 * while remaining 100% deterministic across retries of the same operation.
	 *
	 * @param string             $scope  Operation scope (e.g. 'wallet_redeem').
	 * @param array<int, string> $parts  Ordered business identity components.
	 * @param string             $secret Optional keying material.
	 * @return string
	 */
	public static function deterministic_idempotency_key( string $scope, array $parts, string $secret = '' ): string {
		$material = $scope . '|' . implode( '|', $parts );
		$key      = '' !== $secret ? $secret : 'wenpai:idempotency:v1';
		return 'idem_' . substr( hash_hmac( 'sha256', $material, $key ), 0, 32 );
	}

	/**
	 * Generate a correlation request identifier.
	 *
	 * @return string
	 */
	public static function new_request_id(): string {
		return 'req_' . bin2hex( random_bytes( 12 ) );
	}

	/**
	 * Extract URL path component safely.
	 *
	 * @param string $url Target URL.
	 * @return string
	 */
	public static function extract_path( string $url ): string {
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline CLI bootstrap fallback.
		if ( is_array( $parts ) && isset( $parts['path'] ) && '' !== (string) $parts['path'] ) {
			return (string) $parts['path'];
		}
		return '/';
	}

	/**
	 * Extract integer HTTP status code from a WordPress HTTP response array.
	 *
	 * @param array<string, mixed> $response WP HTTP response.
	 * @return int
	 */
	public static function response_code( array $response ): int {
		if ( function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return (int) wp_remote_retrieve_response_code( $response );
		}
		return isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
	}

	/**
	 * Extract single response header case-insensitively from a WordPress HTTP response array.
	 *
	 * @param array<string, mixed> $response WP HTTP response.
	 * @param string               $name     Lowercase header name.
	 * @return string
	 */
	public static function response_header( array $response, string $name ): string {
		if ( function_exists( 'wp_remote_retrieve_header' ) ) {
			$val = wp_remote_retrieve_header( $response, $name );
			return is_scalar( $val ) ? (string) $val : '';
		}
		$headers = isset( $response['headers'] ) && is_array( $response['headers'] ) ? $response['headers'] : array();
		foreach ( $headers as $k => $v ) {
			if ( strtolower( (string) $k ) === strtolower( $name ) && is_scalar( $v ) ) {
				return (string) $v;
			}
		}
		return '';
	}
}
