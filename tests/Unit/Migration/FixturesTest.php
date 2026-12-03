<?php
/**
 * Synthetic 3.x legacy-option fixtures: dry-run, execute, schema, leftover 3.x, rollback.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Migration;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Cli\MigrateCommand;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Config\Validator;
use WenPai\ChinaYes\Migration\Backup;
use WenPai\ChinaYes\Migration\LegacyReader;
use WenPai\ChinaYes\Migration\Runner;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-option-stubs.php';
require_once __DIR__ . '/FixturesTestHarnessTrait.php';

/**
 * Fixture-driven migration. Does not load WordPress.
 */
class FixturesTest extends TestCase {

	use FixturesTestHarnessTrait;

	/**
	 * Synthetic legacy-option fixtures under tests/fixtures/legacy-options/ (see README.md there).
	 *
	 * @return array<string, array{0: string}>
	 */
	public function fixture_files(): array {
		return array(
			'single-3.6.2-01'           => array( 'single-3.6.2-01.json' ),
			'single-3.8-02'             => array( 'single-3.8-02.json' ),
			'single-3.9.3-03'           => array( 'single-3.9.3-03.json' ),
			'multisite-3.7.1-04'        => array( 'multisite-3.7.1-04.json' ),
			'multisite-3.8-05'          => array( 'multisite-3.8-05.json' ),
			'multisite-3.8-06'          => array( 'multisite-3.8-06.json' ),
			'single-3.9-07-store-proxy' => array( 'single-3.9-07-store-proxy.json' ),
			'single-3.9-08-admincdn'    => array( 'single-3.9-08-admincdn-files-admin.json' ),
		);
	}

	/**
	 * Dry-run kept / ignored sets match the §7.2 table (order ignored).
	 *
	 * @dataProvider fixture_files
	 *
	 * @param string $file Fixture basename.
	 */
	public function test_dry_run_kept_ignored_sets( string $file ) {
		$loaded = $this->load_fixture( $file );
		$this->install_legacy( $loaded );

		$report = ( new Runner() )->dry_run();

		$this->assertEqualsCanonicalizing( $this->expected_kept( $file ), $report->kept(), $file . ' kept' );
		$this->assertEqualsCanonicalizing( $this->expected_ignored( $file ), $report->ignored(), $file . ' ignored' );
		$this->assert_mapped_values( $file, $report->settings() );
		$this->assert_legacy_untouched( $loaded );
		$this->assertArrayNotHasKey( Schema::SETTINGS, OptionStore::$options );
		$this->assertArrayNotHasKey( Schema::NETWORK_SETTINGS, OptionStore::$site_options );
	}

	/**
	 * Execute writes a schema-valid 4.0 option, leaves wp_china_yes, records backup.
	 *
	 * @dataProvider fixture_files
	 *
	 * @param string $file Fixture basename.
	 */
	public function test_execute_validates_and_keeps_legacy( string $file ) {
		$loaded = $this->load_fixture( $file );
		$this->install_legacy( $loaded );

		$report = ( new Runner() )->execute();

		$this->assertEqualsCanonicalizing( $this->expected_kept( $file ), $report->kept(), $file . ' kept' );
		$this->assertEqualsCanonicalizing( $this->expected_ignored( $file ), $report->ignored(), $file . ' ignored' );
		$this->assert_mapped_values( $file, $report->settings() );
		$this->assert_legacy_untouched( $loaded );

		$option = $this->is_network( $loaded ) ? Schema::NETWORK_SETTINGS : Schema::SETTINGS;
		$stored = $this->stored_settings( $loaded );
		$this->assertIsArray( $stored );
		$this->assertSame( $report->settings(), $stored );

		$validator = new Validator();
		$clean     = $validator->sanitize( $stored, $option );
		$this->assertSame( array(), $validator->warnings(), $file . ' schema warnings' );
		$this->assertSame( $stored, $clean );

		$backup = $this->stored_backup( $loaded );
		$this->assertNotSame( array(), $backup );
		$this->assertArrayHasKey( 'from_version', $backup );
		$this->assertArrayHasKey( 'migrated_at', $backup );
		$this->assertArrayHasKey( 'legacy_hash', $backup );
		$this->assertArrayHasKey( 'ignored_fields', $backup );
		$this->assertSame( Backup::hash( $loaded['wp_china_yes'] ), $backup['legacy_hash'] );
		$this->assertEqualsCanonicalizing( $report->ignored(), $backup['ignored_fields'] );
		$this->assertArrayNotHasKey( 'credential', $backup );
		$this->assertArrayNotHasKey( 'bridge', $backup );
	}

	/**
	 * Execute is idempotent: second run keeps 3.x and rewrites the same 4.0 document.
	 *
	 * @dataProvider fixture_files
	 *
	 * @param string $file Fixture basename.
	 */
	public function test_execute_is_idempotent( string $file ) {
		$loaded = $this->load_fixture( $file );
		$this->install_legacy( $loaded );

		$first  = ( new Runner() )->execute();
		$second = ( new Runner() )->execute();

		$this->assertSame( $first->settings(), $second->settings() );
		$this->assertEqualsCanonicalizing( $first->kept(), $second->kept() );
		$this->assertEqualsCanonicalizing( $first->ignored(), $second->ignored() );
		$this->assert_legacy_untouched( $loaded );
	}

	/**
	 * Rollback drops 4.0 options and backup; never writes into wp_china_yes.
	 *
	 * @dataProvider fixture_files
	 *
	 * @param string $file Fixture basename.
	 */
	public function test_rollback_restores_without_rewriting_legacy( string $file ) {
		$loaded = $this->load_fixture( $file );
		$this->install_legacy( $loaded );

		$runner = new Runner();
		$runner->execute();
		$this->assertTrue( $runner->rollback() );

		$this->assert_legacy_untouched( $loaded );

		if ( $this->is_network( $loaded ) ) {
			$this->assertArrayNotHasKey( Schema::NETWORK_SETTINGS, OptionStore::$site_options );
			$this->assertArrayNotHasKey( Schema::MIGRATION_BACKUP, OptionStore::$site_options );
			$this->assertArrayNotHasKey( Runner::REPORT_OPTION, OptionStore::$site_options );
		} else {
			$this->assertArrayNotHasKey( Schema::SETTINGS, OptionStore::$options );
			$this->assertArrayNotHasKey( Schema::MIGRATION_BACKUP, OptionStore::$options );
			$this->assertArrayNotHasKey( Runner::REPORT_OPTION, OptionStore::$options );
		}

		$this->assertFalse( $runner->rollback() );
	}

	/**
	 * Telemetry keys are ignored when present and omitted from the report when absent.
	 */
	public function test_telemetry_keys_never_migrate() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'              => 'off',
			'telemetry'          => 'off',
			'telemetry_site_url' => 'https://example.com',
		);

		$report = ( new Runner() )->dry_run();

		$this->assertContains( 'telemetry', $report->ignored() );
		$this->assertContains( 'telemetry_site_url', $report->ignored() );
		$this->assertSame( 'not_migrated', $report->ignored_reasons()['telemetry'] );
		$this->assertSame( 'not_migrated', $report->ignored_reasons()['telemetry_site_url'] );
		$this->assertNotContains( 'telemetry', $report->kept() );

		$three = $this->load_fixture( 'single-3.9.3-03.json' );
		$this->assertArrayNotHasKey( 'telemetry', $three['wp_china_yes'] );
		OptionStore::reset();
		$this->install_legacy( $three );
		$from_three = ( new Runner() )->dry_run();
		$this->assertNotContains( 'telemetry', $from_three->ignored() );
		$this->assertNotContains( 'telemetry', $from_three->kept() );
	}

	/**
	 * Only admincdn_public present: googlefonts/cdnjs map; files/dev absent.
	 */
	public function test_public_assets_from_admincdn_public_only() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'admincdn_public' => array( 'googlefonts', 'cdnjs' ),
		);

		$report = ( new Runner() )->dry_run();

		$this->assertSame( array( 'google_fonts', 'cdnjs' ), $report->settings()['connectivity']['public_assets']['items'] );
		$this->assertContains( 'admincdn_public', $report->kept() );
		$this->assertNotContains( 'admincdn_public', $report->ignored() );
	}

	/**
	 * Unknown jquery and react tokens are unsupported_whitelist.
	 */
	public function test_jquery_react_are_unsupported_whitelist() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'admincdn_public' => array( 'googlefonts', 'jquery', 'react' ),
		);

		$report = ( new Runner() )->dry_run();

		$this->assertSame( array( 'google_fonts' ), $report->settings()['connectivity']['public_assets']['items'] );
		$this->assertContains( 'jquery', $report->ignored() );
		$this->assertContains( 'react', $report->ignored() );
		$this->assertSame( 'unsupported_whitelist', $report->ignored_reasons()['jquery'] );
		$this->assertSame( 'unsupported_whitelist', $report->ignored_reasons()['react'] );
	}

	/**
	 * All three admincdn_public / files / dev keys missing → schema default five items.
	 */
	public function test_public_assets_default_when_admincdn_keys_absent() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store' => 'off',
		);

		$report = ( new Runner() )->dry_run();

		$this->assertSame( Schema::PUBLIC_ASSETS, $report->settings()['connectivity']['public_assets']['items'] );
		$this->assertCount( 5, $report->settings()['connectivity']['public_assets']['items'] );
	}

	/**
	 * §5: store=proxy is equivalent to wenpai → connectivity.wordpress_org=auto.
	 */
	public function test_store_proxy_maps_like_wenpai() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store' => 'proxy',
		);

		$report = ( new Runner() )->dry_run();

		$this->assertContains( 'store', $report->kept() );
		$this->assertNotContains( 'store', $report->ignored() );
		$this->assertSame( 'auto', $report->settings()['connectivity']['wordpress_org'] );
	}

	/**
	 * §5: hide_option / hide_menu / hide_menu_confirm any true. 4.0 has no white-label menu.
	 */
	public function test_hide_keys_are_discarded_not_mapped() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'             => 'off',
			'hide'              => true,
			'hide_option'       => '1',
			'hide_menu'         => true,
			'hide_menu_confirm' => array( 'yes' ),
		);

		$report = ( new Runner() )->dry_run();
		$json   = wp_json_encode( $report->settings() );

		foreach ( array( 'hide', 'hide_option', 'hide_menu', 'hide_menu_confirm' ) as $key ) {
			$this->assertContains( $key, $report->ignored(), $key );
			$this->assertNotContains( $key, $report->kept(), $key );
			$this->assertSame( 'feature_removed', $report->ignored_reasons()[ $key ], $key );
		}

		$this->assertIsString( $json );
		$this->assertStringNotContainsString( 'hide_option', $json );
		$this->assertStringNotContainsString( 'hide_menu', $json );
		$this->assert_modules_connectivity_keys_match_schema( $report->settings() );
	}
}
