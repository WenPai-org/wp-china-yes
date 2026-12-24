<?php
/**
 * Unit tests for CaptchaModule (official recaptcha.net routing & WPCaptcha handover).
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Connectivity\Captcha;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Profile;
use WenPai\ChinaYes\Connectivity\Captcha\CaptchaModule;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Tests\Unit\Connectivity\HookStore;
use WenPai\ChinaYes\Tests\Unit\Connectivity\MapConfig;

require_once dirname( __DIR__ ) . '/wp-hook-stubs.php';

/**
 * Verifies script_loader_src, wp_resource_hints, HTML rewrite, siteverify routing,
 * companion yield, offline mode, and crossborder defaults.
 */
class CaptchaModuleTest extends TestCase {

	/**
	 * Reset hook store before each test.
	 */
	protected function setUp(): void {
		parent::setUp();
		HookStore::reset();
	}

	/**
	 * Script src filter rewrites google.com/recaptcha URLs to www.recaptcha.net while keeping path and query.
	 */
	public function test_script_loader_src_rewrites_only_google_recaptcha(): void {
		$module = new CaptchaModule(
			new MapConfig( array( 'connectivity.captcha' => 'recaptcha_net' ) )
		);

		$this->assertSame(
			'https://www.recaptcha.net/recaptcha/api.js?render=6LcTestKey&hl=zh-CN',
			$module->filter_script_src( 'https://www.google.com/recaptcha/api.js?render=6LcTestKey&hl=zh-CN' )
		);
		$this->assertSame(
			'https://www.recaptcha.net/recaptcha/enterprise.js?render=ent123',
			$module->filter_script_src( 'https://google.com/recaptcha/enterprise.js?render=ent123' )
		);
		$this->assertSame(
			'https://www.recaptcha.net/recaptcha/api.js?ver=1.0',
			$module->filter_script_src( '//www.google.com/recaptcha/api.js?ver=1.0' )
		);

		// Non-recaptcha Google URLs, gstatic, Turnstile, and payment scripts stay untouched.
		$untouched = array(
			'https://www.google.com/maps/api/js?key=abc',
			'https://www.google.com/analytics.js',
			'https://www.gstatic.com/recaptcha/releases/abc/recaptcha__zh_cn.js',
			'https://challenges.cloudflare.com/turnstile/v0/api.js',
			'https://js.stripe.com/v3/',
		);
		foreach ( $untouched as $url ) {
			$this->assertSame( $url, $module->filter_script_src( $url ), 'Must not alter: ' . $url );
		}
	}

	/**
	 * Resource hints rewrite google.com/recaptcha preconnect hints to www.recaptcha.net without touching others.
	 */
	public function test_resource_hints_rewrites_recaptcha_preconnect(): void {
		$module = new CaptchaModule(
			new MapConfig( array( 'connectivity.captcha' => 'recaptcha_net' ) )
		);

		$hints = array(
			'https://www.google.com/recaptcha',
			array(
				'href'        => 'https://google.com/recaptcha/api.js',
				'crossorigin' => 'anonymous',
			),
			'https://www.google.com',
			'https://www.gstatic.com/recaptcha/',
		);

		$out = $module->filter_resource_hints( $hints, 'preconnect' );
		$this->assertSame( 'https://www.recaptcha.net', $out[0] );
		$this->assertSame( 'https://www.recaptcha.net', $out[1]['href'] );
		$this->assertSame( 'anonymous', $out[1]['crossorigin'] );
		$this->assertSame( 'https://www.google.com', $out[2] );
		$this->assertSame( 'https://www.gstatic.com/recaptcha/', $out[3] );

		$preload = $module->filter_resource_hints( array( 'https://www.google.com/recaptcha/api.js?render=1' ), 'preload' );
		$this->assertSame( 'https://www.recaptcha.net/recaptcha/api.js?render=1', $preload[0] );
	}

	/**
	 * Safe HTML rewrite swaps hardcoded <script src> tags from form builders and leaves non-script / JSON / gstatic alone.
	 */
	public function test_html_rewrite_targets_only_recaptcha_script_tags(): void {
		$module = new CaptchaModule(
			new MapConfig( array( 'connectivity.captcha' => 'recaptcha_net' ) )
		);

		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- HTML fixture string under test.
		$html = '<!doctype html><html><head>'
			. '<script async defer src="https://www.google.com/recaptcha/api.js?render=explicit"></script>'
			. '<script id="cf7-recaptcha" src=\'https://google.com/recaptcha/enterprise.js?hl=zh\'></script>'
			. '<script src="https://www.gstatic.com/recaptcha/releases/v1/recaptcha.js"></script>'
			. '<script src="https://www.google.com/maps/api/js"></script>'
			. '</head><body><a href="https://www.google.com/recaptcha/about/">About</a></body></html>';

		$out = $module->rewrite_html( $html );
		$this->assertStringContainsString( 'src="https://www.recaptcha.net/recaptcha/api.js?render=explicit"', $out );
		$this->assertStringContainsString( "src='https://www.recaptcha.net/recaptcha/enterprise.js?hl=zh'", $out );
		$this->assertStringContainsString( 'src="https://www.gstatic.com/recaptcha/releases/v1/recaptcha.js"', $out );
		$this->assertStringContainsString( 'src="https://www.google.com/maps/api/js"', $out );
		$this->assertStringContainsString( 'href="https://www.google.com/recaptcha/about/"', $out );

		// JSON payloads must never be altered even if they contain the substring.
		$json = '{"script":"<script src=\\"https://www.google.com/recaptcha/api.js\\"></script>"}';
		$this->assertSame( $json, $module->rewrite_html( $json ) );
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript
	}

	/**
	 * Outbound server-side siteverify requests are routed to www.recaptcha.net with body preserved.
	 */
	public function test_siteverify_http_routing_rewrites_and_preserves_payload(): void {
		$captured = array();
		$module   = new CaptchaModule(
			new MapConfig( array( 'connectivity.captcha' => 'recaptcha_net' ) ),
			static function ( string $url, array $args ) use ( &$captured ): array {
				$captured = array(
					'url'  => $url,
					'args' => $args,
				);
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => '{"success":true}',
				);
			}
		);

		$args = array(
			'method' => 'POST',
			'body'   => array(
				'secret'   => 'sec_test',
				'response' => 'tok_test',
			),
		);

		$res = $module->filter_siteverify_request( false, $args, 'https://www.google.com/recaptcha/api/siteverify' );
		$this->assertIsArray( $res );
		$this->assertSame( 'https://www.recaptcha.net/recaptcha/api/siteverify', $captured['url'] );
		$this->assertSame( 'https://www.recaptcha.net/recaptcha/api/siteverify', $module->last_request_url() );
		$this->assertSame( 'tok_test', $captured['args']['body']['response'] );
		$this->assertTrue( $captured['args']['sslverify'] );

		// Apex google.com/recaptcha/api/siteverify is also rewritten.
		$captured = array();
		$module->filter_siteverify_request( false, $args, 'https://google.com/recaptcha/api/siteverify?v=3' );
		$this->assertSame( 'https://www.recaptcha.net/recaptcha/api/siteverify?v=3', $captured['url'] );

		// Non-siteverify URLs pass through untouched.
		$captured = array();
		$pass     = $module->filter_siteverify_request( false, $args, 'https://www.google.com/robots.txt' );
		$this->assertFalse( $pass );
		$this->assertSame( array(), $captured );
	}

	/**
	 * Crossborder default is off, recovery mode disables module, and register() binds expected hooks.
	 */
	public function test_enabled_gates_crossborder_recovery_and_registers_hooks(): void {
		$env = new Environment( Environment::FRONTEND, true );

		$cross = Profile::apply_defaults( 'crossborder' );
		$this->assertSame( 'off', $cross['connectivity']['captcha'] );

		$off_cfg = new MapConfig( array( 'connectivity.captcha' => $cross['connectivity']['captcha'] ) );
		$off_mod = new CaptchaModule( $off_cfg );
		$this->assertFalse( $off_mod->enabled( $off_cfg, $env ) );

		$rec_cfg = new MapConfig(
			array(
				'connectivity.captcha' => 'recaptcha_net',
				'recovery_mode'        => true,
			)
		);
		$rec_mod = new CaptchaModule( $rec_cfg );
		$this->assertFalse( $rec_mod->enabled( $rec_cfg, $env ) );

		$on_cfg = new MapConfig( array( 'connectivity.captcha' => 'recaptcha_net' ) );
		$on_mod = new CaptchaModule( $on_cfg );
		$this->assertTrue( $on_mod->enabled( $on_cfg, $env ) );

		$on_mod->register();
		$this->assertArrayHasKey( 'script_loader_src', HookStore::$hooks );
		$this->assertArrayHasKey( 'wp_resource_hints', HookStore::$hooks );
		$this->assertArrayHasKey( 'pre_http_request', HookStore::$hooks );
		$this->assertArrayHasKey( 'template_redirect', HookStore::$hooks );
		$this->assertArrayHasKey( 'login_init', HookStore::$hooks );
	}

	/**
	 * Active WPCaptcha (无言核验) companion causes complete yield.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_yields_completely_when_wpcaptcha_companion_is_active(): void {
		define( 'WPCAPTCHA_VERSION', '1.2.0' );

		$cfg    = new MapConfig( array( 'connectivity.captcha' => 'recaptcha_net' ) );
		$module = new CaptchaModule( $cfg );

		$this->assertFalse( $module->enabled( $cfg, new Environment( Environment::FRONTEND, true ) ) );
		$url = 'https://www.google.com/recaptcha/api.js?render=abc';
		$this->assertSame( $url, $module->filter_script_src( $url ) );
		$this->assertFalse( $module->filter_siteverify_request( false, array(), 'https://www.google.com/recaptcha/api/siteverify' ) );
	}

	/**
	 * WENPAI_OFFLINE_MODE disables CaptchaModule completely.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disabled_in_offline_mode(): void {
		define( 'WENPAI_OFFLINE_MODE', true );

		$cfg    = new MapConfig( array( 'connectivity.captcha' => 'recaptcha_net' ) );
		$module = new CaptchaModule( $cfg );

		$this->assertFalse( $module->enabled( $cfg, new Environment( Environment::FRONTEND, true ) ) );
		$url = 'https://www.google.com/recaptcha/api.js';
		$this->assertSame( $url, $module->filter_script_src( $url ) );
		$this->assertFalse( $module->filter_siteverify_request( false, array(), 'https://www.google.com/recaptcha/api/siteverify' ) );
	}
}
