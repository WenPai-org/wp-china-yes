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
 * Covers cdnjs, jsDelivr alias rewrites, and 304 Not Modified manifest cache rules.
 */
class ManifestRoutingCdnAndCacheTest extends TestCase {
	use ManifestRoutingTestTrait;

	/**
	 * Cdnjs rewrites cleanly for both state=ok (stripped /ajax/libs/) and state=down (zstatic /ajax/libs/).
	 */
	public function test_cdnjs_stripped_prefix_template_expansion_ok_and_down(): void {
		$signed = $this->signed_fixture( array( 'issuedAt' => '2026-11-26T08:00:00Z' ) );
		$doc    = json_decode( $signed['raw'], true );
		$this->assertIsArray( $doc );
		$doc['classes']['cdnjs'] = array(
			'resourceKind'    => 'immutable_pkg',
			'primary'         => 'https://cdnjs.admincdn.com/{lib}/{ver}/{file}',
			'state'           => 'ok',
			'clientFallbacks' => array(
				'https://s4.zstatic.net/ajax/libs/{lib}/{ver}/{file}',
			),
		);
		$state                   = array(
			'manifest'  => $doc,
			'stored_at' => time(),
		);
		$manifest                = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			null,
			static function () use ( &$state ) {
				return $state;
			}
		);
		$config                  = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'cdnjs' ),
					'scope' => 'both',
				),
				'recovery_mode'              => false,
			)
		);
		$health                  = new MirrorHealth(
			array(
				'cdnjs.admincdn.com' => true,
				's4.zstatic.net'     => true,
			)
		);
		$module                  = new PublicAssetsModule( $config, new AssetMap(), $health, $manifest );
		$origin                  = 'https://cdnjs.cloudflare.com/ajax/libs/lodash.js/4.17.21/lodash.min.js';

		$this->assertSame(
			'https://cdnjs.admincdn.com/lodash.js/4.17.21/lodash.min.js',
			$module->rewrite( $origin )
		);

		$state['manifest']['classes']['cdnjs']['state'] = 'down';
		$this->assertSame(
			'https://s4.zstatic.net/ajax/libs/lodash.js/4.17.21/lodash.min.js',
			$module->rewrite( $origin )
		);
	}

	/**
	 * Active signed manifest keeps legacy jsdelivr aliases on jsd.admincdn.com (ok/degraded) and falls back domestically when down.
	 */
	public function test_active_manifest_rewrites_legacy_jsdelivr_aliases_to_jsd_and_domestic_fallback(): void {
		$signed = $this->signed_fixture( array( 'issuedAt' => gmdate( 'Y-m-d\TH:i:s\Z' ) ) );
		$doc    = json_decode( $signed['raw'], true );
		$this->assertIsArray( $doc );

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
		$config   = new MapConfig(
			array(
				'connectivity.public_assets' => array(
					'items' => array( 'jsdelivr' ),
					'scope' => 'both',
				),
				'recovery_mode'              => false,
			)
		);
		$health   = new MirrorHealth(
			array(
				'jsd.admincdn.com'  => true,
				's4.zstatic.net'    => true,
				'cdn.jsdmirror.com' => true,
			)
		);
		$module   = new PublicAssetsModule( $config, new AssetMap(), $health, $manifest );

		$cases = array(
			'https://code.jquery.com/jquery-3.7.1.min.js' => array(
				'primary'  => 'https://jsd.admincdn.com/npm/jquery/jquery-3.7.1.min.js',
				'fallback' => 'https://s4.zstatic.net/npm/jquery/jquery-3.7.1.min.js',
			),
			'https://maxcdn.bootstrapcdn.com/bootstrap/3.3.7/js/bootstrap.min.js' => array(
				'primary'  => 'https://jsd.admincdn.com/bootstrap/3.3.7/js/bootstrap.min.js',
				'fallback' => 'https://cdn.jsdmirror.com/bootstrap/3.3.7/js/bootstrap.min.js',
			),
			'https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js' => array(
				'primary'  => 'https://jsd.admincdn.com/npm/datatables.net/1.13.6/js/jquery.dataTables.min.js',
				'fallback' => 'https://s4.zstatic.net/npm/datatables.net/1.13.6/js/jquery.dataTables.min.js',
			),
		);

		foreach ( array( 'ok', 'degraded' ) as $npm_state ) {
			$state['manifest']['classes']['npm']['state'] = $npm_state;
			foreach ( $cases as $origin => $expected ) {
				$this->assertSame( $expected['primary'], $module->rewrite( $origin ) );
			}
		}

		$state['manifest']['classes']['npm']['state'] = 'down';
		foreach ( $cases as $origin => $expected ) {
			$this->assertSame( $expected['fallback'], $module->rewrite( $origin ) );
		}

		$state['manifest']['classes']['npm']['state'] = 'ok';
		$state['manifest']['killSwitch']              = true;
		foreach ( $cases as $origin => $unused ) {
			unset( $unused );
			$this->assertSame( $origin, $module->rewrite( $origin ) );
		}
	}

	/**
	 * 304 Not Modified sync refreshes stored_at so valid LKG survives beyond 7 days from initial fetch.
	 */
	public function test_304_not_modified_refreshes_stored_at_and_preserves_lkg_beyond_7_days(): void {
		$t0     = '2026-11-26T08:00:00Z';
		$signed = $this->signed_fixture( array( 'issuedAt' => $t0 ) );
		$state  = array();
		$round  = 0;

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			$signed['keyring'],
			static function () use ( &$round, $signed ) {
				++$round;
				if ( 1 === $round ) {
					return array(
						'status' => 200,
						'body'   => $signed['raw'],
						'etag'   => '"v1"',
					);
				}
				return array(
					'status' => 304,
					'body'   => '',
					'etag'   => '"v1"',
				);
			},
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $s ) use ( &$state ) {
				$state = $s;
			}
		);

		$r1 = $manifest->sync( false, '2026-11-26T08:01:00Z' );
		$this->assertTrue( $r1['ok'] );
		$initial_stored_at = (int) $state['stored_at'];

		// 6 days later, 304 refreshes stored_at.
		$r2 = $manifest->sync( false, '2026-12-02T08:01:00Z' );
		$this->assertTrue( $r2['ok'] );
		$this->assertSame( 'not_modified', $r2['status'] );
		$this->assertGreaterThan( $initial_stored_at, (int) $state['stored_at'] );

		// 8 days after initial sync (only 2 days after 304), LKG remains active and not stale.
		$day8_epoch = (int) strtotime( '2026-12-04T08:01:00Z' );
		$snapshot   = $manifest->status_snapshot( $day8_epoch );
		$this->assertFalse( $snapshot['stale_lkg'] );
		$health = new MirrorHealth( array( 'jsd.admincdn.com' => true ) );
		$this->assertSame(
			'https://jsd.admincdn.com/npm/jquery@3.7.1/dist/jquery.min.js',
			$manifest->resolve_url( 'https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js', 'jsdelivr', $health, $day8_epoch )
		);
	}

	/**
	 * 304 Not Modified fails closed when the cached manifest keyId is revoked or outside window.
	 */
	public function test_304_not_modified_fails_closed_when_cached_key_is_revoked(): void {
		$t0      = '2026-11-26T08:00:00Z';
		$signed  = $this->signed_fixture( array( 'issuedAt' => $t0 ) );
		$keyring = $signed['keyring'];
		$state   = array();
		$round   = 0;

		$manifest = new Manifest(
			new MapConfig( array() ),
			new CachePurger(),
			null,
			static function () use ( &$round, $signed ) {
				++$round;
				if ( 1 === $round ) {
					return array(
						'status' => 200,
						'body'   => $signed['raw'],
						'etag'   => '"v1"',
					);
				}
				return array(
					'status' => 304,
					'body'   => '',
					'etag'   => '"v1"',
				);
			},
			static function () use ( &$state ) {
				return $state;
			},
			static function ( array $s ) use ( &$state ) {
				$state = $s;
			}
		);

		add_filter(
			'wpcy_mirror_manifest_keyring',
			static function () use ( &$keyring ) {
				return $keyring;
			}
		);

		$r1 = $manifest->sync( false, '2026-11-26T08:01:00Z' );
		$this->assertTrue( $r1['ok'] );
		$initial_stored_at = (int) $state['stored_at'];

		// Revoke the signing key in the keyring; subsequent 304 must fail closed and NOT refresh stored_at.
		$keyring['admincdn-test-2026-11']['status'] = 'revoked';
		$r2 = $manifest->sync( true, '2026-11-27T08:01:00Z' );
		$this->assertFalse( $r2['ok'] );
		$this->assertSame( 'failed', $r2['status'] );
		$this->assertSame( 'revoked_key', $r2['code'] );
		$this->assertSame( $initial_stored_at, (int) $state['stored_at'] );
		$this->assertSame( 'revoked_key', $state['last_error'] );

		// Restore active status but expire notAfter before eval_now; 304 must fail with key_outside_window.
		$keyring['admincdn-test-2026-11']['status']   = 'active';
		$keyring['admincdn-test-2026-11']['notAfter'] = '2026-11-27T00:00:00Z';
		$r3 = $manifest->sync( true, '2026-11-27T08:02:00Z' );
		$this->assertFalse( $r3['ok'] );
		$this->assertSame( 'key_outside_window', $r3['code'] );
		$this->assertSame( $initial_stored_at, (int) $state['stored_at'] );
	}

	/**
	 * 304 Not Modified succeeds for legacy states without raw_json (preserving empty lists/maps) and fails closed on tamper.
	 */
	public function test_304_not_modified_without_raw_json_preserves_empty_lists_and_fails_closed_on_tamper(): void {
		$dir  = dirname( __DIR__, 3 ) . '/fixtures/manifest';
		$base = json_decode( (string) file_get_contents( $dir . '/mirror-manifest.valid.json' ), false ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$this->assertIsObject( $base );
		$classes = $base->classes;
		$this->assertIsObject( $classes );
		$classes->googlefonts->regions      = new \stdClass();
		$classes->release->hashes           = new \stdClass();
		$classes->wpstatic->clientFallbacks = array();

		foreach ( array( 'admincdn-test-2026-11', 'admincdn-test-2026-10-retiring' ) as $key_id ) {
			$signed  = $this->signed_fixture(
				array(
					'issuedAt' => '2026-11-26T08:00:00Z',
					'classes'  => $classes,
					'notices'  => array(),
				),
				$key_id
			);
			$doc_arr = json_decode( $signed['raw'], true );
			$this->assertIsArray( $doc_arr );

			$initial_stored_at = (int) strtotime( '2026-11-26T08:01:00Z' );
			$state             = array(
				'manifest'  => $doc_arr,
				'version'   => (int) $doc_arr['version'],
				'etag'      => '"legacy-v1"',
				'stored_at' => $initial_stored_at,
			);

			$manifest = new Manifest(
				new MapConfig( array() ),
				new CachePurger(),
				$signed['keyring'],
				static function () {
					return array(
						'status' => 304,
						'body'   => '',
						'etag'   => '"legacy-v1"',
					);
				},
				static function () use ( &$state ) {
					return $state;
				},
				static function ( array $s ) use ( &$state ) {
					$state = $s;
				}
			);

			$ok = $manifest->sync( true, '2026-12-04T08:01:00Z' );
			$this->assertTrue( $ok['ok'], '304 without raw_json must succeed for key ' . $key_id . ': ' . $ok['code'] );
			$this->assertSame( 'not_modified', $ok['status'] );
			$this->assertGreaterThan( $initial_stored_at, (int) $state['stored_at'] );

			// Tampering the cached manifest array without raw_json must fail closed with invalid_signature.
			$refreshed_at                    = (int) $state['stored_at'];
			$state['manifest']['killSwitch'] = true;
			$bad                             = $manifest->sync( true, '2026-12-04T08:02:00Z' );
			$this->assertFalse( $bad['ok'] );
			$this->assertSame( 'failed', $bad['status'] );
			$this->assertSame( 'invalid_signature', $bad['code'] );
			$this->assertSame( $refreshed_at, (int) $state['stored_at'] );
			$this->assertSame( 'invalid_signature', $state['last_error'] );
		}
	}
}
