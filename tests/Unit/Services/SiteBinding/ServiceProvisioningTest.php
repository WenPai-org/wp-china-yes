<?php
/**
 * Unit tests for WPCY Passport hooks and per-service token provisioning.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Services\SiteBinding;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Providers\SecretBox;
use WenPai\ChinaYes\Services\SiteBinding\ProvisioningClient;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningModule;
use WenPai\ChinaYes\Services\SiteBinding\SiteBindingModule;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WenPai\ChinaYes\Tests\Unit\Rest\RestStore;
use WP_Error;

require_once __DIR__ . '/wp-binding-stubs.php';
require_once dirname( __DIR__, 2 ) . '/Rest/wp-network-admin-stubs.php';

/**
 * Verifies the four canonical passport hooks and per-service sealed storage.
 */
class ServiceProvisioningTest extends TestCase {

	/**
	 * Challenge start fixture.
	 *
	 * @var array{challenge_id: string, challenge_token: string, expires_at: string}
	 */
	private $start_fixture;

	/**
	 * Challenge confirm fixture.
	 *
	 * @var array{site_hash: string, credential: string}
	 */
	private $confirm_fixture;

	/**
	 * Reset in-memory stores and fixtures before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		RestStore::reset();
		OptionStore::reset();
		BindingStore::reset();

		$this->start_fixture               = $this->load_fixture( 'challenge-start.json' );
		$this->confirm_fixture             = $this->load_fixture( 'challenge-confirm.json' );
		BindingStore::$api                 = 'https://mock.wpcy.test/v1';
		RestStore::$caps['manage_options'] = true;
		RestStore::$nonces['test-nonce']   = true;
		$_SERVER['REQUEST_METHOD']         = 'POST';
		$_SERVER['HTTP_X_WP_NONCE']        = 'test-nonce';
	}

	/**
	 * Clean up request superglobals after each test.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_X_WP_NONCE'], $_POST['_wpnonce'], $_POST['nonce'] );
		parent::tearDown();
	}

	/**
	 * `wenpai_site_identity` returns sanitized read-only identity with zero secrets, tokens, or emails.
	 */
	public function test_site_identity_filter_exposes_sanitized_fields_with_zero_secrets_or_emails(): void {
		$logger       = $this->logger();
		$repo         = new Repository( $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();

		$unbound = apply_filters( 'wenpai_site_identity', null );
		$this->assertIsArray( $unbound );
		$this->assertFalse( $unbound['bound'] );
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $unbound['site_uuid'] );
		$this->assertSame( '', $unbound['account_label'] );
		$this->assertFalse( $unbound['wallet_status']['configured'] );
		$this->assertArrayNotHasKey( 'credential', $unbound );
		$this->assertArrayNotHasKey( 'token', $unbound );
		$this->assertArrayNotHasKey( 'email', $unbound );

		// Bind site and populate cache with dirty email/secret fields to prove strict sanitization.
		$this->bind_site( $repo, $logger );
		update_option(
			ServiceProvisioningModule::WALLET_CACHE_OPTION,
			array(
				'account_label' => 'owner@example.com',
				'wallet_status' => array(
					'configured'            => true,
					'balance'               => 19500,
					'available_for_service' => 19500,
					'breakdown'             => array(
						'cash'         => 14500,
						'gift'         => 0,
						'scoped_promo' => 5000,
					),
					'status'                => 'healthy',
					'token'                 => 'wpw_wpmind_should_never_leak_999',
					'email'                 => 'owner@example.com',
				),
			),
			false
		);

		$bound = apply_filters( 'wenpai_site_identity', null );
		$this->assertTrue( $bound['bound'] );
		$this->assertSame( '', $bound['account_label'] );
		$this->assertSame( 19500, $bound['wallet_status']['balance'] );
		$this->assertSame( 14500, $bound['wallet_status']['breakdown']['cash'] );
		$this->assertSame( 5000, $bound['wallet_status']['breakdown']['scoped_promo'] );

		$encoded = (string) wp_json_encode( $bound );
		$this->assertStringNotContainsString( 'owner@example.com', $encoded );
		$this->assertStringNotContainsString( 'wpw_wpmind_should_never_leak_999', $encoded );
		$this->assertStringNotContainsString( $this->confirm_fixture['credential'], $encoded );

		// Non-email display label passes through cleanly.
		update_option(
			ServiceProvisioningModule::WALLET_CACHE_OPTION,
			array(
				'account_label' => '文派团队账号',
				'wallet_status' => $bound['wallet_status'],
			),
			false
		);
		$labeled = apply_filters( 'wenpai_site_identity', null );
		$this->assertSame( '文派团队账号', $labeled['account_label'] );
	}

	/**
	 * `wenpai_request_service_token` seals per-service tokens via SecretBox (autoload=false)
	 * and `wenpai_service_credential` enforces strict per-service isolation.
	 */
	public function test_request_and_retrieve_service_credential_with_per_service_isolation(): void {
		$logger = $this->logger();
		$repo   = new Repository( $logger );
		$this->bind_site( $repo, $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();

		// Honor custom staging API base via `wpcy_provisioning_api` filter.
		add_filter(
			ProvisioningClient::FILTER_API,
			static function () {
				return 'https://staging-license.wenpai.test';
			}
		);

		$wpmind_token   = 'wpw_wpmind_9f8a1b2c3d4e5f60718293a4';
		$motusnap_token = 'wpw_motusnap_11223344556677889900aabb';

		$this->queue_json(
			array(
				'credential_id'      => 'cred_01J_WPMIND',
				'service_slug'       => 'wpmind',
				'token'              => $wpmind_token,
				'prefix'             => 'wpw_wpmind_9f8a',
				'scopes'             => array( 'read', 'charge' ),
				'expires_at'         => '2027-12-31T23:59:59Z',
				'monthly_cap_points' => 50000,
				'wallet_status'      => array(
					'configured'            => true,
					'balance'               => 14500,
					'available_for_service' => 14500,
					'breakdown'             => array(
						'cash'         => 14500,
						'gift'         => 0,
						'scoped_promo' => 0,
					),
					'status'                => 'healthy',
				),
			)
		);

		$issued = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read', 'charge' ) );
		$this->assertIsArray( $issued );
		$this->assertSame( 'cred_01J_WPMIND', $issued['credential_id'] );
		$this->assertSame( 'wpmind', $issued['service_slug'] );
		$this->assertSame( 'wpw_wpmind_9f8a', $issued['prefix'] );
		$this->assertSame( array( 'read', 'charge' ), $issued['scopes'] );
		$this->assertArrayNotHasKey( 'token', $issued );

		// Verify signed request target & canonical HMAC-SHA256 headers.
		$issue_req = end( BindingStore::$requests );
		$this->assertIsArray( $issue_req );
		$this->assertSame( 'https://staging-license.wenpai.test/api/v1/provisioning/issue', $issue_req['url'] );
		$headers = $issue_req['args']['headers'];
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $headers['X-WenPai-Site-UUID'] );
		$canonical    = "POST\n/api/v1/provisioning/issue\n"
			. $headers['X-WenPai-Timestamp'] . "\n"
			. $headers['X-WenPai-Nonce'] . "\n"
			. hash( 'sha256', (string) $issue_req['args']['body'] );
		$expected_sig = hash_hmac( 'sha256', $canonical, $this->confirm_fixture['credential'] );
		$this->assertTrue( hash_equals( $expected_sig, $headers['X-WenPai-Signature'] ) );

		// Verify encrypted storage via SecretBox('wpcy_service_provisioning') and autoload=false.
		$stored_raw = OptionStore::$options[ ServiceProvisioningModule::CREDENTIALS_OPTION ] ?? null;
		$this->assertIsArray( $stored_raw );
		$this->assertFalse( OptionStore::$autoloads[ ServiceProvisioningModule::CREDENTIALS_OPTION ] );
		$this->assertFalse( OptionStore::$autoloads[ ServiceProvisioningModule::WALLET_CACHE_OPTION ] );
		$this->assertStringNotContainsString( $wpmind_token, (string) wp_json_encode( $stored_raw ) );
		$direct_box = new SecretBox( ServiceProvisioningModule::SECRET_PURPOSE );
		$this->assertSame( $wpmind_token, $direct_box->open( (string) $stored_raw['wpmind']['sealed_token'] ) );

		// Provision a second service (`motusnap`) and verify strict per-service isolation.
		$this->queue_json(
			array(
				'credential_id' => 'cred_01J_SNAP',
				'service_slug'  => 'motusnap',
				'token'         => $motusnap_token,
				'prefix'        => 'wpw_motusnap_1122',
				'scopes'        => array( 'shots:render' ),
				'expires_at'    => null,
			)
		);
		$issued_snap = apply_filters( 'wenpai_request_service_token', null, 'motusnap', array( 'shots:render' ) );
		$this->assertIsArray( $issued_snap );

		$cred_mind = apply_filters( 'wenpai_service_credential', null, 'wpmind' );
		$this->assertIsArray( $cred_mind );
		$this->assertSame( $wpmind_token, $cred_mind['token'] );
		$this->assertSame( 'wpw_wpmind_9f8a', $cred_mind['prefix'] );
		$this->assertSame( array( 'read', 'charge' ), $cred_mind['scopes'] );
		$this->assertSame( '2027-12-31T23:59:59Z', $cred_mind['expires_at'] );

		$cred_snap = apply_filters( 'wenpai_service_credential', null, 'motusnap' );
		$this->assertIsArray( $cred_snap );
		$this->assertSame( $motusnap_token, $cred_snap['token'] );
		$this->assertNotSame( $cred_mind['token'], $cred_snap['token'] );
		$this->assertNull( $cred_snap['expires_at'] );

		// Unprovisioned or invalid slug returns null.
		$this->assertNull( apply_filters( 'wenpai_service_credential', null, 'bisheng' ) );
		$this->assertNull( apply_filters( 'wenpai_service_credential', null, '../invalid' ) );

		// Logs never contain raw tokens or credentials.
		$this->assertStringNotContainsString( $wpmind_token, BindingStore::$log_sink );
		$this->assertStringNotContainsString( $motusnap_token, BindingStore::$log_sink );
		$this->assertStringNotContainsString( $this->confirm_fixture['credential'], BindingStore::$log_sink );
	}

	/**
	 * `wenpai_request_service_token` rejects unbound sites and users lacking required capability.
	 */
	public function test_request_service_token_rejects_unbound_and_unauthorized_callers(): void {
		$logger       = $this->logger();
		$repo         = new Repository( $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();

		// Unbound site rejected with 412 WP_Error and zero outbound requests.
		$unbound_res = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $unbound_res );
		$this->assertSame( 'wpcy_site_not_bound', $unbound_res->get_error_code() );
		$this->assertSame( array(), BindingStore::$requests );

		// Bind site, then revoke manage_options capability.
		$this->bind_site( $repo, $logger );
		RestStore::$caps['manage_options'] = false;
		$forbidden                         = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $forbidden );
		$this->assertSame( 'wpcy_provisioning_forbidden', $forbidden->get_error_code() );
		$this->assertSame( 403, $forbidden->get_error_data()['status'] );

		// In network admin, requires manage_network_options even if manage_options is true.
		RestStore::$network_admin                  = true;
		RestStore::$caps['manage_options']         = true;
		RestStore::$caps['manage_network_options'] = false;
		$net_forbidden                             = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $net_forbidden );
		$this->assertSame( 'wpcy_provisioning_forbidden', $net_forbidden->get_error_code() );
	}

	/**
	 * Disconnecting via `SiteBindingModule::revoke()` revokes provisioning server-side,
	 * wipes all locally sealed service credentials, and fires `wenpai_site_unbound`.
	 */
	public function test_site_unbind_calls_provisioning_revoke_wipes_credentials_and_fires_action(): void {
		$logger       = $this->logger();
		$repo         = new Repository( $logger );
		$site_binding = $this->bind_site( $repo, $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();

		$this->queue_json(
			array(
				'credential_id' => 'cred_01J_WIPE',
				'service_slug'  => 'wpmind',
				'token'         => 'wpw_wpmind_aabbccddeeff0011223344',
				'prefix'        => 'wpw_wpmind_aabb',
				'scopes'        => array( 'read' ),
			)
		);
		$issued = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read' ) );
		$this->assertIsArray( $issued );
		$this->assertIsArray( apply_filters( 'wenpai_service_credential', null, 'wpmind' ) );

		$unbound_uuid = null;
		add_action(
			'wenpai_site_unbound',
			static function ( $site_uuid ) use ( &$unbound_uuid ) {
				$unbound_uuid = $site_uuid;
			}
		);

		$this->queue_json( array( 'revoked' => true ) ); // DELETE /v1/sites/{hash}/connection.
		$this->queue_json( array( 'revoked' => true ) ); // POST /api/v1/provisioning/revoke.
		$revoked = $site_binding->revoke();

		$this->assertSame( 'revoked', $revoked['status'] );
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $unbound_uuid );
		$this->assertArrayNotHasKey( ServiceProvisioningModule::CREDENTIALS_OPTION, OptionStore::$options );
		$this->assertArrayNotHasKey( ServiceProvisioningModule::WALLET_CACHE_OPTION, OptionStore::$options );
		$this->assertNull( apply_filters( 'wenpai_service_credential', null, 'wpmind' ) );

		$prov_revoke = null;
		foreach ( BindingStore::$requests as $row ) {
			if ( false !== strpos( $row['url'], '/api/v1/provisioning/revoke' ) ) {
				$prov_revoke = $row;
			}
		}
		$this->assertIsArray( $prov_revoke );
		$this->assertSame( ProvisioningClient::TIMEOUT_REVOKE, $prov_revoke['args']['timeout'] );
		$revoke_headers   = $prov_revoke['args']['headers'];
		$revoke_canonical = "POST\n/api/v1/provisioning/revoke\n"
			. $revoke_headers['X-WenPai-Timestamp'] . "\n"
			. $revoke_headers['X-WenPai-Nonce'] . "\n"
			. hash( 'sha256', (string) $prov_revoke['args']['body'] );
		$this->assertTrue(
			hash_equals(
				hash_hmac( 'sha256', $revoke_canonical, $this->confirm_fixture['credential'] ),
				$revoke_headers['X-WenPai-Signature']
			)
		);
		$decoded_body = json_decode( (string) $prov_revoke['args']['body'], true );
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $decoded_body['site_uuid'] );
		$this->assertTrue( $decoded_body['all'] );
	}

	/**
	 * Bind a site via SiteBindingModule fixtures.
	 *
	 * @param Repository $repo   Repository.
	 * @param Logger     $logger Logger.
	 * @return SiteBindingModule
	 */
	private function bind_site( Repository $repo, Logger $logger ): SiteBindingModule {
		$site_binding = new SiteBindingModule( $repo, $logger );
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$started = $site_binding->start();
		$this->assertIsArray( $started );
		$this->assertSame( 'bound', $started['status'] );
		return $site_binding;
	}

	/**
	 * Build capturing logger.
	 *
	 * @return Logger
	 */
	private function logger(): Logger {
		return new Logger(
			'debug',
			static function ( $level, $message, $context ) {
				BindingStore::$log_sink .= $level . ' ' . $message . ' ' . wp_json_encode( $context ) . "\n";
			}
		);
	}

	/**
	 * Queue a 200 JSON response.
	 *
	 * @param array<string, mixed> $payload Response payload.
	 */
	private function queue_json( array $payload ): void {
		BindingStore::$responses[] = array(
			'code' => 200,
			'body' => wp_json_encode( $payload ),
		);
	}

	/**
	 * Load a mock-license fixture.
	 *
	 * @param string $name File name.
	 * @return array<string, mixed>
	 */
	private function load_fixture( string $name ): array {
		$path = dirname( __DIR__, 3 ) . '/fixtures/mock-license/' . $name;
		$raw  = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$this->assertIsString( $raw );
		$decoded = json_decode( $raw, true );
		$this->assertIsArray( $decoded );
		return $decoded;
	}
}
