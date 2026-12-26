<?php
/**
 * Custom form row, masked secret input, pagination, and filter bar UI helpers (v0.19.0).
 *
 * @package Wenpai_Admin_UI
 * @since   0.19.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Forms', false ) ) {
	/**
	 * Reusable form-field row, masked secret input, pagination, and filter bar helpers.
	 */
	trait Wenpai_Admin_UI_Forms {

		/**
		 * Echo a two-column form field row (.field > .field-label + .field-ctl).
		 *
		 * @since 0.19.0
		 *
		 * @param array $args See field_row_html().
		 */
		public static function field_row( array $args = array() ) {
			self::emit( self::field_row_html( $args ) );
		}

		/**
		 * Return two-column form field row markup for non-Schema forms (KIT-04).
		 *
		 * Keeps inline unlock gates strictly inside .field-ctl and supports native
		 * disabled/locked state and multisite provenance badges.
		 *
		 * @since 0.19.0
		 *
		 * @param array $args {
		 *     Field row options.
		 *
		 *     @type string       $label            Field label text.
		 *     @type string       $for              Optional control id for <label for>.
		 *     @type string       $id               Optional wrapper id.
		 *     @type string       $tip              Optional ? help popover text.
		 *     @type string       $tip_html         Optional ? help popover HTML (kses post).
		 *     @type string       $icon             Optional leading icon key.
		 *     @type string       $icon_html        Optional leading icon SVG (kses svg).
		 *     @type string       $control_html     Control HTML (kses control).
		 *     @type string       $desc             Optional field description text.
		 *     @type string       $desc_html        Optional field description HTML (kses post).
		 *     @type string       $requires_plugin  Optional ecosystem hub slug for S2 gating.
		 *     @type array        $gate_args        Optional unlock_gate() args override.
		 *     @type bool         $locked           Whether the field is locked read-only.
		 *     @type bool         $disabled         Whether controls inside are disabled.
		 *     @type string|array $provenance       Optional provenance source key or array( source, opts ).
		 *     @type string       $layout           'row'|'inline'|'stack'. Default 'row'.
		 *     @type string       $class            Extra CSS classes on wrapper.
		 *     @type array        $attrs            Extra HTML attributes on wrapper.
		 * }
		 * @return string
		 */
		public static function field_row_html( array $args = array() ): string {
			$args   = self::args( $args, 'Wenpai_Admin_UI::field_row' );
			$label  = isset( $args['label'] ) && is_scalar( $args['label'] ) ? (string) $args['label'] : '';
			$for    = isset( $args['for'] ) && is_scalar( $args['for'] ) ? trim( (string) $args['for'] ) : '';
			$layout = isset( $args['layout'] ) && is_scalar( $args['layout'] ) ? sanitize_key( (string) $args['layout'] ) : 'row';
			if ( ! in_array( $layout, array( 'row', 'inline', 'stack' ), true ) ) {
				$layout = 'row';
			}

			$req        = isset( $args['requires_plugin'] ) && is_scalar( $args['requires_plugin'] ) ? sanitize_key( (string) $args['requires_plugin'] ) : '';
			$gate_args  = isset( $args['gate_args'] ) && is_array( $args['gate_args'] )
				? $args['gate_args']
				: ( isset( $args['requires_plugin_args'] ) && is_array( $args['requires_plugin_args'] ) ? $args['requires_plugin_args'] : array() );
			$plugin_off = '' !== $req && ! self::is_required_plugin_active( $req, $gate_args );
			$locked     = ! empty( $args['locked'] );
			$disabled   = $locked || ! empty( $args['disabled'] ) || $plugin_off;

			$control = isset( $args['control_html'] ) && is_scalar( $args['control_html'] )
				? self::kses( (string) $args['control_html'], 'control' )
				: '';
			if ( $disabled && '' !== $control ) {
				$control = (string) preg_replace(
					'/<(input|select|textarea|button)\b(?![^>]*\sdisabled(?=[\s>=\/]))/',
					'<$1 disabled',
					$control
				);
			}

			$gate_html = '';
			$gate_desc = '';
			if ( '' !== $req ) {
				$g                    = $gate_args;
				$g['requires_plugin'] = $req;
				$g['inline']          = true;
				if ( isset( $g['feature_desc'] ) && is_scalar( $g['feature_desc'] ) ) {
					$gate_desc = trim( (string) $g['feature_desc'] );
				} elseif ( isset( $g['desc'] ) && is_scalar( $g['desc'] ) ) {
					$gate_desc = trim( (string) $g['desc'] );
				}
				if ( isset( $args['caller_slug'] ) && ! isset( $g['caller_slug'] ) ) {
					$g['caller_slug'] = $args['caller_slug'];
				}
				if ( array_key_exists( 'whitelabel', $args ) && ! array_key_exists( 'whitelabel', $g ) ) {
					$g['whitelabel'] = $args['whitelabel'];
				}
				$gate_html = self::unlock_gate_html( $g );
			}

			$desc_html = isset( $args['desc_html'] ) && is_scalar( $args['desc_html'] ) && '' !== trim( (string) $args['desc_html'] )
				? self::kses( (string) $args['desc_html'], 'post' )
				: '';
			$desc_txt  = isset( $args['desc'] ) && is_scalar( $args['desc'] ) ? trim( (string) $args['desc'] ) : '';
			$after     = '';
			if ( '' !== $desc_html ) {
				$after .= '<p class="wenpai-field__desc">' . $desc_html . '</p>';
			} elseif ( '' !== $desc_txt && ( ! $plugin_off || '' === $gate_desc ) ) {
				$after .= '<p class="wenpai-field__desc">' . esc_html( $desc_txt ) . '</p>';
			}
			if ( '' !== $gate_html ) {
				$after .= $gate_html;
			}

			$lead_ico = '';
			if ( isset( $args['icon_html'] ) && is_scalar( $args['icon_html'] ) && '' !== trim( (string) $args['icon_html'] ) ) {
				$svg = self::kses( (string) $args['icon_html'], 'svg' );
				if ( '' !== $svg ) {
					$lead_ico = '<span class="wenpai-row-ico" aria-hidden="true">' . $svg . '</span>';
				}
			} elseif ( isset( $args['icon'] ) && is_scalar( $args['icon'] ) && '' !== trim( (string) $args['icon'] ) ) {
				$svg = self::icon_svg( (string) $args['icon'] );
				if ( '' !== $svg ) {
					$lead_ico = '<span class="wenpai-row-ico" aria-hidden="true">' . $svg . '</span>';
				}
			}

			$tip_html  = self::item_tip_html( $args, $label );
			$prov_html = self::render_field_row_provenance( $args );

			$classes = array(
				'wenpai-field',
				'stack' !== $layout ? 'field' : '',
				'stack' !== $layout ? 'wenpai-field--row' : '',
				'inline' === $layout ? 'wenpai-field--inline' : '',
				$disabled ? 'is-disabled' : '',
				self::extra_class( $args ),
			);

			$wrap_attrs = isset( $args['attrs'] ) && is_array( $args['attrs'] ) ? $args['attrs'] : array();
			if ( '' !== $req && $plugin_off ) {
				$wrap_attrs['data-wenpai-requires-plugin'] = $req;
				$wrap_attrs['data-wenpai-plugin-locked']   = '1';
			}
			if ( $locked ) {
				$wrap_attrs['data-wenpai-field-locked'] = '1';
			}
			if ( $disabled ) {
				$wrap_attrs['data-wenpai-field-disabled'] = '1';
			}

			$open_args          = $args;
			$open_args['attrs'] = $wrap_attrs;
			$id_attr            = self::id_attr( $args, 'id' );
			$label_node         = '' !== $for
				? '<label class="wenpai-field__label" for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>'
				: '<span class="wenpai-field__label">' . esc_html( $label ) . '</span>';

			$html = '<div class="' . esc_attr( self::classes( $classes ) ) . '"' . $id_attr . self::extra_attrs( $open_args, array( 'id' ) ) . '>';
			if ( 'stack' === $layout ) {
				$html .= '<div class="field-label">' . $lead_ico . $label_node . $tip_html . $prov_html . '</div>';
				$html .= $control . $after;
			} else {
				$html .= '<div class="field-label">' . $lead_ico . $label_node . $tip_html . $prov_html . '</div>';
				$html .= '<div class="field-ctl">' . $control . $after . '</div>';
			}
			return $html . '</div>';
		}

		/**
		 * Render optional provenance badge for field_row_html().
		 *
		 * @param array $args Field row options.
		 * @return string
		 */
		private static function render_field_row_provenance( array $args ): string {
			if ( empty( $args['provenance'] ) ) {
				return '';
			}
			$prov = $args['provenance'];
			if ( is_string( $prov ) ) {
				$opts = isset( $args['provenance_opts'] ) && is_array( $args['provenance_opts'] ) ? $args['provenance_opts'] : array();
				return self::field_provenance_badge_html( $prov, $opts );
			}
			if ( is_array( $prov ) && ! empty( $prov['source'] ) && is_scalar( $prov['source'] ) ) {
				$opts = isset( $prov['opts'] ) && is_array( $prov['opts'] ) ? $prov['opts'] : $prov;
				unset( $opts['source'], $opts['opts'] );
				return self::field_provenance_badge_html( (string) $prov['source'], $opts );
			}
			return '';
		}

		/**
		 * Echo a masked secret input control (KIT-06).
		 *
		 * @since 0.19.0
		 *
		 * @param array $args See secret_input_html().
		 */
		public static function secret_input( array $args = array() ) {
			self::emit( self::secret_input_html( $args ) );
		}

		/**
		 * Return masked password/secret input markup (KIT-06).
		 *
		 * Always emits data-wenpai-secret="1" and autocomplete="new-password", and never
		 * echoes a stored plaintext secret into the HTML value attribute.
		 *
		 * @since 0.19.0
		 *
		 * @param array $args {
		 *     Secret input options.
		 *
		 *     @type string $id          Input id attribute.
		 *     @type string $name        Input name attribute.
		 *     @type bool   $saved       Whether a secret value is already stored.
		 *     @type string $placeholder Optional placeholder text.
		 *     @type bool   $disabled    Whether the input is disabled.
		 *     @type bool   $reveal      Include show/hide toggle button. Default true.
		 *     @type string $show_label  Reveal button label when hidden. Default '显示'.
		 *     @type string $hide_label  Reveal button label when shown. Default '隐藏'.
		 *     @type string $describedby Optional aria-describedby value.
		 *     @type string $class       Extra CSS class on wrapper.
		 *     @type array  $attrs       Extra HTML attributes on input.
		 * }
		 * @return string
		 */
		public static function secret_input_html( array $args = array() ): string {
			$args        = self::args( $args, 'Wenpai_Admin_UI::secret_input' );
			$id          = isset( $args['id'] ) && is_scalar( $args['id'] ) ? trim( (string) $args['id'] ) : '';
			$name        = isset( $args['name'] ) && is_scalar( $args['name'] ) ? trim( (string) $args['name'] ) : '';
			$saved       = ! empty( $args['saved'] );
			$disabled    = ! empty( $args['disabled'] );
			$reveal      = ! array_key_exists( 'reveal', $args ) || ! empty( $args['reveal'] );
			$placeholder = isset( $args['placeholder'] ) && is_scalar( $args['placeholder'] ) ? (string) $args['placeholder'] : '';
			$show_label  = isset( $args['show_label'] ) && is_scalar( $args['show_label'] ) && '' !== trim( (string) $args['show_label'] )
				? (string) $args['show_label']
				: '显示';
			$hide_label  = isset( $args['hide_label'] ) && is_scalar( $args['hide_label'] ) && '' !== trim( (string) $args['hide_label'] )
				? (string) $args['hide_label']
				: '隐藏';
			$describedby = isset( $args['describedby'] ) && is_scalar( $args['describedby'] ) ? trim( (string) $args['describedby'] ) : '';

			$wrap_cls = self::classes( array( 'wenpai-field__secret', self::extra_class( $args ) ) );
			$input    = '<input type="password"';
			if ( '' !== $id ) {
				$input .= ' id="' . esc_attr( $id ) . '"';
			}
			if ( '' !== $name ) {
				$input .= ' name="' . esc_attr( $name ) . '"';
			}
			$input .= ' value="" autocomplete="new-password" spellcheck="false" data-wenpai-secret="1"';
			if ( '' !== $placeholder ) {
				$input .= ' placeholder="' . esc_attr( $placeholder ) . '"';
			}
			if ( $saved ) {
				$input .= ' data-wenpai-saved="1"';
			}
			if ( '' !== $describedby ) {
				$input .= ' aria-describedby="' . esc_attr( $describedby ) . '"';
			}
			if ( $disabled ) {
				$input .= ' disabled="disabled"';
			}
			$input .= self::extra_attrs( $args, array( 'type', 'value', 'name', 'id', 'autocomplete', 'data-wenpai-secret', 'disabled' ) );
			$input .= ' />';

			$btn = '';
			if ( $reveal ) {
				$btn = '<button type="button" class="btn btn-secondary wenpai-field__reveal"'
					. ' data-wenpai-reveal'
					. ( '' !== $id ? ' aria-controls="' . esc_attr( $id ) . '"' : '' )
					. ' aria-pressed="false"'
					. ' data-wenpai-reveal-show="' . esc_attr( $show_label ) . '"'
					. ' data-wenpai-reveal-hide="' . esc_attr( $hide_label ) . '"'
					. ( $disabled ? ' disabled="disabled"' : '' )
					. '>' . esc_html( $show_label ) . '</button>';
			}

			return '<span class="' . esc_attr( $wrap_cls ) . '">' . $input . $btn . '</span>';
		}

		/**
		 * Echo a compact list pagination bar (KIT-07).
		 *
		 * @since 0.19.0
		 *
		 * @param array $args See pagination_html().
		 */
		public static function pagination( array $args = array() ) {
			self::emit( self::pagination_html( $args ) );
		}

		/**
		 * Return compact accessible pagination markup for long admin tables (KIT-07).
		 *
		 * @since 0.19.0
		 *
		 * @param array $args {
		 *     Pagination options.
		 *
		 *     @type int    $page        Current 1-based page number. Default 1.
		 *     @type int    $total       Total item count. Default 0.
		 *     @type int    $per_page    Items per page. Default 20.
		 *     @type int    $total_pages Optional explicit total page count.
		 *     @type string $base_url    Base URL to append $param to.
		 *     @type string $param       Query parameter name. Default 'paged'.
		 *     @type string $prev_label  Previous page button label. Default '上一页'.
		 *     @type string $next_label  Next page button label. Default '下一页'.
		 *     @type string $aria_label  Nav aria-label. Default '分页导航'.
		 *     @type string $class       Extra CSS classes.
		 *     @type array  $attrs       Extra HTML attributes.
		 * }
		 * @return string
		 */
		public static function pagination_html( array $args = array() ): string {
			$args     = self::args( $args, 'Wenpai_Admin_UI::pagination' );
			$per_page = isset( $args['per_page'] ) ? max( 1, (int) $args['per_page'] ) : 20;
			$total    = isset( $args['total'] ) ? max( 0, (int) $args['total'] ) : 0;
			$pages    = max( 1, (int) ceil( $total / $per_page ) );
			if ( isset( $args['total_pages'] ) ) {
				$pages = max( 1, (int) $args['total_pages'] );
			}
			$page = isset( $args['page'] ) ? max( 1, min( $pages, (int) $args['page'] ) ) : 1;
			if ( $pages <= 1 ) {
				return '';
			}

			$base  = isset( $args['base_url'] ) && is_scalar( $args['base_url'] ) ? (string) $args['base_url'] : '';
			$param = isset( $args['param'] ) && is_scalar( $args['param'] ) && '' !== trim( (string) $args['param'] )
				? sanitize_key( (string) $args['param'] )
				: 'paged';
			$prev  = isset( $args['prev_label'] ) && is_scalar( $args['prev_label'] ) && '' !== trim( (string) $args['prev_label'] )
				? (string) $args['prev_label']
				: '上一页';
			$next  = isset( $args['next_label'] ) && is_scalar( $args['next_label'] ) && '' !== trim( (string) $args['next_label'] )
				? (string) $args['next_label']
				: '下一页';
			$aria  = isset( $args['aria_label'] ) && is_scalar( $args['aria_label'] ) && '' !== trim( (string) $args['aria_label'] )
				? (string) $args['aria_label']
				: '分页导航';

			$page_url = static function ( $n ) use ( $base, $param ) {
				if ( '' === $base ) {
					return '?' . rawurlencode( $param ) . '=' . (int) $n;
				}
				if ( function_exists( 'add_query_arg' ) ) {
					return (string) add_query_arg( $param, (int) $n, $base );
				}
				$sep = false !== strpos( $base, '?' ) ? '&' : '?';
				return $base . $sep . rawurlencode( $param ) . '=' . (int) $n;
			};

			$summary = $total > 0
				? sprintf( '第 %1$d / %2$d 页，共 %3$d 条', $page, $pages, $total )
				: sprintf( '第 %1$d / %2$d 页', $page, $pages );

			$cls   = self::classes( array( 'wenpai-pagination', self::extra_class( $args ) ) );
			$html  = '<nav class="' . esc_attr( $cls ) . '" aria-label="' . esc_attr( $aria ) . '"' . self::extra_attrs( $args, array( 'aria-label' ) ) . '>';
			$html .= '<span class="wenpai-pagination__meta">' . esc_html( $summary ) . '</span>';
			$html .= '<span class="wenpai-pagination__actions">';
			$html .= self::button_html(
				array(
					'label'    => $prev,
					'href'     => $page > 1 ? $page_url( $page - 1 ) : '#',
					'variant'  => 'secondary',
					'size'     => 'sm',
					'disabled' => $page <= 1,
				)
			);
			$html .= self::button_html(
				array(
					'label'    => $next,
					'href'     => $page < $pages ? $page_url( $page + 1 ) : '#',
					'variant'  => 'secondary',
					'size'     => 'sm',
					'disabled' => $page >= $pages,
				)
			);
			$html .= '</span></nav>';
			return $html;
		}

		/**
		 * Echo a lightweight filter / search bar above tables or lists (KIT-07).
		 *
		 * @since 0.19.0
		 *
		 * @param array $args See filter_bar_html().
		 */
		public static function filter_bar( array $args = array() ) {
			self::emit( self::filter_bar_html( $args ) );
		}

		/**
		 * Return lightweight filter & search toolbar markup (.wenpai-list-bar, KIT-07).
		 *
		 * @since 0.19.0
		 *
		 * @param array $args {
		 *     Filter bar options.
		 *
		 *     @type string $action       Form GET action URL.
		 *     @type array  $hidden       Map of hidden query inputs (e.g. page, tab).
		 *     @type array  $search       Optional search input config: array( name, value, placeholder, label ).
		 *     @type array  $filters      Optional list of select configs: array( name, value, label, options => array( val => label ) ).
		 *     @type string $submit_label Submit button label. Default '筛选'.
		 *     @type string $reset_url    Optional reset link URL.
		 *     @type string $reset_label  Reset link label. Default '重置'.
		 *     @type string $count        Optional right-aligned count text.
		 *     @type string $class        Extra CSS classes.
		 *     @type array  $attrs        Extra HTML attributes.
		 * }
		 * @return string
		 */
		public static function filter_bar_html( array $args = array() ): string {
			$args   = self::args( $args, 'Wenpai_Admin_UI::filter_bar' );
			$action = isset( $args['action'] ) && is_scalar( $args['action'] ) ? trim( (string) $args['action'] ) : '';
			$hidden = isset( $args['hidden'] ) && is_array( $args['hidden'] ) ? $args['hidden'] : array();
			$search = isset( $args['search'] ) && is_array( $args['search'] ) ? $args['search'] : array();
			$select = isset( $args['filters'] ) && is_array( $args['filters'] ) ? $args['filters'] : array();
			$submit = isset( $args['submit_label'] ) && is_scalar( $args['submit_label'] ) && '' !== trim( (string) $args['submit_label'] )
				? (string) $args['submit_label']
				: '筛选';
			$reset  = isset( $args['reset_url'] ) && is_scalar( $args['reset_url'] ) ? trim( (string) $args['reset_url'] ) : '';
			$rlbl   = isset( $args['reset_label'] ) && is_scalar( $args['reset_label'] ) && '' !== trim( (string) $args['reset_label'] )
				? (string) $args['reset_label']
				: '重置';
			$count  = isset( $args['count'] ) && is_scalar( $args['count'] ) ? trim( (string) $args['count'] ) : '';

			$cls  = self::classes( array( 'wenpai-list-bar', 'wenpai-filter-bar', self::extra_class( $args ) ) );
			$html = '<form method="get"' . ( '' !== $action ? ' action="' . esc_url( $action ) . '"' : '' ) . ' class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args, array( 'method', 'action' ) ) . '>';
			foreach ( $hidden as $hk => $hv ) {
				if ( is_scalar( $hk ) && is_scalar( $hv ) ) {
					$html .= '<input type="hidden" name="' . esc_attr( (string) $hk ) . '" value="' . esc_attr( (string) $hv ) . '" />';
				}
			}
			if ( array() !== $search ) {
				$sname = isset( $search['name'] ) && is_scalar( $search['name'] ) ? (string) $search['name'] : 's';
				$sval  = isset( $search['value'] ) && is_scalar( $search['value'] ) ? (string) $search['value'] : '';
				$sph   = isset( $search['placeholder'] ) && is_scalar( $search['placeholder'] ) ? (string) $search['placeholder'] : '搜索…';
				$slbl  = isset( $search['label'] ) && is_scalar( $search['label'] ) ? (string) $search['label'] : $sph;
				$html .= '<input type="search" name="' . esc_attr( $sname ) . '" value="' . esc_attr( $sval ) . '" placeholder="' . esc_attr( $sph ) . '" aria-label="' . esc_attr( $slbl ) . '" />';
			}
			foreach ( $select as $flt ) {
				if ( ! is_array( $flt ) || empty( $flt['name'] ) || ! is_scalar( $flt['name'] ) ) {
					continue;
				}
				$fname = (string) $flt['name'];
				$fval  = isset( $flt['value'] ) && is_scalar( $flt['value'] ) ? (string) $flt['value'] : '';
				$flbl  = isset( $flt['label'] ) && is_scalar( $flt['label'] ) ? (string) $flt['label'] : '';
				$opts  = isset( $flt['options'] ) && is_array( $flt['options'] ) ? $flt['options'] : array();
				$html .= '<span class="wenpai-filter">';
				$html .= '<select name="' . esc_attr( $fname ) . '"' . ( '' !== $flbl ? ' aria-label="' . esc_attr( $flbl ) . '"' : '' ) . '>';
				foreach ( $opts as $ok => $ol ) {
					if ( ! is_scalar( $ok ) || ! is_scalar( $ol ) ) {
						continue;
					}
					$html .= '<option value="' . esc_attr( (string) $ok ) . '"' . selected( $fval, (string) $ok, false ) . '>' . esc_html( (string) $ol ) . '</option>';
				}
				$html .= '</select></span>';
			}
			$html .= self::button_html(
				array(
					'label'   => $submit,
					'type'    => 'submit',
					'variant' => 'secondary',
					'size'    => 'sm',
				)
			);
			if ( '' !== $reset ) {
				$html .= self::button_html(
					array(
						'label'   => $rlbl,
						'href'    => $reset,
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				);
			}
			if ( '' !== $count ) {
				$html .= '<span class="wenpai-list-bar__count">' . esc_html( $count ) . '</span>';
			}
			return $html . '</form>';
		}
	}
}
