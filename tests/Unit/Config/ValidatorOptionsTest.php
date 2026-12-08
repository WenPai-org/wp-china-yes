<?php
/**
 * Unit tests for Config Validator.
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Config;

require_once __DIR__ . '/ValidatorTestTrait.php';

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Config\Validator;

/**
 * Additional option sanitization unit tests for Config Validator.
 */
class ValidatorOptionsTest extends TestCase {
	use ValidatorTestTrait;

	/**
	 * Unknown top-level keys are dropped (no telemetry).
	 */
	public function test_unknown_keys_discarded() {
		$out = $this->validator->sanitize(
			array(
				'telemetry'     => false,
				'recovery_mode' => true,
				'not_a_field'   => 1,
			),
			Schema::SETTINGS
		);
		$this->assertArrayNotHasKey( 'telemetry', $out );
		$this->assertArrayNotHasKey( 'not_a_field', $out );
		$this->assertTrue( $out['recovery_mode'] );
		$this->assertTrue( $this->has_warning_path( 'telemetry' ) );
		$this->assertTrue( $this->has_warning_path( 'not_a_field' ) );
	}

	/**
	 * Nested additionalProperties: false.
	 */
	public function test_nested_unknown_keys_discarded() {
		$out = $this->validator->sanitize(
			array(
				'modules' => array(
					'notice_control' => true,
					'adblock'        => true,
				),
			),
			Schema::SETTINGS
		);
		$this->assertArrayNotHasKey( 'adblock', $out['modules'] );
		$this->assertTrue( $this->has_warning_path( 'modules.adblock' ) );
	}

	/**
	 * Network settings add allow_site_override, default true.
	 */
	public function test_network_allow_site_override() {
		$out = $this->validator->sanitize( array(), Schema::NETWORK_SETTINGS );
		$this->assertTrue( $out['allow_site_override'] );
		$out = $this->validator->sanitize( array( 'allow_site_override' => false ), Schema::NETWORK_SETTINGS );
		$this->assertFalse( $out['allow_site_override'] );
	}

	/**
	 * Site overrides keep schema_version, connectivity, modules, recovery_mode.
	 */
	public function test_site_overrides_only_allowed_keys() {
		$out = $this->validator->sanitize(
			array(
				'connectivity'  => array(
					'avatar' => 'off',
				),
				'recovery_mode' => true,
				'diagnostics'   => array( 'scheduled_checks' => false ),
			),
			Schema::SITE_OVERRIDES
		);
		$this->assertArrayHasKey( 'connectivity', $out );
		$this->assertSame( 'off', $out['connectivity']['avatar'] );
		$this->assertTrue( $out['recovery_mode'] );
		$this->assertArrayNotHasKey( 'diagnostics', $out );
		$this->assertArrayNotHasKey( 'wordpress_org', $out['connectivity'] );
	}

	/**
	 * Site identity binding.status enum and required keys.
	 */
	public function test_site_identity() {
		$out = $this->validator->sanitize( array(), Schema::SITE_IDENTITY );
		$this->assertSame( 1, $out['schema_version'] );
		$this->assertSame( 'unbound', $out['binding']['status'] );
		$this->assertNull( $out['binding']['credential'] );

		$out = $this->validator->sanitize(
			array(
				'site_uuid' => 'not-a-uuid',
				'binding'   => array( 'status' => 'bound' ),
			),
			Schema::SITE_IDENTITY
		);
		$this->assertSame( '', $out['site_uuid'] );
		$this->assertSame( 'bound', $out['binding']['status'] );

		$out = $this->validator->sanitize(
			array( 'binding' => array( 'status' => 'unknown' ) ),
			Schema::SITE_IDENTITY
		);
		$this->assertSame( 'unbound', $out['binding']['status'] );
	}

	/**
	 * Migration backup required keys (structure only; this task does not migrate).
	 */
	public function test_migration_backup_schema() {
		$out = $this->validator->sanitize(
			array(
				'from_version'   => '3.9.3',
				'migrated_at'    => '2026-09-04T00:00:00Z',
				'legacy_hash'    => 'abc',
				'ignored_fields' => array( 'telemetry' ),
				'secret'         => 'nope',
			),
			Schema::MIGRATION_BACKUP
		);
		$this->assertSame( 1, $out['schema_version'] );
		$this->assertSame( '3.9.3', $out['from_version'] );
		$this->assertSame( array( 'telemetry' ), $out['ignored_fields'] );
		$this->assertArrayNotHasKey( 'secret', $out );
	}

	/**
	 * Site blocklist hosts maxItems 20; extra rows dropped by Validator.
	 */
	public function test_site_blocklist_hosts_max_twenty() {
		$hosts = array();
		for ( $i = 1; $i <= 21; $i++ ) {
			$hosts[] = array(
				'host'  => sprintf( 'h%02d.example.com', $i ),
				'match' => 'exact',
			);
		}
		$out = $this->validator->sanitize(
			array(
				'modules' => array(
					'site_blocklist' => array(
						'enabled' => true,
						'hosts'   => $hosts,
					),
				),
			),
			Schema::SETTINGS
		);
		$this->assertCount( 20, $out['modules']['site_blocklist']['hosts'] );
		$this->assertTrue( $this->has_warning_path( 'modules.site_blocklist.hosts' ) );
	}

	/**
	 * Site overrides schema does not accept modules.site_blocklist.
	 */
	public function test_site_overrides_rejects_site_blocklist_key() {
		$out = $this->validator->sanitize(
			array(
				'modules' => array(
					'site_blocklist' => array(
						'enabled' => true,
						'hosts'   => array(),
					),
					'windfonts'      => true,
				),
			),
			Schema::SITE_OVERRIDES
		);
		$this->assertArrayNotHasKey( 'site_blocklist', $out['modules'] );
		$this->assertTrue( $this->has_warning_path( 'modules.site_blocklist' ) );
		$this->assertTrue( $out['modules']['windfonts'] );
	}

	/**
	 * Integrations windfonts fonts items (spec; not in the task-book field list).
	 */
	public function test_integrations_windfonts_fonts() {
		$out = $this->validator->sanitize(
			array(
				'integrations' => array(
					'windfonts' => array(
						'fonts' => array(
							array(
								'family'   => 'lxgw-wenkai',
								'subset'   => 'zh',
								'selector' => 'body',
								'enable'   => false,
							),
							array(
								'family'   => 'Bad Family',
								'selector' => 'h1',
							),
						),
					),
				),
			),
			Schema::SETTINGS
		);
		$this->assertCount( 1, $out['integrations']['windfonts']['fonts'] );
		$this->assertSame( 'lxgw-wenkai', $out['integrations']['windfonts']['fonts'][0]['family'] );
		$this->assertSame( 'zh', $out['integrations']['windfonts']['fonts'][0]['subset'] );
	}

	/**
	 * Five option keys are registered; no extras.
	 */
	public function test_schema_option_names() {
		$this->assertTrue( Schema::is_known_option( Schema::SETTINGS ) );
		$this->assertTrue( Schema::is_known_option( Schema::NETWORK_SETTINGS ) );
		$this->assertTrue( Schema::is_known_option( Schema::SITE_OVERRIDES ) );
		$this->assertTrue( Schema::is_known_option( Schema::SITE_IDENTITY ) );
		$this->assertTrue( Schema::is_known_option( Schema::MIGRATION_BACKUP ) );
		$this->assertFalse( Schema::is_known_option( 'wp_china_yes' ) );
		$this->assertFalse( Schema::is_known_option( 'wpcy_v4_settings' ) );
		$settings = Schema::settings();
		$this->assertArrayHasKey( 'integrations', $settings['properties'] );
		$this->assertArrayNotHasKey( 'telemetry', $settings['properties'] );
	}

	/**
	 * Non-object input is treated as empty.
	 */
	public function test_non_object_input() {
		$out = $this->validator->sanitize( 'nope', Schema::SETTINGS );
		$this->assertIsArray( $out );
		$this->assertSame( 2, $out['schema_version'] );
	}
}
