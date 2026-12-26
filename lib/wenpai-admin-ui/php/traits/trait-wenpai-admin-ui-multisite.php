<?php
/**
 * Unified 4.0 Multisite UI primitives (MULTISITE-STD-2026-20 §2.3).
 *
 * Provides compact, low-density, zero-inline-style helpers for Network Admin
 * and Subsite Admin settings screens: quiet scope strip, field provenance badge,
 * network lock toggle, and hide-subsite-menu field/row switch.
 *
 * @package Wenpai_Admin_UI
 * @since   0.16.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Multisite', false ) ) {
	/**
	 * Multisite scope strip, provenance badges, lock checkbox, and hide-menu toggle.
	 */
	trait Wenpai_Admin_UI_Multisite {

		/**
		 * Echo the compact multisite scope strip.
		 *
		 * @param array $args Scope strip options. See multisite_scope_banner_html().
		 * @return void
		 */
		public static function multisite_scope_banner( array $args = array() ) {
			self::emit( self::multisite_scope_banner_html( $args ) );
		}

		/**
		 * Return quiet, compact inline multisite scope strip markup.
		 *
		 * @param array $args {
		 *     Scope strip options.
		 *
		 *     @type string $scope              'network' or 'site'. Auto-detects is_network_admin() when omitted.
		 *     @type string $title              Optional strip title override.
		 *     @type string $desc               Optional short secondary description.
		 *     @type int    $locked_count       Optional count of network-locked fields (site scope summary).
		 *     @type int    $inherited_count    Optional count of inherited fields (site scope summary).
		 *     @type string $network_url        Optional Network Admin settings URL shown to Super Admins.
		 *     @type string $network_label      Optional jump link label. Default 「前往网络设置」.
		 *     @type bool   $can_manage_network Explicit Super Admin capability flag. Auto-detected when omitted.
		 *     @type string $icon               Optional Wenpai_Admin_Icons name.
		 *     @type string $class              Extra CSS classes.
		 *     @type array  $attrs              Extra HTML attributes.
		 * }
		 * @return string
		 */
		public static function multisite_scope_banner_html( array $args = array() ): string {
			$args = self::args( $args, 'Wenpai_Admin_UI::multisite_scope_banner' );

			if ( isset( $args['scope'] ) && '' !== (string) $args['scope'] ) {
				$raw_scope = strtolower( trim( (string) $args['scope'] ) );
				$scope     = 'network' === $raw_scope ? 'network' : 'site';
			} else {
				$scope = ( function_exists( 'is_network_admin' ) && is_network_admin() ) ? 'network' : 'site';
			}

			$is_network = 'network' === $scope;
			$title      = isset( $args['title'] ) && '' !== trim( (string) $args['title'] )
				? (string) $args['title']
				: ( $is_network ? '全网默认策略' : '当前子站配置' );

			$desc = '';
			if ( array_key_exists( 'desc', $args ) ) {
				$desc = (string) $args['desc'];
			} elseif ( $is_network ) {
				$desc = '此处保存为全网默认值，下方勾选锁定项后子站不可修改。';
			} else {
				$locked_n    = isset( $args['locked_count'] ) ? max( 0, (int) $args['locked_count'] ) : 0;
				$inherited_n = isset( $args['inherited_count'] ) ? max( 0, (int) $args['inherited_count'] ) : 0;
				$parts       = array();
				if ( $locked_n > 0 ) {
					$parts[] = sprintf( '已锁定 %d 项', $locked_n );
				}
				if ( $inherited_n > 0 ) {
					$parts[] = sprintf( '继承网络默认 %d 项', $inherited_n );
				}
				$desc = implode( ' · ', $parts );
			}

			$icon_name = isset( $args['icon'] ) && '' !== (string) $args['icon']
				? (string) $args['icon']
				: ( $is_network ? 'server' : 'info' );
			$icon_svg  = self::icon_svg( $icon_name );

			$can_net = array_key_exists( 'can_manage_network', $args )
				? ! empty( $args['can_manage_network'] )
				: self::ms_can_manage_network();

			$net_url   = isset( $args['network_url'] ) ? trim( (string) $args['network_url'] ) : '';
			$net_label = isset( $args['network_label'] ) && '' !== trim( (string) $args['network_label'] )
				? (string) $args['network_label']
				: '网络设置';

			$class = self::classes(
				array(
					'wenpai-ms-scope',
					$is_network ? 'is-network' : 'is-site',
					self::extra_class( $args ),
				)
			);

			$html  = '<div class="' . esc_attr( $class ) . '" role="status" data-wenpai-ms-scope="' . esc_attr( $scope ) . '"' . self::extra_attrs( $args, array( 'role', 'data-wenpai-ms-scope' ) ) . '>';
			$html .= '<div class="wenpai-ms-scope__body">';
			if ( '' !== $icon_svg ) {
				$html .= '<span class="wenpai-ms-scope__ico" aria-hidden="true">' . $icon_svg . '</span>';
			}
			$html .= '<span class="wenpai-ms-scope__title">' . esc_html( $title ) . '</span>';
			if ( '' !== $desc ) {
				$html .= '<span class="wenpai-ms-scope__desc">' . esc_html( $desc ) . '</span>';
			}
			$html .= '</div>';

			if ( ! $is_network && $can_net && '' !== $net_url ) {
				$safe_url = self::ms_safe_url( $net_url );
				if ( '' !== $safe_url ) {
					$html .= '<a class="wenpai-ms-scope__link" href="' . $safe_url . '">' . esc_html( $net_label ) . '</a>';
				}
			}

			$html .= '</div>';
			return $html;
		}

		/**
		 * Echo a compact field provenance badge (with optional inline reset button for site_override).
		 *
		 * @param string $source One of: constant, network_locked, network_default, site_override.
		 * @param array  $opts   Badge options. See field_provenance_badge_html().
		 * @return void
		 */
		public static function field_provenance_badge( string $source, array $opts = array() ) {
			self::emit( self::field_provenance_badge_html( $source, $opts ) );
		}

		/**
		 * Return compact field provenance badge markup.
		 *
		 * @param string $source Provenance source key: constant|network_locked|network_default|site_override.
		 * @param array  $opts   {
		 *     Optional display and reset-button options.
		 *
		 *     @type string $label        Optional label text override.
		 *     @type string $field_key    Field key attached to optional reset button data attribute.
		 *     @type bool   $reset_button Render a compact reset button when $source is 'site_override'.
		 *     @type string $reset_label  Reset button text. Default 「恢复继承」.
		 *     @type string $reset_action Optional action name in data-wenpai-ms-reset-action.
		 *     @type string $reset_nonce  Optional nonce in data-wenpai-ms-reset-nonce.
		 *     @type array  $reset_attrs  Optional extra HTML attributes on the reset button.
		 *     @type string $class        Extra CSS class on the badge or wrapper.
		 *     @type array  $attrs        Extra HTML attributes on the badge or wrapper.
		 * }
		 * @return string
		 */
		public static function field_provenance_badge_html( string $source, array $opts = array() ): string {
			$key = strtolower( trim( $source ) );
			$map = array(
				'constant'        => array(
					'label' => '由 wp-config.php 锁定',
					'state' => 'warn',
				),
				'network_locked'  => array(
					'label' => '由网络管理员锁定',
					'state' => 'warn',
				),
				'network_default' => array(
					'label' => '继承网络默认',
					'state' => 'mute',
				),
				'site_override'   => array(
					'label' => '本子站已覆盖',
					'state' => '',
				),
			);

			if ( ! isset( $map[ $key ] ) ) {
				return '';
			}

			$label = isset( $opts['label'] ) && '' !== trim( (string) $opts['label'] )
				? (string) $opts['label']
				: $map[ $key ]['label'];

			$reset_action = isset( $opts['reset_action'] ) ? trim( (string) $opts['reset_action'] ) : '';
			$reset_attrs  = isset( $opts['reset_attrs'] ) && is_array( $opts['reset_attrs'] ) ? $opts['reset_attrs'] : array();
			$show_reset   = 'site_override' === $key
				&& ( ! empty( $opts['reset_button'] ) || '' !== $reset_action || array() !== $reset_attrs );

			$badge_class = self::classes(
				array(
					'wenpai-ms-badge',
					'wenpai-ms-badge--' . $key,
					$show_reset ? '' : self::extra_class( $opts ),
				)
			);

			$pill_attrs = array(
				'data-wenpai-provenance' => $key,
			);
			if ( ! $show_reset && isset( $opts['attrs'] ) && is_array( $opts['attrs'] ) ) {
				$pill_attrs = array_merge( $opts['attrs'], $pill_attrs );
			}

			$pill = self::pill_html(
				array(
					'text'  => $label,
					'state' => $map[ $key ]['state'],
					'class' => $badge_class,
					'attrs' => $pill_attrs,
				)
			);

			if ( ! $show_reset ) {
				return $pill;
			}

			$reset_label = isset( $opts['reset_label'] ) && '' !== trim( (string) $opts['reset_label'] )
				? (string) $opts['reset_label']
				: '恢复继承';
			$btn_attrs   = array(
				'data-wenpai-ms-reset' => '1',
			);
			if ( isset( $opts['field_key'] ) && '' !== trim( (string) $opts['field_key'] ) ) {
				$btn_attrs['data-wenpai-ms-reset-key'] = trim( (string) $opts['field_key'] );
			}
			if ( '' !== $reset_action ) {
				$btn_attrs['data-wenpai-ms-reset-action'] = $reset_action;
			}
			if ( isset( $opts['reset_nonce'] ) && '' !== trim( (string) $opts['reset_nonce'] ) ) {
				$btn_attrs['data-wenpai-ms-reset-nonce'] = trim( (string) $opts['reset_nonce'] );
			}
			foreach ( $reset_attrs as $rk => $rv ) {
				$rk_str = (string) $rk;
				if ( '' !== $rk_str && ! isset( $btn_attrs[ $rk_str ] ) ) {
					$btn_attrs[ $rk_str ] = $rv;
				}
			}

			$btn_attr_str = self::extra_attrs( array( 'attrs' => $btn_attrs ), array( 'type', 'class' ) );
			$reset_btn    = '<button type="button" class="wenpai-ms-reset"' . $btn_attr_str . '>' . esc_html( $reset_label ) . '</button>';

			$wrap_class = self::classes( array( 'wenpai-ms-provenance', self::extra_class( $opts ) ) );
			$wrap_attrs = self::extra_attrs( $opts, array( 'data-wenpai-provenance' ) );

			return '<span class="' . esc_attr( $wrap_class ) . '" data-wenpai-provenance="' . esc_attr( $key ) . '"' . $wrap_attrs . '>' . $pill . $reset_btn . '</span>';
		}

		/**
		 * Echo a lightweight inline network-lock checkbox for Network Admin rows.
		 *
		 * @param string $field_key  Field key to lock network-wide.
		 * @param bool   $locked     Whether currently locked.
		 * @param string $input_name Checkbox input name. Default '_wenpai_locked_keys[]'.
		 * @param array  $opts       Optional label/id/disabled/class/attrs overrides.
		 * @return void
		 */
		public static function network_lock_toggle( string $field_key, bool $locked, string $input_name = '_wenpai_locked_keys[]', array $opts = array() ) {
			self::emit( self::network_lock_toggle_html( $field_key, $locked, $input_name, $opts ) );
		}

		/**
		 * Return lightweight inline network-lock checkbox markup for Network Admin rows.
		 *
		 * @param string $field_key  Field key to lock network-wide.
		 * @param bool   $locked     Whether currently locked.
		 * @param string $input_name Checkbox input name. Default '_wenpai_locked_keys[]'.
		 * @param array  $opts       {
		 *     Optional overrides.
		 *
		 *     @type string $label    Checkbox label. Default 「锁定全网」.
		 *     @type string $id       Explicit checkbox id attribute.
		 *     @type bool   $disabled Whether checkbox is disabled.
		 *     @type string $class    Extra CSS classes on label wrapper.
		 *     @type array  $attrs    Extra HTML attributes on label wrapper.
		 * }
		 * @return string
		 */
		public static function network_lock_toggle_html( string $field_key, bool $locked, string $input_name = '_wenpai_locked_keys[]', array $opts = array() ): string {
			$clean_key = trim( $field_key );
			if ( '' === $clean_key ) {
				return '';
			}
			$name = '' !== trim( $input_name ) ? trim( $input_name ) : '_wenpai_locked_keys[]';

			$safe_id_slug = sanitize_key( str_replace( array( '.', '/', ':' ), '-', $clean_key ) );
			$id           = isset( $opts['id'] ) && '' !== trim( (string) $opts['id'] )
				? trim( (string) $opts['id'] )
				: 'wenpai-ms-lock-' . ( '' !== $safe_id_slug ? $safe_id_slug : substr( md5( $clean_key ), 0, 8 ) );

			$label    = isset( $opts['label'] ) && '' !== trim( (string) $opts['label'] )
				? (string) $opts['label']
				: '锁定全网';
			$disabled = ! empty( $opts['disabled'] );

			$wrap_class = self::classes(
				array(
					'wenpai-ms-lock-toggle',
					$disabled ? 'is-disabled' : '',
					self::extra_class( $opts ),
				)
			);

			$input = '<input type="checkbox" class="wenpai-ms-lock-toggle__input"'
				. ' id="' . esc_attr( $id ) . '"'
				. ' name="' . esc_attr( $name ) . '"'
				. ' value="' . esc_attr( $clean_key ) . '"'
				. ' data-wenpai-ms-lock-key="' . esc_attr( $clean_key ) . '"'
				. ( $locked ? ' checked="checked"' : '' )
				. ( $disabled ? ' disabled="disabled" aria-disabled="true"' : '' )
				. ' />';

			return '<label class="' . esc_attr( $wrap_class ) . '" for="' . esc_attr( $id ) . '"' . self::extra_attrs( $opts, array( 'for' ) ) . '>'
				. $input
				. '<span class="wenpai-ms-lock-toggle__label">' . esc_html( $label ) . '</span>'
				. '</label>';
		}

		/**
		 * Echo the standard Network Admin toggle for hiding subsite plugin menus.
		 *
		 * @param array $args Toggle options. See network_hide_subsite_menu_row_html().
		 * @return void
		 */
		public static function network_hide_subsite_menu_row( array $args = array() ) {
			self::emit( self::network_hide_subsite_menu_row_html( $args ) );
		}

		/**
		 * Return standard Network Admin toggle markup for hiding the plugin menu from subsite admins.
		 *
		 * Defaults to 'field' layout matching Settings::field() (.field.wenpai-field--toggle.wenpai-field--center)
		 * so the switch aligns on the exact same horizontal rail as sibling settings fields with no rogue icon
		 * and explanation tucked into a ? tip popover. Pass 'layout' => 'row' inside pure UI::row() list cards.
		 *
		 * @param array $args {
		 *     Toggle options.
		 *
		 *     @type string $layout     'field' (default) or 'row'.
		 *     @type string $name       Input name. Default '_wenpai_hide_subsite_menu'.
		 *     @type string $id         Checkbox id. Default 'wenpai-hide-subsite-menu'.
		 *     @type bool   $checked    Whether hidden for subsite admins. Accepts alias 'enabled'. Default false.
		 *     @type bool   $disabled   Whether switch is disabled. Default false.
		 *     @type string $title      Row title. Default 「对子站管理员隐藏本插件后台菜单」.
		 *     @type string $desc       Help text (tucked into ? tip in 'field' layout; inline desc in 'row' layout).
		 *     @type string $on         Switch on-state text. Default 「已隐藏」.
		 *     @type string $off        Switch off-state text. Default 「可见」.
		 *     @type string $value      Checked submit value. Default '1'.
		 *     @type string $off_value  Unchecked hidden sentinel value. Default '0'.
		 *     @type string $icon       Optional icon name (used only in 'row' layout). Default 'eye'.
		 *     @type string $icon_style Icon style in 'row' layout. Default 'bare'.
		 *     @type string $tip        Optional explicit ? popover tip text override.
		 *     @type string $tip_html   Optional explicit ? popover tip HTML override (kses post).
		 *     @type string $class      Extra container classes.
		 *     @type array  $attrs      Extra container attributes.
		 * }
		 * @return string
		 */
		public static function network_hide_subsite_menu_row_html( array $args = array() ): string {
			$args = self::args( $args, 'Wenpai_Admin_UI::network_hide_subsite_menu_row' );

			$raw_layout = isset( $args['layout'] ) ? strtolower( trim( (string) $args['layout'] ) ) : 'field';
			$layout     = 'row' === $raw_layout ? 'row' : 'field';

			$name      = isset( $args['name'] ) && '' !== trim( (string) $args['name'] )
				? trim( (string) $args['name'] )
				: '_wenpai_hide_subsite_menu';
			$id        = isset( $args['id'] ) && '' !== trim( (string) $args['id'] )
				? trim( (string) $args['id'] )
				: 'wenpai-hide-subsite-menu';
			$checked   = array_key_exists( 'checked', $args )
				? ! empty( $args['checked'] )
				: ! empty( $args['enabled'] );
			$disabled  = ! empty( $args['disabled'] );
			$value     = array_key_exists( 'value', $args ) ? (string) $args['value'] : '1';
			$off_value = array_key_exists( 'off_value', $args ) ? (string) $args['off_value'] : '0';

			$title = isset( $args['title'] ) && '' !== trim( (string) $args['title'] )
				? (string) $args['title']
				: '对子站管理员隐藏本插件后台菜单';
			$desc  = array_key_exists( 'desc', $args )
				? (string) $args['desc']
				: '开启后，子站管理员将看不到本插件菜单，超级管理员仍可见。';

			$on_text  = array_key_exists( 'on', $args ) ? (string) $args['on'] : '已隐藏';
			$off_text = array_key_exists( 'off', $args ) ? (string) $args['off'] : '可见';

			$title_id = $id . '-title';
			$tip_id   = $id . '-tip';
			$desc_id  = '' !== $desc ? ( 'field' === $layout ? $tip_id : $id . '-desc' ) : '';

			$has_custom_tip = ( isset( $args['tip_html'] ) && '' !== (string) $args['tip_html'] )
				|| ( isset( $args['tip'] ) && '' !== (string) $args['tip'] );
			if ( 'field' === $layout && $has_custom_tip ) {
				$desc_id = $tip_id;
			}

			$switch  = '<span class="wenpai-switch">';
			$switch .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $off_value ) . '"' . ( $disabled ? ' disabled="disabled"' : '' ) . ' />';
			$switch .= '<input type="checkbox" role="switch" class="wenpai-switch__input"'
				. ' id="' . esc_attr( $id ) . '"'
				. ' name="' . esc_attr( $name ) . '"'
				. ' value="' . esc_attr( $value ) . '"'
				. ' aria-labelledby="' . esc_attr( $title_id ) . '"'
				. ( '' !== $desc_id ? ' aria-describedby="' . esc_attr( $desc_id ) . '"' : '' )
				. ( $checked ? ' checked="checked"' : '' )
				. ( $disabled ? ' disabled="disabled" aria-disabled="true"' : '' )
				. ' />';
			$switch .= '<span class="wenpai-switch__track" aria-hidden="true"></span>';
			if ( '' !== $on_text || '' !== $off_text ) {
				$switch .= '<span class="wenpai-switch__state" aria-hidden="true">'
					. '<span class="wenpai-switch__on">' . esc_html( $on_text ) . '</span>'
					. '<span class="wenpai-switch__off">' . esc_html( $off_text ) . '</span>'
					. '</span>';
			}
			$switch .= '</span>';

			$attrs                                    = isset( $args['attrs'] ) && is_array( $args['attrs'] ) ? $args['attrs'] : array();
			$attrs['data-wenpai-ms-hide-menu']        = '1';
			$attrs['data-wenpai-ms-hide-menu-layout'] = $layout;

			if ( 'row' === $layout ) {
				$row_args = array(
					'icon'         => isset( $args['icon'] ) && '' !== (string) $args['icon'] ? (string) $args['icon'] : 'eye',
					'icon_style'   => isset( $args['icon_style'] ) && '' !== (string) $args['icon_style'] ? (string) $args['icon_style'] : 'bare',
					'title'        => $title,
					'title_id'     => $title_id,
					'desc'         => $desc,
					'control_html' => $switch,
					'class'        => self::classes( array( 'wenpai-ms-hide-menu-row', self::extra_class( $args ) ) ),
					'attrs'        => $attrs,
				);
				if ( '' !== $desc_id ) {
					$row_args['desc_id'] = $desc_id;
				}
				if ( isset( $args['tip'] ) && '' !== (string) $args['tip'] ) {
					$row_args['tip'] = (string) $args['tip'];
				}
				if ( isset( $args['tip_html'] ) && '' !== (string) $args['tip_html'] ) {
					$row_args['tip_html'] = (string) $args['tip_html'];
				}

				return self::row_html( $row_args );
			}

			$tip_html = '';
			if ( $has_custom_tip ) {
				$tip_args = array(
					'id'    => $tip_id,
					'label' => sprintf( '查看「%s」说明', $title ),
				);
				if ( isset( $args['tip_html'] ) && '' !== (string) $args['tip_html'] ) {
					$tip_args['html'] = (string) $args['tip_html'];
				}
				if ( isset( $args['tip'] ) && '' !== (string) $args['tip'] ) {
					$tip_args['text'] = (string) $args['tip'];
				}
				$tip_html = self::tip_html( $tip_args );
			} elseif ( '' !== $desc ) {
				$tip_html = self::tip_html(
					array(
						'id'    => $tip_id,
						'text'  => $desc,
						'label' => sprintf( '查看「%s」说明', $title ),
					)
				);
			}

			$field_class = self::classes(
				array(
					'wenpai-field',
					'wenpai-field--toggle',
					'field',
					'wenpai-field--row',
					'wenpai-field--center',
					'wenpai-ms-hide-menu-row',
					self::extra_class( $args ),
				)
			);

			$attr_args = array( 'attrs' => $attrs );

			return '<div class="' . esc_attr( $field_class ) . '"' . self::extra_attrs( $attr_args ) . '>'
				. '<div class="field-label">'
				. '<label class="wenpai-field__label" for="' . esc_attr( $id ) . '" id="' . esc_attr( $title_id ) . '">' . esc_html( $title ) . '</label>'
				. $tip_html
				. '</div>'
				. '<div class="field-ctl">' . $switch . '</div>'
				. '</div>';
		}
	}
}
