<?php
/**
 * Tests for the 6 owner-requested pilot enhancements:
 * 1) Partner plugins brand icons (`feimail`, `cyberforums`),
 * 2) White-label gated icon style (`brand` vs `font`) + `BrandIcons::ui_svg()` fallback,
 * 3) White-label 21 suite prefixes + `author_name`/`author_uri` display overrides,
 * 4) Settings `connectivity.auto_recommend` auto-apply and manual override,
 * 5) Agency Mode stealth menu hiding, `hash_equals` unlock, key generation & `WPCY_AGENCY_UNLOCK`,
 * 6) Help page secondary 「生态体验计划」 + default-ON `SuiteTelemetry` & `cloud_benefit_tier()`.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\AgencyMode;
use WenPai\ChinaYes\Admin\Views\BrandIcons;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Profile;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\SuiteTelemetry;
use WenPai\ChinaYes\Rest\DocumentWriter;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies all 6 owner feedback features end-to-end.
 */
class OwnerBatchSixItemsTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * Reset global test state after each test.
	 */
	protected function tearDown(): void {
		BrandIcons::clear_cache();
		AdminStore::reset();
		OptionStore::reset();
		parent::tearDown();
	}

	/**
	 * Item 1: `?page=wpcy-services&section=partners` renders feimail & cyberforums brand SVGs
	 * and hides uninstalled partners when white-label `hide_links` is enabled.
	 */
	public function test_partners_section_renders_brand_icons_and_respects_whitelabel(): void {
		$html = $this->render_page( 'wpcy-services', array(), array( 'section' => 'partners' ) );
		$this->assertStringContainsString( '菲邮 SMTP', $html );
		$this->assertStringContainsString( '赛博论坛', $html );
		$this->assertSame( 2, substr_count( $html, 'wpcy-brand-svg--row' ) );
		$this->assertStringContainsString( 'https://feimail.com', $html );
		$this->assertStringContainsString( 'https://meta.cyberforums.com', $html );

		// White-label hide_links suppresses uninstalled external partner promos.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array(
			static function () {
						return true;
			},
		);
		$settings                                      = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']    = true;
		$settings['admin']['whitelabel']['hide_links'] = true;
		$hidden_html                                   = $this->render_page( 'wpcy-services', $settings, array( 'section' => 'partners' ) );
		$this->assertStringNotContainsString( 'https://feimail.com', $hidden_html );
		$this->assertStringNotContainsString( 'https://meta.cyberforums.com', $hidden_html );
	}

	/**
	 * Item 2: Icon style defaults to `brand`, is gated by white-label, switches `BrandIcons::ui_svg()`
	 * to empty string in `font` mode, and exposes `icon_style` via `WhiteLabel::filter_display()`.
	 */
	public function test_icon_style_is_whitelabel_gated_and_switches_brand_icons_to_font(): void {
		$settings                                      = Defaults::settings();
		$settings['admin']['whitelabel']['icon_style'] = 'font';

		// Without white-label enabled, effective icon_style stays brand.
		$wl_off = WhiteLabel::resolve( $settings );
		$this->assertSame( 'brand', $wl_off['icon_style'] );
		$disp_off = WhiteLabel::filter_display( array( 'brand' => '文派叶子' ), $settings );
		$this->assertArrayNotHasKey( 'icon_style', $disp_off );

		// Standard mode: Settings exposes 品牌图标风格 (no duplicate OEM row); Features keeps 建站机构 OEM.
		$settings_off = $this->render_page( 'wpcy-connect', $settings );
		$this->assertStringContainsString( '品牌图标风格', $settings_off );
		$this->assertStringNotContainsString( '查看白标项', $settings_off );
		$this->assertStringNotContainsString( '白标解锁', $settings_off );

		$features_off = $this->render_page( 'wpcy-features', $settings );
		$this->assertStringNotContainsString( '品牌图标风格', $features_off );
		$this->assertSame( 1, substr_count( $features_off, '需授权' ) );
		$this->assertStringContainsString( '建站机构 OEM', $features_off );
		$this->assertStringNotContainsString( '配置白标', $features_off );

		// Minimal mode hides the Features tab, so Settings surfaces the 建站机构 OEM entry directly.
		$minimal_settings                     = $settings;
		$minimal_settings['admin']['ui_mode'] = 'minimal';
		$settings_minimal                     = $this->render_page( 'wpcy-connect', $minimal_settings );
		$this->assertStringContainsString( '建站机构 OEM', $settings_minimal );
		$this->assertStringContainsString( '查看白标项', $settings_minimal );

		// With white-label entitled & enabled, icon_style switches to font and suppresses brand SVGs.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array(
			static function () {
						return true;
			},
		);
		$settings['admin']['whitelabel']['enabled']    = true;
		$wl_on = WhiteLabel::resolve( $settings );
		$this->assertSame( 'font', $wl_on['icon_style'] );
		$disp_on = WhiteLabel::filter_display( array( 'brand' => '文派叶子' ), $settings );
		$this->assertSame( 'font', $disp_on['icon_style'] );

		BrandIcons::set_icon_style( 'font' );
		$this->assertSame( '', BrandIcons::ui_svg( 'cravatar' ) );
		$this->assertSame( '', BrandIcons::ui_svg( 'feimail' ) );

		$settings_font_html = $this->render_page( 'wpcy-connect', $settings );
		$this->assertSame( 0, substr_count( $settings_font_html, 'wpcy-brand-svg--row' ) );
	}

	/**
	 * Item 3: WhiteLabel covers all 20+ suite prefixes, applies `author_name`/`author_uri` with fallback
	 * to `brand_name`/`docs_url` without touching `UpdateURI`, and previews all fields in WhiteLabelView.
	 */
	public function test_whitelabel_suite_prefixes_and_author_overrides(): void {
		$prefixes = WhiteLabel::suite_prefixes();
		foreach ( array( 'wpdocs/', 'wpdate/', 'wpmaps/', 'wpcaptcha/', 'wpbee/', 'bisheng/', 'feimail-smtp/', 'cyberforums-connect/', 'wp-multisite-dashboard/' ) as $req ) {
			$this->assertContains( $req, $prefixes );
		}
		$this->assertGreaterThanOrEqual( 20, count( $prefixes ) );

		AdminStore::$hooks['wpcy_whitelabel_entitled']  = array(
			static function () {
						return true;
			},
		);
		$settings                                       = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']     = true;
		$settings['admin']['whitelabel']['brand_name']  = '星云建站';
		$settings['admin']['whitelabel']['docs_url']    = 'https://docs.nebula.example';
		$settings['admin']['whitelabel']['author_name'] = '星云科技';
		$settings['admin']['whitelabel']['author_uri']  = 'https://nebula.example';

		$plugins = array(
			'wpdocs/wpdocs.php'   => array(
				'Author'     => 'WenPai',
				'AuthorName' => 'WenPai',
				'AuthorURI'  => 'https://wpcy.com',
				'UpdateURI'  => 'https://updates.wenpai.net/wpdocs',
			),
			'akismet/akismet.php' => array(
				'Author'     => 'Automattic',
				'AuthorName' => 'Automattic',
			),
		);

		$out = WhiteLabel::apply_all_plugins_override( $plugins, $settings );
		$this->assertSame( '星云科技', $out['wpdocs/wpdocs.php']['Author'] );
		$this->assertSame( '星云科技', $out['wpdocs/wpdocs.php']['AuthorName'] );
		$this->assertSame( 'https://nebula.example', $out['wpdocs/wpdocs.php']['AuthorURI'] );
		$this->assertSame( 'https://docs.nebula.example', $out['wpdocs/wpdocs.php']['PluginURI'] );
		$this->assertSame( 'https://updates.wenpai.net/wpdocs', $out['wpdocs/wpdocs.php']['UpdateURI'] );
		$this->assertSame( 'Automattic', $out['akismet/akismet.php']['Author'] );

		// Empty author_name / author_uri falls back to brand_name / docs_url.
		$settings['admin']['whitelabel']['author_name'] = '';
		$settings['admin']['whitelabel']['author_uri']  = '';
		$fallback                                       = WhiteLabel::apply_all_plugins_override( $plugins, $settings );
		$this->assertSame( '星云建站', $fallback['wpdocs/wpdocs.php']['Author'] );
		$this->assertSame( 'https://docs.nebula.example', $fallback['wpdocs/wpdocs.php']['AuthorURI'] );

		// Unentitled user can still preview all white-label fields in read-only WhiteLabelView.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array();
		$wl_html                                       = $this->render_page( 'wpcy-features', Defaults::settings(), array( 'module' => 'whitelabel' ) );
		$this->assertStringContainsString( 'wl_author_name', $wl_html );
		$this->assertStringContainsString( 'wl_author_uri', $wl_html );

		// Unentitled WhiteLabelView displays 建站机构 OEM title, marketing showcase, and structured GPLv3+ / trademark / cloud-vendor declaration.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array();
		$wl_unentitled_html                            = $this->render_page( 'wpcy-features', Defaults::settings(), array( 'module' => 'whitelabel' ) );
		$this->assertStringContainsString( '建站机构 OEM', $wl_unentitled_html );
		$this->assertStringContainsString( 'data-wpcy-oem-showcase="1"', $wl_unentitled_html );
		$this->assertStringContainsString( '开源许可与商标授权声明', $wl_unentitled_html );
		$this->assertStringContainsString( '品牌商标', $wl_unentitled_html );
		$this->assertStringContainsString( '依 GNU GPLv3+ 协议自由使用、修改与商用', $wl_unentitled_html );
		$this->assertStringContainsString( '「文派®」「墨图®」「文风™」「笔笙®」「寻鹿®」「竹莺®」「译笺®」「无言™」「WPCY®」「Multisite®」「WPMultisite®」', $wl_unentitled_html );
		$this->assertStringContainsString( '未经商业白标（OEM）授权不得移除或替换为第三方品牌', $wl_unentitled_html );
		$this->assertStringContainsString( '文派叶子（WPCY.COM）免费云端加速与更新服务仅面向个人及企业终端站点提供', $wl_unentitled_html );
		$this->assertStringContainsString( '不适用于云厂商、主机托管机构及主机面板的批量预装分发', $wl_unentitled_html );
		$this->assertStringContainsString( '封装至系统镜像或托管模板，须取得书面商业授权', $wl_unentitled_html );
		$this->assertStringContainsString( '启用白标许可后本声明自动隐藏', $wl_unentitled_html );
		$this->assertStringContainsString( '文派（广州）科技有限公司', $wl_unentitled_html );
		$this->assertStringContainsString( '汉中菲比斯网络技术有限公司', $wl_unentitled_html );
		$this->assertStringContainsString( '莫蒂奇数字技术（苏州）有限公司', $wl_unentitled_html );
		$this->assertStringContainsString( 'https://wpcy.com/about/investor', $wl_unentitled_html );
		$this->assertStringContainsString( '开源免费使用', $wl_unentitled_html );
		$this->assertStringContainsString( 'https://wpcy.com/agreement', $wl_unentitled_html );
		$this->assertStringContainsString( 'class="wpcy-const-table"', $wl_unentitled_html );
		$this->assertStringContainsString( '<code>WPCY_WHITELABEL</code>', $wl_unentitled_html );
		$this->assertStringContainsString( '<code>WPCY_AGENCY_UNLOCK</code>', $wl_unentitled_html );

		// Companion takeover pills use concise 2-char names by default and neutralize to 已加速 under OEM white-label.
		OptionStore::$options['active_plugins'] = array(
			'wpbridge/wpbridge.php',
			'admincdn/admincdn.php',
			'windfonts/windfonts.php',
			'wpavatar/wpavatar.php',
			'wpphoto/wpphoto.php',
		);
		$settings_takeover_html                 = $this->render_page( 'wpcy-connect', Defaults::settings() );
		$this->assertStringContainsString( 'adminCDN 公共前端库加速', $settings_takeover_html );
		$this->assertStringContainsString( 'Windfonts 字体加速', $settings_takeover_html );
		$this->assertStringContainsString( 'MotuCloud 图标与免版权图库', $settings_takeover_html );
		$this->assertStringContainsString( '已由云桥接管', $settings_takeover_html );
		$this->assertStringContainsString( '已由萌芽接管', $settings_takeover_html );
		$this->assertStringContainsString( '已由文风接管', $settings_takeover_html );
		$this->assertStringContainsString( 'Google fonts 加速、网页字体托管与按需子集加载已由文风云接管；下方折叠高级区仅作停用后的回退配置。', $settings_takeover_html );
		$this->assertStringContainsString( '已由初认接管', $settings_takeover_html );
		$this->assertStringContainsString( '已由墨图接管', $settings_takeover_html );
		AdminStore::$hooks['wpcy_whitelabel_entitled']         = array(
			static function () {
				return true;
			},
		);
		$wl_connect_settings                                   = Defaults::settings();
		$wl_connect_settings['admin']['whitelabel']['enabled'] = true;
		$settings_takeover_wl_html                             = $this->render_page( 'wpcy-connect', $wl_connect_settings );
		$this->assertSame( 5, substr_count( $settings_takeover_wl_html, '已加速' ) );
		$this->assertStringNotContainsString( '已由云桥接管', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( '已由萌芽接管', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( '已由文风接管', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( '已由初认接管', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( '已由墨图接管', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( 'adminCDN', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( 'Windfonts', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( 'MotuCloud', $settings_takeover_wl_html );
		$this->assertStringNotContainsString( 'Cravatar 公共头像加速', $settings_takeover_wl_html );
		OptionStore::$options['active_plugins']        = array();
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array();

		// When commercial white-label is entitled AND enabled, the declaration auto-hides.
		AdminStore::$hooks['wpcy_whitelabel_entitled']        = array(
			static function () {
				return true;
			},
		);
		$wl_active_settings                                   = Defaults::settings();
		$wl_active_settings['admin']['whitelabel']['enabled'] = true;
		$wl_active_html                                       = $this->render_page( 'wpcy-features', $wl_active_settings, array( 'module' => 'whitelabel' ) );
		$this->assertStringNotContainsString( 'data-wpcy-oem-legal="1"', $wl_active_html );
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array();

		// First-install local record captures site_uuid, installed_at, skips local/dev sync,
		// and detects dev->prod launch, domain migration, and free->oem conversion deltas.
		$record  = \WenPai\ChinaYes\Core\InstallRegistration::ensure_local_record();
		$payload = \WenPai\ChinaYes\Core\InstallRegistration::build_payload( $record );
		$this->assertNotEmpty( $record['site_uuid'] );
		$this->assertNotEmpty( $record['installed_at'] );
		$this->assertSame( 'wp-china-yes', $payload['plugin_slug'] );
		$this->assertSame( 'free', $payload['license_tier'] );
		$this->assertSame( $record['site_uuid'], $payload['site_uuid'] );
		$this->assertSame( $record['installed_at'], $payload['installed_at'] );

		// Environment & private host guards prevent local/dev/staging noise from hitting license server.
		$this->assertSame( 'local', \WenPai\ChinaYes\Core\InstallRegistration::detect_environment( 'localhost' ) );
		$this->assertSame( 'local', \WenPai\ChinaYes\Core\InstallRegistration::detect_environment( '127.0.0.1' ) );
		$this->assertSame( 'local', \WenPai\ChinaYes\Core\InstallRegistration::detect_environment( '192.168.1.50' ) );
		$this->assertSame( 'local', \WenPai\ChinaYes\Core\InstallRegistration::detect_environment( 'demo.local' ) );
		$this->assertSame( 'local', \WenPai\ChinaYes\Core\InstallRegistration::detect_environment( 'site.test' ) );
		$this->assertSame( 'staging', \WenPai\ChinaYes\Core\InstallRegistration::detect_environment( 'staging.wenpai.org' ) );
		$this->assertSame( 'production', \WenPai\ChinaYes\Core\InstallRegistration::detect_environment( 'wenpai.org' ) );
		$this->assertFalse( \WenPai\ChinaYes\Core\InstallRegistration::should_sync( $record ) );

		// Lifecycle delta detection: dev->prod launch and prod->prod domain migration.
		$dev_record = array_merge(
			$record,
			array(
				'initial_domain'      => 'localhost',
				'initial_environment' => 'local',
				'initial_url'         => 'https://client-shop.cn',
			)
		);
		$migrated   = array_merge(
			$record,
			array(
				'initial_domain'      => 'old-shop.cn',
				'initial_environment' => 'production',
				'last_synced_domain'  => 'old-shop.cn',
				'last_synced_tier'    => 'free',
			)
		);
		$hash_a     = \WenPai\ChinaYes\Core\InstallRegistration::payload_sync_hash(
			array(
				'site_uuid'      => $record['site_uuid'],
				'site_domain'    => 'old-shop.cn',
				'license_tier'   => 'free',
				'plugin_version' => '4.0.0',
				'wp_version'     => '7.2',
				'is_multisite'   => false,
			)
		);
		$hash_b     = \WenPai\ChinaYes\Core\InstallRegistration::payload_sync_hash(
			array(
				'site_uuid'      => $record['site_uuid'],
				'site_domain'    => 'old-shop.cn',
				'license_tier'   => 'oem',
				'plugin_version' => '4.0.0',
				'wp_version'     => '7.2',
				'is_multisite'   => false,
			)
		);
		$this->assertNotSame( $hash_a, $hash_b );
		$this->assertNotEmpty( $dev_record['site_uuid'] );
		$this->assertNotEmpty( $migrated['last_synced_domain'] );
		$this->assertStringContainsString( 'wenpai-field--select', $wl_unentitled_html );
		$this->assertStringContainsString( 'data-wpcy-oem-preview-fold="1"', $wl_unentitled_html );
		$this->assertStringContainsString( '品牌定制项', $wl_unentitled_html );
		$this->assertStringNotContainsString( '白标定制项一览', $wl_unentitled_html );

		// News module card & detail page reflect `admin.news_enabled` and expose the instant toggle.
		$features_news_html = $this->render_page( 'wpcy-features', Defaults::settings() );
		$this->assertStringContainsString( 'name="admin_news_enabled"', $features_news_html );
		$news_detail_html = $this->render_page( 'wpcy-features', Defaults::settings(), array( 'module' => 'news' ) );
		$this->assertStringContainsString( 'name="admin_news_enabled"', $news_detail_html );
		$this->assertStringContainsString( '已开启', $news_detail_html );
		$this->assertStringContainsString( '查看建站机构 OEM', $news_detail_html );

		$news_off                          = Defaults::settings();
		$news_off['admin']['news_enabled'] = false;
		$news_off_html                     = $this->render_page( 'wpcy-features', $news_off, array( 'module' => 'news' ) );
		$this->assertStringContainsString( '未开启', $news_off_html );

		$this->assertStringContainsString( 'wl_icon_style', $wl_html );
		$this->assertStringContainsString( 'wl_agency_mode', $wl_html );
	}

	/**
	 * Item 4: `connectivity.auto_recommend` defaults to true, enforces the profile recommendation matrix
	 * on save when true, and allows manual overrides when false.
	 */
	public function test_auto_recommend_defaults_and_document_writer_behavior(): void {
		$defaults = Defaults::settings();
		$this->assertTrue( $defaults['connectivity']['auto_recommend'] );

		$repo   = new Repository();
		$writer = new DocumentWriter( $repo );

		// Manual mode allows explicit overrides.
		$res_manual = $writer->put(
			'wpcy_settings',
			$defaults,
			array(
				'profile'      => 'domestic',
				'connectivity' => array(
					'auto_recommend' => false,
					'wordpress_org'  => 'off',
					'heartbeat'      => 'on',
				),
			)
		);
		$this->assertTrue( $res_manual );
		$after_manual = $repo->all();
		$this->assertFalse( $after_manual['connectivity']['auto_recommend'] );
		$this->assertSame( 'off', $after_manual['connectivity']['wordpress_org'] );
		$this->assertSame( 'on', $after_manual['connectivity']['heartbeat'] );

		// Turning auto_recommend back on restores active profile defaults automatically.
		$res_auto = $writer->put(
			'wpcy_settings',
			$after_manual,
			array(
				'profile'      => 'crossborder',
				'connectivity' => array(
					'auto_recommend' => true,
					'wordpress_org'  => 'auto',
				),
			)
		);
		$this->assertTrue( $res_auto );
		$after_auto = $repo->all();
		$expected   = Profile::apply_defaults( 'crossborder' );
		$this->assertTrue( $after_auto['connectivity']['auto_recommend'] );
		$this->assertSame( $expected['connectivity']['wordpress_org'], $after_auto['connectivity']['wordpress_org'] );
		$this->assertSame( $expected['connectivity']['public_assets']['scope'], $after_auto['connectivity']['public_assets']['scope'] );

		$settings_html = $this->render_page( 'wpcy-connect', $after_auto );
		$this->assertStringContainsString( '使用推荐设置', $settings_html );
		$this->assertStringContainsString( 'data-wpcy-profile-presets', $settings_html );
		// Agency mode row is hidden on Settings until white-label is enabled.
		$this->assertStringNotContainsString( '代理商模式', $settings_html );

		AdminStore::$hooks['wpcy_whitelabel_entitled']   = array(
			static function () {
				return true;
			},
		);
		$after_auto_wl                                   = $after_auto;
		$after_auto_wl['admin']['whitelabel']['enabled'] = true;
		$settings_wl_html                                = $this->render_page( 'wpcy-connect', $after_auto_wl );
		$this->assertStringContainsString( '代理商模式', $settings_wl_html );
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array();
	}

	/**
	 * Item 5: Agency Mode hides menu until unlocked with constant-time key verification,
	 * strips `wpcy_access` on redirect, and auto-generates a 20-char key when omitted.
	 */
	public function test_agency_mode_hide_unlock_reject_and_auto_key_generation(): void {
		$key = AgencyMode::generate_key();
		$this->assertSame( 20, strlen( $key ) );
		$this->assertTrue( AgencyMode::is_valid_key( $key ) );

		AdminStore::$hooks['wpcy_whitelabel_entitled']  = array(
			static function () {
						return true;
			},
		);
		$settings                                       = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']     = true;
		$settings['admin']['whitelabel']['agency_mode'] = true;
		$settings['admin']['whitelabel']['agency_key']  = $key;

		$this->assertTrue( AgencyMode::is_active( $settings ) );
		$this->assertTrue( AgencyMode::should_hide_menu( $settings, 1 ) );

		// Non-admin user is rejected even with the valid key.
		AdminStore::$caps = array();
		$this->assertFalse( AgencyMode::try_unlock_from_request( $settings, $key, 1 ) );

		// Grant manage_options; wrong key is still rejected.
		AdminStore::$caps['manage_options'] = true;
		$this->assertFalse( AgencyMode::try_unlock_from_request( $settings, 'wrong_key_1234567890', 1 ) );
		$this->assertTrue( AgencyMode::should_hide_menu( $settings, 1 ) );

		// Correct key unlocks 12-hour transient session.
		$this->assertTrue( AgencyMode::try_unlock_from_request( $settings, $key, 1 ) );
		$this->assertFalse( AgencyMode::should_hide_menu( $settings, 1 ) );
		$this->assertStringNotContainsString( 'wpcy_access', AgencyMode::clean_redirect_url( 'wpcy-connect' ) );

		// Rotating key immediately invalidates previous session.
		$settings['admin']['whitelabel']['agency_key'] = AgencyMode::generate_key();
		$this->assertTrue( AgencyMode::should_hide_menu( $settings, 1 ) );

		// Enabling agency_mode with blank key via DocumentWriter auto-generates a valid 20-char key.
		$repo   = new Repository();
		$writer = new DocumentWriter( $repo );
		$saved  = $writer->put(
			'wpcy_settings',
			Defaults::settings(),
			array(
				'admin' => array(
					'whitelabel' => array(
						'enabled'     => true,
						'agency_mode' => true,
						'agency_key'  => '',
					),
				),
			)
		);
		$this->assertTrue( $saved );
		$stored_key = (string) ( $repo->all()['admin']['whitelabel']['agency_key'] ?? '' );
		$this->assertTrue( AgencyMode::is_valid_key( $stored_key ) );
	}

	/**
	 * Item 5b: `WPCY_AGENCY_UNLOCK` constant immediately bypasses Agency Mode lockout.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_agency_mode_emergency_unlock_constant(): void {
		define( 'WPCY_AGENCY_UNLOCK', true );
		AdminStore::$hooks['wpcy_whitelabel_entitled']  = array(
			static function () {
						return true;
			},
		);
		$settings                                       = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']     = true;
		$settings['admin']['whitelabel']['agency_mode'] = true;
		$settings['admin']['whitelabel']['agency_key']  = 'AbCdEfGh1234567890_-';

		$this->assertTrue( AgencyMode::is_emergency_unlocked() );
		$this->assertFalse( AgencyMode::is_active( $settings ) );
		$this->assertFalse( AgencyMode::should_hide_menu( $settings, 1 ) );
	}

	/**
	 * Item 6: SuiteTelemetry strictly defaults OFF (D-54), upgrades to `priority` on opt-in or
	 * commercial/white-label entitlement, and HelpView places 「生态体验计划」 inside `#wenpai-diagnostics`.
	 */
	public function test_telemetry_default_on_cloud_benefit_tier_and_help_view(): void {
		// Unset option strictly defaults OFF (D-54) -> basic tier.
		AdminStore::reset();
		$this->assertFalse( SuiteTelemetry::is_opted_in() );
		$this->assertSame( 'basic', SuiteTelemetry::cloud_benefit_tier( Defaults::settings() ) );

		// Explicit opt-in on free site -> priority tier.
		SuiteTelemetry::set_opt_in( true );
		$this->assertTrue( SuiteTelemetry::is_opted_in() );
		$this->assertSame( 'priority', SuiteTelemetry::cloud_benefit_tier( Defaults::settings() ) );

		// Explicit opt-out on free site -> basic tier.
		SuiteTelemetry::set_opt_in( false );
		$this->assertFalse( SuiteTelemetry::is_opted_in() );
		$this->assertSame( 'basic', SuiteTelemetry::cloud_benefit_tier( Defaults::settings() ) );

		// Commercial / white-label entitled site retains priority even when telemetry is off.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array(
			static function () {
						return true;
			},
		);
		$this->assertSame( 'priority', SuiteTelemetry::cloud_benefit_tier( Defaults::settings() ) );
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array();

		// Help page removes top-level 匿名使用情况统计 card and nests 生态体验计划 inside #wenpai-diagnostics.
		SuiteTelemetry::set_opt_in( true );
		$help_html = $this->render_page( 'wpcy', Defaults::settings(), array( 'view' => 'help' ) );
		$this->assertStringNotContainsString( '匿名使用情况统计', $help_html );
		$this->assertStringContainsString( 'id="wenpai-diagnostics"', $help_html );
		$this->assertStringContainsString( '生态体验计划', $help_html );
		$this->assertStringContainsString( '已启用，文派生态持续为此站点服务，关闭后免费云权益将降级。', $help_html );
		$this->assertStringContainsString( 'data-wpcy-screen="help"', $help_html );
		$this->assertStringContainsString( 'https://wpcy.com/agreement', $help_html );
		$this->assertStringContainsString( 'data-wpcy-service-plan-switch="1"', $help_html );
		$this->assertStringContainsString( 'data-wpcy-service-plan-value="1"', $help_html );
		$this->assertStringNotContainsString( '>ok<', $help_html );
		$this->assertStringNotContainsString( '>mute<', $help_html );

		SuiteTelemetry::set_opt_in( false );
		$help_off_html = $this->render_page( 'wpcy', Defaults::settings(), array( 'view' => 'help' ) );
		$this->assertStringContainsString( '已关闭，部分免费云权益已降级为基础档（商业授权不受影响）。', $help_off_html );
		$this->assertStringNotContainsString( '如需增强体验请启用选项', $help_off_html );
	}
}
