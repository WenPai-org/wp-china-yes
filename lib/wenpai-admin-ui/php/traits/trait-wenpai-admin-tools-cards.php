<?php
/**
 * Tools page export, import, and reset card markup.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Tools_Cards', false ) ) {
	/**
	 * Tools page export, import, and reset card markup.
	 */
	trait Wenpai_Admin_Tools_Cards {

		/**
		 * Open a POST form to admin-post.php.
		 *
		 * @param string $which      export|import|reset.
		 * @param bool   $multipart  Import needs enctype.
		 * @return string
		 */
		private function form_open( $which, $multipart = false ) {
			$action = $this->hook( $which );
			$html   = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
			if ( $multipart ) {
				$html .= ' enctype="multipart/form-data"';
			}
			$html .= '>';
			$html .= '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
			// Three forms share a page: no wp_nonce_field(), whose fixed id="_wpnonce" would repeat.
			$html .= '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
			if ( function_exists( 'wp_referer_field' ) ) {
				$html .= wp_referer_field( false );
			}
			return $html;
		}

		/**
		 * Export card.
		 *
		 * @param array $s Strings.
		 * @return string
		 */
		private function export_card_html( array $s ) {
			self::ensure_ui();
			$html  = Wenpai_Admin_UI::card_open_html(
				array(
					'title' => $s['tools_export_title'],
					'sub'   => $s['tools_export_sub'],
					'icon'  => 'download',
					'class' => 'wenpai-tool-card wenpai-tool-card--export',
					'attrs' => array( 'id' => 'wenpai-tools-export' ),
				)
			);
			$html .= $this->form_open( 'export' );
			$html .= Wenpai_Admin_UI::card_foot_html(
				array(
					'actions' => array(
						array(
							'label'   => $s['tools_export_button'],
							'type'    => 'submit',
							'variant' => 'secondary',
						),
					),
				)
			);
			$html .= '</form>' . Wenpai_Admin_UI::card_close_html();
			return $html;
		}

		/**
		 * Import card.
		 *
		 * @param array $s Strings.
		 * @return string
		 */
		private function import_card_html( array $s ) {
			self::ensure_ui();
			$fid   = 'wenpai-tools-import-file';
			$gid   = 'wenpai-tools-import-gate';
			$html  = Wenpai_Admin_UI::card_open_html(
				array(
					'title' => $s['tools_import_title'],
					'sub'   => $s['tools_import_sub'],
					'icon'  => 'cloud',
					'class' => 'wenpai-tool-card wenpai-tool-card--import',
					'attrs' => array( 'id' => 'wenpai-tools-import' ),
				)
			);
			$html .= $this->form_open( 'import', true );
			$html .= '<div class="field wenpai-field--center"><label class="field-label" for="' . esc_attr( $fid ) . '">' . esc_html( $s['tools_import_file'] ) . '</label>';
			$html .= '<div class="field-ctl"><input id="' . esc_attr( $fid ) . '" type="file" name="wenpai_settings_file" accept=".json,application/json"></div></div>';
			// No disabled attributes here: kit JS locks the gate and button on load; without JS the server checks the gate.
			// Need-file hint is import-only; gate() has no slot for it, so it is inserted next to the label.
			$gate  = Wenpai_Admin_UI::gate_html(
				array(
					'name'    => 'wenpai_confirm',
					'label'   => $s['tools_import_confirm'],
					'text_id' => $gid,
				)
			);
			$hint  = ' <span class="meta" data-wenpai-need-file hidden>' . esc_html( $s['tools_import_need_file'] ) . '</span>';
			$html .= str_replace( '</label>', $hint . '</label>', $gate );
			$html .= Wenpai_Admin_UI::card_foot_html(
				array(
					'actions' => array(
						array(
							'label'      => $s['tools_import_button'],
							'type'       => 'submit',
							'variant'    => 'primary',
							'need_apply' => true,
							'attrs'      => array( 'aria-describedby' => $gid ),
						),
					),
				)
			);
			$html .= '</form>' . Wenpai_Admin_UI::card_close_html();
			return $html;
		}

		/**
		 * Reset card.
		 *
		 * @param array $s    Strings.
		 * @param array $args reset_confirm, reset_note.
		 * @return string
		 */
		private function reset_card_html( array $s, array $args ) {
			self::ensure_ui();
			$gid  = 'wenpai-tools-reset-gate';
			$sub  = isset( $s['tools_reset_sub'] ) ? $s['tools_reset_sub'] : '';
			$link = '<a href="#wenpai-tools-export">' . esc_html( $s['tools_reset_export'] ) . '</a>';
			if ( false !== strpos( $sub, '%s' ) ) {
				$parts    = explode( '%s', $sub, 2 );
				$sub_html = esc_html( $parts[0] ) . $link . esc_html( isset( $parts[1] ) ? $parts[1] : '' );
			} else {
				$sub_html = esc_html( $sub );
			}
			$html  = Wenpai_Admin_UI::card_open_html(
				array(
					'title'    => $s['tools_reset_title'],
					'sub_html' => $sub_html,
					'icon'     => 'info',
					'state'    => 'bad',
					'class'    => 'wenpai-tool-card wenpai-tool-card--reset',
					'attrs'    => array( 'id' => 'wenpai-tools-reset' ),
				)
			);
			$html .= $this->form_open( 'reset' );
			$html .= Wenpai_Admin_UI::gate_html(
				array(
					'name'    => 'wenpai_confirm',
					'label'   => $args['reset_confirm'],
					'text_id' => $gid,
					'note'    => (string) $args['reset_note'],
				)
			);
			if ( $this->has_saved_secrets() ) {
				$html .= '<div class="chk"><label><input type="checkbox" name="wenpai_clear_secrets" value="1"> ' . esc_html( $s['tools_reset_clear'] ) . '</label></div>';
			}
			$html .= Wenpai_Admin_UI::card_foot_html(
				array(
					'actions' => array(
						array(
							'label'      => $s['tools_reset_button'],
							'type'       => 'submit',
							'variant'    => 'danger',
							'need_apply' => true,
							'busy_label' => $s['tools_reset_busy'],
							'attrs'      => array( 'aria-describedby' => $gid ),
						),
					),
				)
			);
			$html .= '</form>' . Wenpai_Admin_UI::card_close_html();
			return $html;
		}
	}
}
