<?php
/**
 * Apps kernel module: REST /apps* and dbDelta on admin_init.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Apps;

use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Rest\AppsController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module id services.apps. Does not fetch production apps.wpcy.com by default.
 */
final class AppsModule implements Module {

	/**
	 * Verified list.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * App data table.
	 *
	 * @var DataStore
	 */
	private DataStore $store;

	/**
	 * Entitlements reader.
	 *
	 * @var EntitlementsClient
	 */
	private EntitlementsClient $entitlements;

	/**
	 * Configured apps index source. Empty keeps the micro-app sandbox dormant (zero DB table install).
	 *
	 * @var string
	 */
	private string $source = '';

	/**
	 * Constructor. Does not register hooks. Empty index source disables production fetch and auto table install.
	 *
	 * @since 4.0.0
	 *
	 * @param Registry|null           $registry     Verified list.
	 * @param DataStore|null          $store        Data table.
	 * @param EntitlementsClient|null $entitlements Entitlements. Null uses CachedEntitlements.
	 * @param Index|null              $index        Signed index.
	 * @param Logger|null             $logger       Logger.
	 */
	public function __construct( $registry = null, $store = null, $entitlements = null, $index = null, $logger = null ) {
		if ( $registry instanceof Registry ) {
			$this->registry = $registry;
			$this->source   = 'injected';
		} else {
			$logger = $logger instanceof Logger ? $logger : null;
			$source = '';
			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'wpcy_apps_index_source', '' );
				$source   = is_string( $filtered ) ? $filtered : '';
			}
			$this->source   = $source;
			$index          = $index instanceof Index ? $index : new Index( new ManifestVerifier(), $source, null, $logger );
			$this->registry = new Registry( $index );
		}
		$default_wpdb       = ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) ? $GLOBALS['wpdb'] : null;
		$this->store        = $store instanceof DataStore ? $store : new DataStore( $default_wpdb );
		$this->entitlements = $entitlements instanceof EntitlementsClient
			? $entitlements
			: new CachedEntitlements( null, null, $logger instanceof Logger ? $logger : null );
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'services.apps';
	}

	/**
	 * REST plus admin (host page later) and cron (index TTL).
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
	 * Hook REST and on-demand table install (only when an apps index source is configured).
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		if ( '' !== $this->source ) {
			add_action( 'admin_init', array( DataStore::class, 'maybe_install' ) );
		}
	}

	/**
	 * Register /apps* on wpcy/v1.
	 *
	 * @since 4.0.0
	 */
	public function register_routes(): void {
		$controller = new AppsController( $this->registry, $this->store, $this->entitlements );
		$controller->register_routes();
	}

	/**
	 * Verified list.
	 *
	 * @since 4.0.0
	 */
	public function registry(): Registry {
		return $this->registry;
	}

	/**
	 * Data table.
	 *
	 * @since 4.0.0
	 */
	public function store(): DataStore {
		return $this->store;
	}
}
