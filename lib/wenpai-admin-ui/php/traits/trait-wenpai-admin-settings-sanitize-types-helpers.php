<?php
/**
 * Entity, file, tag, schedule, icon, datetime, and range field sanitizer helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Sanitize_Types_Helpers', false ) ) {
	/**
	 * Entity, file, tag, schedule, icon, datetime, and range field sanitizer helpers.
	 */
	trait Wenpai_Admin_Settings_Sanitize_Types_Helpers {

		/**
		 * Entity picker kind: post | term | user (default post).
		 *
		 * @param array $f Field schema.
		 * @return string
		 */
		private static function entity_kind( array $f ) {
			$kind = isset( $f['kind'] ) ? sanitize_key( (string) $f['kind'] ) : 'post';
			return in_array( $kind, array( 'post', 'term', 'user' ), true ) ? $kind : 'post';
		}

		/**
		 * Allowed post types of an entity field (kind=post). String or array;
		 * comma strings and empty values normalize to array( 'post' ).
		 *
		 * @param array $f Field schema.
		 * @return string[]
		 */
		private static function entity_post_types( array $f ) {
			$pt = isset( $f['post_type'] ) ? $f['post_type'] : 'post';
			if ( is_string( $pt ) ) {
				$pt = '' === trim( $pt ) ? array() : explode( ',', $pt );
			}
			$out = array();
			foreach ( (array) $pt as $t ) {
				$t = sanitize_key( (string) $t );
				if ( '' !== $t ) {
					$out[] = $t;
				}
			}
			return array() === $out ? array( 'post' ) : array_values( array_unique( $out ) );
		}

		/**
		 * Taxonomy of an entity field (kind=term). Default category.
		 *
		 * @param array $f Field schema.
		 * @return string
		 */
		private static function entity_taxonomy( array $f ) {
			$tax = isset( $f['taxonomy'] ) ? sanitize_key( (string) $f['taxonomy'] ) : '';
			return '' === $tax ? 'category' : $tax;
		}

		/**
		 * Whether an entity id exists for the field's kind and filters.
		 * Posts: any post_status, post_type must be in the allowed list.
		 *
		 * @param array $f  Field schema.
		 * @param mixed $id Candidate id.
		 * @return bool
		 */
		private static function entity_exists( array $f, $id ) {
			$id = absint( $id );
			if ( $id <= 0 ) {
				return false;
			}
			switch ( self::entity_kind( $f ) ) {
				case 'term':
					return function_exists( 'term_exists' ) && (bool) term_exists( $id, self::entity_taxonomy( $f ) );
				case 'user':
					return function_exists( 'get_user_by' ) && (bool) get_user_by( 'id', $id );
				default:
					if ( ! function_exists( 'get_post' ) ) {
						return false;
					}
					$p = get_post( $id );
					if ( null === $p || false === $p ) {
						return false;
					}
					$ptype = is_object( $p ) && isset( $p->post_type ) ? (string) $p->post_type : '';
					if ( ! in_array( $ptype, self::entity_post_types( $f ), true ) ) {
						return false;
					}
					return ! function_exists( 'get_post_type_object' ) || (bool) get_post_type_object( $ptype );
			}
		}

		/**
		 * Entity: a single positive id that exists, '' for none, else default.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return int|string
		 */
		private static function sanitize_entity( array $f, $v ) {
			if ( null === $v || ! is_scalar( $v ) ) {
				return $f['default'];
			}
			$v = trim( (string) $v );
			if ( '' === $v ) {
				return '';
			}
			$id = absint( $v );
			return $id > 0 && self::entity_exists( $f, $id ) ? $id : $f['default'];
		}

		/**
		 * Label and meta line of a picked entity, rendered server-side so the
		 * saved value shows without JS.
		 *
		 * @param array $f  Field schema.
		 * @param mixed $id Entity id.
		 * @return array{0: string, 1: string}
		 */
		private static function entity_label_meta( array $f, $id ) {
			$id    = absint( $id );
			$label = '';
			$meta  = '';
			if ( $id <= 0 ) {
				return array( '', '' );
			}
			switch ( self::entity_kind( $f ) ) {
				case 'term':
					if ( function_exists( 'get_term' ) ) {
						$t = get_term( $id, self::entity_taxonomy( $f ) );
						if ( $t && ( ! function_exists( 'is_wp_error' ) || ! is_wp_error( $t ) ) ) {
							$label = isset( $t->name ) ? (string) $t->name : '';
							if ( function_exists( 'get_taxonomy' ) ) {
								$tx = get_taxonomy( self::entity_taxonomy( $f ) );
								if ( $tx && isset( $tx->label ) ) {
									$meta = (string) $tx->label;
								}
							}
						}
					}
					break;
				case 'user':
					if ( function_exists( 'get_userdata' ) ) {
						$u = get_userdata( $id );
						if ( $u ) {
							$label = isset( $u->display_name ) && '' !== (string) $u->display_name
								? (string) $u->display_name
								: ( isset( $u->user_login ) ? (string) $u->user_login : '' );
							$meta  = isset( $u->user_login ) ? (string) $u->user_login : '';
						}
					}
					break;
				default:
					if ( function_exists( 'get_post' ) ) {
						$p = get_post( $id );
						if ( $p ) {
							$label = function_exists( 'get_the_title' )
								? (string) get_the_title( $p )
								: ( isset( $p->post_title ) ? (string) $p->post_title : '' );
							$ptype = isset( $p->post_type ) ? (string) $p->post_type : '';
							if ( '' !== $ptype && function_exists( 'get_post_type_object' ) ) {
								$pto = get_post_type_object( $ptype );
								if ( $pto && isset( $pto->labels->name ) ) {
									$meta = (string) $pto->labels->name;
								}
							}
							if ( function_exists( 'get_post_time' ) ) {
								$d = get_post_time( 'Y-m-d', false, $p );
								if ( $d ) {
									$meta = trim( $meta . ( '' !== $meta ? ' · ' : '' ) . (string) $d );
								}
							}
						}
					}
					break;
			}
			if ( '' === $label ) {
				$label = '#' . $id;
			}
			return array( $label, $meta );
		}

		/**
		 * File field: list of array( id, url, name, size, type ). A single assoc
		 * item normalizes to a one-item list; multiple=false keeps the first.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return array<int, array>
		 */
		private static function sanitize_file_items( array $f, $v ) {
			if ( ! is_array( $v ) ) {
				return array();
			}
			if ( isset( $v['url'] ) || isset( $v['id'] ) || isset( $v['name'] ) ) {
				$v = array( $v );
			}
			$items = array();
			foreach ( $v as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$url = isset( $item['url'] ) && is_scalar( $item['url'] ) ? trim( (string) $item['url'] ) : '';
				if ( '' === $url ) {
					continue;
				}
				$url = function_exists( 'esc_url_raw' ) ? esc_url_raw( $url ) : $url;
				if ( '' === $url ) {
					continue;
				}
				$items[] = array(
					'id'   => isset( $item['id'] ) ? absint( $item['id'] ) : 0,
					'url'  => $url,
					'name' => isset( $item['name'] ) && is_scalar( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '',
					'size' => isset( $item['size'] ) ? absint( $item['size'] ) : 0,
					'type' => isset( $item['type'] ) && is_scalar( $item['type'] ) ? sanitize_text_field( (string) $item['type'] ) : '',
				);
			}
			if ( empty( $f['multiple'] ) ) {
				$items = array_slice( $items, 0, 1 );
			}
			return $items;
		}

		/**
		 * Tags: list of unique non-empty strings.
		 *
		 * @param mixed $v Raw value.
		 * @return string[]
		 */
		private static function sanitize_tags( $v ) {
			if ( ! is_array( $v ) ) {
				return array();
			}
			$out = array();
			foreach ( $v as $t ) {
				if ( ! is_scalar( $t ) ) {
					continue;
				}
				$t = sanitize_text_field( (string) $t );
				if ( '' !== $t && ! in_array( $t, $out, true ) ) {
					$out[] = $t;
				}
			}
			return $out;
		}

		/**
		 * Schedule: a wp_get_schedules() key, else default.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return string
		 */
		private static function sanitize_schedule( array $f, $v ) {
			$v = is_scalar( $v ) ? (string) $v : '';
			if ( function_exists( 'wp_get_schedules' ) && array_key_exists( $v, (array) wp_get_schedules() ) ) {
				return $v;
			}
			return $f['default'];
		}

		/**
		 * Icon: an icon name known to Wenpai_Admin_Icons, '' for none, else
		 * default. Without the Icons class (or has()) it degrades to a
		 * sanitize_key non-empty check.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return string
		 */
		private static function sanitize_icon( array $f, $v ) {
			$v = is_scalar( $v ) ? trim( (string) $v ) : '';
			if ( '' === $v ) {
				return '';
			}
			if ( class_exists( 'Wenpai_Admin_Icons', false ) && method_exists( 'Wenpai_Admin_Icons', 'has' ) ) {
				return Wenpai_Admin_Icons::has( $v ) ? $v : $f['default'];
			}
			$k = sanitize_key( $v );
			return '' !== $k ? $k : $f['default'];
		}

		/**
		 * The time / datetime-local / week types: strict format check, '' when invalid.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return string
		 */
		private static function sanitize_datetime_part( array $f, $v ) {
			$v = is_scalar( $v ) ? trim( (string) $v ) : '';
			if ( '' === $v ) {
				return '';
			}
			$patterns = array(
				'time'           => '/^([01]\d|2[0-3]):[0-5]\d$/',
				'datetime-local' => '/^\d{4}-\d{2}-\d{2}T([01]\d|2[0-3]):[0-5]\d$/',
				'week'           => '/^\d{4}-W(0[1-9]|[1-4]\d|5[0-3])$/',
			);
			return isset( $patterns[ $f['type'] ] ) && preg_match( $patterns[ $f['type'] ], $v ) ? $v : '';
		}

		/**
		 * Range: float clamped to min/max (defaults 0/100).
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return float
		 */
		private static function sanitize_range( array $f, $v ) {
			$min = isset( $f['min'] ) && is_numeric( $f['min'] ) ? (float) $f['min'] : 0.0;
			$max = isset( $f['max'] ) && is_numeric( $f['max'] ) ? (float) $f['max'] : 100.0;
			$n   = ( null === $v || '' === $v || ! is_scalar( $v ) )
				? ( is_numeric( $f['default'] ) ? (float) $f['default'] : $min )
				: (float) $v;
			return max( $min, min( $max, $n ) );
		}
	}
}
