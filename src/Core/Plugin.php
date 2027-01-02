<?php
/**
 * 4.0 kernel bootstrap: config → registry → scene register().
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

use WenPai\ChinaYes\Admin\AdminModule;
use WenPai\ChinaYes\Admin\Announcements\AnnouncementsModule;
use WenPai\ChinaYes\Admin\MaintenanceModule;
use WenPai\ChinaYes\Admin\NoticeControl\NoticeControlModule;
use WenPai\ChinaYes\Agent\AgentAbilities;
use WenPai\ChinaYes\Apps\AppsModule;
use WenPai\ChinaYes\Apps\CachedEntitlements;
use WenPai\ChinaYes\Config\MultisiteStore;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Connectivity\AdminLocale\AdminLocaleModule;
use WenPai\ChinaYes\Connectivity\Avatar\AvatarModule;
use WenPai\ChinaYes\Connectivity\Captcha\CaptchaModule;
use WenPai\ChinaYes\Connectivity\DashboardFeeds\DashboardFeedsModule;
use WenPai\ChinaYes\Connectivity\Heartbeat\HeartbeatModule;
use WenPai\ChinaYes\Connectivity\IconPhotos\IconPhotosModule;
use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Connectivity\PublicAssets\AssetMap;
use WenPai\ChinaYes\Connectivity\PublicAssets\BrowserFallbackLoader;
use WenPai\ChinaYes\Connectivity\PublicAssets\Manifest;
use WenPai\ChinaYes\Connectivity\PublicAssets\PublicAssetsModule;
use WenPai\ChinaYes\Connectivity\PublicAssets\SlowResourceRuleset;
use WenPai\ChinaYes\Connectivity\WooCommerce\WooCommerceModule;
use WenPai\ChinaYes\Connectivity\WordPressOrg\MirrorProbe;
use WenPai\ChinaYes\Connectivity\WordPressOrg\WordPressOrgModule;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Diagnostics\DiagnosticsModule;
use WenPai\ChinaYes\Diagnostics\SiteHealth;
use WenPai\ChinaYes\Integrations\Windfonts\Catalog;
use WenPai\ChinaYes\Integrations\Windfonts\WindfontsModule;
use WenPai\ChinaYes\Migration\LegacyReader;
use WenPai\ChinaYes\Migration\Runner;
use WenPai\ChinaYes\Privacy\DataResidency\DataResidencyModule;
use WenPai\ChinaYes\Privacy\SiteBlocklist\SiteBlocklistModule;
use WenPai\ChinaYes\Providers\UpdateBridge;
use WenPai\ChinaYes\Rest\RestModule;
use WenPai\ChinaYes\Services\Catalog\CatalogModule;
use WenPai\ChinaYes\Services\Catalog\PublicCatalog;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningModule;
use WenPai\ChinaYes\Services\SiteBinding\SiteBindingModule;
use WenPai\ChinaYes\Stats\Counters;
use WenPai\ChinaYes\Stats\Events;
use WenPai\ChinaYes\Stats\StatsModule;
use WenPai\ChinaYes\Telemetry\TelemetryModule;

/**
 * 4.0 kernel. The only bootstrap path after 3.x was removed.
 */
final class Plugin {

	/**
	 * Sites per get_sites() page when a network deactivation clears cron.
	 *
	 * @since 4.0.0
	 */
	public const DEACTIVATE_SITES_BATCH = 100;

	/**
	 * All cron hooks scheduled across kernel modules.
	 *
	 * Cleared together on plugin deactivation and uninstall so no scheduled
	 * event remains orphaned in WordPress cron storage.
	 *
	 * @since 3.9.3
	 *
	 * @var list<string>
	 */
	public const CRON_HOOKS = array(
		TelemetryModule::CRON_HOOK,
		AnnouncementsModule::CRON_HOOK,
		SlowResourceRuleset::CRON_HOOK,
		DiagnosticsModule::CRON_HOOK,
		Manifest::CRON_HOOK,
		PublicCatalog::CRON_HOOK,
		SiteBindingModule::CRON_HOOK,
		SuiteTelemetry::CRON_HOOK,
		InstallRegistration::CRON_HOOK,
		EntitlementsModule::CRON_HOOK,
		'puc_cron_check_updates-wp-china-yes',
	);

	/**
	 * Service locator.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Module host.
	 *
	 * @var ModuleRegistry
	 */
	private ModuleRegistry $registry;

	/**
	 * Current request scene.
	 *
	 * @var Environment
	 */
	private Environment $environment;

	/**
	 * Wire a kernel instance.
	 *
	 * @param Container      $container   Service locator.
	 * @param ModuleRegistry $registry    Module host.
	 * @param Environment    $environment Request scene.
	 */
	public function __construct( Container $container, ModuleRegistry $registry, Environment $environment ) {
		$this->container   = $container;
		$this->registry    = $registry;
		$this->environment = $environment;
	}

	/**
	 * Default wiring and scene boot. Called from wp-china-yes.php after autoload.
	 */
	public static function boot(): void {
		self::maybe_migrate_from_legacy();
		self::load_textdomain();
		self::load_cli();
		self::register_self_updater();
		self::register_golden_hooks();
		Abilities::register_hooks();
		AgentAbilities::register_hooks();

		$plugin = self::create();
		$plugin->register_lifecycle_hooks();
		$plugin->run();
	}

	/**
	 * Wire MultisiteStore cleanup/menu guard and SuiteRegistrar telemetry after core boots.
	 *
	 * @since 3.9.3
	 */
	private static function register_golden_hooks(): void {
		$wire = static function (): void {
			MultisiteStore::register_cleanup_hook();
			MultisiteStore::register_menu_guard();
			SuiteTelemetry::init();
			$wl_settings = function_exists( 'get_option' ) ? ( new Repository() )->all() : array();
			$wl          = \WenPai\ChinaYes\Admin\WhiteLabel::resolve( $wl_settings );
			$skip_tab    = ! empty( $wl['enabled'] ) || \WenPai\ChinaYes\Admin\UiMode::is_minimal( $wl_settings );
			if ( ! $skip_tab && class_exists( '\WenPai\PluginCore\Ecosystem\InstallTab' ) ) {
				\WenPai\PluginCore\Ecosystem\InstallTab::boot(
					'wp-china-yes',
					null,
					array( \WenPai\ChinaYes\Admin\Views\BrandIcons::class, 'install_tab_icon_url' )
				);
			}
			if ( defined( 'WPINC' ) && function_exists( 'add_action' ) && function_exists( 'did_action' ) && ! did_action( 'init' ) ) {
				add_action(
					'init',
					static function (): void {
						SuiteTelemetry::register_suite();
					},
					5
				);
			} else {
				SuiteTelemetry::register_suite();
			}
		};
		if ( function_exists( 'did_action' ) && did_action( 'plugins_loaded' ) ) {
			$wire();
		} elseif ( function_exists( 'add_action' ) ) {
			add_action( 'plugins_loaded', $wire, 5 );
		} else {
			$wire();
		}
	}

	/**
	 * Register lightweight self-updater for Update URI: https://updates.wenpai.net.
	 *
	 * @since 4.0.0
	 */
	private static function register_self_updater(): void {
		$plugin_file = SelfUpdater::DEFAULT_PLUGIN_FILE;
		if ( defined( 'CHINA_YES_PLUGIN_FILE' ) && function_exists( 'plugin_basename' ) ) {
			$plugin_file = plugin_basename( CHINA_YES_PLUGIN_FILE );
		}
		$version = defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '0.0.0';
		new SelfUpdater( $plugin_file, $version );
	}

	/**
	 * First boot: read `wp_china_yes` into 4.0 settings when the 4.0 option is absent.
	 *
	 * "Not yet migrated" means `wpcy_settings` (single site) or
	 * `wpcy_network_settings` (multisite) is missing (`get_option`/`get_site_option`
	 * returns false) and `wp_china_yes` exists. Does not write `wp_china_yes`.
	 * A damaged non-array legacy option is treated as empty by LegacyReader.
	 * Runner failures are logged and left unwritten so the next boot retries.
	 *
	 * @since 4.0.0
	 */
	public static function maybe_migrate_from_legacy(): void {
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}

		$network = function_exists( 'is_multisite' ) && is_multisite();
		$option  = $network ? Schema::NETWORK_SETTINGS : Schema::SETTINGS;
		$stored  = $network
			? ( function_exists( 'get_site_option' ) ? get_site_option( $option, false ) : false )
			: get_option( $option, false );

		if ( false !== $stored ) {
			return;
		}

		$reader = new LegacyReader();
		if ( ! $reader->exists() ) {
			return;
		}

		try {
			( new Runner() )->execute();
		} catch ( \Throwable $e ) {
			( new Logger() )->log(
				'warning',
				sprintf(
					'First-boot legacy migration failed (%s): %s',
					get_class( $e ),
					$e->getMessage()
				),
				array( 'exception' => $e )
			);
		}
	}

	/**
	 * Register text domain loading on `init` (WordPress 6.7+ rejects earlier loads).
	 *
	 * @since 4.0.0
	 */
	private static function load_textdomain(): void {
		if ( function_exists( 'did_action' ) && did_action( 'init' ) ) {
			self::load_textdomain_now();
			return;
		}
		if ( function_exists( 'add_action' ) ) {
			add_action( 'init', array( self::class, 'load_textdomain_now' ), 1 );
		}
	}

	/**
	 * Load the plugin text domain from languages/.
	 *
	 * @since 4.0.0
	 */
	public static function load_textdomain_now(): void {
		if ( ! function_exists( 'load_plugin_textdomain' ) || ! defined( 'CHINA_YES_PLUGIN_FILE' ) ) {
			return;
		}

		$relative = 'wp-china-yes/languages';
		if ( function_exists( 'plugin_basename' ) ) {
			$relative = dirname( plugin_basename( CHINA_YES_PLUGIN_FILE ) ) . '/languages';
		}

		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- self-hosted languages/*.mo; not a WordPress.org plugin (M4-01).
		load_plugin_textdomain( 'wp-china-yes', false, $relative );
	}

	/**
	 * Register WP-CLI commands. Composer autoload.files is empty, so boot loads this.
	 *
	 * @since 4.0.0
	 */
	private static function load_cli(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		$path = ( defined( 'CHINA_YES_PLUGIN_PATH' ) ? CHINA_YES_PLUGIN_PATH : dirname( __DIR__, 2 ) . '/' ) . 'src/Cli/wp-cli.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}

	/**
	 * Build a kernel with Repository config, connectivity, REST, and admin.
	 */
	public static function create(): self {
		$container   = new Container();
		$environment = Environment::detect();
		$scope       = Scope::detect();
		$logger      = new Logger();
		$config      = new Repository( $logger );
		$registry    = new ModuleRegistry( $config, $environment, $logger );

		$container->set( 'config', $config );
		$container->set( 'environment', $environment );
		$container->set( 'scope', $scope );
		$container->set( 'logger', $logger );
		$container->set( 'registry', $registry );

		$counters = new Counters( $config, $logger );
		$events   = new Events( $config );
		$container->set( 'stats.counters', $counters );
		$container->set( 'stats.events', $events );
		$registry->add( new StatsModule( $counters, $events ) );

		$probe  = new MirrorProbe();
		$health = new MirrorHealth();
		$container->set( 'wordpress_org.probe', $probe );
		$container->set( 'mirror_health', $health );
		$registry->add( new WordPressOrgModule( $probe, null, null, $health ) );

		$map            = new AssetMap();
		$manifest       = new Manifest( $config );
		$browser_loader = new BrowserFallbackLoader( $config, $manifest );
		$container->set( 'public_assets.map', $map );
		$container->set( 'public_assets.manifest', $manifest );
		$registry->add( new PublicAssetsModule( $config, $map, $health, $manifest, $browser_loader ) );

		$registry->add( new AvatarModule( $config, $health ) );
		$registry->add( new CaptchaModule( $config ) );
		$registry->add( new WooCommerceModule( $config ) );
		$registry->add( new HeartbeatModule( $config ) );
		$registry->add( new DashboardFeedsModule( $config ) );
		$registry->add( new AdminLocaleModule( $config ) );
		$registry->add( new IconPhotosModule( $config, null, $health ) );
		$catalog = new Catalog();
		$container->set( 'windfonts.catalog', $catalog );
		$registry->add( new WindfontsModule( $config ) );
		$registry->add( new TelemetryModule( $config, $logger ) );
		$registry->add( new DataResidencyModule( null, false, $config ) );
		$registry->add( new SiteBlocklistModule( $config ) );

		$checker = new Checker( null, null, null, $config, null, $events, $health );
		$container->set( 'diagnostics.checker', $checker );
		$registry->add( new DiagnosticsModule( $config, $checker, new SiteHealth( $checker ), $manifest ) );
		$registry->add( new SiteBindingModule( $config, $logger ) );
		$registry->add( new ServiceProvisioningModule( $config, $logger ) );
		$entitlements = new EntitlementsModule( $config, $logger );
		$registry->add( new AppsModule( null, null, new CachedEntitlements( $entitlements ), null, $logger ) );
		$registry->add( new RestModule( $config, $checker, null, $counters, $events, $manifest, $logger ) );
		$registry->add( new AdminModule( $config ) );
		$registry->add( new MaintenanceModule( $config ) );
		$registry->add( $entitlements );
		$registry->add( new CatalogModule( $config, $logger ) );
		$registry->add( new NoticeControlModule( $config ) );
		$default_ann = AnnouncementsModule::READ_URL;
		$registry->add( new AnnouncementsModule( $config, self::source_string( function_exists( 'apply_filters' ) ? apply_filters( 'wpcy_announcements_source', $default_ann ) : $default_ann ) ) );
		$registry->add( new UpdateBridge( $config, null, null, $logger ) );

		return new self( $container, $registry, $environment );
	}

	/**
	 * Register modules for the current scene.
	 */
	public function run(): void {
		$this->registry->boot( $this->environment->context() );
		if ( function_exists( 'add_action' ) ) {
			add_action( 'admin_init', array( InstallRegistration::class, 'on_admin_init' ), 20 );
			add_action( InstallRegistration::CRON_HOOK, array( InstallRegistration::class, 'on_cron_sync' ) );
		}
	}

	/**
	 * Service locator.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Module host.
	 */
	public function registry(): ModuleRegistry {
		return $this->registry;
	}

	/**
	 * Activation: write installed_at per site; do not write the 3.x option wp_china_yes.
	 *
	 * @param bool $network_wide True when WordPress activates the plugin network-wide.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide && self::can_walk_network() ) {
			foreach (
				get_sites(
					array(
						'fields' => 'ids',
						'number' => 0,
					)
				) as $id
			) {
				switch_to_blog( (int) $id );
				try {
					self::maybe_write_installed_at();
				} finally {
					restore_current_blog();
				}
			}
			return;
		}

		self::maybe_write_installed_at();
	}

	/**
	 * Write wpcy_installed_at once, UTC ISO 8601, autoload=false.
	 *
	 * @since 4.0.0
	 */
	private static function maybe_write_installed_at(): void {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		$existing = get_option( 'wpcy_installed_at', '' );
		if ( ! is_string( $existing ) || '' === $existing ) {
			update_option( 'wpcy_installed_at', gmdate( 'Y-m-d\TH:i:s\Z' ), false );
		}
		InstallRegistration::schedule_if_needed();
	}

	/**
	 * Optional document source from a filter value. Empty disables production fetch.
	 *
	 * Hook names stay literal at the call site so Plugin Check can see the
	 * `wpcy_` prefix (PrefixAllGlobals.DynamicHooknameFound).
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $filtered Value returned by apply_filters().
	 */
	private static function source_string( $filtered ): string {
		return is_string( $filtered ) ? $filtered : '';
	}

	/**
	 * Clear all scheduled plugin cron hooks.
	 *
	 * Cron events live per site, so a network deactivation clears all hooks on
	 * every site of the current network, paging get_sites() so large networks
	 * are not loaded at once.
	 *
	 * @since 4.0.0
	 *
	 * @param bool $network_wide True when WordPress deactivates the plugin network-wide.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
			return;
		}

		if ( $network_wide && self::can_walk_network() ) {
			self::clear_cron_on_every_site();
			return;
		}

		self::clear_cron_on_current_site();
	}

	/**
	 * Clear every scheduled plugin cron hook on the active site.
	 */
	private static function clear_cron_on_current_site(): void {
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Whether this is multisite and the site-switching API is loaded.
	 */
	private static function can_walk_network(): bool {
		return function_exists( 'is_multisite' ) && is_multisite()
			&& function_exists( 'get_sites' )
			&& function_exists( 'switch_to_blog' )
			&& function_exists( 'restore_current_blog' );
	}

	/**
	 * Clear all plugin cron hooks on each site of the current network, in pages.
	 */
	private static function clear_cron_on_every_site(): void {
		$args = array(
			'fields'                 => 'ids',
			'number'                 => self::DEACTIVATE_SITES_BATCH,
			'update_site_cache'      => false,
			'update_site_meta_cache' => false,
		);
		if ( function_exists( 'get_current_network_id' ) ) {
			$args['network_id'] = get_current_network_id();
		}

		$offset = 0;
		do {
			$ids = get_sites( $args + array( 'offset' => $offset ) );
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				try {
					self::clear_cron_on_current_site();
				} finally {
					// Never leave the request on another site, even if a cron filter throws.
					restore_current_blog();
				}
			}
			$page    = count( $ids );
			$offset += self::DEACTIVATE_SITES_BATCH;
		} while ( self::DEACTIVATE_SITES_BATCH === $page );
	}

	/**
	 * Activation / deactivation hooks.
	 *
	 * Does not register uninstall. 4.0 must not delete `wp_china_yes`.
	 */
	private function register_lifecycle_hooks(): void {
		if ( ! defined( 'CHINA_YES_PLUGIN_FILE' ) ) {
			return;
		}

		if ( function_exists( 'register_activation_hook' ) ) {
			register_activation_hook( CHINA_YES_PLUGIN_FILE, array( self::class, 'activate' ) );
		}

		if ( function_exists( 'register_deactivation_hook' ) ) {
			register_deactivation_hook( CHINA_YES_PLUGIN_FILE, array( self::class, 'deactivate' ) );
		}
	}
}
