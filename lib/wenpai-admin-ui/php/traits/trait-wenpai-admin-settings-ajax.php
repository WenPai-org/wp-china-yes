<?php
/**
 * AJAX endpoints, posted values, settings notices, and conditional tabs.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-settings-ajax-pickers.php';

if ( ! trait_exists( 'Wenpai_Admin_Settings_Ajax', false ) ) {
	/**
	 * AJAX endpoints, posted values, settings notices, and conditional tabs.
	 */
	trait Wenpai_Admin_Settings_Ajax {

		use Wenpai_Admin_Settings_Ajax_Pickers;

		/**
		 * Delegate to do_maybe_enqueue_media().
		 */
		public static function maybe_enqueue_media() {
			self::do_maybe_enqueue_media();
		}

		/**
		 * Delegate to do_ajax_entity_lookup().
		 */
		public static function ajax_entity_lookup() {
			self::do_ajax_entity_lookup();
		}

		/**
		 * Delegate to do_ajax_file_upload().
		 */
		public static function ajax_file_upload() {
			self::do_ajax_file_upload();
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
		 * @param array    $args    Optional. 'capability' (default manage_options, or manage_network_options for network scope), 'nonce'.
		 */
		public function ajax_action( $action, $handler, array $args = array() ) {
			$default_cap = 'network' === $this->scope ? 'manage_network_options' : 'manage_options';
			$cap         = isset( $args['capability'] ) ? (string) $args['capability'] : $default_cap;
			$nonce       = isset( $args['nonce'] ) ? (string) $args['nonce'] : (string) $action;
			$exempt      = ! empty( $args['control_exempt'] );
			$operation   = isset( $args['control_operation'] ) ? sanitize_key( (string) $args['control_operation'] ) : 'regular_write';
			$self        = $this;
			add_action(
				'wp_ajax_' . $action,
				function () use ( $self, $nonce, $handler, $cap, $exempt, $operation ) {
					$self->handle_ajax( $nonce, $handler, $cap, $exempt, $operation );
				}
			);
		}

		/**
		 * Run one AJAX action and send JSON. Public only for ajax_action().
		 *
		 * @param string   $nonce          Nonce action.
		 * @param callable $handler        Handler.
		 * @param string   $cap            Capability.
		 * @param bool     $control_exempt Bypass control-plane write gate when true.
		 * @param string   $operation      Control-plane operation category.
		 */
		public function handle_ajax( $nonce, $handler, $cap, $control_exempt = false, $operation = 'regular_write' ) {
			if ( ! check_ajax_referer( $nonce, '_wpnonce', false ) || ! current_user_can( $cap ) ) {
				wp_send_json_error( array( 'message' => $this->strings['action_denied'] ), 403 );
			}
			$gate = $this->check_control_write_gate( $operation, (bool) $control_exempt );
			if ( function_exists( 'is_wp_error' ) && is_wp_error( $gate ) ) {
				wp_send_json_error(
					array(
						'message' => (string) $gate->get_error_message(),
						'code'    => (string) $gate->get_error_code(),
					),
					403
				);
				return;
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
		 *                           settings-updated from the options.php / network edit.php redirect.
		 * @return string
		 */
		public function notices_html( $updated = null ) {
			if ( null === $updated ) {
				if ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by options.php or network edit.php redirect.
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect flag.
					$updated = 'true' === sanitize_text_field( wp_unslash( $_GET['settings-updated'] ) );
				} elseif ( 'network' === $this->scope && isset( $_GET['updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only Network Admin redirect flag.
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only Network Admin redirect flag.
					$updated = in_array( sanitize_text_field( wp_unslash( $_GET['updated'] ) ), array( 'true', '1' ), true );
				} else {
					$updated = false;
				}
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
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only Network Admin error code fallback.
			if ( '' === $form && 'network' === $this->scope && isset( $_GET['wenpai_error'] ) && 'tab_expired' === sanitize_key( wp_unslash( (string) $_GET['wenpai_error'] ) ) ) {
				$form = $this->strings['tab_expired'];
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
