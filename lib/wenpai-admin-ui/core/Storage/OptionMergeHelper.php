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
}
