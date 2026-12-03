<?php
/**
 * Bridge contract security, token, sandbox, and mock-app fixture tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Apps;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Apps\Bridge;
use WenPai\ChinaYes\Apps\CachedEntitlements;
use WenPai\ChinaYes\Apps\EntitlementsClient;
use WenPai\ChinaYes\Apps\Registry;
use WenPai\ChinaYes\Tests\Unit\Support\LegacyFixtureKey;

require_once __DIR__ . '/wp-apps-stubs.php';
require_once __DIR__ . '/BridgeContractEventTrait.php';

/**
 * Spec §3 / §3.1 / §3.1a security, sandbox, and static-contract checks.
 */
class BridgeContractSecurityTest extends TestCase {

	use BridgeContractEventTrait;

	/**
	 * Ready is the only tool message that does not need a session_token.
	 */
	public function test_ready_without_session_token_is_allowed() {
		$event = $this->event( 'ready' );
		$this->assertArrayNotHasKey( 'session_token', $event['data'] );
		$out = Bridge::classify( $event );
		$this->assertSame( 'init', $out['action'] );
	}

	/**
	 * A second ready after init is discarded; the host must not re-issue the token.
	 */
	public function test_second_ready_after_init_is_discarded() {
		$event = $this->event( 'ready', array(), '', true );
		$out   = Bridge::classify( $event );
		$this->assertSame( 'discard', $out['action'] );
	}

	/**
	 * Opaque sandbox origin still "null", iframe source, no token: session invalid.
	 *
	 * Simulates a unique-origin sandbox navigating to a third-party page.
	 * event.source stays the iframe WindowProxy; origin does not change.
	 */
	public function test_null_origin_iframe_source_without_token_is_rejected() {
		$event           = $this->event(
			'data.set',
			array(
				'key'   => 'hack',
				'value' => 1,
			),
			'req-nav',
			true
		);
		$event['origin'] = 'null';
		unset( $event['data']['session_token'] );
		$event['source_is_iframe'] = true;
		$event['source_is_parent'] = false;
		$out                       = Bridge::classify( $event );
		$this->assertSame( 'error', $out['action'] );
		$this->assertSame( Bridge::ERR_SESSION_INVALID, $out['code'] );
		$this->assertSame( 'req-nav', $out['request_id'] );
	}

	/**
	 * Same iframe source, origin flipped to a third party, no token: rejected.
	 *
	 * Simulates the tool page navigating away. Origin check fires first.
	 */
	public function test_same_source_third_party_origin_without_token_is_rejected() {
		$event           = $this->event(
			'data.set',
			array(
				'key'   => 'hack',
				'value' => 1,
			),
			'req-nav',
			true
		);
		$event['origin'] = 'https://third-party.example';
		unset( $event['data']['session_token'] );
		$event['source_is_iframe'] = true;
		$event['source_is_parent'] = false;
		$out                       = Bridge::classify( $event );
		$this->assertSame( 'error', $out['action'] );
		$this->assertSame( Bridge::ERR_ORIGIN_MISMATCH, $out['code'] );
	}

	/**
	 * Host JS accepts opaque sandbox origin ("null") only after source is the iframe.
	 */
	public function test_host_js_accepts_opaque_sandbox_origin_via_source() {
		$js = file_get_contents( dirname( __DIR__, 3 ) . '/assets/js/wpcy-apps-bridge.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source.
		$this->assertNotFalse( $js );
		$this->assertNotFalse( strpos( $js, "origin === 'null'" ) );
		$this->assertNotFalse( strpos( $js, 'function originAllowed' ) );
		$this->assertNotFalse( strpos( $js, 'source === iframe.contentWindow' ) );
		$this->assertNotFalse( strpos( $js, "postMessage( message, '*' )" ) );
	}

	/**
	 * Undeclared data.set is wpcy_apps_forbidden_permission.
	 */
	public function test_undeclared_data_set_is_forbidden() {
		$event                = $this->event(
			'data.set',
			array(
				'key'   => 'smoke',
				'value' => 1,
			),
			'r',
			true
		);
		$event['permissions'] = array( 'data:read' );
		$out                  = Bridge::classify( $event );
		$this->assertSame( 'error', $out['action'] );
		$this->assertSame( Bridge::ERR_FORBIDDEN, $out['code'] );
	}

	/**
	 * Write types never auto-retry.
	 */
	public function test_write_types_do_not_retry() {
		$this->assertTrue( Bridge::is_write_type( 'data.set' ) );
		$this->assertTrue( Bridge::is_write_type( 'data.delete' ) );
		$this->assertTrue( Bridge::is_write_type( 'go.open' ) );
		$this->assertFalse( Bridge::is_write_type( 'data.get' ) );
	}

	/**
	 * REST timeout constant is 10s. Resize debounce is 200ms.
	 */
	public function test_timeout_and_debounce_constants() {
		$this->assertSame( 10000, Bridge::HOST_TIMEOUT_MS );
		$this->assertSame( 200, Bridge::RESIZE_DEBOUNCE_MS );
		$this->assertSame( 'wpcy_apps_host_timeout', Bridge::ERR_HOST_TIMEOUT );
		$this->assertSame( 'wpcy_apps_session_invalid', Bridge::ERR_SESSION_INVALID );
	}

	/**
	 * Iframe sandbox has no allow-same-origin.
	 */
	public function test_iframe_sandbox_has_no_same_origin() {
		$this->assertSame( 'allow-scripts allow-forms', Bridge::IFRAME_SANDBOX );
		$this->assertSame( 'allow-scripts allow-forms', Registry::iframe_sandbox() );
		$this->assertFalse( strpos( Bridge::IFRAME_SANDBOX, 'allow-same-origin' ) );
		$this->assertSame( 'strict-origin', Bridge::IFRAME_REFERRERPOLICY );
	}

	/**
	 * Origin from entry_url.
	 */
	public function test_origin_from_entry_url() {
		$this->assertSame(
			'https://apps.wpcy.com',
			Bridge::origin_from_entry_url( 'https://apps.wpcy.com/mock-app/' )
		);
	}

	/**
	 * Signed mock-app manifest verifies.
	 */
	public function test_mock_app_manifest_verifies() {
		$path = dirname( __DIR__, 2 ) . '/fixtures/mock-app/manifest.json';
		$this->assertFileExists( $path );
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$doc = json_decode( (string) $raw, true );
		$this->assertIsArray( $doc );
		$this->assertTrue( LegacyFixtureKey::verifier()->verify( $doc ) );
		$this->assertSame( 'mock-app', $doc['id'] );
	}

	/**
	 * Mock tool page runs the smoke sequence in order.
	 */
	public function test_mock_app_page_runs_sequence() {
		$path = dirname( __DIR__, 2 ) . '/fixtures/mock-app/index.html';
		$html = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$this->assertNotFalse( $html );
		$this->assertNotFalse( strpos( $html, 'id="log"' ) );
		foreach ( array( 'ready', 'context.get', 'data.set', 'data.get', 'data.delete', 'entitlement.get', 'go.open', 'resize' ) as $type ) {
			$this->assertNotFalse( strpos( $html, $type ), $type );
		}
		$this->assertNotFalse( strpos( $html, 'smoke' ) );
		$this->assertNotFalse( strpos( $html, 'height: 320' ) );
		$this->assertNotFalse( strpos( $html, 'session_token' ) );
		$this->assertNotFalse( strpos( $html, 'send-bad-token' ) );
		$this->assertNotFalse( strpos( $html, 'bad_token' ) );
	}

	/**
	 * Host JS never copies a REST nonce into an envelope.
	 */
	public function test_host_js_does_not_put_nonce_in_envelope() {
		$js = file_get_contents( dirname( __DIR__, 3 ) . '/assets/js/wpcy-apps-bridge.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source.
		$this->assertNotFalse( $js );
		$this->assertSame( 0, preg_match( '/\\bnonce\\b/', $js ) );
		$this->assertSame( 0, preg_match( '/window\.top/', $js ) );
		$this->assertSame( 0, preg_match( '/window\.parent\.postMessage/', $js ) );
		$this->assertNotFalse( strpos( $js, 'allow-scripts allow-forms' ) );
		$this->assertSame( 0, preg_match( '/allow-same-origin/', $js ) );
		$this->assertNotFalse( strpos( $js, 'source === iframe.contentWindow' ) );
		$this->assertNotFalse( strpos( $js, '200' ) );
		$this->assertNotFalse( strpos( $js, '10000' ) );
		$this->assertNotFalse( strpos( $js, 'function createSessionToken' ) );
		$this->assertNotFalse( strpos( $js, 'crypto.getRandomValues' ) );
		$this->assertNotFalse( strpos( $js, 'session_token' ) );
		$this->assertNotFalse( strpos( $js, 'wpcy_apps_session_invalid' ) );
	}

	/**
	 * CachedEntitlements implements EntitlementsClient.
	 */
	public function test_cached_entitlements_is_client() {
		$this->assertTrue( is_subclass_of( CachedEntitlements::class, EntitlementsClient::class ) );
		$source = file_get_contents( dirname( __DIR__, 3 ) . '/src/Apps/CachedEntitlements.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source.
		$this->assertNotFalse( $source );
		$this->assertNotFalse( strpos( $source, 'EntitlementsModule' ) );
		$this->assertNotFalse( strpos( $source, 'function get' ) );
	}
}
