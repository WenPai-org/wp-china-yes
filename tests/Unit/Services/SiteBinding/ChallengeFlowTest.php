<?php
/**
 * Site-binding state machine: start → pending → confirm → bound → revoke.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Services\SiteBinding;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Rest\BindingController;
use WenPai\ChinaYes\Rest\RestError;
use WenPai\ChinaYes\Services\Entitlements\Client as EntitlementsClient;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Services\SiteBinding\ChallengeClient;
use WenPai\ChinaYes\Services\SiteBinding\SiteBindingModule;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WenPai\ChinaYes\Tests\Unit\Rest\RestStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/wp-binding-stubs.php';

require_once __DIR__ . '/ChallengeFlowTestTrait.php';

/**
 * Acceptance: pending 200 with token; GET /binding has no credential; log sink has no plaintext.
 */
class ChallengeFlowTest extends TestCase {
	use ChallengeFlowTestTrait;

	/**
	 * Pending public endpoint is 200 and contains the token.
	 */
	public function test_pending_public_challenge_returns_token() {
		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$started = $module->start();
		$this->assertIsArray( $started );
		$this->assertSame( 'pending', $started['status'] );
		$this->assertSame( $this->start_fixture['challenge_id'], $started['challenge_id'] );
		$this->assertArrayNotHasKey( 'challenge_token', $started );
		$this->assertArrayNotHasKey( 'credential', $started );

		$pending = ( new BindingController( null, $module ) )->get_item( new WP_REST_Request() );
		$this->assertSame( 'pending', $pending->get_data()['status'] );
		$this->assertArrayNotHasKey( 'credential', $pending->get_data() );
		$this->assertArrayNotHasKey( 'challenge_token', $pending->get_data() );

		$controller            = new BindingController( null, $module );
		$request               = new WP_REST_Request();
		$request->params['id'] = $this->start_fixture['challenge_id'];
		$response              = $controller->challenge( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( $this->start_fixture['challenge_token'], $data['challenge_token'] );
	}

	/**
	 * GET /binding never includes credential or challenge_token, before or after bind.
	 */
	public function test_get_binding_json_has_no_credential() {
		$module = $this->module();
		$empty  = ( new BindingController( null, $module ) )->get_item( new WP_REST_Request() );
		$this->assertSame( 200, $empty->get_status() );
		$this->assertSame(
			array(
				'status'     => 'unbound',
				'site_hash'  => null,
				'bound_at'   => null,
				'last_error' => null,
			),
			$empty->get_data()
		);
		$this->assertArrayNotHasKey( 'credential', $empty->get_data() );
		$this->assertArrayNotHasKey( 'challenge_token', $empty->get_data() );

		$this->queue_json( $this->start_fixture );
		$module->start();
		$this->queue_json( $this->confirm_fixture );
		$bound = $module->confirm();
		$this->assertIsArray( $bound );
		$this->assertSame( 'bound', $bound['status'] );
		$this->assertSame( $this->confirm_fixture['site_hash'], $bound['site_hash'] );
		$this->assertNotNull( $bound['bound_at'] );
		$this->assertArrayNotHasKey( 'credential', $bound );
		$this->assertArrayNotHasKey( 'challenge_token', $bound );

		$stored = get_option( Schema::SITE_IDENTITY );
		$this->assertIsArray( $stored );
		$cipher = $stored['binding']['credential'];
		$this->assertIsString( $cipher );
		$this->assertNotSame( $this->confirm_fixture['credential'], $cipher );
		$this->assertNull( $stored['binding']['challenge_id'] );

		$response = ( new BindingController( null, $module ) )->get_item( new WP_REST_Request() );
		$data     = $response->get_data();
		$this->assertSame( 'bound', $data['status'] );
		$this->assertArrayNotHasKey( 'credential', $data );
		$this->assertArrayNotHasKey( 'challenge_token', $data );
		$encoded = json_encode( $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- unit assertion payload.
		$this->assertIsString( $encoded );
		$this->assertStringNotContainsString( $this->confirm_fixture['credential'], $encoded );
		$this->assertStringNotContainsString( $this->start_fixture['challenge_token'], $encoded );
	}

	/**
	 * Logger sink never contains the fixture credential or challenge token.
	 */
	public function test_log_sink_does_not_leak_fixture_secrets() {
		$logger = new Logger(
			'debug',
			static function ( $level, $message, $context ) {
				BindingStore::$log_sink .= $level . ' ' . $message . ' ' . wp_json_encode( $context ) . "\n";
			}
		);
		$module = $this->module( $logger );

		$this->queue_json( $this->start_fixture );
		$module->start();
		$this->queue_json( $this->confirm_fixture );
		$module->confirm();

		BindingStore::$responses[] = new WP_Error( 'http_request_failed', 'timeout ' . $this->confirm_fixture['credential'] );
		$client                    = new ChallengeClient( $logger );
		$client->start(
			array(
				'site_url'       => 'https://example.test',
				'site_uuid'      => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
				'plugin_version' => '4.0.0',
			)
		);

		$sink = BindingStore::$log_sink;
		$this->assertStringNotContainsString( $this->confirm_fixture['credential'], $sink );
		$this->assertStringNotContainsString( $this->start_fixture['challenge_token'], $sink );
		$this->assertStringNotContainsString( 'challenge_token', $sink );
		$this->assertStringNotContainsString( 'credential', $sink );
	}

	/**
	 * Confirm writes Idempotency-Key; revoke clears the sealed credential.
	 */
	public function test_confirm_sends_idempotency_key_and_revoke_clears_credential() {
		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$module->start();
		$this->assertNotEmpty( BindingStore::$requests );
		$start_headers = BindingStore::$requests[0]['args']['headers'];
		$this->assertArrayHasKey( 'Idempotency-Key', $start_headers );
		$this->assertNotSame( '', $start_headers['Idempotency-Key'] );
		$this->assertStringContainsString( '/v1/site-connections', BindingStore::$requests[0]['url'] );
		$this->assertStringNotContainsString( '/v1/v1/', BindingStore::$requests[0]['url'] );

		$this->queue_json( $this->confirm_fixture );
		$module->confirm();
		$confirm_req = null;
		foreach ( BindingStore::$requests as $row ) {
			if ( false !== strpos( $row['url'], '/confirm' ) ) {
				$confirm_req = $row;
			}
		}
		$this->assertIsArray( $confirm_req );
		$this->assertStringContainsString( '/v1/site-connections/' . $this->start_fixture['challenge_id'] . '/confirm', $confirm_req['url'] );
		$this->assertArrayHasKey( 'Idempotency-Key', $confirm_req['args']['headers'] );

		$this->queue_json( array( 'revoked' => true ) );
		$revoked = $module->revoke();
		$this->assertSame( 'revoked', $revoked['status'] );
		$this->assertNull( $revoked['site_hash'] );
		$this->assertNull( $revoked['bound_at'] );
		$stored = get_option( Schema::SITE_IDENTITY );
		$this->assertNull( $stored['binding']['credential'] );
		$this->assertNull( $stored['binding']['challenge_id'] );
		$this->assertNull( $stored['binding']['site_hash'] );
		$this->assertNull( $stored['binding']['bound_at'] );

		$revoke_req = null;
		foreach ( BindingStore::$requests as $row ) {
			if ( false !== strpos( $row['url'], '/sites/' ) && false !== strpos( $row['url'], '/connection' ) ) {
				$revoke_req = $row;
			}
		}
		$this->assertIsArray( $revoke_req );
		$this->assertSame( 'DELETE', $revoke_req['args']['method'] );
		$this->assertStringContainsString( '/v1/sites/' . $this->confirm_fixture['site_hash'] . '/connection', $revoke_req['url'] );
		$this->assertSame(
			'Bearer ' . $this->confirm_fixture['credential'],
			$revoke_req['args']['headers'][ ChallengeClient::AUTH_HEADER ]
		);
		$this->assertStringNotContainsString( $this->confirm_fixture['credential'], BindingStore::$log_sink );
	}

	/**
	 * Empty API and non-HTTPS URLs do not outbound; DEFAULT_API (license.wenpai.net) is enabled.
	 */
	public function test_empty_and_non_https_blocked_while_default_production_api_allowed() {
		BindingStore::$api = '';
		$module            = $this->module();
		$result            = $module->start();
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_binding_unavailable', $result->get_error_code() );
		$this->assertSame( '暂时无法连接文派服务，请稍后重试。', $result->get_error_message() );
		$this->assertSame( array(), BindingStore::$requests );

		$module->register();
		$this->assertSame( array(), BindingStore::$requests );

		BindingStore::$api = 'http://insecure.wpcy.test/v1';
		$this->assertFalse( ChallengeClient::outbound_allowed() );
		$blocked = $this->module()->start();
		$this->assertInstanceOf( WP_Error::class, $blocked );
		$this->assertSame( array(), BindingStore::$requests );

		BindingStore::$api = ChallengeClient::DEFAULT_API;
		$this->assertTrue( ChallengeClient::outbound_allowed() );
		$this->assertSame( 'https://license.wenpai.net/v1', ChallengeClient::api_root() );

		$unavailable = ChallengeClient::unavailable();
		$this->assertSame( 'wpcy_binding_unavailable', $unavailable->get_error_code() );
		$this->assertSame( '暂时无法连接文派服务，请稍后重试。', $unavailable->get_error_message() );
	}

	/**
	 * Site UUID is generated once and reused on the challenge body.
	 */
	public function test_site_uuid_is_stable_across_start() {
		$module = $this->module();
		$first  = ( new Repository() )->get_identity()['site_uuid'];
		$this->queue_json( $this->start_fixture );
		$module->start();
		$second = ( new Repository() )->get_identity()['site_uuid'];
		$this->assertSame( $first, $second );
		$this->assertSame( 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee', $first );

		$body = json_decode( BindingStore::$requests[0]['args']['body'], true );
		$this->assertSame( $first, $body['site_uuid'] );
		$this->assertSame( BindingStore::$site_url, $body['site_url'] );
		$this->assertArrayHasKey( 'plugin_version', $body );
	}

	/**
	 * Start confirms in the same request when the license server is ready.
	 */
	public function test_start_confirms_in_same_request_when_ready() {
		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$started = $module->start();

		$this->assertIsArray( $started );
		$this->assertSame( 'bound', $started['status'] );
		$this->assertSame( $this->confirm_fixture['site_hash'], $started['site_hash'] );
		$this->assertNotNull( $started['bound_at'] );
		$this->assertSame( array(), BindingStore::$cron );
	}

	/**
	 * Start stays pending and retries via cron until confirm succeeds.
	 */
	public function test_start_pending_retries_via_cron_then_binds() {
		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$started = $module->start();
		$this->assertIsArray( $started );
		$this->assertSame( 'pending', $started['status'] );
		$this->assertNotEmpty( BindingStore::$cron );
		$this->assertSame( SiteBindingModule::CRON_HOOK, BindingStore::$cron[0]['hook'] );

		$this->queue_json( $this->confirm_fixture );
		$module->cron_confirm();
		$snap = $module->snapshot();
		$this->assertSame( 'bound', $snap['status'] );
		$this->assertSame( $this->confirm_fixture['site_hash'], $snap['site_hash'] );
	}

	/**
	 * Ten failed confirm attempts mark the challenge failed.
	 */
	public function test_confirm_retries_mark_failed_after_ten_attempts() {
		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$module->start();
		$this->assertSame( 'pending', $module->snapshot()['status'] );

		for ( $i = 0; $i < SiteBindingModule::MAX_CONFIRM_ATTEMPTS; $i++ ) {
			$module->cron_confirm();
			if ( 'failed' === $module->snapshot()['status'] ) {
				break;
			}
		}

		$this->assertSame( 'failed', $module->snapshot()['status'] );
		$this->assertIsArray( $module->snapshot()['last_error'] );
		$this->assertSame( 'wpcy_binding_start_failed', $module->snapshot()['last_error']['code'] );
	}

	/**
	 * Localhost and private hosts fail fast with 400 wpcy_binding_local_site and zero HTTP requests.
	 */
	public function test_start_rejects_local_or_private_host_with_400() {
		$module = $this->module();
		foreach ( array( 'http://localhost:8888', 'http://127.0.0.1:8080', 'http://192.168.1.50', 'https://dev.local', 'https://example.test' ) as $url ) {
			BindingStore::$site_url = $url;
			BindingStore::$requests = array();
			$result                 = $module->start();
			$this->assertInstanceOf( WP_Error::class, $result, 'Expected rejection for ' . $url );
			$this->assertSame( 'wpcy_binding_local_site', $result->get_error_code() );
			$this->assertSame( 400, $result->get_error_data()['status'] );
			$this->assertSame( array(), BindingStore::$requests );
		}

		// Filter override allows local host explicitly when requested.
		BindingStore::$site_url = 'http://localhost:8888';
		add_filter(
			'wpcy_binding_allow_local_host',
			static function (): bool {
				return true;
			}
		);
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$allowed = $module->start();
		$this->assertIsArray( $allowed );
		$this->assertSame( 'bound', $allowed['status'] );
	}

	/**
	 * Expired challenge in cron_confirm() marks failed immediately without waiting 10 retries, and persists last_error.
	 */
	public function test_cron_confirm_marks_failed_immediately_when_challenge_expired() {
		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$started = $module->start();
		$this->assertIsArray( $started );
		$this->assertSame( 'pending', $started['status'] );
		$this->assertIsArray( $started['last_error'] );
		$this->assertSame( 'wpcy_binding_start_failed', $started['last_error']['code'] );

		// Expire the challenge transient.
		$key                           = SiteBindingModule::TRANSIENT_PREFIX . $this->start_fixture['challenge_id'];
		RestStore::$transients[ $key ] = array(
			'challenge_token' => $this->start_fixture['challenge_token'],
			'expires_at'      => '2020-01-01T00:00:00Z',
		);

		$module->cron_confirm();
		$snap = $module->snapshot();
		$this->assertSame( 'failed', $snap['status'] );
		$this->assertIsArray( $snap['last_error'] );
		$this->assertSame( 'wpcy_binding_not_pending', $snap['last_error']['code'] );
		$this->assertSame( array(), BindingStore::$cron );
	}

	/**
	 * BindingController enforces multisite allow_site_override=false lock on start and delete.
	 */
	public function test_binding_controller_enforces_multisite_network_lock() {
		OptionStore::$multisite                                = true;
		RestStore::$caps['manage_network_options']             = false;
		OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] = array(
			'schema_version'      => 2,
			'allow_site_override' => false,
		);
		$repo       = new Repository();
		$controller = new BindingController( $repo );

		$start_res = $controller->start( new WP_REST_Request() );
		$this->assertInstanceOf( WP_Error::class, $start_res );
		$this->assertSame( 'wpcy_network_locked', $start_res->get_error_code() );
		$this->assertSame( 403, $start_res->get_error_data()['status'] );

		$del_res = $controller->delete_item( new WP_REST_Request() );
		$this->assertInstanceOf( WP_Error::class, $del_res );
		$this->assertSame( 'wpcy_network_locked', $del_res->get_error_code() );
		$this->assertSame( 403, $del_res->get_error_data()['status'] );
	}
}
