<?php
/**
 * Settings storage internal helpers, choice resolvers, and nested option path utilities.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Storage_Paths', false ) ) {
	/**
	 * Settings storage internal helpers, choice resolvers, and nested option path utilities.
	 */
	trait Wenpai_Admin_Settings_Storage_Paths {

		/**
		 * Nonce action of a tab marker.
		 *
		 * @param string $tab Tab id.
		 * @return string
		 */
		private function tab_nonce_action( $tab ) {
			return 'wenpai_tab_' . $this->option . '_' . $tab;
		}

		/**
		 * Whether a posted tab marker was issued by tab_input_html().
		 *
		 * @param string $tab   Tab id.
		 * @param mixed  $nonce Posted nonce.
		 * @return bool
		 */
		private function tab_nonce_ok( $tab, $nonce ) {
			if ( ! function_exists( 'wp_verify_nonce' ) ) {
				return true;
			}
			return is_scalar( $nonce ) && false !== wp_verify_nonce( (string) $nonce, $this->tab_nonce_action( $tab ) );
		}

		/**
		 * Whether a field is posted as checkboxes: when nothing is checked the
		 * browser sends nothing, so "absent" means "empty", not "not on this
		 * page". The kit adds a hidden 0 / empty sentinel for these, but
		 * hand-written forms may not.
		 *
		 * @param array $f Field schema.
		 * @return bool
		 */
		private static function is_checkbox_like( array $f ) {
			return in_array( $f['type'], array( 'toggle', 'multicheck', 'multiselect' ), true ) && ! self::is_secret( $f );
		}

		/**
		 * Whether any field declares a tab.
		 *
		 * @return bool
		 */
		private function has_tabs() {
			foreach ( $this->fields as $f ) {
				if ( array() !== array_filter( array_map( 'strval', (array) $f['tab'] ), 'strlen' ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Whether a field stores a value (status fields only display).
		 *
		 * @param array $f Field schema.
		 * @return bool
		 */
		private static function stores( array $f ) {
			return 'status' !== $f['type'];
		}

		/**
		 * Stored option as saved, without defaults.
		 *
		 * @return array
		 */
		private function stored() {
			$stored = get_option( $this->option, array() );
			return is_array( $stored ) ? $stored : array();
		}

		/**
		 * Whether a field never echoes its value.
		 *
		 * @param array $f Field schema.
		 * @return bool
		 */
		private static function is_secret( array $f ) {
			return ! empty( $f['secret'] );
		}

		/**
		 * Whether a field belongs to a tab. A field may list several tabs.
		 *
		 * @param array  $f   Field schema.
		 * @param string $tab Tab id.
		 * @return bool
		 */
		private static function in_tab( array $f, $tab ) {
			return in_array( (string) $tab, array_map( 'strval', (array) $f['tab'] ), true );
		}

		/**
		 * Resolve a list that may be given lazily as a Closure (for example post types).
		 *
		 * @param mixed $items Array, or a Closure returning one.
		 * @param array $f     Field schema, passed to the Closure.
		 * @return array
		 */
		private static function resolve( $items, array $f ) {
			if ( $items instanceof Closure ) {
				$items = call_user_func( $items, $f );
			}
			return is_array( $items ) ? $items : array();
		}

		/**
		 * Choices of a field, with the 'choices_from' sugar applied. 'choices_from'
		 * (roles | post_types | taxonomies) wins over 'choices' when both are set
		 * (doing_it_wrong); 'choices' may still be a Closure.
		 *
		 * @param array $f Field schema.
		 * @return array
		 */
		private static function resolve_choices( array $f ) {
			$from = isset( $f['choices_from'] ) ? (string) $f['choices_from'] : '';
			if ( '' === $from ) {
				return self::resolve( isset( $f['choices'] ) ? $f['choices'] : array(), $f );
			}
			if ( ! empty( $f['choices'] ) ) {
				self::doing_it_wrong( 'choices_from and choices are both set on a field; choices_from wins.' );
			}
			switch ( $from ) {
				case 'roles':
					if ( function_exists( 'wp_roles' ) ) {
						$roles = wp_roles();
						if ( is_object( $roles ) && method_exists( $roles, 'get_names' ) ) {
							return (array) $roles->get_names();
						}
					}
					return array();
				case 'post_types':
					return self::choices_from_objects( 'post' );
				case 'taxonomies':
					return self::choices_from_objects( 'taxonomy' );
				default:
					self::doing_it_wrong( sprintf( 'Unknown choices_from 「%s」; expected roles, post_types or taxonomies.', $from ) );
					return self::resolve( isset( $f['choices'] ) ? $f['choices'] : array(), $f );
			}
		}

		/**
		 * The choices_from 'post_types' / 'taxonomies' sugar: public objects as slug => label,
		 * attachment and post_format excluded.
		 *
		 * @param string $what 'post' or 'taxonomy'.
		 * @return array<string, string>
		 */
		private static function choices_from_objects( $what ) {
			$out   = array();
			$names = 'post' === $what ? 'get_post_types' : 'get_taxonomies';
			if ( ! function_exists( $names ) ) {
				return $out;
			}
			$items = 'post' === $what
				? get_post_types( array( 'public' => true ), 'objects' )
				: get_taxonomies( array( 'public' => true ), 'objects' );
			$skip  = 'post' === $what ? 'attachment' : 'post_format';
			foreach ( (array) $items as $name => $obj ) {
				if ( $skip === $name ) {
					continue;
				}
				$out[ $name ] = is_object( $obj ) && isset( $obj->label ) ? (string) $obj->label : (string) $name;
			}
			return $out;
		}

		/**
		 * Schema version recorded in a stored option array; missing means 1.
		 *
		 * @param array $stored Stored option.
		 * @return int
		 */
		private function stored_schema( array $stored ) {
			if ( ! isset( $stored[ self::SCHEMA_KEY ] ) || ! is_numeric( $stored[ self::SCHEMA_KEY ] ) ) {
				return 1;
			}
			return max( 1, (int) $stored[ self::SCHEMA_KEY ] );
		}

		/**
		 * Attach _schema when register() was given version.
		 *
		 * @param array $out Sanitized values.
		 * @return array
		 */

		/**
		 * Normalize a field path from schema or a bracket-shaped field id.
		 *
		 * @param mixed  $path Schema 'path' (array|string|null).
		 * @param string $id   Field id (fallback when it looks like a[b][c]).
		 * @return string[]|null
		 */
		private static function normalize_path( $path, $id ) {
			if ( is_array( $path ) ) {
				$segs = array();
				foreach ( $path as $seg ) {
					if ( ! is_scalar( $seg ) ) {
						continue;
					}
					$seg = (string) $seg;
					if ( '' !== $seg ) {
						$segs[] = $seg;
					}
				}
				return array() === $segs ? null : $segs;
			}
			if ( is_string( $path ) && '' !== $path ) {
				$parsed = self::parse_bracket_path( $path );
				if ( null !== $parsed ) {
					return $parsed;
				}
			}
			return self::parse_bracket_path( $id );
		}

		/**
		 * Parse 'a[b][c]' / 'a.b.c' into segments. A plain id with no brackets
		 * or dots returns null (flat field).
		 *
		 * @param string $spec Path string or field id.
		 * @return string[]|null
		 */
		private static function parse_bracket_path( $spec ) {
			$spec = (string) $spec;
			if ( '' === $spec ) {
				return null;
			}
			if ( false !== strpos( $spec, '[' ) ) {
				if ( ! preg_match( '/^([^\[\]]+)((?:\[[^\[\]]+\])+)$/', $spec, $m ) ) {
					return null;
				}
				$segs = array( $m[1] );
				if ( preg_match_all( '/\[([^\[\]]+)\]/', $m[2], $mm ) ) {
					foreach ( $mm[1] as $seg ) {
						$segs[] = $seg;
					}
				}
				return $segs;
			}
			if ( false !== strpos( $spec, '.' ) ) {
				$segs = array_values( array_filter( explode( '.', $spec ), 'strlen' ) );
				return count( $segs ) > 1 ? $segs : null;
			}
			return null;
		}

		/**
		 * Read a nested value by path segments.
		 *
		 * @param mixed    $data Root array.
		 * @param string[] $path Segments.
		 * @return mixed|null Null when missing.
		 */
		private static function path_get( $data, array $path ) {
			$cur = $data;
			foreach ( $path as $seg ) {
				if ( ! is_array( $cur ) || ! array_key_exists( $seg, $cur ) ) {
					return null;
				}
				$cur = $cur[ $seg ];
			}
			return $cur;
		}

		/**
		 * Write a nested value by path segments (creates arrays as needed).
		 *
		 * @param array    $data Root array (by ref).
		 * @param string[] $path Segments.
		 * @param mixed    $value Value to set.
		 */
		private static function path_set( array &$data, array $path, $value ) {
			$cur  =& $data;
			$last = count( $path ) - 1;
			foreach ( $path as $i => $seg ) {
				if ( $i === $last ) {
					$cur[ $seg ] = $value;
					return;
				}
				if ( ! isset( $cur[ $seg ] ) || ! is_array( $cur[ $seg ] ) ) {
					$cur[ $seg ] = array();
				}
				$cur =& $cur[ $seg ];
			}
		}

		/**
		 * Posted or programmatic value for a field: nested path first, then flat id.
		 *
		 * @param array  $input Submitted / commit values.
		 * @param string $id    Field id.
		 * @return mixed|null Null when absent (not on the page).
		 */
		private function input_value( array $input, $id ) {
			$path = $this->field_path( $id );
			if ( null !== $path ) {
				$nested = self::path_get( $input, $path );
				if ( null !== $nested ) {
					return $nested;
				}
			}
			return array_key_exists( $id, $input ) ? $input[ $id ] : null;
		}

		/**
		 * Stored value for a field from the raw option array (nested or flat).
		 *
		 * @param array  $stored  Raw option.
		 * @param string $id      Field id.
		 * @param mixed  $fallback Default when missing.
		 * @return mixed
		 */
		private function stored_field_value( array $stored, $id, $fallback ) {
			$path = $this->field_path( $id );
			if ( null !== $path ) {
				$v = self::path_get( $stored, $path );
				return null !== $v ? $v : $fallback;
			}
			return array_key_exists( $id, $stored ) ? $stored[ $id ] : $fallback;
		}

		/**
		 * Flatten a stored option into field-id => value (for all()/get()/depends_on).
		 *
		 * @param array $stored Raw option without requiring _schema.
		 * @return array<string, mixed>
		 */
		private function flatten_stored( array $stored ) {
			$out = array();
			foreach ( $this->fields as $id => $f ) {
				if ( ! self::stores( $f ) ) {
					continue;
				}
				$path = $this->field_path( $id );
				if ( null !== $path ) {
					$v = self::path_get( $stored, $path );
					if ( null !== $v ) {
						$out[ $id ] = $v;
					}
				} elseif ( array_key_exists( $id, $stored ) ) {
					$out[ $id ] = $stored[ $id ];
				}
			}
			return $out;
		}

		/**
		 * Pack a field-id => value map into the option storage shape (nested paths).
		 *
		 * @param array $flat Field-id keyed values.
		 * @return array
		 */
		private function pack_values( array $flat ) {
			$out = array();
			foreach ( $this->fields as $id => $f ) {
				if ( ! self::stores( $f ) || ! array_key_exists( $id, $flat ) ) {
					continue;
				}
				$out = $this->write_field_value( $out, $id, $flat[ $id ] );
			}
			return $out;
		}

		/**
		 * Write one field's value into a storage-shaped array.
		 *
		 * @param array  $storage Storage array.
		 * @param string $id      Field id.
		 * @param mixed  $value   Value.
		 * @return array
		 */
		private function write_field_value( array $storage, $id, $value ) {
			$path = $this->field_path( $id );
			if ( null !== $path ) {
				self::path_set( $storage, $path, $value );
			} else {
				$storage[ $id ] = $value;
			}
			return $storage;
		}

		/**
		 * Add the schema version to an export payload when explicitly configured.
		 *
		 * @param array $out Export payload.
		 * @return array
		 */
		private function with_schema( array $out ) {
			if ( $this->version_explicit ) {
				$out[ self::SCHEMA_KEY ] = $this->version;
			} else {
				unset( $out[ self::SCHEMA_KEY ] );
			}
			return $out;
		}
	}
}
