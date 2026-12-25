<?php
/**
 * Shared commercial plugin updater client for WeiXiaoDuo Phase B updates API.
 *
 * Connects WordPress's `update_plugins_api.weixiaoduo.com` and `plugins_api`
 * hooks to `https://api.weixiaoduo.com/v1/updates/check/{slug}` using the
 * site's Connect-Latch PKCE `site_link` or `weib_` Bearer token (ARCH-STD-2026-28).
 *
 * @package WenPai\PluginCore\Updater
 * @since   0.4.1
 */

namespace WenPai\PluginCore\Updater;

use WenPai\PluginCore\Http\SafeHttpClient;
use WenPai\PluginCore\Security\SecretBox;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Unified authenticated updater client for WeiXiaoDuo commercial WordPress plugins.
 */
final class CommercialUpdaterClient {

	public const DEFAULT_API_BASE   = 'https://api.weixiaoduo.com/v1/updates';
	public const DEFAULT_HOST       = 'api.weixiaoduo.com';
	public const DEFAULT_TIMEOUT    = 8;
	public const CACHE_TTL          = 21600;
	public const NEGATIVE_CACHE_TTL = 900;

	/**
	 * Plugin basename (e.g. `wpmultisite-provision/wpmultisite-provision.php`).
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Product slug.
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * Current installed plugin version.
	 *
	 * @var string
	 */
	private string $version;

	/**
	 * Updates API base URL.
	 *
	 * @var string
	 */
	private string $api_base;

	/**
	 * Allowed host for Bearer Authorization injection.
	 *
	 * @var string
	 */
	private string $allowed_host;

	/**
	 * Optional custom token resolver callback returning plain Bearer token.
	 *
	 * @var callable|null
	 */
	private $token_provider;

	/**
	 * HTTP timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Constructor.
	 *
	 * @param string               $plugin_file Plugin basename.
	 * @param string               $version     Installed version.
	 * @param array<string, mixed> $options     Optional overrides: `slug`, `api_base`, `token_provider`, `timeout`.
	 */
	public function __construct( string $plugin_file, string $version, array $options = array() ) {
		$this->plugin_file    = $plugin_file;
		$this->version        = $version;
		$raw_slug             = isset( $options['slug'] ) ? (string) $options['slug'] : basename( dirname( $plugin_file ) );
		$this->slug           = strtolower( (string) preg_replace( '/[^a-z0-9_-]/', '', $raw_slug ) );
		$base                 = isset( $options['api_base'] ) && is_string( $options['api_base'] ) && '' !== trim( $options['api_base'] )
			? trim( $options['api_base'] )
			: self::DEFAULT_API_BASE;
		$this->api_base       = rtrim( $base, '/' );
		$parsed_host          = self::parse_url_part( $this->api_base, PHP_URL_HOST );
		$this->allowed_host   = is_string( $parsed_host ) && '' !== $parsed_host ? strtolower( $parsed_host ) : self::DEFAULT_HOST;
		$this->token_provider = isset( $options['token_provider'] ) && is_callable( $options['token_provider'] )
			? $options['token_provider']
			: null;
		$this->timeout        = isset( $options['timeout'] ) ? max( 2, min( 20, (int) $options['timeout'] ) ) : self::DEFAULT_TIMEOUT;
	}

	/**
	 * Registers WordPress Update URI, plugins_api, and scoped Bearer download hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! function_exists( 'add_filter' ) || '' === $this->slug ) {
			return;
		}
		add_filter( 'update_plugins_' . $this->allowed_host, array( $this, 'filter_update_plugins' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'filter_plugins_api' ), 20, 3 );
		add_filter( 'http_request_args', array( $this, 'filter_download_http_args' ), 10, 2 );
	}

	/**
	 * Handles WordPress `update_plugins_{hostname}` hook.
	 *
	 * @param array<string, mixed>|false $update      Existing update payload.
	 * @param array<string, mixed>       $plugin_data Plugin headers.
	 * @param string                     $plugin_file Plugin basename.
	 * @param string[]                   $locales     Active locales.
	 * @return array<string, mixed>|false
	 */
	public function filter_update_plugins( $update, array $plugin_data, string $plugin_file, array $locales = array() ) {
		unset( $plugin_data, $locales );
		if ( $plugin_file !== $this->plugin_file ) {
			return $update;
		}
		$remote = $this->fetch_remote_metadata( false );
		if ( ! is_array( $remote ) || empty( $remote['version'] ) ) {
			return $update;
		}
		$remote_ver = (string) $remote['version'];
		if ( ! version_compare( $remote_ver, $this->version, '>' ) ) {
			return $update;
		}

		return array(
			'id'           => $this->slug,
			'slug'         => $this->slug,
			'version'      => $remote_ver,
			'url'          => (string) ( $remote['homepage'] ?? 'https://account.weixiaoduo.com/downloads' ),
			'package'      => (string) ( $remote['download_url'] ?? '' ),
			'tested'       => (string) ( $remote['tested'] ?? '' ),
			'requires_php' => (string) ( $remote['requires_php'] ?? '' ),
		);
	}

	/**
	 * Handles WordPress `plugins_api` details modal for this commercial plugin.
	 *
	 * @param false|object|array<string, mixed> $result Existing result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request args.
	 * @return false|object|array<string, mixed>
	 */
	public function filter_plugins_api( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) ) {
			return $result;
		}
		$req_slug = isset( $args->slug ) ? (string) $args->slug : '';
		if ( $req_slug !== $this->slug ) {
			return $result;
		}
		$remote = $this->fetch_remote_metadata( false );
		if ( ! is_array( $remote ) || empty( $remote['version'] ) ) {
			return $result;
		}

		return (object) array(
			'name'          => (string) ( $remote['name'] ?? $this->slug ),
			'slug'          => $this->slug,
			'version'       => (string) $remote['version'],
			'author'        => (string) ( $remote['author'] ?? '薇晓朵' ),
			'homepage'      => (string) ( $remote['homepage'] ?? 'https://www.weixiaoduo.com/' ),
			'requires'      => (string) ( $remote['requires'] ?? '' ),
			'tested'        => (string) ( $remote['tested'] ?? '' ),
			'requires_php'  => (string) ( $remote['requires_php'] ?? '' ),
			'download_link' => (string) ( $remote['download_url'] ?? '' ),
			'sections'      => isset( $remote['sections'] ) && is_array( $remote['sections'] ) ? $remote['sections'] : array(),
		);
	}

	/**
	 * Injects Authorization Bearer strictly for the configured commercial updates host.
	 *
	 * Never attaches Bearer credentials to unrelated third-party hosts or redirects.
	 *
	 * @param array<string, mixed> $args HTTP request arguments.
	 * @param string               $url  Target URL.
	 * @return array<string, mixed>
	 */
	public function filter_download_http_args( array $args, string $url ): array {
		$host = self::parse_url_part( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || strtolower( $host ) !== $this->allowed_host ) {
			return $args;
		}
		$path = self::parse_url_part( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || false === strpos( $path, '/download' ) ) {
			return $args;
		}
		$token = $this->resolve_bearer_token();
		if ( '' === $token ) {
			return $args;
		}
		if ( ! isset( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
			$args['headers'] = array();
		}
		if ( empty( $args['headers']['Authorization'] ) ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}
		return $args;
	}

	/**
	 * Queries remote Phase B endpoint (`GET /check/{slug}`) with transient caching.
	 *
	 * @param bool $force_refresh Bypass cache.
	 * @return array<string, mixed>|null
	 */
	public function fetch_remote_metadata( bool $force_refresh = false ): ?array {
		$token = $this->resolve_bearer_token();
		if ( '' === $token ) {
			return null;
		}

		$cache_key = 'wenpai_comm_upd_' . substr( md5( $this->slug . '|' . $this->api_base ), 0, 20 );
		if ( ! $force_refresh && function_exists( 'get_site_transient' ) ) {
			$cached = get_site_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return ! empty( $cached['_negative'] ) ? null : $cached;
			}
		}

		$url      = $this->api_base . '/check/' . rawurlencode( $this->slug );
		$http     = new SafeHttpClient();
		$response = $http->request(
			$url,
			array(
				'method'             => 'GET',
				'timeout'            => $this->timeout,
				'allow_render_phase' => true,
				'headers'            => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Bearer ' . $token,
				),
			)
		);

		$code = is_array( $response ) && function_exists( 'wp_remote_retrieve_response_code' )
			? (int) wp_remote_retrieve_response_code( $response )
			: ( is_array( $response ) ? (int) ( $response['response']['code'] ?? ( $response['code'] ?? 0 ) ) : 0 );
		$body = is_array( $response ) && function_exists( 'wp_remote_retrieve_body' )
			? (string) wp_remote_retrieve_body( $response )
			: ( is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '' );
		$data = '' !== $body ? json_decode( $body, true ) : null;

		if ( 200 !== $code || ! is_array( $data ) || empty( $data['version'] ) ) {
			if ( function_exists( 'set_site_transient' ) ) {
				set_site_transient( $cache_key, array( '_negative' => true ), self::NEGATIVE_CACHE_TTL );
			}
			return null;
		}

		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient( $cache_key, $data, self::CACHE_TTL );
		}
		return $data;
	}

	/**
	 * Resolves active Bearer token from explicit provider or shared encrypted site-link stores.
	 *
	 * @return string
	 */
	public function resolve_bearer_token(): string {
		if ( null !== $this->token_provider ) {
			$provided = call_user_func( $this->token_provider, $this->slug );
			if ( is_string( $provided ) && '' !== trim( $provided ) ) {
				return trim( $provided );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wenpai_commercial_update_bearer_token', '', $this->slug );
			if ( is_string( $filtered ) && '' !== trim( $filtered ) ) {
				return trim( $filtered );
			}
		}

		// Inherit Connect-Latch token stored by WP Multisite Dashboard (network) or wei-* plugins.
		$candidates = array();
		if ( function_exists( 'get_site_option' ) ) {
			$binding = get_site_option( 'weixiaoduo_account_binding', array() );
			if ( is_array( $binding ) && ! empty( $binding['token_enc'] ) ) {
				$candidates[] = (string) $binding['token_enc'];
			}
			$wpmud = get_site_option( 'wpmud_settings', array() );
			if ( is_array( $wpmud ) && ! empty( $wpmud['wxd_account_token'] ) ) {
				$candidates[] = (string) $wpmud['wxd_account_token'];
			}
		}
		if ( function_exists( 'get_option' ) ) {
			foreach ( array( 'wei_alipay_account_link', 'wei_wechat_account_link', 'wei_wechatpay_account_link' ) as $opt ) {
				$val = get_option( $opt, array() );
				if ( is_array( $val ) && ! empty( $val['token'] ) ) {
					$candidates[] = (string) $val['token'];
				}
			}
		}

		foreach ( $candidates as $raw ) {
			$plain = $this->maybe_decrypt( $raw );
			if ( '' !== $plain ) {
				return $plain;
			}
		}

		return '';
	}

	/**
	 * Decrypts SecretBox ciphertext when prefixed with `enc:v1:`.
	 *
	 * @param string $value Stored secret or plaintext token.
	 * @return string
	 */
	private function maybe_decrypt( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( SecretBox::is_ciphertext( $value ) ) {
			foreach ( array( 'weixiaoduo_site_link', 'wpmud_wxd_token', 'wei_account_link' ) as $purpose ) {
				$box       = new SecretBox( $purpose );
				$decrypted = $box->open( $value );
				if ( is_string( $decrypted ) && '' !== trim( $decrypted ) ) {
					return trim( $decrypted );
				}
			}
			return '';
		}
		return $value;
	}

	/**
	 * Parses URL component safely in both WordPress and offline unit-test runtimes.
	 *
	 * @param string $url       URL string.
	 * @param int    $component PHP_URL_* constant.
	 * @return mixed
	 */
	private static function parse_url_part( string $url, int $component ) {
		if ( function_exists( 'wp_parse_url' ) ) {
			return wp_parse_url( $url, $component );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline unit-test fallback outside WordPress.
		return parse_url( $url, $component );
	}
}
