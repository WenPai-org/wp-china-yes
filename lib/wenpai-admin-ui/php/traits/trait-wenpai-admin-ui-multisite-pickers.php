<?php
/**
 * Structured multisite lock picker and canonical checkgroup helpers (kit 0.17.0).
 *
 * Keeps consumer plugins 100% closed-kit without hand-writing .wenpai-checkgroup
 * or lock-checkbox markup.
 *
 * @package Wenpai_Admin_UI
 * @since   0.17.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Multisite_Pickers', false ) ) {
	/**
	 * Multisite option lock picker and canonical checkgroup wrapper.
	 */
	trait Wenpai_Admin_UI_Multisite_Pickers {

		/**
		 * Echo a kit-native grouped multisite lock picker.
		 *
		 * @param array $args Picker options. See multisite_lock_picker_html().
		 * @return void
		 */
		public static function multisite_lock_picker( array $args = array() ) {
			self::emit( self::multisite_lock_picker_html( $args ) );
		}

		/**
		 * Return kit-native grouped multisite lock picker markup.
		 *
		 * @param array $args {
		 *     Lock picker options.
		 *
		 *     @type string $id                 Container id attribute. Default 'wenpai-ms-lock-picker'.
		 *     @type string $name               Checkbox input name (e.g. 'wpavatar_network_controlled_options[]').
		 *                                      Default '_wenpai_locked_keys[]'.
		 *     @type array  $items              Map of key => string label OR key => array{label, group?, meta?, disabled?}.
		 *     @type array  $selected           List of currently selected string keys.
		 *     @type string $search_placeholder Search input placeholder. Default 「筛选配置项名称或分组」.
		 *     @type array  $presets            Optional list of array{id?, label, keys?: string[], mode?: 'all'|'none'}.
		 *                                      Default adds 「全选」 and 「清空」. Pass empty array to hide presets.
		 *     @type bool   $default_presets    Whether to append default 「全选」/「清空」 when custom presets omit them. Default true.
		 *     @type int    $columns            Grid column count (1-3). Default 2.
		 *     @type bool   $disabled           Disable all checkboxes and presets. Default false.
		 *     @type string $empty_text         Empty search result copy. Default 「没有匹配的配置项」.
		 *     @type string $class              Extra container classes.
		 *     @type array  $attrs              Extra container attributes.
		 * }
		 * @return string
		 */
		public static function multisite_lock_picker_html( array $args = array() ): string {
			$args = self::args( $args, 'Wenpai_Admin_UI::multisite_lock_picker' );

			$id   = isset( $args['id'] ) && '' !== trim( (string) $args['id'] )
				? trim( (string) $args['id'] )
				: 'wenpai-ms-lock-picker';
			$name = isset( $args['name'] ) && '' !== trim( (string) $args['name'] )
				? trim( (string) $args['name'] )
				: '_wenpai_locked_keys[]';
			if ( '[]' !== substr( $name, -2 ) ) {
				$name .= '[]';
			}

			$items    = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$selected = isset( $args['selected'] ) && is_array( $args['selected'] )
				? array_map( 'strval', $args['selected'] )
				: array();
			$sel_map  = array_fill_keys( $selected, true );

			$placeholder = isset( $args['search_placeholder'] ) && '' !== trim( (string) $args['search_placeholder'] )
				? (string) $args['search_placeholder']
				: '筛选配置项名称或分组';
			$empty_text  = isset( $args['empty_text'] ) && '' !== trim( (string) $args['empty_text'] )
				? (string) $args['empty_text']
				: '没有匹配的配置项';
			$disabled    = ! empty( $args['disabled'] );
			$columns     = isset( $args['columns'] ) ? max( 1, min( 3, (int) $args['columns'] ) ) : 2;

			$groups         = array();
			$total          = 0;
			$selected_count = 0;

			foreach ( $items as $raw_key => $item ) {
				$key = trim( (string) $raw_key );
				if ( '' === $key ) {
					continue;
				}
				if ( is_array( $item ) ) {
					$label         = isset( $item['label'] ) ? (string) $item['label'] : $key;
					$group_name    = isset( $item['group'] ) ? trim( (string) $item['group'] ) : '';
					$meta          = isset( $item['meta'] ) ? trim( (string) $item['meta'] ) : '';
					$item_disabled = $disabled || ! empty( $item['disabled'] );
				} else {
					$label         = (string) $item;
					$group_name    = '';
					$meta          = '';
					$item_disabled = $disabled;
				}

				$is_checked = isset( $sel_map[ $key ] );
				if ( $is_checked ) {
					++$selected_count;
				}
				++$total;

				if ( ! isset( $groups[ $group_name ] ) ) {
					$groups[ $group_name ] = array();
				}
				$groups[ $group_name ][] = array(
					'key'      => $key,
					'label'    => $label,
					'group'    => $group_name,
					'meta'     => $meta,
					'checked'  => $is_checked,
					'disabled' => $item_disabled,
				);
			}

			$presets = self::ms_resolve_lock_presets( $args );

			$wrap_class = self::classes(
				array(
					'wenpai-lock-picker',
					2 !== $columns ? 'wenpai-lock-picker--cols-' . $columns : '',
					$disabled ? 'is-disabled' : '',
					self::extra_class( $args ),
				)
			);

			$html = '<div class="' . esc_attr( $wrap_class ) . '"'
				. ' id="' . esc_attr( $id ) . '"'
				. ' data-wenpai-lock-picker'
				. ' data-wenpai-lock-total="' . esc_attr( (string) $total ) . '"'
				. self::extra_attrs( $args, array( 'id', 'data-wenpai-lock-picker', 'data-wenpai-lock-total' ) )
				. '>';

			if ( ! $disabled ) {
				$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="" />';
			}

			$html .= '<div class="wenpai-lock-picker__bar">';
			$html .= '<div class="wenpai-lock-picker__search-wrap">';
			$html .= '<input type="search" class="wenpai-lock-picker__search"'
				. ' data-wenpai-lock-search'
				. ' placeholder="' . esc_attr( $placeholder ) . '"'
				. ' aria-label="' . esc_attr( $placeholder ) . '" />';
			$html .= '</div>';
			$html .= '<span class="wenpai-lock-picker__count" data-wenpai-lock-count aria-live="polite">'
				. esc_html( $selected_count . ' / ' . $total )
				. '</span>';

			if ( array() !== $presets ) {
				$html .= '<div class="wenpai-lock-picker__presets">';
				foreach ( $presets as $preset ) {
					$p_label = isset( $preset['label'] ) ? trim( (string) $preset['label'] ) : '';
					if ( '' === $p_label ) {
						continue;
					}
					$p_mode = isset( $preset['mode'] ) ? strtolower( trim( (string) $preset['mode'] ) ) : '';
					if ( 'all' === $p_mode || 'none' === $p_mode ) {
						$p_attr = ' data-wenpai-lock-preset="' . esc_attr( $p_mode ) . '"';
					} else {
						$p_keys = isset( $preset['keys'] ) && is_array( $preset['keys'] )
							? array_values( array_map( 'strval', $preset['keys'] ) )
							: array();
						$json   = wp_json_encode( $p_keys );
						$p_attr = ' data-wenpai-lock-preset="keys" data-keys="' . esc_attr( is_string( $json ) ? $json : '[]' ) . '"';
					}
					$p_id_attr = isset( $preset['id'] ) && '' !== trim( (string) $preset['id'] )
						? ' data-preset-id="' . esc_attr( trim( (string) $preset['id'] ) ) . '"'
						: '';
					$html     .= '<button type="button" class="btn btn-secondary btn-sm wenpai-lock-picker__preset"'
						. $p_attr
						. $p_id_attr
						. ( $disabled ? ' disabled="disabled"' : '' )
						. '>' . esc_html( $p_label ) . '</button>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';

			$has_named_groups = count( $groups ) > 1 || ( 1 === count( $groups ) && '' !== (string) key( $groups ) );
			$html            .= '<div class="wenpai-lock-picker__groups">';
			foreach ( $groups as $group_name => $group_items ) {
				$display_group = '' !== $group_name ? $group_name : ( $has_named_groups ? '其他' : '' );
				$html         .= '<div class="wenpai-lock-picker__group" data-wenpai-lock-group="' . esc_attr( $display_group ) . '">';
				if ( '' !== $display_group ) {
					$html .= '<div class="wenpai-lock-picker__group-title">' . esc_html( $display_group ) . '</div>';
				}
				$html .= '<div class="wenpai-lock-picker__grid">';
				foreach ( $group_items as $entry ) {
					$search_tokens = strtolower(
						trim(
							implode(
								' ',
								array(
									$entry['key'],
									$entry['label'],
									$display_group,
									$entry['meta'],
								)
							)
						)
					);
					$item_cls      = self::classes(
						array(
							'wenpai-lock-picker__item',
							$entry['checked'] ? 'is-checked' : '',
							$entry['disabled'] ? 'is-disabled' : '',
						)
					);

					$html .= '<label class="' . esc_attr( $item_cls ) . '" data-wenpai-lock-item data-search="' . esc_attr( $search_tokens ) . '">';
					$html .= '<input type="checkbox" class="wenpai-lock-picker__input"'
						. ' name="' . esc_attr( $name ) . '"'
						. ' value="' . esc_attr( $entry['key'] ) . '"'
						. ( $entry['checked'] ? ' checked="checked"' : '' )
						. ( $entry['disabled'] ? ' disabled="disabled" aria-disabled="true"' : '' )
						. ' />';
					$html .= '<span class="wenpai-lock-picker__body">';
					$html .= '<span class="wenpai-lock-picker__label">' . esc_html( $entry['label'] ) . '</span>';
					if ( '' !== $entry['meta'] ) {
						$html .= '<span class="wenpai-lock-picker__meta">' . esc_html( $entry['meta'] ) . '</span>';
					}
					$html .= '</span></label>';
				}
				$html .= '</div></div>';
			}
			$html .= '</div>';

			$html .= '<p class="wenpai-lock-picker__empty" data-wenpai-lock-empty hidden>' . esc_html( $empty_text ) . '</p>';
			$html .= '</div>';

			return $html;
		}

		/**
		 * Echo a canonical .wenpai-checkgroup checkbox list matching kit CSS/JS contracts.
		 *
		 * @param array $args Checkgroup options. See checkgroup_html().
		 * @return void
		 */
		public static function checkgroup( array $args = array() ) {
			self::emit( self::checkgroup_html( $args ) );
		}

		/**
		 * Return canonical .wenpai-checkgroup markup matching kit CSS and JS handlers.
		 *
		 * @param array $args {
		 *     Checkgroup options.
		 *
		 *     @type string $name           Checkbox input name. Default 'items[]'.
		 *     @type array  $items          Map of value => label OR value => array{label, meta?, desc?, desc_html?, media_html?, disabled?}.
		 *                                  Accepts alias 'choices'.
		 *     @type array  $selected       List of selected string values. Accepts alias 'value'.
		 *     @type string $id             Optional container id.
		 *     @type string $count_template Counter format string. Default 「已选 %1$d / %2$d」.
		 *     @type string $all_label      Select-all button text. Default 「全选」.
		 *     @type string $none_label     Clear button text. Default 「清空」.
		 *     @type bool   $disabled       Disable all checkboxes and action buttons. Default false.
		 *     @type string $class          Extra container classes.
		 *     @type array  $attrs          Extra container attributes.
		 * }
		 * @return string
		 */
		public static function checkgroup_html( array $args = array() ): string {
			$args = self::args( $args, 'Wenpai_Admin_UI::checkgroup' );

			$name = isset( $args['name'] ) && '' !== trim( (string) $args['name'] )
				? trim( (string) $args['name'] )
				: 'items[]';
			if ( '[]' !== substr( $name, -2 ) ) {
				$name .= '[]';
			}

			$items = array();
			if ( isset( $args['items'] ) && is_array( $args['items'] ) ) {
				$items = $args['items'];
			} elseif ( isset( $args['choices'] ) && is_array( $args['choices'] ) ) {
				$items = $args['choices'];
			}

			$raw_selected = array();
			if ( isset( $args['selected'] ) && is_array( $args['selected'] ) ) {
				$raw_selected = $args['selected'];
			} elseif ( isset( $args['value'] ) && is_array( $args['value'] ) ) {
				$raw_selected = $args['value'];
			}
			$sel_map = array_fill_keys( array_map( 'strval', $raw_selected ), true );

			$count_tpl  = isset( $args['count_template'] ) && '' !== (string) $args['count_template']
				? (string) $args['count_template']
				: '已选 %1$d / %2$d';
			$all_label  = isset( $args['all_label'] ) && '' !== (string) $args['all_label']
				? (string) $args['all_label']
				: '全选';
			$none_label = isset( $args['none_label'] ) && '' !== (string) $args['none_label']
				? (string) $args['none_label']
				: '清空';
			$disabled   = ! empty( $args['disabled'] );

			$total = count( $items );
			$sel   = 0;
			foreach ( $items as $k => $item ) {
				if ( isset( $sel_map[ (string) $k ] ) ) {
					++$sel;
				}
			}

			$wrap_class = self::classes( array( 'wenpai-checkgroup', self::extra_class( $args ) ) );
			$id_attr    = self::id_attr( $args, 'id' );

			$html  = '<div class="' . esc_attr( $wrap_class ) . '"'
				. $id_attr
				. ' data-wenpai-checkgroup'
				. ' data-wenpai-count-total="' . esc_attr( (string) $total ) . '"'
				. self::extra_attrs( $args, array( 'id', 'data-wenpai-checkgroup', 'data-wenpai-count-total' ) )
				. '>';
			$html .= '<div class="wenpai-checkgroup__head">'
				. '<span class="wenpai-checkgroup__count" data-wenpai-count-template="' . esc_attr( $count_tpl ) . '">'
				. esc_html( sprintf( $count_tpl, $sel, $total ) )
				. '</span>'
				. '<span class="wenpai-checkgroup__acts">'
				. '<button type="button" data-wenpai-cg-all' . ( $disabled ? ' disabled="disabled"' : '' ) . '>' . esc_html( $all_label ) . '</button>'
				. '<button type="button" data-wenpai-cg-none' . ( $disabled ? ' disabled="disabled"' : '' ) . '>' . esc_html( $none_label ) . '</button>'
				. '</span></div>';

			if ( ! $disabled ) {
				$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="" />';
			}

			$html .= '<ul class="wenpai-checkgroup__list">';
			foreach ( $items as $k => $item ) {
				$val           = (string) $k;
				$label         = $val;
				$meta          = '';
				$media         = '';
				$desc          = '';
				$item_disabled = $disabled;

				if ( is_array( $item ) ) {
					$label         = isset( $item['label'] ) ? (string) $item['label'] : $val;
					$meta          = isset( $item['meta'] ) ? (string) $item['meta'] : '';
					$media         = isset( $item['media_html'] ) && '' !== (string) $item['media_html']
						? self::kses( (string) $item['media_html'], 'logo' )
						: '';
					$desc          = isset( $item['desc_html'] ) && '' !== (string) $item['desc_html']
						? self::kses( (string) $item['desc_html'], 'control' )
						: ( isset( $item['desc'] ) && '' !== (string) $item['desc'] ? esc_html( (string) $item['desc'] ) : '' );
					$item_disabled = $disabled || ! empty( $item['disabled'] );
				} else {
					$label = (string) $item;
				}

				$is_checked = isset( $sel_map[ $val ] );
				$html      .= '' !== $desc ? '<li class="has-desc">' : '<li>';
				$html      .= '<label class="chk">'
					. '<input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"'
					. ( $is_checked ? ' checked="checked"' : '' )
					. ( $item_disabled ? ' disabled="disabled" aria-disabled="true"' : '' )
					. ' />'
					. ( '' !== $media ? '<span class="wenpai-checkgroup__media">' . $media . '</span>' : '' )
					. '<span class="wenpai-checkgroup__text">' . esc_html( $label ) . '</span>'
					. ( '' !== $meta ? '<span class="wenpai-checkgroup__meta">' . esc_html( $meta ) . '</span>' : '' )
					. '</label>';
				if ( '' !== $desc ) {
					$html .= '<div class="wenpai-checkgroup__desc">' . $desc . '</div>';
				}
				$html .= '</li>';
			}
			$html .= '</ul></div>';

			return $html;
		}

		/**
		 * Normalize lock picker preset definitions, adding default 全选 / 清空 unless suppressed.
		 *
		 * @param array $args Picker args.
		 * @return array<int, array<string, mixed>>
		 */
		private static function ms_resolve_lock_presets( array $args ): array {
			$defaults = array(
				array(
					'id'    => 'all',
					'label' => '全选',
					'mode'  => 'all',
				),
				array(
					'id'    => 'none',
					'label' => '清空',
					'mode'  => 'none',
				),
			);

			if ( ! array_key_exists( 'presets', $args ) || ! is_array( $args['presets'] ) ) {
				return $defaults;
			}
			if ( array() === $args['presets'] ) {
				return array();
			}

			$list        = array();
			$has_all     = false;
			$has_none    = false;
			$add_default = ! array_key_exists( 'default_presets', $args ) || ! empty( $args['default_presets'] );

			foreach ( $args['presets'] as $preset ) {
				if ( ! is_array( $preset ) ) {
					continue;
				}
				$mode = isset( $preset['mode'] ) ? strtolower( trim( (string) $preset['mode'] ) ) : '';
				if ( 'all' === $mode ) {
					$has_all = true;
				} elseif ( 'none' === $mode ) {
					$has_none = true;
				}
				$list[] = $preset;
			}

			if ( $add_default ) {
				if ( ! $has_all ) {
					$list[] = $defaults[0];
				}
				if ( ! $has_none ) {
					$list[] = $defaults[1];
				}
			}

			return $list;
		}

		/**
		 * Whether the current user has Super Admin network management privileges.
		 *
		 * @return bool
		 */
		private static function ms_can_manage_network(): bool {
			if ( function_exists( 'is_super_admin' ) ) {
				return (bool) is_super_admin();
			}
			if ( function_exists( 'current_user_can' ) ) {
				return (bool) current_user_can( 'manage_network_options' );
			}
			return false;
		}

		/**
		 * Validate and escape an admin/http(s) URL, rejecting dangerous schemes.
		 *
		 * Allows http(s) URLs and safe relative admin paths; blocks javascript:/data:/protocol-relative URLs.
		 *
		 * @param string $url Raw URL.
		 * @return string Escaped safe URL, or empty string.
		 */
		private static function ms_safe_url( string $url ): string {
			$url = trim( preg_replace( '/[\x00-\x20\x7F]+/', '', $url ) );
			if ( '' === $url || 0 === strpos( $url, '//' ) ) {
				return '';
			}
			if ( preg_match( '#^https?://#i', $url ) ) {
				return esc_url( $url );
			}
			// Relative path without a scheme before the first '/', '?', or '#'.
			$first_delim = strcspn( $url, '/?#' );
			$prefix      = substr( $url, 0, $first_delim );
			if ( false !== strpos( $prefix, ':' ) ) {
				return '';
			}
			return esc_url( $url );
		}
	}
}
