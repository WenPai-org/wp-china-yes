<?php
/**
 * List CRUD skeleton (Track D / E08 · 0.4): option-storage items via Action.
 *
 * Full WP_List_Table skin, table/cpt storage, and bulk delete are deferred.
 * Fold / endpoint-like rows: compose Card (UI helpers); never invent EndpointCard.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/traits/trait-wenpai-admin-collection-helpers.php';

if ( ! class_exists( 'Wenpai_Admin_Collection', false ) ) {

	/**
	 * Register a thin option-backed collection with save/delete Actions.
	 */
	class Wenpai_Admin_Collection {
		use Wenpai_Admin_Collection_Helpers;

		/**
		 * Registered collections: id => instance.
		 *
		 * @var array<string, self>
		 */
		private static $registry = array();

		/**
		 * Collection identifier.
		 *
		 * @var string
		 */
		private $id;

		/**
		 * Storage backend; only option storage is implemented in this slice.
		 *
		 * @var string option|table|cpt
		 */
		private $storage;

		/**
		 * Option name used for option-backed storage.
		 *
		 * @var string
		 */
		private $option;

		/**
		 * Capability required to save or delete items.
		 *
		 * @var string
		 */
		private $capability;

		/**
		 * Nested field schema (same shape as Settings field children).
		 *
		 * @var array<string, array>
		 */
		private $fields;

		/**
		 * User-facing labels.
		 *
		 * @var array<string, string>
		 */
		private $labels;

		/**
		 * Register a thin option-backed collection with save/delete Actions.
		 *
		 * @param array $args {
		 *     Collection registration arguments.
		 *     @type string $id         Required.
		 *     @type string $storage    option|table|cpt. Only option is wired.
		 *     @type string $option     Option name when storage=option (default wenpai_col_{id}).
		 *     @type array  $fields     Item field schema.
		 *     @type string $capability Default manage_options.
		 *     @type array  $labels     list_title, add, edit, save, delete, delete_confirm, empty.
		 * }
		 * @return self|null
		 */
		public static function register( array $args ) {
			$id = isset( $args['id'] ) ? sanitize_key( (string) $args['id'] ) : '';
			if ( '' === $id ) {
				if ( function_exists( '_doing_it_wrong' ) ) {
					_doing_it_wrong( __METHOD__, 'id is required.', '0.4.0' );
				}
				return null;
			}
			if ( isset( self::$registry[ $id ] ) ) {
				return self::$registry[ $id ];
			}
			$storage = isset( $args['storage'] ) ? sanitize_key( (string) $args['storage'] ) : 'option';
			if ( ! in_array( $storage, array( 'option', 'table', 'cpt' ), true ) ) {
				$storage = 'option';
			}
			$option                = isset( $args['option'] ) ? sanitize_key( (string) $args['option'] ) : 'wenpai_col_' . $id;
			$fields                = isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : array();
			$cap                   = isset( $args['capability'] ) ? (string) $args['capability'] : 'manage_options';
			$labels                = wp_parse_args(
				isset( $args['labels'] ) && is_array( $args['labels'] ) ? $args['labels'] : array(),
				array(
					'list_title'     => '条目',
					'add'            => '新增',
					'edit'           => '编辑',
					'save'           => '保存',
					'delete'         => '删除',
					'delete_confirm' => '确认删除该条目',
					'empty'          => '还没有条目。',
					'item_fallback'  => '未命名',
				)
			);
			$inst                  = new self( $id, $storage, $option, $fields, $cap, $labels );
			self::$registry[ $id ] = $inst;
			$inst->hook_actions();
			return $inst;
		}

		/**
		 * Get a registered collection by id.
		 *
		 * @param string $id Collection id.
		 * @return self|null
		 */
		public static function get( $id ) {
			$id = sanitize_key( (string) $id );
			return isset( self::$registry[ $id ] ) ? self::$registry[ $id ] : null;
		}

		/**
		 * Initialize a collection definition.
		 *
		 * @param string               $id         Collection id.
		 * @param string               $storage    Storage backend.
		 * @param string               $option     Option name.
		 * @param array<string,array>  $fields     Field schema.
		 * @param string               $capability Required capability.
		 * @param array<string,string> $labels     User-facing labels.
		 */
		private function __construct( $id, $storage, $option, array $fields, $capability, array $labels ) {
			$this->id         = $id;
			$this->storage    = $storage;
			$this->option     = $option;
			$this->fields     = $fields;
			$this->capability = $capability;
			$this->labels     = $labels;
		}

		/**
		 * Return the collection id.
		 *
		 * @return string
		 */
		public function id() {
			return $this->id;
		}

		/**
		 * Return the storage backend.
		 *
		 * @return string
		 */
		public function storage() {
			return $this->storage;
		}

		/**
		 * Return the option name.
		 *
		 * @return string
		 */
		public function option() {
			return $this->option;
		}

		/**
		 * Return the field schema.
		 *
		 * @return array<string, array>
		 */
		public function fields() {
			return $this->fields;
		}

		/**
		 * All items as id => data (option storage only).
		 *
		 * @return array<string, array>
		 */
		public function items() {
			if ( 'option' !== $this->storage ) {
				return array();
			}
			$raw = function_exists( 'get_option' ) ? get_option( $this->option, array() ) : array();
			if ( ! is_array( $raw ) ) {
				return array();
			}
			$out = array();
			foreach ( $raw as $iid => $row ) {
				$iid = sanitize_key( (string) $iid );
				if ( '' === $iid || ! is_array( $row ) ) {
					continue;
				}
				$out[ $iid ] = $row;
			}
			return $out;
		}

		/**
		 * Get one item by id.
		 *
		 * @param string $item_id Item id.
		 * @return array|null
		 */
		public function get_item( $item_id ) {
			$item_id = sanitize_key( (string) $item_id );
			$items   = $this->items();
			return isset( $items[ $item_id ] ) ? $items[ $item_id ] : null;
		}

		/**
		 * Sanitize one item against the collection field schema (text/url/email/toggle/number/select).
		 *
		 * @param mixed $raw Raw posted row.
		 * @return array
		 */
		public function sanitize_item( $raw ) {
			$raw = is_array( $raw ) ? $raw : array();
			$out = array();
			foreach ( $this->fields as $fid => $f ) {
				$f    = is_array( $f ) ? $f : array();
				$type = isset( $f['type'] ) ? (string) $f['type'] : 'text';
				$def  = array_key_exists( 'default', $f ) ? $f['default'] : ( 'toggle' === $type ? false : ( 'number' === $type ? 0 : '' ) );
				$v    = array_key_exists( $fid, $raw ) ? $raw[ $fid ] : $def;
				switch ( $type ) {
					case 'toggle':
						$out[ $fid ] = ! empty( $v );
						break;
					case 'number':
						$n = null === $v || '' === $v ? (int) $def : (int) $v;
						if ( isset( $f['min'] ) ) {
							$n = max( (int) $f['min'], $n );
						}
						if ( isset( $f['max'] ) ) {
							$n = min( (int) $f['max'], $n );
						}
						$out[ $fid ] = $n;
						break;
					case 'email':
						if ( null === $v || '' === $v ) {
							$out[ $fid ] = '';
						} elseif ( ! is_scalar( $v ) ) {
							$out[ $fid ] = $def;
						} else {
							$out[ $fid ] = function_exists( 'sanitize_email' ) ? sanitize_email( (string) $v ) : sanitize_text_field( (string) $v );
						}
						break;
					case 'url':
						if ( null === $v || '' === $v ) {
							$out[ $fid ] = '';
						} elseif ( ! is_scalar( $v ) ) {
							$out[ $fid ] = $def;
						} else {
							$out[ $fid ] = function_exists( 'esc_url_raw' )
								? esc_url_raw( (string) $v, array( 'http', 'https' ) )
								: sanitize_text_field( (string) $v );
						}
						break;
					case 'select':
						$v           = is_scalar( $v ) ? (string) $v : '';
						$choices     = isset( $f['choices'] ) && is_array( $f['choices'] ) ? $f['choices'] : array();
						$out[ $fid ] = array_key_exists( $v, $choices ) ? $v : $def;
						break;
					default:
						$out[ $fid ] = null === $v || ! is_scalar( $v ) ? $def : sanitize_text_field( (string) $v );
				}
			}
			return $out;
		}

		/**
		 * Persist an item (create when $item_id empty). Option storage only.
		 *
		 * @param string      $item_id Existing id or ''.
		 * @param array|mixed $data   Raw data.
		 * @return string|false New/existing id, or false on unsupported storage.
		 */
		public function save_item( $item_id, $data ) {
			if ( 'option' !== $this->storage ) {
				return false;
			}
			$clean   = $this->sanitize_item( $data );
			$items   = $this->items();
			$item_id = sanitize_key( (string) $item_id );
			if ( '' === $item_id ) {
				$item_id = function_exists( 'wp_generate_password' )
					? strtolower( wp_generate_password( 8, false, false ) )
					: substr( md5( wp_json_encode( $clean ) . microtime( true ) ), 0, 8 );
			}
			$items[ $item_id ] = $clean;
			update_option( $this->option, $items, false );
			return $item_id;
		}

		/**
		 * Delete an item from option-backed storage.
		 *
		 * @param string $item_id Item id.
		 * @return bool
		 */
		public function delete_item( $item_id ) {
			if ( 'option' !== $this->storage ) {
				return false;
			}
			$item_id = sanitize_key( (string) $item_id );
			$items   = $this->items();
			if ( ! isset( $items[ $item_id ] ) ) {
				return false;
			}
			unset( $items[ $item_id ] );
			update_option( $this->option, $items, false );
			return true;
		}
	}
}
