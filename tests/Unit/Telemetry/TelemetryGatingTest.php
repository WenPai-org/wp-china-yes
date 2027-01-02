<?php
/**
 * TelemetryModule gating tests: offline mode, Help-page opt-out, white-label hide_links, and localhost.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.1
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Telemetry;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Core\SuiteTelemetry;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Telemetry\TelemetryModule;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-telemetry-stubs.php';

/**
 * Verifies TelemetryModule respects offline mode, opt-out, white-label suppression, and localhost filtering.
 */
class TelemetryGatingTest extends TestCase {

	/**
	 * Recorded wp_remote_post calls.
	 *
	 * @var array<int, array{url: string, args: array<string, mixed>}>
	 */
	public static array $posts = array();

	/**
	 * Reset stores before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		OptionStore::reset();
		TelemetryStore::reset();
		self::$posts = array();

		if ( ! function_exists( 'wp_remote_post' ) ) {
			require_once __DIR__ . '/wp-telemetry-http-stub.php';
		}
	}

	/**
	 * Localhost and private/dev hosts skip scheduling and sending.
	 */
	public function test_skips_localhost_and_private_hosts(): void {
		foreach ( array( 'http://localhost:8888', 'http://192.168.1.10', 'https://dev.local', 'https://site.example' ) as $url ) {
			TelemetryStore::reset();
			self::$posts              = array();
			TelemetryStore::$site_url = $url;

			$module = new TelemetryModule( new Repository() );
			$module->ensure_scheduled();
			$module->send_report();

			$this->assertArrayNotHasKey( TelemetryModule::CRON_HOOK, TelemetryStore::$scheduled, 'Should not schedule for ' . $url );
			$this->assertSame( array(), self::$posts, 'Should not send for ' . $url );
		}
	}

	/**
	 * Help-page opt-out (`wpcy_telemetry_opt_in = 0`) skips scheduling and sending.
	 */
	public function test_skips_when_opted_out(): void {
		TelemetryStore::$site_url                              = 'https://site.wenpai.org';
		OptionStore::$options[ SuiteTelemetry::OPT_IN_OPTION ] = 0;

		$module = new TelemetryModule( new Repository() );
		$module->ensure_scheduled();
		$module->send_report();

		$this->assertArrayNotHasKey( TelemetryModule::CRON_HOOK, TelemetryStore::$scheduled );
		$this->assertSame( array(), self::$posts );
	}

	/**
	 * White-Label enabled with hide_links skips scheduling and sending.
	 */
	public function test_skips_when_whitelabel_hide_links_enabled(): void {
		TelemetryStore::$site_url = 'https://site.wenpai.org';
		TelemetryStore::$transients[ EntitlementsModule::TRANSIENT_FRESH ] = array(
			array(
				'service' => 'oem',
				'status'  => 'active',
			),
		);
		$settings                                      = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']    = true;
		$settings['admin']['whitelabel']['hide_links'] = true;
		OptionStore::$options[ Schema::SETTINGS ]      = $settings;

		$module = new TelemetryModule( new Repository() );
		$module->ensure_scheduled();
		$module->send_report();

		$this->assertArrayNotHasKey( TelemetryModule::CRON_HOOK, TelemetryStore::$scheduled );
		$this->assertSame( array(), self::$posts );
	}

	/**
	 * WENPAI_OFFLINE_MODE skips scheduling and sending.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_skips_when_offline_mode_constant_enabled(): void {
		define( 'WENPAI_OFFLINE_MODE', true );
		TelemetryStore::$site_url = 'https://site.wenpai.org';

		$module = new TelemetryModule( new Repository() );
		$module->ensure_scheduled();
		$module->send_report();

		$this->assertArrayNotHasKey( TelemetryModule::CRON_HOOK, TelemetryStore::$scheduled );
		$this->assertSame( array(), self::$posts );
	}

	/**
	 * Unset opt-in option strictly defaults OFF per D-54 and skips scheduling/sending.
	 */
	public function test_skips_when_unset_default_off(): void {
		TelemetryStore::$site_url = 'https://site.wenpai.org';

		$module = new TelemetryModule( new Repository() );
		$module->ensure_scheduled();
		$module->send_report();

		$this->assertArrayNotHasKey( TelemetryModule::CRON_HOOK, TelemetryStore::$scheduled );
		$this->assertSame( array(), self::$posts );
	}

	/**
	 * Public opted-in site sends compatibility report normally.
	 */
	public function test_sends_when_public_and_opted_in(): void {
		TelemetryStore::$site_url                              = 'https://site.wenpai.org';
		OptionStore::$options[ SuiteTelemetry::OPT_IN_OPTION ] = 1;

		$module = new TelemetryModule( new Repository() );
		$module->ensure_scheduled();
		$this->assertTrue( TelemetryStore::$scheduled[ TelemetryModule::CRON_HOOK ] );

		$module->send_report();
		$this->assertCount( 1, self::$posts );
		$this->assertSame( TelemetryModule::ENDPOINT, self::$posts[0]['url'] );
	}
}
