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

/**
 * Acceptance: 403 without cap, 403 bad nonce, unknown keys dropped, unknown action.
 */
trait PermissionsHarnessTrait {

	/**
	 * Reset bags.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		RestStore::reset();
		OptionStore::reset();
		RestError::reset();
		$_POST = array();
	}

	/**
	 * Clear POST.
	 *
	 * @return void
	 */
	protected function tearDown(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		$_POST = array();
		parent::tearDown();
	}

	/**
	 * Settings controller for PUT/GET tests.
	 *
	 * @return SettingsController
	 */
	private function settings_controller(): SettingsController {
		return new SettingsController( new DocumentWriter( new Repository() ) );
	}
}
