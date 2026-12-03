<?php
/**
 * WordPress stubs for Admin unit tests. Does not load WordPress.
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
	define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! class_exists( 'WenPai\\ChinaYes\\Tests\\Unit\\Admin\\AdminStore', false ) ) {
	require_once __DIR__ . '/AdminStore.php';
}

require_once dirname( __DIR__ ) . '/Config/wp-option-stubs.php';

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

if ( ! class_exists( 'WP_Error', false ) ) {
	/**
	 * REST error stand-in.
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
		 * Params.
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
			return '';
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

if ( ! function_exists( 'get_transient' ) ) {
	/**
	 * Read a test transient.
	 *
	 * @param string $key Name.
	 * @return mixed
	 */
	function get_transient( $key ) {
		return AdminStore::$transients[ $key ] ?? false;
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
		AdminStore::$transients[ $key ] = $value;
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
		AdminStore::$hooks[ $tag ][] = $callback;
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

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * Run registered test filter callbacks from AdminStore::$hooks.
	 *
	 * @param string $tag     Filter name.
	 * @param mixed  $value   Initial value.
	 * @param mixed  ...$args Extra arguments.
	 * @return mixed
	 */
	function apply_filters( $tag, $value, ...$args ) {
		if ( ! empty( AdminStore::$hooks[ $tag ] ) && is_array( AdminStore::$hooks[ $tag ] ) ) {
			foreach ( AdminStore::$hooks[ $tag ] as $callback ) {
				if ( is_callable( $callback ) ) {
					$value = $callback( $value, ...$args );
				}
			}
		}
		return $value;
	}
}

if ( ! function_exists( 'has_action' ) ) {
	/**
	 * Whether any test callback is registered for an action hook.
	 *
	 * @param string $tag Hook name.
	 * @return bool
	 */
	function has_action( $tag ) {
		return ! empty( AdminStore::$hooks[ $tag ] ) && is_array( AdminStore::$hooks[ $tag ] );
	}
}

if ( ! function_exists( 'do_action' ) ) {
	/**
	 * Run recorded test action callbacks from AdminStore::$hooks.
	 *
	 * @param string $tag     Hook name.
	 * @param mixed  ...$args Extra arguments.
	 * @return void
	 */
	function do_action( $tag, ...$args ) {
		if ( ! empty( AdminStore::$hooks[ $tag ] ) && is_array( AdminStore::$hooks[ $tag ] ) ) {
			foreach ( AdminStore::$hooks[ $tag ] as $callback ) {
				if ( is_callable( $callback ) ) {
					$callback( ...$args );
				}
			}
		}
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
		AdminStore::$routes[] = array(
			'namespace' => $ns,
			'route'     => $route,
			'args'      => $args,
		);
		return true;
	}
}

require_once __DIR__ . '/wp-admin-stubs-part2.php';
