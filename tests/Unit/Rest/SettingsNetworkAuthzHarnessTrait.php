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

/**
 * Single-site and multisite groups for the subsite write rules.
 */
trait SettingsNetworkAuthzHarnessTrait {

	/**
	 * Clock passed to the controller; null uses RestError::now().
	 *
	 * @var (callable(): string)|null
	 */
	private $clock = null;

	/**
	 * Reset bags.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		$this->clock = null;
		RestStore::reset();
		OptionStore::reset();
		RestError::reset();
		Repository::reset_warning_dedupe();
	}

	/*
	 * Single site.
	 */

	/**
	 * One registered wpcy/v1 route handler by path and method.
	 *
	 * @param string $path   Route path.
	 * @param string $method HTTP method.
	 * @return array<string, mixed>
	 */
	private function route( string $path, string $method ): array {
		( new RestModule( new Repository() ) )->register_routes();
		foreach ( RestStore::$routes as $row ) {
			if ( $path !== $row['route'] ) {
				continue;
			}
			foreach ( $row['args'] as $handler ) {
				if ( is_array( $handler ) && isset( $handler['methods'] ) && $method === $handler['methods'] ) {
					return $handler;
				}
			}
		}
		$this->fail( 'route not registered: ' . $method . ' ' . $path );
	}

	/**
	 * Changed values for all three network-scope roots.
	 *
	 * @return array<string, mixed>
	 */
	private function network_changes(): array {
		return array(
			'data_residency' => array( 'ruleset_version' => 7 ),
			'apps'           => array( 'disabled' => array( 'demo' ) ),
			'diagnostics'    => array( 'scheduled_checks' => false ),
		);
	}

	/**
	 * Switch to multisite with a stored network document.
	 *
	 * @param bool $allow allow_site_override.
	 * @return void
	 */
	private function multisite( bool $allow ): void {
		OptionStore::$multisite         = true;
		$network                        = Defaults::network_settings();
		$network['allow_site_override'] = $allow;
		OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] = $network;
	}

	/**
	 * GET /settings body, as a client would echo it back.
	 *
	 * @return array<string, mixed>
	 */
	private function full_document(): array {
		$data = $this->controller()->get_item( new WP_REST_Request() )->get_data();
		$this->assertIsArray( $data );
		return $data;
	}

	/**
	 * PUT /settings with a JSON body.
	 *
	 * @param array<string, mixed> $body Body.
	 * @return WP_REST_Response|WP_Error
	 */
	private function put( array $body ) {
		$request       = new WP_REST_Request();
		$request->json = $body;
		return $this->controller()->update_item( $request );
	}

	/**
	 * Number of profile_set events recorded so far.
	 *
	 * @return int
	 */
	private function profile_set_count(): int {
		$count = 0;
		foreach ( RestStore::$actions as $action ) {
			if ( 'wpcy_events_record' === $action['tag'] && 'profile_set' === $action['args'][0] ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Controller under test.
	 *
	 * @return SettingsController
	 */
	private function controller(): SettingsController {
		return new SettingsController( new DocumentWriter( new Repository() ), $this->clock );
	}

	/**
	 * Give the controller a fixed clock (every PUT lands in the same second).
	 *
	 * @param string $now UTC ISO 8601 timestamp.
	 * @return void
	 */
	private function freeze_clock( string $now ): void {
		$this->clock = static function () use ( $now ): string {
			return $now;
		};
	}
}
