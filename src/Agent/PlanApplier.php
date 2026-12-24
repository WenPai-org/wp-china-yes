<?php
/**
 * Guarded execution engine for `wpcy/apply-plan`, L2 out-of-band human approvals,
 * and 5-snapshot rollback.
 *
 * Strictly enforces:
 * - Multisite network-admin hard isolation (`WPCY_MULTISITE_NETWORK_CAP_REQUIRED`)
 * - Official plugin slug allowlist & HTTPS/SSRF URL guard
 * - Hourly write rate-limit circuit breaker (`WPCY_AGENT_RATE_LIMITED`)
 * - L2 out-of-band human confirmation (NEVER honors caller-supplied `confirmed: true`)
 * - Pre-write 5-snapshot ring buffer + audited rollback
 *
 * @package WenPai\ChinaYes\Agent
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Agent;

use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Rest\DocumentWriter;
use WenPai\ChinaYes\Rest\SuiteController;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies validated L1 plans directly, queues L2 plans for human approval, and restores snapshots.
 */
final class PlanApplier {

	/**
	 * Settings repository.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Constructor.
	 *
	 * @param Repository|null $repository Optional settings repository.
	 */
	public function __construct( ?Repository $repository = null ) {
		$this->repository = $repository instanceof Repository ? $repository : new Repository();
	}

	/**
	 * Execute an Agent plan (`wpcy/apply-plan`).
	 *
	 * Any caller-supplied `confirmed: true` is intentionally ignored for L2 actions;
	 * L2 plans always return `status: pending_approval` until a human approves out-of-band.
	 *
	 * @param array<string, mixed> $plan Incoming plan payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public function apply( array $plan ) {
		// Never trust caller-supplied confirmation flags.
		unset( $plan['confirmed'] );

		$ms_check = AgentGovernance::check_multisite_write_permission( $plan );
		if ( is_wp_error( $ms_check ) ) {
			AgentAuditLog::record( 'apply_plan', 'blocked', 'L2', '多站点权限不足，已拒绝网络级写入', array( 'code' => $ms_check->get_error_code() ) );
			return $ms_check;
		}

		$validated = $this->validate_plan_inputs( $plan );
		if ( is_wp_error( $validated ) ) {
			AgentAuditLog::record( 'apply_plan', 'blocked', 'L2', $validated->get_error_message(), array( 'code' => $validated->get_error_code() ) );
			return $validated;
		}

		$rate = AgentGovernance::check_and_increment_rate();
		if ( is_wp_error( $rate ) ) {
			AgentAuditLog::record( 'apply_plan', 'blocked', 'L1', '触发小时写操作频控熔断', array( 'code' => $rate->get_error_code() ) );
			return $rate;
		}

		$l2_actions = AgentGovernance::detect_l2_actions( $plan );
		if ( array() !== $l2_actions ) {
			$summary = isset( $plan['summary'] ) && is_string( $plan['summary'] ) ? trim( $plan['summary'] ) : '';
			$pending = AgentGovernance::create_pending_plan( $plan, $l2_actions, $summary );
			AgentAuditLog::record(
				'apply_plan',
				'pending_approval',
				'L2',
				'高风险计划已挂起等待人工确认：' . (string) $pending['summary'],
				array(
					'plan_id'    => $pending['plan_id'],
					'l2_actions' => $l2_actions,
				)
			);

			return array(
				'status'       => 'pending_approval',
				'risk_level'   => 'L2',
				'plan_id'      => $pending['plan_id'],
				'expires_at'   => $pending['expires_at'],
				'approval_url' => $pending['approval_url'],
				'l2_actions'   => $l2_actions,
				'message'      => function_exists( '__' )
					? __( '该计划包含高风险变更，已生成 5 分钟有效的待确认计划，请由站长在后台或命令行人工批准后执行。', 'wp-china-yes' )
					: '该计划包含高风险变更，已生成 5 分钟有效的待确认计划，请由站长在后台或命令行人工批准后执行。',
			);
		}

		return $this->execute_verified_plan( $plan, 'L1', 'apply_plan' );
	}

	/**
	 * Human-triggered approval of a pending L2 plan (via WP Admin REST nonce or WP-CLI).
	 *
	 * @param string $plan_id Pending plan identifier.
	 * @return array<string, mixed>|WP_Error
	 */
	public function approve_pending_plan( string $plan_id ) {
		$ms_check = AgentGovernance::check_multisite_write_permission();
		if ( is_wp_error( $ms_check ) ) {
			return $ms_check;
		}

		$pending = AgentGovernance::get_pending_plan( $plan_id );
		if ( null === $pending ) {
			return new WP_Error(
				'WPCY_PLAN_NOT_FOUND',
				function_exists( '__' ) ? __( '待确认计划不存在或已过期（有效期 5 分钟）。', 'wp-china-yes' ) : '待确认计划不存在或已过期（有效期 5 分钟）。',
				array( 'status' => 404 )
			);
		}

		$plan      = isset( $pending['plan'] ) && is_array( $pending['plan'] ) ? $pending['plan'] : array();
		$validated = $this->validate_plan_inputs( $plan );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		AgentGovernance::consume_pending_plan( $plan_id, 'approved' );
		$result = $this->execute_verified_plan( $plan, 'L2', 'approve_plan', $plan_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result['plan_id'] = $plan_id;
		return $result;
	}

	/**
	 * Human-triggered rejection of a pending L2 plan.
	 *
	 * @param string $plan_id Pending plan identifier.
	 * @return array<string, mixed>|WP_Error
	 */
	public function reject_pending_plan( string $plan_id ) {
		$ms_check = AgentGovernance::check_multisite_write_permission();
		if ( is_wp_error( $ms_check ) ) {
			return $ms_check;
		}

		$consumed = AgentGovernance::consume_pending_plan( $plan_id, 'rejected' );
		if ( null === $consumed ) {
			return new WP_Error(
				'WPCY_PLAN_NOT_FOUND',
				function_exists( '__' ) ? __( '待确认计划不存在或已过期。', 'wp-china-yes' ) : '待确认计划不存在或已过期。',
				array( 'status' => 404 )
			);
		}

		AgentAuditLog::record(
			'reject_plan',
			'rejected',
			'L2',
			'人工已拒绝待确认计划：' . $plan_id,
			array( 'plan_id' => $plan_id )
		);

		return array(
			'status'  => 'rejected',
			'plan_id' => $plan_id,
		);
	}

	/**
	 * Restore settings from one of the last 5 pre-write snapshots.
	 *
	 * @param string $snapshot_id Snapshot identifier.
	 * @return array<string, mixed>|WP_Error
	 */
	public function rollback_snapshot( string $snapshot_id ) {
		$ms_check = AgentGovernance::check_multisite_write_permission();
		if ( is_wp_error( $ms_check ) ) {
			return $ms_check;
		}

		$snap = AgentGovernance::get_snapshot( $snapshot_id );
		if ( null === $snap || ! isset( $snap['settings'] ) || ! is_array( $snap['settings'] ) ) {
			return new WP_Error(
				'WPCY_SNAPSHOT_NOT_FOUND',
				function_exists( '__' ) ? __( '未找到指定的配置快照。', 'wp-china-yes' ) : '未找到指定的配置快照。',
				array( 'status' => 404 )
			);
		}

		$option = ( function_exists( 'is_multisite' ) && is_multisite() )
			? Schema::NETWORK_SETTINGS
			: Schema::SETTINGS;
		$this->repository->save_option( $option, $snap['settings'] );

		AgentAuditLog::record(
			'rollback_snapshot',
			'rolled_back',
			'L1',
			'已回滚至快照 ' . $snapshot_id,
			array( 'snapshot_id' => $snapshot_id )
		);

		return array(
			'status'      => 'rolled_back',
			'snapshot_id' => $snapshot_id,
			'settings'    => $this->repository->all(),
		);
	}

	/**
	 * Validate plugin slugs against the official allowlist and URLs against HTTPS + SSRF rules.
	 *
	 * @param array<string, mixed> $plan Candidate plan.
	 * @return true|WP_Error
	 */
	private function validate_plan_inputs( array $plan ) {
		$install_slugs = isset( $plan['install_plugins'] ) && is_array( $plan['install_plugins'] ) ? $plan['install_plugins'] : array();
		foreach ( $install_slugs as $slug ) {
			if ( ! is_string( $slug ) || ! AgentGovernance::is_allowed_plugin_slug( $slug ) ) {
				return new WP_Error(
					AgentGovernance::ERR_SLUG_NOT_ALLOWED,
					function_exists( '__' )
						? __( '仅允许安装 updates.wenpai.net 官方签名白名单内的插件，已拒绝未知插件或外部压缩包地址。', 'wp-china-yes' )
						: '仅允许安装 updates.wenpai.net 官方签名白名单内的插件，已拒绝未知插件或外部压缩包地址。',
					array( 'status' => 400 )
				);
			}
		}

		foreach ( AgentGovernance::extract_plan_urls( $plan ) as $url ) {
			$url_ok = AgentGovernance::validate_safe_https_url( $url );
			if ( is_wp_error( $url_ok ) ) {
				return $url_ok;
			}
		}

		return true;
	}

	/**
	 * Persist pre-write snapshot and apply settings + approved L2 actions.
	 *
	 * @param array<string, mixed> $plan         Validated plan.
	 * @param string               $risk_level   `L1` or `L2`.
	 * @param string               $audit_action Audit action slug.
	 * @param string               $plan_id      Optional approved plan ID.
	 * @return array<string, mixed>|WP_Error
	 */
	private function execute_verified_plan( array $plan, string $risk_level, string $audit_action, string $plan_id = '' ) {
		$before   = $this->repository->all();
		$reason   = isset( $plan['summary'] ) && is_string( $plan['summary'] ) && '' !== trim( $plan['summary'] )
			? trim( $plan['summary'] )
			: ( 'approve_plan' === $audit_action ? '人工批准计划前自动快照' : 'Agent 配置变更前自动快照' );
		$snapshot = AgentGovernance::capture_snapshot( $before, $reason );

		$applied_keys = array();
		if ( isset( $plan['settings'] ) && is_array( $plan['settings'] ) && array() !== $plan['settings'] ) {
			$writer  = new DocumentWriter( $this->repository );
			$option  = ( function_exists( 'is_multisite' ) && is_multisite() )
				? Schema::NETWORK_SETTINGS
				: Schema::SETTINGS;
			$written = $writer->put( $option, $before, $plan['settings'] );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
			$applied_keys = array_keys( $plan['settings'] );
		}

		$plugin_results = array();
		if ( 'L2' === $risk_level ) {
			$plugin_results = $this->execute_l2_side_effects( $plan );
		}

		$meta = array(
			'snapshot_id'  => $snapshot['id'],
			'applied_keys' => $applied_keys,
		);
		if ( '' !== $plan_id ) {
			$meta['plan_id'] = $plan_id;
		}
		if ( array() !== $plugin_results ) {
			$meta['plugin_results'] = $plugin_results;
		}

		AgentAuditLog::record(
			$audit_action,
			'applied',
			$risk_level,
			$reason,
			$meta
		);

		return array(
			'status'         => 'applied',
			'risk_level'     => $risk_level,
			'snapshot_id'    => $snapshot['id'],
			'applied_keys'   => $applied_keys,
			'plugin_results' => $plugin_results,
			'settings'       => $this->repository->all(),
		);
	}

	/**
	 * Execute human-approved L2 side effects (allowlisted plugin install, deactivate, unbind).
	 *
	 * @param array<string, mixed> $plan Approved plan payload.
	 * @return list<array<string, string>>
	 */
	private function execute_l2_side_effects( array $plan ): array {
		$results = array();

		$install_slugs = isset( $plan['install_plugins'] ) && is_array( $plan['install_plugins'] ) ? $plan['install_plugins'] : array();
		$clean_install = array();
		foreach ( $install_slugs as $slug ) {
			if ( is_string( $slug ) && AgentGovernance::is_allowed_plugin_slug( $slug ) ) {
				$clean_install[] = strtolower( trim( $slug ) );
			}
		}

		if ( array() !== $clean_install ) {
			if ( class_exists( WP_REST_Request::class ) ) {
				/**
				 * Synthetic REST request for allowlisted companion provisioning.
				 *
				 * @var WP_REST_Request<array<string, mixed>> $req
				 */
				$req = new WP_REST_Request( 'POST', '/wpcy/v1/suite/provision' );
				$req->set_header( 'Content-Type', 'application/json' );
				$req->set_body( (string) wp_json_encode( array( 'slugs' => $clean_install ) ) );
				$resp = ( new SuiteController() )->provision( $req );
				$data = $resp->get_data();
				if ( is_array( $data ) && isset( $data['results'] ) && is_array( $data['results'] ) ) {
					foreach ( $data['results'] as $row ) {
						if ( is_array( $row ) ) {
							$results[] = array(
								'slug'   => (string) ( $row['slug'] ?? '' ),
								'action' => 'install',
								'status' => (string) ( $row['status'] ?? 'manual' ),
							);
						}
					}
				}
			} else {
				foreach ( $clean_install as $slug ) {
					$results[] = array(
						'slug'   => $slug,
						'action' => 'install',
						'status' => 'queued',
					);
				}
			}
		}

		$deactivate_slugs = isset( $plan['deactivate_plugins'] ) && is_array( $plan['deactivate_plugins'] ) ? $plan['deactivate_plugins'] : array();
		foreach ( $deactivate_slugs as $slug ) {
			if ( ! is_string( $slug ) || '' === trim( $slug ) ) {
				continue;
			}
			$clean = sanitize_key( $slug );
			$file  = isset( ConflictDetector::COMPANIONS[ $clean ]['file'] )
				? ConflictDetector::COMPANIONS[ $clean ]['file']
				: $clean . '/' . $clean . '.php';
			if ( function_exists( 'deactivate_plugins' ) ) {
				deactivate_plugins( $file, true );
				$results[] = array(
					'slug'   => $clean,
					'action' => 'deactivate',
					'status' => 'deactivated',
				);
			} else {
				$results[] = array(
					'slug'   => $clean,
					'action' => 'deactivate',
					'status' => 'skipped',
				);
			}
		}

		if ( ! empty( $plan['unbind_license'] ) ) {
			$identity            = $this->repository->get_identity();
			$identity['binding'] = array(
				'status'       => 'unbound',
				'site_hash'    => null,
				'credential'   => null,
				'bound_at'     => null,
				'challenge_id' => null,
			);
			$this->repository->set_identity( $identity );
			$results[] = array(
				'slug'   => 'wpcy_binding',
				'action' => 'unbind_license',
				'status' => 'unbound',
			);
		}

		return $results;
	}
}
