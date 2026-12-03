<?php
/**
 * REST wpcy/v1/apps*
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Apps\CachedEntitlements;
use WenPai\ChinaYes\Apps\DataStore;
use WenPai\ChinaYes\Apps\EntitlementsClient;
use WenPai\ChinaYes\Apps\Registry;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Apps routes. WordPress capability is manage_options; manifest permissions are extra.
 *
 * GET /apps `index_status` is ok, unreachable, invalid, or unconfigured (empty source).
 * Does not emit wpcy_apps_origin_mismatch (bridge, M2-05). Constant is on Registry.
 */
final class AppsController {
	use AppsControllerHelpersTrait;

	/**
	 * App id path pattern.
	 *
	 * @since 4.0.0
	 */
	public const ID_PATTERN = '[a-zA-Z0-9_.-]+';

	/**
	 * Verified manifests.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Per-app data.
	 *
	 * @var DataStore
	 */
	private DataStore $store;

	/**
	 * Entitlements. Default is the cached Services\\Entitlements client.
	 *
	 * @var EntitlementsClient
	 */
	private EntitlementsClient $entitlements;

	/**
	 * Site context. Array or callable. Callable is not a PHP 7.4 property type.
	 *
	 * @var array<string, mixed>|callable|null
	 */
	private $context;

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param Registry                           $registry     Verified list.
	 * @param DataStore                          $store        Data table.
	 * @param EntitlementsClient|null            $entitlements Entitlements. Null uses CachedEntitlements.
	 * @param array<string, mixed>|callable|null $context      Site context override.
	 */
	public function __construct( Registry $registry, DataStore $store, $entitlements = null, $context = null ) {
		$this->registry     = $registry;
		$this->store        = $store;
		$this->entitlements = $entitlements instanceof EntitlementsClient ? $entitlements : new CachedEntitlements();
		$this->context      = $context;
	}

	/**
	 * Register /apps* on wpcy/v1. Does not register other namespaces.
	 *
	 * @since 4.0.0
	 */
	public function register_routes(): void {
		$ns = RestModule::NAMESPACE;
		$id = '(?P<id>' . self::ID_PATTERN . ')';

		register_rest_route(
			$ns,
			'/apps',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_apps' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			$ns,
			'/apps/' . $id . '/context',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_context' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			$ns,
			'/apps/' . $id . '/data',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_data' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			$ns,
			'/apps/' . $id . '/data/(?P<key>.+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_data' ),
					'permission_callback' => array( Permissions::class, 'manage_options_read' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'put_data' ),
					'permission_callback' => array( Permissions::class, 'manage_options_write' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_data' ),
					'permission_callback' => array( Permissions::class, 'manage_options_write' ),
				),
			)
		);

		register_rest_route(
			$ns,
			'/apps/' . $id . '/entitlement',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_entitlement' ),
				'permission_callback' => array( Permissions::class, 'manage_options_read' ),
			)
		);

		register_rest_route(
			$ns,
			'/apps/' . $id . '/go',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'open_go' ),
				'permission_callback' => array( Permissions::class, 'manage_options_write' ),
			)
		);
	}

	/**
	 * GET /apps
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function list_apps( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$out = array();
		foreach ( $this->registry->all() as $manifest ) {
			$row                       = $manifest;
			$row['entitlement_status'] = $this->entitlement_summary( $manifest );
			unset( $row['signature'] );
			$out[] = $row;
		}
		return RestError::ok(
			array(
				'apps'         => $out,
				'index_status' => $this->registry->index_status(),
			)
		);
	}

	/**
	 * GET /apps/{id}/context
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_context( WP_REST_Request $request ) {
		$gate = $this->gate( $request, 'site:read' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		return RestError::ok( $this->site_context() );
	}

	/**
	 * GET /apps/{id}/data
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function list_data( WP_REST_Request $request ) {
		$gate = $this->gate( $request, 'data:read' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$id = $this->app_id( $request );
		return RestError::ok( $this->store->list_keys( $id ) );
	}

	/**
	 * GET /apps/{id}/data/{key}
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_data( WP_REST_Request $request ) {
		$gate = $this->gate( $request, 'data:read' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$key = $this->data_key( $request );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$id = $this->app_id( $request );
		if ( ! $this->store->has( $id, $key ) ) {
			return RestError::make(
				'wpcy_apps_key_invalid',
				__( '暂时无法读取该数据，请检查后重试。', 'wp-china-yes' ),
				404
			);
		}
		return RestError::ok(
			array(
				'key'   => $key,
				'value' => $this->store->get( $id, $key ),
			)
		);
	}

	/**
	 * PUT /apps/{id}/data/{key}
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function put_data( WP_REST_Request $request ) {
		if ( ! $this->registry->has( $this->app_id( $request ) ) ) {
			return RestError::make(
				'wpcy_apps_unknown_app',
				__( '暂时无法打开该小工具，请刷新目录后重试。', 'wp-china-yes' ),
				404
			);
		}
		$key = $this->data_key( $request );
		if ( is_wp_error( $key ) ) {
			return $key;
		}

		$raw = $this->raw_body( $request );
		if ( strlen( $raw ) > DataStore::MAX_BYTES ) {
			return RestError::make(
				'wpcy_apps_payload_too_large',
				__( '暂时无法保存该数据，内容超过 64KB。', 'wp-china-yes' ),
				413
			);
		}

		$gate = $this->gate( $request, 'data:write' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}

		$value  = $this->put_value( $request );
		$result = $this->store->put( $this->app_id( $request ), $key, $value, strlen( $raw ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return RestError::ok(
			array(
				'key'   => $key,
				'value' => $this->store->get( $this->app_id( $request ), $key ),
			)
		);
	}

	/**
	 * DELETE /apps/{id}/data/{key}
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_data( WP_REST_Request $request ) {
		$gate = $this->gate( $request, 'data:delete' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$key = $this->data_key( $request );
		if ( is_wp_error( $key ) ) {
			return $key;
		}
		$this->store->delete( $this->app_id( $request ), $key );
		return RestError::ok( array( 'deleted' => true ) );
	}

	/**
	 * GET /apps/{id}/entitlement
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_entitlement( WP_REST_Request $request ) {
		$gate = $this->gate( $request, 'entitlement:read' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$manifest = $this->registry->get( $this->app_id( $request ) );
		$denied   = $this->entitlement_denied( is_array( $manifest ) ? $manifest : array(), false );
		if ( is_wp_error( $denied ) ) {
			return $denied;
		}
		$summary = $this->entitlement_summary( is_array( $manifest ) ? $manifest : array() );
		return RestError::ok( $summary );
	}

	/**
	 * POST /apps/{id}/go
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function open_go( WP_REST_Request $request ) {
		$gate = $this->gate( $request, 'go:open' );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
		$manifest = $this->registry->get( $this->app_id( $request ) );
		$slug     = is_array( $manifest ) && isset( $manifest['go_service'] ) && is_string( $manifest['go_service'] )
			? $manifest['go_service']
			: $this->app_id( $request );
		$id       = $this->app_id( $request );
		$url      = 'https://wpcy.com/go/' . rawurlencode( $slug );
		$query    = 'utm_source=wpcy-plugin&utm_medium=app&utm_campaign=' . rawurlencode( $id );
		return RestError::ok( array( 'url' => $url . '?' . $query ) );
	}
}
