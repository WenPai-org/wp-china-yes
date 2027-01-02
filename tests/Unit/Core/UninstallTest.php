<?php
/**
 * Cleanup done by uninstall.php, single site and multisite.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Apps\DataStore;
use WenPai\ChinaYes\Core\Plugin;

/**
 * Runs uninstall.php in a child PHP process against recording stubs.
 */
class UninstallTest extends TestCase {

	/**
	 * Run the harness and decode the recorded calls.
	 *
	 * @param string $mode single, multisite or no-constant.
	 * @return array<int, array<int, mixed>>
	 */
	private function run_uninstall( string $mode ): array {
		$harness = dirname( __DIR__, 2 ) . '/fixtures/uninstall-harness.php';
		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $harness ) . ' ' . escapeshellarg( $mode );
		$output  = array();
		$status  = 0;
		exec( $command, $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- isolated child process so uninstall.php can exit and define constants.
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$calls = json_decode( implode( "\n", $output ), true );
		$this->assertIsArray( $calls );
		return $calls;
	}

	/**
	 * Option names deleted on one blog.
	 *
	 * @param array<int, array<int, mixed>> $calls Calls.
	 * @param int                           $blog  Blog id.
	 * @return string[]
	 */
	private function deleted_options( array $calls, int $blog ): array {
		$names = array();
		foreach ( $calls as $call ) {
			if ( 'delete_option' === $call[0] && $blog === $call[1] ) {
				$names[] = $call[2];
			}
		}
		return $names;
	}

	/**
	 * Cron hooks cleared on one blog.
	 *
	 * @param array<int, array<int, mixed>> $calls Calls.
	 * @param int                           $blog  Blog id.
	 * @return string[]
	 */
	private function cleared_cron_hooks( array $calls, int $blog ): array {
		$hooks = array();
		foreach ( $calls as $call ) {
			if ( 'wp_clear_scheduled_hook' === $call[0] && $blog === $call[1] ) {
				$hooks[] = $call[2];
			}
		}
		return $hooks;
	}

	/**
	 * Single site drops wizard/provider state, clears all 7 cron hooks, and retains core + app_data state.
	 */
	public function test_single_site_deletes_onboarding_flag() {
		$calls   = $this->run_uninstall( 'single' );
		$deleted = $this->deleted_options( $calls, 1 );
		$cleared = $this->cleared_cron_hooks( $calls, 1 );

		$this->assertContains( 'wpcy_onboarding_redirected', $deleted );
		$this->assertContains( 'wpcy_maintenance_mode', $deleted );
		$this->assertContains( 'wpcy_providers', $deleted );
		$this->assertContains( 'wpcy_pending_plans', $deleted );
		$this->assertContains( 'wpcy_agent_snapshots', $deleted );
		$this->assertContains( 'wpcy_agent_audit_log', $deleted );
		$this->assertContains( 'wpcy_cloud_compliance_state', $deleted );
		$this->assertNotContains( 'wp_china_yes', $deleted );
		$this->assertNotContains( DataStore::SCHEMA_VERSION_OPTION, $deleted );
		$this->assertSame( Plugin::CRON_HOOKS, $cleared );
	}

	/**
	 * Multisite drops state and clears all 7 cron hooks on every site of the network.
	 */
	public function test_multisite_deletes_onboarding_flag_on_every_site() {
		$calls = $this->run_uninstall( 'multisite' );

		foreach ( array( 1, 2, 3 ) as $blog ) {
			$deleted = $this->deleted_options( $calls, $blog );
			$cleared = $this->cleared_cron_hooks( $calls, $blog );
			$this->assertContains( 'wpcy_onboarding_redirected', $deleted, 'blog ' . $blog );
			$this->assertContains( 'wpcy_maintenance_mode', $deleted, 'blog ' . $blog );
			$this->assertContains( 'wpcy_providers', $deleted, 'blog ' . $blog );
			$this->assertNotContains( 'wp_china_yes', $deleted, 'blog ' . $blog );
			$this->assertNotContains( DataStore::SCHEMA_VERSION_OPTION, $deleted, 'blog ' . $blog );
			// Note: on multisite, uninstall.php runs once on the initial blog (1) before walking get_sites(1,2,3).
			foreach ( Plugin::CRON_HOOKS as $hook ) {
				$this->assertContains( $hook, $cleared, 'blog ' . $blog . ' hook ' . $hook );
			}
			if ( 1 !== $blog ) {
				$this->assertSame( Plugin::CRON_HOOKS, $cleared, 'blog ' . $blog );
			}
		}

		$deleted_site_options = array();
		foreach ( $calls as $call ) {
			if ( 'delete_site_option' === $call[0] ) {
				$deleted_site_options[] = $call[2];
			}
		}
		$this->assertContains( 'wpcy_maintenance_mode', $deleted_site_options );
	}

	/**
	 * Fallback cron list in uninstall.php stays synchronized with Plugin::CRON_HOOKS.
	 */
	public function test_uninstall_fallback_cron_list_matches_plugin_constant() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading local uninstall script in unit test.
		$uninstall_src = (string) file_get_contents( dirname( __DIR__, 3 ) . '/uninstall.php' );
		$matched       = preg_match(
			'/function wpcy_uninstall_cron_hooks\(\): void \{(.*?)\n\}/s',
			$uninstall_src,
			$fn_match
		);
		$this->assertSame( 1, $matched );
		preg_match_all( "/'((?:wpcy_|puc_cron_)[a-z0-9_-]+)'/", $fn_match[1], $hook_matches );
		$this->assertSame( Plugin::CRON_HOOKS, $hook_matches[1] );
		$this->assertStringContainsString( 'wpcy_app_data', $uninstall_src );
		$this->assertStringContainsString( DataStore::SCHEMA_VERSION_OPTION, $uninstall_src );
	}

	/**
	 * Without WP_UNINSTALL_PLUGIN nothing is deleted.
	 */
	public function test_requires_uninstall_constant() {
		$this->assertSame( array(), $this->run_uninstall( 'no-constant' ) );
	}
}
