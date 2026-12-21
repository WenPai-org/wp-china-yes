<?php
/**
 * Logger redacts license_key / api_key keys and api_key= query values.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Providers;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Core\Logger;

require_once __DIR__ . '/wp-providers-stubs.php';

/**
 * P5 / P6 log redaction.
 */
class LoggerRedactTest extends TestCase {

	/**
	 * Query value api_key=abc in a message becomes api_key=***.
	 */
	public function test_message_api_key_query_is_redacted() {
		$logger = new Logger( 'debug', static function () {} );
		$logger->log( 'warning', 'GET https://mall.example/wc-api/wc-am-api/?api_key=abc&instance=1' );
		$records = $logger->records();
		$this->assertCount( 1, $records );
		$this->assertStringContainsString( 'api_key=***', $records[0]['message'] );
		$this->assertStringNotContainsString( 'api_key=abc', $records[0]['message'] );
	}

	/**
	 * Context license_key / api_key become ***.
	 */
	public function test_context_keys_are_stars() {
		$logger = new Logger( 'debug', static function () {} );
		$logger->log(
			'warning',
			'connect',
			array(
				'license_key' => 'WXD-SECRET',
				'api_key'     => 'abc',
			)
		);
		$ctx = $logger->records()[0]['context'];
		$this->assertSame( '***', $ctx['license_key'] );
		$this->assertSame( '***', $ctx['api_key'] );
	}

	/**
	 * Nested string with api_key= is redacted.
	 */
	public function test_nested_string_query_is_redacted() {
		$logger = new Logger( 'debug', static function () {} );
		$logger->log(
			'warning',
			'http',
			array(
				'detail' => 'retry api_key=abc failed',
			)
		);
		$this->assertSame( 'retry api_key=*** failed', $logger->records()[0]['context']['detail'] );
	}

	/**
	 * Context key `url` drops the query string so the full URL is never kept.
	 */
	public function test_url_context_drops_query() {
		$logger = new Logger( 'debug', static function () {} );
		$logger->log(
			'warning',
			'outbound',
			array(
				'url' => 'https://mall.weixiaoduo.com/wc-api/wc-am-api/?api_key=abc&instance=1',
			)
		);
		$url = $logger->records()[0]['context']['url'];
		$this->assertSame( 'https://mall.weixiaoduo.com/wc-api/wc-am-api/', $url );
		$this->assertStringNotContainsString( 'api_key', $url );
		$this->assertStringNotContainsString( 'abc', $url );
	}

	/**
	 * P1-4: Logger::log() runs full LogScrubber masking on message and context strings,
	 * covering space/underscore/dash-separated card codes, wpw_* tokens, and expanded secret keys.
	 */
	public function test_p1_4_masks_spaced_card_codes_wpw_tokens_and_secret_context_keys(): void {
		$logger = new Logger( 'debug', static function () {} );
		$logger->log(
			'warning',
			'Redeem failed for WP CASH 7K4M 9P2Q 3V8X with Bearer wpw_wpmind_9f8a1b2c3d4e',
			array(
				'detail'          => "input wp_promo_7k4m 9p2q-3v8x and WP\u{2013}GIFT\u{2014}2345_6789 ABCD",
				'card_code'       => 'WP-CASH-7K4M-9P2Q-3V8X',
				'service_token'   => 'wpw_wpmind_9f8a1b2c3d4e',
				'site_credential' => 'grant_live_secret_999',
				'secret'          => 'top_secret_value',
				'code'            => 'WP CASH 7K4M 9P2Q 3V8X',
			)
		);

		$rec     = $logger->records()[0];
		$encoded = (string) wp_json_encode( $rec );

		foreach ( array( '7K4M', '7k4m', '9P2Q', '9p2q', '3V8X', '3v8x', '2345', '6789', 'ABCD', '9f8a1b2c3d4e', 'grant_live_secret_999', 'top_secret_value' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $encoded );
		}
		$this->assertSame( '***', $rec['context']['card_code'] );
		$this->assertSame( '***', $rec['context']['service_token'] );
		$this->assertSame( '***', $rec['context']['site_credential'] );
		$this->assertSame( '***', $rec['context']['secret'] );
		$this->assertSame( '***', $rec['context']['code'] );

		// Internal WPCY diagnostic error codes (`wpcy_*`) in `context['code']` stay intact.
		$logger->log( 'warning', 'Signature invalid', array( 'code' => 'wpcy_apps_signature_invalid' ) );
		$this->assertSame( 'wpcy_apps_signature_invalid', $logger->records()[1]['context']['code'] );
	}
}
