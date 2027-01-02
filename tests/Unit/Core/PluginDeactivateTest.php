<?php
/**
 * Plugin::deactivate() clears all 7 scheduled plugin cron hooks, network-wide on multisite.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\Announcements\AnnouncementsModule;
use WenPai\ChinaYes\Connectivity\PublicAssets\Manifest;
use WenPai\ChinaYes\Connectivity\PublicAssets\SlowResourceRuleset;
use WenPai\ChinaYes\Core\InstallRegistration;
use WenPai\ChinaYes\Core\Plugin;
use WenPai\ChinaYes\Core\SuiteTelemetry;
use WenPai\ChinaYes\Diagnostics\DiagnosticsModule;
use WenPai\ChinaYes\Services\Catalog\PublicCatalog;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Services\SiteBinding\SiteBindingModule;
use WenPai\ChinaYes\Telemetry\TelemetryModule;

/**
 * Cron events are per site: a network deactivation must clear every site,
 * not only the main one. Separate processes keep these stubs isolated.
 */
class PluginDeactivateTest extends TestCase {

	/**
	 * Load stubs and set up the network.
	 *
	 * @param bool  $multisite Multisite flag.
	 * @param int[] $sites     Site ids.
	 * @return void
	 */
	private function network( bool $multisite, array $sites ): void {
		require_once __DIR__ . '/wp-deactivate-stubs.php';
		DeactivateStore::$multisite       = $multisite;
		DeactivateStore::$sites           = $sites;
		DeactivateStore::$blog            = 1;
		DeactivateStore::$stack           = array();
		DeactivateStore::$cleared         = array();
		DeactivateStore::$get_sites_calls = array();
		DeactivateStore::$throw_on_blog   = 0;
	}

	/**
	 * Blog ids whose full set of 7 plugin cron hooks was cleared.
	 *
	 * @return int[]
	 */
	private function cleared_blogs(): array {
		$expected = Plugin::CRON_HOOKS;
		$per_blog = count( $expected );
		$this->assertSame( 0, count( DeactivateStore::$cleared ) % $per_blog, 'Expected complete 7-hook batches per blog.' );

		$chunks = array_chunk( DeactivateStore::$cleared, $per_blog );
		$blogs  = array();
		foreach ( $chunks as $chunk ) {
			$blog_id = $chunk[0][0];
			$hooks   = array();
			foreach ( $chunk as $row ) {
				$this->assertSame( $blog_id, $row[0] );
				$hooks[] = $row[1];
			}
			$this->assertSame( $expected, $hooks );
			$blogs[] = $blog_id;
		}
		return $blogs;
	}

	/**
	 * Plugin::CRON_HOOKS enumerates all 7 scheduled hooks and plugin header keeps 4.0.0 + /languages.
	 */
	public function test_cron_hooks_constant_and_plugin_headers() {
		$expected = array(
			'wpcy_daily_telemetry',
			'wpcy_announcements_refresh',
			'wpcy_slow_resource_ruleset_sync',
			'wpcy_diagnostics_check',
			'wpcy_mirror_manifest_sync',
			'wpcy_sync_public_catalog',
			'wpcy_binding_confirm',
			'wpcy_usage_beacon',
			'wpcy_install_register_sync',
			'wpcy_entitlements_maybe_refresh',
			'puc_cron_check_updates-wp-china-yes',
		);

		$this->assertSame( $expected, Plugin::CRON_HOOKS );
		$this->assertSame(
			array(
				TelemetryModule::CRON_HOOK,
				AnnouncementsModule::CRON_HOOK,
				SlowResourceRuleset::CRON_HOOK,
				DiagnosticsModule::CRON_HOOK,
				Manifest::CRON_HOOK,
				PublicCatalog::CRON_HOOK,
				SiteBindingModule::CRON_HOOK,
				SuiteTelemetry::CRON_HOOK,
				InstallRegistration::CRON_HOOK,
				EntitlementsModule::CRON_HOOK,
				'puc_cron_check_updates-wp-china-yes',
			),
			Plugin::CRON_HOOKS
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading local plugin source file in unit test.
		$main_file = (string) file_get_contents( dirname( __DIR__, 3 ) . '/wp-china-yes.php' );
		$this->assertStringContainsString( ' * Version: 4.0.0', $main_file );
		$this->assertStringContainsString( ' * Requires PHP: 8.0', $main_file );
		$this->assertStringContainsString( ' * Domain Path: /languages', $main_file );

		$pot_path = dirname( __DIR__, 3 ) . '/languages/wp-china-yes.pot';
		$this->assertFileExists( $pot_path );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading local POT file in unit test.
		$pot = (string) file_get_contents( $pot_path );
		$this->assertStringContainsString( 'Project-Id-Version: 文派叶子 4.0.0', $pot );
		$this->assertStringContainsString( 'X-Domain: wp-china-yes', $pot );
		$this->assertStringNotContainsString( 'gapp-', $pot );
	}

	/**
	 * Single site: one clear on the current site, no site query.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_single_site_clears_current_site() {
		$this->network( false, array( 1 ) );

		Plugin::deactivate( false );

		$this->assertSame( array( 1 ), $this->cleared_blogs() );
		$this->assertSame( array(), DeactivateStore::$get_sites_calls );
	}

	/**
	 * Network deactivation clears every site, paged by DEACTIVATE_SITES_BATCH,
	 * and returns to the original blog.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_network_deactivation_clears_every_site_in_batches() {
		$sites = range( 1, 250 );
		$this->network( true, $sites );

		Plugin::deactivate( true );

		$this->assertSame( $sites, $this->cleared_blogs() );
		$this->assertSame( 1, DeactivateStore::$blog );
		$this->assertSame( array(), DeactivateStore::$stack );

		$this->assertCount( 3, DeactivateStore::$get_sites_calls );
		$offsets = array();
		foreach ( DeactivateStore::$get_sites_calls as $args ) {
			$this->assertSame( 'ids', $args['fields'] );
			$this->assertSame( Plugin::DEACTIVATE_SITES_BATCH, $args['number'] );
			$this->assertSame( 1, $args['network_id'] );
			$offsets[] = $args['offset'];
		}
		$this->assertSame( array( 0, 100, 200 ), $offsets );
	}

	/**
	 * Exactly one full page: the follow-up page is empty and the loop stops.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_network_deactivation_full_page_stops_on_empty_page() {
		$sites = range( 1, Plugin::DEACTIVATE_SITES_BATCH );
		$this->network( true, $sites );

		Plugin::deactivate( true );

		$this->assertSame( $sites, $this->cleared_blogs() );
		$this->assertCount( 2, DeactivateStore::$get_sites_calls );
	}

	/**
	 * If wp_clear_scheduled_hook() throws on a site, restore_current_blog()
	 * still runs and the request is back on the original site.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_network_deactivation_restores_blog_when_clear_throws() {
		$this->network( true, array( 1, 2, 3 ) );
		DeactivateStore::$throw_on_blog = 2;

		$thrown = null;
		try {
			Plugin::deactivate( true );
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}

		$this->assertInstanceOf( \RuntimeException::class, $thrown );
		$this->assertSame( 1, DeactivateStore::$blog );
		$this->assertSame( array(), DeactivateStore::$stack );
		$this->assertSame( array( 1 ), $this->cleared_blogs() );
	}

	/**
	 * Multisite, deactivated on one site only: that site alone is cleared.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_multisite_single_site_deactivation_clears_current_site_only() {
		$this->network( true, array( 1, 2, 3 ) );
		DeactivateStore::$blog = 2;

		Plugin::deactivate( false );

		$this->assertSame( array( 2 ), $this->cleared_blogs() );
		$this->assertSame( array(), DeactivateStore::$get_sites_calls );
	}
}
