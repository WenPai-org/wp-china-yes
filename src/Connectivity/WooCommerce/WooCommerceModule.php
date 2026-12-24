<?php
/**
 * Conditional WooCommerce acceleration: GeoIP edge-header/cache routing and admin noise suppression.
 *
 * Activates only when WooCommerce is detected so non-WooCommerce sites incur zero runtime overhead.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\WooCommerce;

use WenPai\ChinaYes\Core\ConditionalModule;
use WenPai\ChinaYes\Core\Config;
use WenPai\ChinaYes\Core\EcoServices;
use WenPai\ChinaYes\Core\Environment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module id connectivity.woocommerce.
 */
final class WooCommerceModule implements ConditionalModule {

	/**
	 * Transient TTL for hashed-IP geolocation cache (24 hours).
	 *
	 * @since 4.1.0
	 */
	public const GEOIP_CACHE_TTL = 86400;

	/**
	 * Transient key prefix for hashed-IP geolocation results.
	 *
	 * @since 4.1.0
	 */
	public const GEOIP_CACHE_PREFIX = 'wpcy_geoip_';

	/**
	 * Strict timeout in seconds for prepended domestic GeoIP API fallback calls.
	 *
	 * @since 4.1.0
	 */
	public const GEOIP_API_TIMEOUT = 2;

	/**
	 * Edge CDN / reverse-proxy country code headers checked in priority order.
	 *
	 * @since 4.1.0
	 *
	 * @var list<string>
	 */
	private const EDGE_COUNTRY_HEADERS = array(
		'HTTP_CF_IPCOUNTRY',
		'HTTP_X_GEO_COUNTRY',
		'HTTP_EO_CLIENT_COUNTRY',
	);

	/**
	 * Domestic-accessible fast GeoIP API service identifier registered with WooCommerce.
	 *
	 * @since 4.1.0
	 */
	private const DOMESTIC_GEOIP_KEY = 'wpcy_ipsb';

	/**
	 * Domestic-accessible fast GeoIP API endpoint template.
	 *
	 * @since 4.1.0
	 */
	private const DOMESTIC_GEOIP_URL = 'https://api.ip.sb/geoip/%s';

	/**
	 * WooCommerce Admin non-essential remote noise features stripped when `block_admin_noise` is enabled.
	 *
	 * Never touches orders, HPOS, payments, refunds, shipping, or tax features.
	 *
	 * @since 4.1.0
	 *
	 * @var list<string>
	 */
	private const BLOCKED_ADMIN_FEATURES = array(
		'remote-inbox-notifications',
		'marketing',
	);

	/**
	 * Config read model.
	 *
	 * @var Config
	 */
	private Config $config;

	/**
	 * Last public IP address passed into `filter_geolocate_ip` during this request for post-lookup caching.
	 *
	 * @var string
	 */
	private string $last_lookup_ip = '';

	/**
	 * Constructor. Does not register hooks.
	 *
	 * @since 4.1.0
	 *
	 * @param Config $config Config read model.
	 */
	public function __construct( Config $config ) {
		$this->config = $config;
	}

	/**
	 * Module id.
	 *
	 * @since 4.1.0
	 */
	public function id(): string {
		return 'connectivity.woocommerce';
	}

	/**
	 * No module dependencies.
	 *
	 * @since 4.1.0
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * Runs on admin, frontend, and REST when WooCommerce is active.
	 *
	 * @since 4.1.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return array( Environment::ADMIN, Environment::FRONTEND, Environment::REST );
	}

	/**
	 * Whether WooCommerce is active on the current site.
	 *
	 * @since 4.1.0
	 *
	 * @return bool
	 */
	public static function is_woocommerce_active(): bool {
		$detected = class_exists( 'WooCommerce', false ) || defined( 'WC_VERSION' );
		if ( function_exists( 'apply_filters' ) ) {
			$detected = (bool) apply_filters( 'wpcy_woocommerce_detected', $detected );
		}

		return $detected;
	}

	/**
	 * Activate only when WooCommerce is present and recovery_mode is off.
	 *
	 * @since 4.1.0
	 *
	 * @param Config      $config      Config read model.
	 * @param Environment $environment Current request scene.
	 */
	public function enabled( Config $config, Environment $environment ): bool {
		unset( $environment );

		if ( (bool) $config->get( 'recovery_mode', false ) ) {
			return false;
		}

		if ( ! self::is_woocommerce_active() ) {
			return false;
		}

		$wc = $this->wc_settings( $config );

		return $wc['geoip_accel'] || $wc['block_admin_noise'];
	}

	/**
	 * Register WooCommerce GeoIP acceleration and admin noise filters.
	 *
	 * @since 4.1.0
	 */
	public function register(): void {
		$wc = $this->wc_settings( $this->config );

		if ( $wc['geoip_accel'] ) {
			add_filter( 'woocommerce_geolocate_ip', array( $this, 'filter_geolocate_ip' ), 5, 4 );
			if ( ! self::is_offline_mode() && $this->is_domestic_or_mixed() ) {
				add_filter( 'woocommerce_geolocation_geoip_apis', array( $this, 'filter_geoip_apis' ), 10 );
				add_filter( 'woocommerce_geolocation_geoip_response_' . self::DOMESTIC_GEOIP_KEY, array( $this, 'parse_domestic_geoip_response' ), 10, 2 );
				add_filter( 'http_request_args', array( $this, 'cap_geoip_api_timeout' ), 10, 2 );
			}
		}

		if ( $wc['block_admin_noise'] ) {
			add_filter( 'woocommerce_allow_marketplace_suggestions', array( $this, 'return_false' ), 999 );
			add_filter( 'woocommerce_show_marketplace_suggestions', array( $this, 'return_false' ), 999 );
			add_filter( 'woocommerce_helper_suppress_admin_notices', array( $this, 'return_true' ), 999 );
			add_filter( 'woocommerce_admin_features', array( $this, 'filter_admin_features' ), 999 );
		}
	}

	/**
	 * Early short-circuit for `woocommerce_geolocate_ip`:
	 * 1) Skip private, loopback, and reserved IPs.
	 * 2) Read 0ms CDN/proxy edge country headers (CF-IPCountry, X-Geo-Country, EO-Client-Country).
	 * 3) Read 24h hashed-IP transient cache without storing raw IPs.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $geoip_data   Existing short-circuit value (usually false).
	 * @param mixed $ip_address   Candidate visitor IP address.
	 * @param mixed $fallback     Whether fallback is allowed.
	 * @param mixed $api_fallback Whether API fallback is allowed.
	 * @return mixed Two-letter uppercase ISO country code or original $geoip_data.
	 */
	public function filter_geolocate_ip( $geoip_data, $ip_address = '', $fallback = false, $api_fallback = true ) {
		unset( $fallback, $api_fallback );

		if ( false !== $geoip_data && '' !== $geoip_data && null !== $geoip_data ) {
			return $geoip_data;
		}

		$ip = is_string( $ip_address ) ? trim( $ip_address ) : '';
		if ( '' !== $ip && ! self::is_public_ip( $ip ) ) {
			return false;
		}

		$edge_country = self::country_from_edge_headers();
		if ( '' !== $edge_country ) {
			return $edge_country;
		}

		if ( '' !== $ip ) {
			$this->last_lookup_ip = $ip;
			if ( function_exists( 'get_transient' ) ) {
				$cached = get_transient( self::geoip_cache_key( $ip ) );
				if ( is_string( $cached ) ) {
					$normalized = self::normalize_country_code( $cached );
					if ( '' !== $normalized ) {
						return $normalized;
					}
				}
			}
		}

		return false;
	}

	/**
	 * Prepend CN-accessible fast GeoIP API endpoints for domestic and mixed sites while preserving upstream APIs.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $apis Registered WooCommerce GeoIP API map.
	 * @return mixed
	 */
	public function filter_geoip_apis( $apis ) {
		if ( ! is_array( $apis ) ) {
			return $apis;
		}

		if ( self::is_offline_mode() || ! $this->is_domestic_or_mixed() ) {
			return $apis;
		}

		$prepended = array(
			self::DOMESTIC_GEOIP_KEY => self::DOMESTIC_GEOIP_URL,
		);

		return $prepended + $apis;
	}

	/**
	 * Parse JSON response from the prepended domestic GeoIP API and cache the country code for 24h.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $country Existing parsed country code.
	 * @param mixed $body    Raw HTTP response body.
	 * @return string
	 */
	public function parse_domestic_geoip_response( $country, $body ): string {
		$current = is_string( $country ) ? self::normalize_country_code( $country ) : '';
		if ( '' !== $current ) {
			return $current;
		}

		if ( ! is_string( $body ) || '' === trim( $body ) ) {
			return '';
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}

		$raw_code = '';
		if ( isset( $decoded['country_code'] ) && is_string( $decoded['country_code'] ) ) {
			$raw_code = $decoded['country_code'];
		} elseif ( isset( $decoded['countryCode'] ) && is_string( $decoded['countryCode'] ) ) {
			$raw_code = $decoded['countryCode'];
		}

		$resolved = self::normalize_country_code( $raw_code );
		if ( '' !== $resolved && '' !== $this->last_lookup_ip ) {
			self::cache_country_for_ip( $this->last_lookup_ip, $resolved );
		}

		return $resolved;
	}

	/**
	 * Enforce a strict 2-second timeout on prepended domestic GeoIP API calls.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $parsed_args WordPress HTTP request arguments.
	 * @param mixed $url         Request URL.
	 * @return mixed
	 */
	public function cap_geoip_api_timeout( $parsed_args, $url ) {
		if ( ! is_array( $parsed_args ) || ! is_string( $url ) ) {
			return $parsed_args;
		}

		if ( 0 === stripos( $url, 'https://api.ip.sb/geoip/' ) ) {
			$current                = isset( $parsed_args['timeout'] ) ? (float) $parsed_args['timeout'] : (float) self::GEOIP_API_TIMEOUT;
			$parsed_args['timeout'] = min( $current > 0 ? $current : (float) self::GEOIP_API_TIMEOUT, (float) self::GEOIP_API_TIMEOUT );
		}

		return $parsed_args;
	}

	/**
	 * Strip remote inbox notifications and marketing panels from WooCommerce Admin features.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $features WooCommerce Admin feature slug list.
	 * @return mixed
	 */
	public function filter_admin_features( $features ) {
		if ( ! is_array( $features ) ) {
			return $features;
		}

		return array_values(
			array_filter(
				$features,
				static function ( $feature ): bool {
					return ! is_string( $feature ) || ! in_array( $feature, self::BLOCKED_ADMIN_FEATURES, true );
				}
			)
		);
	}

	/**
	 * Helper callback returning false without depending on global `__return_false`.
	 *
	 * @since 4.1.0
	 */
	public function return_false(): bool {
		return false;
	}

	/**
	 * Helper callback returning true without depending on global `__return_true`.
	 *
	 * @since 4.1.0
	 */
	public function return_true(): bool {
		return true;
	}

	/**
	 * Whether $ip is a valid public (non-private, non-reserved, non-loopback) IPv4 or IPv6 address.
	 *
	 * @since 4.1.0
	 *
	 * @param string $ip Candidate IP address.
	 * @return bool
	 */
	public static function is_public_ip( string $ip ): bool {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Compute the privacy-safe transient key for an IP address (never stores raw IP).
	 *
	 * @since 4.1.0
	 *
	 * @param string $ip Public IP address.
	 * @return string
	 */
	public static function geoip_cache_key( string $ip ): string {
		$salt = function_exists( 'wp_salt' ) ? (string) wp_salt() : ( defined( 'AUTH_SALT' ) ? (string) constant( 'AUTH_SALT' ) : 'wpcy_geoip' );

		return self::GEOIP_CACHE_PREFIX . substr( hash( 'sha256', $ip . $salt ), 0, 16 );
	}

	/**
	 * Persist a validated country code for a public IP in the 24h hashed transient cache.
	 *
	 * @since 4.1.0
	 *
	 * @param string $ip      Public IP address.
	 * @param string $country ISO 3166-1 alpha-2 country code.
	 * @return bool
	 */
	public static function cache_country_for_ip( string $ip, string $country ): bool {
		$normalized = self::normalize_country_code( $country );
		if ( '' === $normalized || ! self::is_public_ip( $ip ) || ! function_exists( 'set_transient' ) ) {
			return false;
		}

		return (bool) set_transient( self::geoip_cache_key( $ip ), $normalized, self::GEOIP_CACHE_TTL );
	}

	/**
	 * Read a validated 2-letter ISO country code from CDN/proxy edge headers.
	 *
	 * @since 4.1.0
	 *
	 * @param array<string, mixed>|null $server Optional $_SERVER override for tests.
	 * @return string Uppercase 2-letter ISO code or empty string.
	 */
	public static function country_from_edge_headers( ?array $server = null ): string {
		$bag = null !== $server ? $server : $_SERVER;
		foreach ( self::EDGE_COUNTRY_HEADERS as $header ) {
			if ( ! isset( $bag[ $header ] ) || ! is_string( $bag[ $header ] ) ) {
				continue;
			}
			$raw  = function_exists( 'wp_unslash' ) ? (string) wp_unslash( $bag[ $header ] ) : $bag[ $header ];
			$code = self::normalize_country_code( $raw );
			if ( '' !== $code ) {
				return $code;
			}
		}

		return '';
	}

	/**
	 * Validate and normalize a 2-letter uppercase ISO country code, excluding `XX` and `T1`.
	 *
	 * @since 4.1.0
	 *
	 * @param string $raw Raw country code value.
	 * @return string
	 */
	public static function normalize_country_code( string $raw ): string {
		$code = strtoupper( trim( $raw ) );
		if ( 1 !== preg_match( '/^[A-Z]{2}$/', $code ) ) {
			return '';
		}
		if ( 'XX' === $code || 'T1' === $code ) {
			return '';
		}

		return $code;
	}

	/**
	 * Normalized WooCommerce connectivity flags from config.
	 *
	 * @param Config $config Config read model.
	 * @return array{payment_bypass: bool, geoip_accel: bool, block_admin_noise: bool}
	 */
	private function wc_settings( Config $config ): array {
		$raw     = $config->get( 'connectivity.woocommerce', array() );
		$arr     = is_array( $raw ) ? $raw : array();
		$profile = (string) $config->get( 'profile', 'domestic' );

		return array(
			'payment_bypass'    => ! array_key_exists( 'payment_bypass', $arr ) || (bool) $arr['payment_bypass'],
			'geoip_accel'       => ! array_key_exists( 'geoip_accel', $arr ) || (bool) $arr['geoip_accel'],
			'block_admin_noise' => array_key_exists( 'block_admin_noise', $arr )
				? (bool) $arr['block_admin_noise']
				: ( 'crossborder' !== $profile && 'inbound' !== $profile ),
		);
	}

	/**
	 * Whether the active site profile is `domestic` or `mixed`.
	 *
	 * @return bool
	 */
	private function is_domestic_or_mixed(): bool {
		$profile = (string) $this->config->get( 'profile', 'domestic' );

		return 'domestic' === $profile || 'mixed' === $profile;
	}

	/**
	 * Whether global or plugin-scoped offline mode is active.
	 *
	 * @return bool
	 */
	private static function is_offline_mode(): bool {
		if ( defined( 'WENPAI_OFFLINE_MODE' ) && (bool) constant( 'WENPAI_OFFLINE_MODE' ) ) {
			return true;
		}

		return EcoServices::is_offline_mode();
	}
}
