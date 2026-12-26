<?php
/**
 * Admin React module: four pages, bootstrap payload, layout constraints.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\AdminModule;
use WenPai\ChinaYes\Config\Repository;

require_once __DIR__ . '/wp-rest-stubs.php';

/**
 * Menu slugs, enqueue payload, and ordinary-admin-page hard constraints.
 */
class AdminModuleTest extends TestCase {

	/**
	 * Reset bags.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		RestStore::reset();
		\WenPai\ChinaYes\Tests\Unit\Config\OptionStore::reset();
		$_GET = array();
	}

	/**
	 * Four React pages plus parent 文派叶子.
	 */
	public function test_add_pages_registers_four_app_slugs() {
		$module = new AdminModule( new Repository() );
		$module->add_pages();

		$slugs = array();
		foreach ( RestStore::$menus as $menu ) {
			$slugs[] = $menu['menu_slug'];
			$this->assertSame( 'manage_options', $menu['capability'] );
			$this->assertSame( '叶子', $menu['menu_title'] );
		}
		$this->assertSame( array( AdminModule::SLUG ), $slugs );

		$sub = array();
		foreach ( RestStore::$pages as $page ) {
			$sub[] = $page['menu_slug'];
			$this->assertSame( AdminModule::SLUG, $page['parent'] );
			$this->assertSame( 'manage_options', $page['capability'] );
		}
		$this->assertSame(
			array( 'wpcy', 'wpcy-connect', 'wpcy-features', 'wpcy-services', 'wpcy-licenses', 'wpcy-diagnose', 'wpcy-onboarding' ),
			$sub
		);
	}

	/**
	 * Bootstrap is nonce, REST root, capabilities, settings only.
	 */
	public function test_bootstrap_payload_has_only_allowed_keys() {
		RestStore::$caps['manage_options'] = true;
		$module                            = new AdminModule( new Repository() );
		$payload                           = $module->bootstrap_payload();

		$this->assertSame(
			array( 'nonce', 'restRoot', 'capabilities', 'settings', 'pluginVersion', 'siteContext', 'links', 'providers' ),
			array_keys( $payload )
		);
		$this->assertArrayHasKey( 'help', $payload['links'] );
		$this->assertArrayHasKey( 'brands', $payload['links'] );
		$this->assertSame( 'WenPai.org', $payload['providers']['wordpress_org'] );
		$this->assertSame( 'adminCDN', $payload['providers']['public_assets'] );
		$this->assertSame( 'Cravatar', $payload['providers']['cravatar'] );
		$this->assertArrayNotHasKey( 'windfonts', $payload['providers'] );
		$this->assertIsString( $payload['pluginVersion'] );
		$this->assertIsArray( $payload['siteContext'] );
		$this->assertSame( 'nonce-wp_rest', $payload['nonce'] );
		$this->assertSame( 'http://example.test/wp-json/', $payload['restRoot'] );
		$this->assertTrue( $payload['capabilities']['manage_options'] );
		$this->assertArrayHasKey( 'recovery_mode', $payload['settings'] );
		$this->assertArrayHasKey( 'connectivity', $payload['settings'] );
		$this->assertSame( 'cravatar_cn', $payload['settings']['connectivity']['avatar'] );
		$this->assertArrayNotHasKey( 'avatar_admin', $payload['settings']['connectivity'] );
		$this->assertArrayNotHasKey( 'avatar_frontend', $payload['settings']['connectivity'] );
	}

	/**
	 * App screens are the four React slugs, not recovery.
	 */
	public function test_is_app_screen_matches_four_pages_only() {
		$module = new AdminModule( new Repository() );

		$_GET['page'] = 'wpcy';
		$this->assertTrue( $module->is_app_screen() );

		$_GET['page'] = 'wpcy-connect';
		$this->assertTrue( $module->is_app_screen() );

		$_GET['page'] = 'wpcy-features';
		$this->assertTrue( $module->is_app_screen() );

		$_GET['page'] = 'wpcy-services';
		$this->assertTrue( $module->is_app_screen() );

		$_GET['page'] = 'wpcy-licenses';
		$this->assertTrue( $module->is_app_screen() );

		$_GET['page'] = 'wpcy-diagnose';
		$this->assertTrue( $module->is_app_screen() );

		$_GET['page'] = 'wpcy-recovery';
		$this->assertFalse( $module->is_app_screen() );

		unset( $_GET['page'] );
		$this->assertFalse( $module->is_app_screen() );
	}

	/**
	 * Ordinary admin page: no fullscreen chrome, no admin-bar math, no History API.
	 */
	public function test_app_source_respects_ordinary_admin_page_constraints() {
		$root       = dirname( __DIR__, 3 );
		$view_files = glob( $root . '/src/Admin/Views/*.php' );
		$js_files   = glob( $root . '/assets/js/wpcy-admin-*.js' );
		$files      = array_merge(
			array(
				$root . '/src/Admin/KitRenderer.php',
				$root . '/assets/js/wpcy-admin.js',
			),
			is_array( $view_files ) ? $view_files : array(),
			is_array( $js_files ) ? $js_files : array()
		);

		$joined = '';
		foreach ( $files as $file ) {
			$this->assertFileExists( $file );
			$joined .= (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source files.
		}

		$this->assertSame( 0, preg_match( '/#wpadminbar/', $joined ) );
		$this->assertSame( 0, preg_match( '/top:\s*32px/', $joined ) );
		$this->assertSame( 0, preg_match( '/top:\s*46px/', $joined ) );
		$this->assertSame( 0, preg_match( '/window\.top/', $joined ) );
		$this->assertSame( 0, preg_match( '/window\.parent\.location/', $joined ) );
		$this->assertSame( 0, preg_match( '/pushState\s*\(/', $joined ) );
		$this->assertSame( 0, preg_match( '/@wordpress\/interface/', $joined ) );
		$this->assertSame( 0, preg_match( '/遥测|匿名数据|opt-in|entitlement|套餐|\bPro\b/', $joined ) );
		$this->assertNotFalse( strpos( $joined, '绑定本站' ) );
		$this->assertNotFalse( strpos( $joined, '文派生态目录' ) );
	}

	/**
	 * Kit shell CSS replaces private app style.css (0 custom CSS).
	 */
	public function test_layout_css_does_not_assume_admin_bar_height() {
		$kit_css = file_get_contents( dirname( __DIR__, 3 ) . '/lib/wenpai-admin-ui/css/wenpai-admin-wp.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local stylesheet.
		$this->assertNotFalse( $kit_css );
		$this->assertSame( 0, preg_match( '/#wpcontent\s*\{[^}]*margin-left:\s*160px/', $kit_css ) );
	}

	/**
	 * Providers map is RouteGroups id to brand, not a parallel table.
	 */
	public function test_providers_reads_route_groups() {
		$expected = array();
		foreach ( \WenPai\ChinaYes\Diagnostics\RouteGroups::all() as $group ) {
			$expected[ $group['id'] ] = $group['provider'];
		}
		$this->assertSame( $expected, AdminModule::providers() );
	}

	/**
	 * Hero collapse meta auth_callback uses the object id being written.
	 */
	public function test_hero_meta_auth_callback_uses_object_id() {
		$src = file_get_contents( dirname( __DIR__, 3 ) . '/src/Admin/AdminModule.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source.
		$this->assertNotFalse( $src );
		$this->assertNotFalse( strpos( $src, 'current_user_can( \'edit_user\', (int) $object_id )' ) );
	}

	/**
	 * Optional suite menu grouping defaults to off and nests companion slugs under wpcy when enabled.
	 */
	public function test_suite_menu_grouping_filter_respects_setting() {
		$repo   = new Repository();
		$module = new AdminModule( $repo );

		$this->assertSame( '', $module->filter_suite_parent_slug( '', 'wpslug' ) );

		$repo->set( 'admin.group_suite_menus', true );
		$this->assertSame( 'wpcy', $module->filter_suite_parent_slug( '', 'wpslug' ) );
		$this->assertSame( 'wpcy', $module->filter_suite_parent_slug( '', 'wpsss' ) );
		$this->assertSame( '', $module->filter_suite_parent_slug( '', 'wpcy' ) );
		$this->assertSame( '', $module->filter_suite_parent_slug( '', 'wpcy-features' ) );
	}

	/**
	 * Sidebar submenu collapses completely when no companion plugins are grouped, and stays open when grouped.
	 */
	public function test_collapse_internal_submenus_hides_tabs_unless_companions_grouped() {
		$module = new AdminModule( new Repository() );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated submenu fixture for unit test.
		$GLOBALS['submenu']['wpcy'] = array(
			array( '文派叶子', 'manage_options', 'wpcy' ),
			array( '设置', 'manage_options', 'wpcy-connect' ),
			array( '功能', 'manage_options', 'wpcy-features' ),
			array( '服务', 'manage_options', 'wpcy-services' ),
			array( '诊断', 'manage_options', 'wpcy-diagnose' ),
		);
		$module->collapse_internal_submenus();
		$this->assertArrayNotHasKey( 'wpcy', $GLOBALS['submenu'] );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated submenu fixture for unit test.
		$GLOBALS['submenu']['wpcy'] = array(
			array( '文派叶子', 'manage_options', 'wpcy' ),
			array( '设置', 'manage_options', 'wpcy-connect' ),
			array( '文派素格', 'manage_options', 'wpslug' ),
		);
		$module->collapse_internal_submenus();
		$this->assertArrayHasKey( 'wpcy', $GLOBALS['submenu'] );
		$remaining = array_values( $GLOBALS['submenu']['wpcy'] );
		$this->assertCount( 2, $remaining );
		$this->assertSame( 'wpcy', $remaining[0][2] );
		$this->assertSame( '叶子', $remaining[0][0] );
		$this->assertSame( 'wpslug', $remaining[1][2] );
		$this->assertSame( '素格', $remaining[1][0] );
	}

	/**
	 * Grouped submenu entries copied by SuiteMenuHelper always include key 3 (page_title) so WP get_admin_page_title() never emits Undefined array key 3.
	 */
	public function test_append_legacy_suite_submenus_always_populates_page_title_key_three() {
		\WenPai\ChinaYes\Admin\SuiteMenuHelper::reset_menu_state();
		$repo = new Repository();
		$repo->set( 'admin.group_suite_menus', true );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated menu fixtures for regression test.
		$GLOBALS['menu'] = array(
			array( '文派', 'manage_options', 'wpcy', '文派叶子' ),
			array( '文派心思', 'manage_options', 'wpmind', '文派心思' ),
			array( '小蜜蜂', 'manage_options', 'wpbee', '文派小蜜蜂' ),
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated submenu fixtures for regression test.
		$GLOBALS['submenu'] = array(
			'wpcy'                => array(
				array( '文派叶子', 'manage_options', 'wpcy', '文派叶子' ),
			),
			'options-general.php' => array(
				array( '文派素格', 'manage_options', 'wpslug', '文派素格' ),
			),
		);

		\WenPai\ChinaYes\Admin\SuiteMenuHelper::append_legacy_suite_submenus( $repo, false );

		foreach ( array( 'wpcy', 'wpmind' ) as $hub ) {
			$this->assertArrayHasKey( $hub, $GLOBALS['submenu'] );
			foreach ( $GLOBALS['submenu'][ $hub ] as $entry ) {
				$this->assertArrayHasKey( 3, $entry, 'Submenu entry missing page_title (key 3): ' . wp_json_encode( $entry ) );
				$this->assertNotSame( '', (string) $entry[3] );
			}
		}
		\WenPai\ChinaYes\Admin\SuiteMenuHelper::reset_menu_state();
	}

	/**
	 * Admin footer attribution appears for administrators and stays hidden for non-admins or when White-Label is active.
	 */
	public function test_admin_footer_text_respects_capability_and_whitelabel() {
		$repo   = new Repository();
		$module = new AdminModule( $repo );

		RestStore::$caps['manage_options'] = false;
		$this->assertSame( 'default footer', $module->filter_admin_footer_text( 'default footer' ) );

		RestStore::$caps['manage_options'] = true;
		$footer                            = $module->filter_admin_footer_text( 'default footer' );
		$this->assertStringContainsString( '文派叶子', $footer );
		$this->assertStringContainsString( 'https://wpcy.com/', $footer );

		set_transient(
			\WenPai\ChinaYes\Services\Entitlements\EntitlementsModule::TRANSIENT_FRESH,
			array(
				'entitlements' => array(
					array(
						'service' => 'whitelabel',
						'status'  => 'active',
					),
				),
			),
			3600
		);
		$repo->set( 'admin.whitelabel', array( 'enabled' => true ) );
		$this->assertSame( 'default footer', $module->filter_admin_footer_text( 'default footer' ) );
	}

	/**
	 * WordPress 7.2 fires wp_admin_page_not_found before admin_page_access_denied; register() hooks both.
	 */
	public function test_register_hooks_wp_admin_page_not_found_for_legacy_options_redirect() {
		$module = new AdminModule( new Repository() );
		$module->register();

		$this->assertArrayHasKey( 'wp_admin_page_not_found', RestStore::$hooks );
		$this->assertContains(
			array( $module, 'redirect_legacy_options_url' ),
			RestStore::$hooks['wp_admin_page_not_found']
		);
		$this->assertArrayHasKey( 'admin_page_access_denied', RestStore::$hooks );
		$this->assertContains(
			array( $module, 'redirect_legacy_options_url' ),
			RestStore::$hooks['admin_page_access_denied']
		);
	}
}
