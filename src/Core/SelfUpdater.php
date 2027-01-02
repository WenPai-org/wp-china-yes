<?php
/**
 * WenPai Cloud Bridge self-updater for WPCY.COM (wp-china-yes).
 *
 * Handles WordPress Update URI checks (`update_plugins_updates.wenpai.net`)
 * and plugin modal metadata (`plugins_api`) strictly for `wp-china-yes` itself,
 * without interfering with `UpdateBridge` or third-party providers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight self-updater bound to https://updates.wenpai.net/api/v1.
 */
final class SelfUpdater {

	public const API_URL             = 'https://updates.wenpai.net/api/v1';
	public const PLUGIN_HOME_URL     = 'https://wpcy.com';
	public const DEFAULT_PLUGIN_FILE = 'wp-china-yes/wp-china-yes.php';
	public const DEFAULT_SLUG        = 'wp-china-yes';
	public const HTTP_TIMEOUT        = 5;
	public const NEG_CACHE_TTL       = 900;
	public const NEG_CACHE_PREFIX    = 'wpcy_self_upd_neg_';

	/**
	 * Plugin basename (e.g. wp-china-yes/wp-china-yes.php).
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Plugin directory slug.
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * Installed plugin version.
	 *
	 * @var string
	 */
	private string $version;

	/**
	 * Optional offline test HTTP transport stub:
	 * fn(string $url, array $args, bool $is_post): array|\WP_Error|null.
	 *
	 * @var callable|null
	 */
	private $http_transport;

	/**
	 * Whether WordPress filter hooks were registered by this instance.
	 *
	 * @var bool
	 */
	private bool $hooks_registered = false;

	/**
	 * Constructor. Registers hooks unless overridden via filter.
	 *
	 * @param string        $plugin_file    Plugin basename (e.g. wp-china-yes/wp-china-yes.php).
	 * @param string        $version        Current plugin version.
	 * @param callable|null $http_transport Optional HTTP transport stub for offline tests.
	 */
	public function __construct(
		string $plugin_file = self::DEFAULT_PLUGIN_FILE,
		string $version = '0.0.0',
		?callable $http_transport = null
	) {
		$this->plugin_file    = '' !== $plugin_file ? $plugin_file : self::DEFAULT_PLUGIN_FILE;
		$dir                  = dirname( $this->plugin_file );
		$this->slug           = ( '' !== $dir && '.' !== $dir ) ? $dir : self::DEFAULT_SLUG;
		$this->version        = $version;
		$this->http_transport = $http_transport;

		$is_overridden = false;
		if ( function_exists( 'apply_filters' ) ) {
			$is_overridden = (bool) apply_filters( 'wpcy_updater_override', false, $this->slug );
			if ( ! $is_overridden ) {
				$is_overridden = (bool) apply_filters( 'wenpai_updater_override', false, $this->slug );
			}
		}

		if ( ! $is_overridden ) {
			$this->register_hooks();
		}
	}

	/**
	 * Whether hooks were registered (false when yielded to an override filter).
	 */
	public function is_registered(): bool {
		return $this->hooks_registered;
	}

	/**
	 * Attach Update URI and plugin modal filters.
	 */
	private function register_hooks(): void {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}
		add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		$this->hooks_registered = true;
	}

	/**
	 * Handle WordPress Update URI update check for wp-china-yes only.
	 *
	 * @param array<string, mixed>|false|object $update      Existing update payload.
	 * @param array<string, mixed>              $plugin_data Plugin header data.
	 * @param string                            $plugin_file Plugin basename being checked.
	 * @param array<int, string>                $locales     Installed locales.
	 * @return array<string, mixed>|false|object
	 */
	public function check_update( $update, array $plugin_data, string $plugin_file, array $locales ) {
		unset( $plugin_data, $locales );

		if ( $plugin_file !== $this->plugin_file ) {
			return $update;
		}

		// Yield without duplicate HTTP request if another bridge already populated an update object/array.
		if ( is_array( $update ) || is_object( $update ) ) {
			return $update;
		}

		$response = $this->api_request(
			'update-check',
			array(
				'plugins' => array(
					$this->plugin_file => array(
						'Version' => $this->version,
					),
				),
			)
		);

		if ( self::is_error( $response ) || ! is_array( $response ) ) {
			return $update;
		}

		$data = $response['plugins'][ $this->plugin_file ] ?? null;
		if ( ! is_array( $data ) ) {
			return $update;
		}

		$remote_version = isset( $data['version'] ) ? trim( (string) $data['version'] ) : '';
		if ( '' === $remote_version || ! version_compare( $remote_version, $this->version, '>' ) ) {
			return $update;
		}

		$media = self::normalize_update_assets(
			isset( $data['icons'] ) && is_array( $data['icons'] ) ? $data['icons'] : array(),
			isset( $data['url'] ) ? (string) $data['url'] : ''
		);

		return (object) array(
			'id'           => isset( $data['id'] ) ? (string) $data['id'] : $this->plugin_file,
			'slug'         => isset( $data['slug'] ) && '' !== (string) $data['slug'] ? (string) $data['slug'] : $this->slug,
			'plugin'       => $this->plugin_file,
			'version'      => $remote_version,
			'new_version'  => $remote_version,
			'url'          => $media['url'],
			'package'      => isset( $data['package'] ) ? (string) $data['package'] : '',
			'icons'        => $media['icons'],
			'banners'      => isset( $data['banners'] ) && is_array( $data['banners'] ) ? $data['banners'] : array(),
			'requires'     => isset( $data['requires'] ) ? (string) $data['requires'] : '',
			'tested'       => isset( $data['tested'] ) ? (string) $data['tested'] : '',
			'requires_php' => isset( $data['requires_php'] ) ? (string) $data['requires_php'] : '',
		);
	}

	/**
	 * Normalize update icons (strip svg) and product homepage URL.
	 *
	 * @param array<string, string> $icons Icon map.
	 * @param string                $url   Candidate URL.
	 * @return array{icons: array<string, string>, url: string}
	 */
	public static function normalize_update_assets( array $icons, string $url = '' ): array {
		unset( $icons['svg'] );

		if ( '' === $url || false === strpos( $url, 'wpcy.com' ) ) {
			$url = self::PLUGIN_HOME_URL;
		}

		return array(
			'icons' => $icons,
			'url'   => $url,
		);
	}

	/**
	 * Handle WordPress `plugins_api` modal request for wp-china-yes only.
	 *
	 * @param false|object|array<string, mixed> $result Existing result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request args.
	 * @return false|object|array<string, mixed>
	 */
	public function plugin_info( $result, string $action, object $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! isset( $args->slug ) || (string) $args->slug !== $this->slug ) {
			return $result;
		}

		$response = $this->api_request( "plugins/{$this->slug}/info" );
		if ( self::is_error( $response ) || ! is_array( $response ) || ! empty( $response['error'] ) || empty( $response['name'] ) ) {
			return $result;
		}

		$media = self::normalize_update_assets(
			isset( $response['icons'] ) && is_array( $response['icons'] ) ? $response['icons'] : array(),
			isset( $response['homepage'] ) ? (string) $response['homepage'] : ''
		);

		$info                = new \stdClass();
		$info->name          = (string) $response['name'];
		$info->slug          = isset( $response['slug'] ) && '' !== (string) $response['slug'] ? (string) $response['slug'] : $this->slug;
		$info->version       = isset( $response['version'] ) ? (string) $response['version'] : $this->version;
		$info->author        = isset( $response['author'] ) ? (string) $response['author'] : '文派开源';
		$info->homepage      = $media['url'];
		$info->download_link = isset( $response['download_link'] ) ? (string) $response['download_link'] : '';
		$info->requires      = isset( $response['requires'] ) ? (string) $response['requires'] : '4.9';
		$info->tested        = isset( $response['tested'] ) ? (string) $response['tested'] : '7.2';
		$info->requires_php  = isset( $response['requires_php'] ) ? (string) $response['requires_php'] : '8.0';
		$info->last_updated  = isset( $response['last_updated'] ) ? (string) $response['last_updated'] : '';
		$info->icons         = $media['icons'];
		$info->banners       = isset( $response['banners'] ) && is_array( $response['banners'] ) ? $response['banners'] : array();
		$info->sections      = isset( $response['sections'] ) && is_array( $response['sections'] ) ? $response['sections'] : array();
		$info->external      = true;

		return $info;
	}

	/**
	 * Call WenPai Cloud Bridge API with silent failure degradation.
	 *
	 * @param string                    $endpoint Relative API path.
	 * @param array<string, mixed>|null $body     Optional POST JSON payload.
	 * @return array<string, mixed>|\WP_Error|null
	 */
	private function api_request( string $endpoint, ?array $body = null ) {
		$neg_key = self::NEG_CACHE_PREFIX . md5( $endpoint );
		if ( function_exists( 'get_transient' ) && false !== get_transient( $neg_key ) ) {
			return null;
		}

		$compliance_headers = class_exists( CloudCompliance::class ) ? CloudCompliance::request_headers() : array();
		$url                = self::API_URL . '/' . ltrim( $endpoint, '/' );
		$args               = array(
			'timeout' => self::HTTP_TIMEOUT,
			'headers' => array_merge(
				array(
					'Accept' => 'application/json',
				),
				$compliance_headers
			),
		);

		$is_post = null !== $body;
		if ( $is_post ) {
			$args['headers']['Content-Type'] = 'application/json';
			$encoded                         = function_exists( 'wp_json_encode' ) ? wp_json_encode( $body ) : json_encode( $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- unit bootstrap fallback.
			$args['body']                    = is_string( $encoded ) ? $encoded : '{}';
		}

		try {
			if ( null !== $this->http_transport ) {
				$response = ( $this->http_transport )( $url, $args, $is_post );
			} elseif ( $is_post && function_exists( 'wp_remote_post' ) ) {
				$response = wp_remote_post( $url, $args );
			} elseif ( ! $is_post && function_exists( 'wp_remote_get' ) ) {
				$response = wp_remote_get( $url, $args );
			} else {
				return null;
			}
		} catch ( \Throwable $e ) {
			$this->mark_negative_cache( $neg_key );
			return null;
		}

		if ( self::is_error( $response ) ) {
			$this->mark_negative_cache( $neg_key );
			return $response;
		}

		if ( class_exists( CloudCompliance::class ) ) {
			CloudCompliance::ingest_response( $response );
		}

		if ( 200 !== self::retrieve_code( $response ) ) {
			$this->mark_negative_cache( $neg_key );
			return null;
		}

		$data = json_decode( self::retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$this->mark_negative_cache( $neg_key );
			return null;
		}

		return $data;
	}

	/**
	 * Record a short failure backoff so unreachable endpoints do not stall repeated admin loads.
	 *
	 * @param string $neg_key Transient key.
	 */
	private function mark_negative_cache( string $neg_key ): void {
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $neg_key, 1, self::NEG_CACHE_TTL );
		}
	}

	/**
	 * Check whether a transport response is a WP_Error.
	 *
	 * @param mixed $value Candidate value.
	 */
	private static function is_error( $value ): bool {
		if ( function_exists( 'is_wp_error' ) ) {
			return (bool) is_wp_error( $value );
		}
		return class_exists( 'WP_Error' ) && $value instanceof \WP_Error;
	}

	/**
	 * Extract HTTP status code from a WordPress HTTP response array.
	 *
	 * @param mixed $response Transport response.
	 */
	private static function retrieve_code( $response ): int {
		if ( function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return (int) wp_remote_retrieve_response_code( $response );
		}
		if ( is_array( $response ) && isset( $response['response']['code'] ) ) {
			return (int) $response['response']['code'];
		}
		return 0;
	}

	/**
	 * Extract HTTP body string from a WordPress HTTP response array.
	 *
	 * @param mixed $response Transport response.
	 */
	private static function retrieve_body( $response ): string {
		if ( function_exists( 'wp_remote_retrieve_body' ) ) {
			return (string) wp_remote_retrieve_body( $response );
		}
		if ( is_array( $response ) && isset( $response['body'] ) ) {
			return (string) $response['body'];
		}
		return '';
	}
}
