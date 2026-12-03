<?php
/**
 * REST permission, nonce, schema, and recovery action tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Rest;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\RecoveryPage;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Rest\DiagnosticsController;
use WenPai\ChinaYes\Rest\DocumentWriter;
use WenPai\ChinaYes\Rest\NetworkSettingsController;
use WenPai\ChinaYes\Rest\Permissions;
use WenPai\ChinaYes\Rest\RecoveryActions;
use WenPai\ChinaYes\Rest\RecoveryController;
use WenPai\ChinaYes\Rest\RestError;
use WenPai\ChinaYes\Rest\RestModule;
use WenPai\ChinaYes\Rest\SettingsController;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/wp-rest-stubs.php';
require_once __DIR__ . '/PermissionsHarnessTrait.php';

/**
 * Acceptance: 403 without cap, 403 bad nonce, unknown keys dropped, unknown action.
 */
class PermissionsTest extends TestCase {

	use PermissionsHarnessTrait;

	/**
	 * GET /settings without manage_options is 403 wpcy_forbidden.
	 */
	public function test_get_settings_without_manage_options_is_forbidden() {
		$request = new WP_REST_Request();
		$result  = Permissions::manage_options_read( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_forbidden', $result->get_error_code() );
		$data = $result->get_error_data();
		$this->assertSame( 403, $data['status'] );
		$this->assertArrayHasKey( 'request_id', $data );
	}

	/**
	 * PUT /settings with a bad nonce is 403 even when the user can manage_options.
	 */
	public function test_put_settings_bad_nonce_is_forbidden() {
		RestStore::$caps['manage_options'] = true;
		$request                           = new WP_REST_Request();
		$request->headers['x-wp-nonce']    = 'not-a-nonce';

		$result = Permissions::manage_options_write( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_forbidden', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
	}

	/**
	 * Missing nonce header is also 403.
	 */
	public function test_put_settings_missing_nonce_is_forbidden() {
		RestStore::$caps['manage_options'] = true;
		$result                            = Permissions::manage_options_write( new WP_REST_Request() );
		$this->assertSame( 'wpcy_forbidden', $result->get_error_code() );
	}

	/**
	 * Unknown keys on PUT are dropped; HTTP 200; the key is absent.
	 */
	public function test_put_settings_unknown_key_is_dropped_and_200() {
		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array(
			'not_a_real_key' => 'drop-me',
			'recovery_mode'  => true,
		);

		$response = $controller->update_item( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayNotHasKey( 'not_a_real_key', $data );
		$this->assertTrue( $data['recovery_mode'] );
		$this->assertArrayHasKey( RestError::HEADER, $response->get_headers() );
	}

	/**
	 * Type / enum failures are wpcy_invalid_schema 400, not a silent default.
	 */
	public function test_put_settings_invalid_type_is_schema_error() {
		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array( 'recovery_mode' => 'yes' );

		$result = $controller->update_item( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_invalid_schema', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * PUT v1 public_assets array is wpcy_invalid_schema.
	 */
	public function test_put_v1_public_assets_array_is_schema_error() {
		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array(
			'connectivity' => array(
				'public_assets' => array( 'google_fonts' ),
			),
		);
		$result        = $controller->update_item( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_invalid_schema', $result->get_error_code() );
	}

	/**
	 * Frozen connect page PUTs a string avatar; both sides store that value.
	 */
	public function test_put_legacy_avatar_string_expands_both_sides() {
		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array(
			'connectivity' => array(
				'avatar' => 'off',
			),
		);
		$response      = $controller->update_item( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$data = $response->get_data();
		$this->assertSame( 'off', $data['connectivity']['avatar'] );
		$this->assertArrayNotHasKey( 'avatar_admin', $data['connectivity'] );
		$this->assertArrayNotHasKey( 'avatar_frontend', $data['connectivity'] );

		$repo = new Repository();
		$this->assertSame( 'off', $repo->get( 'connectivity.avatar' ) );
		$stored = $repo->all();
		$this->assertSame( 'off', $stored['connectivity']['avatar'] );
	}

	/**
	 * Unknown avatar string is still wpcy_invalid_schema.
	 */
	public function test_put_invalid_avatar_string_is_schema_error() {
		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array(
			'connectivity' => array(
				'avatar' => 'gravatar',
			),
		);
		$result        = $controller->update_item( $request );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_invalid_schema', $result->get_error_code() );
	}

	/**
	 * PUT a different profile applies D2 defaults then merges the rest of the body.
	 */
	public function test_put_profile_switch_applies_defaults() {
		$controller    = $this->settings_controller();
		$request       = new WP_REST_Request();
		$request->json = array(
			'profile'      => 'crossborder',
			'modules'      => array( 'notice_control' => false ),
			'connectivity' => array(
				'wordpress_org' => 'auto',
			),
		);
		$response      = $controller->update_item( $request );
		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$data = $response->get_data();
		$this->assertSame( 'crossborder', $data['profile'] );
		$this->assertSame( 'auto', $data['connectivity']['wordpress_org'] );
		$this->assertSame( 'admin', $data['connectivity']['public_assets']['scope'] );
		$this->assertSame( 'cravatar_cn', $data['connectivity']['avatar'] );
		$this->assertSame( 'on', $data['connectivity']['heartbeat'] );
		$this->assertSame( 'block', $data['connectivity']['dashboard_feeds'] );
		$this->assertArrayNotHasKey( 'admin_assets', $data );
		$this->assertFalse( $data['modules']['notice_control'] );
	}

	/**
	 * Illegal recovery action is wpcy_recovery_unknown_action.
	 */
	public function test_unknown_recovery_action_is_bad_request() {
		$controller      = new RecoveryController( new RecoveryActions( new Repository() ) );
		$request         = new WP_REST_Request();
		$request->params = array( 'action' => 'explode' );

		$result = $controller->update_item( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wpcy_recovery_unknown_action', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * Action disable_rewrites turns rewrite switches off and sets recovery_mode.
	 */
	public function test_disable_rewrites_sets_recovery_and_turns_rewrites_off() {
		$repo    = new Repository();
		$actions = new RecoveryActions( $repo );
		$this->assertTrue( $actions->apply( RecoveryActions::DISABLE_REWRITES ) );

		$this->assertTrue( $repo->get( 'recovery_mode' ) );
		$this->assertSame( 'off', $repo->get( 'connectivity.wordpress_org' ) );
		$this->assertSame( array(), $repo->get( 'connectivity.public_assets.items' ) );
		$this->assertSame( 'off', $repo->get( 'connectivity.avatar' ) );
	}

	/**
	 * Action disable_modules turns optional modules off and sets recovery_mode.
	 */
	public function test_disable_modules_sets_recovery_and_turns_modules_off() {
		$repo = new Repository();
		$repo->set( 'modules.notice_control', true );
		$repo->set( 'modules.windfonts', true );
		$actions = new RecoveryActions( $repo );
		$this->assertTrue( $actions->apply( RecoveryActions::DISABLE_MODULES ) );

		$this->assertTrue( $repo->get( 'recovery_mode' ) );
		$this->assertFalse( $repo->get( 'modules.notice_control' ) );
		$this->assertFalse( $repo->get( 'modules.windfonts' ) );
	}

	/**
	 * Action exit only clears the flag. Previously disabled rewrites stay off.
	 */
	public function test_exit_clears_flag_and_does_not_restore_rewrites() {
		$repo    = new Repository();
		$actions = new RecoveryActions( $repo );
		$actions->apply( RecoveryActions::DISABLE_REWRITES );
		$actions->apply( RecoveryActions::EXIT );

		$this->assertFalse( $repo->get( 'recovery_mode' ) );
		$this->assertSame( 'off', $repo->get( 'connectivity.wordpress_org' ) );
		$this->assertSame( array(), $repo->get( 'connectivity.public_assets.items' ) );
		$this->assertSame( 'off', $repo->get( 'connectivity.avatar' ) );
	}

	/**
	 * GET /settings returns the full object and a request-id header.
	 */
	public function test_get_settings_returns_full_object() {
		$controller = $this->settings_controller();
		$response   = $controller->get_item( new WP_REST_Request() );
		$data       = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $data['recovery_mode'] );
		$this->assertArrayHasKey( 'connectivity', $data );
		$this->assertSame( 'cravatar_cn', $data['connectivity']['avatar'] );
		$this->assertArrayNotHasKey( 'avatar_admin', $data['connectivity'] );
		$this->assertArrayNotHasKey( 'avatar_frontend', $data['connectivity'] );
		$this->assertArrayNotHasKey( 'credential', $data );
	}

	/**
	 * GET /diagnostics wraps Checker latest() as { targets }.
	 */
	public function test_get_diagnostics_returns_targets_envelope() {
		RestStore::$transients[ Checker::STORE_KEY ] = array(
			array(
				'target'     => 'cdnjs.admincdn.com',
				'result'     => Checker::RESULT_OK,
				'latency_ms' => 12,
				'checked_at' => '2026-09-04T12:00:00Z',
				'suggestion' => null,
			),
		);

		$controller = new DiagnosticsController( new Checker() );
		$response   = $controller->get_item( new WP_REST_Request() );
		$data       = $response->get_data();

		$this->assertArrayHasKey( 'targets', $data );
		$this->assertCount( 1, $data['targets'] );
		$this->assertSame( 'cdnjs.admincdn.com', $data['targets'][0]['target'] );
		$this->assertSame( Checker::RESULT_OK, $data['targets'][0]['result'] );
		$this->assertNull( $data['targets'][0]['suggestion'] );
	}

}
