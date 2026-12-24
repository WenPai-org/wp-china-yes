<?php
/**
 * Multisite M1 option store bridge, per-field lock enforcement, menu guard, and site cleanup.
 *
 * Bridges WenPai\PluginCore\Storage\MultisiteOptionStore (v0.2.0) with WPCY
 * wpcy_settings / wpcy_network_settings / wpcy_site_overrides (MULTISITE-STD-2026-20).
 *
 * @package WenPai\ChinaYes\Config
 * @since   3.9.3
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Config;

use WenPai\PluginCore\Storage\MultisiteOptionStore;
use WenPai\PluginCore\Storage\OptionMergeHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages M1 multisite per-field locks, subsite menu visibility, provenance, and site cleanup.
 */
final class MultisiteStore {

	/**
	 * Dedicated MultisiteOptionStore bridge option key.
	 *
	 * @var string
	 */
	public const STORE_OPTION = 'wpcy_ms_store';

	/**
	 * Key store/mirror/adminCDN/avatar/icon settings lockable from Network Admin.
	 *
	 * @var list<string>
	 */
	public const LOCKABLE_KEYS = array(
		'profile',
		'connectivity.wordpress_org',
		'connectivity.public_assets.scope',
		'connectivity.avatar',
		'connectivity.icon_photos.enabled',
		'connectivity.captcha',
		'connectivity.heartbeat',
		'connectivity.dashboard_feeds',
	);

	/**
	 * Cached MultisiteOptionStore instance.
	 *
	 * @var MultisiteOptionStore|null
	 */
	private static ?MultisiteOptionStore $store = null;

	/**
	 * Whether wp_delete_site cleanup hook has been wired.
	 *
	 * @var bool
	 */
	private static bool $cleanup_registered = false;

	/**
	 * Whether admin_menu subsite hide guard has been wired.
	 *
	 * @var bool
	 */
	private static bool $menu_guard_registered = false;

	/**
	 * Flat dotted defaults for the MultisiteOptionStore bridge.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'profile'                          => 'domestic',
			'connectivity.wordpress_org'       => 'auto',
			'connectivity.public_assets.scope' => 'both',
			'connectivity.avatar'              => 'cravatar_cn',
			'connectivity.icon_photos.enabled' => 'off',
			'connectivity.captcha'             => 'recaptcha_net',
			'connectivity.heartbeat'           => 'off',
			'connectivity.dashboard_feeds'     => 'allow',
		);
	}

	/**
	 * Optional wp-config.php constant overrides for critical acceleration paths.
	 *
	 * @return array<string, string>
	 */
	public static function constant_map(): array {
		return array(
			'connectivity.wordpress_org'       => 'WPCY_WPORG_MIRROR',
			'connectivity.public_assets.scope' => 'WPCY_PUBLIC_ASSETS_SCOPE',
			'connectivity.avatar'              => 'WPCY_AVATAR_SOURCE',
		);
	}

	/**
	 * Return the shared MultisiteOptionStore instance (M1: network_default_site_override).
	 *
	 * @param bool $fresh Force a fresh store instance (for unit tests).
	 * @return MultisiteOptionStore|null
	 */
	public static function store( bool $fresh = false ): ?MultisiteOptionStore {
		if ( ! class_exists( MultisiteOptionStore::class ) ) {
			$core_loader = dirname( __DIR__, 2 ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $core_loader ) ) {
				require_once $core_loader;
			}
			if ( ! ( defined( 'WPINC' ) && function_exists( 'did_action' ) && ! did_action( 'plugins_loaded' ) ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
				wenpai_plugin_core_boot();
			}
		}
		if ( ! class_exists( MultisiteOptionStore::class ) ) {
			return null;
		}
		if ( $fresh || null === self::$store ) {
			self::$store = new MultisiteOptionStore(
				'wp-china-yes',
				self::STORE_OPTION,
				MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
				array(
					'defaults'      => self::defaults(),
					'constant_map'  => self::constant_map(),
					'autoload'      => false,
					'lock_meta_key' => '_network_locked',
				)
			);
		}
		return self::$store;
	}

	/**
	 * Reset cached static state for isolated unit tests.
	 *
	 * @return void
	 */
	public static function reset_for_tests(): void {
		self::$store                 = null;
		self::$cleanup_registered    = false;
		self::$menu_guard_registered = false;
	}

	/**
	 * Register wp_delete_site cleanup hook via MultisiteOptionStore.
	 *
	 * @return void
	 */
	public static function register_cleanup_hook(): void {
		if ( self::$cleanup_registered ) {
			return;
		}
		$store = self::store();
		if ( null !== $store ) {
			$store->register_site_delete_cleanup( array( self::class, 'cleanup_deleted_site_extras' ) );
			self::$cleanup_registered = true;
		}
	}

	/**
	 * Register subsite admin menu visibility guard on admin_menu (Super Admins retain access).
	 *
	 * @return void
	 */
	public static function register_menu_guard(): void {
		if ( self::$menu_guard_registered || ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'admin_menu', array( self::class, 'maybe_hide_subsite_menu' ), 1000 );
		self::$menu_guard_registered = true;
	}

	/**
	 * Remove WPCY top-level menu on subsites when Network Admin enabled hide-subsite-menu.
	 *
	 * @return void
	 */
	public static function maybe_hide_subsite_menu(): void {
		if ( self::should_hide_subsite_menu() && function_exists( 'remove_menu_page' ) ) {
			remove_menu_page( 'wpcy' );
		}
	}

	/**
	 * Clean per-site WPCY options when a multisite subsite is deleted.
	 *
	 * @param int $blog_id Deleted subsite blog ID.
	 * @return void
	 */
	public static function cleanup_deleted_site_extras( int $blog_id ): void {
		if ( $blog_id <= 0 || ! class_exists( OptionMergeHelper::class ) ) {
			return;
		}
		OptionMergeHelper::delete_site_options_for_blog(
			$blog_id,
			array(
				Schema::SITE_OVERRIDES,
				self::STORE_OPTION,
				'wpcy_onboarding_redirected',
				'wpcy_stats',
				'wpcy_events',
				'wpcy_telemetry_opt_in',
				'_wpcy_demo_backup',
				'_wpcy_demo_state',
				'_wpcy_demo_stats',
			)
		);
	}

	/**
	 * Whether Network Admin enabled hiding WPCY menu on subsites.
	 *
	 * @return bool
	 */
	public static function is_subsite_menu_hidden(): bool {
		$store = self::store();
		return null !== $store && $store->is_subsite_menu_hidden();
	}

	/**
	 * Whether the menu should be hidden for the current user (remains visible to Super Admins).
	 *
	 * @return bool
	 */
	public static function should_hide_subsite_menu(): bool {
		$store = self::store();
		return null !== $store && $store->should_hide_subsite_menu();
	}

	/**
	 * Persist subsite menu visibility toggle (Super Admin only).
	 *
	 * @param bool $hidden True to hide menu from subsite admins.
	 * @return bool|\WP_Error
	 */
	public static function set_subsite_menu_hidden( bool $hidden ) {
		$store = self::store();
		return null !== $store ? $store->set_subsite_menu_hidden( $hidden ) : false;
	}

	/**
	 * Return list of network-locked dotted keys stored in MultisiteOptionStore.
	 *
	 * @return list<string>
	 */
	public static function get_locked_keys(): array {
		$store = self::store();
		if ( null === $store ) {
			return array();
		}
		$raw = $store->read_raw( true );
		if ( ! isset( $raw['_network_locked'] ) || ! is_array( $raw['_network_locked'] ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw['_network_locked'] as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$key = trim( $item );
			if ( '*' === $key ) {
				return self::LOCKABLE_KEYS;
			}
			if ( in_array( $key, self::LOCKABLE_KEYS, true ) && ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Persist network-locked dotted keys through MultisiteOptionStore (Super Admin only).
	 *
	 * @param array<int, string> $keys Dotted field keys to lock (or ['*'] for all).
	 * @return bool|\WP_Error
	 */
	public static function set_locked_keys( array $keys ) {
		$clean = array();
		foreach ( $keys as $item ) {
			$key = trim( (string) $item );
			if ( '*' === $key ) {
				$clean = array( '*' );
				break;
			}
			if ( in_array( $key, self::LOCKABLE_KEYS, true ) && ! in_array( $key, $clean, true ) ) {
				$clean[] = $key;
			}
		}
		$store = self::store();
		return null !== $store ? $store->set_network_locked_keys( $clean ) : false;
	}

	/**
	 * Whether a specific dotted key is locked by constant, global network lock, or per-field lock.
	 *
	 * @param string $key Dotted option path.
	 * @return bool
	 */
	public static function is_key_locked( string $key ): bool {
		$consts = self::constant_map();
		if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
			return true;
		}
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return false;
		}
		if ( ! self::network_allows_site_override() ) {
			return in_array( $key, self::LOCKABLE_KEYS, true );
		}
		return in_array( $key, self::get_locked_keys(), true );
	}

	/**
	 * Mirror saved network settings document into MultisiteOptionStore network array.
	 *
	 * @param array<string, mixed> $network_doc Sanitized wpcy_network_settings document.
	 * @return bool|\WP_Error
	 */
	public static function sync_from_network_document( array $network_doc ) {
		$flat = array();
		foreach ( array_keys( self::defaults() ) as $path ) {
			$val = Repository::path_get( $network_doc, $path );
			if ( null !== $val ) {
				$flat[ $path ] = $val;
			}
		}
		$store = self::store();
		if ( array() === $flat ) {
			return true;
		}
		return null !== $store ? $store->save( $flat, true ) : false;
	}

	/**
	 * Enforce wp-config constants and per-field network locks on merged effective settings.
	 *
	 * @param array<string, mixed>      $effective Merged settings document.
	 * @param array<string, mixed>|null $network   Optional network settings baseline.
	 * @return array<string, mixed>
	 */
	public static function apply_effective_locks( array $effective, ?array $network = null ): array {
		$consts = self::constant_map();
		foreach ( $consts as $path => $const_name ) {
			if ( defined( $const_name ) ) {
				$effective = self::set_path( $effective, $path, constant( $const_name ) );
			}
		}
		if ( null === $network || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return $effective;
		}
		foreach ( self::get_locked_keys() as $path ) {
			if ( ( ! isset( $consts[ $path ] ) || ! defined( $consts[ $path ] ) ) && Repository::path_exists( $network, $path ) ) {
				$effective = self::set_path( $effective, $path, Repository::path_get( $network, $path ) );
			}
		}
		return $effective;
	}

	/**
	 * Return individually locked dotted paths whose values changed between baseline and clean.
	 *
	 * @param array<string, mixed> $clean    Sanitized candidate document.
	 * @param array<string, mixed> $baseline Current baseline document.
	 * @return list<string>
	 */
	public static function changed_locked_keys( array $clean, array $baseline ): array {
		$locked = self::get_locked_keys();
		foreach ( self::constant_map() as $path => $const_name ) {
			if ( defined( $const_name ) && ! in_array( $path, $locked, true ) ) {
				$locked[] = $path;
			}
		}
		$changed = array();
		foreach ( $locked as $path ) {
			if ( Repository::path_get( $clean, $path ) !== Repository::path_get( $baseline, $path ) ) {
				$changed[] = $path;
			}
		}
		return $changed;
	}

	/**
	 * Resolve field provenance for subsite admin display.
	 *
	 * @param string                    $key            Dotted option path.
	 * @param array<string, mixed>|null $site_overrides Optional stored wpcy_site_overrides document.
	 * @return string 'constant'|'network_locked'|'site_override'|'network_default'
	 */
	public static function field_provenance( string $key, ?array $site_overrides = null ): string {
		$consts = self::constant_map();
		if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
			return 'constant';
		}
		if ( self::is_key_locked( $key ) ) {
			return 'network_locked';
		}
		if ( null === $site_overrides && function_exists( 'get_option' ) ) {
			$raw            = get_option( Schema::SITE_OVERRIDES, array() );
			$site_overrides = is_array( $raw ) ? $raw : array();
		}
		return is_array( $site_overrides ) && Repository::path_exists( $site_overrides, $key ) ? 'site_override' : 'network_default';
	}

	/**
	 * Summarize locked, inherited, and overridden counts across lockable keys.
	 *
	 * @param array<int, string>|null $keys Optional subset of keys.
	 * @return array{locked: int, inherited: int, overridden: int}
	 */
	public static function provenance_summary( ?array $keys = null ): array {
		$target = null !== $keys ? $keys : self::LOCKABLE_KEYS;
		$raw    = function_exists( 'get_option' ) ? get_option( Schema::SITE_OVERRIDES, array() ) : array();
		$ov     = is_array( $raw ) ? $raw : array();
		$counts = array(
			'locked'     => 0,
			'inherited'  => 0,
			'overridden' => 0,
		);
		foreach ( $target as $key ) {
			$src = self::field_provenance( (string) $key, $ov );
			if ( 'constant' === $src || 'network_locked' === $src ) {
				++$counts['locked'];
			} elseif ( 'site_override' === $src ) {
				++$counts['overridden'];
			} else {
				++$counts['inherited'];
			}
		}
		return $counts;
	}

	/**
	 * Whether wpcy_network_settings allows subsite overrides.
	 *
	 * @return bool
	 */
	private static function network_allows_site_override(): bool {
		if ( ! function_exists( 'get_site_option' ) ) {
			return true;
		}
		$raw = get_site_option( Schema::NETWORK_SETTINGS, array() );
		return ! is_array( $raw ) || ! array_key_exists( 'allow_site_override', $raw ) || ! empty( $raw['allow_site_override'] );
	}

	/**
	 * Set a dotted path inside a nested settings array.
	 *
	 * @param array<string, mixed> $data  Target tree.
	 * @param string               $path  Dotted path.
	 * @param mixed                $value Leaf value.
	 * @return array<string, mixed>
	 */
	private static function set_path( array $data, string $path, $value ): array {
		$segments = explode( '.', $path );
		$leaf     = array_pop( $segments );
		$cursor   = &$data;
		foreach ( $segments as $segment ) {
			if ( ! isset( $cursor[ $segment ] ) || ! is_array( $cursor[ $segment ] ) ) {
				$cursor[ $segment ] = array();
			}
			$cursor = &$cursor[ $segment ];
		}
		$cursor[ $leaf ] = $value;
		return $data;
	}
}
