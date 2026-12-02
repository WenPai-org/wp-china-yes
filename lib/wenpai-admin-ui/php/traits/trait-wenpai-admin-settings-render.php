<?php
/**
 * Field row rendering, tab wrappers, actions, media, group, and checkgroup helpers.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Render', false ) ) {
	/**
	 * Field row rendering, tab wrappers, actions, media, group, and checkgroup helpers.
	 */
	trait Wenpai_Admin_Settings_Render {

		// --- Output ---

		/**
		 * Echo the markup for one field.
		 *
		 * @param string $id Field id.
		 */
		public function render_field( $id ) {
			echo $this->field_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts; caller HTML (choice icon_html, status render) goes through wp_kses in field_html().
		}

		/**
		 * Echo every field of a tab (schema order) plus the hidden tab marker, so
		 * saving this form writes only these fields.
		 *
		 * @param string $tab Tab id.
		 */
		public function render_tab( $tab ) {
			$out = $this->tab_input_html( $tab );
			foreach ( $this->fields_in_tab( $tab ) as $id ) {
				$out .= $this->field_html( $id );
			}
			echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}

		/**
		 * Hidden marker for per-tab save, with its nonce. Put it once inside the
		 * form. On save only fields whose 'tab' is this tab are validated and
		 * written; the kit merges every other field from the saved option. A
		 * marker whose nonce does not verify writes nothing.
		 *
		 * @param string $tab Tab id.
		 * @return string
		 */
		public function tab_input_html( $tab ) {
			$tab   = sanitize_key( (string) $tab );
			$nonce = function_exists( 'wp_create_nonce' ) ? wp_create_nonce( $this->tab_nonce_action( $tab ) ) : '';
			return '<input type="hidden" name="' . esc_attr( $this->option . '[' . self::TAB_KEY . ']' ) . '" value="' . esc_attr( $tab ) . '">'
				. '<input type="hidden" name="' . esc_attr( $this->option . '[' . self::TAB_NONCE_KEY . ']' ) . '" value="' . esc_attr( $nonce ) . '">';
		}

		/**
		 * Evaluate a depends_on tree and name the reason of the first failing
		 * condition. Only the field's own conditions are looked at: a trigger
		 * that is itself hidden or disabled simply counts as unmet, and the
		 * reason stays this field's own (「开启 B 后可用」), not the upstream one.
		 *
		 * @param array $node     Normalized node.
		 * @param array $values   Values.
		 * @param array $inactive Inactive field ids (keys).
		 * @return array{0: bool, 1: string} Result and reason.
		 */
		private function eval_reason( array $node, array $values, array $inactive ) {
			if ( isset( $node['field'] ) ) {
				$ok = $this->node_met( $node, $values, $inactive );
				return array( $ok, $ok ? '' : $node['reason'] );
			}
			$reason = '';
			foreach ( $node['rules'] as $r ) {
				list( $ok, $why ) = $this->eval_reason( $r, $values, $inactive );
				if ( 'OR' === $node['relation'] && $ok ) {
					return array( true, '' );
				}
				if ( 'AND' === $node['relation'] && ! $ok ) {
					return array( false, '' !== $why ? $why : $node['reason'] );
				}
				if ( '' === $reason ) {
					$reason = $why;
				}
			}
			return 'AND' === $node['relation'] ? array( true, '' ) : array( false, '' !== $reason ? $reason : $node['reason'] );
		}

		/**
		 * Initial depends_on state from saved values, the same decision the
		 * server makes on save. Printed so the page is right without JS and
		 * before JS runs.
		 *
		 * @param mixed $dep Schema depends_on.
		 * @return array{mode: string, reason: string}|null Set only when the condition fails.
		 */
		private function server_off( $dep ) {
			$tree = self::dep_tree( $dep );
			if ( null === $tree ) {
				return null;
			}
			$values           = $this->all();
			list( $ok, $why ) = $this->eval_reason( $tree, $values, $this->inactive_fields( $values ) );
			if ( $ok ) {
				return null;
			}
			return array(
				'mode'   => $tree['mode'],
				'reason' => '' !== $why ? $why : $tree['reason'],
			);
		}

		/**
		 * Disable every form control in a block of field HTML, hidden companions
		 * included, so a field disabled by depends_on submits nothing.
		 *
		 * @param string $html Field HTML.
		 * @return string
		 */
		private static function disable_controls( $html ) {
			return (string) preg_replace( '/<(input|select|textarea|button)\b(?![^>]*\sdisabled(?=[\s>=\/]))/', '<$1 disabled data-wenpai-dep-dis', $html );
		}

		/**
		 * Echo only the control of one field, for layouts that draw their own
		 * label (simple-row). Pass 'labelledby' with the id of that label.
		 *
		 * @param string $id   Field id.
		 * @param array  $args Optional. 'labelledby', 'describedby'.
		 */
		public function render_control( $id, array $args = array() ) {
			echo $this->render_control_html( $id, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		}

		/**
		 * Return what render_control() echoes, e.g. for
		 * Wenpai_Admin_UI::row( array( 'control_html' => … ) ) (0.3.4+).
		 *
		 * @param string $id   Field id.
		 * @param array  $args Optional. 'labelledby', 'describedby'.
		 * @return string Escaped HTML, or '' for an unknown field.
		 */
		public function render_control_html( $id, array $args = array() ) {
			if ( ! isset( $this->fields[ $id ] ) ) {
				return '';
			}
			$f     = $this->fields[ $id ];
			$fid   = $this->field_id( $id );
			$ctl   = array(
				'labelledby'  => isset( $args['labelledby'] ) ? (string) $args['labelledby'] : '',
				'describedby' => isset( $args['describedby'] ) ? (string) $args['describedby'] : '',
				'invalid'     => isset( $this->errors()[ $id ] ),
			);
			$off   = $this->server_off( $f['depends_on'] );
			$inner = $this->control_html( $id, $f, $fid, $ctl );
			$attrs = $this->depends_attrs( $f['depends_on'] );
			if ( null !== $off && 'exclude' === $off['mode'] ) {
				$inner  = self::disable_controls( $inner );
				$attrs .= ' hidden inert data-wenpai-dep-hidden data-wenpai-dep-disabled';
			} elseif ( null !== $off && 'disable' === $off['mode'] ) {
				$inner  = self::disable_controls( $inner );
				$attrs .= ' data-wenpai-dep-disabled';
			} elseif ( null !== $off ) {
				$attrs .= ' hidden inert data-wenpai-dep-hidden';
			}
			return '<span class="wenpai-control" data-wenpai-field="' . esc_attr( $id ) . '"' . $attrs . '>' . $inner . '</span>';
		}

		/**
		 * HTML id of a field's control.
		 *
		 * @param string $id Field id.
		 * @return string
		 */
		public function field_id( $id ) {
			// Bracket / dotted path ids must stay valid in HTML id and for= targets.
			$safe = trim( preg_replace( '/[^A-Za-z0-9_-]+/', '-', (string) $id ), '-' );
			return 'wenpai-f-' . $this->option . '-' . $safe;
		}

		/**
		 * Form input name of a field.
		 *
		 * @param string $id Field id.
		 * @return string
		 */
		public function field_name( $id ) {
			$path = $this->field_path( $id );
			if ( null === $path ) {
				return $this->option . '[' . $id . ']';
			}
			$name = $this->option;
			foreach ( $path as $seg ) {
				$name .= '[' . $seg . ']';
			}
			return $name;
		}

		/**
		 * Nested storage path for a field, or null for a flat top-level key.
		 *
		 * Schema: 'path' => array( 'endpoints', 'deepseek', 'api_key' ) or the
		 * bracket string 'endpoints[deepseek][api_key]'. A field id that itself
		 * looks like a[b][c] is treated as path when 'path' is omitted (Track B /
		 * E09 nested secret). Clear / depends_on / actions still use the field id.
		 *
		 * @param string $id Field id.
		 * @return string[]|null
		 */
		public function field_path( $id ) {
			if ( ! isset( $this->fields[ $id ] ) ) {
				return null;
			}
			$path = $this->fields[ $id ]['path'];
			return is_array( $path ) && array() !== $path ? $path : null;
		}

		/**
		 * Markup for one field: wrapper, label (or legend), control, actions,
		 * description, state, error. Layout 'row' outputs the two-column
		 * .field > .field-label + .field-ctl structure.
		 *
		 * @param string $id Field id.
		 * @return string Escaped HTML, or '' for an unknown field.
		 */
		public function field_html( $id ) {
			if ( ! isset( $this->fields[ $id ] ) ) {
				return '';
			}
			$f      = $this->fields[ $id ];
			$fid    = $this->field_id( $id );
			$errors = $this->errors();
			$err    = isset( $errors[ $id ] ) ? $errors[ $id ] : '';
			$row    = 'row' === $f['layout'];
			$group  = in_array( $f['type'], array( 'radio', 'choice', 'multicheck', 'multiselect', 'matrix', 'status', 'repeater', 'group' ), true );
			$secret = self::is_secret( $f );
			$tree   = self::dep_tree( $f['depends_on'] );
			$reason = null !== $tree && 'disable' === $tree['mode']; // exclude hides the field; no reason element.
			$rows   = 'matrix' === $f['type'] ? $this->error_rows( $id ) : array();
			$off    = $this->server_off( $f['depends_on'] );

			$described = array();
			if ( '' !== $err ) {
				$described[] = $fid . '-error';
			}
			if ( $reason ) {
				$described[] = $fid . '-reason';
			}
			$desc_html = isset( $f['desc_html'] ) && '' !== (string) $f['desc_html'] ? self::kses( (string) $f['desc_html'], 'post' ) : '';
			if ( '' !== $f['desc'] || '' !== $desc_html ) {
				$described[] = $fid . '-desc';
			}
			if ( $secret ) {
				$described[] = $fid . '-state';
			}
			foreach ( $this->actions( $id, $f ) as $a ) {
				$described[] = $a['result_id'];
			}
			$ctl = array(
				'labelledby'   => '',
				'describedby'  => $group ? '' : implode( ' ', $described ),
				'invalid'      => '' !== $err && 'matrix' !== $f['type'],
				'invalid_rows' => $rows,
				'error_id'     => '' !== $err ? $fid . '-error' : '',
			);

			$control = $this->control_html( $id, $f, $fid, $ctl );
			$acts    = $this->actions_html( $id, $f );
			$multi   = ! empty( $f['actions_row'] ) && '' !== $acts;
			$extra   = ( $multi ? '' : $acts ) . $this->generate_html( $f, $fid );
			if ( '' !== $extra ) {
				$control = '<div class="field-ctl-row wenpai-field__row">' . $control . $extra . '</div>';
			}
			$after = '';
			if ( '' !== $err ) {
				$icon   = class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( 'info' ) : '';
				$after .= '<p class="wenpai-field__error" id="' . esc_attr( $fid . '-error' ) . '">' . $icon . '<span>' . esc_html( $err ) . '</span></p>';
			}
			if ( $reason ) {
				$why    = null !== $off ? $off['reason'] : '';
				$after .= '<p class="wenpai-field__reason" id="' . esc_attr( $fid . '-reason' ) . '"' . ( '' === $why ? ' hidden' : '' ) . '>' . esc_html( $why ) . '</p>';
			}
			if ( '' !== $desc_html ) {
				$after .= '<p class="wenpai-field__desc" id="' . esc_attr( $fid . '-desc' ) . '">' . $desc_html . '</p>';
			} elseif ( '' !== $f['desc'] ) {
				$after .= '<p class="wenpai-field__desc" id="' . esc_attr( $fid . '-desc' ) . '">' . esc_html( $f['desc'] ) . '</p>';
			}
			if ( $secret ) {
				$after .= $this->secret_extra_html( $id, $fid );
			}
			if ( $multi ) {
				$after .= $acts;
			}

			$state = '';
			if ( null !== $off && 'exclude' === $off['mode'] ) {
				// Hidden and not submitted (0.7): controls disabled like mode=disable, plus hidden like mode=hide.
				$control = self::disable_controls( $control );
				$after   = self::disable_controls( $after );
				$state   = ' hidden inert data-wenpai-dep-hidden data-wenpai-dep-disabled';
			} elseif ( null !== $off && 'disable' === $off['mode'] ) {
				// Disabled from saved values, controls included (hidden companions too), so nothing is submitted.
				$control = self::disable_controls( $control );
				$after   = self::disable_controls( $after );
				$state   = ' data-wenpai-dep-disabled';
			} elseif ( null !== $off ) {
				$state = ' hidden inert data-wenpai-dep-hidden';
			}
			$cls = 'wenpai-field wenpai-field--' . $f['type'] . ( $row ? ' field wenpai-field--row' : '' ) . ( '' !== $err ? ' is-invalid' : '' ) . ( '' !== $state && null !== $off && in_array( $off['mode'], array( 'disable', 'exclude' ), true ) ? ' is-disabled' : '' );

			// View rules (0.10): schema fields join the same mode/group contract
			// as hand-written mode_attrs()/group_attrs(). Hidden stays submitted;
			// depends_on and view-hidden combine by OR in kit JS.
			$view = '';
			if ( '' !== $f['mode'] && class_exists( 'Wenpai_Admin_UI', false ) ) {
				$view .= ' data-wenpai-mode="' . esc_attr( $f['mode'] ) . '"';
				if ( Wenpai_Admin_UI::mode() !== $f['mode'] ) {
					$view .= ' data-wenpai-view-hidden';
				}
			}
			if ( '' !== $f['group'] ) {
				$view .= ' data-wenpai-group="' . esc_attr( $f['group'] ) . '"';
				if ( ! empty( $this->sections ) && class_exists( 'Wenpai_Admin_UI', false )
					&& Wenpai_Admin_UI::section( $this->sections ) !== $f['group'] ) {
					$view .= ' data-wenpai-view-hidden';
				}
			}
			if ( false !== strpos( $view, 'data-wenpai-view-hidden' ) && false === strpos( $state, ' hidden' ) ) {
				$view .= ' hidden';
			}

			$open = '<div class="' . esc_attr( $cls ) . '" data-wenpai-field="' . esc_attr( $id ) . '"' . $this->depends_attrs( $f['depends_on'] ) . $state . $view;
			$aria = empty( $described ) ? '' : ' aria-describedby="' . esc_attr( implode( ' ', $described ) ) . '"';

			if ( $row ) {
				if ( $group ) {
					$labelled = $fid . '-label' . ( false !== strpos( $control, 'id="' . $fid . '-pill"' ) ? ' ' . $fid . '-pill' : '' );
					$html     = $open . ' id="' . esc_attr( $fid ) . '" role="group" aria-labelledby="' . esc_attr( $labelled ) . '"' . $aria . '>';
					$html    .= '<div class="field-label" id="' . esc_attr( $fid . '-label' ) . '">' . esc_html( $f['label'] ) . '</div>';
				} else {
					$html  = $open . '>';
					$html .= '<div class="field-label"><label class="wenpai-field__label" for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label></div>';
				}
				return $html . '<div class="field-ctl">' . $control . $after . '</div></div>';
			}
			if ( 'status' === $f['type'] ) {
				$labelled = $fid . '-label' . ( false !== strpos( $control, 'id="' . $fid . '-pill"' ) ? ' ' . $fid . '-pill' : '' );
				$html     = $open . ' role="group" aria-labelledby="' . esc_attr( $labelled ) . '"' . $aria . '>';
				$html    .= '<span class="wenpai-field__label" id="' . esc_attr( $fid . '-label' ) . '">' . esc_html( $f['label'] ) . '</span>';
				return $html . $control . $after . '</div>';
			}
			if ( $group ) {
				$html  = $open . '>';
				$html .= '<fieldset class="wenpai-field__group" id="' . esc_attr( $fid ) . '"' . $aria . '>';
				$html .= '<legend class="wenpai-field__label">' . esc_html( $f['label'] ) . '</legend>';
				return $html . $control . '</fieldset>' . $after . '</div>';
			}
			$html  = $open . '>';
			$html .= '<label class="wenpai-field__label" for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label>';
			return $html . $control . $after . '</div>';
		}

		/**
		 * Secret field state line and the clear checkbox.
		 *
		 * @param string $id  Field id.
		 * @param string $fid Control id.
		 * @return string
		 */
		private function secret_extra_html( $id, $fid ) {
			$val   = $this->get( $id );
			$saved = is_scalar( $val ) && '' !== (string) $val;
			$text  = $saved ? $this->strings['secret_saved'] : $this->strings['secret_empty'];
			$own   = isset( $this->fields[ $id ]['state_text'] ) ? (string) $this->fields[ $id ]['state_text'] : '';
			if ( $saved && '' !== $own ) {
				$text = $own;
			}
			$html = '<p class="wenpai-field__state ' . ( $saved ? 'is-saved' : 'is-empty' ) . '" id="' . esc_attr( $fid . '-state' ) . '">' . esc_html( $text ) . '</p>';
			if ( $saved ) {
				$html .= '<label class="wenpai-field__clear"><input type="checkbox" name="' . esc_attr( $this->option . '[' . self::CLEAR_KEY . '][]' ) . '" value="' . esc_attr( $id ) . '"> ' . esc_html( $this->strings['secret_clear'] ) . '</label>';
			}
			return $html;
		}

		/**
		 * Normalized action buttons of a field: the first one, always .btn-secondary; with
		 * field key actions_row => true all of them, and 'variant' => 'ghost' is honoured.
		 *
		 * Schema: 'actions' => array( array( 'id', 'label', 'ajax' (wp_ajax) or 'post' (admin-post Action),
		 * 'nonce' (defaults to the ajax action), 'include' (field ids sent along,
		 * defaults to this field), 'busy' (in-progress copy WITHOUT the trailing
		 * 「…」, e.g. 正在测试; kit JS appends 「…」; default action_busy 正在处理),
		 * 'data' (extra static params), 'requires' (field ids that must have a
		 * value), 'requires_note' (why the button is disabled, e.g. 先填写 API
		 * 密钥。), 'result' (the last known receipt, printed on page load: array(
		 * 'ok' => bool, 'message' => plain text ); ajax actions only) ) ).
		 *
		 * Receipt copy comes from the handler (see ajax_action()): a failure
		 * returns WP_Error whose message may name the service, e.g.
		 * 暂时无法连接百度翻译，请检查密钥。 action_ok / action_failed are only the
		 * global fallback (bare true/false, network error, timeout).
		 *
		 * @param string $id Field id.
		 * @param array  $f  Field schema.
		 * @return array<int, array>
		 */
		private function actions( $id, array $f ) {
			$out = array();
			$row = ! empty( $f['actions_row'] );
			foreach ( (array) $f['actions'] as $i => $a ) {
				if ( ! is_array( $a ) || empty( $a['label'] ) ) {
					continue;
				}
				$post = ! empty( $a['post'] ) ? sanitize_key( (string) $a['post'] ) : '';
				$ajax = ! empty( $a['ajax'] ) ? (string) $a['ajax'] : '';
				if ( '' === $post && '' === $ajax ) {
					continue;
				}
				$aid   = isset( $a['id'] ) ? sanitize_key( (string) $a['id'] ) : (string) $i;
				$out[] = array(
					'id'            => $aid,
					'variant'       => $row && isset( $a['variant'] ) && 'ghost' === $a['variant'] ? 'ghost' : 'secondary',
					'label'         => (string) $a['label'],
					'ajax'          => $ajax,
					'post'          => $post,
					'nonce'         => isset( $a['nonce'] ) ? (string) $a['nonce'] : ( '' !== $ajax ? $ajax : $post ),
					'include'       => isset( $a['include'] ) ? (array) $a['include'] : array( $id ),
					'busy'          => isset( $a['busy'] ) ? (string) $a['busy'] : $this->strings['action_busy'],
					'data'          => isset( $a['data'] ) && is_array( $a['data'] ) ? $a['data'] : array(),
					'requires'      => isset( $a['requires'] ) ? (array) $a['requires'] : array(),
					'requires_note' => isset( $a['requires_note'] ) ? (string) $a['requires_note'] : '',
					'result_id'     => $this->field_id( $id ) . '-act-' . $aid,
					'result'        => self::initial_result( isset( $a['result'] ) ? $a['result'] : null ),
				);
				if ( ! $row ) {
					break;
				}
			}
			return $out;
		}

		/**
		 * The action button followed by its receipt (role=status, filled by kit
		 * JS). The button carries `hidden` until kit JS runs: without JS there
		 * is nothing to press.
		 *
		 * Default: the first action only, next to the control. Field key
		 * actions_row => true: every action in a .wenpai-actions row under the
		 * field (after the secret state line), receipts after the row.
		 *
		 * @param string $id Field id.
		 * @param array  $f  Field schema.
		 * @return string
		 */
		private function actions_html( $id, array $f ) {
			$acts = $this->actions( $id, $f );
			if ( ! empty( $f['actions_row'] ) && array() !== $acts ) {
				$btns = '';
				$recs = '';
				foreach ( $acts as $a ) {
					$one   = $this->action_html( $a );
					$cut   = strpos( $one, '<p class="wenpai-field__result' );
					$btns .= false === $cut ? $one : substr( $one, 0, $cut );
					$recs .= false === $cut ? '' : substr( $one, $cut );
				}
				return '<div class="wenpai-actions wenpai-field__actions">' . $btns . '</div>' . $recs;
			}
			$out = '';
			foreach ( $acts as $a ) {
				$out .= $this->action_html( $a );
			}
			return $out;
		}

		/**
		 * One normalized action: admin-post form, or ajax button + receipt.
		 *
		 * @param array $a Entry from actions().
		 * @return string
		 */
		private function action_html( array $a ) {
			$btn = 'btn btn-' . $a['variant'];
			if ( '' !== $a['post'] && class_exists( 'Wenpai_Admin_Action', false ) ) {
				// Track C / E10: admin-post Action path (works without JS; single page notice).
				$action_url = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
				$out        = '<form method="post" action="' . esc_url( $action_url ) . '" class="wenpai-field__action-form">';
				$out       .= Wenpai_Admin_Action::fields_html( $a['post'] );
				foreach ( $a['data'] as $dk => $dv ) {
					if ( is_scalar( $dv ) ) {
						$out .= '<input type="hidden" name="' . esc_attr( (string) $dk ) . '" value="' . esc_attr( (string) $dv ) . '" />';
					}
				}
				$out .= '<button type="submit" class="' . esc_attr( $btn ) . '" data-wenpai-busy="' . esc_attr( $a['busy'] ) . '">'
					. esc_html( $a['label'] ) . '</button>';
				return $out . '</form>';
			}
			$names = array();
			foreach ( $a['include'] as $inc ) {
				$names[] = $this->field_name( (string) $inc );
			}
			$needs = array();
			foreach ( $a['requires'] as $req ) {
				$needs[] = $this->field_name( (string) $req );
			}
			$out = '<button type="button" class="' . esc_attr( $btn ) . '" hidden'
				. ' data-wenpai-action="' . esc_attr( $a['ajax'] ) . '"'
				. ' data-wenpai-nonce="' . esc_attr( function_exists( 'wp_create_nonce' ) ? wp_create_nonce( $a['nonce'] ) : '' ) . '"'
				. ' data-wenpai-url="' . esc_attr( function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php' ) . '"'
				. ' data-wenpai-include="' . esc_attr( wp_json_encode( $names ) ) . '"'
				. ( empty( $a['data'] ) ? '' : ' data-wenpai-data="' . esc_attr( wp_json_encode( $a['data'] ) ) . '"' )
				. ( empty( $needs ) ? '' : ' data-wenpai-requires="' . esc_attr( wp_json_encode( $needs ) ) . '" data-wenpai-requires-note="' . esc_attr( $a['requires_note'] ) . '"' )
				. ' data-wenpai-result="' . esc_attr( $a['result_id'] ) . '"'
				. ' data-wenpai-busy="' . esc_attr( $a['busy'] ) . '"'
				. ' data-wenpai-ok="' . esc_attr( $this->strings['action_ok'] ) . '"'
				. ' data-wenpai-fail="' . esc_attr( $this->strings['action_failed'] ) . '"'
				. ' aria-describedby="' . esc_attr( $a['result_id'] ) . '">'
				. esc_html( $a['label'] ) . '</button>';
			if ( null === $a['result'] ) {
				return $out . '<p class="wenpai-field__result" id="' . esc_attr( $a['result_id'] ) . '" role="status" aria-live="polite"></p>';
			}
			// Same markup kit JS leaves after a run (setResult()), so the next run or an edit to an included field replaces it.
			$ok = $a['result']['ok'];
			return $out . '<p class="wenpai-field__result ' . ( $ok ? 'is-ok' : 'is-bad' ) . '" id="' . esc_attr( $a['result_id'] ) . '" role="' . ( $ok ? 'status' : 'alert' ) . '" aria-live="polite" data-wenpai-filled="1">'
				. esc_html( $a['result']['message'] ) . '</p>';
		}

		/**
		 * Normalize an action's initial receipt.
		 *
		 * @param mixed $r array( 'ok' => bool, 'message' => string ), or anything else for none.
		 * @return array{ok: bool, message: string}|null Null when there is no message to show.
		 */
		private static function initial_result( $r ) {
			if ( ! is_array( $r ) || ! isset( $r['message'] ) || ! is_scalar( $r['message'] ) || '' === (string) $r['message'] ) {
				return null;
			}
			return array(
				'ok'      => ! empty( $r['ok'] ),
				'message' => (string) $r['message'],
			);
		}

		/**
		 * Client-side random generator button (kit 0.9.2). Field arg `generate`:
		 * true or array( 'length' => 8..128 (default 32), 'charset' =>
		 * 'hex'|'base64url'|'alnum' (default 'hex'), 'label' ). Only on
		 * single-line text-like types; kit JS fills the control by id and
		 * fires input/change so depends_on and dirty guards see it.
		 *
		 * @param array  $f   Field schema.
		 * @param string $fid Control id.
		 * @return string
		 */
		private function generate_html( array $f, $fid ) {
			$g = $f['generate'];
			if ( empty( $g ) || ! in_array( $f['type'], array( 'text', 'secret' ), true ) ) {
				return '';
			}
			$g       = true === $g ? array() : (array) $g;
			$length  = isset( $g['length'] ) ? (int) $g['length'] : 32;
			$length  = max( 8, min( 128, $length ) );
			$charset = isset( $g['charset'] ) && in_array( $g['charset'], array( 'hex', 'base64url', 'alnum' ), true ) ? $g['charset'] : 'hex';
			$label   = isset( $g['label'] ) && '' !== (string) $g['label'] ? (string) $g['label'] : $this->strings['generate'];
			return '<button type="button" class="btn btn-ghost wenpai-generate"'
				. ' data-wenpai-generate-for="' . esc_attr( $fid ) . '"'
				. ' data-wenpai-generate-length="' . esc_attr( (string) $length ) . '"'
				. ' data-wenpai-generate-charset="' . esc_attr( $charset ) . '">'
				. esc_html( $label ) . '</button>';
		}

		/**
		 * Control markup by type.
		 *
		 * @param string $id  Field id.
		 * @param array  $f   Field schema.
		 * @param string $fid Control id.
		 * @param array  $ctl 'labelledby', 'describedby', 'invalid'.
		 * @return string
		 */
		/**
		 * Media picker row: thumb + readonly url + hidden id + select/clear.
		 *
		 * @param array  $f    Field schema.
		 * @param string $fid  Control id.
		 * @param string $name Input name.
		 * @param int    $v    Attachment id.
		 * @param string $aria Aria attributes.
		 * @param string $inv  aria-invalid attribute.
		 * @return string
		 */
		private function media_html( array $f, $fid, $name, $v, $aria, $inv ) {
			$url = '';
			if ( $v > 0 && function_exists( 'wp_get_attachment_image_url' ) ) {
				$url = (string) wp_get_attachment_image_url( $v, 'thumbnail' );
			}
			$thumb = '' !== $url
				? '<img src="' . esc_url( $url ) . '" alt="">'
				: esc_html( $this->strings['media_empty'] );
			$out   = '<span class="wenpai-media-row">';
			$out  .= '<span class="wenpai-media-thumb" data-wenpai-media-thumb data-wenpai-media-empty="' . esc_attr( $this->strings['media_empty'] ) . '">' . $thumb . '</span>';
			$out  .= '<input type="text" readonly value="' . esc_attr( $url ) . '" data-wenpai-media-url tabindex="-1">';

			// The visible number input is the submitted control (kit 0.9.2):
			// without JS or wp.media the user can still type an attachment ID;
			// kit JS keeps it in sync with the media frame selection.
			$out .= '<input type="number" class="wenpai-media-id" min="0" step="1" inputmode="numeric" data-wenpai-media-id id="' . esc_attr( $fid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $v > 0 ? $v : '' ) . '"' . $aria . $inv . '>';
			$out .= '<button type="button" class="btn btn-ghost" data-wenpai-media-select aria-controls="' . esc_attr( $fid ) . '">' . esc_html( $this->strings['media_select'] ) . '</button>';
			$out .= '<button type="button" class="btn btn-ghost" data-wenpai-media-clear aria-controls="' . esc_attr( $fid ) . '">' . esc_html( $this->strings['media_clear'] ) . '</button>';
			return $out . '</span>';
		}

		/**
		 * Visual group: fieldset + legend + left rule, rows of registered fields.
		 *
		 * @param array $f Field schema with 'fields' => list of registered ids.
		 * @return string
		 */
		private function group_html( array $f ) {
			$out = '<fieldset class="wenpai-group"><legend class="screen-reader-text">' . esc_html( $f['label'] ) . '</legend><div class="wenpai-group-body">';
			foreach ( (array) $f['fields'] as $sid ) {
				$out .= $this->field_html( (string) $sid );
			}
			return $out . '</div></fieldset>';
		}

		/**
		 * Scrollable checklist for multicheck/multiselect (0.7).
		 *
		 * Presentation checkgroup: bordered list, head with selected count and
		 * select-all / clear buttons (kit JS). Presentation catalog adds a
		 * filter input that hides non-matching items (kit JS). Choice arrays may
		 * carry 'meta' for the right-aligned note.
		 *
		 * @param array  $f    Field schema.
		 * @param string $name Input name (without []).
		 * @param mixed  $v    Current value.
		 * @param string $inv  aria-invalid attribute or ''.
		 * @return string
		 */
		private function checkgroup_html( array $f, $name, $v, $inv ) {
			$multi   = 'multicheck' === $f['type'];
			$pres    = (string) $f['presentation'];
			$choices = self::resolve_choices( $f );
			$picked  = array_map( 'strval', (array) $v );
			$total   = count( $choices );
			$sel     = 0;
			foreach ( $choices as $k => $lab ) {
				if ( in_array( (string) $k, $picked, true ) ) {
					++$sel;
				}
			}
			$count_tpl = $this->strings['checkgroup_count'];
			$out       = '';
			if ( 'catalog' === $pres ) {
				$out .= '<div class="wenpai-catalog" data-wenpai-catalog>';
				$out .= '<div class="wenpai-catalog__tools">'
					. '<input type="search" data-wenpai-catalog-filter placeholder="' . esc_attr( $this->strings['catalog_filter'] ) . '" aria-label="' . esc_attr( $this->strings['catalog_filter'] ) . '">'
					. ( isset( $f['tools_html'] ) && '' !== (string) $f['tools_html'] ? self::kses( (string) $f['tools_html'], 'control' ) : '' )
					. '</div>';
			}
			$out .= '<div class="wenpai-checkgroup" data-wenpai-checkgroup data-wenpai-count-total="' . esc_attr( $total ) . '">'
				. '<div class="wenpai-checkgroup__head">'
				. '<span class="wenpai-checkgroup__count" data-wenpai-count-template="' . esc_attr( $count_tpl ) . '">'
				. esc_html( sprintf( $count_tpl, $sel, $total ) )
				. '</span>'
				. '<span class="wenpai-checkgroup__acts">'
				. '<button type="button" data-wenpai-cg-all>' . esc_html( $this->strings['checkgroup_all'] ) . '</button>'
				. '<button type="button" data-wenpai-cg-none>' . esc_html( $this->strings['checkgroup_none'] ) . '</button>'
				. '</span></div>';
			$out .= '<input type="hidden" name="' . esc_attr( $name . '[]' ) . '" value="">';
			$out .= '<ul class="wenpai-checkgroup__list">';
			foreach ( $choices as $k => $lab ) {
				$meta  = '';
				$media = '';
				$desc  = '';
				if ( is_array( $lab ) ) {
					$meta  = isset( $lab['meta'] ) ? (string) $lab['meta'] : '';
					$media = isset( $lab['media_html'] ) && '' !== (string) $lab['media_html'] ? self::kses( (string) $lab['media_html'], 'logo' ) : '';
					$desc  = isset( $lab['desc_html'] ) && '' !== (string) $lab['desc_html'] ? self::kses( (string) $lab['desc_html'], 'control' ) : '';
				}
				$out .= '' !== $desc ? '<li class="has-desc">' : '<li>';
				$out .= '<label class="chk"><input type="checkbox" name="' . esc_attr( $name . '[]' ) . '" value="' . esc_attr( $k ) . '"' . checked( in_array( (string) $k, $picked, true ), true, false ) . $inv . '> '
					. ( '' !== $media ? '<span class="wenpai-checkgroup__media">' . $media . '</span>' : '' )
					. '<span class="wenpai-checkgroup__text">' . esc_html( self::choice_label( $lab ) ) . '</span>'
					. ( '' !== $meta ? '<span class="wenpai-checkgroup__meta">' . esc_html( $meta ) . '</span>' : '' )
					. '</label>';
				// Links and copy buttons stay outside the label: no interactive content inside it.
				$out .= ( '' !== $desc ? '<div class="wenpai-checkgroup__desc">' . $desc . '</div>' : '' ) . '</li>';
			}
			$out .= '</ul></div>';
			if ( 'catalog' === $pres ) {
				$out .= '</div>';
			}
			return $out;
		}
	}
}
