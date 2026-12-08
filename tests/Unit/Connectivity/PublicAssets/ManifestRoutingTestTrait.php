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

trait ManifestRoutingTestTrait {

	/**
	 * Reset hook and scope stubs.
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		HookStore::reset();
		ScopeHarness::reset();
	}

	/**
	 * Sign a manifest array using the test Ed25519 seed from fixtures.
	 *
	 * @param array<string, mixed> $overrides Partial field overrides.
	 * @param string               $key_id    Keyring keyId to sign with.
	 * @return array{raw: string, keyring: array<string, mixed>}
	 */
	private function signed_fixture( array $overrides = array(), string $key_id = 'admincdn-test-2026-11' ): array {
		$dir     = dirname( __DIR__, 3 ) . '/fixtures/manifest';
		$keyring = json_decode( (string) file_get_contents( $dir . '/keyring.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$doc     = json_decode( (string) file_get_contents( $dir . '/mirror-manifest.valid.json' ), false ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.

		$overrides['keyId'] = $overrides['keyId'] ?? $key_id;
		foreach ( $overrides as $k => $v ) {
			$doc->$k = $v;
		}
		unset( $doc->sig );

		$seed = sodium_base642bin( (string) $keyring['keys'][ $key_id ]['DO_NOT_USE_IN_PROD_testPrivateKeyB64'], SODIUM_BASE64_VARIANT_ORIGINAL );
		$kp   = sodium_crypto_sign_seed_keypair( $seed );
		$sk   = sodium_crypto_sign_secretkey( $kp );

		$doc->sig = ManifestVerifier::SIG_PREFIX . sodium_bin2base64(
			sodium_crypto_sign_detached( ManifestVerifier::canonical_json( $doc ), $sk ),
			SODIUM_BASE64_VARIANT_ORIGINAL
		);

		$encoded = json_encode( $doc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- test fixture builder.
		return array(
			'raw'     => is_string( $encoded ) ? $encoded : '',
			'keyring' => $keyring['keys'],
		);
	}
}
