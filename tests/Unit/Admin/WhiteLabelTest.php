<?php
/**
 * Suite-wide WhiteLabel entitlement gating, 72h stale grace, and display hooks.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\AgencyMode;
use WenPai\ChinaYes\Admin\SuiteMenuHelper;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Core\CloudCompliance;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-admin-stubs.php';

/**
 * Verifies paid OEM/White-Label gating and cross-plugin `wenpai_plugin_display` contract.
 */
class WhiteLabelTest extends TestCase {

	/**
	 * Reset stores before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		AdminStore::reset();
		OptionStore::reset();
	}

	/**
	 * Unentitled sites never activate white-label overrides even when DB option `enabled` is true.
	 */
	public function test_unentitled_site_blocks_whitelabel_even_when_enabled_in_db(): void {
		$repo                            = new Repository();
		$settings                        = Defaults::settings();
		$settings['admin']['whitelabel'] = array(
			'enabled'       => true,
			'brand_name'    => '星云建站',
			'help_url'      => 'https://nebula.example.com/help',
			'feedback_url'  => 'https://nebula.example.com/support',
			'docs_url'      => 'https://nebula.example.com/docs',
			'news_feed_url' => 'https://nebula.example.com/news.json',
			'logo_url'      => '',
			'hide_logo'     => false,
			'hide_links'    => true,
		);
		$repo->save_option( Schema::SETTINGS, $settings );

		$resolved = WhiteLabel::resolve( $repo->all() );
		$this->assertFalse( $resolved['entitled'] );
		$this->assertFalse( $resolved['enabled'] );
		$this->assertSame( '文派叶子', WhiteLabel::brand_name( $repo->all() ) );
		$this->assertSame( '叶子', WhiteLabel::menu_name( $repo->all() ) );

		// When suite menu grouping is enabled (white-label off), parent sidebar menu switches to 文派.
		$grouped                               = $repo->all();
		$grouped['admin']['group_suite_menus'] = true;
		$this->assertSame( '文派', WhiteLabel::menu_name( $grouped ) );

		$defaults = array(
			'brand'        => '文派素格',
			'plugin_name'  => 'WPSlug',
			'help_url'     => 'https://wpcy.com/slug',
			'feedback_url' => 'https://wpcy.com/support',
			'docs_url'     => 'https://wpcy.com/document',
		);
		$this->assertSame( $defaults, WhiteLabel::filter_display( $defaults, $repo->all() ) );
	}

	/**
	 * Fresh 1h and stale 72h entitlement caches unlock white-label and override suite display & author only.
	 */
	public function test_fresh_and_stale_72h_entitlements_unlock_suite_display_filters(): void {
		$repo                            = new Repository();
		$settings                        = Defaults::settings();
		$settings['admin']['whitelabel'] = array(
			'enabled'       => true,
			'brand_name'    => '星云数字',
			'help_url'      => 'https://nebula.example.com/help',
			'feedback_url'  => '',
			'docs_url'      => 'https://nebula.example.com/docs',
			'news_feed_url' => 'https://nebula.example.com/news.json',
			'logo_url'      => 'https://nebula.example.com/logo.svg',
			'hide_logo'     => false,
			'hide_links'    => true,
		);
		$repo->save_option( Schema::SETTINGS, $settings );

		// 1. Fresh cache active.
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
		$this->assertTrue( WhiteLabel::is_entitled() );

		// 2. Fresh cache expired -> 72h stale grace cache keeps client white-label active.
		delete_transient( EntitlementsModule::TRANSIENT_FRESH );
		set_transient(
			EntitlementsModule::TRANSIENT_STALE,
			array(
				array(
					'service' => 'whitelabel',
					'status'  => 'granted',
				),
			),
			259200
		);
		$this->assertTrue( WhiteLabel::is_entitled() );
		$this->assertSame( '星云数字', WhiteLabel::brand_name( $repo->all() ) );
		$this->assertSame( '星云数字', WhiteLabel::menu_name( $repo->all() ) );

		// Empty custom brand_name while white-label is enabled defaults sidebar menu name to 文派.
		$blank_brand                                      = $repo->all();
		$blank_brand['admin']['whitelabel']['brand_name'] = '';
		$this->assertSame( '文派', WhiteLabel::menu_name( $blank_brand ) );

		WhiteLabel::register( $repo );
		$this->assertArrayHasKey( 'wenpai_plugin_display', AdminStore::$hooks );
		$this->assertArrayHasKey( 'wenpai_admin_ui_whitelabel_config', AdminStore::$hooks );
		$this->assertArrayHasKey( 'wpslug_brand_name', AdminStore::$hooks );
		$this->assertArrayHasKey( 'all_plugins', AdminStore::$hooks );

		$display_cb = AdminStore::$hooks['wenpai_plugin_display'][0];
		$filtered   = $display_cb(
			array(
				'brand'        => '文派素格',
				'name'         => '文派素格',
				'plugin_name'  => 'WPSlug',
				'homepage_url' => 'https://wpcy.com/slug',
				'help_url'     => 'https://wpcy.com/slug',
				'feedback_url' => 'https://wpcy.com/support',
				'docs_url'     => 'https://wpcy.com/document',
			),
			'wpslug'
		);

		$this->assertSame( '星云数字 · 别名', $filtered['brand'] );
		$this->assertSame( '星云数字 · 别名', $filtered['name'] );
		$this->assertSame( '别名', $filtered['menu_label'] );
		$this->assertTrue( $filtered['whitelabel'] );
		$this->assertTrue( $filtered['hide_links'] );
		$this->assertSame( 'https://nebula.example.com/logo.svg', $filtered['logo_url'] );
		$this->assertFalse( $filtered['hide_logo'] );
		$this->assertSame( 'WPSlug', $filtered['plugin_name'] );
		$this->assertSame( 'https://nebula.example.com/help', $filtered['help_url'] );
		$this->assertSame( '', $filtered['feedback_url'] );
		$this->assertSame( '', $filtered['homepage_url'] );
		$this->assertSame( 'https://nebula.example.com/docs', $filtered['docs_url'] );
		$this->assertSame( 'https://nebula.example.com/news.json', $filtered['news_feed_url'] );

		$wl_cfg_cb = AdminStore::$hooks['wenpai_admin_ui_whitelabel_config'][0];
		$wl_cfg    = $wl_cfg_cb( array(), 'wpslug', array() );
		$this->assertTrue( $wl_cfg['active'] );
		$this->assertTrue( $wl_cfg['enabled'] );
		$this->assertTrue( $wl_cfg['hide_links'] );

		$wpslug_cb = AdminStore::$hooks['wpslug_brand_name'][0];
		$this->assertSame( '星云数字', $wpslug_cb( '文派素格' ) );

		$plugins_cb = AdminStore::$hooks['all_plugins'][0];
		$plugins    = $plugins_cb(
			array(
				'wpsss/wpsss.php'             => array(
					'Name'       => 'WPSSS',
					'Author'     => 'WenPai.org',
					'AuthorName' => 'WenPai.org',
					'AuthorURI'  => 'https://wpcy.com',
					'PluginURI'  => 'https://wpcy.com/wpsss',
					'UpdateURI'  => 'https://updates.wenpai.net/plugins/wpsss',
				),
				'other-vendor/other-tool.php' => array(
					'Name'       => 'Other Tool',
					'Author'     => 'Third Party',
					'AuthorName' => 'Third Party',
					'AuthorURI'  => 'https://third.example.com',
					'PluginURI'  => 'https://third.example.com/tool',
				),
			)
		);

		$this->assertSame( 'WPSSS', $plugins['wpsss/wpsss.php']['Name'] );
		$this->assertSame( 'https://updates.wenpai.net/plugins/wpsss', $plugins['wpsss/wpsss.php']['UpdateURI'] );
		$this->assertSame( '星云数字', $plugins['wpsss/wpsss.php']['Author'] );
		$this->assertSame( 'https://nebula.example.com/docs', $plugins['wpsss/wpsss.php']['PluginURI'] );
		$this->assertSame( 'Third Party', $plugins['other-vendor/other-tool.php']['Author'] );
	}

	/**
	 * Under white-label, SuiteMenuHelper uses functional labels for all submenus and non-wpcy hubs
	 * while preserving the configured brand hub label, and `all_plugins` blanks default WenPai URIs when hide_links=true.
	 */
	public function test_whitelabel_menus_use_functional_submenus_and_hide_plugin_uris(): void {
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

		$settings                                      = Defaults::settings();
		$settings['admin']['group_suite_menus']        = true;
		$settings['admin']['whitelabel']['enabled']    = true;
		$settings['admin']['whitelabel']['brand_name'] = '测试数字工坊';
		$settings['admin']['whitelabel']['hide_links'] = true;

		// Blank AuthorURI/PluginURI when hide_links=true and custom author_uri/docs_url are empty.
		$plugins = WhiteLabel::apply_all_plugins_override(
			array(
				'wp-china-yes/wp-china-yes.php' => array(
					'Name'       => '文派叶子',
					'Author'     => 'WenPai.org',
					'AuthorName' => 'WenPai.org',
					'AuthorURI'  => 'https://wenpai.org',
					'PluginURI'  => 'https://wpcy.com',
				),
			),
			$settings
		);
		$this->assertSame( '', $plugins['wp-china-yes/wp-china-yes.php']['AuthorURI'] );
		$this->assertSame( '', $plugins['wp-china-yes/wp-china-yes.php']['PluginURI'] );

		// Menu normalization under white-label: no duplicate brand names under wpcy/Settings, standalone hubs neutralized.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated unit test menu fixture.
		$GLOBALS['menu'] = array(
			array( '叶子', 'manage_options', 'wpcy' ),
			array( '心思', 'manage_options', 'wpmind' ),
			array( '笔笙', 'manage_options', 'bisheng' ),
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated unit test submenu fixture.
		$GLOBALS['submenu'] = array(
			'wpcy'                => array(
				array( '测试数字工坊', 'manage_options', 'wpcy' ),
				array( '测试数字工坊', 'manage_options', 'wpsss' ),
				array( '测试数字工坊', 'manage_options', 'wpcaptcha' ),
				array( '测试数字工坊', 'manage_options', 'wpmaps' ),
			),
			'options-general.php' => array(
				array( '测试数字工坊', 'manage_options', 'wpsss' ),
				array( '测试数字工坊', 'manage_options', 'wpmaps' ),
			),
		);

		SuiteMenuHelper::collapse_internal_submenus( $settings );

		$this->assertSame( '测试数字工坊', $GLOBALS['menu'][0][0] );
		$this->assertSame( '智能', $GLOBALS['menu'][1][0] );
		$this->assertSame( '建站', $GLOBALS['menu'][2][0] );
		$this->assertSame( '加速', $GLOBALS['submenu']['wpcy'][0][0] );
		$this->assertSame( '存储', $GLOBALS['submenu']['wpcy'][1][0] );
		$this->assertSame( '验证', $GLOBALS['submenu']['wpcy'][2][0] );
		$this->assertSame( '地图', $GLOBALS['submenu']['wpcy'][3][0] );
		$this->assertSame( '存储', $GLOBALS['submenu']['options-general.php'][0][0] );
		$this->assertSame( '地图', $GLOBALS['submenu']['options-general.php'][1][0] );

		// Agency mode hiding wpcy must NOT swallow companion menus.
		$settings['admin']['whitelabel']['agency_mode'] = true;
		$settings['admin']['whitelabel']['agency_key']  = 'AbCdEfGhIjKlMnOpQrSt';
		$repo = new Repository();
		$repo->save_option( Schema::SETTINGS, $settings );
		$this->assertTrue( AgencyMode::should_hide_menu( $settings, 1 ) );
		$this->assertSame( '', SuiteMenuHelper::filter_suite_parent_slug( $repo, false, '', 'wpsss' ) );
	}

	/**
	 * CloudCompliance::brand_state() does not false-positive `oem_unsigned` on cold entitlement cache
	 * for a bound site or when white-label is disabled with residual draft fields.
	 */
	public function test_cloud_compliance_brand_state_avoids_cold_cache_and_disabled_draft_false_positives(): void {
		$repo = new Repository();

		// 1. Disabled WL with residual saved brand_name / hide_links / agency_mode -> `default`.
		$draft_off                                       = Defaults::settings();
		$draft_off['admin']['whitelabel']['enabled']     = false;
		$draft_off['admin']['whitelabel']['brand_name']  = '历史草稿品牌';
		$draft_off['admin']['whitelabel']['hide_links']  = true;
		$draft_off['admin']['whitelabel']['agency_mode'] = true;
		$this->assertSame( 'default', CloudCompliance::brand_state( $draft_off ) );

		// 2. Active WL on unbound site without entitlement -> `oem_unsigned`.
		$wl_on                                   = Defaults::settings();
		$wl_on['admin']['whitelabel']['enabled'] = true;
		$this->assertSame( 'oem_unsigned', CloudCompliance::brand_state( $wl_on ) );

		// 3. Bound site with cold entitlement cache (both transients absent) -> `oem_cache_cold` (NOT `oem_unsigned`).
		$identity                      = $repo->get_identity();
		$identity['binding']['status'] = 'bound';
		$repo->set_identity( $identity );
		delete_transient( EntitlementsModule::TRANSIENT_FRESH );
		delete_transient( EntitlementsModule::TRANSIENT_STALE );
		$this->assertSame( 'oem_cache_cold', CloudCompliance::brand_state( $wl_on ) );

		// 4. Bound site with confirmed non-OEM cached entitlement -> `oem_unsigned`.
		set_transient( EntitlementsModule::TRANSIENT_FRESH, array(), 3600 );
		$this->assertSame( 'oem_unsigned', CloudCompliance::brand_state( $wl_on ) );
	}

	/**
	 * Calling WhiteLabel display/brand/menu helpers before `init` must never call `__()`
	 * (avoiding WP 6.7+ `_load_textdomain_just_in_time` notices when companion plugins
	 * apply `wenpai_plugin_display` or `wpslug_brand_name` during `plugins_loaded`).
	 */
	public function test_pre_init_calls_do_not_trigger_translation_loading(): void {
		AdminStore::$did_actions  = array();
		AdminStore::$translations = array();

		$repo     = new Repository();
		$settings = Defaults::settings();
		$repo->save_option( Schema::SETTINGS, $settings );
		WhiteLabel::register( $repo );

		// Brand mode + functional mode before init via filters and direct calls.
		$filtered_brand = apply_filters( 'wenpai_plugin_display', array(), 'wpslug' );
		$this->assertSame( '文派素格', $filtered_brand['brand'] );
		$this->assertSame( '文派素格', apply_filters( 'wpslug_brand_name', '' ) );

		$functional                              = $settings;
		$functional['admin']['menu_naming_mode'] = 'functional';
		$repo->save_option( Schema::SETTINGS, $functional );
		$filtered_func = WhiteLabel::filter_display( array(), $functional, 'wpslug' );
		// wenpai-lint-disable-next-line copy -- testing functional brand-mode switch.
		$this->assertSame( '文派别名', $filtered_func['brand'] );
		// wenpai-lint-disable-next-line copy -- testing functional brand-mode switch.
		$this->assertSame( '文派别名', apply_filters( 'wpslug_brand_name', '' ) );

		// Default brand_name() and menu_name() paths before init.
		$this->assertSame( '文派叶子', WhiteLabel::brand_name( $settings ) );
		$this->assertSame( '叶子', WhiteLabel::menu_name( $settings ) );
		$this->assertSame( '加速', WhiteLabel::menu_name( $functional ) );

		$grouped                               = $settings;
		$grouped['admin']['group_suite_menus'] = true;
		$this->assertSame( '文派', WhiteLabel::menu_name( $grouped ) );

		// Entitled white-label with empty brand_name exercises WPCY and generic module fallbacks.
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				'entitlements' => array(
					array(
						'service' => 'whitelabel',
						'status'  => 'active',
					),
				),
			),
			HOUR_IN_SECONDS
		);
		$wl_empty                                      = $settings;
		$wl_empty['admin']['whitelabel']['enabled']    = true;
		$wl_empty['admin']['whitelabel']['brand_name'] = '';
		$wpcy_wl                                       = WhiteLabel::filter_display( array(), $wl_empty, 'wp-china-yes' );
		$this->assertSame( '站点加速', $wpcy_wl['brand'] );
		$this->assertSame( '加速', $wpcy_wl['menu_label'] );
		$other_wl = WhiteLabel::filter_display( array(), $wl_empty, 'unknown-addon' );
		$this->assertSame( '站点模块', $other_wl['brand'] );
		$this->assertSame( '文派', WhiteLabel::menu_name( $wl_empty ) );

		$this->assertSame(
			array(),
			AdminStore::$translations,
			'WhiteLabel must not invoke __() before init has fired.'
		);

		// After init fires, __() IS invoked normally with wp-china-yes textdomain.
		AdminStore::$did_actions = array( 'init' => 1 );
		WhiteLabel::filter_display( array(), $settings, 'wpslug' );
		WhiteLabel::brand_name( $settings );
		WhiteLabel::menu_name( $settings );
		$domains = array_unique( array_column( AdminStore::$translations, 'domain' ) );
		$this->assertSame( array( 'wp-china-yes' ), $domains );
		$this->assertGreaterThanOrEqual( 3, count( AdminStore::$translations ) );
	}
}
