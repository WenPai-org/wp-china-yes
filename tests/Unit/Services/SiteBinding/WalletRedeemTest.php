<?php
/**
 * Unit tests for Crockford Base32 recharge card redemption, LogScrubber masking, and WalletController.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Services\SiteBinding;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\LogScrubber;
use WenPai\ChinaYes\Rest\Permissions;
use WenPai\ChinaYes\Rest\WalletController;
use WenPai\ChinaYes\Services\SiteBinding\ProvisioningClient;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningModule;
use WenPai\ChinaYes\Services\SiteBinding\SiteBindingModule;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WenPai\ChinaYes\Tests\Unit\Rest\RestStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/wp-binding-stubs.php';

/**
 * Verifies calm recharge card redemption normalization, zero-plaintext logging, and Bearer auth.
 */
class WalletRedeemTest extends TestCase {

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
	 * `redeem_card` normalizes Crockford Base32 input, updates wallet cache, uses Bearer token when provisioned,
	 * and never leaks plaintext card codes or service tokens to logs.
	 */
	public function test_redeem_card_normalizes_crockford_base32_and_never_logs_plaintext(): void {
		$this->assertSame(
			'WP-PROMO-7K4M-9P2Q-3V8X',
			ProvisioningClient::normalize_card_code( '  wp-promo - 7k4m  9p2q-3v8x ' )
		);
		$this->assertSame(
			'WP-CASH-0111-2345-6789',
			ProvisioningClient::normalize_card_code( 'wp_cash_o1il23456789' )
		);
		$this->assertSame( '', ProvisioningClient::normalize_card_code( 'WP-CASH-UUUU-2345-6789' ) );
		$this->assertSame( '', ProvisioningClient::normalize_card_code( 'WP-UNKNOWN-7K4M-9P2Q-3V8X' ) );
		$this->assertSame( '', ProvisioningClient::normalize_card_code( 'short' ) );

		// LogScrubber scrubs recharge card codes and scoped service tokens directly.
		$scrubber = new LogScrubber();
		$scrubbed = $scrubber->scrub( 'Failed code WP-PROMO-7K4M-9P2Q-3V8X with token wpw_wpmind_9f8a1234abcd' );
		$this->assertStringNotContainsString( 'WP-PROMO-7K4M-9P2Q-3V8X', $scrubbed );
		$this->assertStringNotContainsString( 'wpw_wpmind_9f8a1234abcd', $scrubbed );

		$logger = $this->logger();
		$repo   = new Repository( $logger );
		$this->bind_site( $repo, $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();

		// Invalid code rejected before any network call.
		$bad = $provisioning->redeem_card( 'not-a-valid-card' );
		$this->assertInstanceOf( WP_Error::class, $bad );
		$this->assertSame( 'wpcy_invalid_card_code', $bad->get_error_code() );

		// Error path from server never leaks card code in log sink.
		$raw_card_input            = '  wp-promo-7k4m 9p2q-3v8x ';
		BindingStore::$responses[] = new WP_Error( 'http_request_failed', 'timeout on WP-PROMO-7K4M-9P2Q-3V8X' );
		$net_fail                  = $provisioning->redeem_card( $raw_card_input );
		$this->assertInstanceOf( WP_Error::class, $net_fail );
		$this->assertStringNotContainsString( 'WP-PROMO-7K4M-9P2Q-3V8X', BindingStore::$log_sink );
		$this->assertStringNotContainsString( '7k4m', strtolower( BindingStore::$log_sink ) );

		// Successful redemption via WalletController (nonce + manage_options).
		RestStore::$nonces['valid-nonce'] = true;
		$req                              = new WP_REST_Request();
		$req->headers['x-wp-nonce']       = 'valid-nonce';
		$this->assertTrue( Permissions::manage_options_write( $req ) );

		$this->queue_json(
			array(
				'points_added'  => 5000,
				'bucket_type'   => 'scoped_promo',
				'code_hint'     => 'WP-PROMO-****-3V8X',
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
				),
			)
		);

		$req->json  = array(
			'code'            => $raw_card_input,
			'source_service'  => 'wp-china-yes',
			'idempotency_key' => 'redeem_client_01J_FIXED',
		);
		$controller = new WalletController( $repo, $provisioning, $logger );
		$response   = $controller->redeem( $req );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['redeemed'] );
		$this->assertSame( 5000, $data['points_added'] );
		$this->assertSame( 19500, $data['wallet_status']['available_for_service'] );

		$redeem_req  = end( BindingStore::$requests );
		$redeem_body = json_decode( (string) $redeem_req['args']['body'], true );
		$this->assertSame( 'WP-PROMO-7K4M-9P2Q-3V8X', $redeem_body['code'] );
		$this->assertSame( 'wp-china-yes', $redeem_body['source_service'] );
		$this->assertSame( 'redeem_client_01J_FIXED', $redeem_body['idempotency_key'] );
		$this->assertSame( 'redeem_client_01J_FIXED', $redeem_req['args']['headers']['Idempotency-Key'] );

		// Cached wallet is immediately visible via `wenpai_site_identity`.
		$identity = apply_filters( 'wenpai_site_identity', null );
		$this->assertSame( 19500, $identity['wallet_status']['available_for_service'] );
		$this->assertSame( 5000, $identity['wallet_status']['breakdown']['scoped_promo'] );

		// When a scoped service token is provisioned, `/api/v1/wallet/redeem` sends Bearer `wpw_*`.
		$scoped_token = 'wpw_wpmind_1234567890abcdef1234567890abcdef1234567890abcdef';
		$this->queue_json(
			array(
				'credential_id' => 'cred_01J_REDEEM',
				'service_slug'  => 'wpmind',
				'token'         => $scoped_token,
				'prefix'        => 'wpw_wpmind_1234',
				'scopes'        => array( 'read', 'charge', 'redeem' ),
			)
		);
		$this->assertIsArray( apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read', 'charge', 'redeem' ) ) );

		$this->queue_json(
			array(
				'points_added'  => 20000,
				'bucket_type'   => 'cash',
				'code_hint'     => 'WP-CASH-****-6789',
				'wallet_status' => array(
					'configured'            => true,
					'balance'               => 39500,
					'available_for_service' => 39500,
					'breakdown'             => array(
						'cash'         => 34500,
						'gift'         => 0,
						'scoped_promo' => 5000,
					),
					'status'                => 'healthy',
				),
			)
		);
		$scoped_res = $provisioning->redeem_card( 'WP-CASH-2345-6789-ABCD', 'wpmind' );
		$this->assertIsArray( $scoped_res );
		$this->assertSame( 39500, $scoped_res['wallet_status']['available_for_service'] );
		$scoped_req = end( BindingStore::$requests );
		$this->assertSame( 'Bearer ' . $scoped_token, $scoped_req['args']['headers']['Authorization'] );
		$this->assertArrayNotHasKey( 'X-WenPai-Signature', $scoped_req['args']['headers'] );
	}

	/**
	 * Bind a site via SiteBindingModule fixtures.
	 *
	 * @param Repository $repo   Repository.
	 * @param Logger     $logger Logger.
	 */
	private function bind_site( Repository $repo, Logger $logger ): void {
		$site_binding = new SiteBindingModule( $repo, $logger );
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$started = $site_binding->start();
		$this->assertIsArray( $started );
		$this->assertSame( 'bound', $started['status'] );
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
