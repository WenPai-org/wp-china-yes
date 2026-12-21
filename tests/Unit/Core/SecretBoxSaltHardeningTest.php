<?php
/**
 * Unit tests for P1-2 SecretBox & CredentialStore pre-pluggable.php salt resolution.
 *
 * Runs inside the `core` testsuite (where `wp_salt()` is NOT defined by stubs) and in
 * isolated subprocesses so `wp-config.php` constant combinations are verified cleanly.
 *
 * @package WenPai\ChinaYes\Tests
 * @since   4.1.1
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Providers\SecretBox;
use WenPai\ChinaYes\Services\SiteBinding\CredentialStore;

/**
 * Ensures SecretBox and CredentialStore never silently fall back to `'wpcy-test-salt'` in production.
 */
class SecretBoxSaltHardeningTest extends TestCase {

	/**
	 * Without `wp_salt()`, without `wp-config.php` auth constants, and without `WPCY_TESTING`,
	 * both `SecretBox` and `CredentialStore` fail closed (`null`).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_fails_closed_when_pluggable_and_wp_config_constants_are_absent(): void {
		$this->assertFalse( function_exists( 'wp_salt' ) );
		$this->assertFalse( defined( 'AUTH_KEY' ) );
		$this->assertFalse( defined( 'WPCY_TESTING' ) );

		$this->assertNull( SecretBox::resolve_auth_salt() );

		$box   = new SecretBox( 'wpcy_service_provisioning' );
		$store = new CredentialStore();

		$this->assertNull( $box->seal( 'wpw_wpmind_secret123456' ) );
		$this->assertNull( $store->seal( 'site_grant_secret_001' ) );
	}

	/**
	 * Sample `wp-config-sample.php` placeholder phrases (`put your unique phrase here`) are rejected (fail-closed).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rejects_default_wordpress_placeholder_constants(): void {
		define( 'AUTH_KEY', 'put your unique phrase here' );
		define( 'AUTH_SALT', 'put your unique phrase here' );
		define( 'SECURE_AUTH_KEY', '   ' );

		$this->assertNull( SecretBox::resolve_auth_salt() );
		$this->assertNull( ( new SecretBox( 'wpcy_service_provisioning' ) )->seal( 'secret' ) );
		$this->assertNull( ( new CredentialStore() )->seal( 'secret' ) );
	}

	/**
	 * Before `pluggable.php` loads, `AUTH_KEY` + `AUTH_SALT` derive the exact same key material
	 * as WordPress core `wp_salt('auth')`, ensuring zero cross-hook decryption mismatch.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_derives_auth_key_and_auth_salt_compatibly_before_pluggable_loads(): void {
		define( 'AUTH_KEY', 'prod-auth-key-9f8e7d6c5b4a3210' );
		define( 'AUTH_SALT', 'prod-auth-salt-0123456789abcdef' );

		$this->assertFalse( function_exists( 'wp_salt' ) );
		$this->assertSame( AUTH_KEY . AUTH_SALT, SecretBox::resolve_auth_salt() );

		$box        = new SecretBox( 'wpcy_service_provisioning' );
		$sealed_tok = $box->seal( 'wpw_wpmind_earlyboot998877' );
		$this->assertIsString( $sealed_tok );
		$this->assertNotSame( 'wpw_wpmind_earlyboot998877', $sealed_tok );
		$this->assertSame( 'wpw_wpmind_earlyboot998877', $box->open( $sealed_tok ) );

		$store       = new CredentialStore();
		$sealed_cred = $store->seal( 'site_grant_early_01' );
		$this->assertIsString( $sealed_cred );
		$this->assertSame( 'site_grant_early_01', $store->open( $sealed_cred ) );
	}

	/**
	 * Falls back to `SECURE_AUTH_KEY` + `SECURE_AUTH_SALT` when `AUTH_KEY` is unconfigured,
	 * and allows `'wpcy-test-salt'` ONLY when `WPCY_TESTING` is explicitly enabled.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_secure_auth_constants_and_explicit_wpcy_testing_flag(): void {
		define( 'WPCY_TESTING', true );
		$this->assertSame( 'wpcy-test-salt', SecretBox::resolve_auth_salt() );

		// Real `wp-config.php` SECURE_AUTH constants always take precedence over `WPCY_TESTING`.
		define( 'SECURE_AUTH_KEY', 'prod-secure-key-aabbccddeeff' );
		define( 'SECURE_AUTH_SALT', 'prod-secure-salt-112233445566' );
		$this->assertSame( 'prod-secure-key-aabbccddeeff|prod-secure-salt-112233445566', SecretBox::resolve_auth_salt() );

		$box    = new SecretBox( 'provider:weixiaoduo-mall' );
		$cipher = $box->seal( 'WXD-PROD-KEY' );
		$this->assertIsString( $cipher );
		$this->assertSame( 'WXD-PROD-KEY', $box->open( $cipher ) );
	}
}
