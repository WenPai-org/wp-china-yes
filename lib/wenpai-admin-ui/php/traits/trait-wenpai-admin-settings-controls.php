<?php
/**
 * Core input control dispatch and picker control renderers.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Controls', false ) ) {
	/**
	 * Core input control dispatch and picker control renderers.
	 */
	trait Wenpai_Admin_Settings_Controls {

		/**
		 * Control markup by type.
		 *
		 * @param string $id  Field id.
		 * @param array  $f   Field schema.
		 * @param string $fid Control id.
		 * @param array  $ctl 'labelledby', 'describedby', 'invalid'.
		 * @return string
		 */
		private function control_html( $id, array $f, $fid, array $ctl ) {
			$v    = $this->get( $id );
			$name = $this->field_name( $id );
			$aria = '';
			if ( '' !== $ctl['labelledby'] ) {
				$aria .= ' aria-labelledby="' . esc_attr( $ctl['labelledby'] ) . '"';
			}
			if ( '' !== $ctl['describedby'] ) {
				$aria .= ' aria-describedby="' . esc_attr( $ctl['describedby'] ) . '"';
			}
			$inv = $ctl['invalid'] ? ' aria-invalid="true"' : '';
			$out = '';
			if ( in_array( $f['type'], array( 'radio', 'choice', 'multicheck', 'multiselect', 'matrix' ), true ) ) {
				$list = 'matrix' === $f['type'] ? self::resolve( $f['rows'], $f ) : self::resolve_choices( $f );
				if ( empty( $list ) ) {
					$noun = isset( $f['empty_noun'] ) ? (string) $f['empty_noun'] : $f['label'];
					return '<p class="wenpai-field__empty">' . esc_html( sprintf( $this->strings['empty_choices'], $noun ) ) . '</p>';
				}
			}
			switch ( $f['type'] ) {
				case 'status':
					return $this->status_html( $f, $fid );
				case 'toggle':
					$pair       = self::toggle_values( $f );
					$show_state = ! isset( $f['show_state'] ) || false !== $f['show_state'];
					$sw         = array(
						'id'          => $fid,
						'name'        => $name,
						'checked'     => null !== $pair ? is_scalar( $v ) && (string) $v === $pair[0] : (bool) $v,
						'on'          => $show_state ? ( isset( $f['on'] ) && '' !== (string) $f['on'] ? (string) $f['on'] : $this->strings['on'] ) : '',
						'off'         => $show_state ? ( isset( $f['off'] ) && '' !== (string) $f['off'] ? (string) $f['off'] : $this->strings['off'] ) : '',
						'labelledby'  => $ctl['labelledby'],
						'describedby' => $ctl['describedby'],
						'disabled'    => $this->field_is_disabled( $id, $f ),
						'invalid'     => $ctl['invalid'],
					);
					if ( null !== $pair ) {
						$sw['value']     = $pair[0];
						$sw['off_value'] = $pair[1];
					}
					$switch = self::switch_html( $sw );
					// Track C / E06: instant module toggle via Wenpai_Admin_Action (admin-post).
					$instant = isset( $f['instant'] ) ? sanitize_key( (string) $f['instant'] ) : '';
					if ( '' !== $instant && class_exists( 'Wenpai_Admin_Action', false ) ) {
						$action_url = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
						$html       = '<form method="post" action="' . esc_url( $action_url ) . '" class="wenpai-instant" data-wenpai-instant>';
						$html      .= Wenpai_Admin_Action::fields_html( $instant );
						$html      .= $switch;
						$save_lbl   = isset( $this->strings['save_settings'] ) && '' !== (string) $this->strings['save_settings'] ? (string) $this->strings['save_settings'] : '保存设置';
						$html      .= '<noscript><button type="submit" class="btn btn-secondary">' . esc_html( $save_lbl ) . '</button></noscript>';
						return $html . '</form>';
					}
					return $switch;
				case 'select':
					$out    .= '<select id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '"' . $aria . $inv . '>';
					$groups  = isset( $f['groups'] ) && is_array( $f['groups'] ) ? $f['groups'] : array();
					$choices = self::resolve_choices( $f );
					$render  = function ( $k, $lab ) use ( $v ) {
						return '<option value="' . esc_attr( $k ) . '"' . selected( (string) $v, (string) $k, false ) . '>' . esc_html( self::choice_label( $lab ) ) . '</option>';
					};
					if ( empty( $groups ) ) {
						foreach ( $choices as $k => $lab ) {
							$out .= $render( $k, $lab );
						}
						return $out . '</select>';
					}
					$by_group = array();
					foreach ( $choices as $k => $lab ) {
						$g = is_array( $lab ) && isset( $lab['group'] ) ? (string) $lab['group'] : '';
						if ( '' !== $g && isset( $groups[ $g ] ) ) {
							$by_group[ $g ][ $k ] = $lab;
						} else {
							$out .= $render( $k, $lab );
						}
					}
					foreach ( $groups as $gid => $glabel ) {
						if ( empty( $by_group[ $gid ] ) ) {
							continue;
						}
						$out .= '<optgroup label="' . esc_attr( (string) $glabel ) . '">';
						foreach ( $by_group[ $gid ] as $k => $lab ) {
							$out .= $render( $k, $lab );
						}
						$out .= '</optgroup>';
					}
					return $out . '</select>';
				case 'radio':
					if ( 'seg' === $f['presentation'] ) {
						self::ensure_ui();
						$items = array();
						foreach ( self::resolve_choices( $f ) as $k => $lab ) {
							$items[] = array( (string) $k, self::choice_label( $lab ) );
						}
						$seg = Wenpai_Admin_UI::seg_radio_html(
							array(
								'name'  => $name,
								'value' => is_scalar( $v ) ? (string) $v : '',
								'items' => $items,
							)
						);
						return '' === $inv ? $seg : str_replace( '<input type="radio"', '<input type="radio"' . $inv, $seg );
					}
					$out .= '<div class="opts">';
					foreach ( self::resolve_choices( $f ) as $k => $lab ) {
						$on   = (string) $v === (string) $k;
						$out .= '<label><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $k ) . '"' . checked( $on, true, false ) . $inv . '> ' . esc_html( self::choice_label( $lab ) ) . '</label>';
					}
					return $out . '</div>';
				case 'multicheck':
					if ( '' !== (string) $f['presentation'] ) {
						return $this->checkgroup_html( $f, $name, $v, $inv );
					}
					$out .= '<div class="chk">';
					foreach ( self::resolve_choices( $f ) as $k => $lab ) {
						$on   = in_array( (string) $k, array_map( 'strval', (array) $v ), true );
						$out .= '<label><input type="checkbox" name="' . esc_attr( $name . '[]' ) . '" value="' . esc_attr( $k ) . '"' . checked( $on, true, false ) . $inv . '> ' . esc_html( self::choice_label( $lab ) ) . '</label>';
					}
					return $out . '</div>';
				case 'choice':
					return $this->choice_html( $f, $name, (string) $v, $inv );
				case 'multiselect':
					if ( '' !== (string) $f['presentation'] ) {
						return $this->checkgroup_html( $f, $name, $v, $inv );
					}
					$picked = array_map( 'strval', (array) $v );
					$out   .= '<div class="chk-grid">';
					$out   .= '<input type="hidden" name="' . esc_attr( $name . '[]' ) . '" value="">';
					foreach ( self::resolve_choices( $f ) as $k => $lab ) {
						$out .= '<label><input type="checkbox" name="' . esc_attr( $name . '[]' ) . '" value="' . esc_attr( $k ) . '"' . checked( in_array( (string) $k, $picked, true ), true, false ) . $inv . '> ' . esc_html( self::choice_label( $lab ) ) . '</label>';
					}
					return $out . '</div>';
				case 'matrix':
					return $this->matrix_html( $f, $fid, $name, is_array( $v ) ? $v : array(), $ctl );
				case 'number':
					return $this->addon_html(
						'<input type="number" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $v ) . '"' . self::placeholder_attr( $f ) . ( isset( $f['min'] ) ? ' min="' . esc_attr( $f['min'] ) . '"' : '' ) . ( isset( $f['max'] ) ? ' max="' . esc_attr( $f['max'] ) . '"' : '' ) . $aria . $inv . '>',
						$f
					);
				case 'textarea':
					return '<textarea id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" rows="4"' . self::placeholder_attr( $f ) . $aria . $inv . '>' . esc_textarea( $v ) . '</textarea>';
				case 'secret':
					$saved  = is_scalar( $v ) && '' !== (string) $v;
					$input  = '<input type="password" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value=""' . self::placeholder_attr( $f ) . ' autocomplete="new-password" spellcheck="false" data-wenpai-secret="' . esc_attr( $id ) . '" data-wenpai-multiline="' . esc_attr( $this->strings['secret_multiline'] ) . '"' . ( $saved ? ' data-wenpai-saved' : '' ) . $aria . $inv . '>';
					$reveal = '<button type="button" class="btn btn-ghost wenpai-field__reveal" data-wenpai-reveal aria-pressed="false" aria-controls="' . esc_attr( $fid ) . '" aria-label="' . esc_attr( $this->strings['secret_show'] ) . '" data-wenpai-reveal-show="' . esc_attr( $this->strings['secret_show'] ) . '" data-wenpai-reveal-hide="' . esc_attr( $this->strings['secret_hide'] ) . '">' . esc_html( $this->strings['secret_show'] ) . '</button>';
					return '<span class="wenpai-field__secret" data-wenpai-secret="1">' . $input . $reveal . '</span>';
				case 'email':
					return '<input type="email" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $v ) ? $v : '' ) . '"' . self::placeholder_attr( $f ) . ' autocomplete="email"' . $aria . $inv . '>';
				case 'url':
					return '<input type="url" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $v ) ? $v : '' ) . '"' . self::placeholder_attr( $f ) . ' autocomplete="url"' . $aria . $inv . '>';
				case 'date':
					return '<input type="date" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $v ) ? $v : '' ) . '"' . $aria . $inv . '>';
				case 'color':
					$hex = is_scalar( $v ) && '' !== (string) $v ? self::sanitize_hex_color( $v, '#000000' ) : '#000000';
					return '<span class="wenpai-color-row"><input type="color" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $hex ) . '"' . $aria . $inv . '><code data-wenpai-color-hex aria-hidden="true">' . esc_html( strtoupper( $hex ) ) . '</code></span>';
				case 'media':
					return $this->media_html( $f, $fid, $name, (int) $v, $aria, $inv );
				case 'group':
					return $this->group_html( $f );
				case 'repeater':
					return $this->repeater_html( $id, $f, $fid, $name, is_array( $v ) ? $v : array() );
				case 'entity':
					return $this->entity_html( $f, $fid, $name, $v, $aria, $inv );
				case 'file':
					return $this->file_html( $id, $f, $fid, $name, $v, $aria, $inv );
				case 'tags':
					return $this->tags_html( $f, $fid, $name, $v, $aria, $inv );
				case 'schedule':
					return $this->schedule_html( $f, $fid, $name, $v, $aria, $inv );
				case 'icon':
					return $this->icon_html( $f, $fid, $name, $v, $aria, $inv );
				case 'time':
				case 'datetime-local':
				case 'week':
					return '<input type="' . esc_attr( $f['type'] ) . '" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $v ) ? $v : '' ) . '"' . $aria . $inv . '>';
				case 'range':
					return $this->range_html( $f, $fid, $name, $v, $aria, $inv );
				default:
					return $this->addon_html(
						'<input type="text" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $v ) ? $v : '' ) . '"' . self::placeholder_attr( $f ) . ' autocomplete="off"' . $aria . $inv . '>',
						$f
					);
			}
		}

		/**
		 * Entity picker (kit 0.8): picked label + meta + clear, a search input,
		 * the hidden submitted id, and the dropdown list shell (kit JS fills it
		 * from wp_ajax_wenpai_entity_lookup).
		 *
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name.
		 * @param mixed  $v    Current value (entity id or '').
		 * @param string $aria Aria attributes.
		 * @param string $inv  aria-invalid attribute.
		 * @return string
		 */
		private function entity_html( array $f, $fid, $name, $v, $aria, $inv ) {
			self::ensure_ajax_endpoints();
			$kind                 = self::entity_kind( $f );
			$object               = 'post' === $kind
				? implode( ',', self::entity_post_types( $f ) )
				: ( 'term' === $kind ? self::entity_taxonomy( $f ) : '' );
			$id                   = absint( $v );
			list( $label, $meta ) = self::entity_label_meta( $f, $id );
			$ajax                 = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
			$nonce                = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wenpai_entity_lookup' ) : '';
			$out                  = '<span class="wenpai-entity" data-wenpai-entity data-kind="' . esc_attr( $kind ) . '" data-object="' . esc_attr( $object ) . '"'
				. ' data-ajax="' . esc_attr( $ajax ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-wenpai-entity-nonce="' . esc_attr( $nonce ) . '"'
				. ' data-empty="' . esc_attr( $this->strings['entity_empty'] ) . '">';
			$out                 .= '<span class="wenpai-entity__picked"' . ( $id > 0 ? '' : ' hidden' ) . '>'
				. '<span class="wenpai-entity__picked-label">' . esc_html( $label ) . '</span>'
				. ( '' !== $meta ? '<span class="wenpai-entity__meta">' . esc_html( $meta ) . '</span>' : '' )
				. '<button type="button" class="wenpai-entity__clear">' . esc_html( $this->strings['entity_clear'] ) . '</button></span>';
			$out                 .= '<input class="wenpai-entity__input" type="search" id="' . esc_attr( $fid ) . '" placeholder="' . esc_attr( $this->strings['entity_search'] ) . '" autocomplete="off"' . $aria . $inv . '>';
			$out                 .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $id > 0 ? $id : '' ) . '">';
			$out                 .= '<span class="wenpai-entity__out" hidden><ul class="wenpai-entity__list"></ul></span>';
			return $out . '</span>';
		}

		/**
		 * File field (kit 0.8): drop zone + file input, saved items with hidden
		 * inputs, and the ajax upload endpoint wiring.
		 *
		 * @param string $id   Field id (registry key suffix).
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name.
		 * @param mixed  $v    Current value (list of items).
		 * @param string $aria Aria attributes.
		 * @param string $inv  aria-invalid attribute.
		 * @return string
		 */
		private function file_html( $id, array $f, $fid, $name, $v, $aria, $inv ) {
			self::ensure_ajax_endpoints();
			// Mime whitelist for wp_ajax_wenpai_file_upload, keyed option__field.
			self::$file_fields[ $this->option . '__' . $id ] = isset( $f['mime'] ) ? $f['mime'] : array();
			$items = is_array( $v ) ? array_values( $v ) : array();
			$multi = ! empty( $f['multiple'] );
			$ajax  = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
			$nonce = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( 'wenpai_file_upload' ) : '';
			$label = isset( $f['button_label'] ) && '' !== (string) $f['button_label'] ? (string) $f['button_label'] : $this->strings['file_choose'];
			$out   = '<span class="wenpai-file" data-wenpai-file data-name="' . esc_attr( $name ) . '" data-multiple="' . ( $multi ? '1' : '0' ) . '"'
				. ' data-field-key="' . esc_attr( $this->option . '__' . $id ) . '"'
				. ' data-ajax="' . esc_attr( $ajax ) . '" data-nonce="' . esc_attr( $nonce ) . '"'
				. ' data-remove="' . esc_attr( $this->strings['file_remove'] ) . '"'
				. ' data-uploading="' . esc_attr( $this->strings['file_uploading'] ) . '" data-failed="' . esc_attr( $this->strings['file_failed'] ) . '">';
			$out  .= '<span class="wenpai-file__drop" role="button" tabindex="0" aria-label="' . esc_attr( $label ) . '">';
			if ( class_exists( 'Wenpai_Admin_Icons', false ) ) {
				$out .= Wenpai_Admin_Icons::svg( 'upload' );
			}
			$out .= '<span>' . esc_html( $this->strings['file_drop'] ) . '</span>';
			$out .= '<input type="file" class="wenpai-file__input" id="' . esc_attr( $fid ) . '" hidden' . ( $multi ? ' multiple' : '' ) . $aria . $inv . '>';
			$out .= '</span>';
			$out .= '<span class="wenpai-file__list">';
			foreach ( $items as $i => $item ) {
				$out .= $this->file_item_html( $name, $i, is_array( $item ) ? $item : array() );
			}
			return $out . '</span></span>';
		}

		/**
		 * One saved file item: name, size, remove button, hidden inputs.
		 *
		 * @param string $name  Field name (without item keys).
		 * @param int    $i     Item index.
		 * @param array  $item  Sanitized item.
		 * @return string
		 */
		private function file_item_html( $name, $i, array $item ) {
			$out  = '<span class="wenpai-file__item">';
			$out .= '<span class="wenpai-file__name">' . esc_html( isset( $item['name'] ) ? (string) $item['name'] : '' ) . '</span>';
			$out .= '<span class="wenpai-file__size">' . esc_html( self::file_size( isset( $item['size'] ) ? $item['size'] : 0 ) ) . '</span>';
			$out .= '<button type="button" class="wenpai-file__remove">' . esc_html( $this->strings['file_remove'] ) . '</button>';
			foreach ( array( 'id', 'url', 'name', 'size', 'type' ) as $k ) {
				$val  = isset( $item[ $k ] ) ? $item[ $k ] : '';
				$out .= '<input type="hidden" name="' . esc_attr( $name . '[' . $i . '][' . $k . ']' ) . '" value="' . esc_attr( $val ) . '">';
			}
			return $out . '</span>';
		}

		/**
		 * Human file size for the item meta line.
		 *
		 * @param mixed $bytes Byte count.
		 * @return string
		 */
		private static function file_size( $bytes ) {
			$bytes = max( 0, (float) $bytes );
			if ( $bytes >= 1048576 ) {
				return round( $bytes / 1048576, 1 ) . ' MB';
			}
			if ( $bytes >= 1024 ) {
				return round( $bytes / 1024, 1 ) . ' KB';
			}
			return (string) (int) $bytes . ' B';
		}

		/**
		 * Tags input (kit 0.8): chips with remove buttons, one hidden input per
		 * tag (plus the empty sentinel when there are none), and the text input.
		 *
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name (without []).
		 * @param mixed  $v    Current value (list of strings).
		 * @param string $aria Aria attributes.
		 * @param string $inv  aria-invalid attribute.
		 * @return string
		 */
		private function tags_html( array $f, $fid, $name, $v, $aria, $inv ) {
			$tags = array();
			foreach ( (array) $v as $t ) {
				if ( is_scalar( $t ) && '' !== trim( (string) $t ) ) {
					$tags[] = sanitize_text_field( (string) $t );
				}
			}
			$out = '<span class="wenpai-tags" data-wenpai-tags><span class="wenpai-tags__chips">';
			foreach ( $tags as $t ) {
				$out .= '<span class="wenpai-tags__chip"><span class="wenpai-tags__chip-text">' . esc_html( $t ) . '</span>'
					. '<button type="button" class="wenpai-tags__chip-x" aria-label="' . esc_attr( $this->strings['file_remove'] ) . '">×</button></span>';
			}
			$out .= '</span>';
			if ( array() === $tags ) {
				$out .= '<input type="hidden" name="' . esc_attr( $name . '[]' ) . '" value="">';
			}
			foreach ( $tags as $t ) {
				$out .= '<input type="hidden" name="' . esc_attr( $name . '[]' ) . '" value="' . esc_attr( $t ) . '">';
			}
			$out .= '<input class="wenpai-tags__input" type="text" id="' . esc_attr( $fid ) . '" placeholder="' . esc_attr( $this->strings['tags_placeholder'] ) . '" autocomplete="off"' . $aria . $inv . '>';
			return $out . '</span>';
		}

		/**
		 * Schedule picker (kit 0.8): a select of wp_get_schedules() plus an
		 * optional next-run line when 'hook' and 'show_next' are set.
		 *
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name.
		 * @param mixed  $v    Current value (schedule slug).
		 * @param string $aria Aria attributes.
		 * @param string $inv  aria-invalid attribute.
		 * @return string
		 */
		private function schedule_html( array $f, $fid, $name, $v, $aria, $inv ) {
			$schedules = function_exists( 'wp_get_schedules' ) ? (array) wp_get_schedules() : array();
			$out       = '<select id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '"' . $aria . $inv . '>';
			foreach ( $schedules as $key => $s ) {
				$label = is_array( $s ) && isset( $s['display'] ) ? (string) $s['display'] : ( is_scalar( $s ) ? (string) $s : (string) $key );
				$out  .= '<option value="' . esc_attr( $key ) . '"' . selected( (string) $v, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
			}
			$out .= '</select>';
			if ( ! empty( $f['show_next'] ) && isset( $f['hook'] ) && '' !== (string) $f['hook'] ) {
				$next = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( (string) $f['hook'] ) : false;
				if ( $next ) {
					$when = function_exists( 'human_time_diff' ) ? human_time_diff( (int) $next, time() ) : '';
					if ( '' === (string) $when && function_exists( 'date_i18n' ) ) {
						$df   = function_exists( 'get_option' ) ? get_option( 'date_format' ) : false;
						$tf   = function_exists( 'get_option' ) ? get_option( 'time_format' ) : false;
						$when = date_i18n( ( $df ? (string) $df : 'Y-m-d' ) . ' ' . ( $tf ? (string) $tf : 'H:i' ), (int) $next );
					}
					$text = sprintf( $this->strings['schedule_next'], (string) $when );
				} else {
					$text = $this->strings['schedule_none'];
				}
				$out .= '<p class="wenpai-schedule__next">' . esc_html( $text ) . '</p>';
			}
			return $out;
		}

		/**
		 * Icon picker (kit 0.8): text input + preview + picker grid of every
		 * icon from Wenpai_Admin_Icons::names() (empty grid until names() lands).
		 *
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name.
		 * @param mixed  $v    Current value (icon name or '').
		 * @param string $aria Aria attributes.
		 * @param string $inv  aria-invalid attribute.
		 * @return string
		 */
		private function icon_html( array $f, $fid, $name, $v, $aria, $inv ) {
			$has_icons = class_exists( 'Wenpai_Admin_Icons', false );
			$names     = array();
			if ( $has_icons && method_exists( 'Wenpai_Admin_Icons', 'names' ) ) {
				$names = array_map( 'strval', (array) Wenpai_Admin_Icons::names() );
				sort( $names );
			}
			$cur = is_scalar( $v ) ? trim( (string) $v ) : '';
			$svg = '';
			if ( $has_icons && '' !== $cur && ( ! method_exists( 'Wenpai_Admin_Icons', 'has' ) || Wenpai_Admin_Icons::has( $cur ) ) ) {
				$svg = Wenpai_Admin_Icons::svg( $cur );
			}
			$out  = '<span class="wenpai-icon" data-wenpai-icon>';
			$out .= '<input type="text" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $cur ) . '" autocomplete="off" spellcheck="false"' . $aria . $inv . '>';
			$out .= '<span class="wenpai-icon__preview' . ( '' === $svg ? ' is-empty' : '' ) . '" aria-hidden="true">' . $svg . '</span>';
			$out .= '<button type="button" class="btn btn-ghost wenpai-icon__pick">选择图标</button>';
			$out .= '<span class="wenpai-icon__picker" hidden>'
				. '<input type="search" class="wenpai-icon__filter" placeholder="' . esc_attr( $this->strings['entity_search'] ) . '" aria-label="' . esc_attr( $this->strings['entity_search'] ) . '">'
				. '<span class="wenpai-icon__grid">';
			foreach ( $names as $n ) {
				$opt_svg = $has_icons ? Wenpai_Admin_Icons::svg( $n ) : '';
				$out    .= '<button type="button" class="wenpai-icon__opt" data-name="' . esc_attr( $n ) . '" title="' . esc_attr( $n ) . '">' . $opt_svg . '<span>' . esc_html( $n ) . '</span></button>';
			}
			return $out . '</span></span></span>';
		}

		/**
		 * Range slider (kit 0.8): input + live output with optional unit.
		 *
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name.
		 * @param mixed  $v    Current value.
		 * @param string $aria Aria attributes.
		 * @param string $inv  aria-invalid attribute.
		 * @return string
		 */
		private function range_html( array $f, $fid, $name, $v, $aria, $inv ) {
			$min  = isset( $f['min'] ) && is_numeric( $f['min'] ) ? (float) $f['min'] : 0;
			$max  = isset( $f['max'] ) && is_numeric( $f['max'] ) ? (float) $f['max'] : 100;
			$step = isset( $f['step'] ) && is_numeric( $f['step'] ) && (float) $f['step'] > 0 ? (float) $f['step'] : 1;
			$unit = isset( $f['unit'] ) ? (string) $f['unit'] : '';
			$val  = ( null === $v || '' === $v || ! is_scalar( $v ) )
				? ( is_numeric( $f['default'] ) ? (float) $f['default'] : $min )
				: ( is_numeric( $v ) ? (float) $v : $min );
			$val  = max( $min, min( $max, $val ) );
			$disp = (string) $val;
			$out  = '<span class="wenpai-range" data-wenpai-range data-unit="' . esc_attr( $unit ) . '">';
			$out .= '<input type="range" id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $disp ) . '"'
				. ' min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" step="' . esc_attr( $step ) . '"' . $aria . $inv . '>';
			$out .= '<output class="wenpai-range__out">' . esc_html( $disp . $unit ) . '</output>';
			return $out . '</span>';
		}
	}
}
