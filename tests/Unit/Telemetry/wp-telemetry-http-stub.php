<?php
/**
 * Minimal HTTP stub for TelemetryGatingTest.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

use WenPai\ChinaYes\Tests\Unit\Telemetry\TelemetryGatingTest;

if ( ! function_exists( 'wp_remote_post' ) ) {
	/**
	 * Record outbound telemetry POST.
	 *
	 * @param string               $url  Endpoint URL.
	 * @param array<string, mixed> $args Request args.
	 * @return array<string, mixed>
	 */
	function wp_remote_post( $url, $args = array() ) {
		TelemetryGatingTest::$posts[] = array(
			'url'  => (string) $url,
			'args' => $args,
		);
		return array(
			'response' => array( 'code' => 200 ),
			'body'     => '{"ok":true}',
		);
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Always false for stubbed 200 responses.
	 *
	 * @param mixed $thing Candidate.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		unset( $thing );
		return false;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	/**
	 * Retrieve response status code.
	 *
	 * @param mixed $response Response.
	 * @return int
	 */
	function wp_remote_retrieve_response_code( $response ) {
		return is_array( $response ) && isset( $response['response']['code'] ) ? (int) $response['response']['code'] : 0;
	}
}
