<?php
/**
 * WordPress 6.9+ Core Abilities and WP_Error stubs for isolated unit tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed

use WenPai\ChinaYes\Tests\Unit\Abilities\AbilityStore;

require_once dirname( __DIR__ ) . '/Migration/wp-option-stubs.php';

if ( ! class_exists( 'WP_Error', false ) ) {
	/**
	 * Minimal WP_Error stand-in for offline tests.
	 */
	class WP_Error {

		/**
		 * Error code.
		 *
		 * @var string
		 */
		private string $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		private string $message;

		/**
		 * Error payload.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * Construct a WP_Error stub.
		 *
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Optional payload.
		 */
		public function __construct( string $code = '', string $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/**
		 * Return error code.
		 *
		 * @return string
		 */
		public function get_error_code(): string {
			return $this->code;
		}

		/**
		 * Return error message.
		 *
		 * @return string
		 */
		public function get_error_message(): string {
			return $this->message;
		}

		/**
		 * Return error data.
		 *
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Check whether value is a WP_Error.
	 *
	 * @param mixed $thing Candidate value.
	 * @return bool
	 */
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * Record an action hook.
	 *
	 * @param string   $tag      Hook name.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 * @param int      $args     Accepted args.
	 * @return bool
	 */
	function add_action( string $tag, $callback, int $priority = 10, int $args = 1 ): bool {
		AbilityStore::$actions[ $tag ][] = array( $callback, $priority, $args );
		return true;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Simulate capability checks.
	 *
	 * @param string $capability Capability slug.
	 * @return bool
	 */
	function current_user_can( string $capability ): bool {
		return 'manage_options' === $capability && AbilityStore::$is_admin;
	}
}

if ( ! function_exists( 'wp_has_ability_category' ) ) {
	/**
	 * Check whether an ability category is registered.
	 *
	 * @param string $slug Category slug.
	 * @return bool
	 */
	function wp_has_ability_category( string $slug ): bool {
		return isset( AbilityStore::$categories[ $slug ] );
	}
}

if ( ! function_exists( 'wp_register_ability_category' ) ) {
	/**
	 * Register an ability category.
	 *
	 * @param string               $slug Category slug.
	 * @param array<string, mixed> $args Category args.
	 * @return array<string, mixed>
	 */
	function wp_register_ability_category( string $slug, array $args ): array {
		AbilityStore::$categories[ $slug ] = $args;
		return $args;
	}
}

if ( ! function_exists( 'wp_has_ability' ) ) {
	/**
	 * Check whether an ability is registered.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	function wp_has_ability( string $name ): bool {
		return isset( AbilityStore::$abilities[ $name ] );
	}
}

if ( ! function_exists( 'wp_register_ability' ) ) {
	/**
	 * Register an ability.
	 *
	 * @param string               $name Ability name.
	 * @param array<string, mixed> $args Ability args.
	 * @return array<string, mixed>
	 */
	function wp_register_ability( string $name, array $args ): array {
		AbilityStore::$abilities[ $name ] = $args;
		return $args;
	}
}
