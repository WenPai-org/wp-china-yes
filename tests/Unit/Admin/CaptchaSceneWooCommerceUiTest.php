<?php
/**
 * Unit tests for SettingsView Captcha row, live scene-card preset metadata & scope badges,
 * and conditional WooCommerce optimization card.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Profile;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Rest\DocumentWriter;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies SettingsView 6-row 核心加速, WPCaptcha handover, scene presets/scope badges,
 * conditional WooCommerce card visibility, and DocumentWriter persistence.
 */
class CaptchaSceneWooCommerceUiTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * Reset global test stores after each test.
	 */
	protected function tearDown(): void {
		AdminStore::reset();
		OptionStore::reset();
		parent::tearDown();
	}

	/**
	 * Settings renders 6 core acceleration rows including 人机验证加速, WPCaptcha takeover pill,
	 * and neutral OEM white-label pill/tooltip.
	 */
	public function test_settings_renders_captcha_row_and_wpcaptcha_takeover(): void {
		$html = $this->render_page( 'wpcy-connect', Defaults::settings() );

		$this->assertStringContainsString( 'WordYeah 人机验证加速', $html );
		$this->assertStringContainsString( 'name="captcha_enabled"', $html );
		$this->assertStringContainsString( 'name="captcha_mode"', $html );
		$this->assertStringContainsString( '不做第三方反代', $html );
		$this->assertStringContainsString( '无言核验', $html );
		$this->assertStringContainsString( 'data-wpcy-adv-summary="1"', $html );
		$this->assertStringContainsString( 'data-wpcy-scene-dirty-hint="1"', $html );
		$this->assertStringNotContainsString( 'style="', $html );

		// When WPCaptcha companion is active -> show 已由无言接管 + 打开设置.
		OptionStore::$options['active_plugins'] = array( 'wpcaptcha/wpcaptcha.php' );
		$tk_html                                = $this->render_page( 'wpcy-connect', Defaults::settings() );
		$this->assertStringContainsString( '已由无言接管', $tk_html );
		$this->assertStringContainsString( '打开设置', $tk_html );
		$this->assertStringNotContainsString( 'name="captcha_enabled"', $tk_html );

		// Under OEM white-label -> neutral 已加速 pill and zero 无言/文派验证 brand leakage.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array(
			static function (): bool {
				return true;
			},
		);
		$wl_settings                                   = Defaults::settings();
		$wl_settings['admin']['whitelabel']['enabled'] = true;

		$wl_tk_html = $this->render_page( 'wpcy-connect', $wl_settings );
		$this->assertStringContainsString( '已加速', $wl_tk_html );
		$this->assertStringNotContainsString( '已由无言接管', $wl_tk_html );
		$this->assertStringNotContainsString( '无言核验', $wl_tk_html );

		OptionStore::$options['active_plugins'] = array();
		$wl_plain_html                          = $this->render_page( 'wpcy-connect', $wl_settings );
		$this->assertStringContainsString( 'WordPress.org 镜像与中文语言包', $wl_plain_html );
		$this->assertStringNotContainsString( 'WenPai.org 镜像与中文语言包', $wl_plain_html );
		$this->assertStringContainsString( '人机验证加速', $wl_plain_html );
		$this->assertStringNotContainsString( 'WordYeah', $wl_plain_html );
		$this->assertStringContainsString( '将主题与表单插件中的 reCAPTCHA 切换为官方 recaptcha.net 直连通道，保障前后端验证顺畅。', $wl_plain_html );
		$this->assertStringNotContainsString( '文派验证', $wl_plain_html );
	}

	/**
	 * Profile presets JSON exposes captcha & woocommerce and 仅后台 scope badges react to crossborder/mixed.
	 */
	public function test_profile_presets_and_admin_only_scope_badges(): void {
		$dom_html = $this->render_page( 'wpcy-connect', Defaults::settings() );
		$this->assertMatchesRegularExpression( '/data-wpcy-profile-presets="([^"]+)"/', $dom_html );
		preg_match( '/data-wpcy-profile-presets="([^"]+)"/', $dom_html, $matches );
		$presets = json_decode( html_entity_decode( (string) $matches[1], ENT_QUOTES, 'UTF-8' ), true );

		$this->assertIsArray( $presets );
		$this->assertSame( 'recaptcha_net', $presets['domestic']['captcha'] );
		$this->assertSame( 'off', $presets['crossborder']['captcha'] );
		$this->assertSame( 'off', $presets['inbound']['captcha'] );
		$this->assertSame( 'recaptcha_net', $presets['mixed']['captcha'] );
		$this->assertTrue( $presets['domestic']['woocommerce']['payment_bypass'] );
		$this->assertTrue( $presets['domestic']['woocommerce']['block_admin_noise'] );
		$this->assertTrue( $presets['crossborder']['woocommerce']['payment_bypass'] );
		$this->assertTrue( $presets['crossborder']['woocommerce']['geoip_accel'] );
		$this->assertFalse( $presets['crossborder']['woocommerce']['block_admin_noise'] );
		$this->assertTrue( $presets['mixed']['woocommerce']['block_admin_noise'] );

		// Domestic has scope=both -> all 仅后台 scope badges start hidden.
		$this->assertStringContainsString( 'data-wpcy-scope-badge="public_assets_enabled" hidden', $dom_html );
		$this->assertStringContainsString( 'data-wpcy-scope-badge="windfonts_fonts_enabled" hidden', $dom_html );
		$this->assertStringContainsString( 'data-wpcy-scope-badge="icon_photos_enabled" hidden', $dom_html );

		// Crossborder & mixed apply scope=admin -> 仅后台 scope badges render visible (without hidden).
		foreach ( array( 'crossborder', 'mixed' ) as $scene ) {
			$scene_settings = Profile::apply_to( Defaults::settings(), $scene );
			$scene_html     = $this->render_page( 'wpcy-connect', $scene_settings );
			$this->assertStringContainsString( 'data-wpcy-scope-badge="public_assets_enabled">仅后台</span>', $scene_html );
			$this->assertStringContainsString( 'data-wpcy-scope-badge="windfonts_fonts_enabled">仅后台</span>', $scene_html );
			$this->assertStringContainsString( 'data-wpcy-scope-badge="icon_photos_enabled">仅后台</span>', $scene_html );
			$this->assertStringContainsString( '前端库仅后台', $scene_html );
		}
	}

	/**
	 * WooCommerce 专项优化 card is hidden on non-WooCommerce sites and shown when WooCommerce is active.
	 */
	public function test_woocommerce_card_renders_conditionally(): void {
		$no_wc_html = $this->render_page( 'wpcy-connect', Defaults::settings() );
		$this->assertStringNotContainsString( 'WooCommerce 专项优化', $no_wc_html );
		$this->assertStringNotContainsString( 'data-wpcy-wc-card', $no_wc_html );
		$this->assertStringNotContainsString( 'wc_payment_bypass', $no_wc_html );

		AdminStore::$hooks['wpcy_woocommerce_detected'] = array(
			static function (): bool {
				return true;
			},
		);

		$wc_html = $this->render_page( 'wpcy-connect', Defaults::settings() );
		$this->assertStringContainsString( 'WooCommerce 专项优化', $wc_html );
		$this->assertStringContainsString( 'data-wpcy-wc-card="1"', $wc_html );
		$this->assertStringContainsString( '支付网关与结账页零干扰保护', $wc_html );
		$this->assertStringContainsString( 'name="wc_payment_bypass"', $wc_html );
		$this->assertStringContainsString( 'IP 地理位置检测加速', $wc_html );
		$this->assertStringContainsString( 'name="wc_geoip_accel"', $wc_html );
		$this->assertStringContainsString( '跳过 WooCommerce 后台海外营销与推送', $wc_html );
		$this->assertStringContainsString( 'name="wc_block_admin_noise"', $wc_html );
		$this->assertStringNotContainsString( 'style="', $wc_html );
	}

	/**
	 * DocumentWriter persists captcha and woocommerce manual toggles and resets them on profile defaults apply.
	 */
	public function test_document_writer_persists_and_resets_captcha_and_woocommerce(): void {
		$repo   = new Repository();
		$writer = new DocumentWriter( $repo );

		$res = $writer->put(
			'wpcy_settings',
			Defaults::settings(),
			array(
				'connectivity' => array(
					'auto_recommend' => false,
					'captcha'        => 'off',
					'woocommerce'    => array(
						'payment_bypass'    => true,
						'geoip_accel'       => false,
						'block_admin_noise' => false,
					),
				),
			)
		);
		$this->assertTrue( $res );
		$saved = $repo->all();
		$this->assertSame( 'off', $saved['connectivity']['captcha'] );
		$this->assertFalse( $saved['connectivity']['woocommerce']['geoip_accel'] );
		$this->assertFalse( $saved['connectivity']['woocommerce']['block_admin_noise'] );

		// Switching back to domestic with apply_defaults restores profile defaults cleanly.
		$reset = $writer->put(
			'wpcy_settings',
			$saved,
			array(
				'profile'        => 'domestic',
				'apply_defaults' => true,
				'connectivity'   => array(
					'auto_recommend' => true,
					'captcha'        => 'off',
				),
			)
		);
		$this->assertTrue( $reset );
		$after = $repo->all();
		$this->assertSame( 'recaptcha_net', $after['connectivity']['captcha'] );
		$this->assertTrue( $after['connectivity']['woocommerce']['geoip_accel'] );
		$this->assertTrue( $after['connectivity']['woocommerce']['block_admin_noise'] );
	}
}
