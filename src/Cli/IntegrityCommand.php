<?php
/**
 * WP-CLI: `wp wpcy integrity check`
 *
 * Verifies core files against optional `wpcy-integrity.json` and reports
 * any cached cloud compliance state in a unified structured payload.
 *
 * @package WenPai\ChinaYes\Cli
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Cli;

use WenPai\ChinaYes\Core\CloudCompliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verifies plugin file integrity and prints cloud compliance status if present.
 */
final class IntegrityCommand {

	/**
	 * Verify core plugin files against `wpcy-integrity.json` when present.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return int
	 */
	public function check( $args, $assoc_args ): int {
		unset( $args, $assoc_args );
		$payload = $this->check_data();
		StatusCommand::emit( $payload );
		return ! empty( $payload['clean'] ) ? 0 : 1;
	}

	/**
	 * Build structured integrity + compliance snapshot.
	 *
	 * @param string|null $plugin_root Optional plugin root override for tests.
	 * @return array<string, mixed>
	 */
	public function check_data( ?string $plugin_root = null ): array {
		$report     = CloudCompliance::check_integrity( $plugin_root );
		$compliance = CloudCompliance::current_state();
		if ( null !== $compliance ) {
			$report['cloud_compliance'] = $compliance;
		}
		return $report;
	}
}
