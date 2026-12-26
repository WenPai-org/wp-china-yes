<?php
/**
 * D-54 Help Page opt-in zero-PII telemetry toggle renderer (GROWTH-STD-2026-17).
 *
 * Strictly opt-in (default off) and completely suppressed when white-label or
 * hide_links is active.
 *
 * @package Wenpai_Admin_UI
 * @since   0.16.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Help_Telemetry', false ) ) {
	/**
	 * Internal helper trait used by Wenpai_Admin_UI::help_page_html().
	 */
	trait Wenpai_Admin_UI_Help_Telemetry {

		/**
		 * Render the calm single-row opt-in anonymous usage statistics card for help_page().
		 *
		 * Returns empty string when white-label / hide_links is active.
		 *
		 * @param array  $telemetry   Telemetry toggle configuration.
		 * @param bool   $hide_links  Resolved white-label / hide_links state from help_page().
		 * @param string $caller_slug Optional caller plugin slug.
		 * @return string
		 */
		private static function help_page_telemetry_html( array $telemetry, bool $hide_links, string $caller_slug = '' ): string {
			if ( $hide_links || ! empty( $telemetry['whitelabel'] ) || ! empty( $telemetry['hide_links'] ) ) {
				return '';
			}

			$enabled        = ! empty( $telemetry['enabled'] );
			$option_name    = isset( $telemetry['option_name'] ) && '' !== trim( (string) $telemetry['option_name'] )
				? trim( (string) $telemetry['option_name'] )
				: 'wenpai_telemetry_opt_in';
			$endpoint_label = isset( $telemetry['endpoint_label'] ) && '' !== trim( (string) $telemetry['endpoint_label'] )
				? trim( (string) $telemetry['endpoint_label'] )
				: '';
			if ( '' !== $endpoint_label && preg_match( '/\b(?:updates|license)\.wenpai\.net\b/i', $endpoint_label ) ) {
				$endpoint_label = '';
			}

			$slug_part = '' !== $caller_slug ? sanitize_key( $caller_slug ) : sanitize_key( $option_name );
			$input_id  = isset( $telemetry['id'] ) && '' !== trim( (string) $telemetry['id'] )
				? trim( (string) $telemetry['id'] )
				: 'wenpai-telemetry-opt-in-' . ( '' !== $slug_part ? $slug_part : 'default' );
			$title_id  = $input_id . '-title';
			$desc_id   = $input_id . '-desc';

			$title        = isset( $telemetry['title'] ) && '' !== trim( (string) $telemetry['title'] )
				? (string) $telemetry['title']
				: '匿名使用情况统计';
			$default_desc = '匿名统计版本与功能开关，不采集域名、邮箱、文章或密钥。';
			$raw_desc     = isset( $telemetry['desc'] ) && '' !== trim( (string) $telemetry['desc'] )
				? (string) $telemetry['desc']
				: $default_desc;
			$desc         = (string) preg_replace(
				'/（\s*接收端\s*[：:]\s*(?:https?:\/\/)?(?:updates|license)\.wenpai\.net[^）]*）/u',
				'',
				$raw_desc
			);
			if ( '' === trim( $desc ) || preg_match( '/\b(?:updates|license)\.wenpai\.net\b/i', $desc ) ) {
				$desc = $default_desc;
			}

			$nonce       = isset( $telemetry['nonce'] ) ? trim( (string) $telemetry['nonce'] ) : '';
			$nonce_name  = isset( $telemetry['nonce_name'] ) && '' !== trim( (string) $telemetry['nonce_name'] )
				? trim( (string) $telemetry['nonce_name'] )
				: '_wpnonce';
			$action_url  = isset( $telemetry['action_url'] ) ? trim( (string) $telemetry['action_url'] ) : '';
			$ajax_action = isset( $telemetry['ajax_action'] ) ? trim( (string) $telemetry['ajax_action'] ) : '';
			$disabled    = ! empty( $telemetry['disabled'] );

			$switch  = '<span class="wenpai-switch">';
			$switch .= '<input type="hidden" name="' . esc_attr( $option_name ) . '" value="0"' . ( $disabled ? ' disabled="disabled"' : '' ) . ' />';
			$switch .= '<input type="checkbox" role="switch" class="wenpai-switch__input"'
				. ' id="' . esc_attr( $input_id ) . '"'
				. ' name="' . esc_attr( $option_name ) . '"'
				. ' value="1"'
				. ' aria-labelledby="' . esc_attr( $title_id ) . '"'
				. ' aria-describedby="' . esc_attr( $desc_id ) . '"'
				. ' data-wenpai-telemetry-toggle="1"'
				. ' data-wenpai-telemetry-option="' . esc_attr( $option_name ) . '"'
				. ( '' !== $ajax_action ? ' data-wenpai-telemetry-action="' . esc_attr( $ajax_action ) . '"' : '' )
				. ( '' !== $nonce ? ' data-wenpai-telemetry-nonce="' . esc_attr( $nonce ) . '"' : '' )
				. ( $enabled ? ' checked="checked"' : '' )
				. ( $disabled ? ' disabled="disabled" aria-disabled="true"' : '' )
				. ' />';
			$switch .= '<span class="wenpai-switch__track" aria-hidden="true"></span>';
			$switch .= '<span class="wenpai-switch__state" aria-hidden="true">'
				. '<span class="wenpai-switch__on">已开启</span>'
				. '<span class="wenpai-switch__off">未开启</span>'
				. '</span>';
			$switch .= '</span>';

			$control  = $switch;
			$safe_url = '' !== $action_url ? self::ms_safe_url( $action_url ) : '';
			if ( '' !== $safe_url ) {
				$save_label = isset( $telemetry['save_label'] ) && '' !== trim( (string) $telemetry['save_label'] )
					? (string) $telemetry['save_label']
					: '保存设置';
				$form       = '<form method="post" action="' . $safe_url . '" class="wenpai-help-telemetry-form">';
				if ( '' !== $ajax_action ) {
					$form .= '<input type="hidden" name="action" value="' . esc_attr( $ajax_action ) . '" />';
				}
				if ( '' !== $nonce ) {
					$form .= '<input type="hidden" name="' . esc_attr( $nonce_name ) . '" value="' . esc_attr( $nonce ) . '" />';
				}
				$form   .= $switch;
				$form   .= '<button type="submit" class="btn btn-secondary btn-sm"' . ( $disabled ? ' disabled="disabled"' : '' ) . '>' . esc_html( $save_label ) . '</button>';
				$form   .= '</form>';
				$control = $form;
			}

			$card_attrs = array(
				'data-wenpai-telemetry-card' => '1',
			);
			if ( '' !== $endpoint_label ) {
				$card_attrs['data-wenpai-telemetry-endpoint'] = $endpoint_label;
			}

			$html  = self::card_open_html(
				array(
					'tight' => true,
					'class' => 'wenpai-help-telemetry-card',
					'attrs' => $card_attrs,
				)
			);
			$html .= self::row_html(
				array(
					'icon'         => isset( $telemetry['icon'] ) && '' !== (string) $telemetry['icon'] ? (string) $telemetry['icon'] : 'shield-check',
					'icon_style'   => 'bare',
					'title'        => $title,
					'title_id'     => $title_id,
					'desc'         => $desc,
					'desc_id'      => $desc_id,
					'control_html' => $control,
				)
			);
			$html .= self::card_close_html();

			return $html;
		}
	}
}
