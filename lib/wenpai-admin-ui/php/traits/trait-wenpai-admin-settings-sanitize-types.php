<?php
/**
 * Per-type sanitizers for complex settings fields.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Sanitize_Types', false ) ) {
	/**
	 * Per-type sanitizers for complex settings fields.
	 */
	trait Wenpai_Admin_Settings_Sanitize_Types {

		/**
		 * Hex color: #rrggbb or #rgb, normalized to lowercase #rrggbb.
		 *
		 * @param mixed  $v       Raw value.
		 * @param string $fallback Schema default.
		 * @return string
		 */
		private static function sanitize_hex_color( $v, $fallback ) {
			$v = is_scalar( $v ) ? ltrim( trim( (string) $v ), '#' ) : '';
			if ( preg_match( '/^[0-9a-fA-F]{3}$/', $v ) ) {
				$v = $v[0] . $v[0] . $v[1] . $v[1] . $v[2] . $v[2];
			}
			if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $v ) ) {
				return $fallback;
			}
			return '#' . strtolower( $v );
		}

		/**
		 * Multiselect: list of choice keys, in choice order, no duplicates.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value. The empty sentinel from the form is dropped.
		 * @return string[]
		 */
		private static function sanitize_multiselect( array $f, $v ) {
			$picked = array();
			foreach ( ( is_array( $v ) ? $v : array() ) as $item ) {
				if ( is_scalar( $item ) && '' !== (string) $item ) {
					$picked[] = sanitize_text_field( (string) $item );
				}
			}
			$choices = self::resolve_choices( $f );
			if ( empty( $choices ) ) {
				return array_values( array_unique( $picked ) );
			}
			$out = array();
			foreach ( array_keys( $choices ) as $k ) {
				if ( in_array( (string) $k, $picked, true ) ) {
					$out[] = (string) $k;
				}
			}
			return $out;
		}

		/**
		 * Matrix: row key => choice key. Unknown rows and choices are dropped;
		 * rows set to unset_value are not stored (they follow the global setting).
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return array<string, string>
		 */
		private static function sanitize_matrix( array $f, $v ) {
			$rows    = self::resolve( $f['rows'], $f );
			$choices = self::resolve_choices( $f );
			$out     = array();
			foreach ( ( is_array( $v ) ? $v : array() ) as $row => $val ) {
				$row = sanitize_key( (string) $row );
				$val = is_scalar( $val ) ? (string) $val : '';
				if ( '' === $row || ( ! empty( $rows ) && ! array_key_exists( $row, $rows ) ) ) {
					continue;
				}
				if ( ! array_key_exists( $val, $choices ) ) {
					continue;
				}
				if ( null !== $f['unset_value'] && (string) $f['unset_value'] === $val ) {
					continue;
				}
				$out[ $row ] = $val;
			}
			return $out;
		}

		/**
		 * Normalize nested repeater field schemas (Track D / E08).
		 *
		 * @param mixed $fields Raw fields map.
		 * @return array<string, array>
		 */
		private static function normalize_repeater_fields( $fields ) {
			if ( ! is_array( $fields ) ) {
				return array();
			}
			$out = array();
			foreach ( $fields as $fid => $sf ) {
				$fid = sanitize_key( (string) $fid );
				if ( '' === $fid || ! is_array( $sf ) ) {
					continue;
				}
				$type = isset( $sf['type'] ) ? (string) $sf['type'] : 'text';
				// Nested repeater / matrix / status / choice not in this lean slice.
				if ( in_array( $type, array( 'repeater', 'matrix', 'status', 'choice', 'multicheck', 'multiselect', 'map' ), true ) ) {
					continue;
				}
				$sf          = wp_parse_args(
					$sf,
					array(
						'type'    => 'text',
						'default' => ( 'toggle' === $type ? false : ( in_array( $type, array( 'number', 'media' ), true ) ? 0 : '' ) ),
						'label'   => $fid,
						'desc'    => '',
						'choices' => array(),
						'min'     => null,
						'max'     => null,
					)
				);
				$out[ $fid ] = $sf;
			}
			return $out;
		}

		/**
		 * Repeater: recursive sanitize of nested fields; drop empty rows; honor max_rows.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return array<int, array<string, mixed>>
		 */
		private function sanitize_repeater( array $f, $v ) {
			$fields = isset( $f['fields'] ) && is_array( $f['fields'] ) ? $f['fields'] : array();
			$max    = isset( $f['max_rows'] ) ? max( 1, (int) $f['max_rows'] ) : 20;
			$out    = array();
			foreach ( ( is_array( $v ) ? $v : array() ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$clean = array();
				foreach ( $fields as $fid => $sf ) {
					$raw = array_key_exists( $fid, $row ) ? $row[ $fid ] : null;
					// Absent nested toggle / unchecked → false (checkbox-like inside row).
					if ( null === $raw && in_array( $sf['type'], array( 'toggle' ), true ) ) {
						$raw = false;
					}
					if ( null === $raw ) {
						$clean[ $fid ] = $sf['default'];
						continue;
					}
					$clean[ $fid ] = $this->sanitize_field( $sf, $raw );
				}
				if ( self::repeater_row_empty( $clean, $fields ) ) {
					continue;
				}
				$out[] = $clean;
				if ( count( $out ) >= $max ) {
					break;
				}
			}
			return $out;
		}

		/**
		 * Whether a sanitized repeater row is empty (all defaults / empty scalars).
		 *
		 * @param array $row    Clean row.
		 * @param array $fields Nested schemas.
		 * @return bool
		 */
		private static function repeater_row_empty( array $row, array $fields ) {
			if ( array() === $fields ) {
				return true;
			}
			foreach ( $fields as $fid => $sf ) {
				$val = array_key_exists( $fid, $row ) ? $row[ $fid ] : $sf['default'];
				$def = $sf['default'];
				if ( 'toggle' === $sf['type'] ) {
					if ( ! empty( $val ) ) {
						return false;
					}
					continue;
				}
				if ( in_array( $sf['type'], array( 'number', 'media' ), true ) ) {
					if ( (int) $val !== (int) $def ) {
						return false;
					}
					continue;
				}
				if ( is_scalar( $val ) && '' !== trim( (string) $val ) && (string) $val !== (string) $def ) {
					return false;
				}
				if ( is_scalar( $val ) && '' !== trim( (string) $val ) && '' === (string) $def ) {
					return false;
				}
			}
			return true;
		}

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
