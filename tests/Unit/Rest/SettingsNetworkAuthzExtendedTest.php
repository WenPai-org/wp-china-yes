<?php
/**
 * PUT /settings: network-scope roots and allow_site_override locks.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Rest\DocumentWriter;
use WenPai\ChinaYes\Rest\NetworkSettingsController;
use WenPai\ChinaYes\Rest\RestModule;
use WenPai\ChinaYes\Rest\RestError;
use WenPai\ChinaYes\Rest\SettingsController;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/wp-rest-stubs.php';
require_once __DIR__ . '/wp-rest-action-stub.php';
require_once __DIR__ . '/SettingsNetworkAuthzHarnessTrait.php';

/**
 * Single-site and multisite groups for the subsite write rules.
 */
class SettingsNetworkAuthzExtendedTest extends TestCase {

	use SettingsNetworkAuthzHarnessTrait;

	/**
	 * Single site: once the profile is confirmed, PUT {"profile":"domestic"}
	 * with the same profile records nothing; a real switch records one event.
	 */
	public function test_single_site_confirmed_unchanged_profile_put_records_no_profile_set() {
		$this->assertTrue( ( new Repository() )->set( 'profile_confirmed_at', '2026-10-19T12:00:00Z' ) );

		$this->put( array( 'profile' => 'domestic' ) );
		$this->put( array( 'profile' => 'domestic' ) );
		$this->assertSame( 0, $this->profile_set_count() );

		$this->put( array( 'profile' => 'crossborder' ) );
		$this->assertSame( 1, $this->profile_set_count() );
	}

	/**
	 * Subsite, unlocked: once the profile is confirmed, an unchanged profile PUT
	 * records nothing; a real switch records one event.
	 */
	public function test_unlocked_subsite_confirmed_unchanged_profile_put_records_no_profile_set() {
		$this->multisite( true );
		$this->assertTrue( ( new Repository() )->set( 'profile_confirmed_at', '2026-10-19T12:00:00Z' ) );

		$this->put( array( 'profile' => 'domestic' ) );
		$this->put( array( 'profile' => 'domestic' ) );
		$this->assertSame( 0, $this->profile_set_count() );

		$this->put( array( 'profile' => 'mixed' ) );
		$this->assertSame( 1, $this->profile_set_count() );
	}

	/**
	 * First confirmation semantics (kept on purpose; flip here if the rule
	 * changes): with no stored timestamp, PUT of the unchanged default profile
	 * records exactly one profile_set and writes the timestamp; repeating it
	 * records nothing more.
	 */
	public function test_first_confirmation_of_unchanged_profile_records_one_profile_set() {
		$this->assertNull( ( new Repository() )->get( 'profile_confirmed_at' ) );

		$this->put( array( 'profile' => 'domestic' ) );
		$this->assertSame( 1, $this->profile_set_count() );
		$this->assertIsString( ( new Repository() )->get( 'profile_confirmed_at' ) );

		$this->put( array( 'profile' => 'domestic' ) );
		$this->assertSame( 1, $this->profile_set_count() );
	}

	/**
	 * Regression (#162 review): onboarding confirms domestic and Connect
	 * switches to crossborder within the same second. The switch PUT writes the
	 * same timestamp, so the document equals the one put_site() just saved and
	 * update_option() returns false; the switch still records one profile_set.
	 */
	public function test_single_site_same_second_confirm_then_switch_records_switch() {
		$this->freeze_clock( '2026-10-20T03:00:00Z' );

		$this->put( array( 'profile' => 'domestic' ) );
		$this->assertSame( 1, $this->profile_set_count() );

		$this->put( array( 'profile' => 'crossborder' ) );
		$this->assertSame( 2, $this->profile_set_count() );
		$last = RestStore::$actions[ count( RestStore::$actions ) - 1 ];
		$this->assertSame( 'crossborder', $last['args'][1]['profile'] );
		$this->assertSame( 'crossborder', ( new Repository() )->get( 'profile' ) );
		$this->assertSame( '2026-10-20T03:00:00Z', ( new Repository() )->get( 'profile_confirmed_at' ) );
	}

	/**
	 * Same-second switch with a timestamp of that second already stored: the
	 * switch records exactly one profile_set (single site and unlocked subsite).
	 */
	public function test_same_second_switch_with_confirmed_profile_records_one_profile_set() {
		foreach ( array( false, true ) as $multisite ) {
			OptionStore::reset();
			RestStore::reset();
			if ( $multisite ) {
				$this->multisite( true );
			}
			$this->freeze_clock( '2026-10-20T03:00:00Z' );
			$this->assertTrue( ( new Repository() )->set( 'profile_confirmed_at', '2026-10-20T03:00:00Z' ) );

			$this->put( array( 'profile' => 'domestic' ) );
			$this->assertSame( 0, $this->profile_set_count() );

			$this->put( array( 'profile' => 'crossborder' ) );
			$this->assertSame( 1, $this->profile_set_count(), $multisite ? 'unlocked subsite' : 'single site' );
		}
	}

	/**
	 * Subsite, locked: same-second profile PUTs never record profile_set and
	 * never write the timestamp.
	 */
	public function test_locked_subsite_same_second_profile_put_records_nothing() {
		$this->multisite( false );
		$this->freeze_clock( '2026-10-20T03:00:00Z' );

		$this->put( array( 'profile' => 'domestic' ) );
		$this->put( array( 'profile' => 'domestic' ) );

		$this->assertSame( 0, $this->profile_set_count() );
		$this->assertNull( ( new Repository() )->get( 'profile_confirmed_at' ) );
	}

	/**
	 * Subsite: modules.site_blocklist echoed unchanged is accepted (not 400) and
	 * never stored in the site overrides.
	 */
	public function test_subsite_unchanged_site_blocklist_echo_is_accepted_and_not_stored() {
		$this->multisite( true );
		$network_before = OptionStore::$site_options;
		$doc            = $this->full_document();
		$this->assertArrayHasKey( 'site_blocklist', $doc['modules'] );

		$response = $this->put(
			array(
				'modules'      => array( 'site_blocklist' => $doc['modules']['site_blocklist'] ),
				'connectivity' => array( 'heartbeat' => 'on' ),
			)
		);

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$overrides = get_option( Schema::SITE_OVERRIDES );
		$this->assertIsArray( $overrides );
		$this->assertSame( 'on', $overrides['connectivity']['heartbeat'] );
		$this->assertFalse( isset( $overrides['modules']['site_blocklist'] ) );
		$this->assertSame( $network_before, OptionStore::$site_options );
	}

	/**
	 * Regression: PUT /network-settings (registered route, manage_network_options
	 * + nonce) still changes network-scope roots after the subsite checks.
	 */
	public function test_network_settings_route_still_writes_network_roots() {
		$this->multisite( false );
		RestStore::$caps['manage_network_options'] = true;
		RestStore::$nonces['n']                    = true;

		$route = $this->route( '/network-settings', 'PUT' );
		$this->assertSame( array( NetworkSettingsController::class, 'update_item' ), array( get_class( $route['callback'][0] ), $route['callback'][1] ) );

		$request                        = new WP_REST_Request();
		$request->headers['x-wp-nonce'] = 'n';
		$request->json                  = array(
			'data_residency' => array( 'ruleset_version' => 7 ),
			'apps'           => array( 'disabled' => array( 'demo' ) ),
			'diagnostics'    => array( 'scheduled_checks' => false ),
		);
		$this->assertTrue( call_user_func( $route['permission_callback'], $request ) );

		$response = call_user_func( $route['callback'], $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$network = OptionStore::$site_options[ Schema::NETWORK_SETTINGS ];
		$this->assertSame( 7, $network['data_residency']['ruleset_version'] );
		$this->assertSame( array( 'demo' ), $network['apps']['disabled'] );
		$this->assertFalse( $network['diagnostics']['scheduled_checks'] );
		$this->assertFalse( $network['allow_site_override'] );
		$this->assertArrayNotHasKey( Schema::SITE_OVERRIDES, OptionStore::$options );
	}

	/**
	 * Single site: a client still echoing the removed announcements root is not
	 * rejected; the root is dropped and never stored.
	 */
	public function test_single_site_legacy_announcements_root_is_dropped() {
		$response = $this->put(
			array(
				'announcements' => array( 'dismissed' => array( 'a1' ) ),
				'connectivity'  => array( 'heartbeat' => 'on' ),
			)
		);

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$stored = get_option( Schema::SETTINGS );
		$this->assertSame( 'on', $stored['connectivity']['heartbeat'] );
		$this->assertArrayNotHasKey( 'announcements', $stored );
		$this->assertArrayNotHasKey( 'announcements', $response->get_data() );
	}

	/**
	 * Subsite: announcements is no longer a network-scope root, so sending it is
	 * neither 403 nor stored in site overrides or the network document.
	 */
	public function test_subsite_legacy_announcements_root_is_dropped_not_forbidden() {
		$this->multisite( true );
		$network_before = OptionStore::$site_options;

		$response = $this->put(
			array(
				'announcements' => array( 'dismissed' => array( 'a1' ) ),
				'connectivity'  => array( 'heartbeat' => 'on' ),
			)
		);

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$overrides = get_option( Schema::SITE_OVERRIDES );
		$this->assertIsArray( $overrides );
		$this->assertSame( 'on', $overrides['connectivity']['heartbeat'] );
		$this->assertArrayNotHasKey( 'announcements', $overrides );
		$this->assertSame( $network_before, OptionStore::$site_options );
	}

	/**
	 * PUT /network-settings: the removed root in the body is dropped, other
	 * network roots still save, and a stored legacy root is cleared.
	 */
	public function test_network_settings_legacy_announcements_root_is_dropped() {
		$this->multisite( true );
		OptionStore::$site_options[ Schema::NETWORK_SETTINGS ]['announcements'] = array( 'dismissed' => array( 'old' ) );
		RestStore::$caps['manage_network_options']                              = true;
		RestStore::$nonces['n'] = true;

		$route                          = $this->route( '/network-settings', 'PUT' );
		$request                        = new WP_REST_Request();
		$request->headers['x-wp-nonce'] = 'n';
		$request->json                  = array(
			'announcements'  => array( 'dismissed' => array( 'a1' ) ),
			'data_residency' => array( 'ruleset_version' => 7 ),
		);
		$this->assertTrue( call_user_func( $route['permission_callback'], $request ) );

		$response = call_user_func( $route['callback'], $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$network = OptionStore::$site_options[ Schema::NETWORK_SETTINGS ];
		$this->assertSame( 7, $network['data_residency']['ruleset_version'] );
		$this->assertArrayNotHasKey( 'announcements', $network );
	}

}
