<?php
/**
 * WordPress function stubs for Apps unit tests. Loaded by wp-apps-stubs.php.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

use WenPai\ChinaYes\Tests\Unit\Apps\AppsStore;

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Whether $thing is WP_Error.
	 *
	 * @param mixed $thing Candidate.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Identity translation.
	 *
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function __( $text, $domain = 'default' ) {
		unset( $domain );
		return $text;
	}
}

if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	/**
	 * Deterministic request id.
	 *
	 * @return string
	 */
	function wp_generate_uuid4() {
		return 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee';
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	/**
	 * Read a test transient.
	 *
	 * @param string $key Name.
	 * @return mixed
	 */
	function get_transient( $key ) {
		return AppsStore::$transients[ $key ] ?? false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	/**
	 * Write a test transient.
	 *
	 * @param string $key   Name.
	 * @param mixed  $value Value.
	 * @param int    $ttl   TTL, recorded for assertions.
	 * @return true
	 */
	function set_transient( $key, $value, $ttl = 0 ) {
		AppsStore::$transients[ $key ]     = $value;
		AppsStore::$transient_ttls[ $key ] = (int) $ttl;
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	/**
	 * Delete a test transient.
	 *
	 * @param string $key Name.
	 * @return bool
	 */
	function delete_transient( $key ) {
		$had = array_key_exists( $key, AppsStore::$transients );
		unset( AppsStore::$transients[ $key ], AppsStore::$transient_ttls[ $key ] );
		return $had;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	/**
	 * No options are stored in this suite.
	 *
	 * @param string $key Name.
	 * @return bool
	 */
	function delete_option( $key ) {
		unset( $key );
		return false;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * Register a test filter (priority and arg count ignored).
	 *
	 * @param string   $tag      Hook.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 * @param int      $accepted Args.
	 * @return true
	 */
	function add_filter( $tag, $callback, $priority = 10, $accepted = 1 ) {
		unset( $priority, $accepted );
		AppsStore::$filters[ $tag ][] = $callback;
		return true;
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * Record a REST route.
	 *
	 * @param string               $ns    Namespace.
	 * @param string               $route Route.
	 * @param array<string, mixed> $args  Args.
	 * @return true
	 */
	function register_rest_route( $ns, $route, $args ) {
		AppsStore::$routes[] = array(
			'namespace' => $ns,
			'route'     => $route,
			'args'      => $args,
		);
		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Run filters registered with add_filter(); identity when none.
	 *
	 * @param string $tag     Hook.
	 * @param mixed  $value   Value.
	 * @param mixed  ...$args Extra args.
	 * @return mixed
	 */
	function apply_filters( $tag, $value, ...$args ) {
		foreach ( AppsStore::$filters[ $tag ] ?? array() as $callback ) {
			$value = call_user_func( $callback, $value, ...$args );
		}
		return $value;
	}
}

if ( ! function_exists( 'wp_remote_get' ) ) {
	/**
	 * GET through pre_http_request only; no real network in unit tests.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>|WP_Error
	 */
	function wp_remote_get( $url, $args = array() ) {
		$pre = apply_filters( 'pre_http_request', false, $args, $url );
		if ( false !== $pre ) {
			return $pre;
		}
		return new WP_Error( 'http_request_failed', 'No network in unit tests.' );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	/**
	 * Response code.
	 *
	 * @param mixed $response Response.
	 * @return int|string
	 */
	function wp_remote_retrieve_response_code( $response ) {
		if ( ! is_array( $response ) || ! isset( $response['response']['code'] ) ) {
			return '';
		}
		return (int) $response['response']['code'];
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	/**
	 * Response body.
	 *
	 * @param mixed $response Response.
	 * @return string
	 */
	function wp_remote_retrieve_body( $response ) {
		if ( ! is_array( $response ) || ! isset( $response['body'] ) ) {
			return '';
		}
		return (string) $response['body'];
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Read a test option from AppsStore::$options.
	 *
	 * @param string $key     Name.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	function get_option( $key, $fallback = false ) {
		return array_key_exists( $key, AppsStore::$options ) ? AppsStore::$options[ $key ] : $fallback;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * Persist a test option in AppsStore::$options.
	 *
	 * @param string   $key      Name.
	 * @param mixed    $value    Value.
	 * @param bool|int $autoload Autoload flag.
	 * @return true
	 */
	function update_option( $key, $value, $autoload = null ) {
		unset( $autoload );
		AppsStore::$options[ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'get_site_option' ) ) {
	/**
	 * Missing site option.
	 *
	 * @param string $key     Name.
	 * @param mixed  $fallback Fallback.
	 * @return mixed
	 */
	function get_site_option( $key, $fallback = false ) {
		unset( $key );
		return $fallback;
	}
}

if ( ! function_exists( 'is_multisite' ) ) {
	/**
	 * Single site unless a test sets AppsStore::$multisite.
	 */
	function is_multisite() {
		return AppsStore::$multisite;
	}
}

if ( ! function_exists( 'get_sites' ) ) {
	/**
	 * Blog ids from AppsStore::$sites (fields => ids).
	 *
	 * @param array<string, mixed> $args Args.
	 * @return list<int>
	 */
	function get_sites( $args = array() ) {
		unset( $args );
		return AppsStore::$sites;
	}
}

if ( ! function_exists( 'switch_to_blog' ) ) {
	/**
	 * Switch the per-blog transient bag.
	 *
	 * @param int $blog_id Blog id.
	 * @return true
	 */
	function switch_to_blog( $blog_id ) {
		AppsStore::$blog_stack[] = AppsStore::$blog_id;
		AppsStore::use_blog( (int) $blog_id );
		return true;
	}
}

if ( ! function_exists( 'restore_current_blog' ) ) {
	/**
	 * Back to the blog before the last switch_to_blog().
	 *
	 * @return bool
	 */
	function restore_current_blog() {
		if ( array() === AppsStore::$blog_stack ) {
			return false;
		}
		AppsStore::use_blog( (int) array_pop( AppsStore::$blog_stack ) );
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * No-op action registration.
	 *
	 * @param string $tag      Hook.
	 * @param mixed  $callback Callback.
	 * @param int    $priority Priority.
	 * @param int    $accepted Args.
	 * @return true
	 */
	function add_action( $tag, $callback, $priority = 10, $accepted = 1 ) {
		unset( $tag, $callback, $priority, $accepted );
		return true;
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	/**
	 * Parse a URL.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|false
	 */
	function wp_parse_url( $url ) {
		return parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit stub.
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Always true in this suite (capability is tested in Rest).
	 *
	 * @param string $cap Capability.
	 * @return bool
	 */
	function current_user_can( $cap ) {
		unset( $cap );
		return true;
	}
}
