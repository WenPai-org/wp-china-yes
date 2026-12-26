<?php
/**
 * GET / PUT wpcy/v1/site-blocklist
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Config\Repository as ConfigRepository;
use WenPai\ChinaYes\Diagnostics\StaticApiClient;
use WenPai\ChinaYes\Privacy\DataResidency\Ruleset;
use WenPai\ChinaYes\Privacy\SiteBlocklist\Repository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Network-level L2 list. Permission is manage_network_options (or manage_options on single site).
 */
final class SiteBlocklistController {

	/**
	 * Built-in curated slow-source and overseas tracker host presets safe for WordPress sites.
	 *
	 * @var list<array{host: string, match: string, note: string, group: string}>
	 */
	private const CURATED_PRESETS = array(
		array(
			'host'  => 'stats.wp.com',
			'match' => 'exact',
			'note'  => 'WP.com 访客统计脚本',
			'group' => 'wp',
		),
		array(
			'host'  => 'pixel.wp.com',
			'match' => 'exact',
			'note'  => 'WP.com 像素打点',
			'group' => 'wp',
		),
		array(
			'host'  => 'jetpack.wordpress.com',
			'match' => 'exact',
			'note'  => 'Jetpack 远程连接',
			'group' => 'wp',
		),
		array(
			'host'  => 'public-api.wordpress.com',
			'match' => 'exact',
			'note'  => 'WP.com 公共接口慢源',
			'group' => 'wp',
		),
		array(
			'host'  => 'widgets.wp.com',
			'match' => 'exact',
			'note'  => 'WP.com 小工具外链',
			'group' => 'wp',
		),
		array(
			'host'  => 'connect.facebook.net',
			'match' => 'exact',
			'note'  => 'Meta 社交像素慢脚本',
			'group' => 'tracker',
		),
		array(
			'host'  => 'www.google-analytics.com',
			'match' => 'exact',
			'note'  => 'Google Analytics 统计脚本',
			'group' => 'tracker',
		),
		array(
			'host'  => 'www.googletagmanager.com',
			'match' => 'exact',
			'note'  => 'Google Tag Manager 脚本',
			'group' => 'tracker',
		),
		array(
			'host'  => 'static.hotjar.com',
			'match' => 'exact',
			'note'  => 'Hotjar 热力图外链',
			'group' => 'tracker',
		),
		array(
			'host'  => 'snap.licdn.com',
			'match' => 'exact',
			'note'  => 'LinkedIn 转化像素',
			'group' => 'tracker',
		),
	);

	/**
	 * List store.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Static API client for WenPai Shuju blocklist catalogs.
	 *
	 * @var StaticApiClient
	 */
	private StaticApiClient $static_api;

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository|null       $repository List store.
	 * @param ConfigRepository|null $config     Settings.
	 * @param Ruleset|null          $ruleset    L0 table.
	 * @param StaticApiClient|null  $static_api Optional WenPai Shuju static API client.
	 */
	public function __construct( $repository = null, $config = null, $ruleset = null, ?StaticApiClient $static_api = null ) {
		$this->static_api = null !== $static_api ? $static_api : new StaticApiClient();
		if ( $repository instanceof Repository ) {
			$this->repository = $repository;
			return;
		}

		$config           = $config instanceof ConfigRepository ? $config : new ConfigRepository();
		$this->repository = new Repository( $config, $ruleset );
	}

	/**
	 * Current list.
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_item( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		return RestError::ok( $this->repository->get() );
	}

	/**
	 * Fetch recommended slow-source presets and live WenPai Shuju blocklist catalog metadata.
	 *
	 * Degrades cleanly to the built-in WordPress preset pack when offline.
	 *
	 * @since 4.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_presets( WP_REST_Request $request ): WP_REST_Response {
		$force  = ! empty( $request->get_param( 'refresh' ) );
		$shard  = $this->static_api->get_shard( 'hosts-extras-adblock-lists', 'index.json', $force );
		$source = 'builtin_baseline';
		$feeds  = array();
		$total  = 0;

		if ( is_array( $shard ) ) {
			$source = 'wenpai_shuju';
			$total  = isset( $shard['record_count'] ) && is_numeric( $shard['record_count'] ) ? (int) $shard['record_count'] : 0;
			if ( isset( $shard['sample'] ) && is_array( $shard['sample'] ) ) {
				foreach ( array_slice( $shard['sample'], 0, 6 ) as $entry ) {
					if ( ! is_array( $entry ) || empty( $entry['name'] ) ) {
						continue;
					}
					$feeds[] = array(
						'name'    => sanitize_text_field( (string) $entry['name'] ),
						'license' => isset( $entry['license'] ) ? sanitize_text_field( (string) $entry['license'] ) : '',
						'homeurl' => isset( $entry['homeurl'] ) ? esc_url_raw( (string) $entry['homeurl'] ) : '',
					);
				}
			}
		}

		return RestError::ok(
			array(
				'source'           => $source,
				'shuju_feed_count' => $total,
				'shuju_feeds'      => $feeds,
				'presets'          => self::CURATED_PRESETS,
				'max_hosts'        => Repository::MAX_HOSTS,
			)
		);
	}

	/**
	 * Replace the list. Protected hosts → 400 wpcy_blocklist_protected_host.
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$result = $this->repository->save( SettingsController::body( $request ) );
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			if ( ! is_array( $data ) ) {
				$data = array();
			}
			$data['status']     = isset( $data['status'] ) ? (int) $data['status'] : 400;
			$data['request_id'] = RestError::request_id();
			return RestError::make(
				(string) $result->get_error_code(),
				RestError::safe_message( (string) $result->get_error_message(), __( '拦截规则保存未完成，请检查域名格式后重试。', 'wp-china-yes' ) ),
				$data['status']
			);
		}

		return RestError::ok( $result );
	}

	/**
	 * Read: network cap on multisite, manage_options on single site.
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public static function permission_read( WP_REST_Request $request ) {
		unset( $request );
		if ( ! current_user_can( self::required_cap() ) ) {
			return RestError::forbidden();
		}

		return true;
	}

	/**
	 * Write: same cap plus REST nonce.
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return true|WP_Error
	 */
	public static function permission_write( WP_REST_Request $request ) {
		if ( ! current_user_can( self::required_cap() ) ) {
			return RestError::forbidden();
		}
		if ( ! Permissions::nonce_ok( $request ) ) {
			return RestError::forbidden();
		}

		return true;
	}

	/**
	 * Capability: manage_network_options on multisite, manage_options on single site.
	 *
	 * @since 4.0.0
	 */
	public static function required_cap(): string {
		return function_exists( 'is_multisite' ) && is_multisite()
			? 'manage_network_options'
			: 'manage_options';
	}
}
