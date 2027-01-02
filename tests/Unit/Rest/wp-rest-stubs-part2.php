<?php
/**
 * WordPress REST/Admin stub functions (part 2).
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);
use WenPai\ChinaYes\Tests\Unit\Rest\RestStore;

if ( ! function_exists( 'wp_nonce_field' ) ) {
	/**
	 * Print a nonce hidden field.
	 *
	 * @param string $action   Action.
	 * @param string $name     Field name.
	 * @param bool   $referer  Unused.
	 * @param bool   $do_echo  Echo.
	 * @return string
	 */
	function wp_nonce_field( $action, $name = '_wpnonce', $referer = true, $do_echo = true ) {
		unset( $referer );
		$html = '<input type="hidden" name="' . htmlspecialchars( (string) $name, ENT_QUOTES, 'UTF-8' ) . '" value="' . htmlspecialchars( (string) $action, ENT_QUOTES, 'UTF-8' ) . '" />';
		if ( $do_echo ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- stub HTML for unit tests.
		}
		return $html;
	}
}

if ( ! function_exists( 'check_admin_referer' ) ) {
	/**
	 * Verify an admin form nonce or wp_die().
	 *
	 * @param string $action Action.
	 * @param string $query  Field name.
	 * @return true
	 */
	function check_admin_referer( $action, $query = '_wpnonce' ) {
		$token = '';
		if ( isset( $_POST[ $query ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- this is the verifier.
			$token = (string) $_POST[ $query ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- stub.
		}
		if ( isset( RestStore::$admin_nonces[ (string) $action ] ) && RestStore::$admin_nonces[ (string) $action ] === $token ) {
			return true;
		}
		wp_die( 'Invalid nonce.', 403 );
		return false;
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	/**
	 * Record a die. Optionally throw.
	 *
	 * @param string $message Message.
	 * @param int    $status  Status.
	 * @return void
	 * @throws RuntimeException When RestStore::$die_throws is true.
	 */
	function wp_die( $message = '', $status = 500 ) {
		RestStore::$die        = (string) $message;
		RestStore::$die_status = (int) $status;
		if ( RestStore::$die_throws ) {
			throw new RuntimeException( (string) $message, (int) $status ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message, not HTML output.
		}
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * Identity unslash.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return $value;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Lowercase slug.
	 *
	 * @param mixed $key Raw key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $key ) );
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

if ( ! function_exists( 'esc_html__' ) ) {
	/**
	 * Identity escaped translation.
	 *
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function esc_html__( $text, $domain = 'default' ) {
		unset( $domain );
		return $text;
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

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Escape attribute.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	/**
	 * Escape URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url( $url ) {
		return $url;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	/**
	 * Admin URL stand-in.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	function admin_url( $path = '' ) {
		return 'http://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	/**
	 * Record a redirect and throw so unit tests do not hit exit.
	 *
	 * @param string $location Redirect URL.
	 * @param int    $status   Unused.
	 * @param string $x_by     Unused.
	 * @return void
	 * @throws RuntimeException Always, with the location as the message.
	 */
	function wp_safe_redirect( $location, $status = 302, $x_by = 'WordPress' ) {
		unset( $status, $x_by );
		RestStore::$redirect = (string) $location;
		throw new RuntimeException( (string) $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- test control flow, not HTML.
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
		return RestStore::$transients[ $key ] ?? false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	/**
	 * Write a test transient.
	 *
	 * @param string $key   Name.
	 * @param mixed  $value Value.
	 * @param int    $ttl   Unused.
	 * @return true
	 */
	function set_transient( $key, $value, $ttl = 0 ) {
		unset( $ttl );
		RestStore::$transients[ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'wp_cache_flush' ) ) {
	/**
	 * Record a global object-cache flush.
	 *
	 * @return true
	 */
	function wp_cache_flush() {
		++RestStore::$cache_flushes;
		return true;
	}
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	/**
	 * Record a script enqueue.
	 *
	 * @param string             $handle    Handle.
	 * @param string             $src       Src.
	 * @param array<int, string> $deps      Dependencies.
	 * @param string|bool|null   $ver       Version.
	 * @param bool               $in_footer Footer.
	 * @return void
	 */
	function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
		RestStore::$scripts[] = array(
			'handle'    => $handle,
			'src'       => $src,
			'deps'      => $deps,
			'ver'       => $ver,
			'in_footer' => $in_footer,
		);
	}
}

if ( ! function_exists( 'wp_enqueue_style' ) ) {
	/**
	 * Record a style enqueue.
	 *
	 * @param string             $handle Handle.
	 * @param string             $src    Src.
	 * @param array<int, string> $deps   Dependencies.
	 * @param string|bool|null   $ver    Version.
	 * @return void
	 */
	function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
		unset( $handle, $src, $deps, $ver );
	}
}

if ( ! function_exists( 'wp_add_inline_script' ) ) {
	/**
	 * Record inline JS.
	 *
	 * @param string $handle   Handle.
	 * @param string $data     JS.
	 * @param string $position Position.
	 * @return true
	 */
	function wp_add_inline_script( $handle, $data, $position = 'after' ) {
		RestStore::$inline[] = array(
			'handle'   => $handle,
			'data'     => $data,
			'position' => $position,
		);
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

if ( ! function_exists( 'wp_create_nonce' ) ) {
	/**
	 * Stable nonce.
	 *
	 * @param string $action Action.
	 * @return string
	 */
	function wp_create_nonce( $action ) {
		return 'nonce-' . $action;
	}
}

if ( ! function_exists( 'rest_url' ) ) {
	/**
	 * REST root.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	function rest_url( $path = '' ) {
		return 'http://example.test/wp-json/' . ltrim( (string) $path, '/' );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Raw URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function esc_url_raw( $url ) {
		return $url;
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
RestStore::reset();
