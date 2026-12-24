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
 * Unit tests for Config Validator.
 */
class ValidatorTest extends TestCase {
	use ValidatorTestTrait;

	/**
	 * Empty input is filled with required keys and schema defaults.
	 */
	public function test_settings_fills_required_defaults() {
		$out = $this->validator->sanitize( array(), Schema::SETTINGS );

		$this->assertSame( 2, $out['schema_version'] );
		$this->assertSame( 'domestic', $out['profile'] );
		$this->assertSame( 'auto', $out['connectivity']['wordpress_org'] );
		$this->assertSame( Schema::PUBLIC_ASSETS, $out['connectivity']['public_assets']['items'] );
		$this->assertSame( 'both', $out['connectivity']['public_assets']['scope'] );
		$this->assertSame( 'cravatar_cn', $out['connectivity']['avatar'] );
		$this->assertSame( 'off', $out['connectivity']['heartbeat'] );
		$this->assertSame( 'allow', $out['connectivity']['dashboard_feeds'] );
		$this->assertTrue( $out['connectivity']['admin_locale_follow'] );
		$this->assertSame(
			array(
				'enabled'         => 'off',
				'mirrored_base'   => '',
				'native_api_base' => '',
			),
			$out['connectivity']['icon_photos']
		);
		$this->assertArrayNotHasKey( 'admin_assets', $out );
		$this->assertSame( '', $out['diagnostics']['client_probe_url'] );
		$this->assertTrue( $out['modules']['notice_control'] );
		$this->assertFalse( $out['modules']['windfonts'] );
		$this->assertTrue( $out['admin']['hide_promo'] );

		$off = $this->validator->sanitize(
			array( 'admin' => array( 'hide_promo' => false ) ),
			Schema::SETTINGS
		);
		$this->assertFalse( $off['admin']['hide_promo'] );
		$this->assertTrue( $out['modules']['site_blocklist']['enabled'] );
		$this->assertSame( array(), $out['modules']['site_blocklist']['hosts'] );
		$this->assertTrue( $out['modules']['noise_block']['enabled'] );
		$this->assertTrue( $out['diagnostics']['scheduled_checks'] );
		$this->assertSame( 1, $out['data_residency']['ruleset_version'] );
		$this->assertArrayNotHasKey( 'announcements', $out );
		$this->assertSame( array(), $out['apps']['disabled'] );
		$this->assertFalse( $out['recovery_mode'] );
		foreach ( Schema::settings()['required'] as $key ) {
			$this->assertArrayHasKey( $key, $out );
		}
	}

	/**
	 * Schema_version is integer const 2.
	 */
	public function test_schema_version_const() {
		$out = $this->validator->sanitize( array( 'schema_version' => 1 ), Schema::SETTINGS );
		$this->assertSame( 2, $out['schema_version'] );
		$this->assertNotEmpty( $this->validator->warnings() );
	}

	/**
	 * Wordpress_org enum is auto|off.
	 */
	public function test_wordpress_org_enum() {
		$ok = $this->validator->sanitize(
			array( 'connectivity' => array( 'wordpress_org' => 'off' ) ),
			Schema::SETTINGS
		);
		$this->assertSame( 'off', $ok['connectivity']['wordpress_org'] );

		$bad = $this->validator->sanitize(
			array( 'connectivity' => array( 'wordpress_org' => 'mirror' ) ),
			Schema::SETTINGS
		);
		$this->assertSame( 'auto', $bad['connectivity']['wordpress_org'] );
	}

	/**
	 * Public_assets is a unique subset; unknown strings are dropped.
	 */
	public function test_public_assets_subset_drops_unknown() {
		$out = $this->validator->sanitize(
			array(
				'connectivity' => array(
					'public_assets' => array(
						'items' => array( 'google_fonts', 'not-a-cdn', 'emoji', 'google_fonts' ),
						'scope' => 'both',
					),
				),
			),
			Schema::SETTINGS
		);
		$this->assertSame( array( 'google_fonts', 'emoji' ), $out['connectivity']['public_assets']['items'] );
		$this->assertTrue( $this->has_warning_path( 'connectivity.public_assets.items' ) );
	}

	/**
	 * Avatar enum is cravatar_cn / cravatar_global / off.
	 */
	public function test_avatar_enum() {
		foreach ( Schema::AVATAR as $mode ) {
			$out = $this->validator->sanitize(
				array(
					'connectivity' => array(
						'avatar' => $mode,
					),
				),
				Schema::SETTINGS
			);
			$this->assertSame( $mode, $out['connectivity']['avatar'] );
		}
		$bad = $this->validator->sanitize(
			array(
				'connectivity' => array(
					'avatar' => 'gravatar',
				),
			),
			Schema::SETTINGS
		);
		$this->assertSame( 'cravatar_cn', $bad['connectivity']['avatar'] );
	}

	/**
	 * Modules notice_control and windfonts are booleans.
	 */
	public function test_modules_booleans() {
		$out = $this->validator->sanitize(
			array(
				'modules' => array(
					'notice_control' => false,
					'windfonts'      => true,
				),
			),
			Schema::SETTINGS
		);
		$this->assertFalse( $out['modules']['notice_control'] );
		$this->assertTrue( $out['modules']['windfonts'] );

		$bad = $this->validator->sanitize(
			array( 'modules' => array( 'notice_control' => 'yes' ) ),
			Schema::SETTINGS
		);
		$this->assertTrue( $bad['modules']['notice_control'] );
	}

	/**
	 * Diagnostics scheduled_checks is bool, default true.
	 */
	public function test_diagnostics_scheduled_checks() {
		$out = $this->validator->sanitize(
			array( 'diagnostics' => array( 'scheduled_checks' => false ) ),
			Schema::SETTINGS
		);
		$this->assertFalse( $out['diagnostics']['scheduled_checks'] );
	}

	/**
	 * Data_residency ruleset_version is integer >= 1.
	 */
	public function test_ruleset_version_minimum() {
		$out = $this->validator->sanitize(
			array( 'data_residency' => array( 'ruleset_version' => 0 ) ),
			Schema::SETTINGS
		);
		$this->assertSame( 1, $out['data_residency']['ruleset_version'] );
	}

	/**
	 * The announcements root is gone (dismissals live in the per-site option
	 * wpcy_announcements_dismissed). A legacy document that still has it is
	 * not rejected: the root is dropped with only an unknown-key warning, in
	 * site, network and site-override documents.
	 *
	 * @dataProvider announcements_options
	 *
	 * @param string $option Option name.
	 */
	public function test_legacy_announcements_root_is_dropped( string $option ) {
		$this->assertArrayNotHasKey( 'announcements', Schema::definition( $option )['properties'] );
		$this->assertNotContains( 'announcements', Schema::definition( $option )['required'] ?? array() );

		$out = $this->validator->sanitize(
			array(
				'schema_version' => Schema::VERSION,
				'announcements'  => array( 'dismissed' => array( 'a1', 'a2' ) ),
			),
			$option
		);

		$this->assertArrayNotHasKey( 'announcements', $out );
		$this->assertSame(
			array(
				array(
					'path'    => 'announcements',
					'message' => 'Unknown key discarded.',
				),
			),
			$this->validator->warnings()
		);
	}

	/**
	 * Options whose schema used to carry announcements.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function announcements_options(): array {
		return array(
			'site'      => array( Schema::SETTINGS ),
			'network'   => array( Schema::NETWORK_SETTINGS ),
			'overrides' => array( Schema::SITE_OVERRIDES ),
		);
	}

	/**
	 * Apps disabled is string[] with item length 1–64.
	 */
	public function test_apps_disabled() {
		$out = $this->validator->sanitize(
			array( 'apps' => array( 'disabled' => array( 'motusnap', '', str_repeat( 'x', 65 ) ) ) ),
			Schema::SETTINGS
		);
		$this->assertSame( array( 'motusnap' ), $out['apps']['disabled'] );
	}

	/**
	 * Admin locale follow is bool, default true; non-bool is discarded.
	 */
	public function test_admin_locale_follow_bool() {
		$on = $this->validator->sanitize(
			array( 'connectivity' => array( 'admin_locale_follow' => true ) ),
			Schema::SETTINGS
		);
		$this->assertTrue( $on['connectivity']['admin_locale_follow'] );

		$off = $this->validator->sanitize(
			array( 'connectivity' => array( 'admin_locale_follow' => false ) ),
			Schema::SETTINGS
		);
		$this->assertFalse( $off['connectivity']['admin_locale_follow'] );

		$bad = $this->validator->sanitize(
			array( 'connectivity' => array( 'admin_locale_follow' => 'yes' ) ),
			Schema::SETTINGS
		);
		$this->assertTrue( $bad['connectivity']['admin_locale_follow'] );
	}

	/**
	 * Icon_photos is off|on|admin with empty bases; bad enum falls back to off.
	 */
	public function test_icon_photos_tri_state() {
		$on = $this->validator->sanitize(
			array(
				'connectivity' => array(
					'icon_photos' => array(
						'enabled'         => 'on',
						'mirrored_base'   => 'https://motu.example/m',
						'native_api_base' => 'https://motu.example/api',
					),
				),
			),
			Schema::SETTINGS
		);
		$this->assertSame( 'on', $on['connectivity']['icon_photos']['enabled'] );
		$this->assertSame( 'https://motu.example/m', $on['connectivity']['icon_photos']['mirrored_base'] );
		$this->assertSame( 'https://motu.example/api', $on['connectivity']['icon_photos']['native_api_base'] );

		$admin = $this->validator->sanitize(
			array(
				'connectivity' => array(
					'icon_photos' => array( 'enabled' => 'admin' ),
				),
			),
			Schema::SETTINGS
		);
		$this->assertSame( 'admin', $admin['connectivity']['icon_photos']['enabled'] );
		$this->assertSame( '', $admin['connectivity']['icon_photos']['mirrored_base'] );

		$bad = $this->validator->sanitize(
			array(
				'connectivity' => array(
					'icon_photos' => array( 'enabled' => 'both' ),
				),
			),
			Schema::SETTINGS
		);
		$this->assertSame( 'off', $bad['connectivity']['icon_photos']['enabled'] );
	}

	/**
	 * Captcha enum is recaptcha_net|off and woocommerce booleans default true.
	 */
	public function test_captcha_and_woocommerce_validation() {
		$defaults = $this->validator->sanitize( array(), Schema::SETTINGS );
		$this->assertSame( 'recaptcha_net', $defaults['connectivity']['captcha'] );
		$this->assertSame(
			array(
				'payment_bypass'    => true,
				'geoip_accel'       => true,
				'block_admin_noise' => true,
			),
			$defaults['connectivity']['woocommerce']
		);

		$off = $this->validator->sanitize(
			array(
				'connectivity' => array(
					'captcha'     => 'off',
					'woocommerce' => array(
						'payment_bypass'    => false,
						'geoip_accel'       => false,
						'block_admin_noise' => false,
					),
				),
			),
			Schema::SETTINGS
		);
		$this->assertSame( 'off', $off['connectivity']['captcha'] );
		$this->assertFalse( $off['connectivity']['woocommerce']['payment_bypass'] );
		$this->assertFalse( $off['connectivity']['woocommerce']['geoip_accel'] );
		$this->assertFalse( $off['connectivity']['woocommerce']['block_admin_noise'] );

		$bad = $this->validator->sanitize(
			array(
				'connectivity' => array(
					'captcha'     => 'custom_proxy',
					'woocommerce' => array(
						'payment_bypass' => 'yes',
					),
				),
			),
			Schema::SETTINGS
		);
		$this->assertSame( 'recaptcha_net', $bad['connectivity']['captcha'] );
		$this->assertTrue( $bad['connectivity']['woocommerce']['payment_bypass'] );
	}

	/**
	 * Recovery_mode is bool, default false.
	 */
	public function test_recovery_mode() {
		$out = $this->validator->sanitize( array( 'recovery_mode' => true ), Schema::SETTINGS );
		$this->assertTrue( $out['recovery_mode'] );
	}
}
