<?php
/**
 * Network Admin (Multisite site_option) storage, form helpers, and save handler for Wenpai_Admin_Settings.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Network', false ) ) {
	/**
	 * Scope routing ('site' | 'network'), declarative form open/fields helpers, and network_admin_edit_* handler.
	 */
	trait Wenpai_Admin_Settings_Network {

		/**
		 * Storage and form submission scope ('site' or 'network').
		 *
		 * @return string
		 */
		public function scope() {
			return $this->scope;
		}

		/**
		 * Network Admin edit.php action slug when scope is 'network'; empty string when 'site'.
		 *
		 * @return string
		 */
		public function network_action() {
			return $this->network_action;
		}

		/**
		 * Nonce action for settings form submission (matches WordPress settings_fields()).
		 *
		 * @return string
		 */
		public function nonce_action() {
			return $this->group . '-options';
		}

		/**
		 * Form action URL: 'options.php' for 'site' scope, or network_admin_url( 'edit.php?action=...' ) for 'network'.
		 *
		 * @return string
		 */
		public function form_action() {
			if ( 'network' === $this->scope ) {
				$rel = 'edit.php?action=' . rawurlencode( $this->network_action );
				return function_exists( 'network_admin_url' ) ? network_admin_url( $rel ) : $rel;
			}
			return 'options.php';
		}

		/**
		 * Echo hidden settings group, nonce, referer, and optional per-tab marker inputs.
		 *
		 * @param string $tab Optional tab id to include tab_input_html().
		 */
		public function form_fields( $tab = '' ) {
			echo $this->form_fields_html( $tab ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside form_fields_html().
		}

		/**
		 * Return hidden settings group, nonce, referer, and optional per-tab marker inputs.
		 *
		 * @param string $tab Optional tab id to include tab_input_html().
		 * @return string
		 */
		public function form_fields_html( $tab = '' ) {
			$html = '';
			if ( 'network' === $this->scope ) {
				$html .= '<input type="hidden" name="option_page" value="' . esc_attr( $this->group ) . '" />';
				if ( function_exists( 'wp_nonce_field' ) ) {
					$html .= wp_nonce_field( $this->nonce_action(), '_wpnonce', true, false );
				} elseif ( function_exists( 'wp_create_nonce' ) ) {
					$html .= '<input type="hidden" id="_wpnonce" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $this->nonce_action() ) ) . '" />';
				}
			} elseif ( function_exists( 'settings_fields' ) ) {
				ob_start();
				settings_fields( $this->group );
				$html .= (string) ob_get_clean();
			} else {
				$html .= '<input type="hidden" name="option_page" value="' . esc_attr( $this->group ) . '" />';
				$html .= '<input type="hidden" name="action" value="update" />';
				if ( function_exists( 'wp_nonce_field' ) ) {
					$html .= wp_nonce_field( $this->nonce_action(), '_wpnonce', true, false );
				} elseif ( function_exists( 'wp_create_nonce' ) ) {
					$html .= '<input type="hidden" id="_wpnonce" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $this->nonce_action() ) ) . '" />';
				}
			}
			$clean_tab = is_scalar( $tab ) ? sanitize_key( (string) $tab ) : '';
			if ( '' !== $clean_tab ) {
				$html .= $this->tab_input_html( $clean_tab );
			}
			return $html;
		}

		/**
		 * Echo opening <form> tag wired to form_action() plus form_fields_html().
		 *
		 * @param array $args Optional: 'id', 'class' (default 'wenpai-stack'), 'tab', 'dirty_guard', 'attrs'.
		 */
		public function form_open( array $args = array() ) {
			echo $this->form_open_html( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside form_open_html().
		}

		/**
		 * Return opening <form> tag wired to form_action() plus form_fields_html().
		 *
		 * @param array $args Optional: 'id', 'class' (default 'wenpai-stack'), 'tab', 'dirty_guard', 'attrs'.
		 * @return string
		 */
		public function form_open_html( array $args = array() ) {
			$class = array_key_exists( 'class', $args ) ? trim( (string) $args['class'] ) : 'wenpai-stack';
			$id    = isset( $args['id'] ) ? trim( (string) $args['id'] ) : '';
			$tab   = isset( $args['tab'] ) && is_scalar( $args['tab'] ) ? (string) $args['tab'] : '';
			$html  = '<form';
			if ( '' !== $id ) {
				$html .= ' id="' . esc_attr( $id ) . '"';
			}
			if ( '' !== $class ) {
				$html .= ' class="' . esc_attr( $class ) . '"';
			}
			$html .= ' method="post" action="' . esc_url( $this->form_action() ) . '"';
			if ( ! empty( $args['dirty_guard'] ) ) {
				$html .= ' data-wenpai-dirty-guard';
			}
			if ( isset( $args['attrs'] ) && is_array( $args['attrs'] ) ) {
				foreach ( $args['attrs'] as $ak => $av ) {
					$attr_name = strtolower( preg_replace( '/[^A-Za-z0-9_:-]/', '', (string) $ak ) );
					if ( '' === $attr_name || in_array( $attr_name, array( 'method', 'action', 'id', 'class' ), true ) ) {
						continue;
					}
					if ( false === $av || null === $av ) {
						continue;
					}
					if ( true === $av ) {
						$html .= ' ' . $attr_name;
					} elseif ( is_scalar( $av ) ) {
						$html .= ' ' . $attr_name . '="' . esc_attr( (string) $av ) . '"';
					}
				}
			}
			$html .= '>';
			$html .= $this->form_fields_html( $tab );
			return $html;
		}

		/**
		 * Echo closing </form> tag.
		 */
		public function form_close() {
			echo $this->form_close_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- literal closing tag.
		}

		/**
		 * Return closing </form> tag.
		 *
		 * @return string
		 */
		public function form_close_html() {
			return '</form>';
		}

		/**
		 * Handle Multisite Network Admin form submission (hooked on network_admin_edit_{$action}).
		 */
		public function handle_network_save() {
			if ( 'network' !== $this->scope ) {
				$this->deny_network_save();
			}
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
				$this->deny_network_save();
			}
			$nonce_action = $this->nonce_action();
			if ( function_exists( 'check_admin_referer' ) ) {
				$verified = check_admin_referer( $nonce_action, '_wpnonce' );
				if ( false === $verified ) {
					$this->deny_network_save();
				}
			} else {
				$nonce = isset( $_REQUEST['_wpnonce'] ) && is_scalar( $_REQUEST['_wpnonce'] )
					? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) )
					: '';
				if ( ! function_exists( 'wp_verify_nonce' ) || false === wp_verify_nonce( $nonce, $nonce_action ) ) {
					$this->deny_network_save();
				}
			}

			$this->errors         = array();
			$this->error_rows     = array();
			$this->form_error     = '';
			$this->last_sanitized = null;

			$gate = $this->check_control_write_gate( 'regular_write', false );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $gate ) ) {
				if ( function_exists( 'wp_die' ) ) {
					wp_die( esc_html( (string) $gate->get_error_message() ), esc_html( (string) $gate->get_error_code() ), array( 'response' => 403 ) );
				}
				exit;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified via check_admin_referer() above; sanitize() cleans every field below.
			$raw   = isset( $_POST[ $this->option ] ) && is_array( $_POST[ $this->option ] ) ? wp_unslash( $_POST[ $this->option ] ) : array();
			$clean = $this->sanitize( $raw );

			if ( '' === $this->form_error ) {
				$this->write_option( $clean );
				if ( empty( $this->errors ) && function_exists( 'add_settings_error' ) ) {
					add_settings_error( $this->option, self::SAVED_CODE, $this->strings['saved'], 'success' );
				}
			}

			if ( function_exists( 'set_transient' ) && function_exists( 'get_settings_errors' ) ) {
				$recorded = get_settings_errors( $this->option );
				if ( ! empty( $recorded ) ) {
					set_transient( 'settings_errors', $recorded, 30 );
				}
			}

			$base   = $this->resolve_network_redirect();
			$target = remove_query_arg(
				array( 'settings-updated', 'updated', 'wenpai_error', 'wenpai_tools', 'wenpai_tools_option', 'wenpai_tools_n' ),
				$base
			);
			if ( '' !== $this->form_error ) {
				$query = array(
					'settings-updated' => 'false',
					'wenpai_error'     => 'tab_expired',
				);
			} elseif ( ! empty( $this->errors ) ) {
				$query = array(
					'settings-updated' => 'true',
					'wenpai_error'     => 'invalid',
				);
			} else {
				$query = array(
					'settings-updated' => 'true',
					'updated'          => 'true',
				);
			}
			$this->redirect_network_save( add_query_arg( $query, $target ) );
		}

		/**
		 * Read raw option value from site_option ('network') or blog option ('site').
		 *
		 * @param mixed $default_value Fallback value when missing.
		 * @return mixed
		 */
		private function read_option( $default_value = array() ) {
			if ( 'network' === $this->scope && function_exists( 'get_site_option' ) ) {
				return get_site_option( $this->option, $default_value );
			}
			return get_option( $this->option, $default_value );
		}

		/**
		 * Persist sanitized option array to site_option ('network') or blog option ('site').
		 *
		 * @param array $value Sanitized option array.
		 * @return bool
		 */
		private function write_option( array $value ) {
			if ( 'network' === $this->scope && function_exists( 'update_site_option' ) ) {
				return (bool) update_site_option( $this->option, $value );
			}
			return (bool) update_option( $this->option, $value );
		}

		/**
		 * Resolve and validate the Network Admin redirect destination.
		 *
		 * @return string
		 */
		private function resolve_network_redirect() {
			$ref = function_exists( 'wp_get_referer' ) ? wp_get_referer() : false;
			if ( is_string( $ref ) && '' !== $ref ) {
				$validated = function_exists( 'wp_validate_redirect' )
					? wp_validate_redirect( $ref, false )
					: $ref;
				if ( is_string( $validated ) && '' !== $validated ) {
					return $validated;
				}
			}
			return function_exists( 'network_admin_url' ) ? network_admin_url( 'settings.php' ) : 'settings.php';
		}

		/**
		 * Perform safe redirect after Network Admin save. Tests may define WENPAI_SETTINGS_TEST_NO_EXIT.
		 *
		 * @param string $location Validated redirect URL.
		 */
		private function redirect_network_save( $location ) {
			if ( function_exists( 'wp_safe_redirect' ) ) {
				wp_safe_redirect( $location );
			}
			if ( defined( 'WENPAI_SETTINGS_TEST_NO_EXIT' ) && WENPAI_SETTINGS_TEST_NO_EXIT ) {
				return;
			}
			exit;
		}

		/**
		 * Refuse unauthorized or invalid Network Admin save requests with HTTP 403.
		 */
		private function deny_network_save() {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html( $this->strings['action_denied'] ), '', array( 'response' => 403 ) );
			}
			exit;
		}
	}
}
