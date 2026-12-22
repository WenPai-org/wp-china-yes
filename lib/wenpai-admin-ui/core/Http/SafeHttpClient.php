<?php
/**
 * SSRF-hardened, DNS-pinned, circuit-breaking WordPress HTTP client (ARCH-STD-2026-15 §2.5).
 *
 * @package WenPai\PluginCore\Http
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Http;

use WenPai\PluginCore\Security\LogScrubber;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Hardened outbound HTTP transport for all WenPai Plugin Core primitives.
 */
final class SafeHttpClient {

	public const DEFAULT_TIMEOUT       = 5;
	public const PROBE_TIMEOUT         = 3;
	public const MAX_REDIRECTS         = 5;
	public const DEFAULT_MAX_BYTES     = 268435456;
	public const CIRCUIT_FAIL_LIMIT    = 5;
	public const CIRCUIT_COOLDOWN_SECS = 30;

	private const RENDER_HOOKS = array( 'admin_init', 'admin_menu', 'network_admin_menu', 'admin_head', 'admin_notices', 'network_admin_notices' );

	/**
	 * Optional injected transport callable for offline tests.
	 *
	 * @var callable|null
	 */
	private $transport;

	/**
	 * Credential scrubber for error diagnostics.
	 *
	 * @var LogScrubber
	 */
	private LogScrubber $scrubber;

	/**
	 * Domain-level circuit breaker.
	 *
	 * @var CircuitBreaker
	 */
	private CircuitBreaker $circuit_breaker;

	/**
	 * Whether render-phase guard aborts with WP_Error instead of _doing_it_wrong.
	 *
	 * @var bool
	 */
	private bool $strict_render_guard;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $options Optional transport, scrubber, circuit_breaker, strict_render_guard.
	 */
	public function __construct( array $options = array() ) {
		$this->transport           = isset( $options['transport'] ) && is_callable( $options['transport'] ) ? $options['transport'] : null;
		$this->scrubber            = isset( $options['scrubber'] ) && $options['scrubber'] instanceof LogScrubber ? $options['scrubber'] : new LogScrubber();
		$this->circuit_breaker     = isset( $options['circuit_breaker'] ) && $options['circuit_breaker'] instanceof CircuitBreaker ? $options['circuit_breaker'] : new CircuitBreaker( self::CIRCUIT_FAIL_LIMIT, self::CIRCUIT_COOLDOWN_SECS );
		$this->strict_render_guard = ! empty( $options['strict_render_guard'] );
	}

	/**
	 * Execute an SSRF-validated, DNS-pinned HTTP request with manual hop-by-hop redirects.
	 *
	 * @param string               $url  Target URL.
	 * @param array<string, mixed> $args Request options compatible with wp_remote_request().
	 * @return array<string, mixed>|\WP_Error
	 */
	public function request( string $url, array $args = array() ) {
		$render_err = $this->check_render_guard( $url, $args );
		if ( is_wp_error( $render_err ) ) {
			return $render_err;
		}

		$allow_http      = ! empty( $args['allow_http'] );
		$bypass_circuit  = ! empty( $args['bypass_circuit'] );
		$custom_cb_key   = isset( $args['circuit_key'] ) && is_string( $args['circuit_key'] ) ? trim( $args['circuit_key'] ) : '';
		$extra_sensitive = isset( $args['sensitive_headers'] ) && is_array( $args['sensitive_headers'] ) ? $args['sensitive_headers'] : array();
		$remaining       = isset( $args['redirection'] ) ? min( self::MAX_REDIRECTS, max( 0, (int) $args['redirection'] ) ) : self::MAX_REDIRECTS;
		$is_stream       = ! empty( $args['stream'] );
		$timeout         = isset( $args['timeout'] ) ? (int) $args['timeout'] : self::DEFAULT_TIMEOUT;

		$req_args                       = $args;
		$req_args['timeout']            = $is_stream ? max( 1, $timeout ) : max( 1, min( 30, $timeout ) );
		$req_args['redirection']        = 0;
		$req_args['reject_unsafe_urls'] = true;
		$req_args['sslverify']          = true;
		unset( $req_args['allow_http'], $req_args['bypass_circuit'], $req_args['circuit_key'], $req_args['sensitive_headers'], $req_args['allow_render_phase'] );

		$current_url = $url;
		while ( true ) {
			$target = UrlValidator::resolve_public_url( $current_url, $allow_http );
			if ( is_wp_error( $target ) ) {
				return $target;
			}

			$cb_key = '' !== $custom_cb_key ? $custom_cb_key : $target['host'];
			if ( ! $bypass_circuit && ! $this->circuit_breaker->allow_request( $cb_key ) ) {
				$err_data = array( 'status' => 503 );
				return new \WP_Error( 'wenpai_circuit_open', '远程服务连续响应异常，已触发 30 秒短期熔断保护。', $err_data );
			}

			$response = $this->dispatch_hop( $current_url, $req_args, $target );
			if ( is_wp_error( $response ) ) {
				if ( ! $bypass_circuit ) {
					$this->circuit_breaker->record_failure( $cb_key );
				}
				return new \WP_Error( $response->get_error_code(), $this->scrubber->scrub( (string) $response->get_error_message() ), $response->get_error_data() );
			}

			$status = SignedRequestBuilder::response_code( $response );
			if ( ! $bypass_circuit ) {
				if ( $status >= 500 || $status < 100 ) {
					$this->circuit_breaker->record_failure( $cb_key );
				} else {
					$this->circuit_breaker->record_success( $cb_key );
				}
			}

			if ( ! in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
				return $response;
			}
			if ( $remaining <= 0 ) {
				return new \WP_Error( 'wenpai_too_many_redirects', '远程请求重定向次数超出安全上限。' );
			}

			$location = trim( SignedRequestBuilder::response_header( $response, 'location' ) );
			if ( '' === $location ) {
				return new \WP_Error( 'wenpai_invalid_redirect', '远程服务器返回了缺少 Location 的重定向响应。' );
			}

			$next_url = UrlValidator::resolve_redirect_url( $location, $current_url );
			if ( is_wp_error( $next_url ) ) {
				return $next_url;
			}
			if ( 0 === stripos( $current_url, 'https://' ) && 0 !== stripos( $next_url, 'https://' ) ) {
				return new \WP_Error( 'wenpai_https_downgrade', '禁止从 HTTPS 重定向降级到非 HTTPS 地址。' );
			}

			if ( UrlValidator::origin( $next_url ) !== UrlValidator::origin( $current_url ) ) {
				$headers             = isset( $req_args['headers'] ) && is_array( $req_args['headers'] ) ? $req_args['headers'] : array();
				$req_args['headers'] = self::strip_sensitive_headers( $headers, $extra_sensitive );
			}

			if ( $is_stream && ! empty( $req_args['filename'] ) && is_string( $req_args['filename'] ) && is_file( $req_args['filename'] ) && ! is_link( $req_args['filename'] ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Reset owned temp file before following redirect hop.
				file_put_contents( $req_args['filename'], '' );
			}

			$method = isset( $req_args['method'] ) ? strtoupper( (string) $req_args['method'] ) : 'GET';
			if ( 303 === $status || ( in_array( $status, array( 301, 302 ), true ) && 'POST' === $method ) ) {
				$req_args['method'] = 'GET';
				unset( $req_args['body'] );
			}

			$current_url = $next_url;
			--$remaining;
		}
	}

	/**
	 * Execute a GET request and decode a 2xx JSON array payload.
	 *
	 * @param string               $url  Target URL.
	 * @param array<string, mixed> $args Optional request args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function get_json( string $url, array $args = array() ) {
		$args['method']    = 'GET';
		$headers           = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
		$headers['Accept'] = isset( $headers['Accept'] ) ? $headers['Accept'] : 'application/json';
		$args['headers']   = $headers;
		return $this->decode_json_response( $this->request( $url, $args ) );
	}

	/**
	 * Execute a POST JSON request and decode a 2xx JSON array payload.
	 *
	 * @param string               $url  Target URL.
	 * @param array<string, mixed> $body JSON payload array.
	 * @param array<string, mixed> $args Optional request args.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function post_json( string $url, array $body, array $args = array() ) {
		$args['method']          = 'POST';
		$headers                 = isset( $args['headers'] ) && is_array( $args['headers'] ) ? $args['headers'] : array();
		$headers['Accept']       = isset( $headers['Accept'] ) ? $headers['Accept'] : 'application/json';
		$headers['Content-Type'] = isset( $headers['Content-Type'] ) ? $headers['Content-Type'] : 'application/json';
		$args['headers']         = $headers;
		$encoded                 = function_exists( 'wp_json_encode' ) ? wp_json_encode( $body ) : json_encode( $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Offline CLI fallback.
		$args['body']            = is_string( $encoded ) ? $encoded : '{}';
		return $this->decode_json_response( $this->request( $url, $args ) );
	}

	/**
	 * Manual connectivity probe (timeout clamped <= 3s, redirection = 0, circuit-aware).
	 *
	 * @param string $url     Target URL.
	 * @param int    $timeout Timeout seconds (clamped 1..3).
	 * @return array{ok: bool, status: int, latency_ms: int, error: string}
	 */
	public function probe( string $url, int $timeout = self::PROBE_TIMEOUT ): array {
		$probe_args                   = array();
		$probe_args['method']         = 'HEAD';
		$probe_args['timeout']        = max( 1, min( self::PROBE_TIMEOUT, $timeout ) );
		$probe_args['redirection']    = 0;
		$probe_args['bypass_circuit'] = false;

		$start    = microtime( true );
		$response = $this->request( $url, $probe_args );
		$latency  = max( 0, (int) round( ( microtime( true ) - $start ) * 1000 ) );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'         => false,
				'status'     => 0,
				'latency_ms' => $latency,
				'error'      => $this->scrubber->scrub( (string) $response->get_error_message() ),
			);
		}
		$status = SignedRequestBuilder::response_code( $response );
		$ok     = $status >= 200 && $status < 400;
		return array(
			'ok'         => $ok,
			'status'     => $status,
			'latency_ms' => $latency,
			'error'      => $ok ? '' : ( 'HTTP ' . $status ),
		);
	}

	/**
	 * Stream a remote artifact safely to a local temporary file with max_bytes cap.
	 *
	 * @param string               $url     Target HTTPS URL.
	 * @param int                  $timeout Download timeout seconds.
	 * @param array<string, mixed> $args    Optional max_bytes, headers, redirection, target_file.
	 * @return string|\WP_Error Absolute temporary file path on success.
	 */
	public function download( string $url, int $timeout = 300, array $args = array() ) {
		$max_bytes = isset( $args['max_bytes'] ) && (int) $args['max_bytes'] > 0 ? (int) $args['max_bytes'] : self::DEFAULT_MAX_BYTES;
		$own_file  = '';

		if ( isset( $args['target_file'] ) && is_string( $args['target_file'] ) && '' !== $args['target_file'] ) {
			$tmpfile = $args['target_file'];
			if ( is_link( $tmpfile ) ) {
				return new \WP_Error( 'wenpai_download_symlink', '禁止将远程文件下载到符号链接路径。' );
			}
		} else {
			$created = function_exists( 'wp_tempnam' ) ? wp_tempnam( $url ) : tempnam( sys_get_temp_dir(), 'wenpai-dl-' );
			if ( ! is_string( $created ) || '' === $created || is_link( $created ) ) {
				return new \WP_Error( 'wenpai_download_temp_failed', '无法创建安全下载临时文件。' );
			}
			$tmpfile  = $created;
			$own_file = $created;
		}

		$req_args                        = $args;
		$req_args['method']              = 'GET';
		$req_args['timeout']             = max( 1, $timeout );
		$req_args['stream']              = true;
		$req_args['filename']            = $tmpfile;
		$req_args['limit_response_size'] = $max_bytes + 1;
		unset( $req_args['max_bytes'], $req_args['target_file'] );

		$response = $this->request( $url, $req_args );
		if ( is_wp_error( $response ) ) {
			self::cleanup_owned_temp_file( $tmpfile, $own_file );
			return $response;
		}

		$status = SignedRequestBuilder::response_code( $response );
		if ( 200 !== $status ) {
			self::cleanup_owned_temp_file( $tmpfile, $own_file );
			return new \WP_Error( 'wenpai_download_http_error', '远程文件下载失败（HTTP ' . $status . '）。', array( 'status' => $status ) );
		}

		$cl = SignedRequestBuilder::response_header( $response, 'content-length' );
		clearstatcache( true, $tmpfile );
		$size = ( ! is_link( $tmpfile ) && is_file( $tmpfile ) ) ? filesize( $tmpfile ) : false;

		if ( ( '' !== $cl && is_numeric( $cl ) && (int) $cl > $max_bytes ) || ( is_int( $size ) && $size > $max_bytes ) ) {
			self::cleanup_owned_temp_file( $tmpfile, $own_file );
			return new \WP_Error( 'wenpai_download_too_large', '下载文件体积超出安全上限。' );
		}
		if ( ! is_int( $size ) || $size < 1 ) {
			self::cleanup_owned_temp_file( $tmpfile, $own_file );
			return new \WP_Error( 'wenpai_download_empty', '下载文件为空或无效。' );
		}

		return $tmpfile;
	}

	/**
	 * Strip authentication and session headers when following a cross-origin redirect.
	 *
	 * @param array<string, string> $headers         Current request headers.
	 * @param array<int, string>    $extra_sensitive Additional sensitive header names.
	 * @return array<string, string>
	 */
	public static function strip_sensitive_headers( array $headers, array $extra_sensitive = array() ): array {
		$blocked = array( 'authorization', 'proxy-authorization', 'cookie', 'set-cookie', 'x-api-key', 'api-key', 'private-token', 'x-signature', 'idempotency-key' );
		foreach ( $extra_sensitive as $extra ) {
			$lower = strtolower( trim( (string) $extra ) );
			if ( '' !== $lower && ! in_array( $lower, array( 'accept', 'user-agent', 'content-type' ), true ) ) {
				$blocked[] = $lower;
			}
		}
		foreach ( array_keys( $headers ) as $name ) {
			$lower = strtolower( (string) $name );
			if ( in_array( $lower, $blocked, true ) || 0 === strpos( $lower, 'x-wpbridge-' ) || 0 === strpos( $lower, 'x-wenpai-' ) ) {
				unset( $headers[ $name ] );
			}
		}
		return $headers;
	}

	/**
	 * Dispatch a single hop via injected test transport or DNS-pinned WordPress HTTP API.
	 *
	 * @param string               $url      Hop URL.
	 * @param array<string, mixed> $req_args Hop request args.
	 * @param array<string, mixed> $target   Resolved target metadata from UrlValidator.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function dispatch_hop( string $url, array $req_args, array $target ) {
		if ( null !== $this->transport ) {
			$resp = call_user_func( $this->transport, $url, $req_args );
			if ( ! is_wp_error( $resp ) && is_array( $resp ) && ! empty( $req_args['stream'] ) && ! empty( $req_args['filename'] ) && is_string( $req_args['filename'] ) ) {
				$dest = $req_args['filename'];
				if ( ! is_link( $dest ) && isset( $resp['body'] ) && is_string( $resp['body'] ) && ( ! is_file( $dest ) || 0 === (int) filesize( $dest ) ) ) {
					$cap = isset( $req_args['limit_response_size'] ) ? (int) $req_args['limit_response_size'] : strlen( $resp['body'] );
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Mock stream materialization in offline tests.
					file_put_contents( $dest, substr( $resp['body'], 0, max( 0, $cap ) ) );
				}
			}
			return $resp;
		}

		if ( ! function_exists( 'wp_remote_request' ) || ! function_exists( 'curl_init' ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return new \WP_Error( 'wenpai_http_no_curl_pin', '安全 HTTP 请求需要 WordPress HTTP API 与 cURL DNS Pinning 支持。' );
		}

		$req_args['_wenpai_pin_ip'] = (string) $target['ips'][0];
		$pin_applied                = false;
		$peer_ip                    = '';
		$was_preempted              = false;
		$pin_cb                     = UrlValidator::build_curl_pin_callback( $url, $target, $pin_applied, $peer_ip );
		$preempt_cb                 = static function ( $preempt ) use ( &$was_preempted ) {
			if ( false !== $preempt ) {
				$was_preempted = true;
			}
			return $preempt;
		};

		add_action( 'http_api_curl', $pin_cb, PHP_INT_MAX, 3 );
		add_filter( 'pre_http_request', $preempt_cb, PHP_INT_MAX, 1 );
		try {
			$response = function_exists( 'wp_safe_remote_request' ) ? wp_safe_remote_request( $url, $req_args ) : wp_remote_request( $url, $req_args );
		} finally {
			remove_action( 'http_api_curl', $pin_cb, PHP_INT_MAX );
			remove_filter( 'pre_http_request', $preempt_cb, PHP_INT_MAX );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( ! $was_preempted && ! $pin_applied ) {
			return new \WP_Error( 'wenpai_http_unpinned', '安全 HTTP 请求未能应用 DNS 固定。' );
		}
		if ( ! $was_preempted && '' !== $peer_ip && ! in_array( $peer_ip, $target['ips'], true ) ) {
			return new \WP_Error( 'wenpai_http_peer_mismatch', '安全 HTTP 对端地址与已验证公网 IP 不一致。' );
		}
		return $response;
	}

	/**
	 * Assert that synchronous HTTP is not fired during synchronous admin page rendering.
	 *
	 * @param string               $url  Request URL.
	 * @param array<string, mixed> $args Request options.
	 * @return true|\WP_Error
	 */
	private function check_render_guard( string $url, array $args ) {
		if ( ! empty( $args['allow_render_phase'] ) || ! function_exists( 'doing_action' ) ) {
			return true;
		}
		if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return true;
		}
		$active_hook = '';
		foreach ( self::RENDER_HOOKS as $hook ) {
			if ( doing_action( $hook ) ) {
				$active_hook = $hook;
				break;
			}
		}
		if ( '' === $active_hook ) {
			return true;
		}

		$msg = sprintf( 'Synchronous outbound HTTP to %1$s during %2$s is prohibited by ARCH-STD-2026-15; defer to async AJAX, REST, or WP-Cron.', $this->scrubber->scrub( $url ), $active_hook );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( '_doing_it_wrong' ) ) {
			_doing_it_wrong( __METHOD__, $msg, '0.1.0' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Developer diagnostic log.
		}
		return $this->strict_render_guard ? new \WP_Error( 'wenpai_render_phase_http_blocked', $msg, array( 'hook' => $active_hook ) ) : true;
	}

	/**
	 * Decode a WP HTTP response into a verified associative JSON array.
	 *
	 * @param array<string, mixed>|\WP_Error $response Raw HTTP response.
	 * @return array<string, mixed>|\WP_Error
	 */
	private function decode_json_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$status  = SignedRequestBuilder::response_code( $response );
		$body    = isset( $response['body'] ) && is_string( $response['body'] ) ? $response['body'] : '';
		$decoded = '' !== $body ? json_decode( $body, true ) : null;

		if ( $status < 200 || $status >= 300 ) {
			$remote_msg = is_array( $decoded ) && isset( $decoded['message'] ) && is_string( $decoded['message'] )
				? $this->scrubber->scrub( $decoded['message'] )
				: ( '远程接口返回异常状态（HTTP ' . $status . '）。' );
			return new \WP_Error( 'wenpai_http_status_error', $remote_msg, array( 'status' => $status ) );
		}
		if ( 204 === $status && '' === trim( $body ) ) {
			return array(
				'ok'     => true,
				'status' => 204,
			);
		}
		if ( ! is_array( $decoded ) ) {
			return new \WP_Error( 'wenpai_http_invalid_json', '远程接口未返回有效的 JSON 对象。', array( 'status' => 502 ) );
		}
		return $decoded;
	}

	/**
	 * Delete temporary download file strictly when owned by this call and not a symlink.
	 *
	 * @param string $candidate Path used by request.
	 * @param string $owned     Owned temp path created by download(), or ''.
	 * @return void
	 */
	private static function cleanup_owned_temp_file( string $candidate, string $owned ): void {
		if ( '' === $owned || $candidate !== $owned || is_link( $owned ) || ! is_file( $owned ) ) {
			return;
		}
		if ( function_exists( 'wp_delete_file' ) ) {
			wp_delete_file( $owned );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Offline CLI fallback when wp_delete_file is absent.
		unlink( $owned );
	}
}
