<?php
/**
 * Minimal multisite / cron stubs for Plugin::deactivate().
 *
 * Loaded in a separate process only.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed

use WenPai\ChinaYes\Tests\Unit\Core\DeactivateStore;

if ( ! function_exists( 'is_multisite' ) ) {
	/**
	 * Multisite flag.
	 *
	 * @return bool
	 */
	function is_multisite() {
		return DeactivateStore::$multisite;
	}
}

if ( ! function_exists( 'get_current_network_id' ) ) {
	/**
	 * Single network.
	 *
	 * @return int
	 */
	function get_current_network_id() {
		return 1;
	}
}

if ( ! function_exists( 'get_sites' ) ) {
	/**
	 * Page of site ids, honouring number / offset like WP_Site_Query.
	 *
	 * @param array<string, mixed> $args Query args.
	 * @return int[]
	 */
	function get_sites( $args = array() ) {
		DeactivateStore::$get_sites_calls[] = $args;
		$offset                             = isset( $args['offset'] ) ? (int) $args['offset'] : 0;
		$number                             = isset( $args['number'] ) ? (int) $args['number'] : 100;
		$length                             = $number > 0 ? $number : null;
		return array_slice( DeactivateStore::$sites, $offset, $length );
	}
}

if ( ! function_exists( 'switch_to_blog' ) ) {
	/**
	 * Switch blog.
	 *
	 * @param int $blog_id Blog id.
	 * @return true
	 */
	function switch_to_blog( $blog_id ) {
		DeactivateStore::$stack[] = DeactivateStore::$blog;
		DeactivateStore::$blog    = (int) $blog_id;
		return true;
	}
}

if ( ! function_exists( 'restore_current_blog' ) ) {
	/**
	 * Back to the previous blog.
	 *
	 * @return bool
	 */
	function restore_current_blog() {
		if ( array() === DeactivateStore::$stack ) {
			return false;
		}
		DeactivateStore::$blog = (int) array_pop( DeactivateStore::$stack );
		return true;
	}
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	/**
	 * Record which blog cleared which hook. Throws on DeactivateStore::$throw_on_blog.
	 *
	 * @param string $hook Hook name.
	 * @return int
	 * @throws RuntimeException On DeactivateStore::$throw_on_blog.
	 */
	function wp_clear_scheduled_hook( $hook ) {
		if ( DeactivateStore::$throw_on_blog === DeactivateStore::$blog ) {
			throw new RuntimeException( 'cron filter failed' );
		}
		DeactivateStore::$cleared[] = array( DeactivateStore::$blog, (string) $hook );
		return 1;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Read a per-blog option from DeactivateStore.
	 *
	 * @param string $key            Option name.
	 * @param mixed  $fallback_value Fallback value.
	 * @return mixed
	 */
	function get_option( $key, $fallback_value = false ) {
		$blog = DeactivateStore::$blog;
		if ( isset( DeactivateStore::$blog_options[ $blog ] ) && array_key_exists( (string) $key, DeactivateStore::$blog_options[ $blog ] ) ) {
			return DeactivateStore::$blog_options[ $blog ][ (string) $key ];
		}
		return $fallback_value;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * Write a per-blog option into DeactivateStore. Throws on DeactivateStore::$throw_option_on_blog.
	 *
	 * @param string $key      Option name.
	 * @param mixed  $value    Option value.
	 * @param mixed  $autoload Unused.
	 * @return bool
	 * @throws RuntimeException On DeactivateStore::$throw_option_on_blog.
	 */
	function update_option( $key, $value, $autoload = null ) {
		unset( $autoload );
		if ( DeactivateStore::$throw_option_on_blog === DeactivateStore::$blog ) {
			throw new RuntimeException( 'activation option write failed' );
		}
		DeactivateStore::$blog_options[ DeactivateStore::$blog ][ (string) $key ] = $value;
		return true;
	}
}
