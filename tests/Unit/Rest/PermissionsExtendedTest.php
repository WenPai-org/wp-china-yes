<?php
/**
 * REST permission, nonce, schema, and recovery action tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\AgencyMode;
use WenPai\ChinaYes\Admin\RecoveryPage;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Rest\DiagnosticsController;
use WenPai\ChinaYes\Rest\DocumentWriter;
use WenPai\ChinaYes\Rest\NetworkSettingsController;
use WenPai\ChinaYes\Rest\Permissions;
use WenPai\ChinaYes\Rest\RecoveryActions;
use WenPai\ChinaYes\Rest\RecoveryController;
use WenPai\ChinaYes\Rest\RestError;
use WenPai\ChinaYes\Rest\RestModule;
use WenPai\ChinaYes\Rest\SettingsController;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/wp-rest-stubs.php';
require_once __DIR__ . '/PermissionsHarnessTrait.php';

/**
 * Acceptance: 403 without cap, 403 bad nonce, unknown keys dropped, unknown action.
 */
class PermissionsExtendedTest extends TestCase {

	use PermissionsHarnessTrait;

	/**
	 * Single-site PUT /settings with an L0 host is 400; option is unchanged.
	 */
	public function test_put_settings_protected_host_is_400_and_option_unchanged() {
		$before        = isset( OptionStore::$options[ Schema::SETTINGS ] )
			? OptionStore::$options[ Schema::SETTINGS ]
			: null;
		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array(
			'modules' => array(
				'site_blocklist' => array(
					'enabled' => true,
					'hosts'   => array(
						array(
							'host'  => 'api.wenpai.net',
							'match' => 'exact',
						),
					),
				),
			),
		);

		$result = $controller->update_item( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_blocklist_protected_host', $result->get_error_code() );
		$this->assertSame( '文派服务不可拦截', $result->get_error_message() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$after = isset( OptionStore::$options[ Schema::SETTINGS ] )
			? OptionStore::$options[ Schema::SETTINGS ]
			: null;
		$this->assertSame( $before, $after );
	}

	/**
	 * Multisite PUT /network-settings with an L0 host is 400; network option is unchanged.
	 */
	public function test_put_network_settings_protected_host_is_400_and_option_unchanged() {
		OptionStore::$multisite = true;
		$before                 = isset( OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] )
			? OptionStore::$site_options[ Schema::NETWORK_SETTINGS ]
			: null;
		$controller             = new NetworkSettingsController( new DocumentWriter( new Repository() ) );
		$request                = new WP_REST_Request();
		$request->json          = array(
			'modules' => array(
				'site_blocklist' => array(
					'enabled' => true,
					'hosts'   => array(
						array(
							'host'  => 'api.wenpai.net',
							'match' => 'exact',
						),
					),
				),
			),
		);

		$result = $controller->update_item( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_blocklist_protected_host', $result->get_error_code() );
		$this->assertSame( '文派服务不可拦截', $result->get_error_message() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$after = isset( OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] )
			? OptionStore::$site_options[ Schema::NETWORK_SETTINGS ]
			: null;
		$this->assertSame( $before, $after );
	}

	/**
	 * Subsite PUT /settings that changes modules.site_blocklist is 400 wpcy_settings_network_only_key.
	 */
	public function test_subsite_put_settings_site_blocklist_is_network_only_key() {
		OptionStore::$multisite = true;
		$before                 = isset( OptionStore::$options[ Schema::SETTINGS ] )
			? OptionStore::$options[ Schema::SETTINGS ]
			: null;
		$controller             = $this->settings_controller();
		$request                = new WP_REST_Request();
		$request->json          = array(
			'modules' => array(
				'site_blocklist' => array(
					'enabled' => false,
					'hosts'   => array(),
				),
			),
		);

		$result = $controller->update_item( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_settings_network_only_key', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$after = isset( OptionStore::$options[ Schema::SETTINGS ] )
			? OptionStore::$options[ Schema::SETTINGS ]
			: null;
		$this->assertSame( $before, $after );
	}

	/**
	 * RestModule registers the five routes on wpcy/v1.
	 */
	public function test_rest_module_registers_namespace_routes() {
		$module = new RestModule( new Repository() );
		$module->register_routes();

		$routes = array();
		foreach ( RestStore::$routes as $row ) {
			$this->assertSame( RestModule::NAMESPACE, $row['namespace'] );
			$routes[] = $row['route'];
		}

		$this->assertContains( '/settings', $routes );
		$this->assertContains( '/network-settings', $routes );
		$this->assertContains( '/diagnostics', $routes );
		$this->assertContains( '/diagnostics/run', $routes );
		$this->assertContains( '/diagnostics/client-probe', $routes );
		$this->assertContains( '/profile/suggest', $routes );
		$this->assertContains( '/residency/ruleset', $routes );
		$this->assertContains( '/residency/log', $routes );
		$this->assertNotContains( '/element-hide', $routes );
		$this->assertContains( '/migration/report', $routes );
		$this->assertContains( '/recovery', $routes );
		$this->assertContains( '/binding', $routes );
		$this->assertContains( '/binding/start', $routes );
		$this->assertContains( '/binding/challenge', $routes );
		$this->assertContains( '/stats', $routes );
		$this->assertContains( '/events', $routes );
		$this->assertContains( '/providers', $routes );
		$this->assertNotContains( '/apps', $routes );
	}

	/**
	 * Recovery page is registered under options.php (hidden) with the wpcy-recovery slug.
	 */
	public function test_recovery_page_is_hidden_submenu() {
		$page = new RecoveryPage( new RecoveryActions( new Repository() ) );
		$page->add_page();

		$this->assertCount( 1, RestStore::$pages );
		$this->assertSame( 'options.php', RestStore::$pages[0]['parent'] );
		$this->assertSame( RecoveryPage::SLUG, RestStore::$pages[0]['menu_slug'] );
		$this->assertSame( 'manage_options', RestStore::$pages[0]['capability'] );
		$this->assertSame( '文派叶子 · 恢复模式', RestStore::$pages[0]['page_title'] );
	}

	/**
	 * Rendered markup matches admin-ui-spec §3.5 and has no 遥测 copy.
	 */
	public function test_recovery_page_render_has_spec_copy_and_no_js() {
		RestStore::$caps['manage_options'] = true;
		$page                              = new RecoveryPage( new RecoveryActions( new Repository() ) );

		ob_start();
		$page->render();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'wpcy-rec', $html );
		$this->assertStringContainsString( '文派叶子 · 恢复模式', $html );
		$this->assertStringContainsString( '此页不依赖 JavaScript，后台样式错乱或站点无法访问时也能打开', $html );
		$this->assertStringContainsString( '只关闭 URL 改写', $html );
		$this->assertStringContainsString( '关闭 URL 改写', $html );
		$this->assertStringContainsString( '停用全部模块', $html );
		$this->assertStringContainsString( 'btn-secondary', $html );
		$this->assertStringContainsString( 'btn-danger', $html );
		$this->assertStringContainsString( '返回概览', $html );
		$this->assertStringNotContainsString( '遥测', $html );
		$this->assertStringNotContainsString( '匿名数据', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	/**
	 * Recovery page title and heading reflect WhiteLabel brand name (neutral fallback or custom agency name).
	 */
	public function test_recovery_page_respects_whitelabel_brand_name() {
		RestStore::$caps['manage_options'] = true;
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'active',
				),
			),
			3600
		);

		$repo = new Repository();
		$repo->set( 'admin.whitelabel.enabled', true );
		$repo->set( 'admin.whitelabel.brand_name', '' );

		$page = new RecoveryPage( new RecoveryActions( $repo ) );
		$page->add_page();
		$this->assertSame( '站点加速 · 恢复模式', RestStore::$pages[0]['page_title'] );

		ob_start();
		$page->render();
		$neutral_html = (string) ob_get_clean();
		$this->assertStringContainsString( '站点加速 · 恢复模式', $neutral_html );
		$this->assertStringNotContainsString( '文派叶子', $neutral_html );

		$repo->set( 'admin.whitelabel.brand_name', '星海建站' );
		ob_start();
		$page->render();
		$custom_html = (string) ob_get_clean();
		$this->assertStringContainsString( '星海建站 · 恢复模式', $custom_html );
		$this->assertStringNotContainsString( '文派叶子', $custom_html );
	}

	/**
	 * In recovery mode the green notice and exit button appear.
	 */
	public function test_recovery_page_shows_notice_when_enabled() {
		RestStore::$caps['manage_options'] = true;
		$repo                              = new Repository();
		$repo->set( 'recovery_mode', true );
		$page = new RecoveryPage( new RecoveryActions( $repo ) );

		ob_start();
		$page->render();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'class="notice"', $html );
		$this->assertStringContainsString( '恢复模式已开启', $html );
		$this->assertStringContainsString( '退出恢复模式', $html );
		$this->assertStringContainsString( '返回概览', $html );
		$this->assertStringNotContainsString( '先试第一项', $html );
		$this->assertStringNotContainsString( '只关闭 URL 改写', $html );
		$this->assertStringNotContainsString( '停用全部模块', $html );
	}

	/**
	 * Form POST disable_rewrites sets recovery_mode without REST.
	 */
	public function test_recovery_page_form_post_sets_recovery_mode() {
		RestStore::$caps['manage_options'] = true;
		RestStore::$admin_nonces[ 'wpcy_recovery_' . RecoveryActions::DISABLE_REWRITES ] = 'token';
		$_POST[ RecoveryPage::ACTION_FIELD ] = RecoveryActions::DISABLE_REWRITES;
		$_POST[ RecoveryPage::NONCE_FIELD ]  = 'token';

		$repo = new Repository();
		$page = new RecoveryPage( new RecoveryActions( $repo ) );
		try {
			$page->handle_post();
			$this->fail( 'handle_post must redirect after a successful POST' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'http://example.test/wp-admin/admin.php?page=wpcy-recovery', $e->getMessage() );
		}

		$this->assertTrue( $repo->get( 'recovery_mode' ) );
		$this->assertSame( 'off', $repo->get( 'connectivity.wordpress_org' ) );
		$this->assertSame( 'http://example.test/wp-admin/admin.php?page=wpcy-recovery', RestStore::$redirect );
	}

	/**
	 * Multisite recovery_mode stays on site overrides; network option is unchanged.
	 */
	public function test_recovery_actions_multisite_does_not_write_network_option() {
		\WenPai\ChinaYes\Tests\Unit\Config\OptionStore::$multisite = true;
		update_site_option(
			Schema::NETWORK_SETTINGS,
			array(
				'schema_version'      => 2,
				'allow_site_override' => true,
				'recovery_mode'       => false,
			)
		);

		$repo    = new Repository();
		$actions = new RecoveryActions( $repo );
		$this->assertTrue( $actions->apply( RecoveryActions::DISABLE_REWRITES ) );
		$this->assertTrue( $repo->get( 'recovery_mode' ) );

		$network   = get_site_option( Schema::NETWORK_SETTINGS );
		$overrides = get_option( Schema::SITE_OVERRIDES );
		$this->assertIsArray( $network );
		$this->assertIsArray( $overrides );
		$this->assertFalse( $network['recovery_mode'] );
		$this->assertTrue( $overrides['recovery_mode'] );
	}

	/**
	 * Multisite PUT /settings writes overrides / network, not wpcy_settings.
	 */
	public function test_multisite_put_settings_writes_overrides_not_wpcy_settings() {
		\WenPai\ChinaYes\Tests\Unit\Config\OptionStore::$multisite = true;
		update_site_option(
			Schema::NETWORK_SETTINGS,
			array(
				'schema_version'      => 2,
				'allow_site_override' => true,
				'profile'             => 'domestic',
			)
		);

		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array( 'profile' => 'crossborder' );
		$response      = $controller->update_item( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertArrayNotHasKey( Schema::SETTINGS, \WenPai\ChinaYes\Tests\Unit\Config\OptionStore::$options );
		$overrides = get_option( Schema::SITE_OVERRIDES );
		$this->assertIsArray( $overrides );
		$this->assertSame( 'crossborder', $overrides['profile'] );
		$this->assertSame( 'admin', $overrides['connectivity']['public_assets']['scope'] );
		$this->assertSame( 'crossborder', $response->get_data()['profile'] );
		$this->assertSame( 'cravatar_cn', $response->get_data()['connectivity']['avatar'] );
	}

	/**
	 * Network write without manage_network_options is forbidden.
	 */
	public function test_network_settings_requires_manage_network_options() {
		RestStore::$caps['manage_options'] = true;
		$result                            = Permissions::manage_network_read( new WP_REST_Request() );
		$this->assertSame( 'wpcy_forbidden', $result->get_error_code() );
	}

	/**
	 * Filter rest_post_dispatch attaches the request-id header on wpcy/v1.
	 */
	public function test_attach_request_id_on_namespace_responses() {
		$module         = new RestModule( new Repository() );
		$request        = new WP_REST_Request();
		$request->route = '/wpcy/v1/settings';
		$response       = new WP_REST_Response( array(), 200 );
		$out            = $module->attach_request_id( $response, null, $request );

		$this->assertArrayHasKey( RestError::HEADER, $out->get_headers() );
	}

	/**
	 * Agency Mode blocks REST read/write with 403 (`wpcy_agency_locked`) until unlocked,
	 * and PUT /settings rejects 1-15 char `agency_key` values with HTTP 400.
	 */
	public function test_agency_mode_blocks_rest_read_write_and_rejects_short_agency_key() {
		RestStore::$caps['manage_options']  = true;
		RestStore::$nonces['nonce-wp_rest'] = true;
		$controller                         = $this->settings_controller();

		// 1) Short 1-15 char agency_key is rejected with 400 (never silently saved).
		$bad_req       = new WP_REST_Request();
		$bad_req->json = array(
			'admin' => array(
				'whitelabel' => array(
					'agency_key' => 'short123',
				),
			),
		);
		$bad_res       = $controller->update_item( $bad_req );
		$this->assertInstanceOf( WP_Error::class, $bad_res );
		$this->assertSame( 400, $bad_res->get_error_data()['status'] );

		// 2) Active Agency Mode without a session blocks manage_options_read and manage_options_write with 403.
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'active',
				),
			),
			3600
		);
		$settings                                       = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']     = true;
		$settings['admin']['whitelabel']['agency_mode'] = true;
		$settings['admin']['whitelabel']['agency_key']  = 'AbCdEfGhIjKlMnOpQrSt';
		( new Repository() )->save_option( Schema::SETTINGS, $settings );

		$req                        = new WP_REST_Request();
		$req->headers['x-wp-nonce'] = 'nonce-wp_rest';

		$read_perm = Permissions::manage_options_read( $req );
		$this->assertInstanceOf( WP_Error::class, $read_perm );
		$this->assertSame( 'wpcy_agency_locked', $read_perm->get_error_code() );
		$this->assertSame( 403, $read_perm->get_error_data()['status'] );

		$write_perm = Permissions::manage_options_write( $req );
		$this->assertInstanceOf( WP_Error::class, $write_perm );
		$this->assertSame( 'wpcy_agency_locked', $write_perm->get_error_code() );
		$this->assertSame( 403, $write_perm->get_error_data()['status'] );

		// 3) Granting a valid agency session restores REST access.
		$this->assertTrue( AgencyMode::grant_session( 'AbCdEfGhIjKlMnOpQrSt', 1 ) );
		$this->assertTrue( Permissions::manage_options_read( $req ) );
		$this->assertTrue( Permissions::manage_options_write( $req ) );
	}
}
