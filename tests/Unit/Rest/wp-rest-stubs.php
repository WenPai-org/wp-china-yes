<?php
/**
 * WordPress REST and admin stubs for Rest unit tests. Does not load WordPress.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

// phpcs:disable Generic.Files.OneObjectStructurePerFile -- WP stand-ins grouped like other unit stubs.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO
// phpcs:disable Generic.Classes.DuplicateClassName.Found -- richer WP_Error than Connectivity stub; suites run in separate processes.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- stub HTML for unit tests.

use WenPai\ChinaYes\Tests\Unit\Rest\RestStore;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! class_exists( 'WenPai\\ChinaYes\\Tests\\Unit\\Rest\\RestStore', false ) ) {
	require_once __DIR__ . '/RestStore.php';
}

require_once dirname( __DIR__ ) . '/Config/wp-option-stubs.php';

if ( ! class_exists( 'WP_Error', false ) ) {
	/**
	 * REST error stand-in with code / message / data.
	 */
	class WP_Error {

		/**
		 * Error code.
		 *
		 * @var string
		 */
		public $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		public $message;

		/**
		 * Error data.
		 *
		 * @var mixed
		 */
		public $data;

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}

		/**
		 * Error code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * Error message.
		 *
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * Error data.
		 *
		 * @param string $code Unused.
		 * @return mixed
		 */
		public function get_error_data( $code = '' ) {
			unset( $code );
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Request', false ) ) {
	/**
	 * Minimal REST request.
	 */
	class WP_REST_Request {

		/**
		 * HTTP method.
		 *
		 * @var string
		 */
		public $method = 'GET';

		/**
		 * JSON body.
		 *
		 * @var array<string, mixed>
		 */
		public $json = array();

		/**
		 * Merged params.
		 *
		 * @var array<string, mixed>
		 */
		public $params = array();

		/**
		 * Headers, lowercase names.
		 *
		 * @var array<string, string>
		 */
		public $headers = array();

		/**
		 * Route path.
		 *
		 * @var string
		 */
		public $route = '';

		/**
		 * Header value.
		 *
		 * @param string $key Header name.
		 * @return string|null
		 */
		public function get_header( $key ) {
			$name = strtolower( (string) $key );
			return isset( $this->headers[ $name ] ) ? $this->headers[ $name ] : null;
		}

		/**
		 * JSON params.
		 *
		 * @return array<string, mixed>
		 */
		public function get_json_params() {
			return $this->json;
		}

		/**
		 * All params.
		 *
		 * @return array<string, mixed>
		 */
		public function get_params() {
			return $this->params;
		}

		/**
		 * One param.
		 *
		 * @param string $key Param name.
		 * @return mixed
		 */
		public function get_param( $key ) {
			return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
		}

		/**
		 * Route.
		 *
		 * @return string
		 */
		public function get_route() {
			return $this->route;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response', false ) ) {
	/**
	 * Minimal REST response.
	 */
	class WP_REST_Response {

		/**
		 * Body.
		 *
		 * @var mixed
		 */
		public $data;

		/**
		 * HTTP status.
		 *
		 * @var int
		 */
		public $status;

		/**
		 * Headers.
		 *
		 * @var array<string, string>
		 */
		public $headers = array();

		/**
		 * Constructor.
		 *
		 * @param mixed $data   Body.
		 * @param int   $status Status.
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = (int) $status;
		}

		/**
		 * Set a header.
		 *
		 * @param string $key   Name.
		 * @param string $value Value.
		 * @return void
		 */
		public function header( $key, $value ) {
			$this->headers[ $key ] = (string) $value;
		}

		/**
		 * Body.
		 *
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}

		/**
		 * Status.
		 *
		 * @return int
		 */
		public function get_status() {
			return $this->status;
		}

		/**
		 * Headers.
		 *
		 * @return array<string, string>
		 */
		public function get_headers() {
			return $this->headers;
		}
	}
}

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

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Capability check from RestStore.
	 *
	 * @param string $cap Capability.
	 * @param mixed  ...$args Extra args.
	 * @return bool
	 */
	function current_user_can( $cap, ...$args ) {
		unset( $args );
		return ! empty( RestStore::$caps[ (string) $cap ] );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * Stub current user id.
	 *
	 * @return int
	 */
	function get_current_user_id() {
		return 1;
	}
}

if ( ! function_exists( 'register_meta' ) ) {
	/**
	 * Record register_meta calls.
	 *
	 * @param string               $object_type Object type.
	 * @param string               $meta_key    Key.
	 * @param array<string, mixed> $args        Args.
	 * @return bool
	 */
	function register_meta( $object_type, $meta_key, $args ) {
		RestStore::$user_meta[] = array(
			'object_type' => $object_type,
			'meta_key'    => $meta_key,
			'args'        => $args,
		);
		return true;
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
		if ( 'wp_rest' === $action ) {
			return ! empty( RestStore::$nonces[ (string) $nonce ] ) ? 1 : false;
		}
		if ( isset( RestStore::$admin_nonces[ (string) $action ] ) && RestStore::$admin_nonces[ (string) $action ] === (string) $nonce ) {
			return 1;
		}
		return false;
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
		RestStore::$routes[] = array(
			'namespace' => $ns,
			'route'     => $route,
			'args'      => $args,
		);
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Record an action.
	 *
	 * @param string $tag      Hook.
	 * @param mixed  $callback Callback.
	 * @param int    $priority Priority.
	 * @param int    $accepted Args.
	 * @return true
	 */
	function add_action( $tag, $callback, $priority = 10, $accepted = 1 ) {
		unset( $priority, $accepted );
		RestStore::$hooks[ $tag ][] = $callback;
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * Record a filter.
	 *
	 * @param string $tag      Hook.
	 * @param mixed  $callback Callback.
	 * @param int    $priority Priority.
	 * @param int    $accepted Args.
	 * @return true
	 */
	function add_filter( $tag, $callback, $priority = 10, $accepted = 1 ) {
		return add_action( $tag, $callback, $priority, $accepted );
	}
}

if ( ! function_exists( 'add_menu_page' ) ) {
	/**
	 * Record a top-level menu page.
	 *
	 * @param string   $page_title  Title.
	 * @param string   $menu_title  Menu title.
	 * @param string   $capability  Capability.
	 * @param string   $menu_slug   Slug.
	 * @param callable $callback    Render callback.
	 * @param string   $icon        Icon.
	 * @param int      $position    Position.
	 * @return string
	 */
	function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '', $icon = '', $position = null ) {
		RestStore::$menus[] = array(
			'page_title' => $page_title,
			'menu_title' => $menu_title,
			'capability' => $capability,
			'menu_slug'  => $menu_slug,
			'callback'   => $callback,
			'icon'       => $icon,
			'position'   => $position,
		);
		return $menu_slug;
	}
}

if ( ! function_exists( 'add_submenu_page' ) ) {
	/**
	 * Record a hidden submenu page.
	 *
	 * @param string|null $parent_slug Parent slug. Null hides the item.
	 * @param string      $page_title  Title.
	 * @param string      $menu_title  Menu title.
	 * @param string      $capability  Capability.
	 * @param string      $menu_slug   Slug.
	 * @param callable    $callback    Render callback.
	 * @return string
	 */
	function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback = '' ) {
		RestStore::$pages[] = array(
			'parent'     => $parent_slug,
			'page_title' => $page_title,
			'menu_title' => $menu_title,
			'capability' => $capability,
			'menu_slug'  => $menu_slug,
			'callback'   => $callback,
		);
		return $menu_slug;
	}
}

require_once __DIR__ . '/wp-rest-stubs-part2.php';
