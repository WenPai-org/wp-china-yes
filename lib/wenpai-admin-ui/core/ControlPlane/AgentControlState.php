<?php
/**
 * AI-Operated Control Plane read-only state & write-gate helper (ARCH-STD-2026-13 / §3.3).
 *
 * Consumes `wenpai_agent_control_state` (provided by WPBee) and `WENPAI_CONTROL_MODE`
 * constant to enforce three-state governance (`hybrid`, `agent_only`, `freeze`) and
 * natural-expiry 15-minute Break-Glass emergency human takeover.
 *
 * @package WenPai\PluginCore\ControlPlane
 * @since   0.1.0
 */

namespace WenPai\PluginCore\ControlPlane;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Stateless control-plane state reader and backend write-gate enforcer.
 */
final class AgentControlState {

	public const MODE_HYBRID        = 'hybrid';
	public const MODE_AGENT_ONLY    = 'agent_only';
	public const MODE_FREEZE        = 'freeze';
	public const BREAK_GLASS_WINDOW = 900;

	/**
	 * Exempt control-plane operations permitted for authorized admins during `agent_only`.
	 *
	 * @var array<int, string>
	 */
	private const AGENT_ONLY_EXEMPT_OPS = array(
		'approval_decision',
		'snapshot_rollback',
		'break_glass',
		'freeze',
		'unfreeze',
	);

	/**
	 * Read current control-plane state for a plugin (zero outbound HTTP).
	 *
	 * @param string   $plugin_slug Owning plugin slug.
	 * @param int|null $now         Optional Unix timestamp override for deterministic tests.
	 * @return array{
	 *     active: bool,
	 *     mode: string,
	 *     break_glass_until: int|null,
	 *     in_break_glass: bool,
	 *     pending_approvals: int,
	 *     approvals_url: string,
	 *     can_toggle_breakglass: bool
	 * }
	 */
	public static function get_state( string $plugin_slug = '', ?int $now = null ): array {
		$ts        = null !== $now ? $now : time();
		$can_admin = self::is_takeover_admin();
		$raw       = function_exists( 'apply_filters' )
			? apply_filters( 'wenpai_agent_control_state', null, $plugin_slug )
			: null;

		$const_mode = '';
		if ( defined( 'WENPAI_CONTROL_MODE' ) && is_string( constant( 'WENPAI_CONTROL_MODE' ) ) ) {
			$cand = strtolower( trim( (string) constant( 'WENPAI_CONTROL_MODE' ) ) );
			if ( in_array( $cand, array( self::MODE_HYBRID, self::MODE_AGENT_ONLY, self::MODE_FREEZE ), true ) ) {
				$const_mode = $cand;
			}
		}

		if ( ! is_array( $raw ) && '' === $const_mode ) {
			return array(
				'active'                => false,
				'mode'                  => self::MODE_HYBRID,
				'break_glass_until'     => null,
				'in_break_glass'        => false,
				'pending_approvals'     => 0,
				'approvals_url'         => '',
				'can_toggle_breakglass' => $can_admin,
			);
		}

		$raw_arr = is_array( $raw ) ? $raw : array();
		$allowed = array( self::MODE_HYBRID, self::MODE_AGENT_ONLY, self::MODE_FREEZE );
		$mode    = '' !== $const_mode
			? $const_mode
			: ( isset( $raw_arr['mode'] ) && is_string( $raw_arr['mode'] ) && in_array( $raw_arr['mode'], $allowed, true )
				? $raw_arr['mode']
				: self::MODE_HYBRID );

		$active = '' !== $const_mode || ! array_key_exists( 'active', $raw_arr ) || ! empty( $raw_arr['active'] );
		if ( ! $active ) {
			$mode = self::MODE_HYBRID;
		}

		$bg_until = isset( $raw_arr['break_glass_until'] ) && is_numeric( $raw_arr['break_glass_until'] )
			? (int) $raw_arr['break_glass_until']
			: null;
		$in_bg    = null !== $bg_until && $bg_until > $ts;
		if ( ! $in_bg ) {
			$bg_until = null;
		}

		$url = isset( $raw_arr['approvals_url'] ) && is_string( $raw_arr['approvals_url'] )
			? trim( $raw_arr['approvals_url'] )
			: '';

		return array(
			'active'                => $active,
			'mode'                  => $mode,
			'break_glass_until'     => $bg_until,
			'in_break_glass'        => $in_bg,
			'pending_approvals'     => isset( $raw_arr['pending_approvals'] ) && is_numeric( $raw_arr['pending_approvals'] )
				? max( 0, (int) $raw_arr['pending_approvals'] )
				: 0,
			'approvals_url'         => $url,
			'can_toggle_breakglass' => array_key_exists( 'can_toggle_breakglass', $raw_arr )
				? ! empty( $raw_arr['can_toggle_breakglass'] )
				: $can_admin,
		);
	}

	/**
	 * Check whether a human web form write operation is currently blocked.
	 *
	 * @param string   $plugin_slug Owning plugin slug.
	 * @param string   $operation   Operation type ('regular_write', 'approval_decision', 'snapshot_rollback', 'break_glass', 'freeze', 'unfreeze').
	 * @param int|null $now         Optional Unix timestamp override.
	 * @return bool
	 */
	public static function is_write_blocked(
		string $plugin_slug = '',
		string $operation = 'regular_write',
		?int $now = null
	): bool {
		return is_wp_error( self::assert_human_write_allowed( $plugin_slug, $operation, $now ) );
	}

	/**
	 * Backend hard-gate for human admin POST/AJAX mutations.
	 *
	 * - `hybrid` / inactive: returns `true`
	 * - `freeze`: blocks all writes with HTTP 403 `SYSTEM_FROZEN_READONLY` (only `unfreeze` allowed)
	 * - `agent_only`: allows unexpired 15m Break-Glass or exempt control-plane operations;
	 *   blocks regular writes with HTTP 403 `AGENT_ONLY_MODE`
	 *
	 * @param string   $plugin_slug Owning plugin slug.
	 * @param string   $operation   Operation category.
	 * @param int|null $now         Optional Unix timestamp override.
	 * @return true|\WP_Error
	 */
	public static function assert_human_write_allowed(
		string $plugin_slug = '',
		string $operation = 'regular_write',
		?int $now = null
	) {
		$state = self::get_state( $plugin_slug, $now );
		if ( ! $state['active'] || self::MODE_HYBRID === $state['mode'] ) {
			return true;
		}

		$op = strtolower( trim( $operation ) );

		if ( self::MODE_FREEZE === $state['mode'] ) {
			if ( 'unfreeze' === $op && $state['can_toggle_breakglass'] ) {
				return true;
			}
			return new \WP_Error(
				'SYSTEM_FROZEN_READONLY',
				'当前实例处于全局只读冻结模式（freeze），常规修改已暂停，请先由管理员解冻。',
				array(
					'status'     => 403,
					'error_code' => 'SYSTEM_FROZEN_READONLY',
					'mode'       => self::MODE_FREEZE,
				)
			);
		}

		if ( self::MODE_AGENT_ONLY === $state['mode'] ) {
			if ( $state['in_break_glass'] || in_array( $op, self::AGENT_ONLY_EXEMPT_OPS, true ) ) {
				return true;
			}
			return new \WP_Error(
				'AGENT_ONLY_MODE',
				'当前实例处于 AI 托管监看模式（agent_only），常规手工修改已锁定；如需应急修改请开启 15 分钟临时接管。',
				array(
					'status'     => 403,
					'error_code' => 'AGENT_ONLY_MODE',
					'mode'       => self::MODE_AGENT_ONLY,
				)
			);
		}

		return true;
	}

	/**
	 * Backend write-gate for AI agent (MCP / REST API) write tools.
	 *
	 * Blocks all agent mutations immediately when Kill-Switch `freeze` mode is active.
	 *
	 * @param string   $plugin_slug Owning plugin slug.
	 * @param int|null $now         Optional Unix timestamp override.
	 * @return true|\WP_Error
	 */
	public static function assert_agent_write_allowed( string $plugin_slug = '', ?int $now = null ) {
		$state = self::get_state( $plugin_slug, $now );
		if ( $state['active'] && self::MODE_FREEZE === $state['mode'] ) {
			return new \WP_Error(
				'SYSTEM_FROZEN_READONLY',
				'当前实例已开启全局只读冻结（Kill-Switch），全部 AI 写入操作已暂停。',
				array(
					'status'     => 403,
					'error_code' => 'SYSTEM_FROZEN_READONLY',
					'mode'       => self::MODE_FREEZE,
				)
			);
		}
		return true;
	}

	/**
	 * Compute Break-Glass expiration timestamp (15 minutes from $now).
	 *
	 * @param int|null $now Optional base timestamp.
	 * @return int
	 */
	public static function compute_break_glass_until( ?int $now = null ): int {
		$ts = null !== $now ? $now : time();
		return $ts + self::BREAK_GLASS_WINDOW;
	}

	/**
	 * Check whether current user holds administrative takeover privileges.
	 *
	 * @return bool
	 */
	private static function is_takeover_admin(): bool {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			return current_user_can( 'manage_network_options' );
		}
		return current_user_can( 'manage_options' );
	}
}
