<?php
/**
 * WP-CLI: `wp wpcy plan list|approve|reject`
 *
 * Out-of-band human approval/rejection for pending L2 Agent plans.
 *
 * @package WenPai\ChinaYes\Cli
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Cli;

use WenPai\ChinaYes\Agent\AgentGovernance;
use WenPai\ChinaYes\Agent\PlanApplier;
use WenPai\ChinaYes\Config\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists, approves, or rejects pending L2 Agent plans.
 */
final class PlanCommand {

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
	 * List active pending L2 plans.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return void
	 */
	public function list_plans( $args, $assoc_args ): void {
		unset( $args, $assoc_args );
		StatusCommand::emit( array( 'plans' => AgentGovernance::list_pending_plans() ) );
	}

	/**
	 * Approve and execute a pending L2 plan by ID.
	 *
	 * ## OPTIONS
	 *
	 * <plan_id>
	 * : Pending plan identifier (e.g. `plan_xxxxxxxxxxxx`).
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return int
	 */
	public function approve( $args, $assoc_args ): int {
		unset( $assoc_args );
		$plan_id = isset( $args[0] ) ? sanitize_key( (string) $args[0] ) : '';
		$res     = ( new PlanApplier( $this->repository ) )->approve_pending_plan( $plan_id );
		if ( is_wp_error( $res ) ) {
			StatusCommand::emit(
				array(
					'ok'      => false,
					'code'    => $res->get_error_code(),
					'message' => $res->get_error_message(),
				)
			);
			return 1;
		}
		StatusCommand::emit( $res );
		return 0;
	}

	/**
	 * Reject a pending L2 plan by ID.
	 *
	 * ## OPTIONS
	 *
	 * <plan_id>
	 * : Pending plan identifier.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return int
	 */
	public function reject( $args, $assoc_args ): int {
		unset( $assoc_args );
		$plan_id = isset( $args[0] ) ? sanitize_key( (string) $args[0] ) : '';
		$res     = ( new PlanApplier( $this->repository ) )->reject_pending_plan( $plan_id );
		if ( is_wp_error( $res ) ) {
			StatusCommand::emit(
				array(
					'ok'      => false,
					'code'    => $res->get_error_code(),
					'message' => $res->get_error_message(),
				)
			);
			return 1;
		}
		StatusCommand::emit( $res );
		return 0;
	}
}
