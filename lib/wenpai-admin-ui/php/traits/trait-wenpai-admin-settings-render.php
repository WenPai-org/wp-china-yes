<?php
/**
 * Field row rendering, tab wrappers, actions, media, group, and checkgroup helpers.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-settings-render-parts.php';

if ( ! trait_exists( 'Wenpai_Admin_Settings_Render', false ) ) {
	/**
	 * Field row rendering, tab wrappers, actions, media, group, and checkgroup helpers.
	 */
	trait Wenpai_Admin_Settings_Render {

		use Wenpai_Admin_Settings_Render_Parts;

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
		 * Whether a field is locked because its `requires_plugin` hub plugin is inactive.
		 *
		 * @since 0.18.0
		 *
		 * @param array $f Normalized field schema.
		 * @return bool
		 */
		private function field_requires_plugin_locked( array $f ) {
			$req = isset( $f['requires_plugin'] ) ? (string) $f['requires_plugin'] : '';
			if ( '' === $req ) {
				return false;
			}
			self::ensure_ui();
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'is_required_plugin_active' ) ) {
				return true;
			}
			$extra = isset( $f['requires_plugin_args'] ) && is_array( $f['requires_plugin_args'] ) ? $f['requires_plugin_args'] : array();
			return ! Wenpai_Admin_UI::is_required_plugin_active( $req, $extra );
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
			if ( $this->field_is_disabled( $id, $f ) ) {
				$inner  = self::disable_controls( $inner );
				$attrs .= ' data-wenpai-field-disabled="1"';
				if ( $this->field_is_locked( $id, $f ) ) {
					$attrs .= ' data-wenpai-field-locked="1"';
				}
			}
			if ( $this->field_requires_plugin_locked( $f ) ) {
				$inner  = self::disable_controls( $inner );
				$attrs .= ' data-wenpai-requires-plugin="' . esc_attr( (string) $f['requires_plugin'] ) . '" data-wenpai-plugin-locked="1"';
			}
			return '<span class="wenpai-control" data-wenpai-field="' . esc_attr( $id ) . '"' . $attrs . $this->dev_audit_field_attrs( 'settings_control' ) . '>' . $inner . '</span>';
		}

		/**
		 * Dev-only source attributes for .wenpai-field / .wenpai-control (zero output unless gated on).
		 *
		 * @param string $component Logical settings surface name.
		 * @return string
		 */
		private function dev_audit_field_attrs( $component ) {
			if ( ! defined( 'WENPAI_DEV_AUDIT' ) || ! WENPAI_DEV_AUDIT ) {
				return '';
			}
			self::ensure_ui();
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! Wenpai_Admin_UI::dev_audit_enabled() ) {
				return '';
			}
			$extra = array(
				'data-wenpai-option' => (string) $this->option,
			);
			if ( '' !== $this->dev_audit_src ) {
				$extra['data-wenpai-src'] = $this->dev_audit_src;
				$render_src               = Wenpai_Admin_UI::dev_audit_source();
				if ( '' !== $render_src && $render_src !== $this->dev_audit_src ) {
					$extra['data-wenpai-render-src'] = $render_src;
				}
			}
			return Wenpai_Admin_UI::dev_audit_attrs( $component, $extra );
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
			$inline = 'inline' === $f['layout'];
			$row    = $inline || 'row' === $f['layout'];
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
			$plugin_locked     = $this->field_requires_plugin_locked( $f );
			$field_disabled    = $this->field_is_disabled( $id, $f );
			$field_locked      = $this->field_is_locked( $id, $f );
			$raw_gate_args     = isset( $f['requires_plugin_args'] ) && is_array( $f['requires_plugin_args'] ) ? $f['requires_plugin_args'] : array();
			$gate_feature_desc = '';
			if ( isset( $raw_gate_args['feature_desc'] ) && is_scalar( $raw_gate_args['feature_desc'] ) ) {
				$gate_feature_desc = trim( (string) $raw_gate_args['feature_desc'] );
			} elseif ( isset( $raw_gate_args['desc'] ) && is_scalar( $raw_gate_args['desc'] ) ) {
				$gate_feature_desc = trim( (string) $raw_gate_args['desc'] );
			}
			$suppress_dup_desc = $plugin_locked && '' !== $gate_feature_desc && '' === $desc_html && '' !== (string) $f['desc'];
			if ( '' !== $desc_html ) {
				$after .= '<p class="wenpai-field__desc" id="' . esc_attr( $fid . '-desc' ) . '">' . $desc_html . '</p>';
			} elseif ( '' !== $f['desc'] && ! $suppress_dup_desc ) {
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
			if ( $field_disabled ) {
				$control = self::disable_controls( $control );
				$after   = self::disable_controls( $after );
				$state  .= ' data-wenpai-field-disabled="1"';
				if ( $field_locked ) {
					$state .= ' data-wenpai-field-locked="1"';
				}
			}
			if ( $plugin_locked ) {
				$control = self::disable_controls( $control );
				$after   = self::disable_controls( $after );
				$state  .= ' data-wenpai-requires-plugin="' . esc_attr( (string) $f['requires_plugin'] ) . '" data-wenpai-plugin-locked="1"';
				self::ensure_ui();
				if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'unlock_gate_html' ) ) {
					$gate_args                    = $raw_gate_args;
					$gate_args['requires_plugin'] = (string) $f['requires_plugin'];
					$gate_args['active']          = false;
					$gate_args['inline']          = true;
					if ( '' !== $this->plugin_slug && ! isset( $gate_args['caller_slug'] ) && ! isset( $gate_args['source_slug'] ) ) {
						$gate_args['caller_slug'] = $this->plugin_slug;
					}
					if ( null !== $this->whitelabel && ! array_key_exists( 'whitelabel', $gate_args ) ) {
						$gate_args['whitelabel'] = $this->whitelabel;
					}
					$after .= Wenpai_Admin_UI::unlock_gate_html( $gate_args );
				}
			}
			$single_line_types = array( 'toggle', 'select', 'text', 'url', 'email', 'number', 'date', 'time', 'datetime-local', 'week', 'color', 'schedule', 'range', 'icon' );
			$center            = $row && ! $inline && '' === $after && in_array( $f['type'], $single_line_types, true );
			$cls               = 'wenpai-field wenpai-field--' . $f['type']
				. ( $row ? ' field wenpai-field--row' : '' )
				. ( $inline ? ' wenpai-field--inline' : '' )
				. ( $center ? ' wenpai-field--center' : '' )
				. ( '' !== $err ? ' is-invalid' : '' )
				. ( $field_disabled || $plugin_locked || ( '' !== $state && null !== $off && in_array( $off['mode'], array( 'disable', 'exclude' ), true ) ) ? ' is-disabled' : '' );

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

			$open = '<div class="' . esc_attr( $cls ) . '" data-wenpai-field="' . esc_attr( $id ) . '"' . $this->depends_attrs( $f['depends_on'] ) . $state . $view . $this->dev_audit_field_attrs( 'settings_field' );
			$aria = empty( $described ) ? '' : ' aria-describedby="' . esc_attr( implode( ' ', $described ) ) . '"';

			$lead_ico = '';
			$has_ico  = ( isset( $f['icon_html'] ) && '' !== (string) $f['icon_html'] ) || ( isset( $f['icon'] ) && '' !== (string) $f['icon'] );
			if ( $has_ico ) {
				if ( isset( $f['icon_html'] ) && '' !== (string) $f['icon_html'] ) {
					self::ensure_ui();
					$ico_svg = class_exists( 'Wenpai_Admin_UI', false ) ? Wenpai_Admin_UI::kses( (string) $f['icon_html'], 'svg' ) : '';
				} else {
					$ico_svg = class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( (string) $f['icon'] ) ? Wenpai_Admin_Icons::svg( (string) $f['icon'] ) : '';
				}
				if ( '' !== $ico_svg ) {
					$lead_ico = '<span class="wenpai-row-ico" aria-hidden="true">' . $ico_svg . '</span>';
				}
			}
			$tip_html = '';
			$has_tip  = ( isset( $f['tip_html'] ) && '' !== (string) $f['tip_html'] ) || ( isset( $f['tip'] ) && '' !== (string) $f['tip'] );
			if ( $has_tip ) {
				self::ensure_ui();
				if ( class_exists( 'Wenpai_Admin_UI', false ) ) {
					$tip_args = array(
						'label' => sprintf( '查看「%s」说明', (string) $f['label'] ),
					);
					if ( isset( $f['tip_html'] ) && '' !== (string) $f['tip_html'] ) {
						$tip_args['html'] = (string) $f['tip_html'];
					}
					if ( isset( $f['tip'] ) && '' !== (string) $f['tip'] ) {
						$tip_args['text'] = (string) $f['tip'];
					}
					$tip_html = Wenpai_Admin_UI::tip_html( $tip_args );
				}
			}

			$prov_html = $this->field_provenance_html( $id, $f );

			if ( $row ) {
				if ( $group ) {
					$labelled = $fid . '-label' . ( false !== strpos( $control, 'id="' . $fid . '-pill"' ) ? ' ' . $fid . '-pill' : '' );
					$html     = $open . ' id="' . esc_attr( $fid ) . '" role="group" aria-labelledby="' . esc_attr( $labelled ) . '"' . $aria . '>';
					$html    .= '<div class="field-label" id="' . esc_attr( $fid . '-label' ) . '">' . $lead_ico . esc_html( $f['label'] ) . $tip_html . $prov_html . '</div>';
				} else {
					$html  = $open . '>';
					$html .= '<div class="field-label">' . $lead_ico . '<label class="wenpai-field__label" for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label>' . $tip_html . $prov_html . '</div>';
				}
				return $html . '<div class="field-ctl">' . $control . $after . '</div></div>';
			}
			if ( 'status' === $f['type'] ) {
				$labelled = $fid . '-label' . ( false !== strpos( $control, 'id="' . $fid . '-pill"' ) ? ' ' . $fid . '-pill' : '' );
				$html     = $open . ' role="group" aria-labelledby="' . esc_attr( $labelled ) . '"' . $aria . '>';
				if ( '' !== $lead_ico || '' !== $tip_html ) {
					$html .= '<div class="field-label">' . $lead_ico . '<span class="wenpai-field__label" id="' . esc_attr( $fid . '-label' ) . '">' . esc_html( $f['label'] ) . '</span>' . $tip_html . '</div>';
				} else {
					$html .= '<span class="wenpai-field__label" id="' . esc_attr( $fid . '-label' ) . '">' . esc_html( $f['label'] ) . '</span>';
				}
				return $html . $control . $after . '</div>';
			}
			if ( $group ) {
				$html  = $open . '>';
				$html .= '<fieldset class="wenpai-field__group" id="' . esc_attr( $fid ) . '"' . $aria . '>';
				$html .= '<legend class="wenpai-field__label">' . $lead_ico . esc_html( $f['label'] ) . $tip_html . '</legend>';
				return $html . $control . '</fieldset>' . $after . '</div>';
			}
			$html = $open . '>';
			if ( '' !== $lead_ico || '' !== $tip_html ) {
				$html .= '<div class="field-label">' . $lead_ico . '<label class="wenpai-field__label" for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label>' . $tip_html . '</div>';
			} else {
				$html .= '<label class="wenpai-field__label" for="' . esc_attr( $fid ) . '">' . esc_html( $f['label'] ) . '</label>';
			}
			return $html . $control . $after . '</div>';
		}
	}
}
