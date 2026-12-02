<?php
/**
 * AJAX endpoints, posted values, settings notices, and conditional tabs.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Ajax', false ) ) {
	/**
	 * AJAX endpoints, posted values, settings notices, and conditional tabs.
	 */
	trait Wenpai_Admin_Settings_Ajax {

		// --- AJAX actions (field buttons, plugin preview cards) ---

		/**
		 * Hook the kit 0.8 picker endpoints once per request. Fixed action names
		 * (wenpai_entity_lookup / wenpai_file_upload): several plugins vendoring
		 * this kit share one hook because the class is defined once.
		 */
		private static function ensure_ajax_endpoints() {
			if ( self::$ajax_endpoints || ! function_exists( 'add_action' ) ) {
				return;
			}
			self::$ajax_endpoints = true;
			add_action( 'wp_ajax_wenpai_entity_lookup', array( __CLASS__, 'ajax_entity_lookup' ) );
			add_action( 'wp_ajax_wenpai_file_upload', array( __CLASS__, 'ajax_file_upload' ) );
		}

		/**
		 * Enqueue the media modal assets, but only on pages that belong to a
		 * kit-registered plugin (Wenpai_Admin_Menu::owns_page). Schemas with a
		 * `media` field need wp.media for the picker; loading it on every admin
		 * page would cost every plugin visitor the media stack for nothing.
		 * Products rendering the form outside a kit-registered page call
		 * wp_enqueue_media() themselves.
		 */
		public static function maybe_enqueue_media() {
			if ( ! self::$needs_media || wp_doing_ajax() || ! function_exists( 'wp_enqueue_media' ) ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only asset scoping, not form processing.
			$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( '' === $page || ! class_exists( 'Wenpai_Admin_Menu', false ) || ! Wenpai_Admin_Menu::owns_page( $page ) ) {
				return;
			}
			wp_enqueue_media();
		}

		/**
		 * The wp_ajax_wenpai_entity_lookup endpoint: entity picker search. Nonce action and
		 * capability depend on kind (post→edit_posts, term→manage_categories,
		 * user→list_users); failures wp_die(-1). Returns up to 20 items of
		 * array( id, label, meta ); empty q lists the most recent 20.
		 */
		public static function ajax_entity_lookup() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified on the next line.
			$nonce = isset( $_REQUEST['_ajax_nonce'] ) && is_scalar( $_REQUEST['_ajax_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['_ajax_nonce'] ) ) : '';
			if ( ! function_exists( 'wp_verify_nonce' ) || false === wp_verify_nonce( $nonce, 'wenpai_entity_lookup' ) ) {
				wp_die( -1 );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup params, each sanitized.
			$kind = isset( $_REQUEST['kind'] ) && is_scalar( $_REQUEST['kind'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['kind'] ) ) : 'post';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup params, each sanitized.
			$object = isset( $_REQUEST['object'] ) && is_scalar( $_REQUEST['object'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['object'] ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only lookup params, each sanitized.
			$q = isset( $_REQUEST['q'] ) && is_scalar( $_REQUEST['q'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['q'] ) ) : '';
			if ( ! in_array( $kind, array( 'post', 'term', 'user' ), true ) ) {
				wp_die( -1 );
			}
			$cap = 'post' === $kind ? 'edit_posts' : ( 'term' === $kind ? 'manage_categories' : 'list_users' );
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( $cap ) ) {
				wp_die( -1 );
			}
			$items = 'post' === $kind
				? self::lookup_posts( $object, $q )
				: ( 'term' === $kind ? self::lookup_terms( $object, $q ) : self::lookup_users( $q ) );
			wp_send_json_success( array( 'items' => $items ) );
		}

		/**
		 * Post lookup for ajax_entity_lookup(). object is a comma list of post
		 * types (empty = post); q empty lists the 20 newest.
		 *
		 * @param string $object_name Comma-separated post types.
		 * @param string $q      Search string.
		 * @return array<int, array{id: int, label: string, meta: string}>
		 */
		private static function lookup_posts( $object_name, $q ) {
			$raw_types = array();
			foreach ( explode( ',', (string) $object_name ) as $t ) {
				$t = sanitize_key( $t );
				if ( '' !== $t && ! in_array( $t, $raw_types, true ) ) {
					$raw_types[] = $t;
				}
			}
			if ( array() === $raw_types ) {
				$raw_types = array( 'post' );
			}
			if ( ! function_exists( 'get_posts' ) ) {
				return array();
			}
			$types            = array();
			$can_read_private = true;
			foreach ( $raw_types as $t ) {
				if ( function_exists( 'get_post_type_object' ) ) {
					$pto = get_post_type_object( $t );
					if ( ! is_object( $pto ) ) {
						continue;
					}
					$edit_cap = isset( $pto->cap->edit_posts ) && is_string( $pto->cap->edit_posts ) && '' !== $pto->cap->edit_posts
						? $pto->cap->edit_posts
						: 'edit_posts';
					if ( ! function_exists( 'current_user_can' ) || ! current_user_can( $edit_cap ) ) {
						continue;
					}
					$read_private_cap = isset( $pto->cap->read_private_posts ) && is_string( $pto->cap->read_private_posts ) && '' !== $pto->cap->read_private_posts
						? $pto->cap->read_private_posts
						: 'read_private_posts';
					if ( ! current_user_can( $read_private_cap ) ) {
						$can_read_private = false;
					}
				} else {
					$can_read_private = false;
				}
				$types[] = $t;
			}
			if ( array() === $types ) {
				return array();
			}
			$args = array(
				'post_type'      => $types,
				'posts_per_page' => 20,
				'post_status'    => $can_read_private ? 'any' : array( 'publish', 'draft' ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			);
			if ( '' !== $q ) {
				$args['s'] = $q;
			}
			$items = array();
			foreach ( (array) get_posts( $args ) as $p ) {
				$id = is_object( $p ) && isset( $p->ID ) ? (int) $p->ID : 0;
				if ( $id <= 0 ) {
					continue;
				}
				if ( isset( $p->post_status ) && 'private' === (string) $p->post_status && ! $can_read_private ) {
					continue;
				}
				if ( function_exists( 'current_user_can' ) && ! current_user_can( 'read_post', $id ) ) {
					continue;
				}
				$label = function_exists( 'get_the_title' ) ? (string) get_the_title( $p ) : ( isset( $p->post_title ) ? (string) $p->post_title : '' );
				$meta  = array();
				$ptype = isset( $p->post_type ) ? (string) $p->post_type : '';
				if ( '' !== $ptype && function_exists( 'get_post_type_object' ) ) {
					$pto = get_post_type_object( $ptype );
					if ( $pto && isset( $pto->labels->name ) ) {
						$meta[] = (string) $pto->labels->name;
					}
				}
				if ( function_exists( 'get_post_time' ) ) {
					$d = get_post_time( 'Y-m-d', false, $p );
					if ( $d ) {
						$meta[] = (string) $d;
					}
				}
				$items[] = array(
					'id'    => $id,
					'label' => $label,
					'meta'  => implode( ' · ', $meta ),
				);
			}
			return $items;
		}

		/**
		 * Term lookup for ajax_entity_lookup(). object is the taxonomy
		 * (empty = category).
		 *
		 * @param string $object_name Taxonomy name.
		 * @param string $q      Search string.
		 * @return array<int, array{id: int, label: string, meta: string}>
		 */
		private static function lookup_terms( $object_name, $q ) {
			$tax = sanitize_key( (string) $object_name );
			if ( '' === $tax ) {
				$tax = 'category';
			}
			if ( ! function_exists( 'get_terms' ) ) {
				return array();
			}
			$taxlabel = '';
			if ( function_exists( 'get_taxonomy' ) ) {
				$tx = get_taxonomy( $tax );
				if ( ! is_object( $tx ) ) {
					return array();
				}
				$term_cap = isset( $tx->cap->manage_terms ) && is_string( $tx->cap->manage_terms ) && '' !== $tx->cap->manage_terms
					? $tx->cap->manage_terms
					: 'manage_categories';
				if ( function_exists( 'current_user_can' ) && ! current_user_can( $term_cap ) ) {
					return array();
				}
				if ( isset( $tx->label ) ) {
					$taxlabel = (string) $tx->label;
				}
			}
			$args = array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
				'number'     => 20,
			);
			if ( '' !== $q ) {
				$args['search'] = $q;
			}
			$items = array();
			foreach ( (array) get_terms( $args ) as $t ) {
				$id = isset( $t->term_id ) ? (int) $t->term_id : ( isset( $t->id ) ? (int) $t->id : 0 );
				if ( $id <= 0 ) {
					continue;
				}
				$items[] = array(
					'id'    => $id,
					'label' => isset( $t->name ) ? (string) $t->name : '',
					'meta'  => $taxlabel,
				);
			}
			return $items;
		}

		/**
		 * User lookup for ajax_entity_lookup().
		 *
		 * @param string $q Search string.
		 * @return array<int, array{id: int, label: string, meta: string}>
		 */
		private static function lookup_users( $q ) {
			if ( ! function_exists( 'get_users' ) ) {
				return array();
			}
			$args = array( 'number' => 20 );
			if ( '' !== $q ) {
				$args['search']         = '*' . $q . '*';
				$args['search_columns'] = array( 'user_login', 'display_name' );
			}
			$items = array();
			foreach ( (array) get_users( $args ) as $u ) {
				$id = isset( $u->ID ) ? (int) $u->ID : 0;
				if ( $id <= 0 ) {
					continue;
				}
				$items[] = array(
					'id'    => $id,
					'label' => isset( $u->display_name ) && '' !== (string) $u->display_name
						? (string) $u->display_name
						: ( isset( $u->user_login ) ? (string) $u->user_login : '' ),
					'meta'  => isset( $u->user_login ) ? (string) $u->user_login : '',
				);
			}
			return $items;
		}

		/**
		 * Mime whitelist of a file field for the upload endpoint: the render-time
		 * registry first, then every registered schema (admin-ajax.php never
		 * renders the page, so the registry alone would be empty there).
		 *
		 * @param string $key {option}__{field id} from $_POST['field'].
		 * @return mixed|null The field's 'mime' arg, or null when unknown.
		 */
		private static function file_field_mimes( $key ) {
			// The kit JS posts data-name, which is the input name
			// "{option}[{field}]"; the registry key is "{option}__{field}".
			$candidates = array( $key );
			if ( false !== strpos( $key, '[' ) ) {
				$candidates[] = (string) preg_replace( '/\[([^\]]*)\]/', '__$1', $key );
			}
			foreach ( $candidates as $cand ) {
				if ( isset( self::$file_fields[ $cand ] ) ) {
					return self::$file_fields[ $cand ];
				}
				foreach ( self::$registry as $option => $inst ) {
					foreach ( $inst->fields() as $fid => $f ) {
						if ( 'file' === $f['type'] && $option . '__' . $fid === $cand ) {
							return isset( $f['mime'] ) ? $f['mime'] : array();
						}
					}
				}
			}
			return null;
		}

		/**
		 * Image-only mime subset, the fallback when a mime whitelist matches
		 * nothing in wp_get_mime_types().
		 *
		 * @return array<string, string>
		 */
		private static function file_image_mimes() {
			return array(
				'jpg|jpeg|jpe' => 'image/jpeg',
				'png'          => 'image/png',
				'gif'          => 'image/gif',
				'webp'         => 'image/webp',
			);
		}

		/**
		 * The wp_ajax_wenpai_file_upload endpoint: upload one file for a file field. The
		 * 'field' POST param is the {option}__{field id} registry key; unknown
		 * keys wp_die(-1). On success returns the item array the control stores.
		 */
		public static function ajax_file_upload() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce verified on the next line.
			$nonce = isset( $_REQUEST['_ajax_nonce'] ) && is_scalar( $_REQUEST['_ajax_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_REQUEST['_ajax_nonce'] ) ) : '';
			if ( ! function_exists( 'wp_verify_nonce' ) || false === wp_verify_nonce( $nonce, 'wenpai_file_upload' ) ) {
				wp_die( -1 );
			}
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'upload_files' ) ) {
				wp_die( -1 );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- registry key, resolved below.
			$key  = isset( $_POST['field'] ) && is_scalar( $_POST['field'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['field'] ) ) : '';
			$mime = self::file_field_mimes( $key );
			if ( null === $mime ) {
				wp_die( -1 );
			}
			if ( ! isset( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) || ! function_exists( 'wp_handle_upload' ) ) {
				wp_send_json_error( array( 'message' => '' ) );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked above; wp_handle_upload validates the upload itself.
			$uploaded = wp_handle_upload(
				$_FILES['file'],
				array(
					'test_form' => false,
					'mimes'     => self::file_allowed_mimes( $mime ),
				)
			);
			if ( ! is_array( $uploaded ) || isset( $uploaded['error'] ) || empty( $uploaded['file'] ) ) {
				wp_send_json_error(
					array(
						'message' => is_array( $uploaded ) && isset( $uploaded['error'] ) ? (string) $uploaded['error'] : '',
					)
				);
			}
			$file = (string) $uploaded['file'];
			$id   = 0;
			if ( function_exists( 'wp_insert_attachment' ) ) {
				$base = isset( $uploaded['name'] ) ? (string) $uploaded['name'] : basename( $file );
				$id   = (int) wp_insert_attachment(
					array(
						'post_mime_type' => isset( $uploaded['type'] ) ? (string) $uploaded['type'] : '',
						'post_title'     => sanitize_text_field( (string) preg_replace( '/\.[^.]+$/', '', $base ) ),
						'post_status'    => 'inherit',
					),
					$file
				);
				if ( $id > 0 && function_exists( 'wp_update_attachment_metadata' ) ) {
					$meta = function_exists( 'wp_generate_attachment_metadata' ) ? wp_generate_attachment_metadata( $id, $file ) : array();
					wp_update_attachment_metadata( $id, is_array( $meta ) ? $meta : array() );
				}
			}
			$url  = $id > 0 && function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $id ) : '';
			$size = function_exists( 'filesize' ) ? (int) @filesize( $file ) : 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the tmp file may be gone already.
			wp_send_json_success(
				array(
					'item' => array(
						'id'   => $id,
						'url'  => $url,
						'name' => isset( $uploaded['name'] ) ? sanitize_text_field( (string) $uploaded['name'] ) : sanitize_text_field( basename( $file ) ),
						'size' => $size,
						'type' => isset( $uploaded['type'] ) ? (string) $uploaded['type'] : '',
					),
				)
			);
		}

		/**
		 * Mime whitelist for a file field's 'mime' arg: empty = everything in
		 * wp_get_mime_types(); ext=>mime map used as-is; a list of extensions
		 * picks the matching wp_get_mime_types() entries (image subset when
		 * nothing matches).
		 *
		 * @param mixed $mime The field's 'mime' arg.
		 * @return array<string, string>
		 */
		private static function file_allowed_mimes( $mime ) {
			$all = function_exists( 'wp_get_mime_types' ) ? (array) wp_get_mime_types() : array();
			if ( array() === $all ) {
				$all = self::file_image_mimes();
			}
			if ( ! is_array( $mime ) || array() === $mime ) {
				return $all;
			}
			$map = false;
			foreach ( array_keys( $mime ) as $k ) {
				if ( ! is_int( $k ) ) {
					$map = true;
					break;
				}
			}
			if ( $map ) {
				return $mime;
			}
			$exts = array();
			foreach ( $mime as $e ) {
				$e = strtolower( (string) preg_replace( '/[^a-zA-Z0-9.]/', '', (string) $e ) );
				if ( '' !== $e ) {
					$exts[] = $e;
				}
			}
			$out = array();
			foreach ( $all as $ext_key => $mime_type ) {
				foreach ( explode( '|', (string) $ext_key ) as $e ) {
					if ( in_array( strtolower( $e ), $exts, true ) ) {
						$out[ $ext_key ] = $mime_type;
						break;
					}
				}
			}
			return array() === $out ? self::file_image_mimes() : $out;
		}

		/**
		 * Register a wp_ajax_{action} handler with nonce and capability checks.
		 *
		 * The handler gets ( $values, $settings ): the posted values of this
		 * option, sanitized per field, where an empty secret means the saved
		 * one. It returns true, false, a WP_Error, a message string (success),
		 * or array( 'ok' => bool, 'message' => string, 'data' => mixed ).
		 *
		 * @param string   $action  AJAX action; also the nonce action unless 'nonce' is given.
		 * @param callable $handler Handler.
		 * @param array    $args    Optional. 'capability' (default manage_options), 'nonce'.
		 */
		public function ajax_action( $action, $handler, array $args = array() ) {
			$cap   = isset( $args['capability'] ) ? (string) $args['capability'] : 'manage_options';
			$nonce = isset( $args['nonce'] ) ? (string) $args['nonce'] : (string) $action;
			$self  = $this;
			add_action(
				'wp_ajax_' . $action,
				function () use ( $self, $nonce, $handler, $cap ) {
					$self->handle_ajax( $nonce, $handler, $cap );
				}
			);
		}

		/**
		 * Run one AJAX action and send JSON. Public only for ajax_action().
		 *
		 * @param string   $nonce   Nonce action.
		 * @param callable $handler Handler.
		 * @param string   $cap     Capability.
		 */
		public function handle_ajax( $nonce, $handler, $cap ) {
			if ( ! check_ajax_referer( $nonce, '_wpnonce', false ) || ! current_user_can( $cap ) ) {
				wp_send_json_error( array( 'message' => $this->strings['action_denied'] ), 403 );
			}
			$res = call_user_func( $handler, $this->posted_values(), $this );
			$out = self::action_result( $res, $this->strings );
			if ( $out['ok'] ) {
				wp_send_json_success( $out );
			}
			wp_send_json_error( $out );
		}

		/**
		 * Normalize a handler result.
		 *
		 * @param mixed $res     Handler return value.
		 * @param array $strings UI strings.
		 * A WP_Error sends only its code and message to the page by default. Its
		 * data stays on the server (it may hold an HTTP response body, keys or
		 * signed URLs), except what the handler puts under the 'public' key
		 * ( new WP_Error( 'quota', $msg, array( 'public' => array( 'retry' => 60 ) ) ) )
		 * or what the 'wenpai_admin_ui_action_error_data' filter returns.
		 *
		 * @return array{ok: bool, message: string, code: string, data: mixed}
		 */
		public static function action_result( $res, array $strings = array() ) {
			$strings = array_merge( self::default_strings(), $strings );
			if ( is_object( $res ) && is_a( $res, 'WP_Error' ) ) {
				$msg    = (string) $res->get_error_message();
				$raw    = $res->get_error_data();
				$public = is_array( $raw ) && array_key_exists( 'public', $raw ) ? $raw['public'] : null;
				if ( function_exists( 'apply_filters' ) ) {
					/**
					 * Error data of a failed field action that may go to the page.
					 *
					 * @param mixed    $public Default: the 'public' key of the error data, else null.
					 * @param WP_Error $res    The handler's error.
					 */
					$public = apply_filters( 'wenpai_admin_ui_action_error_data', $public, $res );
				}
				return array(
					'ok'      => false,
					'message' => '' !== $msg ? $msg : $strings['action_failed'],
					'code'    => (string) $res->get_error_code(),
					'data'    => self::json_safe( $public ),
				);
			}
			if ( is_array( $res ) ) {
				$ok = ! empty( $res['ok'] );
				return array(
					'ok'      => $ok,
					'message' => isset( $res['message'] ) && '' !== (string) $res['message'] ? (string) $res['message'] : ( $ok ? $strings['action_ok'] : $strings['action_failed'] ),
					'code'    => isset( $res['code'] ) && is_scalar( $res['code'] ) ? (string) $res['code'] : '',
					'data'    => isset( $res['data'] ) ? $res['data'] : null,
				);
			}
			if ( is_string( $res ) && '' !== $res ) {
				return array(
					'ok'      => true,
					'message' => $res,
					'code'    => '',
					'data'    => null,
				);
			}
			$ok = true === $res;
			return array(
				'ok'      => $ok,
				'message' => $ok ? $strings['action_ok'] : $strings['action_failed'],
				'code'    => '',
				'data'    => null,
			);
		}

		/**
		 * WP_Error data for the JSON response: scalars and arrays of them only.
		 * Objects (a WP_HTTP response, a resource) are dropped, so internals do
		 * not leak to the page.
		 *
		 * @param mixed $data Error data.
		 * @param int   $depth Recursion guard.
		 * @return mixed
		 */
		private static function json_safe( $data, $depth = 0 ) {
			if ( null === $data || is_scalar( $data ) ) {
				return $data;
			}
			if ( ! is_array( $data ) || $depth > 4 ) {
				return null;
			}
			$out = array();
			foreach ( $data as $k => $v ) {
				if ( null === $v || is_scalar( $v ) || is_array( $v ) ) {
					$out[ $k ] = self::json_safe( $v, $depth + 1 );
				}
			}
			return $out;
		}

		/**
		 * Posted values of this option for an AJAX action: fields that were not
		 * sent keep their saved value; an empty secret means the saved one.
		 * Nonce is checked by handle_ajax() before this runs.
		 *
		 * @param array|null $raw Optional raw values (tests); default $_POST[option].
		 * @return array
		 */
		public function posted_values( $raw = null ) {
			if ( null === $raw ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked in handle_ajax(); each field is sanitized below.
				$raw = isset( $_POST[ $this->option ] ) && is_array( $_POST[ $this->option ] ) ? wp_unslash( $_POST[ $this->option ] ) : array();
			}
			$saved = $this->all();
			$out   = array();
			foreach ( $this->fields as $id => $f ) {
				if ( ! self::stores( $f ) ) {
					continue;
				}
				$posted = $this->input_value( is_array( $raw ) ? $raw : array(), $id );
				if ( null === $posted ) {
					$out[ $id ] = $saved[ $id ];
					continue;
				}
				if ( self::is_secret( $f ) && is_scalar( $posted ) && '' === trim( (string) $posted ) ) {
					$out[ $id ] = $saved[ $id ];
					continue;
				}
				$out[ $id ] = $this->sanitize_field( $f, $posted );
			}
			return $out;
		}

		/**
		 * Kit notice for the settings page. One notice only, also on Settings
		 * submenu pages: claim_core_notices() keeps core from repeating it.
		 * - errors: role="alert" summary with an in-page link per field (at most
		 *   five, then 「等 N 项」), plus 「其余设置已保存。」 when the rest was saved;
		 * - otherwise a saved receipt (role="status") that fades after 5 s.
		 *
		 * @param bool|null $updated Whether the form was just saved. Null reads
		 *                           settings-updated from the options.php redirect.
		 * @return string
		 */
		public function notices_html( $updated = null ) {
			if ( null === $updated ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by options.php redirect.
				$updated = isset( $_GET['settings-updated'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) );
			}
			// Track C: admin-post Action one-shot notice wins (single receipt; no third toast).
			if ( class_exists( 'Wenpai_Admin_Action', false ) ) {
				$action_notice = Wenpai_Admin_Action::notice_html();
				if ( '' !== $action_notice ) {
					return $action_notice;
				}
			}
			$tools = $this->tools_notice_html();
			if ( '' !== $tools ) {
				return $tools;
			}
			$errs = $this->errors();
			$icon = class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( 'info' ) : '';
			$form = $this->form_error;
			if ( '' === $form ) {
				foreach ( $this->own_settings_errors() as $e ) {
					if ( isset( $e['code'], $e['message'] ) && 'wenpai_tab' === $e['code'] ) {
						$form = (string) $e['message'];
					}
				}
			}
			if ( '' !== $form ) {
				return self::ui_notice(
					array(
						'text'  => $form,
						'level' => 'bad',
					)
				);
			}
			if ( ! empty( $errs ) ) {
				$items = '';
				$n     = 0;
				foreach ( array_keys( $errs ) as $id ) {
					if ( ++$n > 5 ) {
						break;
					}
					$label  = isset( $this->fields[ $id ] ) ? $this->fields[ $id ]['label'] : $id;
					$items .= '<li><a href="#' . esc_attr( $this->field_id( $id ) ) . '">' . esc_html( $label ) . '</a></li>';
				}
				if ( count( $errs ) > 5 ) {
					$items .= '<li>' . esc_html( sprintf( $this->strings['invalid_more'], count( $errs ) ) ) . '</li>';
				}
				$html  = '<div class="wenpai-notice-wrap"><div class="notice bad wenpai-error-summary" role="alert">' . $icon . '<div class="wenpai-error-summary__body">';
				$html .= '<p>' . esc_html( sprintf( $this->strings['invalid'], count( $errs ) ) ) . '</p>';
				$html .= '<ul class="wenpai-error-links">' . $items . '</ul>';
				if ( $updated ) {
					$html .= '<p>' . esc_html( $this->strings['partial_saved'] ) . '</p>';
				}
				return $html . '</div></div></div>';
			}
			if ( $updated ) {
				// data-wenpai-fade sits on the notice: core moves .notice out of a plain .wrap container.
				return self::ui_notice(
					array(
						'text'  => $this->strings['saved'],
						'level' => 'ok',
						'fade'  => true,
						'attrs' => array( 'data-wenpai-announce' => true ),
					)
				);
			}
			return '';
		}

		/**
		 * Tools-page result from the admin-post redirect. Empty when the query
		 * is missing, for another option, or an unknown code.
		 *
		 * @return string
		 */
		private function tools_notice_html() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flags set by tools redirect.
			if ( ! isset( $_GET['wenpai_tools'], $_GET['wenpai_tools_option'] ) ) {
				return '';
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flags set by tools redirect.
			$option = sanitize_text_field( wp_unslash( $_GET['wenpai_tools_option'] ) );
			if ( $this->option !== $option ) {
				return '';
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flags set by tools redirect.
			$code = sanitize_text_field( wp_unslash( $_GET['wenpai_tools'] ) );
			$map  = array(
				'imported'         => array( 'ok', 'status' ),
				'imported-partial' => array( 'ok', 'status' ),
				'import-invalid'   => array( 'bad', 'alert' ),
				'import-newer'     => array( 'bad', 'alert' ),
				'import-size'      => array( 'bad', 'alert' ),
				'import-confirm'   => array( 'bad', 'alert' ),
				'reset'            => array( 'ok', 'status' ),
				'reset-confirm'    => array( 'bad', 'alert' ),
			);
			if ( ! isset( $map[ $code ], $this->strings[ $code ] ) ) {
				return '';
			}
			$msg = $this->strings[ $code ];
			if ( 'imported-partial' === $code ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only count set by tools redirect.
				$n   = isset( $_GET['wenpai_tools_n'] ) ? absint( wp_unslash( $_GET['wenpai_tools_n'] ) ) : 0;
				$msg = sprintf( $msg, $n );
			}
			$args = array(
				'text'  => $msg,
				'level' => $map[ $code ][0],
			);
			if ( 'status' === $map[ $code ][1] ) {
				$args['fade']  = true;
				$args['attrs'] = array( 'data-wenpai-announce' => true );
			}
			return self::ui_notice( $args );
		}

		/**
		 * Notice markup via Wenpai_Admin_UI when loaded.
		 *
		 * @param array $args notice() args.
		 * @return string
		 */
		private static function ui_notice( array $args ) {
			self::ensure_ui();
			return class_exists( 'Wenpai_Admin_UI', false ) ? Wenpai_Admin_UI::notice_html( $args ) : '';
		}

		// --- Tabs decided by saved values ---

		/**
		 * Drop tabs whose 'depends_on' fails against saved values. A hidden tab is
		 * not output at all (no live JS switching). When the requested tab is
		 * hidden, fall back to the first visible one with an info notice.
		 *
		 * @param array  $tabs    Tab id => label, or id => array( 'label', 'depends_on', ... ).
		 * @param string $current Requested tab id.
		 * @return array{tabs: array, current: string, notice: string, errors: array} `errors` maps each shown tab id to its field-error count (kit 0.10) for nav badges.
		 */
		public function visible_tabs( array $tabs, $current ) {
			$shown = array();
			foreach ( $tabs as $tid => $t ) {
				if ( is_array( $t ) && ! empty( $t['depends_on'] ) && ! $this->condition_met( (array) $t['depends_on'] ) ) {
					continue;
				}
				if ( is_array( $t ) ) {
					unset( $t['depends_on'] );
				}
				$shown[ $tid ] = $t;
			}
			$current = (string) $current;
			$notice  = '';
			if ( ! isset( $shown[ $current ] ) && ! empty( $shown ) ) {
				$first = (string) key( $shown );
				if ( isset( $tabs[ $current ] ) ) {
					$from   = is_array( $tabs[ $current ] ) ? ( isset( $tabs[ $current ]['label'] ) ? (string) $tabs[ $current ]['label'] : $current ) : (string) $tabs[ $current ];
					$to     = is_array( $shown[ $first ] ) ? ( isset( $shown[ $first ]['label'] ) ? (string) $shown[ $first ]['label'] : $first ) : (string) $shown[ $first ];
					$icon   = class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( 'info' ) : '';
					$notice = '<div class="wenpai-notice-wrap"><div class="notice info" role="status">' . $icon . '<span>' . esc_html( sprintf( $this->strings['tab_hidden'], $from, $to ) ) . '</span></div></div>';
				}
				$current = $first;
			}
			// 0.10: per-tab error counts so tab nav can badge the tabs that need attention.
			$counts = array();
			$errs   = $this->errors();
			foreach ( array_keys( $shown ) as $tid ) {
				$counts[ $tid ] = 0;
			}
			foreach ( $errs as $fid => $e ) {
				if ( ! isset( $this->fields[ $fid ] ) ) {
					continue;
				}
				foreach ( (array) $this->fields[ $fid ]['tab'] as $ft ) {
					if ( isset( $counts[ $ft ] ) ) {
						++$counts[ $ft ];
					}
				}
			}
			return array(
				'tabs'    => $shown,
				'current' => $current,
				'notice'  => $notice,
				'errors'  => $counts,
			);
		}
	}
}
