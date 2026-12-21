<?php
/**
 * AgentControlModeBar three-state status bar and state resolver (ARCH-STD-2026-13 / DESIGN-KIT-2026-16).
 *
 * Zero outbound HTTP. Renders 0 DOM when inactive or in hybrid mode.
 *
 * @package Wenpai_Admin_UI
 * @since   0.16.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Control_Mode', false ) ) {
	/**
	 * Three-state AI control mode bar and backend write-gate bridge.
	 */
	trait Wenpai_Admin_UI_Control_Mode {

		/**
		 * Resolve effective control-plane state for a plugin (pure local memory/filter read, zero HTTP).
		 *
		 * @param string $plugin_slug Plugin slug.
		 * @param array  $override    Optional explicit state override (for prototypes or tests).
		 * @return array{
		 *     active: bool,
		 *     mode: string,
		 *     break_glass_active: bool,
		 *     break_glass_until: int|null,
		 *     pending_approvals: int,
		 *     approvals_url: string,
		 *     can_toggle_breakglass: bool,
		 *     can_freeze: bool
		 * }
		 */
		public static function resolve_control_mode_state( $plugin_slug = '', array $override = array() ) {
			$slug      = sanitize_key( (string) $plugin_slug );
			$now       = isset( $override['now'] ) && is_numeric( $override['now'] ) ? (int) $override['now'] : time();
			$can_admin = self::ctrl_user_can_manage();
			$raw       = array();

			if ( class_exists( 'WenPai\\PluginCore\\ControlPlane\\AgentControlState', false ) && method_exists( 'WenPai\\PluginCore\\ControlPlane\\AgentControlState', 'get_state' ) ) {
				$core_state = \WenPai\PluginCore\ControlPlane\AgentControlState::get_state( $slug, $now );
				if ( is_array( $core_state ) ) {
					$raw = $core_state;
				}
			} else {
				$filtered = function_exists( 'apply_filters' )
					? apply_filters( 'wenpai_agent_control_state', null, $slug ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide control-plane state hook defined in ARCH-STD-2026-13.
					: null;
				if ( is_array( $filtered ) ) {
					$raw = $filtered;
				}
				if ( defined( 'WENPAI_CONTROL_MODE' ) && is_string( constant( 'WENPAI_CONTROL_MODE' ) ) ) {
					$const_mode = strtolower( trim( (string) constant( 'WENPAI_CONTROL_MODE' ) ) );
					if ( in_array( $const_mode, array( 'hybrid', 'agent_only', 'freeze' ), true ) ) {
						$raw['mode']   = $const_mode;
						$raw['active'] = true;
					}
				}
			}

			$merged  = array_merge( $raw, $override );
			$allowed = array( 'hybrid', 'agent_only', 'freeze' );
			$mode    = isset( $merged['mode'] ) && is_string( $merged['mode'] ) && in_array( $merged['mode'], $allowed, true )
				? $merged['mode']
				: 'hybrid';

			$has_signal = array() !== $merged;
			$active     = array_key_exists( 'active', $merged )
				? ! empty( $merged['active'] )
				: ( $has_signal && 'hybrid' !== $mode );
			if ( ! $active ) {
				$mode = 'hybrid';
			}

			$bg_until  = isset( $merged['break_glass_until'] ) && is_numeric( $merged['break_glass_until'] )
				? (int) $merged['break_glass_until']
				: null;
			$bg_active = false;
			if ( null !== $bg_until ) {
				$bg_active = $bg_until > $now;
				if ( ! $bg_active ) {
					$bg_until = null;
				}
			} elseif ( ! empty( $merged['break_glass_active'] ) || ! empty( $merged['in_break_glass'] ) ) {
				$bg_active = true;
			}

			if ( 'agent_only' !== $mode ) {
				$bg_active = false;
				$bg_until  = null;
			}

			$can_bg     = array_key_exists( 'can_toggle_breakglass', $merged ) ? ! empty( $merged['can_toggle_breakglass'] ) : $can_admin;
			$can_freeze = array_key_exists( 'can_freeze', $merged ) ? ! empty( $merged['can_freeze'] ) : $can_bg;

			return array(
				'active'                => $active,
				'mode'                  => $mode,
				'break_glass_active'    => $bg_active,
				'break_glass_until'     => $bg_until,
				'pending_approvals'     => isset( $merged['pending_approvals'] ) && is_numeric( $merged['pending_approvals'] ) ? max( 0, (int) $merged['pending_approvals'] ) : 0,
				'approvals_url'         => isset( $merged['approvals_url'] ) && is_string( $merged['approvals_url'] ) ? trim( $merged['approvals_url'] ) : '',
				'can_toggle_breakglass' => $can_bg,
				'can_freeze'            => $can_freeze,
			);
		}

		/**
		 * Echo the top minimal control mode status bar (0 DOM when inactive or hybrid).
		 *
		 * @param array $config Bar configuration.
		 * @return void
		 */
		public static function agent_control_mode_bar( array $config = array() ) {
			self::emit( self::agent_control_mode_bar_html( $config ) );
		}

		/**
		 * Return the top minimal control mode status bar HTML (empty string when inactive or hybrid).
		 *
		 * @param array $config {
		 *     Bar configuration.
		 *
		 *     @type string $plugin_slug       Current plugin slug.
		 *     @type array  $state             Optional explicit state override.
		 *     @type string $breakglass_action AJAX/admin-post action for 15-min break-glass.
		 *     @type string $freeze_action     AJAX/admin-post action for freeze/unfreeze.
		 *     @type string $nonce             Action nonce.
		 *     @type array  $strings           Optional copy overrides.
		 * }
		 * @return string
		 */
		public static function agent_control_mode_bar_html( array $config = array() ) {
			$config   = self::args( $config, 'Wenpai_Admin_UI::agent_control_mode_bar' );
			$slug     = isset( $config['plugin_slug'] ) && is_scalar( $config['plugin_slug'] ) ? sanitize_key( (string) $config['plugin_slug'] ) : '';
			$override = isset( $config['state'] ) && is_array( $config['state'] ) ? $config['state'] : array();
			$state    = self::resolve_control_mode_state( $slug, $override );

			if ( ! $state['active'] || 'hybrid' === $state['mode'] ) {
				return '';
			}

			$bg_action     = isset( $config['breakglass_action'] ) ? sanitize_key( (string) $config['breakglass_action'] ) : '';
			$freeze_action = isset( $config['freeze_action'] ) ? sanitize_key( (string) $config['freeze_action'] ) : '';
			$nonce         = isset( $config['nonce'] ) ? (string) $config['nonce'] : '';
			$ajax_url      = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
			$now           = isset( $override['now'] ) && is_numeric( $override['now'] ) ? (int) $override['now'] : time();

			$strings = array_merge(
				array(
					'agent_text'       => 'AI 托管监看中 · 常规手工表单已锁定',
					'breakglass_text'  => '人工临时接管中 · 剩余',
					'breakglass_tail'  => '（到期自动恢复监看）',
					'freeze_text'      => '全局只读冻结 · 人工与 AI 写入均已暂停',
					'approvals_tpl'    => '%d 项待审批 ›',
					'btn_takeover'     => '临时接管 15 分钟',
					'btn_end_takeover' => '立即结束接管',
					'btn_freeze'       => '冻结写入',
					'btn_unfreeze'     => '解除冻结',
				),
				isset( $config['strings'] ) && is_array( $config['strings'] ) ? $config['strings'] : array()
			);

			$variant = 'agent';
			$icon    = self::icon_svg( 'shield-check' );
			$extra   = '';
			if ( 'freeze' === $state['mode'] ) {
				$variant = 'freeze';
				$icon    = self::icon_svg( 'warn' );
			} elseif ( ! empty( $state['break_glass_active'] ) ) {
				$variant = 'breakglass';
				$icon    = self::icon_svg( 'warn' );
				if ( null !== $state['break_glass_until'] ) {
					$extra .= ' data-break-glass-until="' . esc_attr( (string) $state['break_glass_until'] ) . '"';
				}
			}

			$cls   = self::classes( array( 'wenpai-ctrlbar', 'wenpai-ctrlbar--' . $variant, self::extra_class( $config ) ) );
			$html  = '<div class="' . esc_attr( $cls ) . '" role="region" aria-label="AI 托管状态" data-wenpai-ctrlbar data-mode="' . esc_attr( $state['mode'] ) . '" data-ajax="' . esc_attr( $ajax_url ) . '" data-nonce="' . esc_attr( $nonce ) . '"' . $extra . self::extra_attrs( $config, array( 'role', 'data-wenpai-ctrlbar' ) ) . '>';
			$html .= '<div class="wenpai-wrap wenpai-ctrlbar__inner"><div class="wenpai-ctrlbar__info">' . $icon;

			if ( 'freeze' === $state['mode'] ) {
				$html .= '<span>' . esc_html( (string) $strings['freeze_text'] ) . '</span>';
			} elseif ( ! empty( $state['break_glass_active'] ) ) {
				$rem_sec = null !== $state['break_glass_until'] ? max( 0, (int) $state['break_glass_until'] - $now ) : 900;
				$mmss    = sprintf( '%02d:%02d', (int) floor( $rem_sec / 60 ), $rem_sec % 60 );
				$html   .= '<span>' . esc_html( (string) $strings['breakglass_text'] ) . ' <span class="wenpai-ctrlbar__timer" data-wenpai-ctrl-countdown>' . esc_html( $mmss ) . '</span>' . esc_html( (string) $strings['breakglass_tail'] ) . '</span>';
			} else {
				$html .= '<span>' . esc_html( (string) $strings['agent_text'] ) . '</span>';
				if ( $state['pending_approvals'] > 0 ) {
					$app_label = sprintf( (string) $strings['approvals_tpl'], (int) $state['pending_approvals'] );
					if ( '' !== $state['approvals_url'] ) {
						$html .= '<a class="wenpai-ctrlbar__link" href="' . esc_url( $state['approvals_url'] ) . '">' . esc_html( $app_label ) . '</a>';
					} else {
						$html .= '<span class="wenpai-ctrlbar__link">' . esc_html( $app_label ) . '</span>';
					}
				}
			}

			$html .= '</div><div class="wenpai-ctrlbar__actions">';

			if ( 'freeze' === $state['mode'] ) {
				if ( ! empty( $state['can_freeze'] ) ) {
					$html .= '<button type="button" class="btn btn-secondary btn-sm" data-wenpai-ctrl-freeze="unfreeze" data-wenpai-control-exempt="1" data-action="' . esc_attr( $freeze_action ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-wenpai-confirm="解除冻结后将恢复常规写入与 AI 托管执行，请确认风险已消除。" data-wenpai-confirm-title="确认解除冻结" data-wenpai-confirm-ok="解除冻结">' . esc_html( (string) $strings['btn_unfreeze'] ) . '</button>';
				}
			} else {
				if ( ! empty( $state['can_toggle_breakglass'] ) ) {
					if ( ! empty( $state['break_glass_active'] ) ) {
						$html .= '<button type="button" class="btn btn-secondary btn-sm" data-wenpai-ctrl-breakglass="end" data-wenpai-control-exempt="1" data-action="' . esc_attr( $bg_action ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . esc_html( (string) $strings['btn_end_takeover'] ) . '</button>';
					} else {
						$html .= '<button type="button" class="btn btn-secondary btn-sm" data-wenpai-ctrl-breakglass="start" data-wenpai-control-exempt="1" data-action="' . esc_attr( $bg_action ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . esc_html( (string) $strings['btn_takeover'] ) . '</button>';
					}
				}
				if ( ! empty( $state['can_freeze'] ) ) {
					$html .= '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-ctrl-freeze="freeze" data-wenpai-control-exempt="1" data-action="' . esc_attr( $freeze_action ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-wenpai-confirm="将立即暂停人工与所有 AI 令牌的写入请求，只读监看与日志查询不受影响。" data-wenpai-confirm-title="确认冻结写入" data-wenpai-confirm-ok="冻结写入">' . esc_html( (string) $strings['btn_freeze'] ) . '</button>';
				}
			}

			$html .= '<span class="wenpai-ctrlbar__status" role="status" aria-live="polite" hidden></span>';
			$html .= '</div></div></div>';

			return $html;
		}

		/**
		 * Backend write-gate assertion shared by Action and Settings handlers.
		 *
		 * Delegates to AgentControlState when core is loaded; otherwise honors the
		 * `wenpai_agent_control_state` filter / `WENPAI_CONTROL_MODE` constant.
		 *
		 * @param string $plugin_slug Plugin slug.
		 * @param string $operation   Operation category ('regular_write', 'unfreeze', ...).
		 * @return true|WP_Error
		 */
		public static function assert_control_write_allowed( $plugin_slug = '', $operation = 'regular_write' ) {
			$slug = sanitize_key( (string) $plugin_slug );
			$op   = strtolower( trim( (string) $operation ) );

			if ( class_exists( 'WenPai\\PluginCore\\ControlPlane\\AgentControlState', false ) && method_exists( 'WenPai\\PluginCore\\ControlPlane\\AgentControlState', 'assert_human_write_allowed' ) ) {
				return \WenPai\PluginCore\ControlPlane\AgentControlState::assert_human_write_allowed( $slug, $op );
			}

			$state = self::resolve_control_mode_state( $slug );
			if ( ! $state['active'] || 'hybrid' === $state['mode'] ) {
				return true;
			}
			if ( 'freeze' === $state['mode'] ) {
				if ( 'unfreeze' === $op && ! empty( $state['can_freeze'] ) ) {
					return true;
				}
				return new WP_Error(
					'SYSTEM_FROZEN_READONLY',
					'当前实例处于全局只读冻结状态，常规修改已暂停，请先由管理员解冻。',
					array(
						'status'     => 403,
						'error_code' => 'SYSTEM_FROZEN_READONLY',
					)
				);
			}
			if ( 'agent_only' === $state['mode'] ) {
				$exempt_ops = array( 'approval_decision', 'snapshot_rollback', 'break_glass', 'freeze', 'unfreeze' );
				if ( ! empty( $state['break_glass_active'] ) || in_array( $op, $exempt_ops, true ) ) {
					return true;
				}
				return new WP_Error(
					'AGENT_ONLY_MODE',
					'当前实例处于 AI 托管监看状态，常规手工修改已锁定；如需应急修改请开启 15 分钟临时接管。',
					array(
						'status'     => 403,
						'error_code' => 'AGENT_ONLY_MODE',
					)
				);
			}
			return true;
		}

		/**
		 * Check whether the current user has takeover/freeze admin privileges.
		 *
		 * @return bool
		 */
		protected static function ctrl_user_can_manage() {
			if ( ! function_exists( 'current_user_can' ) ) {
				return false;
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				return current_user_can( 'manage_network_options' );
			}
			return current_user_can( 'manage_options' );
		}
	}
}
