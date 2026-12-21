<?php
/**
 * Zero-dependency dual-origin static JSON shard client for WenPai Public Static APIs (文派数聚).
 *
 * Uses WordPress `wp_remote_get` with automatic failover between primary (`api.wpcy.com`)
 * and international failover (`api.wpcy.net`), plus transient ETag/TTL caching.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight WordPress-native client for 文派数聚 (`api.wpcy.com` / `api.wpcy.net`) static shards.
 */
final class StaticApiClient {

	private const DEFAULT_PRIMARY  = 'https://api.wpcy.com';
	private const DEFAULT_FALLBACK = 'https://api.wpcy.net';
	private const CACHE_PREFIX     = 'wpcy_sapi_';

	/**
	 * Custom transport for deterministic unit tests:
	 * `callable(string $url, array<string, string> $headers, float $timeout): array{status: int, body: string, etag: string, error: string}`.
	 *
	 * @var callable|null
	 */
	private $transport;

	/**
	 * Request timeout in seconds.
	 *
	 * @var float
	 */
	private float $timeout;

	/**
	 * Local transient TTL in seconds.
	 *
	 * @var int
	 */
	private int $ttl;

	/**
	 * Constructor.
	 *
	 * @param callable|null $transport Optional HTTP transport override for tests.
	 * @param float         $timeout   HTTP timeout in seconds.
	 * @param int           $ttl       Transient cache TTL in seconds.
	 */
	public function __construct( ?callable $transport = null, float $timeout = 4.0, int $ttl = 21600 ) {
		$this->transport = $transport;
		$this->timeout   = max( 1.0, $timeout );
		$this->ttl       = max( 60, $ttl );
	}

	/**
	 * Fetch and decode a JSON static shard with dual-origin failover and transient caching.
	 *
	 * Returns `null` on 404 or network failure without throwing, so callers degrade offline cleanly.
	 *
	 * @param string $dataset       Dataset namespace (e.g. `eol`, `wp-integrity`, `pkg-vuln`).
	 * @param string $shard_path    Shard relative path (e.g. `index.json`, `products/php.json`).
	 * @param bool   $force_refresh Bypass fresh transient cache when true.
	 * @param string $version       Dataset version prefix (default `v1`).
	 * @return array<string, mixed>|null
	 */
	public function get_shard( string $dataset, string $shard_path = 'index.json', bool $force_refresh = false, string $version = 'v1' ): ?array {
		$ns        = trim( $dataset, '/' );
		$ver       = trim( $version, '/' );
		$rel       = ltrim( $shard_path, '/' );
		$rel_key   = $ns . '/' . $ver . '/' . $rel;
		$cache_key = self::CACHE_PREFIX . substr( md5( $rel_key ), 0, 20 );

		$cached = ( ! $force_refresh && function_exists( 'get_transient' ) ) ? get_transient( $cache_key ) : false;
		if ( is_array( $cached ) && isset( $cached['data'] ) && is_array( $cached['data'] ) ) {
			return $cached['data'];
		}

		$stale_entry = function_exists( 'get_transient' ) ? get_transient( $cache_key ) : false;
		$etag        = ( is_array( $stale_entry ) && isset( $stale_entry['etag'] ) && is_string( $stale_entry['etag'] ) )
			? $stale_entry['etag']
			: '';

		foreach ( $this->origins() as $origin ) {
			$url  = $origin . '/' . $rel_key;
			$resp = $this->request( $url, $etag );
			$code = $resp['status'];

			if ( 304 === $code && is_array( $stale_entry ) && isset( $stale_entry['data'] ) && is_array( $stale_entry['data'] ) ) {
				if ( function_exists( 'set_transient' ) ) {
					set_transient( $cache_key, $stale_entry, $this->ttl );
				}
				return $stale_entry['data'];
			}

			if ( $code >= 200 && $code < 300 && '' !== $resp['body'] ) {
				$decoded = json_decode( $resp['body'], true );
				if ( is_array( $decoded ) ) {
					if ( function_exists( 'set_transient' ) ) {
						set_transient(
							$cache_key,
							array(
								'data' => $decoded,
								'etag' => $resp['etag'],
							),
							$this->ttl
						);
					}
					return $decoded;
				}
			}

			if ( 404 === $code ) {
				return null;
			}
		}

		return null;
	}

	/**
	 * Resolve primary and failover static API origins.
	 *
	 * @return list<string>
	 */
	private function origins(): array {
		$defaults = array( self::DEFAULT_PRIMARY, self::DEFAULT_FALLBACK );
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_static_api_origins', $defaults );
			if ( is_array( $filtered ) && array() !== $filtered ) {
				$clean = array();
				foreach ( $filtered as $item ) {
					if ( is_string( $item ) && '' !== trim( $item ) ) {
						$clean[] = rtrim( trim( $item ), '/' );
					}
				}
				if ( array() !== $clean ) {
					return array_values( array_unique( $clean ) );
				}
			}
		}
		return $defaults;
	}

	/**
	 * Execute one GET request via injected transport or WordPress HTTP API.
	 *
	 * @param string $url           Full shard URL.
	 * @param string $if_none_match Optional cached ETag.
	 * @return array{status: int, body: string, etag: string, error: string}
	 */
	private function request( string $url, string $if_none_match ): array {
		$headers = array(
			'Accept'       => 'application/json',
			'X-WenPai-SDK' => 'wpcy-static-1.0',
		);
		if ( '' !== $if_none_match ) {
			$headers['If-None-Match'] = $if_none_match;
		}

		if ( null !== $this->transport ) {
			$res = ( $this->transport )( $url, $headers, $this->timeout );
			if ( ! is_array( $res ) ) {
				return array(
					'status' => 0,
					'body'   => '',
					'etag'   => '',
					'error'  => 'invalid_transport_response',
				);
			}
			return array(
				'status' => (int) ( $res['status'] ?? 0 ),
				'body'   => (string) ( $res['body'] ?? '' ),
				'etag'   => (string) ( $res['etag'] ?? '' ),
				'error'  => (string) ( $res['error'] ?? '' ),
			);
		}

		if ( ! function_exists( 'wp_remote_get' ) ) {
			return array(
				'status' => 0,
				'body'   => '',
				'etag'   => '',
				'error'  => 'no_http_transport',
			);
		}

		$resp = wp_remote_get(
			$url,
			array(
				'timeout' => $this->timeout,
				'headers' => $headers,
			)
		);
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $resp ) ) {
			return array(
				'status' => 0,
				'body'   => '',
				'etag'   => '',
				'error'  => (string) $resp->get_error_message(),
			);
		}
		$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $resp ) : 0;
		$body = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $resp ) : '';
		$etag = function_exists( 'wp_remote_retrieve_header' ) ? (string) wp_remote_retrieve_header( $resp, 'etag' ) : '';
		return array(
			'status' => $code,
			'body'   => $body,
			'etag'   => $etag,
			'error'  => '',
		);
	}
}
