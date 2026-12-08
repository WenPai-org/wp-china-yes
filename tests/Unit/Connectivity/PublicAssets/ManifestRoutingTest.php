<?php
/**
 * Tests for dual-channel ETag sync, LKG caching, cache purge transitions, and routing fusion.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Connectivity\PublicAssets;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Connectivity\PublicAssets\AssetMap;
use WenPai\ChinaYes\Connectivity\PublicAssets\CachePurger;
use WenPai\ChinaYes\Connectivity\PublicAssets\Manifest;
use WenPai\ChinaYes\Connectivity\PublicAssets\ManifestVerifier;
use WenPai\ChinaYes\Connectivity\PublicAssets\PublicAssetsModule;
use WenPai\ChinaYes\Tests\Unit\Connectivity\HookStore;
use WenPai\ChinaYes\Tests\Unit\Connectivity\MapConfig;
use WenPai\ChinaYes\Tests\Unit\Connectivity\ScopeHarness;

require_once dirname( __DIR__ ) . '/wp-hook-stubs.php';
require_once dirname( __DIR__ ) . '/scope-function-stubs.php';

require_once __DIR__ . '/ManifestRoutingTestTrait.php';

/**
 * Covers W2-W5 manifest sync, backoff, LKG 7-day expiry, wpstatic redline, and cache purger.
 */
class ManifestRoutingTest extends TestCase {
	use ManifestRoutingTestTrait;

	/**
	 * Primary HTTP failure falls back to OSS secondary channel and subsequent 304 preserves LKG.
	 */
	public function test_dual_channel_failover_and_etag_304_preserve_lkg(): void {
		$signed  = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$state   = array();
		$calls   = array();
		$attempt = 0;

		add_filter(
			'wpcy_mirror_manifest_secondary_url',
			static function () {
				return 'https://oss-secondary.example.cn/manifest.json';
			}
		);

		$http = static function ( string $url, array $headers ) use ( &$calls, &$attempt, $signed ) {
			$calls[] = array(
				'url'     => $url,
				'headers' => $headers,
			);
			++$attempt;
			if ( 1 === $attempt ) {
				return array(
					'status' => 502,
					'body'   => '',
					'etag'   => '',
				);
			}
			if ( 2 === $attempt ) {
				return array(
					'status' => 200,
					'body'   => $signed['raw'],
					'etag'   => '"v2026112601"',
				);
			}
			return array(
				'status' => 304,
				'body'   => '',
				'etag'   => '"v2026112601"',
			);
		};

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			$http,
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $new_state ) use ( &$state ) {
				$state = $new_state;
			}
		);

		$r1 = $manifest->sync( false, '2026-11-26T08:05:00Z' );
		$this->assertTrue( $r1['ok'] );
		$this->assertSame( 'updated', $r1['status'] );
		$this->assertSame( 'secondary', $manifest->status_snapshot()['active_source'] );
		$this->assertSame( 'https://oss-secondary.example.cn/manifest.json', $calls[1]['url'] );

		$r2 = $manifest->sync( false, '2026-11-26T08:06:00Z' );
		$this->assertTrue( $r2['ok'] );
		$this->assertSame( 'not_modified', $r2['status'] );
		$this->assertSame( '"v2026112601"', $calls[2]['headers']['If-None-Match'] );
	}

	/**
	 * Invalid signature rejects update, retains valid LKG, and sets exponential backoff.
	 */
	public function test_invalid_signature_keeps_lkg_and_activates_backoff(): void {
		$signed = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$state  = array();
		$round  = 0;

		$http = static function () use ( &$round, $signed ) {
			++$round;
			if ( 1 === $round ) {
				return array(
					'status' => 200,
					'body'   => $signed['raw'],
					'etag'   => '"ok-1"',
				);
			}
			return array(
				'status' => 200,
				'body'   => str_replace( '"version":2026112601', '"version":2026112699', $signed['raw'] ),
				'etag'   => '"bad-2"',
			);
		};

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			$http,
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $new_state ) use ( &$state ) {
				$state = $new_state;
			}
		);

		$this->assertTrue( $manifest->sync( false, '2026-11-26T08:05:00Z' )['ok'] );
		$bad = $manifest->sync( false, '2026-11-26T08:06:00Z' );
		$this->assertFalse( $bad['ok'] );
		$this->assertSame( 'invalid_signature', $bad['code'] );
		$this->assertSame( 2026112601, $bad['version'] );

		$backoff = $manifest->sync( false, '2026-11-26T08:06:30Z' );
		$this->assertSame( 'backoff', $backoff['status'] );
	}

	/**
	 * Transition from ok -> down or killSwitch flip triggers CachePurger action.
	 */
	public function test_transition_triggers_cache_purger_when_enabled(): void {
		$v1     = $this->signed_fixture(
			array(
				'version'    => 100,
				'issuedAt'   => '2026-11-26T08:00:00Z',
				'killSwitch' => false,
			)
		);
		$v2     = $this->signed_fixture(
			array(
				'version'    => 101,
				'issuedAt'   => '2026-11-26T08:02:00Z',
				'killSwitch' => true,
			)
		);
		$state  = array();
		$round  = 0;
		$purged = array();

		add_action(
			'wpcy_manifest_cache_purged',
			static function ( string $reason ) use ( &$purged ) {
				$purged[] = $reason;
			}
		);

		$manifest = new Manifest(
			new MapConfig( array( 'connectivity.purge_cache_on_failover' => true ) ),
			new CachePurger(),
			$v1['keyring'],
			static function () use ( &$round, $v1, $v2 ) {
				++$round;
				return array(
					'status' => 200,
					'body'   => 1 === $round ? $v1['raw'] : $v2['raw'],
					'etag'   => '',
				);
			},
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $s ) use ( &$state ) {
				$state = $s;
			}
		);

		$manifest->sync( false, '2026-11-26T08:03:00Z' );
		$this->assertSame( array(), $purged );
		$manifest->sync( true, '2026-11-26T08:04:00Z' );
		$this->assertSame( array( 'kill_switch_enabled' ), $purged );
	}

	/**
	 * Routing honors killSwitch, down->domestic clientFallbacks, wpstatic redline, and 7-day LKG expiry fallback.
	 */
	public function test_routing_fusion_wpstatic_redline_and_lkg_expiry(): void {
		$signed = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$state  = array();

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			static function () use ( $signed ) {
				return array(
					'status' => 200,
					'body'   => $signed['raw'],
					'etag'   => '"e1"',
				);
			},
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $s ) use ( &$state ) {
				$state = $s;
			}
		);
		$manifest->sync( false, '2026-11-26T08:01:00Z' );

		// Modify npm class state to down while keeping stored_at recent relative to wall-clock time().
		$state['stored_at']                                     = time();
		$state['manifest']['classes']['npm']['state']           = 'down';
		$state['manifest']['classes']['npm']['clientFallbacks'] = array(
			'https://cdn.jsdelivr.net/npm/{pkg}@{ver}/{file}', // Overseas origin must be skipped.
			'https://registry.npmmirror.com/{pkg}/{ver}/files/{file}',
		);

		$config = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'jsdelivr', 'emoji' ),
					'scope' => 'both',
				),
				'recovery_mode'              => false,
			)
		);
		$health = new MirrorHealth(
			array(
				'jsd.admincdn.com'       => false,
				'registry.npmmirror.com' => true,
				's4.zstatic.net'         => true,
				'wpstatic.admincdn.com'  => false,
			)
		);
		$module = new PublicAssetsModule( $config, new AssetMap(), $health, $manifest );

		$this->assertSame(
			'https://registry.npmmirror.com/jquery/3.7.1/files/dist/jquery.min.js',
			$module->rewrite( 'https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js' )
		);

		// wpstatic failover: unhealthy wpstatic.admincdn.com tries owned wpstatic.wenpai.com.cn -> wpstatic.feibisi.com.cn -> origin, never s.w.org or 3rd-party.
		$wp_origin = 'https://wpstatic.admincdn.com/6.7.1/wp-includes/js/jquery/jquery.min.js';
		$this->assertSame(
			'https://wpstatic.wenpai.com.cn/6.7.1/wp-includes/js/jquery/jquery.min.js',
			$manifest->resolve_url( $wp_origin, 'wp_org_assets', $health )
		);

		$wp_all_down = new MirrorHealth(
			array(
				'wpstatic.admincdn.com'   => false,
				'wpstatic.wenpai.com.cn'  => false,
				'wpstatic.feibisi.com.cn' => false,
			)
		);
		$this->assertSame( $wp_origin, $manifest->resolve_url( $wp_origin, 'wp_org_assets', $wp_all_down ) );

		// Malformed stored manifest with third-party wpstatic.primary or clientFallbacks must never route away from origin.
		$state['manifest']['classes']['wpstatic']['primary']         = 'https://evil-3p.example/{path}';
		$state['manifest']['classes']['wpstatic']['state']           = 'ok';
		$state['manifest']['classes']['wpstatic']['clientFallbacks'] = array( 'https://s.w.org/{path}' );
		$this->assertSame( $wp_origin, $manifest->resolve_url( $wp_origin, 'wp_org_assets', $health ) );
		$state['manifest']['classes']['wpstatic']['primary']         = 'https://wpstatic.admincdn.com/{ver}/{path}';
		$state['manifest']['classes']['wpstatic']['clientFallbacks'] = array();

		// killSwitch=true passes origin unchanged.
		$state['manifest']['killSwitch'] = true;
		$js_origin                       = 'https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js';
		$this->assertSame( $js_origin, $module->rewrite( $js_origin ) );

		// > 7 days expired LKG falls back cleanly to static AssetMap::table()/fallback_table().
		$state['manifest']['killSwitch'] = false;
		$state['stored_at']              = time() - ( Manifest::LKG_MAX_AGE_SECONDS + 100 );
		$fallback_health                 = new MirrorHealth(
			array(
				'jsd.admincdn.com'  => false,
				'cdn.jsdmirror.com' => true,
			)
		);
		$expired_module                  = new PublicAssetsModule( $config, new AssetMap(), $fallback_health, $manifest );
		$this->assertSame(
			'https://cdn.jsdmirror.com/npm/jquery@3.7.1/dist/jquery.min.js',
			$expired_module->rewrite( $js_origin )
		);
	}

	/**
	 * Emoji rewrites to jsd when signed manifest is active & npm/jsd healthy, falls back to zstatic on npm down, and skips on killSwitch.
	 */
	public function test_emoji_rewrites_with_active_signed_manifest_npm_down_and_kill_switch(): void {
		$signed = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$state  = array();

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			static function () use ( $signed ) {
				return array(
					'status' => 200,
					'body'   => $signed['raw'],
					'etag'   => '"e-emoji"',
				);
			},
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $s ) use ( &$state ) {
				$state = $s;
			}
		);
		$manifest->sync( false, '2026-11-26T08:01:00Z' );
		$state['stored_at'] = time();

		$config = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'emoji' ),
					'scope' => 'both',
				),
				'recovery_mode'              => false,
			)
		);
		$emoji  = 'https://s.w.org/images/core/emoji/15.0.3/svg/1f600.svg';

		// Active signed manifest + healthy npm/jsd -> jsd.admincdn.com/npm/@twemoji/api/dist/...
		$healthy = new MirrorHealth(
			array(
				'jsd.admincdn.com' => true,
				's4.zstatic.net'   => true,
			)
		);
		$mod_ok  = new PublicAssetsModule( $config, new AssetMap(), $healthy, $manifest );
		$this->assertSame(
			'https://jsd.admincdn.com/npm/@twemoji/api/dist/15.0.3/svg/1f600.svg',
			$mod_ok->rewrite( $emoji )
		);

		// Manifest npm class down -> domestic zstatic fallback even while local MirrorHealth still says jsd=true.
		$state['manifest']['classes']['npm']['state'] = 'down';
		$this->assertSame(
			'https://s4.zstatic.net/npm/@twemoji/api/dist/15.0.3/svg/1f600.svg',
			$mod_ok->rewrite( $emoji )
		);

		ob_start();
		$mod_ok->print_emoji_settings();
		$emoji_down_js = (string) ob_get_clean();
		$this->assertStringContainsString( 'https://s4.zstatic.net/npm/@twemoji/api@15.0.3/dist/72x72/', $emoji_down_js );
		$this->assertStringContainsString( 'https://s4.zstatic.net/npm/@twemoji/api@15.0.3/dist/svg/', $emoji_down_js );
		$this->assertStringNotContainsString( 'jsd.admincdn.com', $emoji_down_js );

		// Manifest npm class ok -> primary jsd.admincdn.com in print_emoji_settings().
		$state['manifest']['classes']['npm']['state'] = 'ok';
		ob_start();
		$mod_ok->print_emoji_settings();
		$emoji_ok_js = (string) ob_get_clean();
		$this->assertStringContainsString( 'https://jsd.admincdn.com/npm/@twemoji/api@15.0.3/dist/72x72/', $emoji_ok_js );
		$this->assertStringContainsString( 'https://jsd.admincdn.com/npm/@twemoji/api@15.0.3/dist/svg/', $emoji_ok_js );

		// killSwitch=true -> s.w.org passes through unchanged and register() skips emoji hooks.
		$state['manifest']['classes']['npm']['state'] = 'ok';
		$state['manifest']['killSwitch']              = true;
		$this->assertSame( $emoji, $mod_ok->rewrite( $emoji ) );
		HookStore::reset();
		$mod_ok->register();
		$this->assertArrayNotHasKey( 'emoji_url', HookStore::$hooks );
	}
}
