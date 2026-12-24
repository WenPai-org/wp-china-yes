<?php
/**
 * WP-CLI: `wp wpcy audit export --format=markdown|json`
 *
 * @package WenPai\ChinaYes\Cli
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Cli;

use WenPai\ChinaYes\Agent\AgentAuditLog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports the read-only Agent audit log in Markdown or JSON format.
 */
final class AuditCommand {

	/**
	 * Export Agent audit log entries.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format (`markdown` or `json`). Defaults to `markdown`.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return void
	 */
	public function export( $args, $assoc_args ): void {
		unset( $args );
		$format  = isset( $assoc_args['format'] ) ? strtolower( trim( (string) $assoc_args['format'] ) ) : 'markdown';
		$content = $this->render_export( $format );
		if ( class_exists( '\WP_CLI' ) ) {
			\WP_CLI::line( $content );
			return;
		}
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI stdout export.
	}

	/**
	 * Produce formatted export text (`markdown` or `json`).
	 *
	 * @param string $format Target format.
	 */
	public function render_export( string $format = 'markdown' ): string {
		return 'json' === strtolower( trim( $format ) )
			? AgentAuditLog::export_json()
			: AgentAuditLog::export_markdown();
	}
}
