<?php
/**
 * Choice, status, matrix, repeater, addon, and switch control renderers.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Widgets', false ) ) {
	/**
	 * Choice, status, matrix, repeater, addon, and switch control renderers.
	 */
	trait Wenpai_Admin_Settings_Widgets {

		/**
		 * Wrap a control in Field addon affixes (Track E / E18).
		 *
		 * Ban InputGroup. Prefix/suffix hang on Field, not a third family.
		 *
		 * @param string $inner Control HTML.
		 * @param array  $f     Field schema.
		 * @return string
		 */
		private function addon_html( $inner, array $f ) {
			$pre = isset( $f['prefix'] ) ? (string) $f['prefix'] : '';
			$suf = isset( $f['suffix'] ) ? (string) $f['suffix'] : '';
			if ( '' === $pre && '' === $suf ) {
				return $inner;
			}
			$html = '<span class="field-addon">';
			if ( '' !== $pre ) {
				$html .= '<span class="field-addon-affix">' . esc_html( $pre ) . '</span>';
			}
			$html .= $inner;
			if ( '' !== $suf ) {
				$html .= '<span class="field-addon-affix">' . esc_html( $suf ) . '</span>';
			}
			return $html . '</span>';
		}

		/**
		 * Choice cards. A choice may be a label, or array( label, desc, icon
		 * (Wenpai_Admin_Icons name, or dashicons-{name}), dashicon ({name}),
		 * icon_html (SVG, filtered with wp_kses to an SVG allowlist), hint,
		 * disabled, locked ).
		 *
		 * @param array  $f    Field schema.
		 * @param string $name Input name.
		 * @param string $v    Current value.
		 * @param string $inv  aria-invalid attribute or ''.
		 * @return string
		 */
		private function choice_html( array $f, $name, $v, $inv ) {
			$choices = self::resolve_choices( $f );
			$n       = count( $choices );
			// Even counts (2, 4, ...) are two columns, so four cards are 2x2 instead of 3+1 (design wpslug-89-R2).
			$out = '<div class="choice-cards' . ( $n > 0 && 0 === $n % 2 ? ' cols-2' : '' ) . '">';
			foreach ( $choices as $k => $c ) {
				$c    = is_array( $c ) ? $c : array( 'label' => (string) $c );
				$on   = $v === (string) $k;
				$dis  = ! empty( $c['disabled'] );
				$icon = '';
				$dash = ! empty( $c['dashicon'] ) ? (string) $c['dashicon'] : ( ! empty( $c['icon'] ) && 0 === strpos( (string) $c['icon'], 'dashicons-' ) ? substr( (string) $c['icon'], 10 ) : '' );
				if ( ! empty( $c['icon_html'] ) ) {
					$icon = self::kses( (string) $c['icon_html'], 'svg' );
				} elseif ( '' !== $dash ) {
					$icon = '<span class="dashicons dashicons-' . esc_attr( sanitize_html_class( $dash ) ) . '"></span>';
				} elseif ( ! empty( $c['icon'] ) && class_exists( 'Wenpai_Admin_Icons', false ) ) {
					$icon = Wenpai_Admin_Icons::svg( (string) $c['icon'] );
				}
				$cls  = 'choice' . ( $on ? ' is-on' : '' ) . ( $dis ? ' is-soon' : '' ) . ( ! empty( $c['locked'] ) ? ' is-locked' : '' );
				$out .= '<label class="' . esc_attr( $cls ) . '">';
				$out .= '<input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $k ) . '"' . checked( $on, true, false ) . disabled( $dis, true, false ) . $inv . '>';
				$out .= '' !== $icon ? '<span class="choice-ico" aria-hidden="true">' . $icon . '</span>' : '';
				$hint = isset( $c['hint'] ) && '' !== (string) $c['hint'] ? ' <span class="hint">' . esc_html( (string) $c['hint'] ) . '</span>' : '';
				$out .= '<span><span class="t">' . esc_html( self::choice_label( $c ) ) . $hint . '</span>';
				$out .= isset( $c['desc'] ) && '' !== (string) $c['desc'] ? '<span class="d">' . esc_html( (string) $c['desc'] ) . '</span>' : '';
				$out .= '</span></label>';
			}
			return $out . '</div>';
		}

		/**
		 * Read-only status block. Not submitted, not stored.
		 *
		 * 'status' => array|Closure returning array( level (ok|warn|bad|''), text,
		 * desc (string or list), link (array( url, label )) ). Or 'render' =>
		 * callable returning HTML; it is filtered with wp_kses (post tags + SVG),
		 * but should still be built by the plugin, not from user input.
		 *
		 * @param array  $f   Field schema.
		 * @param string $fid Field control id; the pill gets {fid}-pill.
		 * @return string
		 */
		private function status_html( array $f, $fid ) {
			if ( is_callable( $f['render'] ) ) {
				return '<div class="wenpai-field__status" data-wenpai-status>' . self::kses( (string) call_user_func( $f['render'], $f, $this ), 'post' ) . '</div>';
			}
			$st    = $f['status'] instanceof Closure ? call_user_func( $f['status'], $f, $this ) : $f['status'];
			$st    = is_array( $st ) ? $st : array();
			$level = isset( $st['level'] ) && in_array( $st['level'], array( 'ok', 'warn', 'bad', 'mute' ), true ) ? $st['level'] : 'mute';
			$out   = '<div class="wenpai-field__status" data-wenpai-status="' . esc_attr( $level ) . '">';
			if ( ! empty( $st['text'] ) ) {
				$out .= '<span class="pill ' . esc_attr( $level ) . '" id="' . esc_attr( $fid . '-pill' ) . '">' . esc_html( (string) $st['text'] ) . '</span>';
			}
			$link = '';
			if ( isset( $st['link']['url'], $st['link']['label'] ) ) {
				$target = isset( $st['link']['target'] ) ? trim( (string) $st['link']['target'] ) : '';
				// Keywords (_blank, _self, ...) compare and print lowercase; frame names keep their case.
				if ( in_array( strtolower( $target ), array( '_blank', '_self', '_parent', '_top' ), true ) ) {
					$target = strtolower( $target );
				}
				$blank = '_blank' === $target;
				$rel   = self::link_rel( isset( $st['link']['rel'] ) ? $st['link']['rel'] : null, $blank );
				$link  = ' <a href="' . esc_url( (string) $st['link']['url'] ) . '"'
					. ( '' !== $target ? ' target="' . esc_attr( $target ) . '"' : '' )
					. ( '' !== $rel ? ' rel="' . esc_attr( $rel ) . '"' : '' ) . '>'
					. esc_html( (string) $st['link']['label'] )
					. ( $blank ? '<span class="screen-reader-text">' . esc_html( $this->strings['new_tab'] ) . '</span>' : '' )
					. '</a>';
			}
			$lines = isset( $st['desc'] ) ? array_values( (array) $st['desc'] ) : array();
			$notes = '';
			foreach ( $lines as $i => $line ) {
				$notes .= '<p class="wenpai-field__note">' . esc_html( (string) $line ) . ( count( $lines ) - 1 === $i ? $link : '' ) . '</p>';
			}
			if ( empty( $lines ) && '' !== $link ) {
				$notes .= '<p class="wenpai-field__note">' . ltrim( $link ) . '</p>';
			}
			// P-7: a referral (Capability::status() with dismiss) gets 「不再提示」. It is a link
			// to admin-post (nonce) so it works without JS inside the settings form; kit JS
			// posts it in the background, removes the referral and moves focus on.
			if ( isset( $st['dismiss']['url'], $st['dismiss']['slot'] ) && '' !== (string) $st['dismiss']['url'] ) {
				$d     = $st['dismiss'];
				$label = isset( $d['label'] ) && '' !== (string) $d['label'] ? (string) $d['label'] : (string) $this->strings['dismiss'];
				// The accessible name says what goes (WCAG 2.4.4): 「不再提示：文派心思的推荐」, so two referrals on a page differ.
				$ctx   = isset( $d['context'] ) && '' !== (string) $d['context'] ? (string) $d['context'] : ( isset( $f['label'] ) ? (string) $f['label'] : '' );
				$sr    = '' !== $ctx && '' !== (string) $this->strings['dismiss_context'] ? '<span class="screen-reader-text">' . esc_html( sprintf( (string) $this->strings['dismiss_context'], $ctx ) ) . '</span>' : '';
				$notes = '<div class="wenpai-referral" data-wenpai-referral="' . esc_attr( (string) $d['slot'] ) . '">' . $notes
					. '<p class="wenpai-field__note wenpai-referral__dismiss"><a class="btn btn-ghost" href="' . esc_url( (string) $d['url'] ) . '" data-wenpai-dismiss data-wenpai-dismissed="' . esc_attr( (string) $this->strings['dismissed'] ) . '">' . esc_html( $label ) . $sr . '</a></p></div>';
			}
			return $out . $notes . '</div>';
		}

		/**
		 * The rel attribute of a status link. Each token keeps only [a-z-]; duplicates go. With
		 * target=_blank, noopener is always there; no rel given means
		 * 「noopener noreferrer」.
		 *
		 * @param mixed $rel   Caller rel (string or list) or null.
		 * @param bool  $blank Whether the link opens a new tab.
		 * @return string
		 */
		private static function link_rel( $rel, $blank ) {
			if ( null === $rel ) {
				return $blank ? 'noopener noreferrer' : '';
			}
			$words = array();
			foreach ( preg_split( '/\s+/', strtolower( implode( ' ', array_map( 'strval', (array) $rel ) ) ) ) as $w ) {
				$w = (string) preg_replace( '/[^a-z-]/', '', $w );
				if ( '' !== $w && ! in_array( $w, $words, true ) ) {
					$words[] = $w;
				}
			}
			if ( $blank && ! in_array( 'noopener', $words, true ) ) {
				$words[] = 'noopener';
			}
			return implode( ' ', $words );
		}

		/**
		 * Matrix table: one select per row.
		 *
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name.
		 * @param array  $v    Current map.
		 * @param array  $ctl  Control args; 'invalid_rows' gets aria-invalid, only those rows.
		 * @return string
		 */
		private function matrix_html( array $f, $fid, $name, array $v, array $ctl ) {
			$choices = self::resolve_choices( $f );
			if ( null !== $f['unset_value'] ) {
				// The "follow global" option always comes first.
				$uv    = (string) $f['unset_value'];
				$label = isset( $choices[ $uv ] ) && '' !== self::choice_label( $choices[ $uv ] ) ? $choices[ $uv ] : $this->strings['follow_global'];
				unset( $choices[ $uv ] );
				$choices = array( $uv => $label ) + $choices;
			}
			$fall    = null !== $f['unset_value'] ? (string) $f['unset_value'] : (string) key( $choices );
			$badrows = array_map( 'strval', $ctl['invalid_rows'] );
			$col     = $fid . '-col';
			$out     = '<table class="tbl wenpai-matrix"><thead><tr>';
			$out    .= '<th scope="col">' . esc_html( $f['row_label'] ) . '</th>';
			$out    .= '<th scope="col" id="' . esc_attr( $col ) . '">' . esc_html( $f['col_label'] ) . '</th>';
			$out    .= '</tr></thead><tbody>';
			foreach ( self::resolve( $f['rows'], $f ) as $row => $r ) {
				$rid  = $fid . '-r-' . sanitize_key( (string) $row );
				$cur  = isset( $v[ $row ] ) && array_key_exists( (string) $v[ $row ], $choices ) ? (string) $v[ $row ] : $fall;
				$desc = is_array( $r ) && isset( $r['desc'] ) ? (string) $r['desc'] : '';
				$bad  = in_array( (string) $row, $badrows, true );
				$inv  = $bad ? ' aria-invalid="true"' . ( '' !== $ctl['error_id'] ? ' aria-describedby="' . esc_attr( $ctl['error_id'] ) . '"' : '' ) : '';
				$out .= '<tr' . ( $bad ? ' class="is-invalid"' : '' ) . '><th scope="row" id="' . esc_attr( $rid ) . '"><span class="t">' . esc_html( self::choice_label( $r ) ) . '</span>' . ( '' !== $desc ? '<span class="d">' . esc_html( $desc ) . '</span>' : '' ) . '</th>';
				$out .= '<td data-label="' . esc_attr( $f['col_label'] ) . '"><select name="' . esc_attr( $name . '[' . $row . ']' ) . '" aria-labelledby="' . esc_attr( $rid . ' ' . $col ) . '"' . $inv . '>';
				foreach ( $choices as $k => $lab ) {
					$out .= '<option value="' . esc_attr( $k ) . '"' . selected( $cur, (string) $k, false ) . '>' . esc_html( self::choice_label( $lab ) ) . '</option>';
				}
				$out .= '</select></td></tr>';
			}
			return $out . '</tbody></table>';
		}

		/**
		 * Repeater control (Track D / E08): existing rows + one empty row;
		 * each row fieldset + legend「第 N 项」; delete「删除第 N 项」.
		 * presentation=card wraps the row body with existing .card classes
		 * (Card composition — never EndpointCard / ModuleCard / StrategyCard).
		 *
		 * @param string $id   Field id.
		 * @param array  $f    Schema.
		 * @param string $fid  Control id prefix.
		 * @param string $name Base input name.
		 * @param array  $v    Current rows.
		 * @return string
		 */
		private function repeater_html( $id, array $f, $fid, $name, array $v ) {
			$fields  = isset( $f['fields'] ) && is_array( $f['fields'] ) ? $f['fields'] : array();
			$max     = isset( $f['max_rows'] ) ? max( 1, (int) $f['max_rows'] ) : 20;
			$card    = isset( $f['presentation'] ) && 'card' === $f['presentation'];
			$rows    = array_values( $v );
			$n_saved = count( $rows );
			if ( $n_saved < $max ) {
				$rows[] = array(); // Trailing empty row for no-JS add-one-on-save.
			}
			$cls   = 'wenpai-repeater' . ( $card ? ' wenpai-repeater--cards' : '' );
			$html  = '<div class="' . esc_attr( $cls ) . '" data-wenpai-repeater data-wenpai-repeater-max="' . esc_attr( (string) $max ) . '" data-wenpai-repeater-name="' . esc_attr( $name ) . '" id="' . esc_attr( $fid ) . '-repeater">';
			$html .= '<div class="wenpai-repeater__rows" data-wenpai-repeater-rows>';
			foreach ( $rows as $i => $row ) {
				$html .= $this->repeater_row_html( $id, $f, $fid, $name, $fields, $i, is_array( $row ) ? $row : array(), $card );
			}
			$html     .= '</div>';
			$tpl_index = '__i__';
			$html     .= '<template data-wenpai-repeater-template>';
			$html     .= $this->repeater_row_html( $id, $f, $fid, $name, $fields, $tpl_index, array(), $card );
			$html     .= '</template>';
			$can_add   = $n_saved < $max;
			$html     .= '<p class="wenpai-repeater__toolbar">';
			$html     .= '<button type="button" class="btn btn-secondary" data-wenpai-repeater-add' . ( $can_add ? '' : ' disabled' ) . '>' . esc_html( $this->strings['repeater_add'] ) . '</button>';
			$html     .= '</p>';
			return $html . '</div>';
		}

		/**
		 * One repeater row.
		 *
		 * @param string     $id       Field id.
		 * @param array      $f        Parent schema.
		 * @param string     $fid      Prefix.
		 * @param string     $name     Base name.
		 * @param array      $fields   Nested schemas.
		 * @param int|string $index    Row index or template token.
		 * @param array      $row      Values.
		 * @param bool       $card     Card presentation.
		 * @return string
		 */
		private function repeater_row_html( $id, array $f, $fid, $name, array $fields, $index, array $row, $card ) {
			$n        = is_int( $index ) ? $index + 1 : 0;
			$legend   = is_int( $index )
				? sprintf( $this->strings['repeater_item'], $n )
				: $this->strings['repeater_item'];
			$del_lab  = is_int( $index )
				? sprintf( $this->strings['repeater_delete'], $n )
				: $this->strings['repeater_delete'];
			$row_id   = $fid . '-r-' . $index;
			$fs_class = 'wenpai-repeater__row' . ( $card ? ' card tight' : '' );
			$html     = '<fieldset class="' . esc_attr( $fs_class ) . '" data-wenpai-repeater-row data-wenpai-repeater-index="' . esc_attr( (string) $index ) . '" id="' . esc_attr( $row_id ) . '">';
			$html    .= '<legend class="wenpai-repeater__legend">' . esc_html( is_int( $index ) ? $legend : sprintf( $this->strings['repeater_item'], 0 ) ) . '</legend>';
			if ( $card ) {
				$html .= '<div class="card-head"><div><span class="card-title">' . esc_html( is_int( $index ) ? $legend : sprintf( $this->strings['repeater_item'], 0 ) ) . '</span></div></div>';
			}
			$html .= '<div class="wenpai-repeater__fields">';
			foreach ( $fields as $sfid => $sf ) {
				$val   = array_key_exists( $sfid, $row ) ? $row[ $sfid ] : $sf['default'];
				$cname = $name . '[' . $index . '][' . $sfid . ']';
				$cid   = $fid . '-' . $index . '-' . $sfid;
				$label = isset( $sf['label'] ) ? (string) $sf['label'] : $sfid;
				$html .= '<div class="wenpai-repeater__field wenpai-field wenpai-field--' . esc_attr( $sf['type'] ) . '">';
				$html .= '<label class="wenpai-field__label" for="' . esc_attr( $cid ) . '">' . esc_html( $label ) . '</label>';
				$html .= $this->repeater_subcontrol_html( $sf, $cid, $cname, $val );
				if ( ! empty( $sf['desc'] ) ) {
					$html .= '<p class="wenpai-field__desc">' . esc_html( (string) $sf['desc'] ) . '</p>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';
			$html .= '<div class="wenpai-repeater__row-actions">';
			$html .= '<button type="button" class="btn btn-ghost" data-wenpai-repeater-up aria-label="' . esc_attr( $this->strings['repeater_move_up'] ) . '">' . esc_html( $this->strings['repeater_move_up'] ) . '</button>';
			$html .= '<button type="button" class="btn btn-ghost" data-wenpai-repeater-down aria-label="' . esc_attr( $this->strings['repeater_move_down'] ) . '">' . esc_html( $this->strings['repeater_move_down'] ) . '</button>';
			$html .= '<button type="button" class="btn btn-ghost" data-wenpai-repeater-remove>' . esc_html( is_int( $index ) ? $del_lab : sprintf( $this->strings['repeater_delete'], 0 ) ) . '</button>';
			$html .= '</div>';
			return $html . '</fieldset>';
		}

		/**
		 * Nested control inside a repeater row (lean type set).
		 *
		 * @param array  $sf   Subfield schema.
		 * @param string $cid  Input id.
		 * @param string $name Input name.
		 * @param mixed  $val  Value.
		 * @return string
		 */
		private function repeater_subcontrol_html( array $sf, $cid, $name, $val ) {
			switch ( $sf['type'] ) {
				case 'toggle':
					$html  = '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
					$html .= '<input type="checkbox" role="switch" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( ! empty( $val ), true, false ) . '>';
					return $html;
				case 'number':
					return $this->addon_html(
						'<input type="number" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : 0 ) . '"' . self::placeholder_attr( $sf )
						. ( isset( $sf['min'] ) && null !== $sf['min'] ? ' min="' . esc_attr( $sf['min'] ) . '"' : '' )
						. ( isset( $sf['max'] ) && null !== $sf['max'] ? ' max="' . esc_attr( $sf['max'] ) . '"' : '' ) . '>',
						$sf
					);
				case 'textarea':
					return '<textarea id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" rows="3"' . self::placeholder_attr( $sf ) . '>' . esc_textarea( is_scalar( $val ) ? (string) $val : '' ) . '</textarea>';
				case 'email':
					return '<input type="email" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : '' ) . '"' . self::placeholder_attr( $sf ) . ' autocomplete="email">';
				case 'url':
					return '<input type="url" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : '' ) . '"' . self::placeholder_attr( $sf ) . ' autocomplete="url">';
				case 'select':
					$html = '<select id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '">';
					foreach ( self::resolve( $sf['choices'], $sf ) as $k => $lab ) {
						$html .= '<option value="' . esc_attr( $k ) . '"' . selected( (string) $val, (string) $k, false ) . '>' . esc_html( self::choice_label( $lab ) ) . '</option>';
					}
					return $html . '</select>';
				case 'media':
					return $this->media_html( $sf, $cid, $name, is_scalar( $val ) ? (int) $val : 0, '', '' );
				case 'secret':
					$saved = is_scalar( $val ) && '' !== (string) $val;
					return '<input type="password" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value=""' . self::placeholder_attr( $sf ) . ' autocomplete="new-password" spellcheck="false"' . ( $saved ? ' data-wenpai-saved' : '' ) . '>';
				default:
					return '<input type="text" id="' . esc_attr( $cid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( is_scalar( $val ) ? $val : '' ) . '"' . self::placeholder_attr( $sf ) . ' autocomplete="off">';
			}
		}

		/**
		 * ` placeholder="…"` for a text-like control, or '' when the field sets none.
		 *
		 * @param array $f Field or repeater subfield schema; 'placeholder' is plain text.
		 * @return string
		 */
		private static function placeholder_attr( array $f ) {
			if ( ! isset( $f['placeholder'] ) || ! is_scalar( $f['placeholder'] ) || '' === (string) $f['placeholder'] ) {
				return '';
			}
			return ' placeholder="' . esc_attr( (string) $f['placeholder'] ) . '"';
		}

		/**
		 * A toggle's stored values when the field maps on/off to strings.
		 *
		 * @param array $f Field schema; 'values' => array( on, off ).
		 * @return array{0:string,1:string}|null Null keeps the boolean toggle.
		 */
		private static function toggle_values( array $f ) {
			if ( ! isset( $f['values'] ) || ! is_array( $f['values'] ) || 2 !== count( $f['values'] ) ) {
				return null;
			}
			$pair = array_values( $f['values'] );
			if ( ! is_scalar( $pair[0] ) || ! is_scalar( $pair[1] ) || (string) $pair[0] === (string) $pair[1] ) {
				return null;
			}
			return array( (string) $pair[0], (string) $pair[1] );
		}

		/**
		 * Return the label of a choice or row given as a string or array('label' => ...).
		 *
		 * @param mixed $c Choice.
		 * @return string
		 */
		private static function choice_label( $c ) {
			if ( is_array( $c ) ) {
				return isset( $c['label'] ) ? (string) $c['label'] : '';
			}
			return (string) $c;
		}

		/**
		 * The one kit switch: a native checkbox with role="switch", styled as a
		 * track. Works without JS. A hidden "0" input makes "off" submit.
		 *
		 * @param array $a {
		 *     Switch arguments.
		 *
		 *     @type string $id          Control id. Required.
		 *     @type string $name        Input name. Omit for a display-only switch.
		 *     @type bool   $checked     Current state.
		 *     @type string $on          State text when on (translated).
		 *     @type string $off         State text when off (translated).
		 *     @type bool   $disabled    Disabled.
		 *     @type string $labelledby  Id of the visible label, when not using <label for>.
		 *     @type string $describedby Space-separated ids.
		 *     @type bool   $invalid     Adds aria-invalid.
		 *     @type string $value       Submitted when on. Default "1".
		 *     @type string $off_value   Submitted when off (hidden input). Default "0".
		 * }
		 * @return string
		 */
		public static function switch_html( array $a ) {
			$a    = wp_parse_args(
				$a,
				array(
					'id'          => '',
					'name'        => '',
					'checked'     => false,
					'on'          => '',
					'off'         => '',
					'disabled'    => false,
					'labelledby'  => '',
					'describedby' => '',
					'invalid'     => false,
					'value'       => '1',
					'off_value'   => '0',
				)
			);
			$attr = ' id="' . esc_attr( $a['id'] ) . '"';
			if ( '' !== $a['name'] ) {
				$attr .= ' name="' . esc_attr( $a['name'] ) . '" value="' . esc_attr( (string) $a['value'] ) . '"';
			}
			if ( '' !== $a['labelledby'] ) {
				$attr .= ' aria-labelledby="' . esc_attr( $a['labelledby'] ) . '"';
			}
			if ( '' !== $a['describedby'] ) {
				$attr .= ' aria-describedby="' . esc_attr( $a['describedby'] ) . '"';
			}
			if ( $a['invalid'] ) {
				$attr .= ' aria-invalid="true"';
			}
			$out = '<span class="wenpai-switch">';
			if ( '' !== $a['name'] ) {
				$out .= '<input type="hidden" name="' . esc_attr( $a['name'] ) . '" value="' . esc_attr( (string) $a['off_value'] ) . '">';
			}
			$out .= '<input type="checkbox" role="switch" class="wenpai-switch__input"' . $attr . checked( (bool) $a['checked'], true, false ) . disabled( (bool) $a['disabled'], true, false ) . '>';
			$out .= '<span class="wenpai-switch__track" aria-hidden="true"></span>';
			if ( '' !== $a['on'] || '' !== $a['off'] ) {
				$out .= '<span class="wenpai-switch__state" aria-hidden="true"><span class="wenpai-switch__on">' . esc_html( $a['on'] ) . '</span><span class="wenpai-switch__off">' . esc_html( $a['off'] ) . '</span></span>';
			}
			return $out . '</span>';
		}
	}
}
