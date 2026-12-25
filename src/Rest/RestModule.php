<?php
/**
 * REST namespace wpcy/v1. Later tasks hang extra routes on this module.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Admin\RecoveryPage;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Connectivity\PublicAssets\Manifest;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Stats\Counters;
use WenPai\ChinaYes\Stats\Events;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers settings, network-settings, diagnostics, residency, recovery, and binding.
 */
final class RestModule implements Module {
	use RestModuleRoutesTrait;

	/**
	 * REST namespace.
	 *
	 * @since 4.0.0
	 */
	public const NAMESPACE = 'wpcy/v1';

	/**
	 * Settings access.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Diagnostics probes.
	 *
	 * @var Checker
	 */
	private Checker $checker;

	/**
	 * Hidden recovery page. Null constructs the default.
	 *
	 * @var RecoveryPage|null
	 */
	private $recovery_page;

	/**
	 * Daily counters. Null constructs a default.
	 *
	 * @var Counters|null
	 */
	private $counters;

	/**
	 * Event log. Null constructs a default.
	 *
	 * @var Events|null
	 */
	private $events;

	/**
	 * Signed mirror manifest client.
	 *
	 * @var Manifest|null
	 */
	private ?Manifest $manifest;

	/**
	 * Kernel logger.
	 *
	 * @var Logger|null
	 */
	private ?Logger $logger;

	/**
	 * Constructor. Does not register hooks.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository        $repository    Settings access.
	 * @param Checker|null      $checker       Probe runner.
	 * @param RecoveryPage|null $recovery_page Hidden admin page.
	 * @param Counters|null     $counters      Daily counters.
	 * @param Events|null       $events        Event log.
	 * @param Manifest|null     $manifest      Signed mirror manifest client.
	 * @param Logger|null       $logger        Failure sink.
	 */
	public function __construct( Repository $repository, $checker = null, $recovery_page = null, $counters = null, $events = null, ?Manifest $manifest = null, ?Logger $logger = null ) {
		$this->repository    = $repository;
		$this->recovery_page = $recovery_page instanceof RecoveryPage ? $recovery_page : null;
		$this->counters      = $counters instanceof Counters ? $counters : null;
		$this->events        = $events instanceof Events ? $events : null;
		$this->manifest      = $manifest;
		$this->logger        = $logger;
		$this->checker       = $checker instanceof Checker
			? $checker
			: new Checker( null, null, null, $repository, null, $this->events() );
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'rest';
	}

	/**
	 * Every scene: rest_api_init runs after plugins_loaded, before REST_REQUEST.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return Environment::CONTEXTS;
	}

	/**
	 * No module graph edges.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * Hook rest_api_init and the recovery page. Constructor does not register hooks.
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'attach_request_id' ), 10, 3 );
		$this->recovery_page()->register();
	}

	/**
	 * Add X-WPCY-Request-Id on wpcy/v1 responses, including errors.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed           $response Response.
	 * @param mixed           $server   Server.
	 * @param WP_REST_Request $request  Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return mixed
	 */
	public function attach_request_id( $response, $server, WP_REST_Request $request ) {
		unset( $server );
		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/' . self::NAMESPACE ) ) {
			return $response;
		}

		if ( is_object( $response ) && method_exists( $response, 'header' ) ) {
			$response->header( RestError::HEADER, RestError::request_id() );
		}

		return $response;
	}

	/**
	 * Hidden recovery page.
	 *
	 * @since 4.0.0
	 */
	public function recovery_page(): RecoveryPage {
		if ( ! $this->recovery_page instanceof RecoveryPage ) {
			$this->recovery_page = new RecoveryPage( new RecoveryActions( $this->repository ) );
		}

		return $this->recovery_page;
	}

	/**
	 * Counters used by GET /stats.
	 *
	 * @since 4.0.0
	 */
	private function counters(): Counters {
		if ( ! $this->counters instanceof Counters ) {
			$this->counters = new Counters( $this->repository );
		}

		return $this->counters;
	}

	/**
	 * Events used by GET /events.
	 *
	 * @since 4.0.0
	 */
	private function events(): Events {
		if ( ! $this->events instanceof Events ) {
			$this->events = new Events( $this->repository );
		}

		return $this->events;
	}
}
