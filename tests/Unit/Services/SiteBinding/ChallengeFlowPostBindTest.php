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
 * Covers post-bind suite filter, local revoke fallback, and entitlement refresh hooks.
 */
class ChallengeFlowPostBindTest extends TestCase {
	use ChallengeFlowTestTrait;

	/**
	 * Suite-wide site binding filter reports managed state and never leaks sealed credentials.
	 */
	public function test_suite_binding_filter_reports_state_without_credential() {
		$module  = $this->module();
		$unbound = $module->filter_suite_binding();
		$this->assertTrue( $unbound['managed'] );
		$this->assertSame( 'wp-china-yes', $unbound['provider'] );
		$this->assertFalse( $unbound['bound'] );
		$this->assertArrayNotHasKey( 'credential', $unbound );

		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$module->start();

		$bound = $module->filter_suite_binding();
		$this->assertTrue( $bound['bound'] );
		$this->assertSame( 'bound', $bound['status'] );
		$this->assertNotEmpty( $bound['site_hash'] );
		$this->assertStringContainsString( 'wpcy-licenses', $bound['manage_url'] );
		$this->assertArrayNotHasKey( 'credential', $bound );
	}

	/**
	 * Local revoke still succeeds and never logs the credential when server revoke fails.
	 */
	public function test_revoke_succeeds_locally_when_server_unreachable() {
		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$module->start();

		BindingStore::$responses[] = new WP_Error( 'http_request_failed', 'network down' );
		$revoked                   = $module->revoke();

		$this->assertSame( 'revoked', $revoked['status'] );
		$stored = get_option( Schema::SITE_IDENTITY );
		$this->assertNull( $stored['binding']['credential'] );
		$this->assertStringNotContainsString( $this->confirm_fixture['credential'], BindingStore::$log_sink );
	}

	/**
	 * Binding confirmation triggers entitlement refresh via `wpcy_site_bound` and unlocks WhiteLabel.
	 */
	public function test_confirm_triggers_entitlement_refresh_and_unlocks_whitelabel() {
		$repo              = new Repository();
		$entitlement_calls = array();
		$hook_payload      = null;

		$ent_client   = new EntitlementsClient(
			null,
			function ( string $url, array $args ) use ( &$entitlement_calls ) {
				$entitlement_calls[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => wp_json_encode(
						array(
							'entitlements' => array(
								array(
									'id'      => 'wpcy-oem-01',
									'service' => 'oem',
									'tier'    => 'agency',
									'status'  => 'active',
									'quota'   => array(),
								),
							),
						)
					),
				);
			},
			BindingStore::$api
		);
		$entitlements = new EntitlementsModule( $repo, null, $ent_client );
		$entitlements->register();

		add_action(
			'wpcy_site_bound',
			static function ( $snapshot ) use ( &$hook_payload ) {
				$hook_payload = $snapshot;
			}
		);

		$this->assertFalse( WhiteLabel::is_entitled() );

		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$bound = $module->start();

		$this->assertIsArray( $bound );
		$this->assertSame( 'bound', $bound['status'] );
		$this->assertIsArray( $hook_payload );
		$this->assertSame( 'bound', $hook_payload['status'] );
		$this->assertArrayNotHasKey( 'credential', $hook_payload );

		$this->assertCount( 1, $entitlement_calls );
		$this->assertStringContainsString(
			'/v1/sites/' . $this->confirm_fixture['site_hash'] . '/entitlements',
			$entitlement_calls[0]['url']
		);
		$this->assertSame(
			'Bearer ' . $this->confirm_fixture['credential'],
			$entitlement_calls[0]['args']['headers'][ EntitlementsClient::AUTH_HEADER ]
		);
		$this->assertTrue( WhiteLabel::is_entitled() );
	}

	/**
	 * Upstream failure or throwing listener during post-bind refresh never fails bind confirmation.
	 */
	public function test_confirm_remains_successful_when_post_bind_refresh_fails() {
		$repo              = new Repository();
		$entitlement_calls = 0;

		$ent_client   = new EntitlementsClient(
			null,
			static function () use ( &$entitlement_calls ) {
				++$entitlement_calls;
				return new WP_Error( 'http_request_failed', 'upstream 503' );
			},
			BindingStore::$api
		);
		$entitlements = new EntitlementsModule( $repo, null, $ent_client );
		$entitlements->register();

		add_action(
			'wpcy_site_bound',
			static function () {
				throw new \RuntimeException( 'Simulated third-party hook failure' );
			}
		);

		$module = $this->module();
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$bound = $module->start();

		$this->assertIsArray( $bound );
		$this->assertSame( 'bound', $bound['status'] );
		$this->assertSame( $this->confirm_fixture['site_hash'], $bound['site_hash'] );
		$this->assertSame( 1, $entitlement_calls );
		$this->assertFalse( WhiteLabel::is_entitled() );
		$this->assertNotEmpty( get_transient( EntitlementsModule::TRANSIENT_BACKOFF ) );
	}
}
