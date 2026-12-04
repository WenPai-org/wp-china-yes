<?php
/**
 * Error tracking, core notice claiming, and per-field sanitization helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Sanitize_Helpers', false ) ) {
	/**
	 * Error tracking, core notice claiming, and per-field sanitization helpers.
	 */
	trait Wenpai_Admin_Settings_Sanitize_Helpers {

		/**
		 * Record a field error for this request and for the Settings API redirect.
		 * Matrix rows in error travel in the error code as "id:row1,row2".
		 *
		 * @param string   $id      Field id.
		 * @param string   $message Translated message.
		 * @param string[] $rows    Optional matrix rows in error.
		 */
		private function add_error( $id, $message, array $rows = array() ) {
			$this->errors[ $id ] = $message;
			if ( ! empty( $rows ) ) {
				$this->error_rows[ $id ] = $rows;
			}
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( $this->option, (string) $id . ( empty( $rows ) ? '' : ':' . implode( ',', $rows ) ), $message, 'error' );
			}
		}

		/**
		 * Matrix rows in error, from this request or the last redirect.
		 *
		 * @param string $id Field id.
		 * @return string[]
		 */
		public function error_rows( $id ) {
			$this->errors();
			return isset( $this->error_rows[ $id ] ) ? $this->error_rows[ $id ] : array();
		}

		/**
		 * Field errors from this request or from the last options.php redirect.
		 *
		 * @return array<string, string> Field id => message.
		 */
		public function errors() {
			$errs = $this->errors;
			foreach ( $this->own_settings_errors() as $e ) {
				if ( ! isset( $e['code'], $e['message'] ) || self::SAVED_CODE === $e['code'] ) {
					continue;
				}
				$parts = explode( ':', (string) $e['code'], 2 );
				$code  = $parts[0];
				if ( isset( $this->fields[ $code ] ) && ! isset( $errs[ $code ] ) ) {
					$errs[ $code ] = $e['message'];
					if ( isset( $parts[1] ) && '' !== $parts[1] ) {
						$this->error_rows[ $code ] = explode( ',', $parts[1] );
					}
				}
			}
			return $errs;
		}

		/**
		 * This option's settings errors: the ones claimed from core on this page
		 * plus any still in core's list (this request, or before the claim).
		 *
		 * @return array[]
		 */
		private function own_settings_errors() {
			$list = null !== $this->claimed ? $this->claimed : array();
			if ( function_exists( 'get_settings_errors' ) ) {
				$list = array_merge( $list, (array) get_settings_errors( $this->option ) );
			}
			return $list;
		}

		/**
		 * One kit notice per page (in_admin_header, priority 0; all_admin_notices fallback).
		 *
		 * After options.php saves this option it redirects back with its
		 * settings errors in a transient; core then prints them again through
		 * settings_errors() on Settings submenu pages (options-head.php), and a
		 * plugin page may call settings_errors() itself. This takes this
		 * option's entries (field errors, the tab marker error, the saved tag)
		 * into the instance, where errors() and notices_html() read them, and
		 * removes them plus core's success general/settings_updated from the
		 * global list, so core prints nothing for this save. A general
		 * settings_updated of another type (core's error) is kept. Pages that
		 * did not just save this option are left alone.
		 */
		public function claim_core_notices() {
			if ( null !== $this->claimed || ! function_exists( 'get_settings_errors' ) ) {
				return;
			}
			$mine = array();
			// get_settings_errors() also merges (and deletes) the options.php transient.
			foreach ( (array) get_settings_errors() as $e ) {
				if ( isset( $e['setting'] ) && $this->option === $e['setting'] ) {
					$mine[] = $e;
				}
			}
			if ( empty( $mine ) ) {
				return;
			}
			$this->claimed = $mine;
			$keep          = array();
			foreach ( (array) ( isset( $GLOBALS['wp_settings_errors'] ) ? $GLOBALS['wp_settings_errors'] : array() ) as $e ) {
				$setting = isset( $e['setting'] ) ? $e['setting'] : '';
				$code    = isset( $e['code'] ) ? $e['code'] : '';
				$type    = isset( $e['type'] ) ? $e['type'] : '';
				if ( $this->option === $setting || ( 'general' === $setting && 'settings_updated' === $code && in_array( $type, array( 'success', 'updated' ), true ) ) ) {
					continue;
				}
				$keep[] = $e;
			}
			$GLOBALS['wp_settings_errors'] = $keep; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- core's own settings errors list; only this option's entries and its duplicate 「Settings saved.」 are removed.
		}

		/**
		 * Email/url post-sanitize check: invalid non-empty → field error + keep previous.
		 *
		 * @param string $id   Field id.
		 * @param array  $f    Field schema.
		 * @param mixed  $raw  Posted raw value.
		 * @param mixed  $clean Sanitized value.
		 * @param mixed  $prev Stored value.
		 * @return mixed Value to store.
		 */
		private function after_sanitize_typed( $id, array $f, $raw, $clean, $prev ) {
			if ( 'email' === $f['type'] ) {
				$posted = is_scalar( $raw ) ? trim( (string) $raw ) : '';
				if ( '' === $posted ) {
					return '';
				}
				if ( ! function_exists( 'is_email' ) || ! is_email( (string) $clean ) ) {
					$this->add_error( $id, $this->strings['invalid_email'] );
					return $prev;
				}
				return (string) $clean;
			}
			if ( 'url' === $f['type'] ) {
				$posted = is_scalar( $raw ) ? trim( (string) $raw ) : '';
				if ( '' === $posted ) {
					return '';
				}
				if ( '' === (string) $clean ) {
					$this->add_error( $id, $this->strings['invalid_url'] );
					return $prev;
				}
				return (string) $clean;
			}
			return $clean;
		}

		/**
		 * Sanitize one field value by its type.
		 *
		 * @param array $f Field schema.
		 * @param mixed $v Raw value.
		 * @return mixed
		 */
		private function sanitize_field( array $f, $v ) {
			if ( isset( $f['sanitize'] ) && is_callable( $f['sanitize'] ) ) {
				return call_user_func( $f['sanitize'], $v, $f );
			}
			switch ( $f['type'] ) {
				case 'toggle':
					$pair = self::toggle_values( $f );
					if ( null !== $pair ) {
						return is_scalar( $v ) && (string) $v === $pair[0] ? $pair[0] : $pair[1];
					}
					return ! empty( $v );
				case 'number':
					$n = null === $v || '' === $v ? (int) $f['default'] : (int) $v;
					if ( isset( $f['min'] ) ) {
						$n = max( (int) $f['min'], $n );
					}
					if ( isset( $f['max'] ) ) {
						$n = min( (int) $f['max'], $n );
					}
					return $n;
				case 'select':
				case 'radio':
				case 'choice':
					$v = is_scalar( $v ) ? (string) $v : '';
					return array_key_exists( $v, self::resolve_choices( $f ) ) ? $v : $f['default'];
				case 'multicheck':
					$v       = is_array( $v ) ? array_values( array_filter( array_map( 'sanitize_key', $v ), 'strlen' ) ) : array();
					$choices = self::resolve_choices( $f );
					return empty( $choices ) ? $v : array_values( array_intersect( $v, array_keys( $choices ) ) );
				case 'multiselect':
					return self::sanitize_multiselect( $f, $v );
				case 'matrix':
					return self::sanitize_matrix( $f, $v );
				case 'map':
					$res = array();
					foreach ( ( is_array( $v ) ? $v : array() ) as $k => $val ) {
						$res[ sanitize_key( $k ) ] = sanitize_key( $val );
					}
					return $res;
				case 'textarea':
					return null === $v ? $f['default'] : sanitize_textarea_field( (string) $v );
				case 'email':
					if ( null === $v || '' === $v ) {
						return '';
					}
					if ( ! is_scalar( $v ) ) {
						return $f['default'];
					}
					$email = function_exists( 'sanitize_email' ) ? sanitize_email( (string) $v ) : sanitize_text_field( (string) $v );
					return $email;
				case 'url':
					if ( null === $v || '' === $v ) {
						return '';
					}
					if ( ! is_scalar( $v ) ) {
						return $f['default'];
					}
					return function_exists( 'esc_url_raw' )
						? esc_url_raw( (string) $v, array( 'http', 'https' ) )
						: sanitize_text_field( (string) $v );
				case 'date':
					$v = is_scalar( $v ) ? trim( (string) $v ) : '';
					if ( '' === $v ) {
						return '';
					}
					if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) ) {
						return $f['default'];
					}
					return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $v : $f['default'];
				case 'color':
					return self::sanitize_hex_color( $v, $f['default'] );
				case 'media':
					return is_scalar( $v ) ? max( 0, (int) $v ) : 0;
				case 'group':
					return $f['default'];
				case 'repeater':
					return $this->sanitize_repeater( $f, $v );
				case 'entity':
					return self::sanitize_entity( $f, $v );
				case 'file':
					return self::sanitize_file_items( $f, $v );
				case 'tags':
					return self::sanitize_tags( $v );
				case 'schedule':
					return self::sanitize_schedule( $f, $v );
				case 'icon':
					return self::sanitize_icon( $f, $v );
				case 'time':
				case 'datetime-local':
				case 'week':
					return self::sanitize_datetime_part( $f, $v );
				case 'range':
					return self::sanitize_range( $f, $v );
				default:
					return null === $v || ! is_scalar( $v ) ? $f['default'] : sanitize_text_field( (string) $v );
			}
		}
	}
}
