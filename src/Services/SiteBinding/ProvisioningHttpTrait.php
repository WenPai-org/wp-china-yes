<?php
/**
 * Signed HTTP transport and logging helpers for ProvisioningClient.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

use WenPai\ChinaYes\Core\Logger;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Canonical HMAC-SHA256 signing, Bearer transport, and scrubbed failure logging.
 */
trait ProvisioningHttpTrait {

	/**
	 * Execute a signed JSON POST and decode the response safely.
	 *
	 * @param string               $url              Target URL.
	 * @param string               $site_uuid        Site UUID.
	 * @param string               $site_credential  Plaintext site credential.
	 * @param array<string, mixed> $body             JSON request body.
	 * @param int                  $timeout          HTTP timeout seconds.
	 * @param array<string, mixed> $safe_log_context Non-secret log metadata.
	 * @param string               $error_code       Default WP_Error code.
	 * @param string               $error_message    Default user-facing message.
	 * @param string|null          $idempotency_key  Optional custom Idempotency-Key.
	 * @param string|null          $service_token    Optional provisioned `wpw_*` token for Bearer auth.
	 * @return array<string, mixed>|WP_Error
	 */
	private function signed_post(
		string $url,
		string $site_uuid,
		string $site_credential,
		array $body,
		int $timeout,
		array $safe_log_context,
		string $error_code,
		string $error_message,
		?string $idempotency_key = null,
		?string $service_token = null
	) {
		$request_id = self::new_id();
		$args       = null !== $service_token && '' !== $service_token
			? $this->build_bearer_args( $service_token, $body, $request_id, $timeout, $idempotency_key )
			: $this->build_signed_args( $url, $site_uuid, $site_credential, $body, $request_id, $timeout, $idempotency_key );
		$response   = call_user_func( $this->http, $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->log_failure(
				'Provisioning HTTP error: ' . $this->scrubber->scrub( (string) $response->get_error_message() ),
				$url,
				$request_id,
				0,
				$safe_log_context
			);
			return new WP_Error( $error_code, $error_message, array( 'status' => 502 ) );
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 429 === $code ) {
			$this->log_failure( 'Provisioning request rate-limited.', $url, $request_id, $code, $safe_log_context );
			return new WP_Error(
				'wpcy_rate_limited',
				__( '尝试次数过多，请 15 分钟后再试。', 'wp-china-yes' ),
				array( 'status' => 429 )
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			$this->log_failure( 'Provisioning HTTP status was not 2xx.', $url, $request_id, $code, $safe_log_context );
			$remote_msg = is_array( $decoded ) && isset( $decoded['message'] ) && is_string( $decoded['message'] )
				? trim( $this->scrubber->scrub( $decoded['message'] ) )
				: '';
			$status     = $code >= 400 && $code < 500 ? $code : 502;
			return new WP_Error(
				$error_code,
				'' !== $remote_msg && $code >= 400 && $code < 500 ? $remote_msg : $error_message,
				array( 'status' => $status )
			);
		}

		if ( ! is_array( $decoded ) ) {
			$this->log_failure( 'Provisioning response was not valid JSON.', $url, $request_id, $code, $safe_log_context );
			return new WP_Error( $error_code, $error_message, array( 'status' => 502 ) );
		}

		return $decoded;
	}

	/**
	 * Build wp_remote_post arguments with canonical HMAC-SHA256 replay-protected headers.
	 *
	 * Canonical string: `"POST\n{$path}\n{$timestamp}\n{$nonce}\n" . hash('sha256', $payload)`.
	 *
	 * @param string               $url             Absolute target URL.
	 * @param string               $site_uuid       Site UUID.
	 * @param string               $site_credential Plaintext site grant credential.
	 * @param array<string, mixed> $body            Request body.
	 * @param string               $request_id      Request correlation id.
	 * @param int                  $timeout         Timeout in seconds.
	 * @param string|null          $idempotency_key Optional Idempotency-Key override.
	 * @return array<string, mixed>
	 */
	private function build_signed_args(
		string $url,
		string $site_uuid,
		string $site_credential,
		array $body,
		string $request_id,
		int $timeout,
		?string $idempotency_key = null
	): array {
		$payload   = self::json_body( $body );
		$path      = self::url_path( $url );
		$timestamp = (string) time();
		$nonce     = bin2hex( random_bytes( 16 ) );
		$canonical = "POST\n" . $path . "\n" . $timestamp . "\n" . $nonce . "\n" . hash( 'sha256', $payload );
		$signature = hash_hmac( 'sha256', $canonical, $site_credential );

		return array(
			'method'    => 'POST',
			'timeout'   => $timeout,
			'sslverify' => true,
			'headers'   => array(
				'Content-Type'       => 'application/json',
				'Authorization'      => 'Bearer ' . $site_credential,
				'X-WenPai-Site-UUID' => $site_uuid,
				'X-WenPai-Timestamp' => $timestamp,
				'X-WenPai-Nonce'     => $nonce,
				'X-WenPai-Signature' => $signature,
				'Idempotency-Key'    => null !== $idempotency_key ? $idempotency_key : $request_id,
				'X-Request-Id'       => $request_id,
			),
			'body'      => $payload,
		);
	}

	/**
	 * Build wp_remote_post arguments for a provisioned site-scoped `wpw_*` Bearer token.
	 *
	 * @param string               $service_token   Plaintext `wpw_<slug>_<hex>` token. Never logged.
	 * @param array<string, mixed> $body            Request body.
	 * @param string               $request_id      Request correlation id.
	 * @param int                  $timeout         Timeout in seconds.
	 * @param string|null          $idempotency_key Optional Idempotency-Key override.
	 * @return array<string, mixed>
	 */
	private function build_bearer_args(
		string $service_token,
		array $body,
		string $request_id,
		int $timeout,
		?string $idempotency_key = null
	): array {
		return array(
			'method'    => 'POST',
			'timeout'   => $timeout,
			'sslverify' => true,
			'headers'   => array(
				'Content-Type'    => 'application/json',
				'Authorization'   => 'Bearer ' . $service_token,
				'Idempotency-Key' => null !== $idempotency_key ? $idempotency_key : $request_id,
				'X-Request-Id'    => $request_id,
			),
			'body'      => self::json_body( $body ),
		);
	}

	/**
	 * Extract the URL path component for canonical request signing.
	 *
	 * @param string $url Absolute URL.
	 */
	private static function url_path( string $url ): string {
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap fallback.
		if ( is_array( $parts ) && isset( $parts['path'] ) && '' !== $parts['path'] ) {
			return (string) $parts['path'];
		}

		return '/';
	}

	/**
	 * Map a custom `wpcy_services_api` base (e.g. `https://mock.test/v1`) to `/api/v1`.
	 *
	 * @param string $services_base Custom services API base.
	 */
	private static function derive_from_services_base( string $services_base ): string {
		if ( '' === $services_base || preg_match( '#/api/v1$#', $services_base ) ) {
			return $services_base;
		}
		if ( preg_match( '#/v1$#', $services_base ) ) {
			return (string) preg_replace( '#/v1$#', '/api/v1', $services_base );
		}

		return rtrim( $services_base, '/' ) . '/api/v1';
	}

	/**
	 * Encode JSON body safely.
	 *
	 * @param array<string, mixed> $body Body array.
	 */
	private static function json_body( array $body ): string {
		if ( function_exists( 'wp_json_encode' ) ) {
			$payload = wp_json_encode( $body );
			return is_string( $payload ) ? $payload : '{}';
		}

		$payload = json_encode( $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- unit bootstrap fallback.
		return is_string( $payload ) ? $payload : '{}';
	}

	/**
	 * Log a scrubbed warning without credentials, service tokens, or card codes.
	 *
	 * @param string               $message    Scrubbed English message.
	 * @param string               $url        Request URL (host/path kept).
	 * @param string               $request_id Request id.
	 * @param int                  $status     HTTP status or 0.
	 * @param array<string, mixed> $extra      Non-secret metadata.
	 */
	private function log_failure( string $message, string $url, string $request_id, int $status, array $extra ): void {
		if ( ! $this->logger instanceof Logger ) {
			return;
		}

		$host = '';
		$path = '';
		if ( '' !== $url ) {
			$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap fallback.
			if ( is_array( $parts ) ) {
				$host = isset( $parts['host'] ) ? (string) $parts['host'] : '';
				$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
			}
		}

		$this->logger->log(
			'warning',
			$this->scrubber->scrub( $message ),
			array_merge(
				array(
					'host'       => $host,
					'path'       => $path,
					'request_id' => $request_id,
					'status'     => $status,
				),
				$extra
			)
		);
	}

	/**
	 * Generate a UUIDv4 or hex correlation id.
	 */
	private static function new_id(): string {
		return function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : bin2hex( random_bytes( 16 ) );
	}
}
