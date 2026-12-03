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
 * Covers wpstatic backup failover, unpkg classes, and multi-endpoint Ed25519 failover.
 */
class ManifestRoutingFailoverTest extends TestCase {
	use ManifestRoutingTestTrait;

	/**
	 * Wpstatic fails over strictly to owned backup hosts (wpstatic.wenpai.com.cn -> wpstatic.feibisi.com.cn -> origin) and rejects s.w.org and third-party hosts.
	 */
	public function test_wpstatic_failover_to_owned_backups_and_strict_rejection_of_third_party(): void {
		$signed = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$doc    = json_decode( $signed['raw'], true );
		$this->assertIsArray( $doc );

		$doc['classes']['wpstatic'] = array(
			'resourceKind'    => 'api_and_zip',
			'primary'         => 'https://wpstatic.admincdn.com/{path}',
			'state'           => 'ok',
			'clientFallbacks' => array(
				'https://s.w.org/{path}',
				'https://s4.zstatic.net/{path}',
				'https://www.wenpai.com.cn/{path}',
				'https://wenpai.com.cn/{path}',
			),
		);

		$state    = array(
			'manifest'  => $doc,
			'stored_at' => time(),
		);
		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			null,
			static function () use ( &$state ) {
				return $state;
			}
		);
		$origin   = 'https://mysite.example/wp-includes/js/jquery/jquery.min.js';
		$canon    = 'https://wpstatic.admincdn.com/6.8/wp-includes/js/jquery/jquery.min.js';

		// Primary healthy -> wpstatic.admincdn.com.
		$h_ok = new MirrorHealth( array( 'wpstatic.admincdn.com' => true ) );
		$this->assertSame(
			'https://wpstatic.admincdn.com/6.8/wp-includes/js/jquery/jquery.min.js',
			$manifest->resolve_url( $origin, 'wp_org_assets', $h_ok, null, $canon )
		);

		// Primary unhealthy -> first owned backup wpstatic.wenpai.com.cn (ignoring s.w.org, zstatic, www., apex).
		$h_b1 = new MirrorHealth(
			array(
				'wpstatic.admincdn.com'   => false,
				'wpstatic.wenpai.com.cn'  => true,
				'wpstatic.feibisi.com.cn' => true,
				's.w.org'                 => true,
				's4.zstatic.net'          => true,
			)
		);
		$this->assertSame(
			'https://wpstatic.wenpai.com.cn/6.8/wp-includes/js/jquery/jquery.min.js',
			$manifest->resolve_url( $origin, 'wp_org_assets', $h_b1, null, $canon )
		);

		// Primary and first owned backup unhealthy -> second owned backup wpstatic.feibisi.com.cn.
		$h_b2 = new MirrorHealth(
			array(
				'wpstatic.admincdn.com'   => false,
				'wpstatic.wenpai.com.cn'  => false,
				'wpstatic.feibisi.com.cn' => true,
				's.w.org'                 => true,
				's4.zstatic.net'          => true,
			)
		);
		$this->assertSame(
			'https://wpstatic.feibisi.com.cn/6.8/wp-includes/js/jquery/jquery.min.js',
			$manifest->resolve_url( $origin, 'wp_org_assets', $h_b2, null, $canon )
		);

		// All three owned wpstatic hosts unhealthy -> original local WordPress URL, NEVER s.w.org or third-party.
		$h_none = new MirrorHealth(
			array(
				'wpstatic.admincdn.com'   => false,
				'wpstatic.wenpai.com.cn'  => false,
				'wpstatic.feibisi.com.cn' => false,
				's.w.org'                 => true,
				's4.zstatic.net'          => true,
			)
		);
		$this->assertSame(
			$origin,
			$manifest->resolve_url( $origin, 'wp_org_assets', $h_none, null, $canon )
		);
	}

	/**
	 * Manifest::ASSET_KEY_TO_CLASS maps unpkg, emoji, and code classes when provided by a signed manifest.
	 */
	public function test_manifest_resolves_unpkg_emoji_and_code_classes(): void {
		$signed = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$doc    = json_decode( $signed['raw'], true );
		$this->assertIsArray( $doc );

		$doc['classes']['unpkg'] = array(
			'resourceKind'    => 'immutable_pkg',
			'primary'         => 'https://unpkg.admincdn.com/{pkg}@{ver}/{file}',
			'state'           => 'ok',
			'clientFallbacks' => array(
				'https://unpkg.wenpai.com.cn/{pkg}@{ver}/{file}',
				'https://unpkg.feibisi.com.cn/{pkg}@{ver}/{file}',
			),
		);
		$doc['classes']['emoji'] = array(
			'resourceKind'    => 'immutable_pkg',
			'primary'         => 'https://emoji.admincdn.com/{path}',
			'state'           => 'ok',
			'clientFallbacks' => array(
				'https://emoji.wenpai.com.cn/{path}',
				'https://emoji.feibisi.com.cn/{path}',
			),
		);
		$doc['classes']['code']  = array(
			'resourceKind'    => 'immutable_pkg',
			'primary'         => 'https://code.admincdn.com/{path}',
			'state'           => 'ok',
			'clientFallbacks' => array(
				'https://code.wenpai.com.cn/{path}',
				'https://code.feibisi.com.cn/{path}',
			),
		);

		$state    = array(
			'manifest'  => $doc,
			'stored_at' => time(),
		);
		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			null,
			static function () use ( &$state ) {
				return $state;
			}
		);

		$health_ok = new MirrorHealth(
			array(
				'unpkg.admincdn.com' => true,
				'emoji.admincdn.com' => true,
				'code.admincdn.com'  => true,
			)
		);
		$this->assertSame(
			'https://unpkg.admincdn.com/react@18.2.0/umd/react.production.min.js',
			$manifest->resolve_url( 'https://unpkg.com/react@18.2.0/umd/react.production.min.js', 'unpkg', $health_ok )
		);
		$this->assertSame(
			'https://emoji.admincdn.com/images/core/emoji/15.0.3/svg/1f600.svg',
			$manifest->resolve_url( 'https://s.w.org/images/core/emoji/15.0.3/svg/1f600.svg', 'emoji', $health_ok )
		);
		$this->assertSame(
			'https://code.admincdn.com/jquery-3.7.1.min.js',
			$manifest->resolve_url( 'https://code.jquery.com/jquery-3.7.1.min.js', 'code', $health_ok )
		);

		$health_down = new MirrorHealth(
			array(
				'unpkg.admincdn.com' => false,
				'emoji.admincdn.com' => false,
				'code.admincdn.com'  => false,
			)
		);
		$this->assertSame(
			'https://unpkg.wenpai.com.cn/react@18.2.0/umd/react.production.min.js',
			$manifest->resolve_url( 'https://unpkg.com/react@18.2.0/umd/react.production.min.js', 'unpkg', $health_down )
		);
		$this->assertSame(
			'https://emoji.wenpai.com.cn/images/core/emoji/15.0.3/svg/1f600.svg',
			$manifest->resolve_url( 'https://s.w.org/images/core/emoji/15.0.3/svg/1f600.svg', 'emoji', $health_down )
		);
		$this->assertSame(
			'https://code.wenpai.com.cn/jquery-3.7.1.min.js',
			$manifest->resolve_url( 'https://code.jquery.com/jquery-3.7.1.min.js', 'code', $health_down )
		);
	}

	/**
	 * Ordered 4-endpoint failover list matches the C2 resilience specification and enforces Ed25519 on every hop.
	 */
	public function test_multi_endpoint_ordered_failover_enforces_ed25519_on_all_endpoints(): void {
		$signed   = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$tampered = str_replace( '"version":2026112601', '"version":2026112699', $signed['raw'] );
		$state    = array();
		$visited  = array();

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			static function ( string $url ) use ( &$visited, $signed, $tampered ) {
				$visited[] = $url;
				if ( Manifest::PRIMARY_URL === $url ) {
					return array(
						'status' => 503,
						'body'   => '',
						'etag'   => '',
					);
				}
				if ( Manifest::SECONDARY_URL === $url ) {
					return array(
						'status' => 0,
						'body'   => '',
						'etag'   => '',
					);
				}
				if ( Manifest::BACKUP_WENPAI_URL === $url ) {
					// Tampered payload on backup endpoint MUST be rejected by Ed25519 verifier and fall through.
					return array(
						'status' => 200,
						'body'   => $tampered,
						'etag'   => '"bad-sig"',
					);
				}
				if ( Manifest::BACKUP_FEIBISI_URL === $url ) {
					return array(
						'status' => 200,
						'body'   => $signed['raw'],
						'etag'   => '"ok-feibisi"',
					);
				}
				return array(
					'status' => 404,
					'body'   => '',
					'etag'   => '',
				);
			},
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $new_state ) use ( &$state ) {
				$state = $new_state;
			}
		);

		$this->assertSame(
			array(
				'primary'        => 'https://updates.wenpai.net/wpcy/mirror-manifest.json',
				'secondary'      => 'https://status.admincdn.com/wpcy/mirror-manifest.json',
				'backup_wenpai'  => 'https://status.wenpai.com.cn/wpcy/mirror-manifest.json',
				'backup_feibisi' => 'https://status.feibisi.com.cn/wpcy/mirror-manifest.json',
			),
			$manifest->resolve_endpoints()
		);

		$res = $manifest->sync( false, '2026-11-26T08:05:00Z' );
		$this->assertTrue( $res['ok'] );
		$this->assertSame( 'updated', $res['status'] );
		$this->assertSame(
			array(
				'https://updates.wenpai.net/wpcy/mirror-manifest.json',
				'https://status.admincdn.com/wpcy/mirror-manifest.json',
				'https://status.wenpai.com.cn/wpcy/mirror-manifest.json',
				'https://status.feibisi.com.cn/wpcy/mirror-manifest.json',
			),
			$visited
		);

		$snap = $manifest->status_snapshot();
		$this->assertSame( 'backup_feibisi', $snap['active_source'] );
		$this->assertSame( 'https://status.feibisi.com.cn/wpcy/mirror-manifest.json', $snap['source_url'] );
	}

	/**
	 * When every failover endpoint returns an invalid Ed25519 signature, sync fails closed.
	 */
	public function test_multi_endpoint_all_invalid_signatures_fail_closed(): void {
		$signed   = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$tampered = str_replace( '"version":2026112601', '"version":2026112699', $signed['raw'] );
		$state    = array();
		$visited  = array();

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			static function ( string $url ) use ( &$visited, $tampered ) {
				$visited[] = $url;
				return array(
					'status' => 200,
					'body'   => $tampered,
					'etag'   => '',
				);
			},
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $new_state ) use ( &$state ) {
				$state = $new_state;
			}
		);

		$res = $manifest->sync( false, '2026-11-26T08:05:00Z' );
		$this->assertFalse( $res['ok'] );
		$this->assertSame( 'invalid_signature', $res['code'] );
		$this->assertCount( 4, $visited );
		$this->assertFalse( $manifest->status_snapshot()['has_manifest'] );
	}
}
