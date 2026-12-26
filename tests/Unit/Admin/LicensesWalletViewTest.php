<?php
/**
 * Tests for the calm Passport balance & recharge card redemption section in LicensesView.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\Views\LicensesView;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningModule;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies visibility gating, balance breakdown rendering, and WhiteLabel suppression.
 */
class LicensesWalletViewTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * Unbound sites hide the wallet & redemption card completely.
	 */
	public function test_wallet_card_hidden_when_site_is_unbound(): void {
		$html = $this->render_page( 'wpcy-licenses' );
		$this->assertStringContainsString( 'data-wpcy-licenses-passport="1"', $html );
		$this->assertStringContainsString( '绑定本站', $html );
		$this->assertStringNotContainsString( 'data-wpcy-wallet-card="1"', $html );
		$this->assertStringNotContainsString( '通行证余额与充值卡核销', $html );
		$this->assertStringNotContainsString( 'style="', $html );
	}

	/**
	 * Bound sites display calm balance breakdown, quick topup link, and inline redemption disclosure.
	 */
	public function test_wallet_card_renders_on_bound_site_and_hides_under_whitelabel(): void {
		update_option(
			Schema::SITE_IDENTITY,
			array(
				'schema_version' => 1,
				'site_uuid'      => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
				'binding'        => array(
					'status'    => 'bound',
					'site_hash' => 'site_hash_wallet_01',
				),
			),
			false
		);
		update_option(
			ServiceProvisioningModule::WALLET_CACHE_OPTION,
			array(
				'account_label' => '文派站点账号',
				'wallet_status' => array(
					'configured'            => true,
					'balance'               => 19500,
					'available_for_service' => 19500,
					'breakdown'             => array(
						'cash'         => 14500,
						'gift'         => 0,
						'scoped_promo' => 5000,
					),
					'status'                => 'healthy',
					'topup_url'             => ServiceProvisioningModule::DEFAULT_TOPUP_URL . '?pack=20000',
				),
			),
			false
		);

		$bound_html = $this->render_page( 'wpcy-licenses' );
		$this->assertStringContainsString( 'data-wpcy-wallet-card="1"', $bound_html );
		$this->assertStringContainsString( '通行证余额与充值卡核销', $bound_html );
		$this->assertStringContainsString( '可用总积分', $bound_html );
		$this->assertStringContainsString( '19,500', $bound_html );
		$this->assertStringContainsString( '定向体验 5,000', $bound_html );
		$this->assertStringContainsString( '通用实付 14,500', $bound_html );
		$this->assertStringContainsString( ServiceProvisioningModule::DEFAULT_TOPUP_URL, $bound_html );
		$this->assertStringContainsString( 'pack=20000', $bound_html );
		$this->assertStringContainsString( 'site_uuid=aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $bound_html );
		$this->assertStringContainsString( '快捷充值', $bound_html );
		$this->assertStringContainsString( '核销充值卡', $bound_html );
		$this->assertStringContainsString( 'data-wpcy-wallet-redeem-form="1"', $bound_html );
		$this->assertStringNotContainsString( 'style="', $bound_html );

		// Non-allowlisted host in `topup_url` falls back to canonical checkout + `site_uuid`.
		update_option(
			ServiceProvisioningModule::WALLET_CACHE_OPTION,
			array(
				'wallet_status' => array(
					'configured'            => true,
					'balance'               => 1000,
					'available_for_service' => 1000,
					'topup_url'             => 'https://example.com/x',
				),
			),
			false
		);
		$fallback_html = $this->render_page( 'wpcy-licenses' );
		$this->assertStringNotContainsString( 'example.com/x', $fallback_html );
		$this->assertStringContainsString( ServiceProvisioningModule::DEFAULT_TOPUP_URL, $fallback_html );
		$this->assertStringContainsString( 'site_uuid=aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $fallback_html );

		// White-Label with hide_links suppresses the official wallet card completely.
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
		$wl_html = $this->render_page(
			'wpcy-licenses',
			array(
				'admin' => array(
					'whitelabel' => array(
						'enabled'    => true,
						'brand_name' => '星云建站',
						'hide_links' => true,
					),
				),
			)
		);
		$this->assertStringNotContainsString( 'data-wpcy-wallet-card="1"', $wl_html );
		$this->assertStringNotContainsString( ServiceProvisioningModule::DEFAULT_TOPUP_URL, $wl_html );
	}

	/**
	 * P1-5: When `WPCY_WHITELABEL` is enabled and the site is unbound, `LicensesView`
	 * hides the official「绑定本站」action button and「文派通行证」onboarding row.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_p1_5_whitelabel_constant_hides_bind_button_and_passport_prompt_when_unbound(): void {
		define( 'WPCY_WHITELABEL', true );

		$html = $this->render_page( 'wpcy-licenses' );
		$this->assertStringNotContainsString( '绑定本站', $html );
		$this->assertStringNotContainsString( 'data-wpcy-action="bind"', $html );
		$this->assertStringNotContainsString( '文派通行证', $html );
	}

	/**
	 * P2 UX: Failed binding status always explains why and how to recover, even when last_error_message is empty.
	 */
	public function test_failed_binding_renders_error_message_or_helpful_fallback_hint(): void {
		update_option(
			Schema::SITE_IDENTITY,
			array(
				'schema_version' => 1,
				'site_uuid'      => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
				'binding'        => array(
					'status' => 'failed',
				),
			),
			false
		);

		$fallback_html = $this->render_page( 'wpcy-licenses' );
		$this->assertStringContainsString( '绑定失败', $fallback_html );
		$this->assertStringContainsString( '上次站点连接未完成', $fallback_html );
		$this->assertStringContainsString( 'data-wpcy-failed-fallback=', $fallback_html );
		$this->assertStringNotContainsString( "\u{2014}\u{2014}", $fallback_html );

		update_option(
			Schema::SITE_IDENTITY,
			array(
				'schema_version' => 1,
				'site_uuid'      => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
				'binding'        => array(
					'status'             => 'failed',
					'last_error_message' => '回调校验超时，请检查站点防火墙。',
				),
			),
			false
		);

		$explicit_html = $this->render_page( 'wpcy-licenses' );
		$this->assertStringContainsString( '绑定失败', $explicit_html );
		$this->assertStringContainsString( '回调校验超时，请检查站点防火墙。', $explicit_html );

		$local_hint  = LicensesView::failed_binding_fallback_hint( 'http://localhost:8910' );
		$public_hint = LicensesView::failed_binding_fallback_hint( 'https://site.wenpai.org' );
		$this->assertStringContainsString( '本地或内网环境', $local_hint );
		$this->assertStringContainsString( '点击「绑定本站」重试', $public_hint );
	}
}
