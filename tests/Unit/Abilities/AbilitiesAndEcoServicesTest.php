<?php
/**
 * Unit tests for wp-china-yes/status Core Ability and canonical EcoServiceGuard.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 3 ) . '/' );
}

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Agent\AgentAbilities;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Core\Abilities;
use WenPai\ChinaYes\Core\EcoServices;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

/**
 * Verifies wp-china-yes/status ability registration, authz, payload, and EcoServiceGuard rules.
 */
final class AbilitiesAndEcoServicesTest extends TestCase {

	/**
	 * Load isolated stubs and reset option/ability stores.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if ( ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
			define( 'WENPAI_CORE_UNIT_TEST', true );
		}
		require_once __DIR__ . '/wp-abilities-stubs.php';
		OptionStore::reset();
		AbilityStore::reset();
		Abilities::reset();
		AgentAbilities::reset();
		EcoServices::reset();
		EcoServices::ensure_core_loaded();
	}

	/**
	 * Every declared service ID must exist in canonical EcosystemCatalog.
	 *
	 * @return void
	 */
	public function test_declared_services_are_canonical_catalog_ids(): void {
		$catalog_ids = \WenPai\PluginCore\Registry\EcosystemCatalog::ids();
		$this->assertNotEmpty( EcoServices::DECLARED_SERVICES );
		foreach ( EcoServices::DECLARED_SERVICES as $service_id ) {
			$this->assertContains( $service_id, $catalog_ids );
		}
	}

	/**
	 * EcoServiceGuard locks Tier-0 services and supports lossless pausing of optional services.
	 *
	 * @return void
	 */
	public function test_eco_service_guard_locks_tier0_and_pauses_optional(): void {
		$guard = EcoServices::guard( true );
		$this->assertInstanceOf( \WenPai\PluginCore\Ecosystem\EcoServiceGuard::class, $guard );
		$this->assertTrue( EcoServices::is_enabled( 'wpbridge_updates' ) );
		$this->assertTrue( EcoServices::is_enabled( 'cravatar_media' ) );
		$this->assertFalse( EcoServices::is_enabled( 'telemetry_bugsink' ) );

		$err = $guard->set_service_enabled( 'wpbridge_updates', false );
		$this->assertTrue( is_wp_error( $err ) );
		$this->assertSame( 'wenpai_tier0_locked', $err->get_error_code() );

		$paused = $guard->set_service_enabled( 'cravatar_media', false );
		$this->assertIsArray( $paused );
		$this->assertFalse( EcoServices::is_enabled( 'cravatar_media' ) );
	}

	/**
	 * Core Ability wp-china-yes/status registers read-only metadata and enforces manage_options.
	 *
	 * @return void
	 */
	public function test_status_ability_registers_and_enforces_permissions(): void {
		Abilities::register_hooks();
		$this->assertArrayHasKey( 'wp_abilities_api_categories_init', AbilityStore::$actions );
		$this->assertArrayHasKey( 'wp_abilities_api_init', AbilityStore::$actions );

		Abilities::register_category();
		Abilities::register_abilities();
		$this->assertArrayHasKey( 'wp-china-yes', AbilityStore::$categories );
		$this->assertArrayHasKey( 'wp-china-yes/status', AbilityStore::$abilities );

		$ability     = AbilityStore::$abilities['wp-china-yes/status'];
		$annotations = $ability['meta']['annotations'];
		$this->assertTrue( $annotations['readonly'] );
		$this->assertFalse( $annotations['destructive'] );
		$this->assertTrue( $annotations['idempotent'] );

		AbilityStore::$is_admin = false;
		$this->assertFalse( Abilities::check_permission() );
		$denied = Abilities::execute_status();
		$this->assertTrue( is_wp_error( $denied ) );
		$this->assertSame( 'wpcy_forbidden', $denied->get_error_code() );
	}

	/**
	 * Status payload reports frozen version, mirror/Cravatar/Windfonts switches, EcoServices, and zero secrets.
	 *
	 * @return void
	 */
	public function test_status_payload_reports_switches_and_zero_secrets(): void {
		OptionStore::$options[ Schema::SETTINGS ] = array(
			'schema_version' => Schema::VERSION,
			'profile'        => 'domestic',
			'connectivity'   => array(
				'wordpress_org'   => 'auto',
				'public_assets'   => array(
					'items' => array( 'google_fonts', 'cdnjs' ),
					'scope' => 'frontend',
				),
				'avatar'          => 'cravatar_cn',
				'heartbeat'       => 'off',
				'dashboard_feeds' => 'allow',
				'icon_photos'     => array(
					'enabled'         => 'admin',
					'mirrored_base'   => '',
					'native_api_base' => '',
				),
			),
			'admin'          => array(
				'hide_promo' => true,
			),
			'modules'        => array(
				'notice_control' => true,
				'windfonts'      => true,
			),
			'integrations'   => array(
				'windfonts' => array(
					'fonts' => array(
						array(
							'family'   => 'wenfeng-song',
							'subset'   => 'zh-common',
							'selector' => 'body',
							'enable'   => true,
						),
					),
				),
			),
			'diagnostics'    => array(
				'scheduled_checks' => true,
			),
			'data_residency' => array(
				'ruleset_version' => 1,
			),
			'apps'           => array(
				'disabled' => array(),
			),
			'recovery_mode'  => false,
		);

		AbilityStore::$is_admin = true;
		$status                 = Abilities::execute_status();
		$this->assertIsArray( $status );
		$this->assertSame( 'wp-china-yes', $status['plugin'] );
		$this->assertSame( '4.0.0', $status['version'] );
		$this->assertSame( 'auto', $status['mirrors']['wordpress_org'] );
		$this->assertSame( 'frontend', $status['mirrors']['public_assets_scope'] );
		$this->assertSame( 'cravatar_cn', $status['integrations']['cravatar'] );
		$this->assertTrue( $status['integrations']['windfonts_enabled'] );
		$this->assertSame( 1, $status['integrations']['windfonts_count'] );
		$this->assertTrue( $status['eco_services']['wpbridge_updates'] );
		$this->assertFalse( $status['eco_services']['telemetry_bugsink'] );

		$serialized = strtolower( (string) wp_json_encode( $status ) );
		$this->assertStringNotContainsString( 'secret', $serialized );
		$this->assertStringNotContainsString( 'token', $serialized );
		$this->assertStringNotContainsString( 'password', $serialized );
		$this->assertStringNotContainsString( 'api_key', $serialized );
	}

	/**
	 * Agent Abilities register wpcy/site-profile, wpcy/recommend-plan, and wpcy/apply-plan cleanly.
	 *
	 * @return void
	 */
	public function test_agent_abilities_register_and_execute(): void {
		AgentAbilities::register_hooks();
		$this->assertArrayHasKey( 'wp_abilities_api_init', AbilityStore::$actions );

		AgentAbilities::register_abilities();
		$this->assertArrayHasKey( AgentAbilities::ABILITY_SITE_PROFILE, AbilityStore::$abilities );
		$this->assertArrayHasKey( AgentAbilities::ABILITY_RECOMMEND_PLAN, AbilityStore::$abilities );
		$this->assertArrayHasKey( AgentAbilities::ABILITY_APPLY_PLAN, AbilityStore::$abilities );

		AbilityStore::$is_admin = true;
		$profile                = AgentAbilities::execute_site_profile();
		$this->assertIsArray( $profile );
		$this->assertArrayHasKey( 'ui_mode', $profile );

		$plan = AgentAbilities::execute_recommend_plan( array( 'goal' => 'minimal_blog' ) );
		$this->assertIsArray( $plan );
		$this->assertSame( 'minimal_blog', $plan['resolved_goal'] );
	}
}
