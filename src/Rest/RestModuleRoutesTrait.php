<?php
/**
 * RestModule route registration for wpcy/v1 endpoints.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Connectivity\PublicAssets\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RestModule route registration for wpcy/v1 endpoints.
 */
trait RestModuleRoutesTrait {

	/**
	 * Register this task's routes on wpcy/v1.
	 *
	 * @since 4.0.0
	 */
	public function register_routes(): void {
		$writer         = new DocumentWriter( $this->repository );
		$settings       = new SettingsController( $writer );
		$network        = new NetworkSettingsController( $writer );
		$diagnostics    = new DiagnosticsController( $this->checker );
		$client_probe   = new ClientProbeController( $this->repository );
		$profile        = new ProfileSuggestController();
		$residency      = new ResidencyController();
		$site_blocklist = new SiteBlocklistController( null, $this->repository );
		$migration      = new MigrationReportController();
		$recovery       = new RecoveryController( new RecoveryActions( $this->repository ) );
		$binding        = new BindingController( $this->repository, null, $this->logger );
		$wallet         = new WalletController( $this->repository, null, $this->logger );
		$stats          = new StatsController( $this->counters() );
		$event_log      = new EventsController( $this->events() );
		$suite          = new SuiteController();
		$tools          = new ToolsController( $this->repository, $this->checker );
		$manifest_ctrl  = new ManifestController( $this->manifest ?? new Manifest( $this->repository ) );
		( new ProvidersController( null, $this->repository, $this->logger ) )->register_routes();
		( new AgentController( $this->repository ) )->register_routes();

		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $settings, 'get_item' ),
					'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $settings, 'update_item' ),
					'permission_callback' => array( Permissions::class, 'manage_options_write' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/network-settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $network, 'get_item' ),
					'permission_callback' => array( Permissions::class, 'manage_network_read' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $network, 'update_item' ),
					'permission_callback' => array( Permissions::class, 'manage_network_write' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/diagnostics',
			array(
				'methods'             => 'GET',
				'callback'            => array( $diagnostics, 'get_item' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/diagnostics/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( $diagnostics, 'run' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/diagnostics/security',
			array(
				'methods'             => 'GET',
				'callback'            => array( $diagnostics, 'get_security' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/diagnostics/security/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( $diagnostics, 'run_security' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/diagnostics/conflicts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $suite, 'get_conflicts' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/suite/provision',
			array(
				'methods'             => 'POST',
				'callback'            => array( $suite, 'provision' ),
				'permission_callback' => array( SuiteController::class, 'permission_provision' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/diagnostics/client-probe',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $client_probe, 'get_item' ),
					'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $client_probe, 'update_item' ),
					'permission_callback' => array( Permissions::class, 'manage_options_write' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/profile/suggest',
			array(
				'methods'             => 'GET',
				'callback'            => array( $profile, 'get_item' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				'args'                => array(
					'locale'   => array(
						'type'      => 'string',
						'required'  => false,
						'maxLength' => 64,
					),
					'timezone' => array(
						'type'      => 'string',
						'required'  => false,
						'maxLength' => 64,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/residency/ruleset',
			array(
				'methods'             => 'GET',
				'callback'            => array( $residency, 'get_ruleset' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/residency/protected',
			array(
				'methods'             => 'GET',
				'callback'            => array( $residency, 'get_protected' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/residency/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $residency, 'test_url' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/site-blocklist',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $site_blocklist, 'get_item' ),
					'permission_callback' => array( SiteBlocklistController::class, 'permission_read' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $site_blocklist, 'update_item' ),
					'permission_callback' => array( SiteBlocklistController::class, 'permission_write' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/site-blocklist/presets',
			array(
				'methods'             => 'GET',
				'callback'            => array( $site_blocklist, 'get_presets' ),
				'permission_callback' => array( SiteBlocklistController::class, 'permission_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/residency/log',
			array(
				'methods'             => 'GET',
				'callback'            => array( $residency, 'get_log' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				'args'                => array(
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => ResidencyController::PER_PAGE_DEFAULT,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/migration/report',
			array(
				'methods'             => 'GET',
				'callback'            => array( $migration, 'get_item' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/recovery',
			array(
				'methods'             => 'POST',
				'callback'            => array( $recovery, 'update_item' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/binding',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $binding, 'get_item' ),
					'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $binding, 'delete_item' ),
					'permission_callback' => array( Permissions::class, 'manage_options_write' ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/binding/start',
			array(
				'methods'             => 'POST',
				'callback'            => array( $binding, 'start' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/wallet/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $wallet, 'get_status' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/wallet/redeem',
			array(
				'methods'             => 'POST',
				'callback'            => array( $wallet, 'redeem' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => array( $stats, 'get_item' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				'args'                => array(
					'days' => array(
						'type'     => 'integer',
						'required' => false,
						'default'  => 7,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( $event_log, 'get_items' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				'args'                => array(
					'per_page' => array(
						'type'    => 'integer',
						'default' => EventsController::PER_PAGE_DEFAULT,
					),
					'type'     => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/binding/challenge',
			array(
				'methods'             => 'GET',
				'callback'            => array( $binding, 'challenge' ),
				'permission_callback' => array( BindingController::class, 'public_read' ),
				'args'                => array(
					'id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tools/clear-transients',
			array(
				'methods'             => 'POST',
				'callback'            => array( $tools, 'clear_transients' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tools/maintenance',
			array(
				'methods'             => 'POST',
				'callback'            => array( $tools, 'set_maintenance' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tools/snapshot',
			array(
				'methods'             => 'GET',
				'callback'            => array( $tools, 'get_snapshot' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tools/audit',
			array(
				'methods'             => 'GET',
				'callback'            => array( $tools, 'get_audit' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tools/audit/fix',
			array(
				'methods'             => 'POST',
				'callback'            => array( $tools, 'fix_audit' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tools/catalog/refresh',
			array(
				'methods'             => 'POST',
				'callback'            => array( $tools, 'refresh_public_catalog' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/tools/dismiss-fleet-promo',
			array(
				'methods'             => 'POST',
				'callback'            => array( $tools, 'dismiss_fleet_promo' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/manifest',
			array(
				'methods'             => 'GET',
				'callback'            => array( $manifest_ctrl, 'get_item' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/manifest/refresh',
			array(
				'methods'             => 'POST',
				'callback'            => array( $manifest_ctrl, 'refresh' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);
	}
}
