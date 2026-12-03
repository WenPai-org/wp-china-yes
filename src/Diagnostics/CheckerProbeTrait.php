<?php
/**
 * Checker target probing, normalization, and response-inspection helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

use WenPai\ChinaYes\Connectivity\IconPhotos\Origins as IconOrigins;
use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Connectivity\WordPressOrg\Origins;
use WenPai\ChinaYes\Providers\UrlGuard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checker target probing, normalization, and response-inspection helpers.
 */
trait CheckerProbeTrait {

	/**
	 * Probe domestic URL, then upstream on failure. Never reports ok on remote failure.
	 *
	 * @param array{target: string, url: string, upstream_url: string} $spec       Probe spec.
	 * @param string                                                   $checked_at UTC ISO 8601.
	 * @return array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}
	 */
	private function probe_target( array $spec, string $checked_at ): array {
		$domestic = $this->hit( $spec['url'] );
		$host     = MirrorHealth::host_of( $spec['target'] );

		if ( $domestic['ok'] ) {
			if ( '' !== $host ) {
				$this->health()->remember( $host, 'up', Origins::UP_TTL );
			}
			return $this->row( $spec['target'], self::RESULT_OK, $domestic['latency_ms'], $checked_at, null );
		}

		if ( '' !== $host ) {
			$this->health()->remember( $host, 'down', Origins::DOWN_TTL );
		}

		$upstream = $this->hit( $spec['upstream_url'] );

		if ( $upstream['ok'] ) {
			return $this->row(
				$spec['target'],
				self::RESULT_FALLBACK,
				$domestic['latency_ms'],
				$checked_at,
				__( '国内镜像不可用，已回原始上游。', 'wp-china-yes' )
			);
		}

		return $this->row(
			$spec['target'],
			self::RESULT_DOWN,
			$domestic['latency_ms'],
			$checked_at,
			__( '目标不可达，请稍后重试或检查网络。', 'wp-china-yes' )
		);
	}

	/**
	 * One HTTP GET. Returns ok=false on transport error or non-success status.
	 *
	 * @param string $url Absolute URL.
	 * @return array{ok: bool, latency_ms: int}
	 */
	private function hit( string $url ): array {
		$start = microtime( true );
		$args  = array(
			'timeout'     => 5,
			'sslverify'   => true,
			'redirection' => 2,
			'headers'     => array( 'Range' => 'bytes=0-0' ),
		);

		$response = ( $this->http_get )( $url, $args );
		$latency  = (int) max( 0, round( ( microtime( true ) - $start ) * 1000 ) );

		if ( $this->is_error( $response ) || ! is_array( $response ) ) {
			return array(
				'ok'         => false,
				'latency_ms' => $latency,
			);
		}

		$code = $this->response_code( $response );

		return array(
			'ok'         => $code >= 200 && $code < 400,
			'latency_ms' => $latency,
		);
	}

	/**
	 * Frozen result object.
	 *
	 * @param string      $target      Human-readable host.
	 * @param string      $result      ok|fallback|down.
	 * @param int|null    $latency_ms  Probe milliseconds.
	 * @param string      $checked_at  UTC ISO 8601.
	 * @param string|null $suggestion  Only when not ok.
	 * @return array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}
	 */
	private function row( string $target, string $result, $latency_ms, string $checked_at, $suggestion ): array {
		return array(
			'target'     => $target,
			'result'     => $result,
			'latency_ms' => $latency_ms,
			'checked_at' => $checked_at,
			'suggestion' => $suggestion,
		);
	}

	/**
	 * Drop malformed stored rows. Do not invent ok.
	 *
	 * @param array<string, mixed> $row Stored row.
	 * @return array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}|null
	 */
	private function normalize( array $row ) {
		if ( ! isset( $row['target'], $row['result'], $row['checked_at'] ) ) {
			return null;
		}

		$result = (string) $row['result'];
		if ( ! in_array( $result, array( self::RESULT_OK, self::RESULT_FALLBACK, self::RESULT_DOWN ), true ) ) {
			return null;
		}

		$latency = $row['latency_ms'] ?? null;
		if ( null !== $latency ) {
			$latency = (int) $latency;
		}

		$suggestion = $row['suggestion'] ?? null;
		if ( self::RESULT_OK === $result ) {
			$suggestion = null;
		} elseif ( null !== $suggestion ) {
			$suggestion = (string) $suggestion;
		}

		return $this->row(
			(string) $row['target'],
			$result,
			$latency,
			(string) $row['checked_at'],
			$suggestion
		);
	}

	/**
	 * Avatar probe for the configured line, or null when off.
	 *
	 * @return array{target: string, url: string, upstream_url: string}|null
	 */
	private function avatar_target() {
		$modes = array( 'cravatar_cn' );
		if ( is_object( $this->config ) && method_exists( $this->config, 'get' ) ) {
			$legacy = $this->config->get( 'connectivity.avatar', 'cravatar_cn' );
			if ( is_string( $legacy ) ) {
				$modes = array( $legacy );
			} elseif ( is_array( $legacy ) ) {
				$modes = array(
					isset( $legacy['admin'] ) && is_string( $legacy['admin'] ) ? $legacy['admin'] : 'cravatar_cn',
					isset( $legacy['frontend'] ) && is_string( $legacy['frontend'] ) ? $legacy['frontend'] : 'cravatar_cn',
				);
			}
		}

		$host = '';
		foreach ( $modes as $mode ) {
			if ( 'cravatar_cn' === $mode ) {
				$host = 'cn.cravatar.com';
				break;
			}
			if ( 'cravatar_global' === $mode ) {
				$host = 'en.cravatar.com';
				break;
			}
		}

		if ( '' === $host ) {
			return null;
		}

		return array(
			'target'       => $host,
			'url'          => 'https://' . $host . '/avatar/',
			'upstream_url' => 'https://secure.gravatar.com/avatar/',
		);
	}

	/**
	 * MotuCloud mirror probe, or null when off / empty base (server not ready).
	 *
	 * @since 4.0.0
	 *
	 * @return array{target: string, url: string, upstream_url: string}|null
	 */
	private function icon_photos_target() {
		if ( ! is_object( $this->config ) || ! method_exists( $this->config, 'get' ) ) {
			return null;
		}

		$row = $this->config->get( 'connectivity.icon_photos', array() );
		if ( ! is_array( $row ) ) {
			return null;
		}

		$enabled = isset( $row['enabled'] ) && is_string( $row['enabled'] ) ? $row['enabled'] : 'off';
		if ( ! in_array( $enabled, array( 'on', 'admin' ), true ) ) {
			return null;
		}

		$base = isset( $row['mirrored_base'] ) && is_string( $row['mirrored_base'] )
			? rtrim( trim( $row['mirrored_base'] ), '/' )
			: '';
		if ( '' === $base || ! UrlGuard::allows( $base ) ) {
			return null;
		}

		return array(
			'target'       => IconOrigins::TARGET_ID,
			'url'          => $base . IconOrigins::PROBE_PATH,
			'upstream_url' => IconOrigins::CORE_SEARCH_ORIGIN . IconOrigins::CORE_IMAGES_PATH,
		);
	}

	/**
	 * Whether $response is a transport failure.
	 *
	 * @param mixed $response HTTP result.
	 */
	private function is_error( $response ): bool {
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return true;
		}

		return $response instanceof \WP_Error;
	}

	/**
	 * Status code from a canned `{code}` array or a WP HTTP response.
	 *
	 * @param array<string, mixed> $response Response.
	 */
	private function response_code( array $response ): int {
		if ( isset( $response['code'] ) ) {
			return (int) $response['code'];
		}

		if ( function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return (int) wp_remote_retrieve_response_code( $response );
		}

		if ( isset( $response['response']['code'] ) ) {
			return (int) $response['response']['code'];
		}

		return 0;
	}
}
