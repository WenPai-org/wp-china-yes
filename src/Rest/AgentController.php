<?php
/**
 * REST controller for Agent governance, pending approvals, 5-snapshot rollback,
 * audit export, 30-minute human unlock, and cloud compliance state.
 *
 * Routes under `/wpcy/v1/agent/*`.
 *
 * @package WenPai\ChinaYes\Rest
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Agent\AgentAuditLog;
use WenPai\ChinaYes\Agent\AgentGovernance;
use WenPai\ChinaYes\Agent\PlanApplier;
use WenPai\ChinaYes\Agent\PlanRecommender;
use WenPai\ChinaYes\Agent\SiteProfileBuilder;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\CloudCompliance;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes `/wpcy/v1/agent/*` endpoints with capability, nonce, and multisite checks.
 */
final class AgentController {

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
	 * Register all `/wpcy/v1/agent/*` routes cleanly.
	 */
	public function register_routes(): void {
		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/site-profile',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_site_profile' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/recommend-plan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'recommend_plan' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/apply-plan',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'apply_plan' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/plans',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_plans' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/plans/(?P<id>[A-Za-z0-9_-]+)/approve',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'approve_plan' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/plans/(?P<id>[A-Za-z0-9_-]+)/reject',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reject_plan' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/snapshots',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_snapshots' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/rollback/(?P<id>[A-Za-z0-9_-]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rollback_snapshot' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/audit/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export_audit' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/unlock',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'toggle_unlock' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			RestModule::NAMESPACE,
			'/agent/compliance',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_compliance' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);
	}

	/**
	 * GET /wpcy/v1/agent/site-profile
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_site_profile( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$profile    = SiteProfileBuilder::build( $this->repository );
		$compliance = CloudCompliance::current_state();
		if ( null !== $compliance ) {
			$profile['cloud_compliance'] = $compliance;
		}
		return RestError::ok( $profile );
	}

	/**
	 * POST /wpcy/v1/agent/recommend-plan
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function recommend_plan( WP_REST_Request $request ): WP_REST_Response {
		$body = SettingsController::body( $request );
		$goal = is_array( $body ) && isset( $body['goal'] ) && is_string( $body['goal'] ) ? $body['goal'] : 'auto';
		$plan = PlanRecommender::recommend( $goal, $this->repository );
		$comp = CloudCompliance::current_state();
		if ( null !== $comp ) {
			$plan['cloud_compliance'] = $comp;
		}
		return RestError::ok( $plan );
	}

	/**
	 * POST /wpcy/v1/agent/apply-plan
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function apply_plan( WP_REST_Request $request ) {
		$body = SettingsController::body( $request );
		$plan = is_array( $body ) ? $body : array();
		$res  = ( new PlanApplier( $this->repository ) )->apply( $plan );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$status = 'pending_approval' === (string) ( $res['status'] ?? '' ) ? 202 : 200;
		return RestError::ok( $res, $status );
	}

	/**
	 * GET /wpcy/v1/agent/plans
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function list_plans( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		return RestError::ok(
			array(
				'plans' => AgentGovernance::list_pending_plans(),
			)
		);
	}

	/**
	 * POST /wpcy/v1/agent/plans/{id}/approve
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function approve_plan( WP_REST_Request $request ) {
		$id  = sanitize_key( (string) $request->get_param( 'id' ) );
		$res = ( new PlanApplier( $this->repository ) )->approve_pending_plan( $id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return RestError::ok( $res );
	}

	/**
	 * POST /wpcy/v1/agent/plans/{id}/reject
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function reject_plan( WP_REST_Request $request ) {
		$id  = sanitize_key( (string) $request->get_param( 'id' ) );
		$res = ( new PlanApplier( $this->repository ) )->reject_pending_plan( $id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return RestError::ok( $res );
	}

	/**
	 * GET /wpcy/v1/agent/snapshots
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function list_snapshots( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$items = array();
		foreach ( AgentGovernance::list_snapshots() as $snap ) {
			$items[] = array(
				'id'         => (string) ( $snap['id'] ?? '' ),
				'created_at' => (string) ( $snap['created_at'] ?? '' ),
				'reason'     => (string) ( $snap['reason'] ?? '' ),
			);
		}
		return RestError::ok( array( 'snapshots' => $items ) );
	}

	/**
	 * POST /wpcy/v1/agent/rollback/{id}
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function rollback_snapshot( WP_REST_Request $request ) {
		$id  = sanitize_key( (string) $request->get_param( 'id' ) );
		$res = ( new PlanApplier( $this->repository ) )->rollback_snapshot( $id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return RestError::ok( $res );
	}

	/**
	 * GET /wpcy/v1/agent/audit/export?format=markdown|json
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function export_audit( WP_REST_Request $request ): WP_REST_Response {
		$raw_fmt = (string) $request->get_param( 'format' );
		$format  = 'json' === strtolower( trim( $raw_fmt ) ) ? 'json' : 'markdown';
		$content = 'json' === $format ? AgentAuditLog::export_json() : AgentAuditLog::export_markdown();

		return RestError::ok(
			array(
				'format'   => $format,
				'filename' => 'wpcy-agent-audit.' . ( 'json' === $format ? 'json' : 'md' ),
				'count'    => count( AgentAuditLog::all() ),
				'content'  => $content,
			)
		);
	}

	/**
	 * POST /wpcy/v1/agent/unlock
	 *
	 * Grants or clears the 30-minute temporary human unlock in Agent Mode.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function toggle_unlock( WP_REST_Request $request ) {
		$body   = SettingsController::body( $request );
		$action = is_array( $body ) && isset( $body['action'] ) && is_string( $body['action'] )
			? sanitize_key( $body['action'] )
			: 'unlock';

		if ( 'relock' === $action ) {
			UiMode::clear_temp_unlock();
			return RestError::ok(
				array(
					'status'                   => 'locked',
					'remaining_unlock_minutes' => 0,
				)
			);
		}

		if ( UiMode::is_hard_locked() ) {
			return RestError::make(
				'wpcy_agent_hard_locked',
				__( '当前站点已通过 wp-config.php 常量 WPCY_AGENT_LOCK 硬锁定为 Agent 模式，不支持界面解锁。', 'wp-china-yes' ),
				403
			);
		}

		UiMode::grant_temp_unlock();
		return RestError::ok(
			array(
				'status'                   => 'unlocked',
				'remaining_unlock_minutes' => UiMode::remaining_unlock_minutes(),
			)
		);
	}

	/**
	 * GET /wpcy/v1/agent/compliance
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_compliance( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$state = CloudCompliance::current_state();
		return RestError::ok(
			array(
				'active'     => null !== $state,
				'compliance' => $state,
			)
		);
	}
}
