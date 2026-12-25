<?php
/**
 * WenPai Cloud Bridge self-updater runtime primitive (ARCH-STD-2026-15 §2.1).
 *
 * @package WenPai\PluginCore\Updater
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Updater;

use WenPai\PluginCore\Http\SafeHttpClient;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Unified self-updater client for WenPai WordPress plugins.
 */
final class UpdaterClient {

	public const DEFAULT_API_URL    = 'https://updates.wenpai.net/api/v1';
	public const DEFAULT_TIMEOUT    = 5;
	public const NEGATIVE_CACHE_TTL = 900;

	/**
	 * Plugin basename.
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Plugin slug.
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
	 * Fallback product homepage URL.
	 *
	 * @var string
	 */
	private string $home_url;

	/**
	 * Cloud Bridge base API URL.
	 *
	 * @var string
	 */
	private string $api_url;

	/**
	 * Per-plugin override filter name.
	 *
	 * @var string
	 */
	private string $override_filter;

	/**
	 * Optional whitelabel brand callback.
	 *
	 * @var callable|null
	 */
	private $brand_callback;

	/**
	 * Update check HTTP timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Failure negative cache TTL in seconds.
	 *
	 * @var int
	 */
	private int $negative_cache_ttl;

	/**
	 * Optional custom WP_PLUGIN_DIR override for offline unit tests.
	 *
	 * @var string
	 */
	private string $plugins_root;

	/**
	 * Safe HTTP client.
	 *
	 * @var SafeHttpClient
	 */
	private SafeHttpClient $http_client;

	/**
	 * SHA-256 & Ed25519 integrity guard.
	 *
	 * @var UpdaterIntegrityGuard
	 */
	private UpdaterIntegrityGuard $integrity_guard;

	/**
	 * Whether WordPress update hooks have been registered.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	/**
	 * Constructor.
	 *
	 * @param string               $plugin_file Plugin basename (e.g. 'wpslug/wpslug.php').
	 * @param string               $version     Installed runtime plugin version.
	 * @param array<string, mixed> $options     Optional slug, home_url, api_url, override_filter, brand_callback, timeout, negative_cache_ttl, public_keys, strict_signature, http_client, transport, plugins_root.
	 */
	public function __construct( string $plugin_file, string $version, array $options = array() ) {
		$this->plugin_file        = ltrim( trim( $plugin_file ), '/\\' );
		$derived_dir              = dirname( $this->plugin_file );
		$default_slug             = ( '' !== $derived_dir && '.' !== $derived_dir ) ? $derived_dir : basename( $this->plugin_file, '.php' );
		$this->slug               = isset( $options['slug'] ) && is_string( $options['slug'] ) && '' !== trim( $options['slug'] ) ? trim( $options['slug'] ) : $default_slug;
		$this->version            = trim( $version );
		$this->home_url           = isset( $options['home_url'] ) && is_string( $options['home_url'] ) ? trim( $options['home_url'] ) : 'https://wpcy.com';
		$this->api_url            = isset( $options['api_url'] ) && is_string( $options['api_url'] ) && '' !== trim( $options['api_url'] ) ? rtrim( trim( $options['api_url'] ), '/' ) : self::DEFAULT_API_URL;
		$this->override_filter    = isset( $options['override_filter'] ) && is_string( $options['override_filter'] ) && '' !== trim( $options['override_filter'] ) ? trim( $options['override_filter'] ) : ( str_replace( '-', '_', $this->slug ) . '_updater_override' );
		$this->brand_callback     = isset( $options['brand_callback'] ) && is_callable( $options['brand_callback'] ) ? $options['brand_callback'] : null;
		$this->timeout            = isset( $options['timeout'] ) ? max( 1, min( 15, (int) $options['timeout'] ) ) : self::DEFAULT_TIMEOUT;
		$this->negative_cache_ttl = isset( $options['negative_cache_ttl'] ) ? max( 60, (int) $options['negative_cache_ttl'] ) : self::NEGATIVE_CACHE_TTL;
		$this->plugins_root       = isset( $options['plugins_root'] ) && is_string( $options['plugins_root'] ) ? $options['plugins_root'] : '';

		if ( isset( $options['http_client'] ) && $options['http_client'] instanceof SafeHttpClient ) {
			$this->http_client = $options['http_client'];
		} else {
			$http_opts         = isset( $options['transport'] ) && is_callable( $options['transport'] ) ? array( 'transport' => $options['transport'] ) : array();
			$this->http_client = new SafeHttpClient( $http_opts );
		}

		$this->integrity_guard = new UpdaterIntegrityGuard( $this->plugin_file, $this->slug, $this->http_client, $options );
	}

	/**
	 * Register WordPress update hooks unless yielded to an override filter. Idempotent.
	 *
	 * @return bool
	 */
	public function register(): bool {
		if ( $this->registered ) {
			return true;
		}
		if ( $this->is_overridden() || ! function_exists( 'add_filter' ) ) {
			return false;
		}

		add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( $this->integrity_guard, 'enforce_pre_download' ), 1, 4 );
		add_filter( 'upgrader_pre_download', array( $this->integrity_guard, 'verify_final_download' ), PHP_INT_MAX, 4 );
		if ( function_exists( 'add_action' ) ) {
			add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_complete' ), 10, 2 );
		}

		$this->registered = true;
		return true;
	}

	/**
	 * Whether WordPress hooks were registered (false when yielded to override filter).
	 *
	 * @return bool
	 */
	public function is_registered(): bool {
		return $this->registered;
	}

	/**
	 * Return integrity guard instance.
	 *
	 * @return UpdaterIntegrityGuard
	 */
	public function get_integrity_guard(): UpdaterIntegrityGuard {
		return $this->integrity_guard;
	}

	/**
	 * Filter callback: `update_plugins_updates.wenpai.net` (priority 10, 4 args).
	 *
	 * @param array<string, mixed>|object|false $update      Existing update payload.
	 * @param array<string, mixed>              $plugin_data Local plugin header data.
	 * @param string                            $plugin_file Plugin basename being checked.
	 * @param array<int, string>                $locales     Installed locales.
	 * @return object|array<string, mixed>|false
	 */
	public function check_update( $update, array $plugin_data, string $plugin_file, array $locales ) {
		unset( $locales );
		if ( $plugin_file !== $this->plugin_file || is_array( $update ) || is_object( $update ) ) {
			return $update;
		}
		if ( defined( 'WENPAI_UPDATER_MANUAL_ONLY' ) && constant( 'WENPAI_UPDATER_MANUAL_ONLY' ) && function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return $update;
		}

		$disk_version = isset( $plugin_data['Version'] ) && is_scalar( $plugin_data['Version'] ) ? trim( (string) $plugin_data['Version'] ) : '';
		if ( '' === $disk_version || $disk_version !== $this->version ) {
			return $update;
		}

		if ( $this->is_manual_force_check() ) {
			$this->flush_cache();
		}
		if ( $this->has_negative_cache() ) {
			return $update;
		}

		$base_url = $this->resolve_api_url();
		if ( '' === $base_url ) {
			return $update;
		}

		$response = $this->http_client->post_json(
			$base_url . '/update-check',
			array( 'plugins' => array( $this->plugin_file => array( 'Version' => $this->version ) ) ),
			array(
				'timeout'            => $this->timeout,
				'allow_render_phase' => true,
			)
		);
		if ( is_wp_error( $response ) || ! is_array( $response ) ) {
			$this->write_negative_cache();
			return $update;
		}

		$data = isset( $response['plugins'][ $this->plugin_file ] ) && is_array( $response['plugins'][ $this->plugin_file ] ) ? $response['plugins'][ $this->plugin_file ] : null;
		if ( null === $data ) {
			return $update;
		}

		$new_version = isset( $data['version'] ) && is_string( $data['version'] ) ? trim( $data['version'] ) : '';
		$package     = isset( $data['package'] ) && is_string( $data['package'] ) ? trim( $data['package'] ) : '';
		if ( '' === $new_version || ! version_compare( $new_version, $this->version, '>' ) || 0 !== strpos( $package, 'https://' ) ) {
			return $update;
		}

		$integrity = $this->integrity_guard->validate_and_remember( $data, $package, $new_version );
		if ( null === $integrity ) {
			return $update;
		}

		$assets = self::normalize_update_assets(
			isset( $data['icons'] ) && is_array( $data['icons'] ) ? $data['icons'] : array(),
			isset( $data['url'] ) && is_string( $data['url'] ) ? $data['url'] : '',
			$this->home_url
		);

		return (object) array(
			'id'                 => isset( $data['id'] ) && is_string( $data['id'] ) && '' !== $data['id'] ? $data['id'] : $this->plugin_file,
			'slug'               => isset( $data['slug'] ) && is_string( $data['slug'] ) && '' !== $data['slug'] ? $data['slug'] : $this->slug,
			'plugin'             => $this->plugin_file,
			'version'            => $new_version,
			'new_version'        => $new_version,
			'url'                => $assets['url'],
			'package'            => $package,
			'icons'              => $assets['icons'],
			'banners'            => isset( $data['banners'] ) && is_array( $data['banners'] ) ? $data['banners'] : array(),
			'requires'           => isset( $data['requires'] ) && is_string( $data['requires'] ) ? $data['requires'] : '',
			'tested'             => isset( $data['tested'] ) && is_string( $data['tested'] ) ? $data['tested'] : '',
			'requires_php'       => isset( $data['requires_php'] ) && is_string( $data['requires_php'] ) ? $data['requires_php'] : '',
			'sha256'             => $integrity['sha256'],
			'signature_scheme'   => $integrity['signature_scheme'],
			'signature_kid'      => $integrity['signature_kid'],
			'signature'          => $integrity['signature'],
			'signature_required' => $integrity['signature_required'],
			'artifact_file'      => $integrity['artifact_file'],
			'artifact_size'      => $integrity['artifact_size'],
			'artifact_signed_at' => $integrity['artifact_signed_at'],
		);
	}

	/**
	 * Filter callback: `plugins_api` (priority 20, 3 args).
	 *
	 * @param false|object|array<string, mixed> $result Existing result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function plugin_info( $result, string $action, object $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || (string) $args->slug !== $this->slug || is_object( $result ) || is_array( $result ) ) {
			return $result;
		}

		$remote = function_exists( 'get_site_transient' ) ? get_site_transient( $this->info_cache_key() ) : null;
		if ( ! is_array( $remote ) ) {
			$remote = null;
		}

		if ( null === $remote && ! $this->has_negative_cache() ) {
			$base_url = $this->resolve_api_url();
			if ( '' !== $base_url ) {
				$resp = $this->http_client->get_json(
					$base_url . '/plugins/' . rawurlencode( $this->slug ) . '/info',
					array(
						'timeout'            => $this->timeout,
						'allow_render_phase' => true,
					)
				);
				if ( ! is_wp_error( $resp ) && is_array( $resp ) && empty( $resp['error'] ) && ! empty( $resp['name'] ) ) {
					$remote = $resp;
					if ( function_exists( 'set_site_transient' ) ) {
						set_site_transient( $this->info_cache_key(), $remote, 1800 );
					}
				} else {
					$this->write_negative_cache();
				}
			}
		}

		$built = UpdaterInfoFormatter::build_plugin_info( is_array( $remote ) ? $remote : array(), $this->plugin_file, $this->slug, $this->version, $this->home_url, $this->brand_callback, $this->plugins_root );
		return null !== $built ? $built : $result;
	}

	/**
	 * Action callback: `upgrader_process_complete` (clears negative, info, and integrity caches).
	 *
	 * @param mixed                $upgrader   WP_Upgrader instance.
	 * @param array<string, mixed> $hook_extra Upgrade context.
	 * @return void
	 */
	public function on_upgrader_complete( $upgrader, array $hook_extra ): void {
		unset( $upgrader );
		$type = isset( $hook_extra['type'] ) ? (string) $hook_extra['type'] : '';
		if ( ( '' !== $type && 'plugin' !== $type )
			|| ( isset( $hook_extra['plugin'] ) && is_string( $hook_extra['plugin'] ) && $hook_extra['plugin'] !== $this->plugin_file )
			|| ( isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) && ! in_array( $this->plugin_file, $hook_extra['plugins'], true ) )
		) {
			return;
		}
		$this->flush_cache();
	}

	/**
	 * Flush negative cache, modal info cache, and stored integrity records for this plugin.
	 *
	 * @return void
	 */
	public function flush_cache(): void {
		if ( function_exists( 'delete_site_transient' ) ) {
			delete_site_transient( $this->neg_cache_key() );
			delete_site_transient( $this->info_cache_key() );
		}
		$this->integrity_guard->flush();
	}

	/**
	 * Strip broken remote SVG icons and normalize homepage URL.
	 *
	 * @param array<string, string> $icons        Icon map.
	 * @param string                $url          Candidate URL.
	 * @param string                $fallback_url Fallback homepage URL.
	 * @return array{icons: array<string, string>, url: string}
	 */
	public static function normalize_update_assets( array $icons, string $url = '', string $fallback_url = '' ): array {
		return UpdaterInfoFormatter::normalize_assets( $icons, $url, $fallback_url );
	}

	/**
	 * Check whether administrator triggered WP core `update-core.php?force-check=1`.
	 *
	 * @return bool
	 */
	private function is_manual_force_check(): bool {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'update_plugins' ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- WordPress core `force-check=1` GET flag gated by update_plugins capability and unslashed/sanitized below.
		$raw_get = isset( $_GET['force-check'] ) ? $_GET['force-check'] : null;
		if ( ! is_scalar( $raw_get ) ) {
			return false;
		}
		$raw = function_exists( 'wp_unslash' ) ? wp_unslash( (string) $raw_get ) : (string) $raw_get;
		$val = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $raw ) : trim( $raw );
		return '1' === $val;
	}

	/**
	 * Check `<slug>_updater_override` (plus `wpcy_updater_override`) and `wenpai_updater_override`.
	 *
	 * @return bool
	 */
	private function is_overridden(): bool {
		if ( ! function_exists( 'apply_filters' ) ) {
			return false;
		}
		$filters = array( $this->override_filter );
		if ( 'wp-china-yes' === $this->slug && ! in_array( 'wpcy_updater_override', $filters, true ) ) {
			$filters[] = 'wpcy_updater_override';
		}
		foreach ( $filters as $hook ) {
			if ( '' !== $hook && (bool) apply_filters( $hook, false, $this->slug, $this->plugin_file ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Per-plugin `<slug>_updater_override` legacy compatibility contract.
				return true;
			}
		}
		return (bool) apply_filters( 'wenpai_updater_override', false, $this->slug, $this->plugin_file );
	}

	/**
	 * Resolve and enforce HTTPS on filtered `wenpai_updater_api_url`.
	 *
	 * @return string
	 */
	private function resolve_api_url(): string {
		$candidate = $this->api_url;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wenpai_updater_api_url', $candidate, $this->slug );
			if ( is_string( $filtered ) ) {
				$candidate = rtrim( trim( $filtered ), '/' );
			}
		}
		return 0 === strpos( $candidate, 'https://' ) ? $candidate : '';
	}

	/**
	 * Check 15-minute per-plugin failure negative cache.
	 *
	 * @return bool
	 */
	private function has_negative_cache(): bool {
		return function_exists( 'get_site_transient' ) && ! empty( get_site_transient( $this->neg_cache_key() ) );
	}

	/**
	 * Write 15-minute per-plugin failure negative cache.
	 *
	 * @return void
	 */
	private function write_negative_cache(): void {
		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient( $this->neg_cache_key(), 1, $this->negative_cache_ttl );
		}
	}

	/**
	 * Negative cache transient key.
	 *
	 * @return string
	 */
	private function neg_cache_key(): string {
		return 'wenpai_upd_neg_' . md5( $this->plugin_file );
	}

	/**
	 * Plugin info modal transient key.
	 *
	 * @return string
	 */
	private function info_cache_key(): string {
		return 'wenpai_upd_inf_' . md5( $this->plugin_file );
	}
}
