<?php
/**
 * Settings option sanitization pipeline, deferred dependency checks, and validation errors.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-settings-sanitize-helpers.php';

if ( ! trait_exists( 'Wenpai_Admin_Settings_Sanitize', false ) ) {
	/**
	 * Settings option sanitization pipeline, deferred dependency checks, and validation errors.
	 */
	trait Wenpai_Admin_Settings_Sanitize {
		use Wenpai_Admin_Settings_Sanitize_Helpers;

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
			if ( ! $this->importing ) {
				$gate = $this->check_control_write_gate( 'regular_write', false );
				if ( function_exists( 'is_wp_error' ) && is_wp_error( $gate ) ) {
					$this->form_error = (string) $gate->get_error_message();
					if ( function_exists( 'add_settings_error' ) ) {
						add_settings_error( $this->option, (string) $gate->get_error_code(), $this->form_error, 'error' );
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
			}
			$clear = isset( $input[ self::CLEAR_KEY ] ) && is_array( $input[ self::CLEAR_KEY ] )
				? array_map( 'strval', $input[ self::CLEAR_KEY ] )
				: array();
			$tab   = isset( $input[ self::TAB_KEY ] ) && is_scalar( $input[ self::TAB_KEY ] )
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
				if ( $this->field_is_disabled( $id, $f ) ) {
					// Disabled or network-locked field (v0.19.0 KIT-01): preserve stored value on POST.
					$out[ $id ] = $prev;
					continue;
				}
				if ( ! empty( $f['requires_plugin'] ) && $this->field_requires_plugin_locked( $f ) ) {
					// Server-side S2 gate guard (v0.18.0): preserve stored value and reject posted mutations.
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
	}
}
