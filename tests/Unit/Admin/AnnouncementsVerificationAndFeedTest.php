<?php
/**
 * Tests for Admin\Announcements source validation, signature verification, and custom feeds.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\Announcements\AnnouncementsModule;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Rest\AnnouncementsController;
use WP_REST_Request;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/AnnouncementsTestTrait.php';

/**
 * Verifies source filtering, Ed25519 signature validation, whitelabel feeds, and WPTea hub parsing.
 */
class AnnouncementsVerificationAndFeedTest extends TestCase {
	use AnnouncementsTestTrait;

	/**
	 * HTTP source that is not wpcy.com is not fetched.
	 */
	public function test_non_wpcy_https_source_is_not_fetched() {
		$module  = new AnnouncementsModule( new Repository(), 'https://one.weixiaoduo.com/feed' );
		$payload = $module->payload();
		$this->assertNull( $payload['generated_at'] );
		$this->assertSame( array(), $payload['items'] );
	}

	/**
	 * HTTP source that is not https is dropped.
	 */
	public function test_http_item_url_is_dropped() {
		$payload = SignedPayload::encode(
			array(
				'generated_at' => '2026-09-03T12:00:00Z',
				'items'        => array(
					array(
						'id'           => 'bad-http',
						'source'       => 'wptea',
						'title'        => 'HTTP',
						'url'          => 'http://wptea.com/insecure',
						'summary'      => 'no',
						'published_at' => '2026-09-03T08:00:00Z',
					),
					array(
						'id'           => 'ok-https',
						'source'       => 'wptea',
						'title'        => 'HTTPS',
						'url'          => 'https://wptea.com/ok',
						'summary'      => 'yes',
						'published_at' => '2026-09-03T08:00:00Z',
					),
				),
			)
		);

		$module = new AnnouncementsModule(
			new Repository(),
			'mock://ann',
			static function () use ( $payload ) {
				return $payload;
			},
			SignedPayload::verifier()
		);
		$module->refresh();
		$items = $module->payload()['items'];
		$this->assertCount( 1, $items );
		$this->assertSame( 'ok-https', $items[0]['id'] );
	}

	/**
	 * Valid signature replaces the cache.
	 */
	public function test_valid_signature_replaces_cache() {
		$signed = SignedPayload::encode( $this->unsigned_document() );
		$module = new AnnouncementsModule(
			new Repository(),
			'mock://ann',
			static function () use ( $signed ) {
				return $signed;
			},
			SignedPayload::verifier()
		);

		$cached = $module->refresh();
		$this->assertIsArray( $cached );
		$this->assertSame( '2026-09-11T12:00:00Z', $cached['generated_at'] );
		$this->assertSame( 'ok-https', $cached['items'][0]['id'] );
	}

	/**
	 * Invalid signature keeps the previous valid document.
	 */
	public function test_invalid_signature_keeps_previous() {
		$valid   = SignedPayload::encode( $this->unsigned_document() );
		$bad_doc = SignedPayload::corrupt( json_decode( $valid, true ) );
		$bad     = wp_json_encode( $bad_doc );
		$calls   = 0;
		$module  = new AnnouncementsModule(
			new Repository(),
			'mock://ann',
			static function () use ( &$calls, $valid, $bad ) {
				++$calls;
				return 1 === $calls ? $valid : $bad;
			},
			SignedPayload::verifier()
		);

		$first  = $module->refresh();
		$second = $module->refresh();
		$this->assertSame( $first['generated_at'], $second['generated_at'] );
		$this->assertSame( 'ok-https', $second['items'][0]['id'] );
	}

	/**
	 * Missing signature keeps the previous valid document.
	 */
	public function test_missing_signature_keeps_previous() {
		$valid  = SignedPayload::encode( $this->unsigned_document() );
		$plain  = wp_json_encode( $this->unsigned_document( '2026-09-12T00:00:00Z' ) );
		$calls  = 0;
		$module = new AnnouncementsModule(
			new Repository(),
			'mock://ann',
			static function () use ( &$calls, $valid, $plain ) {
				++$calls;
				return 1 === $calls ? $valid : $plain;
			},
			SignedPayload::verifier()
		);

		$first  = $module->refresh();
		$second = $module->refresh();
		$this->assertSame( '2026-09-11T12:00:00Z', $second['generated_at'] );
		$this->assertSame( $first['generated_at'], $second['generated_at'] );
	}

	/**
	 * Disabling `admin.news_enabled` suppresses announcements payload and skips remote fetch.
	 */
	public function test_news_disabled_returns_empty_payload_and_skips_fetch() {
		$repo                              = new Repository();
		$settings                          = Defaults::settings();
		$settings['admin']['news_enabled'] = false;
		$repo->save_option( Schema::SETTINGS, $settings );

		$called = false;
		$module = new AnnouncementsModule(
			$repo,
			'mock://ann',
			static function () use ( &$called ) {
				$called = true;
				return '';
			}
		);

		$this->assertFalse( $module->is_enabled() );
		$this->assertSame(
			array(
				'generated_at' => null,
				'items'        => array(),
			),
			$module->payload()
		);
		$this->assertFalse( $called );
	}

	/**
	 * Entitled white-label custom HTTPS news_feed_url overrides source with an isolated cache key.
	 */
	public function test_entitled_whitelabel_custom_news_feed_overrides_source_and_isolates_cache() {
		set_transient(
			\WenPai\ChinaYes\Services\Entitlements\EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'active',
				),
			),
			3600
		);

		$repo                                       = new Repository();
		$settings                                   = Defaults::settings();
		$settings['admin']['whitelabel']['enabled'] = true;
		$settings['admin']['whitelabel']['news_feed_url'] = 'https://agency.example.com/wp-json/agency/v1/news';
		$repo->save_option( Schema::SETTINGS, $settings );

		$fetched_url = '';
		$module      = new AnnouncementsModule(
			$repo,
			'https://wpcy.com/wp-json/wpcy/v1/announcements',
			static function ( string $target ) use ( &$fetched_url ) {
				$fetched_url = $target;
				return (string) wp_json_encode(
					array(
						'generated_at' => '2026-11-20T10:00:00Z',
						'items'        => array(
							array(
								'id'           => 'agency-1',
								'title'        => '<b>系统维护通知</b>',
								'url'          => 'https://agency.example.com/notice/1',
								'summary'      => '今晚 23:00 例行升级。',
								'published_at' => '2026-11-20T09:00:00Z',
							),
							array(
								'id'           => 'insecure-drop',
								'title'        => 'HTTP 链接应被丢弃',
								'url'          => 'http://agency.example.com/insecure',
								'summary'      => '丢弃',
								'published_at' => '2026-11-20T09:30:00Z',
							),
						),
					)
				);
			}
		);

		$this->assertSame( 'https://agency.example.com/wp-json/agency/v1/news', $module->source() );
		$this->assertStringStartsWith( 'wpcy_announcements_wl_', $module->cache_key() );

		$payload = $module->payload();
		$this->assertSame( 'https://agency.example.com/wp-json/agency/v1/news', $fetched_url );
		$this->assertSame( '2026-11-20T10:00:00Z', $payload['generated_at'] );
		$this->assertCount( 1, $payload['items'] );
		$this->assertSame( 'agency-1', $payload['items'][0]['id'] );
		$this->assertSame( '系统维护通知', $payload['items'][0]['title'] );
		$this->assertSame( 'whitelabel', $payload['items'][0]['source'] );
	}

	/**
	 * Unentitled sites ignore `whitelabel.news_feed_url` even if written in database options.
	 */
	public function test_unentitled_whitelabel_news_feed_url_is_ignored() {
		$repo                                       = new Repository();
		$settings                                   = Defaults::settings();
		$settings['admin']['whitelabel']['enabled'] = true;
		$settings['admin']['whitelabel']['news_feed_url'] = 'https://agency.example.com/wp-json/agency/v1/news';
		$repo->save_option( Schema::SETTINGS, $settings );

		$module = new AnnouncementsModule( $repo, 'https://wpcy.com/wp-json/wpcy/v1/announcements' );
		$this->assertSame( 'https://wpcy.com/wp-json/wpcy/v1/announcements', $module->source() );
		$this->assertStringNotContainsString( '_wl_', $module->cache_key() );
	}

	/**
	 * Canonical read.wptea.com JSON accepts unsigned official Planet items, cleans WP RSS '[…] Source', and supports per_page > 5.
	 */
	public function test_read_wptea_hub_accepts_official_json_and_supports_per_page() {
		$items = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$items[] = array(
				'id'           => 'wptea-' . $i,
				'source'       => 0 === $i % 2 ? 'one' : 'wptea',
				'title'        => '茶馆更新 #' . $i,
				'url'          => 'https://wptea.com/' . $i . '.html',
				'summary'      => '摘要内容 #' . $i . ' […] Source',
				'published_at' => sprintf( '2026-11-%02dT08:00:00Z', $i ),
			);
		}
		$module = new AnnouncementsModule(
			new Repository(),
			AnnouncementsModule::READ_URL,
			static function ( string $target ) use ( $items ) {
				return AnnouncementsModule::READ_URL === $target
					? (string) wp_json_encode(
						array(
							'generated_at' => '2026-11-21T10:00:00Z',
							'items'        => $items,
						)
					)
					: '';
			}
		);

		$default_payload = $module->payload();
		$this->assertCount( 5, $default_payload['items'] );
		$this->assertSame( '摘要内容 #7', $default_payload['items'][0]['summary'] );

		$controller      = new AnnouncementsController( $module );
		$request         = new WP_REST_Request();
		$request->params = array( 'per_page' => 15 );
		$expanded        = $controller->get_items( $request )->get_data();
		$this->assertCount( 7, $expanded['items'] );
	}

	/**
	 * Entitled white-label feed URLs pointing to loopback or private targets are rejected by UrlGuard.
	 */
	public function test_whitelabel_feed_url_rejects_loopback_and_private_targets() {
		set_transient(
			\WenPai\ChinaYes\Services\Entitlements\EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'active',
				),
			),
			3600
		);

		$unsafe_urls = array(
			'https://127.0.0.1/wp-json/internal/news',
			'https://169.254.169.254/latest/meta-data/',
			'https://10.0.0.1/news.json',
			'https://localhost/news.json',
			'https://[::1]/news.json',
		);

		foreach ( $unsafe_urls as $unsafe_url ) {
			AdminStore::$http            = array();
			AdminStore::$safe_http_calls = 0;

			$repo                                       = new Repository();
			$settings                                   = Defaults::settings();
			$settings['admin']['whitelabel']['enabled'] = true;
			$settings['admin']['whitelabel']['news_feed_url'] = $unsafe_url;
			$repo->save_option( Schema::SETTINGS, $settings );

			$module = new AnnouncementsModule( $repo, '' );
			$this->assertSame( '', $module->source(), 'Rejected unsafe URL: ' . $unsafe_url );
			$this->assertStringNotContainsString( '_wl_', $module->cache_key() );
			$this->assertNull( $module->refresh() );
			$this->assertSame( array(), AdminStore::$http, 'No HTTP call for: ' . $unsafe_url );
		}
	}

	/**
	 * Announcement HTTP fetches use wp_safe_remote_get() with reject_unsafe_urls and redirection=0.
	 */
	public function test_http_fetch_uses_safe_remote_get_with_ssrf_args() {
		set_transient(
			\WenPai\ChinaYes\Services\Entitlements\EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'active',
				),
			),
			3600
		);

		$repo                                       = new Repository();
		$settings                                   = Defaults::settings();
		$settings['admin']['whitelabel']['enabled'] = true;
		$settings['admin']['whitelabel']['news_feed_url'] = 'https://agency.example.com/news.json';
		$repo->save_option( Schema::SETTINGS, $settings );

		AdminStore::$http_responses[] = array(
			'code' => 200,
			'body' => (string) wp_json_encode(
				array(
					'generated_at' => '2027-01-02T00:00:00Z',
					'items'        => array(
						array(
							'id'           => 'safe-1',
							'title'        => 'Safe Notice',
							'url'          => 'https://agency.example.com/n/1',
							'summary'      => 'OK',
							'published_at' => '2027-01-02T00:00:00Z',
						),
					),
				)
			),
		);

		$module = new AnnouncementsModule( $repo, AnnouncementsModule::PRODUCTION_URL );
		$doc    = $module->refresh();

		$this->assertIsArray( $doc );
		$this->assertSame( 1, AdminStore::$safe_http_calls );
		$this->assertCount( 1, AdminStore::$http );
		$this->assertSame( 'https://agency.example.com/news.json', AdminStore::$http[0]['url'] );
		$this->assertTrue( AdminStore::$http[0]['args']['sslverify'] );
		$this->assertTrue( AdminStore::$http[0]['args']['reject_unsafe_urls'] );
		$this->assertSame( 0, AdminStore::$http[0]['args']['redirection'] );
	}
}
