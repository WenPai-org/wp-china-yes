<?php
/**
 * WordPress stubs for Admin unit tests (part 2). Does not load WordPress.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

// phpcs:disable Generic.Files.OneObjectStructurePerFile -- WP stand-ins grouped like other unit stubs.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO
// phpcs:disable Generic.Classes.DuplicateClassName.Found -- suite runs in its own process.

use WenPai\ChinaYes\Tests\Unit\Admin\AdminStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Capability check from AdminStore.
	 *
	 * @param string $cap Capability.
	 * @return bool
	 */
	function current_user_can( $cap ) {
		return ! empty( AdminStore::$caps[ (string) $cap ] );
	}
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
	/**
	 * REST nonce check.
	 *
	 * @param string $nonce  Token.
	 * @param string $action Action.
	 * @return int|false
	 */
	function wp_verify_nonce( $nonce, $action ) {
		if ( ! in_array( $action, array( 'wp_rest', 'wpcy_reset_ui_mode_action' ), true ) ) {
			return false;
		}
		return ! empty( AdminStore::$nonces[ (string) $nonce ] ) ? 1 : false;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * Deterministic admin user ID for Admin unit tests.
	 *
	 * @return int
	 */
	function get_current_user_id() {
		return 1;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Identity translation that records calls for pre-init guard tests.
	 *
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function __( $text, $domain = 'default' ) {
		AdminStore::$translations[] = array(
			'text'   => (string) $text,
			'domain' => (string) $domain,
		);
		return $text;
	}
}

if ( ! function_exists( 'did_action' ) ) {
	/**
	 * Action counter backed by AdminStore::$did_actions.
	 *
	 * @param string $hook_name Hook name.
	 * @return int
	 */
	function did_action( $hook_name ) {
		return (int) ( AdminStore::$did_actions[ (string) $hook_name ] ?? 0 );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	/**
	 * Escape HTML.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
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

if ( ! function_exists( 'wp_next_scheduled' ) ) {
	/**
	 * No scheduled events in unit tests.
	 *
	 * @param string $hook Hook.
	 * @return false
	 */
	function wp_next_scheduled( $hook ) {
		unset( $hook );
		return false;
	}
}

if ( ! function_exists( 'wp_schedule_event' ) ) {
	/**
	 * Record a schedule.
	 *
	 * @param int    $timestamp Timestamp.
	 * @param string $recurrence Recurrence.
	 * @param string $hook       Hook.
	 * @return true
	 */
	function wp_schedule_event( $timestamp, $recurrence, $hook ) {
		unset( $timestamp, $recurrence, $hook );
		return true;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * JSON encode.
	 *
	 * @param mixed $data Data.
	 * @return string|false
	 */
	function wp_json_encode( $data ) {
		return json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- this is the wp_json_encode stub.
	}
}

if ( ! function_exists( 'sanitize_html_class' ) ) {
	/**
	 * HTML class token.
	 *
	 * @param string $css_class Class.
	 * @return string
	 */
	function sanitize_html_class( $css_class ) {
		return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $css_class );
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	/**
	 * Drop a test transient.
	 *
	 * @param string $key Name.
	 * @return true
	 */
	function delete_transient( $key ) {
		unset( AdminStore::$transients[ $key ] );
		return true;
	}
}

if ( ! function_exists( 'get_sites' ) ) {
	/**
	 * Blog ids from AdminStore::$sites (fields => ids).
	 *
	 * @param array<string, mixed> $args Args.
	 * @return list<int>
	 */
	function get_sites( $args = array() ) {
		unset( $args );
		return AdminStore::$sites;
	}
}

if ( ! function_exists( 'switch_to_blog' ) ) {
	/**
	 * Switch the per-blog site option bag.
	 *
	 * @param int $blog_id Blog id.
	 * @return true
	 */
	function switch_to_blog( $blog_id ) {
		AdminStore::$blog_stack[] = AdminStore::$blog_id;
		AdminStore::use_blog( (int) $blog_id );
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
		if ( array() === AdminStore::$blog_stack ) {
			return false;
		}
		AdminStore::use_blog( (int) array_pop( AdminStore::$blog_stack ) );
		return true;
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	/**
	 * Admin request flag from AdminStore.
	 *
	 * @return bool
	 */
	function is_admin() {
		return ! empty( AdminStore::$is_admin );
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
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stub for wp_parse_url.
		return is_array( $parts ) ? $parts : false;
	}
}

if ( ! function_exists( 'wp_remote_get' ) ) {
	/**
	 * Record an HTTP GET. Unit tests never leave the machine.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>|WP_Error
	 */
	function wp_remote_get( $url, $args = array() ) {
		AdminStore::$http[] = array(
			'url'  => (string) $url,
			'args' => is_array( $args ) ? $args : array(),
		);
		if ( array() !== AdminStore::$http_responses ) {
			$next = array_shift( AdminStore::$http_responses );
			if ( $next instanceof WP_Error ) {
				return $next;
			}
			$code = is_array( $next ) && isset( $next['code'] ) ? (int) $next['code'] : 200;
			$body = is_array( $next ) && isset( $next['body'] ) ? (string) $next['body'] : '';
			return array(
				'response' => array(
					'code' => $code,
				),
				'body'     => $body,
			);
		}
		return new WP_Error( 'http_disabled', 'no network in unit tests' );
	}
}

if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	/**
	 * Record an SSRF-safe HTTP GET. Unit tests never leave the machine.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>|WP_Error
	 */
	function wp_safe_remote_get( $url, $args = array() ) {
		++AdminStore::$safe_http_calls;
		return wp_remote_get( $url, $args );
	}
}

if ( ! function_exists( 'wp_remote_post' ) ) {
	/**
	 * Record an HTTP POST. Unit tests never leave the machine.
	 *
	 * @param string               $url  URL.
	 * @param array<string, mixed> $args Args.
	 * @return array<string, mixed>|WP_Error
	 */
	function wp_remote_post( $url, $args = array() ) {
		return wp_remote_get( $url, $args );
	}
}

if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	/**
	 * HTTP status code from a canned WP HTTP response array.
	 *
	 * @param mixed $response Response.
	 * @return int
	 */
	function wp_remote_retrieve_response_code( $response ) {
		if ( is_array( $response ) && isset( $response['response']['code'] ) ) {
			return (int) $response['response']['code'];
		}
		return 0;
	}
}

if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	/**
	 * Body string from a canned WP HTTP response array.
	 *
	 * @param mixed $response Response.
	 * @return string
	 */
	function wp_remote_retrieve_body( $response ) {
		if ( is_array( $response ) && isset( $response['body'] ) && is_string( $response['body'] ) ) {
			return $response['body'];
		}
		return '';
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Escape an attribute.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	/**
	 * Minimal query-arg builder for unit tests.
	 *
	 * @param array<string, mixed>|string $args Query args or key.
	 * @param string                      $url  Base URL.
	 * @return string
	 */
	function add_query_arg( $args, $url = '' ) {
		if ( ! is_array( $args ) ) {
			return (string) $url;
		}
		$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
		return (string) $url . $sep . http_build_query( $args );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Sanitize key stub.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! class_exists( '\Wenpai_Admin_Menu', false ) ) {
	require_once dirname( __DIR__, 3 ) . '/lib/wenpai-admin-ui/php/class-wenpai-admin-menu.php';
}
\Wenpai_Admin_Menu::register(
	array(
		'slug'         => 'wpcy',
		'top_level'    => true,
		'legacy_slugs' => array( 'wp-china-yes' ),
	)
);
