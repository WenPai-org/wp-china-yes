<?php
/**
 * Three-tier Multisite option storage, isolation, export/import, and cleanup guard (ARCH-STD-2026-15 §2.7).
 *
 * @package WenPai\PluginCore\Storage
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Storage;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Multisite-aware option storage and isolation engine.
 */
final class MultisiteOptionStore {

	public const MODE_NETWORK_ONLY                  = 'network_only';
	public const MODE_NETWORK_DEFAULT_SITE_OVERRIDE = 'network_default_site_override';
	public const MODE_SITE_ONLY                     = 'site_only';

	/**
	 * Normalized store configuration (slug, option, mode, defaults, constant_map, autoload, lock_meta_key).
	 *
	 * @var array<string, mixed>
	 */
	private array $cfg;

	/**
	 * Constructor.
	 *
	 * @param string               $plugin_slug Plugin slug.
	 * @param string               $option_name Option key name.
	 * @param string               $mode        MODE_NETWORK_ONLY | MODE_NETWORK_DEFAULT_SITE_OVERRIDE | MODE_SITE_ONLY.
	 * @param array<string, mixed> $options     Optional defaults, constant_map, autoload, lock_meta_key.
	 */
	public function __construct( string $plugin_slug, string $option_name, string $mode = self::MODE_SITE_ONLY, array $options = array() ) {
		$allowed   = array( self::MODE_NETWORK_ONLY, self::MODE_NETWORK_DEFAULT_SITE_OVERRIDE, self::MODE_SITE_ONLY );
		$lock_key  = isset( $options['lock_meta_key'] ) && is_string( $options['lock_meta_key'] ) && '' !== trim( $options['lock_meta_key'] )
			? trim( $options['lock_meta_key'] )
			: '_network_locked';
		$this->cfg = array(
			'slug'         => self::clean_slug( $plugin_slug ),
			'option'       => trim( $option_name ),
			'mode'         => in_array( $mode, $allowed, true ) ? $mode : self::MODE_SITE_ONLY,
			'defaults'     => isset( $options['defaults'] ) && is_array( $options['defaults'] ) ? $options['defaults'] : array(),
			'constant_map' => isset( $options['constant_map'] ) && is_array( $options['constant_map'] ) ? $options['constant_map'] : array(),
			'autoload'     => ! array_key_exists( 'autoload', $options ) || ! empty( $options['autoload'] ),
			'lock_key'     => $lock_key,
		);
	}

	/**
	 * Return active storage mode constant.
	 *
	 * @return string
	 */
	public function get_mode(): string {
		return (string) $this->cfg['mode'];
	}

	/**
	 * Read effective merged configuration array in the current site/network context.
	 *
	 * @return array<string, mixed>
	 */
	public function get_all(): array {
		return OptionMergeHelper::extract_values( $this->inspect_fields() );
	}

	/**
	 * Read a single effective configuration key.
	 *
	 * @param string $key      Field key.
	 * @param mixed  $fallback Fallback value when absent from schema and storage.
	 * @return mixed
	 */
	public function get( string $key, $fallback = null ) {
		$all = $this->get_all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Inspect value, source ('constant'|'network_locked'|'site'|'network_default'|'default'), and readonly state.
	 *
	 * @return array<string, array{value: mixed, source: string, readonly: bool}>
	 */
	public function inspect_fields(): array {
		$in_net_ui = function_exists( 'is_network_admin' ) && is_network_admin();
		return OptionMergeHelper::inspect( (string) $this->cfg['mode'], (array) $this->cfg['defaults'], (array) $this->cfg['constant_map'], $this->read_network_array(), $this->read_site_array(), (string) $this->cfg['lock_key'], $in_net_ui );
	}

	/**
	 * Read raw stored site or network option array (for snapshot/rollback).
	 *
	 * @param bool $as_network True to read network site_option array.
	 * @return array<string, mixed>
	 */
	public function read_raw( bool $as_network = false ): array {
		return $as_network ? $this->read_network_array() : $this->read_site_array();
	}

	/**
	 * Replace raw stored option array directly (used for exact snapshot rollback).
	 *
	 * @param array<string, mixed> $data       Exact raw array to restore.
	 * @param bool                 $as_network True to replace network site_option.
	 * @return bool|\WP_Error
	 */
	public function replace_raw( array $data, bool $as_network = false ) {
		if ( $as_network ) {
			if ( self::MODE_SITE_ONLY === $this->cfg['mode'] || ! self::can_manage_network() ) {
				return self::forbidden_error( '需要多站点网络超级管理员权限才可还原全网配置。' );
			}
			return $this->persist_network_array( $data );
		}
		if ( self::MODE_NETWORK_ONLY === $this->cfg['mode'] || ! self::can_manage_site() ) {
			return self::forbidden_error( '需要站点管理员权限才可还原站点配置。' );
		}
		return $this->persist_site_array( $data );
	}

	/**
	 * Persist configuration values respecting storage mode, capabilities, and network locks.
	 *
	 * @param array<string, mixed> $values     Field values to persist.
	 * @param bool                 $as_network True when saving at Network Admin level.
	 * @return bool|\WP_Error
	 */
	public function save( array $values, bool $as_network = false ) {
		$lock_key = (string) $this->cfg['lock_key'];
		$mode     = (string) $this->cfg['mode'];
		unset( $values[ $lock_key ] );

		if ( self::MODE_NETWORK_ONLY === $mode ) {
			if ( ! $as_network || ! self::can_manage_network() ) {
				return self::forbidden_error( '当前插件仅允许由多站点网络超级管理员在网络后台统一修改。' );
			}
			return $this->persist_network_array( array_merge( $this->read_network_array(), $values ) );
		}

		if ( self::MODE_SITE_ONLY === $mode ) {
			if ( $as_network || ! self::can_manage_site() ) {
				return self::forbidden_error( '当前选项仅支持在子站管理权限下保存。' );
			}
			$current = $this->read_site_array();
			$consts  = (array) $this->cfg['constant_map'];
			unset( $current[ $lock_key ] );
			foreach ( array_keys( $values ) as $k ) {
				$k_str = (string) $k;
				if ( isset( $consts[ $k_str ] ) && '' !== $consts[ $k_str ] && defined( $consts[ $k_str ] ) ) {
					unset( $values[ $k_str ] );
				}
			}
			return $this->persist_site_array( array_merge( $current, $values ) );
		}

		if ( $as_network ) {
			if ( ! self::can_manage_network() ) {
				return self::forbidden_error( '需要多站点网络超级管理员权限才可修改全网默认配置。' );
			}
			$current = $this->read_network_array();
			$locks   = isset( $current[ $lock_key ] ) ? $current[ $lock_key ] : null;
			$merged  = array_merge( $current, $values );
			if ( null !== $locks ) {
				$merged[ $lock_key ] = $locks;
			}
			return $this->persist_network_array( $merged );
		}

		if ( ! self::can_manage_site() ) {
			return self::forbidden_error( '需要站点管理员权限才可保存配置。' );
		}
		$filtered = OptionMergeHelper::filter_subsite_override( $values, $this->read_site_array(), $this->read_network_array(), (array) $this->cfg['defaults'], (array) $this->cfg['constant_map'], $lock_key );
		return $this->persist_site_array( $filtered );
	}

	/**
	 * Set the list of field keys locked by the Network Super Admin (pass ['*'] to lock all).
	 *
	 * @param array<int, string> $keys Field keys to lock.
	 * @return bool|\WP_Error
	 */
	public function set_network_locked_keys( array $keys ) {
		$lock_key = (string) $this->cfg['lock_key'];
		if ( self::MODE_SITE_ONLY === $this->cfg['mode'] || ! self::can_manage_network() ) {
			return self::forbidden_error( '需要多站点网络超级管理员权限才可锁定配置字段。' );
		}
		$clean = array();
		foreach ( $keys as $key ) {
			if ( is_string( $key ) ) {
				$trimmed = trim( $key );
				if ( '*' === $trimmed ) {
					$clean = array( '*' );
					break;
				}
				if ( '' !== $trimmed && $trimmed !== $lock_key ) {
					$clean[] = $trimmed;
				}
			}
		}
		$current              = $this->read_network_array();
		$current[ $lock_key ] = array_values( array_unique( $clean ) );
		return $this->persist_network_array( $current );
	}

	/**
	 * Return whether network super admin enabled hiding this plugin's menu on subsites.
	 *
	 * @return bool
	 */
	public function is_subsite_menu_hidden(): bool {
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) || ! function_exists( 'get_site_option' ) ) {
			return false;
		}
		return (bool) get_site_option( 'wenpai_core_hide_subsite_menu_' . (string) $this->cfg['slug'], false );
	}

	/**
	 * Return whether the menu should be hidden for the current user (remains visible to Super Admins).
	 *
	 * @return bool
	 */
	public function should_hide_subsite_menu(): bool {
		return $this->is_subsite_menu_hidden() && ! ( function_exists( 'is_network_admin' ) && is_network_admin() ) && ! self::can_manage_network();
	}

	/**
	 * Toggle subsite menu visibility policy in network meta (Super Admin only).
	 *
	 * @param bool $hidden True to hide plugin menu from subsite admins.
	 * @return bool|\WP_Error
	 */
	public function set_subsite_menu_hidden( bool $hidden ) {
		if ( ! self::can_manage_network() ) {
			return self::forbidden_error( '需要多站点网络超级管理员权限才可设置子站菜单隐藏策略。' );
		}
		if ( ! function_exists( 'update_site_option' ) ) {
			return false;
		}
		$key = 'wenpai_core_hide_subsite_menu_' . (string) $this->cfg['slug'];
		return (bool) get_site_option( $key, false ) === $hidden || (bool) update_site_option( $key, $hidden );
	}

	/**
	 * Export schema-whitelisted configuration with all secret keys stripped.
	 *
	 * @param bool               $as_network   True to export network baseline.
	 * @param array<int, string> $allowed_keys Explicit whitelist (defaults to schema default keys when non-empty).
	 * @param array<int, string> $secret_keys  Additional secret keys to strip unconditionally.
	 * @return array{schema_version: int, plugin: string, scope: string, data: array<string, mixed>}
	 */
	public function export_config( bool $as_network = false, array $allowed_keys = array(), array $secret_keys = array() ): array {
		$defaults  = (array) $this->cfg['defaults'];
		$source    = $as_network ? array_merge( $defaults, $this->read_network_array() ) : $this->get_all();
		$whitelist = array() !== $allowed_keys ? $allowed_keys : array_keys( $defaults );
		return array(
			'schema_version' => 1,
			'plugin'         => (string) $this->cfg['slug'],
			'scope'          => $as_network ? 'network' : 'site',
			'data'           => OptionMergeHelper::filter_export_data( $source, $whitelist, $secret_keys, (string) $this->cfg['lock_key'] ),
		);
	}

	/**
	 * Validate and import configuration payload through capability and lock guardrails.
	 *
	 * @param array<string, mixed> $payload      Exported payload or flat key => value map.
	 * @param bool                 $as_network   True when importing at Network Admin level.
	 * @param array<int, string>   $allowed_keys Explicit whitelist (defaults to schema default keys when non-empty).
	 * @return bool|\WP_Error
	 */
	public function import_config( array $payload, bool $as_network = false, array $allowed_keys = array() ) {
		$whitelist = array() !== $allowed_keys ? $allowed_keys : array_keys( (array) $this->cfg['defaults'] );
		$filtered  = OptionMergeHelper::filter_import_data( $payload, (string) $this->cfg['slug'], $whitelist, (string) $this->cfg['lock_key'] );
		return is_wp_error( $filtered ) ? $filtered : $this->save( $filtered, $as_network );
	}

	/**
	 * Hook `wp_delete_site` to clean deleted subsite options and cache directory without full-network loops.
	 *
	 * @param callable|null $extra_cleanup Optional callback receiving deleted int $blog_id.
	 * @return void
	 */
	public function register_site_delete_cleanup( ?callable $extra_cleanup = null ): void {
		if ( ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action(
			'wp_delete_site',
			function ( $old_site ) use ( $extra_cleanup ): void {
				$blog_id = is_object( $old_site ) && isset( $old_site->blog_id ) ? (int) $old_site->blog_id : ( is_numeric( $old_site ) ? (int) $old_site : 0 );
				if ( $blog_id <= 0 ) {
					return;
				}
				$this->cleanup_deleted_site( $blog_id );
				if ( null !== $extra_cleanup ) {
					call_user_func( $extra_cleanup, $blog_id );
				}
			},
			10,
			1
		);
	}

	/**
	 * Clean per-site options and scoped cache directory for a single deleted subsite.
	 *
	 * @param int                $blog_id     Deleted subsite blog ID.
	 * @param array<int, string> $option_keys Additional per-site option keys to remove.
	 * @return void
	 */
	public function cleanup_deleted_site( int $blog_id, array $option_keys = array() ): void {
		if ( $blog_id <= 0 ) {
			return;
		}
		$slug = (string) $this->cfg['slug'];
		OptionMergeHelper::delete_site_options_for_blog( $blog_id, array_merge( array( (string) $this->cfg['option'] ), $option_keys ) );
		OptionMergeHelper::remove_scoped_cache_dir( self::scoped_cache_dir( $slug, false, $blog_id ), $slug, $blog_id );
	}

	/**
	 * Write a cache, credential, or diagnostic option with `autoload = false` strictly enforced.
	 *
	 * @param string $option_name   Target option name.
	 * @param mixed  $value         Value to store.
	 * @param bool   $network_scope True to store in network site_option.
	 * @return bool
	 */
	public function write_non_autoload( string $option_name, $value, bool $network_scope = false ): bool {
		$name = trim( $option_name );
		if ( '' === $name ) {
			return false;
		}
		if ( $network_scope && function_exists( 'update_site_option' ) ) {
			return (bool) update_site_option( $name, $value );
		}
		return function_exists( 'update_option' ) && (bool) update_option( $name, $value, false );
	}

	/**
	 * Return blog_id-isolated file cache directory for this store's owning plugin.
	 *
	 * @param bool $network_shared True for read-only network shared directory.
	 * @return string
	 */
	public function get_cache_dir( bool $network_shared = false ): string {
		return self::scoped_cache_dir( (string) $this->cfg['slug'], $network_shared );
	}

	/**
	 * Return blog_id-isolated file cache directory (`wp-content/cache/wenpai/<slug>/site-<blog_id>/`).
	 *
	 * @param string   $plugin_slug    Plugin slug.
	 * @param bool     $network_shared True for read-only network shared directory.
	 * @param int|null $blog_id        Optional explicit blog ID.
	 * @return string
	 */
	public static function scoped_cache_dir( string $plugin_slug, bool $network_shared = false, ?int $blog_id = null ): string {
		$slug = self::clean_slug( $plugin_slug );
		$base = defined( 'WP_CONTENT_DIR' ) && '' !== (string) WP_CONTENT_DIR
			? rtrim( str_replace( '\\', '/', (string) WP_CONTENT_DIR ), '/' )
			: rtrim( str_replace( '\\', '/', sys_get_temp_dir() ), '/' ) . '/wp-content';
		if ( $network_shared ) {
			return $base . '/cache/wenpai/' . $slug . '/shared/';
		}
		$resolved = ( null !== $blog_id && $blog_id > 0 ) ? $blog_id : ( function_exists( 'get_current_blog_id' ) ? max( 1, (int) get_current_blog_id() ) : 1 );
		return $base . '/cache/wenpai/' . $slug . '/site-' . $resolved . '/';
	}

	/**
	 * Safe uninstall cleanup guard (protects network-level credentials on single-subsite uninstall).
	 *
	 * @param array<string, array<int, string>> $targets              Keys: crons, transients, site_options, network_options.
	 * @param bool                              $purge_all            Whether user opted into full data purge.
	 * @param bool                              $is_network_uninstall True only when uninstalling across the entire network.
	 * @return void
	 */
	public function uninstall_cleanup( array $targets, bool $purge_all = false, bool $is_network_uninstall = false ): void {
		OptionMergeHelper::run_uninstall_cleanup( $targets, $purge_all, $is_network_uninstall );
	}

	/**
	 * Read raw network site_option array.
	 *
	 * @return array<string, mixed>
	 */
	private function read_network_array(): array {
		if ( self::MODE_SITE_ONLY === $this->cfg['mode'] || ! function_exists( 'get_site_option' ) ) {
			return array();
		}
		$raw = get_site_option( (string) $this->cfg['option'], array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Read raw subsite option array.
	 *
	 * @return array<string, mixed>
	 */
	private function read_site_array(): array {
		if ( self::MODE_NETWORK_ONLY === $this->cfg['mode'] || ! function_exists( 'get_option' ) ) {
			return array();
		}
		$raw = get_option( (string) $this->cfg['option'], array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Write network site_option array.
	 *
	 * @param array<string, mixed> $data Data to store.
	 * @return bool
	 */
	private function persist_network_array( array $data ): bool {
		$opt = (string) $this->cfg['option'];
		return function_exists( 'update_site_option' ) && ( get_site_option( $opt, null ) === $data || (bool) update_site_option( $opt, $data ) );
	}

	/**
	 * Write subsite option array respecting autoload setting.
	 *
	 * @param array<string, mixed> $data Data to store.
	 * @return bool
	 */
	private function persist_site_array( array $data ): bool {
		$opt = (string) $this->cfg['option'];
		return function_exists( 'update_option' ) && ( get_option( $opt, null ) === $data || (bool) update_option( $opt, $data, (bool) $this->cfg['autoload'] ) );
	}

	/**
	 * Check manage_network_options capability.
	 *
	 * @return bool
	 */
	private static function can_manage_network(): bool {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_network_options' );
	}

	/**
	 * Check manage_options capability.
	 *
	 * @return bool
	 */
	private static function can_manage_site(): bool {
		return function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Build standard 403 WP_Error.
	 *
	 * @param string $message Error message.
	 * @return \WP_Error
	 */
	private static function forbidden_error( string $message ): \WP_Error {
		return new \WP_Error( 'wenpai_option_forbidden', $message, array( 'status' => 403 ) );
	}

	/**
	 * Sanitize plugin slug.
	 *
	 * @param string $slug Raw slug.
	 * @return string
	 */
	private static function clean_slug( string $slug ): string {
		$clean = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $slug ) ) );
		return '' !== $clean ? $clean : 'wenpai';
	}
}
