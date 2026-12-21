<?php
/**
 * Normalization, tier/mode label mapping, and detail-row helpers for EcosystemServicesPanel.
 *
 * @package Wenpai_Admin_UI
 * @since   0.16.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Ecosystem_Services_Helpers', false ) ) {
	/**
	 * Internal helpers for Wenpai_Admin_UI_Ecosystem_Services.
	 */
	trait Wenpai_Admin_UI_Ecosystem_Services_Helpers {

		/**
		 * Normalize service manifest entries from either EcoServiceGuard or static config array.
		 *
		 * @param array $config Panel configuration.
		 * @return array<int, array<string, mixed>>
		 */
		protected static function ecosvc_normalize_services( array $config ) {
			$raw_items = array();
			if ( isset( $config['guard'] ) && is_object( $config['guard'] ) && method_exists( $config['guard'], 'get_manifest_view' ) ) {
				$view = $config['guard']->get_manifest_view();
				if ( is_array( $view ) ) {
					$raw_items = $view;
				}
			} elseif ( isset( $config['services'] ) && is_array( $config['services'] ) ) {
				$raw_items = $config['services'];
			}

			$is_saas        = ! empty( $config['is_saas_tenant'] );
			$offline_locked = self::ecosvc_is_offline_locked( $config );
			$items          = array();

			foreach ( $raw_items as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['id'] ) ) {
					continue;
				}
				$id   = sanitize_key( (string) $entry['id'] );
				$tier = isset( $entry['tier'] ) && is_numeric( $entry['tier'] ) ? (int) $entry['tier'] : 3;
				if ( $tier < 0 || $tier > 3 ) {
					$tier = 3;
				}
				if ( $is_saas && 0 === $tier ) {
					continue;
				}

				$mode          = isset( $entry['mode'] ) && is_string( $entry['mode'] ) ? sanitize_key( $entry['mode'] ) : 'experience';
				$domains       = self::ecosvc_clean_domains( isset( $entry['domains'] ) ? $entry['domains'] : array() );
				$enabled       = ! empty( $entry['enabled'] );
				$locked        = ! empty( $entry['locked'] ) || 0 === $tier;
				$lock_reason   = self::ecosvc_clean_user_copy( isset( $entry['lock_reason'] ) ? (string) $entry['lock_reason'] : '' );
				$guard_warning = self::ecosvc_clean_user_copy( isset( $entry['guard_warning'] ) ? (string) $entry['guard_warning'] : '' );

				if ( 0 === $tier ) {
					$enabled = true;
					$locked  = true;
					if ( '' === $lock_reason ) {
						$lock_reason = '核心安全更新与授权底线，不可禁用。';
					}
				} elseif ( $offline_locked ) {
					$enabled = false;
					$locked  = true;
					if ( '' === $lock_reason ) {
						$lock_reason = '已由站点全局离线模式锁定，当前不发起外部请求。';
					}
				}

				$can_custom = ! $is_saas && ! empty( $entry['can_custom_endpoint'] );
				$custom_ep  = isset( $entry['custom_endpoint'] ) && is_string( $entry['custom_endpoint'] ) ? trim( $entry['custom_endpoint'] ) : '';
				$policy     = isset( $entry['tier0_policy'] ) && is_string( $entry['tier0_policy'] ) ? sanitize_key( $entry['tier0_policy'] ) : '';
				if ( ! in_array( $policy, array( 'auto', 'manual_only' ), true ) ) {
					$policy = '';
				}

				$items[] = array(
					'id'                  => $id,
					'label'               => isset( $entry['label'] ) && '' !== (string) $entry['label'] ? (string) $entry['label'] : $id,
					'tier'                => $tier,
					'mode'                => $mode,
					'domains'             => $domains,
					'data_boundary'       => self::ecosvc_clean_user_copy( isset( $entry['data_boundary'] ) ? (string) $entry['data_boundary'] : '' ),
					'disable_impact'      => self::ecosvc_clean_user_copy( isset( $entry['disable_impact'] ) ? (string) $entry['disable_impact'] : '' ),
					'enabled'             => $enabled,
					'locked'              => $locked,
					'lock_reason'         => $lock_reason,
					'can_custom_endpoint' => $can_custom,
					'custom_endpoint'     => $custom_ep,
					'guard_warning'       => $guard_warning,
					'tier0_policy'        => $policy,
				);
			}

			return $items;
		}

		/**
		 * Detect whether global offline lock is active.
		 *
		 * @param array $config Panel configuration.
		 * @return bool
		 */
		protected static function ecosvc_is_offline_locked( array $config ) {
			if ( array_key_exists( 'offline_locked', $config ) ) {
				return ! empty( $config['offline_locked'] );
			}
			if ( class_exists( 'WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard', false ) && method_exists( 'WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard', 'is_offline_mode' ) ) {
				return (bool) \WenPai\PluginCore\Ecosystem\EcoServiceGuard::is_offline_mode();
			}
			return defined( 'WENPAI_OFFLINE_MODE' ) && (bool) constant( 'WENPAI_OFFLINE_MODE' );
		}

		/**
		 * Map numeric tier + internal mode to plain Chinese label and pill state (no internal jargon).
		 *
		 * @param int    $tier Service tier (0..3).
		 * @param string $mode Service mode.
		 * @return array{label: string, state: string}
		 */
		protected static function ecosvc_badge_spec( $tier, $mode ) {
			if ( 0 === (int) $tier ) {
				return array(
					'label' => '核心底线',
					'state' => 'mute',
				);
			}
			if ( 1 === (int) $tier ) {
				return array(
					'label' => '共享通道',
					'state' => 'mute',
				);
			}
			if ( 2 === (int) $tier ) {
				return array(
					'label' => 'cloud_byo' === $mode ? '云端 · 可自建' : '官方云端',
					'state' => '',
				);
			}
			return array(
				'label' => '轻体验',
				'state' => 'mute',
			);
		}

		/**
		 * Strip internal architecture tier/mode tokens from user-facing descriptions.
		 *
		 * @param string $text Raw text.
		 * @return string
		 */
		protected static function ecosvc_clean_user_copy( $text ) {
			$text = trim( (string) $text );
			if ( '' === $text ) {
				return '';
			}
			$replacements = array(
				'Tier 0 '    => '核心',
				'Tier 0'     => '核心底线',
				'Tier 1 '    => '联动',
				'Tier 1'     => '共享通道',
				'Tier 2 '    => '云端',
				'Tier 2'     => '云端服务',
				'Tier 3 '    => '体验',
				'Tier 3'     => '轻体验',
				'cloud_moat' => '官方云端',
				'cloud_byo'  => '可自建云端',
			);
			return str_replace( array_keys( $replacements ), array_values( $replacements ), $text );
		}

		/**
		 * Normalize a service's domain list to unique lowercase hostnames.
		 *
		 * @param mixed $domains Raw domains value.
		 * @return string[]
		 */
		protected static function ecosvc_clean_domains( $domains ) {
			if ( ! is_array( $domains ) ) {
				return array();
			}
			$out = array();
			foreach ( $domains as $domain ) {
				if ( ! is_scalar( $domain ) ) {
					continue;
				}
				$host = strtolower( trim( (string) $domain ) );
				$host = preg_replace( '#^https?://#i', '', $host );
				$host = preg_replace( '#/.*$#', '', (string) $host );
				$host = preg_replace( '/:\d+$/', '', (string) $host );
				$host = trim( (string) $host, '. ' );
				if ( '' !== $host && ! in_array( $host, $out, true ) ) {
					$out[] = $host;
				}
			}
			return $out;
		}

		/**
		 * Build plain-text `host:443` allowlist from guard, config override, or enabled items.
		 *
		 * @param array $config Panel configuration.
		 * @param array $items  Normalized services.
		 * @return string
		 */
		protected static function ecosvc_resolve_allowlist_txt( array $config, array $items ) {
			if ( isset( $config['allowlist_txt'] ) && is_string( $config['allowlist_txt'] ) && '' !== trim( $config['allowlist_txt'] ) ) {
				return trim( $config['allowlist_txt'] ) . "\n";
			}
			if ( isset( $config['guard'] ) && is_object( $config['guard'] ) && method_exists( $config['guard'], 'export_allowlist' ) ) {
				$exported = $config['guard']->export_allowlist( 'txt' );
				if ( is_string( $exported ) ) {
					return $exported;
				}
			}
			$hosts = array();
			foreach ( $items as $item ) {
				if ( empty( $item['enabled'] ) ) {
					continue;
				}
				foreach ( $item['domains'] as $host ) {
					$hosts[ $host . ':443' ] = true;
				}
			}
			$lines = array_keys( $hosts );
			sort( $lines, SORT_STRING );
			return array() === $lines ? '' : ( implode( "\n", $lines ) . "\n" );
		}

		/**
		 * Render the expandable inline detail row for one ecosystem service.
		 *
		 * @param array  $item   Normalized service item.
		 * @param array  $config Panel configuration.
		 * @param string $prefix Element ID prefix.
		 * @return string
		 */
		protected static function ecosvc_detail_row_html( array $item, array $config, $prefix ) {
			$detail_id  = $prefix . '-detail-' . $item['id'];
			$can_manage = self::ecosvc_can_manage( $config );
			$nonce      = isset( $config['nonce'] ) ? (string) $config['nonce'] : '';
			$probe_act  = isset( $config['probe_action'] ) ? sanitize_key( (string) $config['probe_action'] ) : '';
			$ep_act     = isset( $config['endpoint_action'] ) ? sanitize_key( (string) $config['endpoint_action'] ) : '';

			$html  = '<tr id="' . esc_attr( $detail_id ) . '" class="wenpai-ecosvc-detail" data-wenpai-ecosvc-detail="' . esc_attr( $item['id'] ) . '" hidden><td colspan="4"><div class="wenpai-ecosvc-detail__inner">';
			$html .= '<dl class="wenpai-ecosvc-meta">';

			$html .= '<div class="wenpai-ecosvc-meta__row"><dt>通信域名</dt><dd>';
			if ( array() !== $item['domains'] ) {
				$codes = array();
				foreach ( $item['domains'] as $host ) {
					$codes[] = '<code class="wenpai-ecosvc-code">' . esc_html( $host ) . '</code>';
				}
				$html .= implode( ' ', $codes );
			} else {
				$html .= '无外部域名';
			}
			$html .= '</dd></div>';

			if ( '' !== $item['data_boundary'] ) {
				$html .= '<div class="wenpai-ecosvc-meta__row"><dt>外发数据边界</dt><dd>' . esc_html( $item['data_boundary'] ) . '</dd></div>';
			}

			$guard_note = '' !== $item['guard_warning'] ? $item['guard_warning'] : $item['lock_reason'];
			if ( '' !== $guard_note ) {
				$html .= '<div class="wenpai-ecosvc-meta__row"><dt>依赖与保护说明</dt><dd>' . esc_html( $guard_note ) . '</dd></div>';
			}

			if ( 'cravatar_media' === $item['id'] && ! $item['enabled'] ) {
				$html .= '<div class="wenpai-ecosvc-meta__row"><dt>无损降级预览</dt><dd class="wenpai-ecosvc-preview">'
					. self::cravatar_fallback_img_html( array( 'size' => 32 ) )
					. '<span>当前已使用随包本地默认头像，零外部图片请求</span></dd></div>';
			}

			if ( 'wpbridge_updates' === $item['id'] && '' !== $item['tier0_policy'] ) {
				$html .= '<div class="wenpai-ecosvc-meta__row"><dt>更新检查方式</dt><dd>';
				$html .= '<select class="wenpai-ecosvc-policy" name="wenpai_ecosvc_policy[' . esc_attr( $item['id'] ) . ']"' . disabled( ! $can_manage, true, false ) . '>';
				$html .= '<option value="auto"' . selected( $item['tier0_policy'], 'auto', false ) . '>自动检查安全更新</option>';
				$html .= '<option value="manual_only"' . selected( $item['tier0_policy'], 'manual_only', false ) . '>仅手动检查</option>';
				$html .= '</select></dd></div>';
			}

			if ( ! empty( $item['can_custom_endpoint'] ) ) {
				$ep_id = $prefix . '-ep-' . $item['id'];
				$html .= '<div class="wenpai-ecosvc-meta__row"><dt><label for="' . esc_attr( $ep_id ) . '">自定义端点</label></dt><dd class="wenpai-ecosvc-endpoint">';
				$html .= '<input type="url" id="' . esc_attr( $ep_id ) . '" name="wenpai_ecosvc_endpoint[' . esc_attr( $item['id'] ) . ']" value="' . esc_attr( $item['custom_endpoint'] ) . '" placeholder="https://mirror.example.net" data-wenpai-ecosvc-endpoint-input="' . esc_attr( $item['id'] ) . '"' . disabled( ! $can_manage, true, false ) . ' />';
				if ( '' !== $ep_act && $can_manage ) {
					$html .= '<button type="button" class="btn btn-secondary btn-sm" data-wenpai-ecosvc-save-endpoint="' . esc_attr( $item['id'] ) . '" data-action="' . esc_attr( $ep_act ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-wenpai-human-write="1">保存端点</button>';
				}
				$html .= '</dd></div>';
			} elseif ( 'cloud_moat' === $item['mode'] ) {
				$html .= '<div class="wenpai-ecosvc-meta__row"><dt>自定义端点</dt><dd class="meta">该能力依赖持续维护的云端数据，企业私有化授权可配置签名镜像</dd></div>';
			}

			$html .= '</dl>';

			if ( '' !== $probe_act && $item['enabled'] ) {
				$html .= '<div class="wenpai-ecosvc-probe">';
				$html .= '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-ecosvc-probe="' . esc_attr( $item['id'] ) . '" data-action="' . esc_attr( $probe_act ) . '" data-nonce="' . esc_attr( $nonce ) . '">测试连通性</button>';
				$html .= '<span class="wenpai-ecosvc-probe-out" role="status" aria-live="polite"></span>';
				$html .= '</div>';
			}

			return $html . '</div></td></tr>';
		}

		/**
		 * Check whether the current user may mutate ecosystem service settings.
		 *
		 * @param array $config Panel configuration.
		 * @return bool
		 */
		protected static function ecosvc_can_manage( array $config ) {
			if ( array_key_exists( 'can_manage', $config ) ) {
				return ! empty( $config['can_manage'] );
			}
			return ! function_exists( 'current_user_can' ) || current_user_can( 'manage_options' );
		}
	}
}
