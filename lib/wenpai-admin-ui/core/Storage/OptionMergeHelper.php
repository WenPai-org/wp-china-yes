<?php
/**
 * Five-tier option merging and field source/readonly inspection helper.
 *
 * Precedence order (ARCH-STD-2026-15 §2.7):
 *   1. constant       (wp-config.php constant mapped via constant_map)
 *   2. network_locked (network site_option locked keys or network_only mode)
 *   3. site           (subsite option override)
 *   4. network_default(network site_option unlocked baseline)
 *   5. default        (schema fallback default)
 *
 * @package WenPai\PluginCore\Storage
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Storage;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Pure merge and inspection helper for MultisiteOptionStore.
 */
final class OptionMergeHelper {

	/**
	 * Inspect every known field across five precedence tiers.
	 *
	 * @param string                $mode          Storage mode constant.
	 * @param array<string, mixed>  $defaults      Default field values.
	 * @param array<string, string> $constant_map  Field key => constant name.
	 * @param array<string, mixed>  $network_raw   Raw site_option array.
	 * @param array<string, mixed>  $site_raw      Raw subsite get_option array.
	 * @param string                $lock_meta_key Meta key storing locked keys list.
	 * @param bool                  $in_network_ui Whether inspecting inside Network Admin UI.
	 * @return array<string, array{value: mixed, source: string, readonly: bool}>
	 */
	public static function inspect(
		string $mode,
		array $defaults,
		array $constant_map,
		array $network_raw,
		array $site_raw,
		string $lock_meta_key = '_network_locked',
		bool $in_network_ui = false
	): array {
		$locked_map = self::extract_locked_map( $network_raw, $lock_meta_key );
		$lock_all   = isset( $locked_map['*'] );

		unset( $network_raw[ $lock_meta_key ], $site_raw[ $lock_meta_key ] );

		$keys = array_unique(
			array_merge(
				array_keys( $defaults ),
				array_keys( $constant_map ),
				array_keys( $network_raw ),
				array_keys( $site_raw )
			)
		);

		$result = array();
		foreach ( $keys as $key ) {
			$key_str = (string) $key;
			if ( $key_str === $lock_meta_key ) {
				continue;
			}

			// 1. wp-config.php constant override.
			if ( isset( $constant_map[ $key_str ] ) && '' !== $constant_map[ $key_str ] && defined( $constant_map[ $key_str ] ) ) {
				$result[ $key_str ] = array(
					'value'    => constant( $constant_map[ $key_str ] ),
					'source'   => 'constant',
					'readonly' => true,
				);
				continue;
			}

			if ( MultisiteOptionStore::MODE_NETWORK_ONLY === $mode ) {
				if ( array_key_exists( $key_str, $network_raw ) ) {
					$result[ $key_str ] = array(
						'value'    => $network_raw[ $key_str ],
						'source'   => 'network_locked',
						'readonly' => ! $in_network_ui,
					);
				} else {
					$result[ $key_str ] = array(
						'value'    => array_key_exists( $key_str, $defaults ) ? $defaults[ $key_str ] : null,
						'source'   => 'default',
						'readonly' => ! $in_network_ui,
					);
				}
				continue;
			}

			if ( MultisiteOptionStore::MODE_SITE_ONLY === $mode ) {
				if ( array_key_exists( $key_str, $site_raw ) ) {
					$result[ $key_str ] = array(
						'value'    => $site_raw[ $key_str ],
						'source'   => 'site',
						'readonly' => false,
					);
				} else {
					$result[ $key_str ] = array(
						'value'    => array_key_exists( $key_str, $defaults ) ? $defaults[ $key_str ] : null,
						'source'   => 'default',
						'readonly' => false,
					);
				}
				continue;
			}

			// MODE_NETWORK_DEFAULT_SITE_OVERRIDE: five-tier merge.
			$is_locked = $lock_all || isset( $locked_map[ $key_str ] );
			if ( $is_locked ) {
				$val                = array_key_exists( $key_str, $network_raw )
					? $network_raw[ $key_str ]
					: ( array_key_exists( $key_str, $defaults ) ? $defaults[ $key_str ] : null );
				$result[ $key_str ] = array(
					'value'    => $val,
					'source'   => 'network_locked',
					'readonly' => ! $in_network_ui,
				);
				continue;
			}

			if ( array_key_exists( $key_str, $site_raw ) ) {
				$result[ $key_str ] = array(
					'value'    => $site_raw[ $key_str ],
					'source'   => 'site',
					'readonly' => false,
				);
				continue;
			}

			if ( array_key_exists( $key_str, $network_raw ) ) {
				$result[ $key_str ] = array(
					'value'    => $network_raw[ $key_str ],
					'source'   => 'network_default',
					'readonly' => false,
				);
				continue;
			}

			$result[ $key_str ] = array(
				'value'    => array_key_exists( $key_str, $defaults ) ? $defaults[ $key_str ] : null,
				'source'   => 'default',
				'readonly' => false,
			);
		}

		return $result;
	}

	/**
	 * Flatten inspect() metadata into an effective key => value configuration array.
	 *
	 * @param array<string, array{value: mixed, source: string, readonly: bool}> $inspected Inspected field map.
	 * @return array<string, mixed>
	 */
	public static function extract_values( array $inspected ): array {
		$values = array();
		foreach ( $inspected as $key => $meta ) {
			$values[ $key ] = $meta['value'];
		}
		return $values;
	}

	/**
	 * Extract normalized map of network-locked keys (`key => true`).
	 *
	 * @param array<string, mixed> $network_raw   Raw site_option array.
	 * @param string               $lock_meta_key Lock list key.
	 * @return array<string, bool>
	 */
	public static function extract_locked_map( array $network_raw, string $lock_meta_key ): array {
		$raw = isset( $network_raw[ $lock_meta_key ] ) && is_array( $network_raw[ $lock_meta_key ] )
			? $network_raw[ $lock_meta_key ]
			: array();
		$map = array();
		foreach ( $raw as $item ) {
			if ( is_string( $item ) ) {
				$clean = trim( $item );
				if ( '' !== $clean ) {
					$map[ $clean ] = true;
				}
			}
		}
		return $map;
	}

	/**
	 * Filter subsite save payload by stripping locked keys, constant-bound keys, and unchanged network defaults.
	 *
	 * @param array<string, mixed>  $values        Incoming subsite values.
	 * @param array<string, mixed>  $existing_site Current subsite option array.
	 * @param array<string, mixed>  $network_raw   Current network site_option array.
	 * @param array<string, mixed>  $defaults      Default field values.
	 * @param array<string, string> $constant_map  Field => constant map.
	 * @param string                $lock_meta_key Lock meta key.
	 * @return array<string, mixed>
	 */
	public static function filter_subsite_override(
		array $values,
		array $existing_site,
		array $network_raw,
		array $defaults,
		array $constant_map,
		string $lock_meta_key
	): array {
		$locked_map = self::extract_locked_map( $network_raw, $lock_meta_key );
		if ( isset( $locked_map['*'] ) ) {
			unset( $existing_site[ $lock_meta_key ] );
			foreach ( array_keys( $locked_map ) as $lk ) {
				unset( $existing_site[ $lk ] );
			}
			return array();
		}

		$merged = $existing_site;
		unset( $merged[ $lock_meta_key ], $values[ $lock_meta_key ] );

		foreach ( array_keys( $locked_map ) as $locked_key ) {
			unset( $merged[ $locked_key ], $values[ $locked_key ] );
		}

		foreach ( $values as $k => $v ) {
			$key_str = (string) $k;
			if ( isset( $constant_map[ $key_str ] ) && '' !== $constant_map[ $key_str ] && defined( $constant_map[ $key_str ] ) ) {
				unset( $merged[ $key_str ] );
				continue;
			}

			$baseline = array_key_exists( $key_str, $network_raw )
				? $network_raw[ $key_str ]
				: ( array_key_exists( $key_str, $defaults ) ? $defaults[ $key_str ] : null );

			if ( ! array_key_exists( $key_str, $existing_site ) && $v === $baseline ) {
				continue;
			}
			$merged[ $key_str ] = $v;
		}

		return $merged;
	}

	/**
	 * Filter configuration values for safe export (whitelisted keys, zero secrets).
	 *
	 * @param array<string, mixed> $source        Effective or stored configuration map.
	 * @param array<int, string>   $allowed_keys  Explicit key whitelist (empty allows non-internal keys).
	 * @param array<int, string>   $secret_keys   Keys to strip unconditionally.
	 * @param string               $lock_meta_key Internal lock metadata key to exclude.
	 * @return array<string, mixed>
	 */
	public static function filter_export_data(
		array $source,
		array $allowed_keys,
		array $secret_keys,
		string $lock_meta_key
	): array {
		$allow_map  = self::key_set( $allowed_keys );
		$secret_map = self::key_set( $secret_keys );
		$out        = array();
		foreach ( $source as $k => $v ) {
			$ks = (string) $k;
			if ( '' === $ks || $ks === $lock_meta_key || '_' === $ks[0] ) {
				continue;
			}
			if ( array() !== $allow_map && ! isset( $allow_map[ $ks ] ) ) {
				continue;
			}
			if ( isset( $secret_map[ $ks ] ) || 1 === preg_match( '/(?:secret|password|passwd|token|api_key|apikey|private_key|access_key|auth_key)/i', $ks ) ) {
				continue;
			}
			$out[ $ks ] = $v;
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Validate and filter an imported configuration payload.
	 *
	 * @param array<string, mixed> $payload       Structured export array or flat key => value map.
	 * @param string               $expected_slug Owning plugin slug.
	 * @param array<int, string>   $allowed_keys  Explicit key whitelist (empty allows non-internal keys).
	 * @param string               $lock_meta_key Internal lock metadata key to strip.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function filter_import_data(
		array $payload,
		string $expected_slug,
		array $allowed_keys,
		string $lock_meta_key
	) {
		if ( isset( $payload['plugin'] ) && is_string( $payload['plugin'] ) ) {
			$incoming = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $payload['plugin'] ) ) );
			if ( '' !== $incoming && $incoming !== $expected_slug ) {
				return new \WP_Error(
					'wenpai_import_plugin_mismatch',
					'导入配置所属插件与当前插件不匹配。',
					array( 'status' => 400 )
				);
			}
		}
		$raw       = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : $payload;
		$allow_map = self::key_set( $allowed_keys );
		$filtered  = array();
		foreach ( $raw as $k => $v ) {
			$ks = (string) $k;
			if ( '' === $ks || $ks === $lock_meta_key || '_' === $ks[0] ) {
				continue;
			}
			if ( array() !== $allow_map && ! isset( $allow_map[ $ks ] ) ) {
				continue;
			}
			$filtered[ $ks ] = $v;
		}
		return $filtered;
	}

	/**
	 * Recursively remove a strictly scoped subsite cache directory (`.../cache/wenpai/<slug>/site-<blog_id>/`).
	 *
	 * @param string $dir         Candidate cache directory path.
	 * @param string $plugin_slug Clean plugin slug.
	 * @param int    $blog_id     Deleted subsite blog ID.
	 * @return bool
	 */
	public static function remove_scoped_cache_dir( string $dir, string $plugin_slug, int $blog_id ): bool {
		if ( $blog_id <= 0 ) {
			return false;
		}
		$norm   = rtrim( str_replace( '\\', '/', $dir ), '/' );
		$suffix = '/cache/wenpai/' . $plugin_slug . '/site-' . $blog_id;
		if ( strlen( $norm ) < strlen( $suffix ) || substr( $norm, -strlen( $suffix ) ) !== $suffix ) {
			return false;
		}
		if ( is_link( $norm ) || ! is_dir( $norm ) ) {
			return false;
		}
		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $norm, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $info ) {
			$path = $info->getPathname();
			if ( $info->isLink() || $info->isFile() ) {
				if ( function_exists( 'wp_delete_file' ) ) {
					wp_delete_file( $path );
				} else {
					unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Scoped cache cleanup outside WP filesystem.
				}
			} elseif ( $info->isDir() ) {
				rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Scoped cache cleanup outside WP filesystem.
			}
		}
		return rmdir( $norm ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Scoped cache cleanup outside WP filesystem.
	}

	/**
	 * Delete per-site options for a specific blog ID without full-network loops.
	 *
	 * @param int                $blog_id Deleted blog ID.
	 * @param array<int, string> $options Option keys to delete.
	 * @return void
	 */
	public static function delete_site_options_for_blog( int $blog_id, array $options ): void {
		$clean = array();
		foreach ( $options as $opt ) {
			if ( is_string( $opt ) && '' !== trim( $opt ) ) {
				$clean[] = trim( $opt );
			}
		}
		$clean = array_values( array_unique( $clean ) );
		if ( $blog_id <= 0 || array() === $clean ) {
			return;
		}
		if ( function_exists( 'delete_blog_option' ) ) {
			foreach ( $clean as $opt ) {
				delete_blog_option( $blog_id, $opt );
			}
			return;
		}
		if ( function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) && function_exists( 'delete_option' ) ) {
			switch_to_blog( $blog_id );
			try {
				foreach ( $clean as $opt ) {
					delete_option( $opt );
				}
			} finally {
				restore_current_blog();
			}
			return;
		}
		if ( function_exists( 'delete_option' ) && ( ! function_exists( 'get_current_blog_id' ) || (int) get_current_blog_id() === $blog_id ) ) {
			foreach ( $clean as $opt ) {
				delete_option( $opt );
			}
		}
	}

	/**
	 * Run safe uninstall cleanup across crons, transients, and options.
	 *
	 * @param array<string, array<int, string>> $targets              Keys: crons, transients, site_options, network_options.
	 * @param bool                              $purge_all            Whether user opted into full data purge.
	 * @param bool                              $is_network_uninstall True only for full network uninstall.
	 * @return void
	 */
	public static function run_uninstall_cleanup( array $targets, bool $purge_all, bool $is_network_uninstall ): void {
		$allow_net = ! ( function_exists( 'is_multisite' ) && is_multisite() ) || $is_network_uninstall;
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
					if ( $allow_net && function_exists( 'delete_site_transient' ) ) {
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
		if ( $allow_net && function_exists( 'delete_site_option' ) && isset( $targets['network_options'] ) && is_array( $targets['network_options'] ) ) {
			foreach ( $targets['network_options'] as $opt ) {
				if ( is_string( $opt ) && '' !== $opt ) {
					delete_site_option( $opt );
				}
			}
		}
	}

	/**
	 * Convert a string list into an O(1) lookup set.
	 *
	 * @param array<int, string> $keys Raw keys.
	 * @return array<string, bool>
	 */
	private static function key_set( array $keys ): array {
		$set = array();
		foreach ( $keys as $key ) {
			if ( is_string( $key ) && '' !== trim( $key ) ) {
				$set[ trim( $key ) ] = true;
			}
		}
		return $set;
	}
}
