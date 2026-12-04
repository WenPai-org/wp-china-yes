<?php
/**
 * Collection list/form rendering and admin-post action wiring helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Collection_Helpers', false ) ) {
	/**
	 * Collection list/form rendering and admin-post action wiring helpers.
	 */
	trait Wenpai_Admin_Collection_Helpers {

		/**
		 * Simple list markup (no WP_List_Table). Card composition for fold rows is caller's job.
		 *
		 * @param array $args Optional. 'edit_url' sprintf with %s = item id; 'new_url'.
		 * @return string
		 */
		public function list_html( array $args = array() ) {
			$edit  = isset( $args['edit_url'] ) ? (string) $args['edit_url'] : '';
			$new   = isset( $args['new_url'] ) ? (string) $args['new_url'] : '';
			$items = $this->items();
			$html  = '<div class="wenpai-collection" data-wenpai-collection="' . esc_attr( $this->id ) . '">';
			$html .= '<div class="wenpai-collection__toolbar">';
			if ( '' !== $new ) {
				$html .= '<a class="btn btn-primary" href="' . esc_url( $new ) . '">' . esc_html( $this->labels['add'] ) . '</a>';
			}
			$html .= '</div>';
			if ( array() === $items ) {
				if ( class_exists( 'Wenpai_Admin_UI', false ) ) {
					$html .= Wenpai_Admin_UI::empty_state_html(
						array(
							'text' => $this->labels['empty'],
						)
					);
				} else {
					$html .= '<p class="empty">' . esc_html( $this->labels['empty'] ) . '</p>';
				}
				return $html . '</div>';
			}
			$html .= '<ul class="wenpai-collection__list">';
			foreach ( $items as $iid => $row ) {
				$title = $this->item_title( $row );
				$html .= '<li class="wenpai-collection__item">';
				$html .= '<span class="t">' . esc_html( $title ) . '</span>';
				if ( '' !== $edit ) {
					$url   = sprintf( $edit, rawurlencode( $iid ) );
					$html .= ' <a class="btn btn-ghost" href="' . esc_url( $url ) . '">' . esc_html( $this->labels['edit'] ) . '</a>';
				}
				$html .= $this->delete_form_html( $iid );
				$html .= '</li>';
			}
			return $html . '</ul></div>';
		}

		/**
		 * Add/edit form from the same schema. Save via Action.
		 *
		 * @param string $item_id '' for new.
		 * @return string
		 */
		public function form_html( $item_id = '' ) {
			$item_id = sanitize_key( (string) $item_id );
			$row     = '' !== $item_id ? $this->get_item( $item_id ) : null;
			$row     = is_array( $row ) ? $row : array();
			$action  = $this->save_action();
			$url     = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$html    = '<form method="post" action="' . esc_url( $url ) . '" class="wenpai-collection__form" data-wenpai-collection-form="' . esc_attr( $this->id ) . '">';
			if ( class_exists( 'Wenpai_Admin_Action', false ) ) {
				$html .= Wenpai_Admin_Action::fields_html( $action );
			}
			$html .= '<input type="hidden" name="item" value="' . esc_attr( $item_id ) . '">';
			foreach ( $this->fields as $fid => $f ) {
				$f     = is_array( $f ) ? $f : array();
				$type  = isset( $f['type'] ) ? (string) $f['type'] : 'text';
				$label = isset( $f['label'] ) ? (string) $f['label'] : $fid;
				$def   = array_key_exists( 'default', $f ) ? $f['default'] : '';
				$val   = array_key_exists( $fid, $row ) ? $row[ $fid ] : $def;
				$name  = 'wenpai_item[' . $fid . ']';
				$fid_h = 'wenpai-col-' . $this->id . '-' . $fid;
				$html .= '<div class="wenpai-field field wenpai-field--row">';
				$html .= '<div class="field-label"><label for="' . esc_attr( $fid_h ) . '">' . esc_html( $label ) . '</label></div>';
				$html .= '<div class="field-ctl">';
				if ( 'toggle' === $type ) {
					$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
					$html .= '<input type="checkbox" id="' . esc_attr( $fid_h ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $val ), true, false ) . '>';
				} elseif ( 'textarea' === $type ) {
					$html .= '<textarea id="' . esc_attr( $fid_h ) . '" name="' . esc_attr( $name ) . '" rows="3">' . esc_textarea( is_scalar( $val ) ? (string) $val : '' ) . '</textarea>';
				} elseif ( 'number' === $type ) {
					$html .= '<input type="number" id="' . esc_attr( $fid_h ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : 0 ) . '">';
				} elseif ( 'email' === $type ) {
					$html .= '<input type="email" id="' . esc_attr( $fid_h ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : '' ) . '">';
				} elseif ( 'url' === $type ) {
					$html .= '<input type="url" id="' . esc_attr( $fid_h ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : '' ) . '">';
				} elseif ( 'select' === $type ) {
					$html   .= '<select id="' . esc_attr( $fid_h ) . '" name="' . esc_attr( $name ) . '">';
					$choices = isset( $f['choices'] ) && is_array( $f['choices'] ) ? $f['choices'] : array();
					foreach ( $choices as $k => $lab ) {
						$html .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $val, (string) $k, false ) . '>' . esc_html( is_array( $lab ) ? (string) $lab['label'] : (string) $lab ) . '</option>';
					}
					$html .= '</select>';
				} else {
					$html .= '<input type="text" id="' . esc_attr( $fid_h ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : '' ) . '">';
				}
				$html .= '</div></div>';
			}
			$html .= '<p><button type="submit" class="btn btn-primary">' . esc_html( $this->labels['save'] ) . '</button></p>';
			return $html . '</form>';
		}

		/**
		 * Delete form with confirm gate (Action).
		 *
		 * @param string $item_id Item id.
		 * @return string
		 */
		public function delete_form_html( $item_id ) {
			$item_id = sanitize_key( (string) $item_id );
			$action  = $this->delete_action();
			$url     = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$html    = '<form method="post" action="' . esc_url( $url ) . '" class="wenpai-collection__delete">';
			if ( class_exists( 'Wenpai_Admin_Action', false ) ) {
				$html .= Wenpai_Admin_Action::fields_html( $action );
			}
			$html   .= '<input type="hidden" name="item" value="' . esc_attr( $item_id ) . '">';
			$confirm = 'wenpai_confirm_' . $this->id;
			$html   .= '<label><input type="checkbox" name="' . esc_attr( $confirm ) . '" value="1"> ' . esc_html( $this->labels['delete_confirm'] ) . '</label> ';
			$html   .= '<button type="submit" class="btn btn-ghost">' . esc_html( $this->labels['delete'] ) . '</button>';
			return $html . '</form>';
		}

		/**
		 * Return the registered save action name.
		 *
		 * @return string
		 */
		public function save_action() {
			return 'wenpai_col_save_' . $this->id;
		}

		/**
		 * Return the registered delete action name.
		 *
		 * @return string
		 */
		public function delete_action() {
			return 'wenpai_col_delete_' . $this->id;
		}

		/**
		 * Choose a human-readable title from an item row.
		 *
		 * @param array $row Item data.
		 * @return string
		 */
		private function item_title( array $row ) {
			foreach ( array( 'name', 'title', 'label', 'url' ) as $k ) {
				if ( isset( $row[ $k ] ) && is_scalar( $row[ $k ] ) && '' !== (string) $row[ $k ] ) {
					return (string) $row[ $k ];
				}
			}
			return $this->labels['item_fallback'];
		}

		/**
		 * Hook save/delete Actions (option storage only).
		 */
		private function hook_actions() {
			if ( 'option' !== $this->storage || ! class_exists( 'Wenpai_Admin_Action', false ) ) {
				return;
			}
			$self = $this;
			Wenpai_Admin_Action::register(
				array(
					'action'     => $this->save_action(),
					'capability' => $this->capability,
					'item'       => false,
					'callback'   => function () use ( $self ) {
						// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Action envelope verified nonce.
						$item = isset( $_POST['item'] ) ? sanitize_key( wp_unslash( (string) $_POST['item'] ) ) : '';
						// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Action verified nonce; sanitize_item() sanitizes every field.
						$raw  = isset( $_POST['wenpai_item'] ) && is_array( $_POST['wenpai_item'] ) ? wp_unslash( $_POST['wenpai_item'] ) : array();
						$id   = $self->save_item( $item, $raw );
						if ( false === $id ) {
							return array(
								'level'   => 'bad',
								'message' => '暂时无法保存。',
							);
						}
						return array(
							'level'   => 'ok',
							'message' => '已保存。',
						);
					},
				)
			);
			$confirm = 'wenpai_confirm_' . $this->id;
			Wenpai_Admin_Action::register(
				array(
					'action'     => $this->delete_action(),
					'capability' => $this->capability,
					'confirm'    => $confirm,
					'item'       => true,
					'callback'   => function ( $ctx ) use ( $self ) {
						$item = isset( $ctx['item'] ) ? (string) $ctx['item'] : '';
						$ok   = $self->delete_item( $item );
						return $ok
							? array(
								'level'   => 'ok',
								'message' => '已删除。',
							)
							: array(
								'level'   => 'bad',
								'message' => '暂时无法删除。',
							);
					},
				)
			);
		}
	}
}
