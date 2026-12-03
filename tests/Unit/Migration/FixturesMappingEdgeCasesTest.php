<?php
/**
 * Legacy option migration mapping edge-case and CLI tests.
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
 * Mapping edge-case and CLI migration tests. Does not load WordPress.
 */
class FixturesMappingEdgeCasesTest extends TestCase {

	use FixturesTestHarnessTrait;

	/**
	 * §5: 3.8 admincdn=['admin'] and 3.9 admincdn_files=['admin'] land on the same 4.0 public_assets.
	 */
	public function test_admincdn_v38_and_files_admin_same_public_assets() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'    => 'off',
			'admincdn' => array( 'admin' ),
		);
		$from_v38                                     = ( new Runner() )->dry_run();

		OptionStore::reset();
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'          => 'off',
			'admincdn_files' => array( 'admin' ),
		);
		$from_files                                   = ( new Runner() )->dry_run();

		$this->assertSame( array(), $from_v38->settings()['connectivity']['public_assets']['items'] );
		$this->assertSame( 'both', $from_v38->settings()['connectivity']['public_assets']['scope'] );
		$this->assertSame(
			$from_v38->settings()['connectivity']['public_assets'],
			$from_files->settings()['connectivity']['public_assets']
		);
		$this->assertNotContains( 'admin', $from_v38->settings()['connectivity']['public_assets']['items'] );
		$this->assertNotContains( 'admin', $from_files->settings()['connectivity']['public_assets']['items'] );
		$this->assertArrayNotHasKey( 'admin_assets', $from_v38->settings() );
		$this->assertArrayNotHasKey( 'admin_assets', $from_files->settings() );
		$this->assertContains( 'admincdn', $from_v38->ignored() );
		$this->assertNotContains( 'admin', $from_v38->ignored() );
		$this->assertContains( 'admincdn_files', $from_files->kept() );
		$this->assertNotContains( 'admin', $from_files->ignored() );
		$this->assertStringContainsString( '后台静态加速已取消（易致后台界面问题）', implode( ' ', $from_v38->to_array()['messages'] ) );
	}

	/**
	 * 3.8 admincdn mixed tokens: mapped enum + ignored admin/bootstrapcdn.
	 */
	public function test_admincdn_v38_mixed_tokens_map_and_ignore() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'    => 'off',
			'admincdn' => array( 'admin', 'googlefonts', 'jsdelivr', 'bootstrapcdn' ),
		);

		$report = ( new Runner() )->dry_run();

		$this->assertSame(
			array( 'google_fonts', 'jsdelivr' ),
			$report->settings()['connectivity']['public_assets']['items']
		);
		$this->assertArrayNotHasKey( 'admin_assets', $report->settings() );
		$this->assertContains( 'admincdn', $report->ignored() );
		$this->assertNotContains( 'admin', $report->ignored() );
		$this->assertContains( 'bootstrapcdn', $report->ignored() );
		$this->assertSame( 'unsupported_whitelist', $report->ignored_reasons()['bootstrapcdn'] );
		$this->assertNotContains( 'googlefonts', $report->ignored() );
		$this->assertNotContains( 'jsdelivr', $report->ignored() );
	}

	/**
	 * 3.x frontend token is ignored as unsupported_whitelist.
	 */
	public function test_frontend_token_is_ignored() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'    => 'off',
			'admincdn' => array( 'frontend', 'googlefonts' ),
		);

		$report = ( new Runner() )->dry_run();

		$this->assertContains( 'frontend', $report->ignored() );
		$this->assertSame( 'unsupported_whitelist', $report->ignored_reasons()['frontend'] );
		$this->assertSame( array( 'google_fonts' ), $report->settings()['connectivity']['public_assets']['items'] );
		$this->assertNotContains( 'frontend', $report->settings()['connectivity']['public_assets']['items'] );
	}

	/**
	 * 3.x cravatar=weavatar maps to cravatar_cn and records an ignored row.
	 */
	public function test_weavatar_maps_to_cravatar_cn_with_ignored_entry() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'cravatar' => 'weavatar',
		);

		$report  = ( new Runner() )->dry_run();
		$ignored = $report->to_array()['ignored'];
		$entry   = null;
		foreach ( $ignored as $row ) {
			if ( is_array( $row ) && isset( $row['key'] ) && 'cravatar' === $row['key'] ) {
				$entry = $row;
				break;
			}
		}

		$this->assertSame( 'cravatar_cn', $report->settings()['connectivity']['avatar'] );
		$this->assertContains( 'cravatar', $report->kept() );
		$this->assertIsArray( $entry );
		$this->assertSame( 'weavatar', $entry['value'] );
		$this->assertSame( 'WeAvatar 已不再支持，已改为 Cravatar 中国线路', $entry['reason'] );
	}

	/**
	 * §5: memory four keys are dropped even when performance is true. 4.0 has no those constants.
	 */
	public function test_memory_keys_discarded_even_when_performance_true() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'               => 'off',
			'performance'         => true,
			'wp_memory_limit'     => '1024M',
			'wp_max_memory_limit' => '512M',
			'wp_post_revisions'   => 5,
			'autosave_interval'   => 60,
		);

		$report = ( new Runner() )->dry_run();
		$json   = wp_json_encode( $report->settings() );

		foreach ( array( 'performance', 'wp_memory_limit', 'wp_max_memory_limit', 'wp_post_revisions', 'autosave_interval' ) as $key ) {
			$this->assertContains( $key, $report->ignored(), $key );
			$this->assertNotContains( $key, $report->kept(), $key );
		}

		$this->assertIsString( $json );
		$this->assertStringNotContainsString( 'wp_memory_limit', $json );
		$this->assertStringNotContainsString( 'autosave_interval', $json );
		$this->assert_modules_connectivity_keys_match_schema( $report->settings() );
	}

	/**
	 * §5: product shells and ghost enabled_sections values are discarded.
	 */
	public function test_product_shells_and_ghost_sections_discarded() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'            => 'off',
			'arkpress'         => true,
			'motucloud'        => 'cn',
			'fewmail'          => 'cn',
			'bisheng'          => 'cn',
			'deerlogin'        => 'cn',
			'woocn'            => 'cn',
			'lelms'            => 'cn',
			'wapuu'            => 'cn',
			'yoodefender'      => 'cn',
			'docs'             => 'cn',
			'wordyeah'         => 'off',
			'monitor'          => true,
			'waimao'           => 'off',
			'enabled_sections' => array(
				'store',
				'forums',
				'forms',
				'panel',
				'domain',
				'sms',
				'chat',
				'translate',
				'ecosystem',
			),
		);

		$report = ( new Runner() )->dry_run();

		$shells = array(
			'arkpress',
			'motucloud',
			'fewmail',
			'bisheng',
			'deerlogin',
			'woocn',
			'lelms',
			'wapuu',
			'yoodefender',
			'docs',
			'wordyeah',
			'monitor',
			'waimao',
			'enabled_sections',
		);
		foreach ( $shells as $key ) {
			$this->assertContains( $key, $report->ignored(), $key );
			$this->assertNotContains( $key, $report->kept(), $key );
			$this->assertSame( 'feature_removed', $report->ignored_reasons()[ $key ], $key );
		}

		$json = wp_json_encode( $report->settings() );
		$this->assertIsString( $json );
		$this->assertStringNotContainsString( 'motucloud', $json );
		$this->assertStringNotContainsString( 'enabled_sections', $json );
		$this->assertStringNotContainsString( 'ecosystem', $json );
	}

	/**
	 * 3.x waimao_* language keys are discarded; they do not seed admin_locale_follow.
	 */
	public function test_waimao_language_keys_are_not_migrated() {
		OptionStore::$options[ LegacyReader::OPTION ] = array(
			'store'                    => 'off',
			'waimao_enable'            => true,
			'waimao_language_split'    => true,
			'waimao_admin_language'    => 'zh_CN',
			'waimao_frontend_language' => 'en_US',
			'waimao_auto_detect'       => true,
		);

		$report = ( new Runner() )->dry_run();
		$keys   = array(
			'waimao_enable',
			'waimao_language_split',
			'waimao_admin_language',
			'waimao_frontend_language',
			'waimao_auto_detect',
		);
		foreach ( $keys as $key ) {
			$this->assertContains( $key, $report->ignored(), $key );
			$this->assertNotContains( $key, $report->kept(), $key );
			$this->assertSame( 'feature_removed', $report->ignored_reasons()[ $key ], $key );
		}

		$settings = $report->settings();
		$this->assertTrue( $settings['connectivity']['admin_locale_follow'] );
		$json = wp_json_encode( $settings );
		$this->assertIsString( $json );
		$this->assertStringNotContainsString( 'waimao', $json );
		$this->assertStringNotContainsString( 'zh_CN', $json );
	}

	/**
	 * CLI dry-run / execute / rollback JSON contracts.
	 */
	public function test_cli_dry_run_execute_rollback() {
		$loaded = $this->load_fixture( 'single-3.6.2-01.json' );
		$this->install_legacy( $loaded );
		$cmd = new MigrateCommand();

		ob_start();
		$code = $cmd->__invoke( array(), array( 'dry-run' => true ) );
		$json = ob_get_clean();
		$this->assertSame( 0, $code );
		$decoded = json_decode( $json, true );
		$this->assertSame( 'dry-run', $decoded['action'] );
		$this->assertEqualsCanonicalizing( $this->expected_kept( 'single-3.6.2-01.json' ), $decoded['kept'] );
		$this->assertArrayNotHasKey( Schema::SETTINGS, OptionStore::$options );

		ob_start();
		$code = $cmd->__invoke( array(), array() );
		$json = ob_get_clean();
		$this->assertSame( 0, $code );
		$decoded = json_decode( $json, true );
		$this->assertSame( 'execute', $decoded['action'] );
		$this->assertArrayHasKey( Schema::SETTINGS, OptionStore::$options );

		ob_start();
		$code = $cmd->__invoke( array(), array( 'rollback' => true ) );
		$json = ob_get_clean();
		$this->assertSame( 0, $code );
		$decoded = json_decode( $json, true );
		$this->assertSame( 'rollback', $decoded['action'] );
		$this->assertTrue( $decoded['ok'] );
		$this->assertArrayNotHasKey( Schema::SETTINGS, OptionStore::$options );
		$this->assert_legacy_untouched( $loaded );
	}
}
