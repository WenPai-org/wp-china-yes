<?php
/**
 * Entity lookup and file upload AJAX endpoints for settings pickers.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Ajax_Pickers', false ) ) {
	/**
	 * Entity lookup and file upload AJAX endpoints for settings pickers.
	 */
	trait Wenpai_Admin_Settings_Ajax_Pickers {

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
		private static function do_maybe_enqueue_media() {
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
		private static function do_ajax_entity_lookup() {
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
		private static function do_ajax_file_upload() {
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
	}
}
