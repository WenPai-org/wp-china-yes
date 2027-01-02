<?php
/**
 * Isolated WordPress safe HTTP function stubs for IconPhotos default transport tests.
 *
 * Loaded only inside @runInSeparateProcess tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

$GLOBALS['wpcy_iconphotos_http_calls'] = array();

if ( ! function_exists( 'wp_safe_remote_request' ) ) {
	/**
	 * Record a wp_safe_remote_request() call.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>
	 */
	function wp_safe_remote_request( $url, $args = array() ) {
		$GLOBALS['wpcy_iconphotos_http_calls'][] = array(
			'fn'   => 'wp_safe_remote_request',
			'url'  => (string) $url,
			'args' => is_array( $args ) ? $args : array(),
		);
		return array(
			'code' => 200,
			'body' => '{"ok":true}',
		);
	}
}

if ( ! function_exists( 'wp_remote_request' ) ) {
	/**
	 * Record a wp_remote_request() call.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>
	 */
	function wp_remote_request( $url, $args = array() ) {
		$GLOBALS['wpcy_iconphotos_http_calls'][] = array(
			'fn'   => 'wp_remote_request',
			'url'  => (string) $url,
			'args' => is_array( $args ) ? $args : array(),
		);
		return array(
			'code' => 200,
			'body' => '{"ok":true}',
		);
	}
}

if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	/**
	 * Record a wp_safe_remote_get() call.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>
	 */
	function wp_safe_remote_get( $url, $args = array() ) {
		$GLOBALS['wpcy_iconphotos_http_calls'][] = array(
			'fn'   => 'wp_safe_remote_get',
			'url'  => (string) $url,
			'args' => is_array( $args ) ? $args : array(),
		);
		return array(
			'code' => 200,
			'body' => '{"hits":[1]}',
		);
	}
}

if ( ! function_exists( 'wp_remote_get' ) ) {
	/**
	 * Record a wp_remote_get() call.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>
	 */
	function wp_remote_get( $url, $args = array() ) {
		$GLOBALS['wpcy_iconphotos_http_calls'][] = array(
			'fn'   => 'wp_remote_get',
			'url'  => (string) $url,
			'args' => is_array( $args ) ? $args : array(),
		);
		return array(
			'code' => 200,
			'body' => '{"hits":[1]}',
		);
	}
}
