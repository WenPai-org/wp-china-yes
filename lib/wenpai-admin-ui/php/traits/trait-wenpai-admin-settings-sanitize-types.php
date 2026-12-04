<?php
/**
 * Per-type sanitizers for complex settings fields.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-settings-sanitize-types-helpers.php';

if ( ! trait_exists( 'Wenpai_Admin_Settings_Sanitize_Types', false ) ) {
	/**
	 * Per-type sanitizers for complex settings fields.
	 */
	trait Wenpai_Admin_Settings_Sanitize_Types {
		use Wenpai_Admin_Settings_Sanitize_Types_Helpers;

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
	}
}
