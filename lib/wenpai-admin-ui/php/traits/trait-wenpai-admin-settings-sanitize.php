<?php
/**
 * Settings option sanitization pipeline, deferred dependency checks, and validation errors.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Sanitize', false ) ) {
	/**
	 * Settings option sanitization pipeline, deferred dependency checks, and validation errors.
	 */
	trait Wenpai_Admin_Settings_Sanitize {

		/**
		 * Sanitize callback for the whole option.
		 *
		 * Secret fields: an empty value keeps the saved one; ids listed under
		 * {option}[__wenpai_clear][] are cleared. When {option}[__wenpai_tab] is
		 * posted only that tab's fields are sanitized and written; every other
		 * field keeps its saved value. A 'validate' callback that does not return
		 * true keeps the saved value and records a field error. A field whose
		 * depends_on fails for the values being saved (hide or disable mode)
		 * keeps its saved value; its sanitize and validate never run.
		 *
		 * @param mixed $input Raw submitted value.
		 * @return array
		 */
		public function sanitize( $input ) {
			$input = is_array( $input ) ? $input : array();
			if ( null !== $this->last_sanitized && $input === $this->last_sanitized ) {
				return $input;
			}
			$stored = $this->stored();
			$clear  = isset( $input[ self::CLEAR_KEY ] ) && is_array( $input[ self::CLEAR_KEY ] )
				? array_map( 'strval', $input[ self::CLEAR_KEY ] )
				: array();
			$tab    = isset( $input[ self::TAB_KEY ] ) && is_scalar( $input[ self::TAB_KEY ] )
				? sanitize_key( (string) $input[ self::TAB_KEY ] )
				: null;
			if ( null !== $tab && ! $this->tab_nonce_ok( $tab, isset( $input[ self::TAB_NONCE_KEY ] ) ? $input[ self::TAB_NONCE_KEY ] : '' ) ) {
				// A tab marker we did not issue: write nothing rather than guess which fields were on the page.
				$this->form_error = $this->strings['tab_expired'];
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error( $this->option, 'wenpai_tab', $this->form_error, 'error' );
				}
				$kept = array();
				foreach ( $this->fields as $id => $f ) {
					if ( self::stores( $f ) ) {
						$kept[ $id ] = $this->stored_field_value( $stored, $id, $f['default'] );
					}
				}
				$kept                 = $this->with_schema( $this->pack_values( $kept ) );
				$this->last_sanitized = $kept;
				return $kept;
			}
			$multi = isset( $input[ self::MULTILINE_KEY ] ) && is_array( $input[ self::MULTILINE_KEY ] )
				? array_map( 'strval', $input[ self::MULTILINE_KEY ] )
				: array();
			if ( null === $tab && ! $this->importing && ! $this->warned_marker && $this->has_tabs() ) {
				$this->warned_marker = true;
				self::doing_it_wrong( sprintf( 'Option 「%s」 declares tabs but the saved form has no kit tab marker, so every unsubmitted toggle, multicheck and multiselect is saved as unchecked. Output render_tab() or tab_input_html() inside each tab form.', $this->option ), 'Wenpai_Admin_Settings::sanitize' );
			}
			$out      = array();
			$prevs    = array();
			$pending  = array();
			$deferred = array();
			foreach ( $this->fields as $id => $f ) {
				if ( ! self::stores( $f ) ) {
					continue;
				}
				$raw  = $this->input_value( $input, $id );
				$prev = $this->stored_field_value( $stored, $id, $f['default'] );
				if ( null !== $tab && ! self::in_tab( $f, $tab ) ) {
					$out[ $id ] = $prev;
					continue;
				}
				$prevs[ $id ] = $prev;
				$tree         = self::dep_tree( $f['depends_on'] );
				if ( null !== $tree ) {
					// Decided below, before any sanitize runs: a disabled or hidden field gets its stored value,
					// never sanitize( null ) or sanitize( what was posted ).
					$deferred[ $id ] = $raw;
					$out[ $id ]      = $prev;
					continue;
				}
				if ( null === $raw && self::is_secret( $f ) && in_array( (string) $id, $clear, true ) ) {
					// Clear without the (empty) password input in the request: still a clear.
					$out[ $id ] = '';
					continue;
				}
				if ( null === $raw && ! self::is_checkbox_like( $f ) ) {
					// Not on the submitted page (text, select, number, matrix …): keep it.
					// An unchecked checkbox is different: it sends nothing, see is_checkbox_like().
					$out[ $id ] = $prev;
					continue;
				}
				if ( self::is_secret( $f ) && ( in_array( (string) $id, $multi, true ) || ( is_string( $raw ) && preg_match( '/[\r\n]/', $raw ) ) ) ) {
					// Multi-line value (kit JS flags a pasted one, as the browser would fold it into spaces): refuse, keep the stored one.
					$out[ $id ] = $prev;
					$this->add_error( $id, $this->strings['secret_multiline'] );
					continue;
				}
				if ( self::is_secret( $f ) ) {
					$typed = is_scalar( $raw ) && '' !== trim( (string) $raw );
					if ( ! $typed ) {
						// A typed new value wins over "clear"; clear only applies to an empty box.
						$out[ $id ] = in_array( (string) $id, $clear, true ) ? '' : $prev;
						continue;
					}
				}
				$out[ $id ] = $this->after_sanitize_typed( $id, $f, $raw, $this->sanitize_field( $f, $raw ), $prev );
				if ( is_callable( $f['validate'] ) ) {
					$pending[ $id ] = true;
				}
			}

			// Fields with depends_on: settle which are active for the values being
			// saved (stored values stand in for the undecided ones), then sanitize
			// only those. A disabled or hidden field keeps its stored value without
			// its sanitize callback ever running (no side effects, e.g. remote checks).
			// Decide in dependency order: a field waits until every depends_on
			// field it depends on is decided, so sanitize runs at most once and
			// only for fields that end up enabled. Cycles keep the stored value.
			$decided = array();
			$total   = count( $deferred );
			for ( $pass = 0; $pass <= $total; $pass++ ) {
				if ( count( $decided ) >= $total ) {
					break;
				}
				$off = $this->inactive_fields( $out );
				foreach ( $deferred as $id => $raw ) {
					if ( isset( $decided[ $id ] ) ) {
						continue;
					}
					$wait = false;
					foreach ( $this->upstream( $id ) as $trigger ) {
						if ( isset( $deferred[ $trigger ] ) && ! isset( $decided[ $trigger ] ) ) {
							$wait = true;
						}
					}
					if ( $wait ) {
						continue;
					}
					$decided[ $id ] = true;
					if ( ! isset( $off[ $id ] ) ) {
						$out[ $id ] = $this->sanitize_deferred( $id, $raw, $prevs[ $id ], $clear, $multi, $pending );
						$off        = $this->inactive_fields( $out );
					}
				}
			}

			// depends_on, checked against the values being saved: a disabled or
			// hidden field always keeps the saved value, silently (not validated,
			// not in the error summary). Backstop for the loop above.
			foreach ( array_keys( $this->inactive_fields( $out ) ) as $id ) {
				if ( ! array_key_exists( $id, $prevs ) ) {
					continue;
				}
				unset( $pending[ $id ] );
				$out[ $id ] = $prevs[ $id ];
			}

			foreach ( array_keys( $pending ) as $id ) {
				$f  = $this->fields[ $id ];
				$ok = call_user_func( $f['validate'], $out[ $id ], $f );
				if ( true === $ok ) {
					continue;
				}
				$msg  = $this->strings['invalid_value'];
				$rows = array();
				if ( is_string( $ok ) && '' !== $ok ) {
					$msg = $ok;
				} elseif ( is_array( $ok ) ) {
					$msg  = isset( $ok['message'] ) && '' !== (string) $ok['message'] ? (string) $ok['message'] : $msg;
					$rows = isset( $ok['rows'] ) ? array_map( 'strval', (array) $ok['rows'] ) : array();
				}
				$this->add_error( $id, $msg, $rows );
				$out[ $id ] = $prevs[ $id ];
			}
			if ( empty( $this->errors ) && $this->saving_from_options_php() && function_exists( 'add_settings_error' ) ) {
				// Tags the options.php redirect as this option's, so claim_core_notices() knows the page;
				// it also keeps core from adding its own general/settings_updated.
				add_settings_error( $this->option, self::SAVED_CODE, $this->strings['saved'], 'success' );
			}
			$out                  = $this->with_schema( $this->pack_values( $out ) );
			$this->last_sanitized = $out;
			return $out;
		}

		/**
		 * Whether this request is options.php saving this option's group.
		 *
		 * @return bool
		 */
		private function saving_from_options_php() {
			return isset( $GLOBALS['pagenow'], $GLOBALS['option_page'] )
				&& 'options.php' === $GLOBALS['pagenow']
				&& $this->group === $GLOBALS['option_page'];
		}

		/**
		 * Field ids a depends_on tree looks at.
		 *
		 * @param array|null $node Normalized node.
		 * @return string[]
		 */
		private static function dep_fields( $node ) {
			if ( null === $node ) {
				return array();
			}
			if ( isset( $node['field'] ) ) {
				return array( $node['field'] );
			}
			$out = array();
			foreach ( $node['rules'] as $r ) {
				$out = array_merge( $out, self::dep_fields( $r ) );
			}
			return $out;
		}

		/**
		 * Every field a field's depends_on reaches, directly or through other
		 * fields' depends_on (a hide-mode field in between counts too).
		 *
		 * @param string $id Field id.
		 * @return string[]
		 */
		private function upstream( $id ) {
			$seen  = array();
			$queue = array( $id );
			while ( $queue ) {
				$cur = array_shift( $queue );
				if ( ! isset( $this->fields[ $cur ] ) ) {
					continue;
				}
				foreach ( self::dep_fields( self::dep_tree( $this->fields[ $cur ]['depends_on'] ) ) as $up ) {
					if ( ! isset( $seen[ $up ] ) && $up !== $id ) {
						$seen[ $up ] = true;
						$queue[]     = $up;
					}
				}
			}
			return array_keys( $seen );
		}

		/**
		 * Sanitize an enabled disable-mode field the same way as any other field.
		 *
		 * @param string $id      Field id.
		 * @param mixed  $raw     Posted value or null.
		 * @param mixed  $prev    Stored value.
		 * @param array  $clear   Secret ids to clear.
		 * @param array  $multi   Secret ids flagged multi-line by kit JS.
		 * @param array  $pending Field ids waiting for validate (by reference).
		 * @return mixed
		 */
		private function sanitize_deferred( $id, $raw, $prev, array $clear, array $multi, array &$pending ) {
			$f = $this->fields[ $id ];
			if ( null === $raw && ! self::is_checkbox_like( $f ) ) {
				return self::is_secret( $f ) && in_array( (string) $id, $clear, true ) ? '' : $prev;
			}
			if ( self::is_secret( $f ) ) {
				if ( in_array( (string) $id, $multi, true ) || ( is_string( $raw ) && preg_match( '/[\r\n]/', $raw ) ) ) {
					$this->add_error( $id, $this->strings['secret_multiline'] );
					return $prev;
				}
				if ( ! is_scalar( $raw ) || '' === trim( (string) $raw ) ) {
					return in_array( (string) $id, $clear, true ) ? '' : $prev;
				}
			}
			if ( is_callable( $f['validate'] ) ) {
				$pending[ $id ] = true;
			}
			return $this->after_sanitize_typed( $id, $f, $raw, $this->sanitize_field( $f, $raw ), $prev );
		}

		/**
		 * Fields whose depends_on fails for the given values, with their mode.
		 * A field that depends on an inactive field is inactive too.
		 *
		 * @param array $values Field values.
		 * @return array<string, string> Field id => 'hide' | 'disable' | 'exclude'.
		 */
		public function inactive_fields( array $values ) {
			$off = array();
			for ( $pass = 0; $pass < 5; $pass++ ) {
				$changed = false;
				foreach ( $this->fields as $id => $f ) {
					$tree = self::dep_tree( $f['depends_on'] );
					if ( null === $tree ) {
						continue;
					}
					$met = $this->node_met( $tree, $values, $off );
					if ( ! $met && ! isset( $off[ $id ] ) ) {
						$off[ $id ] = $tree['mode'];
						$changed    = true;
					} elseif ( $met && isset( $off[ $id ] ) ) {
						unset( $off[ $id ] );
						$changed = true;
					}
				}
				if ( ! $changed ) {
					break;
				}
			}
			return $off;
		}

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
