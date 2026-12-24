<?php
/**
 * Unit tests for WooCommerceModule and PaymentBypass.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Connectivity\WooCommerce;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Connectivity\Captcha\CaptchaModule;
use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Connectivity\PublicAssets\AssetMap;
use WenPai\ChinaYes\Connectivity\PublicAssets\PublicAssetsModule;
use WenPai\ChinaYes\Connectivity\WooCommerce\PaymentBypass;
use WenPai\ChinaYes\Connectivity\WooCommerce\WooCommerceModule;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Tests\Unit\Connectivity\HookStore;
use WenPai\ChinaYes\Tests\Unit\Connectivity\MapConfig;

require_once dirname( __DIR__ ) . '/wp-hook-stubs.php';

/**
 * Verifies 16 payment domains hard-bypass, wc-api/wc-ajax/REST skip, GeoIP edge headers,
 * private IP skip, hashed transient caching, domestic API fallback, and admin noise filters.
 */
class WooCommerceModuleTest extends TestCase {

	/**
	 * Saved superglobals restored after each test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_server = array();

	/**
	 * Saved $_GET superglobal restored after each test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_get = array();

	/**
	 * Snapshot superglobals and reset hooks.
	 */
	protected function setUp(): void {
		parent::setUp();
		HookStore::reset();
		$this->saved_server = $_SERVER;
		$this->saved_get    = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- snapshot superglobal for test teardown.
	}

	/**
	 * Restore superglobals cleanly.
	 */
	protected function tearDown(): void {
		$_SERVER = $this->saved_server;
		$_GET    = $this->saved_get;
		HookStore::reset();
		parent::tearDown();
	}

	/**
	 * All 16 global payment & 3DS domains are recognized and never altered by PublicAssets or Captcha.
	 */
	public function test_all_sixteen_payment_domains_are_protected(): void {
		$this->assertCount( 16, PaymentBypass::PAYMENT_DOMAINS );

		$cfg    = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'google_fonts', 'google_ajax', 'cdnjs', 'jsdelivr', 'emoji' ),
					'scope' => 'both',
				),
				'connectivity.captcha'       => 'recaptcha_net',
			)
		);
		$assets = new PublicAssetsModule( $cfg, new AssetMap(), new MirrorHealth() );
		$cap    = new CaptchaModule( $cfg );

		foreach ( PaymentBypass::PAYMENT_DOMAINS as $domain ) {
			$url = 'https://' . $domain . '/sdk/v3/checkout.js?key=test';
			$this->assertTrue( PaymentBypass::is_payment_host( $domain ), 'Expected payment host: ' . $domain );
			$this->assertTrue( PaymentBypass::is_payment_url( $url ), 'Expected payment URL: ' . $url );
			$this->assertSame( $url, $assets->rewrite( $url ), 'PublicAssets must not alter: ' . $url );
			$this->assertSame( $url, $cap->filter_script_src( $url ), 'Captcha must not alter: ' . $url );
		}

		$this->assertFalse( PaymentBypass::is_payment_url( 'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js' ) );
	}

	/**
	 * Requests to wc-api webhooks, wc-ajax endpoints, and /wp-json/wc/ Store/REST APIs bypass rewriting.
	 */
	public function test_wc_api_ajax_and_store_rest_requests_bypass_rewrites(): void {
		$cfg = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'cdnjs' ),
					'scope' => 'both',
				),
				'connectivity.woocommerce'   => array(
					'payment_bypass' => true,
				),
			)
		);

		$this->assertFalse( PaymentBypass::is_wc_api_or_ajax_request( '/shop/product-a/' ) );
		$this->assertTrue( PaymentBypass::is_wc_api_or_ajax_request( '/wp-json/wc/store/v1/checkout' ) );
		$this->assertTrue( PaymentBypass::is_wc_api_or_ajax_request( '/index.php?rest_route=/wc/v3/orders' ) );
		$this->assertTrue( PaymentBypass::is_wc_api_or_ajax_request( '/wc-api/WC_Gateway_Stripe/' ) );

		// $_GET['wc-api'] triggers bypass and causes PublicAssetsModule::rewrite to return origin URL.
		$_GET['wc-api'] = 'WC_Gateway_Stripe';
		$this->assertTrue( PaymentBypass::is_wc_api_or_ajax_request( '/' ) );
		$this->assertTrue( PaymentBypass::should_bypass_frontend_rewrite( $cfg, '/' ) );

		$assets = new PublicAssetsModule( $cfg, new AssetMap(), new MirrorHealth() );
		$cdn    = 'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js';
		$this->assertSame( $cdn, $assets->rewrite( $cdn ) );

		unset( $_GET['wc-api'] );
		$_GET['wc-ajax'] = 'checkout';
		$this->assertTrue( PaymentBypass::is_wc_api_or_ajax_request( '/' ) );
		$this->assertSame( $cdn, $assets->rewrite( $cdn ) );
	}

	/**
	 * Checkout pages bypass frontend rewrites when payment_bypass is enabled.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_checkout_page_bypasses_frontend_rewrite_when_enabled(): void {
		eval( 'function is_checkout() { return true; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- isolated test stub in separate process.

		$cfg_on  = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'cdnjs' ),
					'scope' => 'both',
				),
				'connectivity.woocommerce'   => array( 'payment_bypass' => true ),
			)
		);
		$cfg_off = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'cdnjs' ),
					'scope' => 'both',
				),
				'connectivity.woocommerce'   => array( 'payment_bypass' => false ),
			)
		);

		$this->assertTrue( PaymentBypass::should_bypass_frontend_rewrite( $cfg_on, '/checkout/' ) );
		$this->assertFalse( PaymentBypass::should_bypass_frontend_rewrite( $cfg_off, '/checkout/' ) );

		$cdn    = 'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js';
		$assets = new PublicAssetsModule( $cfg_on, new AssetMap(), new MirrorHealth() );
		$this->assertSame( $cdn, $assets->rewrite( $cdn ) );
	}

	/**
	 * GeoIP reads 0ms edge headers (CF-IPCountry, X-Geo-Country, EO-Client-Country), ignores XX/T1,
	 * skips private/reserved IPs, and uses 24h hashed-IP transient caching without storing raw IP.
	 */
	public function test_geoip_edge_headers_private_ip_skip_and_hashed_cache(): void {
		$cfg = new MapConfig(
			array(
				'profile'                  => 'domestic',
				'connectivity.woocommerce' => array(
					'payment_bypass'    => true,
					'geoip_accel'       => true,
					'block_admin_noise' => true,
				),
			)
		);
		$mod = new WooCommerceModule( $cfg );

		// 1. CF-IPCountry resolves immediately at 0ms.
		$_SERVER['HTTP_CF_IPCOUNTRY'] = 'us';
		$this->assertSame( 'US', $mod->filter_geolocate_ip( false, '8.8.8.8' ) );

		// 2. Private / loopback / reserved IPs are always skipped even if edge headers exist.
		foreach ( array( '127.0.0.1', '10.0.0.5', '192.168.1.20', '172.16.0.2', '::1' ) as $priv ) {
			$this->assertFalse( WooCommerceModule::is_public_ip( $priv ) );
			$this->assertFalse( $mod->filter_geolocate_ip( false, $priv ), 'Must skip private IP: ' . $priv );
		}

		// 3. XX / T1 sentinels are ignored and fall through to X-Geo-Country / EO-Client-Country.
		$_SERVER['HTTP_CF_IPCOUNTRY']      = 'XX';
		$_SERVER['HTTP_X_GEO_COUNTRY']     = 'T1';
		$_SERVER['HTTP_EO_CLIENT_COUNTRY'] = 'CN';
		$this->assertSame( 'CN', $mod->filter_geolocate_ip( false, '1.1.1.1' ) );

		unset( $_SERVER['HTTP_CF_IPCOUNTRY'], $_SERVER['HTTP_X_GEO_COUNTRY'], $_SERVER['HTTP_EO_CLIENT_COUNTRY'] );

		// 4. Hashed-IP transient key never stores the raw IP and resolves from cache.
		$ip  = '203.0.114.42';
		$key = WooCommerceModule::geoip_cache_key( $ip );
		$this->assertStringStartsWith( 'wpcy_geoip_', $key );
		$this->assertSame( strlen( 'wpcy_geoip_' ) + 16, strlen( $key ) );
		$this->assertStringNotContainsString( '203', $key );
		$this->assertStringNotContainsString( '114', $key );

		$this->assertFalse( $mod->filter_geolocate_ip( false, $ip ) );

		// Parsing domestic API response caches country under hashed key for subsequent calls.
		$parsed = $mod->parse_domestic_geoip_response( '', '{"country_code":"JP","ip":"203.0.114.42"}' );
		$this->assertSame( 'JP', $parsed );
		$this->assertSame( 'JP', HookStore::$transients[ $key ] );
		$this->assertSame( 'JP', $mod->filter_geolocate_ip( false, $ip ) );
	}

	/**
	 * Domestic & mixed profiles prepend fast domestic GeoIP API with 2s timeout cap; crossborder keeps upstream direct.
	 */
	public function test_geoip_api_fallback_respects_profile_and_caps_timeout(): void {
		$upstream = array(
			'ipinfo.io'  => 'https://ipinfo.io/%s/json',
			'ip-api.com' => 'http://ip-api.com/json/%s',
		);

		$dom_mod = new WooCommerceModule( new MapConfig( array( 'profile' => 'domestic' ) ) );
		$dom_out = $dom_mod->filter_geoip_apis( $upstream );
		$keys    = array_keys( $dom_out );
		$this->assertSame( 'wpcy_ipsb', $keys[0] );
		$this->assertArrayHasKey( 'ipinfo.io', $dom_out );
		$this->assertArrayHasKey( 'ip-api.com', $dom_out );

		$capped = $dom_mod->cap_geoip_api_timeout( array( 'timeout' => 15 ), 'https://api.ip.sb/geoip/1.1.1.1' );
		$this->assertSame( 2.0, $capped['timeout'] );

		$other = $dom_mod->cap_geoip_api_timeout( array( 'timeout' => 15 ), 'https://example.com/api' );
		$this->assertSame( 15, $other['timeout'] );

		$cb_mod = new WooCommerceModule( new MapConfig( array( 'profile' => 'crossborder' ) ) );
		$this->assertSame( $upstream, $cb_mod->filter_geoip_apis( $upstream ) );
	}

	/**
	 * Admin noise blocker suppresses marketplace/remote-inbox without touching core commerce features,
	 * and module stays completely inactive when WooCommerce is absent.
	 */
	public function test_admin_noise_filters_and_conditional_activation(): void {
		$cfg = new MapConfig(
			array(
				'profile'                  => 'domestic',
				'connectivity.woocommerce' => array(
					'payment_bypass'    => true,
					'geoip_accel'       => true,
					'block_admin_noise' => true,
				),
			)
		);
		$mod = new WooCommerceModule( $cfg );
		$env = new Environment( Environment::ADMIN, true );

		// Inactive when WooCommerce is not detected -> zero overhead.
		$this->assertFalse( WooCommerceModule::is_woocommerce_active() );
		$this->assertFalse( $mod->enabled( $cfg, $env ) );

		// Activate via detection filter.
		HookStore::$hooks['wpcy_woocommerce_detected'][] = static function (): bool {
			return true;
		};
		$this->assertTrue( WooCommerceModule::is_woocommerce_active() );
		$this->assertTrue( $mod->enabled( $cfg, $env ) );

		$mod->register();
		$this->assertArrayHasKey( 'woocommerce_geolocate_ip', HookStore::$hooks );
		$this->assertArrayHasKey( 'woocommerce_geolocation_geoip_apis', HookStore::$hooks );
		$this->assertArrayHasKey( 'woocommerce_allow_marketplace_suggestions', HookStore::$hooks );
		$this->assertArrayHasKey( 'woocommerce_show_marketplace_suggestions', HookStore::$hooks );
		$this->assertArrayHasKey( 'woocommerce_helper_suppress_admin_notices', HookStore::$hooks );
		$this->assertArrayHasKey( 'woocommerce_admin_features', HookStore::$hooks );

		$this->assertFalse( apply_filters( 'woocommerce_allow_marketplace_suggestions', true ) );
		$this->assertFalse( apply_filters( 'woocommerce_show_marketplace_suggestions', true ) );
		$this->assertTrue( apply_filters( 'woocommerce_helper_suppress_admin_notices', false ) );

		$features = array(
			'analytics',
			'remote-inbox-notifications',
			'homescreen',
			'marketing',
			'orders',
			'payments',
		);
		$filtered = apply_filters( 'woocommerce_admin_features', $features );
		$this->assertSame( array( 'analytics', 'homescreen', 'orders', 'payments' ), $filtered );
	}
}
