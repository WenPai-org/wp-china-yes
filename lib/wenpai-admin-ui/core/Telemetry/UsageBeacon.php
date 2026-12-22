<?php
/**
 * Opt-in zero-PII weekly usage telemetry beacon (WordPress.org Guideline #7 compliant).
 *
 * Strict zero-UI, default OFF. Sends only via WP-Cron when EcoServiceGuard enables
 * `telemetry_usage`, white-label suppression is inactive, and explicit opt-in is enabled.
 *
 * @package WenPai\PluginCore\Telemetry
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Telemetry;

use WenPai\PluginCore\Ecosystem\EcoServiceGuard;
use WenPai\PluginCore\Http\SafeHttpClient;
use WenPai\PluginCore\Passport\PassportClient;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Weekly zero-PII usage telemetry beacon.
 */
final class UsageBeacon {

	const SERVICE_ID                 = 'telemetry_usage';
	const SCHEMA_VERSION             = 1;
	const DEFAULT_ENDPOINT           = 'https://updates.wenpai.net/api/v1/telemetry';
	const TELEMETRY_VERSION          = '2.1';
	const DEFAULT_OPT_IN_OPTION      = 'wenpai_telemetry_usage_opt_in';
	private const RENDER_HOOKS       = array( 'admin_init', 'admin_menu', 'admin_head', 'admin_notices', 'all_admin_notices', 'admin_footer', 'template_redirect', 'wp_head', 'the_content', 'wp_footer' );
	private const KNOWN_WENPAI_SLUGS = array( 'wp-china-yes', 'bisheng', 'wpmind', 'wpbee', 'wpbridge', 'wpsss', 'wpslug', 'wpavatar', 'wp-chinese-converter', 'wpcomments', 'wpdocs', 'wpfonts', 'wpphoto', 'wpcaptcha', 'wpdate', 'wpmaps', 'wpicp', 'wenpai-ambient', 'feimail-smtp', 'cyberforums-connect', 'wordyeah' );

	/**
	 * Normalized configuration and optional test seams.
	 *
	 * @var array<string, mixed>
	 */
	private array $cfg;

	/**
	 * Ecosystem service guard.
	 *
	 * @var EcoServiceGuard
	 */
	private EcoServiceGuard $eco_guard;

	/**
	 * Safe HTTP client.
	 *
	 * @var SafeHttpClient
	 */
	private SafeHttpClient $http;

	/**
	 * Construct a usage beacon instance.
	 *
	 * @param string               $plugin_slug    Plugin slug.
	 * @param string               $plugin_version Plugin version.
	 * @param array<string, mixed> $options        Optional dependencies and test seams.
	 */
	public function __construct( string $plugin_slug, string $plugin_version, array $options = array() ) {
		$slug                   = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $plugin_slug ) ) );
		$slug                   = '' !== $slug ? $slug : 'wenpai-plugin';
		$ep                     = isset( $options['endpoint'] ) && is_string( $options['endpoint'] ) ? trim( $options['endpoint'] ) : self::DEFAULT_ENDPOINT;
		$opt_key                = isset( $options['opt_in_option'] ) && is_string( $options['opt_in_option'] ) ? trim( $options['opt_in_option'] ) : '';
		$hook                   = isset( $options['cron_hook'] ) && is_string( $options['cron_hook'] ) ? trim( $options['cron_hook'] ) : '';
		$this->cfg              = $options;
		$this->cfg['slug']      = $slug;
		$this->cfg['version']   = trim( $plugin_version );
		$this->cfg['endpoint']  = 0 === stripos( $ep, 'https://' ) ? $ep : self::DEFAULT_ENDPOINT;
		$this->cfg['opt_in']    = '' !== $opt_key ? $opt_key : self::DEFAULT_OPT_IN_OPTION;
		$this->cfg['cron_hook'] = '' !== $hook ? $hook : 'wenpai_core_usage_beacon_' . str_replace( '-', '_', $slug );
		$this->eco_guard        = isset( $options['eco_guard'] ) && $options['eco_guard'] instanceof EcoServiceGuard ? $options['eco_guard'] : new EcoServiceGuard( $slug, array( self::SERVICE_ID ) );
		$http_opts              = array( 'strict_render_guard' => true );
		if ( isset( $options['transport'] ) && is_callable( $options['transport'] ) ) {
			$http_opts['transport'] = $options['transport'];
		}
		$this->http = isset( $options['http_client'] ) && $options['http_client'] instanceof SafeHttpClient ? $options['http_client'] : new SafeHttpClient( $http_opts );
	}

	/**
	 * Return the WP-Cron hook name owned by this beacon.
	 *
	 * @return string
	 */
	public function cron_hook(): string {
		return (string) $this->cfg['cron_hook'];
	}

	/**
	 * Check whether explicit user opt-in is enabled (strictly default OFF).
	 *
	 * @return bool
	 */
	public function is_opted_in(): bool {
		if ( isset( $this->cfg['opt_in_callback'] ) && is_callable( $this->cfg['opt_in_callback'] ) ) {
			return (bool) call_user_func( $this->cfg['opt_in_callback'] );
		}
		$val = function_exists( 'get_option' ) ? get_option( (string) $this->cfg['opt_in'], false ) : false;
		return is_bool( $val ) ? $val : ( is_int( $val ) ? 1 === $val : ( is_string( $val ) && in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true ) ) );
	}

	/**
	 * Check whether white-label mode suppresses usage telemetry.
	 *
	 * @return bool
	 */
	public function is_whitelabel_suppressed(): bool {
		$slug = (string) $this->cfg['slug'];
		if ( PassportClient::is_whitelabel_hidden( $slug ) || ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) ) ) {
			return true;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide white-label contract.
		$wl = function_exists( 'apply_filters' ) ? apply_filters( 'wenpai_admin_ui_whitelabel_config', array(), $slug ) : array();
		return is_array( $wl ) && ( ! empty( $wl['active'] ) || ! empty( $wl['hide_links'] ) );
	}

	/**
	 * Check whether EcoServiceGuard, white-label, offline mode, and explicit opt-in all allow sending.
	 *
	 * @return bool
	 */
	public function can_send(): bool {
		return ! EcoServiceGuard::is_offline_mode() && ! $this->is_whitelabel_suppressed() && $this->eco_guard->is_enabled( self::SERVICE_ID ) && $this->is_opted_in();
	}

	/**
	 * Compute non-reversible HMAC-SHA256 site hash (never transmits raw domain/URL).
	 *
	 * @return string
	 */
	public function site_hash(): string {
		$raw_url = isset( $this->cfg['site_url'] ) && is_string( $this->cfg['site_url'] ) ? $this->cfg['site_url'] : ( function_exists( 'home_url' ) ? (string) home_url() : '' );
		$salt    = isset( $this->cfg['salt'] ) && is_string( $this->cfg['salt'] ) && '' !== $this->cfg['salt'] ? $this->cfg['salt'] : ( function_exists( 'wp_salt' ) ? (string) wp_salt( 'auth' ) : 'wenpai-core-telemetry-fallback' );
		return hash_hmac( 'sha256', strtolower( trim( $raw_url ) ), $salt );
	}

	/**
	 * Derive a deterministic, non-reversible RFC 4122 UUID (8-4-4-4-12) from site_hash().
	 *
	 * Compatible with updates.wenpai.net/api/v1/telemetry uuidPattern while transmitting zero PII.
	 *
	 * @return string
	 */
	public function site_uuid(): string {
		$h       = $this->site_hash();
		$variant = dechex( ( hexdec( $h[16] ) & 0x3 ) | 0x8 );
		return sprintf(
			'%s-%s-4%s-%s%s-%s',
			substr( $h, 0, 8 ),
			substr( $h, 8, 4 ),
			substr( $h, 13, 3 ),
			$variant,
			substr( $h, 17, 3 ),
			substr( $h, 20, 12 )
		);
	}

	/**
	 * Build the strictly zero-PII payload aligned with wenpai-bridge TelemetryReport v2.1.
	 *
	 * @return array<string, mixed>
	 */
	public function build_payload(): array {
		$wp_ver      = isset( $this->cfg['wp_version'] ) && is_string( $this->cfg['wp_version'] ) ? $this->cfg['wp_version'] : ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '0.0' );
		$wp_clean    = preg_match( '/^(\d+\.\d+(?:\.\d+)?)/', trim( $wp_ver ), $m ) ? $m[1] : '0.0';
		$locale      = isset( $this->cfg['locale'] ) && is_string( $this->cfg['locale'] ) ? $this->cfg['locale'] : ( function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US' );
		$ms          = array_key_exists( 'is_multisite', $this->cfg ) ? (bool) $this->cfg['is_multisite'] : ( function_exists( 'is_multisite' ) && is_multisite() );
		$raw_feat    = isset( $this->cfg['features_callback'] ) && is_callable( $this->cfg['features_callback'] ) ? call_user_func( $this->cfg['features_callback'] ) : array();
		$raw_plugins = isset( $this->cfg['active_plugins_callback'] ) && is_callable( $this->cfg['active_plugins_callback'] ) ? call_user_func( $this->cfg['active_plugins_callback'] ) : null;
		if ( null === $raw_plugins ) {
			$files = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
			if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
				$net   = get_site_option( 'active_sitewide_plugins', array() );
				$files = array_merge( is_array( $files ) ? $files : array(), is_array( $net ) ? array_keys( $net ) : array() );
			}
			$raw_plugins = array_map( 'dirname', array_filter( is_array( $files ) ? $files : array(), 'is_string' ) );
		}
		$slug         = (string) $this->cfg['slug'];
		$ver          = (string) $this->cfg['version'];
		$active_slugs = self::sanitize_slug_list( is_array( $raw_plugins ) ? $raw_plugins : array(), self::KNOWN_WENPAI_SLUGS, 50 );
		$features     = self::sanitize_slug_list( is_array( $raw_feat ) ? $raw_feat : array(), array(), 50 );
		$plugin_rows  = array(
			array(
				'slug'      => $slug,
				'version'   => $ver,
				'is_active' => true,
			),
		);
		foreach ( $active_slugs as $companion ) {
			if ( $companion !== $slug ) {
				$plugin_rows[] = array(
					'slug'      => $companion,
					'version'   => '',
					'is_active' => true,
				);
			}
		}
		return array(
			'site_uuid'         => $this->site_uuid(),
			'wp_version'        => $wp_clean,
			'php_version'       => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
			'is_multisite'      => $ms,
			'locale'            => trim( $locale ),
			'telemetry_version' => self::TELEMETRY_VERSION,
			'plugins'           => $plugin_rows,
			'extra'             => array(
				'schema_version'        => self::SCHEMA_VERSION,
				'plugin_slug'           => $slug,
				'plugin_version'        => $ver,
				'active_wenpai_plugins' => $active_slugs,
				'enabled_features'      => $features,
			),
		);
	}

	/**
	 * Register weekly WP-Cron schedule and reconcile scheduling with can_send().
	 *
	 * @return bool
	 */
	public function register_cron(): bool {
		$hook = $this->cron_hook();
		if ( function_exists( 'add_filter' ) ) {
			// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Ensures weekly (604800s) schedule exists.
			add_filter( 'cron_schedules', array( $this, 'ensure_weekly_schedule' ) );
		}
		if ( function_exists( 'add_action' ) ) {
			add_action( $hook, array( $this, 'send' ) );
		}
		if ( ! $this->can_send() ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( $hook );
			}
			return false;
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + 3600, 'weekly', $hook );
		}
		return true;
	}

	/**
	 * Ensure a `weekly` interval exists in WP-Cron schedules.
	 *
	 * @param array<string, mixed> $schedules Registered schedules.
	 * @return array<string, mixed>
	 */
	public function ensure_weekly_schedule( array $schedules ): array {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => 604800,
				'display'  => 'Once Weekly',
			);
		}
		return $schedules;
	}

	/**
	 * Dispatch the zero-PII payload via SafeHttpClient::post_json().
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function send() {
		if ( ! $this->can_send() ) {
			return new \WP_Error( 'wenpai_telemetry_disabled', '匿名使用情况统计未开启或受白标/离线策略抑制。' );
		}
		if ( function_exists( 'doing_action' ) && ! ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			foreach ( self::RENDER_HOOKS as $hook ) {
				if ( doing_action( $hook ) ) {
					return new \WP_Error( 'wenpai_telemetry_render_blocked', '禁止在页面渲染阶段同步发送使用情况统计。' );
				}
			}
		}
		return $this->http->post_json( (string) $this->cfg['endpoint'], $this->build_payload(), array( 'timeout' => 5 ) );
	}

	/**
	 * Normalize, deduplicate, optionally allowlist, and sort slug lists.
	 *
	 * @param array<int, mixed>  $items     Raw list.
	 * @param array<int, string> $allowlist Optional allowlist.
	 * @param int                $limit     Max count.
	 * @return array<int, string>
	 */
	private static function sanitize_slug_list( array $items, array $allowlist, int $limit ): array {
		$out = array();
		foreach ( $items as $item ) {
			$slug = is_scalar( $item ) ? (string) preg_replace( '/[^a-z0-9_.-]/', '', strtolower( trim( (string) $item ) ) ) : '';
			if ( '' !== $slug && ( array() === $allowlist || in_array( $slug, $allowlist, true ) ) && ! in_array( $slug, $out, true ) ) {
				$out[] = $slug;
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		sort( $out );
		return $out;
	}
}
