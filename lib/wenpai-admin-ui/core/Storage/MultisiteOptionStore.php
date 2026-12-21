<?php
/**
 * Three-tier Multisite option storage, isolation, and uninstall guard (ARCH-STD-2026-15 §2.7).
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
	 * Sanitized plugin slug.
	 *
	 * @var string
	 */
	private string $plugin_slug;

	/**
	 * WordPress option / site_option key name.
	 *
	 * @var string
	 */
	private string $option_name;

	/**
	 * Storage profile mode.
	 *
	 * @var string
	 */
	private string $mode;

	/**
	 * Schema default values.
	 *
	 * @var array<string, mixed>
	 */
	private array $defaults;

	/**
	 * Map of field key => wp-config.php constant name.
	 *
	 * @var array<string, string>
	 */
	private array $constant_map;

	/**
	 * Whether subsite options should autoload.
	 *
	 * @var bool
	 */
	private bool $autoload;

	/**
	 * Internal meta key holding network-locked field names inside site_option.
	 *
	 * @var string
	 */
	private string $lock_meta_key;

	/**
	 * Constructor.
	 *
	 * @param string               $plugin_slug Plugin slug.
	 * @param string               $option_name Option key name.
	 * @param string               $mode        MODE_NETWORK_ONLY | MODE_NETWORK_DEFAULT_SITE_OVERRIDE | MODE_SITE_ONLY.
	 * @param array<string, mixed> $options     Optional defaults, constant_map, autoload, lock_meta_key.
	 */
	public function __construct(
		string $plugin_slug,
		string $option_name,
		string $mode = self::MODE_SITE_ONLY,
		array $options = array()
	) {
		$this->plugin_slug   = self::clean_slug( $plugin_slug );
		$this->option_name   = trim( $option_name );
		$allowed             = array( self::MODE_NETWORK_ONLY, self::MODE_NETWORK_DEFAULT_SITE_OVERRIDE, self::MODE_SITE_ONLY );
		$this->mode          = in_array( $mode, $allowed, true ) ? $mode : self::MODE_SITE_ONLY;
		$this->defaults      = isset( $options['defaults'] ) && is_array( $options['defaults'] ) ? $options['defaults'] : array();
		$this->constant_map  = isset( $options['constant_map'] ) && is_array( $options['constant_map'] ) ? $options['constant_map'] : array();
		$this->autoload      = ! array_key_exists( 'autoload', $options ) || ! empty( $options['autoload'] );
		$this->lock_meta_key = isset( $options['lock_meta_key'] ) && is_string( $options['lock_meta_key'] ) && '' !== trim( $options['lock_meta_key'] )
			? trim( $options['lock_meta_key'] )
			: '_network_locked';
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
		return OptionMergeHelper::inspect(
			$this->mode,
			$this->defaults,
			$this->constant_map,
			$this->read_network_array(),
			$this->read_site_array(),
			$this->lock_meta_key,
			$in_net_ui
		);
	}

	/**
	 * Persist configuration values respecting storage mode, capabilities, and network locks.
	 *
	 * @param array<string, mixed> $values     Field values to persist.
	 * @param bool                 $as_network True when saving at Network Admin level.
	 * @return bool|\WP_Error
	 */
	public function save( array $values, bool $as_network = false ) {
		unset( $values[ $this->lock_meta_key ] );

		if ( self::MODE_NETWORK_ONLY === $this->mode ) {
			if ( ! $as_network || ! self::can_manage_network() ) {
				return self::forbidden_error( '当前插件仅允许由多站点网络超级管理员在网络后台统一修改。' );
			}
			return $this->persist_network_array( array_merge( $this->read_network_array(), $values ) );
		}

		if ( self::MODE_SITE_ONLY === $this->mode ) {
			if ( $as_network || ! self::can_manage_site() ) {
				return self::forbidden_error( '当前选项仅支持在子站管理权限下保存。' );
			}
			$current = $this->read_site_array();
			unset( $current[ $this->lock_meta_key ] );
			foreach ( array_keys( $values ) as $k ) {
				$k_str = (string) $k;
				if ( isset( $this->constant_map[ $k_str ] ) && '' !== $this->constant_map[ $k_str ] && defined( $this->constant_map[ $k_str ] ) ) {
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
			$locks   = isset( $current[ $this->lock_meta_key ] ) ? $current[ $this->lock_meta_key ] : null;
			$merged  = array_merge( $current, $values );
			if ( null !== $locks ) {
				$merged[ $this->lock_meta_key ] = $locks;
			}
			return $this->persist_network_array( $merged );
		}

		if ( ! self::can_manage_site() ) {
			return self::forbidden_error( '需要站点管理员权限才可保存配置。' );
		}

		$filtered = OptionMergeHelper::filter_subsite_override(
			$values,
			$this->read_site_array(),
			$this->read_network_array(),
			$this->defaults,
			$this->constant_map,
			$this->lock_meta_key
		);
		return $this->persist_site_array( $filtered );
	}

	/**
	 * Set the list of field keys locked by the Network Super Admin (pass ['*'] to lock all).
	 *
	 * @param array<int, string> $keys Field keys to lock.
	 * @return bool|\WP_Error
	 */
	public function set_network_locked_keys( array $keys ) {
		if ( self::MODE_SITE_ONLY === $this->mode || ! self::can_manage_network() ) {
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
				if ( '' !== $trimmed && $trimmed !== $this->lock_meta_key ) {
					$clean[] = $trimmed;
				}
			}
		}

		$current                         = $this->read_network_array();
		$current[ $this->lock_meta_key ] = array_values( array_unique( $clean ) );
		return $this->persist_network_array( $current );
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
		return self::scoped_cache_dir( $this->plugin_slug, $network_shared );
	}

	/**
	 * Return blog_id-isolated file cache directory (`wp-content/cache/wenpai/<slug>/site-<blog_id>/`).
	 *
	 * @param string $plugin_slug    Plugin slug.
	 * @param bool   $network_shared True for read-only network shared directory.
	 * @return string
	 */
	public static function scoped_cache_dir( string $plugin_slug, bool $network_shared = false ): string {
		$slug = self::clean_slug( $plugin_slug );
		$base = defined( 'WP_CONTENT_DIR' ) && '' !== (string) WP_CONTENT_DIR
			? rtrim( str_replace( '\\', '/', (string) WP_CONTENT_DIR ), '/' )
			: rtrim( str_replace( '\\', '/', sys_get_temp_dir() ), '/' ) . '/wp-content';

		if ( $network_shared ) {
			return $base . '/cache/wenpai/' . $slug . '/shared/';
		}
		$blog_id = function_exists( 'get_current_blog_id' ) ? max( 1, (int) get_current_blog_id() ) : 1;
		return $base . '/cache/wenpai/' . $slug . '/site-' . $blog_id . '/';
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
		$allow_network = ! ( function_exists( 'is_multisite' ) && is_multisite() ) || $is_network_uninstall;

		if ( function_exists( 'wp_clear_scheduled_hook' ) && isset( $targets['crons'] ) && is_array( $targets['crons'] ) ) {
			foreach ( $targets['crons'] as $hook ) {
				if ( is_string( $hook ) && '' !== $hook ) {
					wp_clear_scheduled_hook( $hook );
				}
			}
		}

		if ( isset( $targets['transients'] ) && is_array( $targets['transients'] ) ) {
			foreach ( $targets['transients'] as $tr ) {
				if ( is_string( $tr ) && '' !== $tr ) {
					if ( function_exists( 'delete_transient' ) ) {
						delete_transient( $tr );
					}
					if ( $allow_network && function_exists( 'delete_site_transient' ) ) {
						delete_site_transient( $tr );
					}
				}
			}
		}

		if ( ! $purge_all ) {
			return;
		}

		if ( function_exists( 'delete_option' ) && isset( $targets['site_options'] ) && is_array( $targets['site_options'] ) ) {
			foreach ( $targets['site_options'] as $opt ) {
				if ( is_string( $opt ) && '' !== $opt ) {
					delete_option( $opt );
				}
			}
		}

		if ( $allow_network && function_exists( 'delete_site_option' ) && isset( $targets['network_options'] ) && is_array( $targets['network_options'] ) ) {
			foreach ( $targets['network_options'] as $opt ) {
				if ( is_string( $opt ) && '' !== $opt ) {
					delete_site_option( $opt );
				}
			}
		}
	}

	/**
	 * Read raw network site_option array.
	 *
	 * @return array<string, mixed>
	 */
	private function read_network_array(): array {
		if ( self::MODE_SITE_ONLY === $this->mode || ! function_exists( 'get_site_option' ) ) {
			return array();
		}
		$raw = get_site_option( $this->option_name, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Read raw subsite option array.
	 *
	 * @return array<string, mixed>
	 */
	private function read_site_array(): array {
		if ( self::MODE_NETWORK_ONLY === $this->mode || ! function_exists( 'get_option' ) ) {
			return array();
		}
		$raw = get_option( $this->option_name, array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Write network site_option array.
	 *
	 * @param array<string, mixed> $data Data to store.
	 * @return bool
	 */
	private function persist_network_array( array $data ): bool {
		if ( ! function_exists( 'update_site_option' ) ) {
			return false;
		}
		return get_site_option( $this->option_name, null ) === $data || (bool) update_site_option( $this->option_name, $data );
	}

	/**
	 * Write subsite option array respecting autoload setting.
	 *
	 * @param array<string, mixed> $data Data to store.
	 * @return bool
	 */
	private function persist_site_array( array $data ): bool {
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}
		return get_option( $this->option_name, null ) === $data || (bool) update_option( $this->option_name, $data, $this->autoload );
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
	 * Sanitize plugin slug for filesystem paths.
	 *
	 * @param string $slug Raw slug.
	 * @return string
	 */
	private static function clean_slug( string $slug ): string {
		$clean = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $slug ) ) );
		return '' !== $clean ? $clean : 'wenpai';
	}
}
