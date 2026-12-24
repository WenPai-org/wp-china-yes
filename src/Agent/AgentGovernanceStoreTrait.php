<?php
/**
 * Pending L2 plan store (5-minute TTL) and 5-snapshot rollback ring buffer for AgentGovernance.
 *
 * @package WenPai\ChinaYes\Agent
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Agent;

use WenPai\ChinaYes\Admin\Views\KitUi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AgentGovernanceStoreTrait {

	/**
	 * Store a 5-minute pending L2 plan for out-of-band human confirmation.
	 *
	 * @param array<string, mixed> $plan       Sanitized plan body.
	 * @param array<int, string>   $l2_actions Detected L2 action codes.
	 * @param string               $summary    Human-readable summary.
	 * @return array<string, mixed>
	 */
	public static function create_pending_plan( array $plan, array $l2_actions, string $summary = '' ): array {
		$now     = time();
		$plan_id = 'plan_' . bin2hex( random_bytes( 6 ) );
		$record  = array(
			'plan_id'      => $plan_id,
			'status'       => 'pending',
			'risk_level'   => 'L2',
			'l2_actions'   => array_values( $l2_actions ),
			'summary'      => '' !== $summary ? $summary : self::summarize_l2_actions( $l2_actions ),
			'plan'         => $plan,
			'created_at'   => gmdate( 'Y-m-d\TH:i:s\Z', $now ),
			'expires_ts'   => $now + self::PENDING_TTL,
			'expires_at'   => gmdate( 'Y-m-d\TH:i:s\Z', $now + self::PENDING_TTL ),
			'approval_url' => KitUi::page_url( 'wpcy' ) . '#wpcy-pending-plans',
		);

		$all             = self::prune_expired_plans( self::raw_pending_plans() );
		$all[ $plan_id ] = $record;

		if ( function_exists( 'update_option' ) ) {
			update_option( self::PENDING_PLANS_OPTION, $all, false );
		}

		return $record;
	}

	/**
	 * List active (non-expired) pending plans.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function list_pending_plans(): array {
		$pruned = self::prune_expired_plans( self::raw_pending_plans() );
		$active = array();
		foreach ( $pruned as $row ) {
			if ( is_array( $row ) && 'pending' === (string) ( $row['status'] ?? '' ) ) {
				$active[] = $row;
			}
		}
		return $active;
	}

	/**
	 * Fetch one active pending plan by ID, or null when missing or expired.
	 *
	 * @param string $plan_id Plan identifier.
	 * @return array<string, mixed>|null
	 */
	public static function get_pending_plan( string $plan_id ): ?array {
		$pruned = self::prune_expired_plans( self::raw_pending_plans() );
		$row    = $pruned[ $plan_id ] ?? null;
		if ( ! is_array( $row ) || 'pending' !== (string) ( $row['status'] ?? '' ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Transition a pending plan to `approved` or `rejected` and remove it from active queue.
	 *
	 * @param string $plan_id    Plan identifier.
	 * @param string $new_status `approved` or `rejected`.
	 * @return array<string, mixed>|null Consumed plan record, or null when missing/expired.
	 */
	public static function consume_pending_plan( string $plan_id, string $new_status ): ?array {
		$all = self::prune_expired_plans( self::raw_pending_plans() );
		if ( ! isset( $all[ $plan_id ] ) || ! is_array( $all[ $plan_id ] ) ) {
			return null;
		}
		$row           = $all[ $plan_id ];
		$row['status'] = $new_status;
		unset( $all[ $plan_id ] );
		if ( function_exists( 'update_option' ) ) {
			update_option( self::PENDING_PLANS_OPTION, $all, false );
		}
		return $row;
	}

	/**
	 * Capture a pre-write settings snapshot in `wpcy_agent_snapshots` (max 5 ring buffer).
	 *
	 * @param array<string, mixed> $settings Effective settings prior to write.
	 * @param string               $reason   Short reason label.
	 * @return array<string, mixed>
	 */
	public static function capture_snapshot( array $settings, string $reason = '' ): array {
		$snapshot = array(
			'id'         => 'snap_' . bin2hex( random_bytes( 6 ) ),
			'created_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'reason'     => '' !== $reason ? $reason : 'Agent 配置变更前自动快照',
			'settings'   => $settings,
		);

		$all = self::list_snapshots();
		array_unshift( $all, $snapshot );
		if ( count( $all ) > self::MAX_SNAPSHOTS ) {
			$all = array_slice( $all, 0, self::MAX_SNAPSHOTS );
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::SNAPSHOTS_OPTION, $all, false );
		}

		return $snapshot;
	}

	/**
	 * Return stored pre-write snapshots (newest first, up to 5).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function list_snapshots(): array {
		if ( ! function_exists( 'get_option' ) ) {
			return array();
		}
		$raw = get_option( self::SNAPSHOTS_OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $row ) {
			if ( is_array( $row ) && isset( $row['id'], $row['settings'] ) && is_array( $row['settings'] ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Retrieve a snapshot by ID.
	 *
	 * @param string $snapshot_id Snapshot ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_snapshot( string $snapshot_id ): ?array {
		foreach ( self::list_snapshots() as $row ) {
			if ( (string) $row['id'] === $snapshot_id ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Human-readable Chinese summary for a list of L2 action codes.
	 *
	 * @param array<int, string> $l2_actions Action slugs.
	 */
	private static function summarize_l2_actions( array $l2_actions ): string {
		$labels = array(
			'install_plugin'         => '安装文派生态插件',
			'deactivate_plugin'      => '停用插件',
			'disable_payment_bypass' => '关闭 WooCommerce 支付网关保护',
			'enable_agency_mode'     => '开启代理商隐藏入口模式',
			'set_custom_url'         => '修改自定义外部链接或接口地址',
			'unbind_license'         => '解绑站点通行证授权',
		);
		$parts  = array();
		foreach ( $l2_actions as $act ) {
			$parts[] = $labels[ $act ] ?? $act;
		}
		return implode( '、', $parts );
	}

	/**
	 * Read raw pending plans map from wp_options.
	 *
	 * @return array<string, mixed>
	 */
	private static function raw_pending_plans(): array {
		if ( ! function_exists( 'get_option' ) ) {
			return array();
		}
		$raw = get_option( self::PENDING_PLANS_OPTION, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Drop expired plans from the stored map.
	 *
	 * @param array<string, mixed> $plans Raw plans map.
	 * @return array<string, mixed>
	 */
	private static function prune_expired_plans( array $plans ): array {
		$now   = time();
		$clean = array();
		foreach ( $plans as $id => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$exp = isset( $row['expires_ts'] ) && is_numeric( $row['expires_ts'] ) ? (int) $row['expires_ts'] : 0;
			if ( $exp > $now ) {
				$clean[ (string) $id ] = $row;
			}
		}
		return $clean;
	}
}
