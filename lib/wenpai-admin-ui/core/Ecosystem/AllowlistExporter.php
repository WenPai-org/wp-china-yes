<?php
/**
 * Outbound firewall `host:443` allowlist exporter, CSP domain scrubber, and env flag parser.
 *
 * @package WenPai\PluginCore\Ecosystem
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Ecosystem;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Stateless helpers for firewall allowlist export, CSP filtering, and offline constant parsing.
 */
final class AllowlistExporter {

	/**
	 * Export enabled service domains as deduplicated `host:443` entries.
	 *
	 * @param string                           $plugin_slug   Owning plugin slug.
	 * @param array<int, array<string, mixed>> $manifest_view Output of EcoServiceGuard::get_manifest_view().
	 * @param bool                             $offline_mode  Whether global offline mode is active.
	 * @param string                           $format        'json' (structured array) or 'txt' (plain lines).
	 * @return array<string, mixed>|string
	 */
	public static function export(
		string $plugin_slug,
		array $manifest_view,
		bool $offline_mode = false,
		string $format = 'json'
	) {
		$hosts            = array();
		$enabled_services = array();

		foreach ( $manifest_view as $item ) {
			if ( empty( $item['enabled'] ) ) {
				continue;
			}
			$enabled_services[] = isset( $item['id'] ) ? (string) $item['id'] : '';
			$domains            = isset( $item['domains'] ) && is_array( $item['domains'] ) ? $item['domains'] : array();
			foreach ( $domains as $domain ) {
				$clean = self::normalize_host( (string) $domain );
				if ( '' !== $clean ) {
					$hosts[ $clean . ':443' ] = true;
				}
			}
		}

		$entries = array_keys( $hosts );
		sort( $entries, SORT_STRING );

		if ( 'txt' === strtolower( trim( $format ) ) ) {
			return array() === $entries ? '' : ( implode( "\n", $entries ) . "\n" );
		}

		return array(
			'plugin'           => $plugin_slug,
			'offline_mode'     => $offline_mode,
			'port'             => 443,
			'entries'          => $entries,
			'enabled_services' => $enabled_services,
		);
	}

	/**
	 * Strip domains belonging exclusively to disabled declared services from a CSP domain list.
	 *
	 * @param array<int, string>               $domains       Candidate CSP tokens.
	 * @param array<int, array<string, mixed>> $manifest_view Current manifest view rows.
	 * @return array<int, string>
	 */
	public static function filter_csp( array $domains, array $manifest_view ): array {
		$active_hosts   = array();
		$disabled_hosts = array();

		foreach ( $manifest_view as $item ) {
			$item_domains = isset( $item['domains'] ) && is_array( $item['domains'] ) ? $item['domains'] : array();
			foreach ( $item_domains as $d ) {
				$h = self::normalize_host( (string) $d );
				if ( '' !== $h ) {
					if ( ! empty( $item['enabled'] ) ) {
						$active_hosts[ $h ] = true;
					} else {
						$disabled_hosts[ $h ] = true;
					}
				}
			}
		}

		$kept = array();
		foreach ( $domains as $token ) {
			if ( ! is_string( $token ) ) {
				continue;
			}
			$clean = ltrim( self::normalize_host( str_replace( '*.', '', $token ) ), '.' );
			if ( '' !== $clean && isset( $disabled_hosts[ $clean ] ) && ! isset( $active_hosts[ $clean ] ) ) {
				continue;
			}
			$kept[] = $token;
		}
		return $kept;
	}

	/**
	 * Check whether global offline mode constant or environment variable is active.
	 *
	 * @param string $env_prefix Optional single-product prefix (e.g. 'WORDYEAH').
	 * @return bool
	 */
	public static function is_offline_flag_set( string $env_prefix = '' ): bool {
		$names = array( 'WENPAI_OFFLINE_MODE' );
		$pref  = strtoupper( trim( $env_prefix, '_ ' ) );
		if ( '' !== $pref ) {
			$names[] = $pref . '_OFFLINE_MODE';
		}

		foreach ( $names as $name ) {
			if ( defined( $name ) && self::is_truthy( constant( $name ) ) ) {
				return true;
			}
			$env = getenv( $name );
			if ( false !== $env && self::is_truthy( $env ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parse `WENPAI_DISABLE_SERVICES` (and optional prefixed alias) constant/env into a lookup map.
	 *
	 * @param string $env_prefix Optional uppercase prefix (e.g. 'WORDYEAH').
	 * @return array<string, bool>
	 */
	public static function read_disabled_map( string $env_prefix = '' ): array {
		$names = array( 'WENPAI_DISABLE_SERVICES' );
		if ( '' !== $env_prefix ) {
			$names[] = $env_prefix . '_DISABLE_SERVICES';
		}

		$map = array();
		foreach ( $names as $name ) {
			$sources = array();
			if ( defined( $name ) ) {
				$sources[] = constant( $name );
			}
			$env = getenv( $name );
			if ( false !== $env ) {
				$sources[] = $env;
			}
			foreach ( $sources as $raw ) {
				$items = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
				foreach ( $items as $item ) {
					$clean = strtolower( trim( (string) $item ) );
					if ( '' !== $clean ) {
						$map[ $clean ] = true;
					}
				}
			}
		}
		return $map;
	}

	/**
	 * Extract clean lowercase hostname from a domain or URL string.
	 *
	 * @param string $raw Domain or URL.
	 * @return string
	 */
	public static function normalize_host( string $raw ): string {
		$trimmed = strtolower( trim( $raw ) );
		if ( '' === $trimmed ) {
			return '';
		}
		if ( false !== strpos( $trimmed, '://' ) ) {
			$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $trimmed ) : parse_url( $trimmed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline CLI fallback.
			$host  = is_array( $parts ) && isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		} else {
			$slash = strpos( $trimmed, '/' );
			$host  = false !== $slash ? (string) substr( $trimmed, 0, $slash ) : $trimmed;
			$colon = strpos( $host, ':' );
			if ( false !== $colon ) {
				$host = (string) substr( $host, 0, $colon );
			}
		}
		$host = trim( $host, '.[] ' );
		return ( '' !== $host && 1 === preg_match( '/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $host ) ) ? $host : '';
	}

	/**
	 * Evaluate boolean/env truthiness.
	 *
	 * @param mixed $val Raw constant or env value.
	 * @return bool
	 */
	private static function is_truthy( $val ): bool {
		if ( is_bool( $val ) ) {
			return $val;
		}
		if ( is_int( $val ) ) {
			return 0 !== $val;
		}
		return is_string( $val ) && in_array( strtolower( trim( $val ) ), array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Format a single row for EcoServiceGuard::get_manifest_view().
	 *
	 * @param array<string, mixed>                                    $def      Catalog definition.
	 * @param array{enabled: bool, locked: bool, lock_reason: string} $resolved Resolved state.
	 * @param bool                                                    $is_ent   Enterprise flag.
	 * @return array<string, mixed>
	 */
	public static function format_manifest_row( array $def, array $resolved, bool $is_ent ): array {
		$sid    = (string) $def['id'];
		$mode   = (string) $def['mode'];
		$can_ep = ( EcoServiceGuard::TIER_2_CLOUD_BYO === $mode )
			|| ( $is_ent && 'wenpai_license' !== $sid && in_array( $mode, array( EcoServiceGuard::TIER_2_CLOUD_MOAT, EcoServiceGuard::TIER_0_REQUIRED ), true ) );

		return array(
			'id'                  => $sid,
			'label'               => (string) $def['label'],
			'tier'                => (int) $def['tier'],
			'mode'                => $mode,
			'domains'             => $def['domains'],
			'data_boundary'       => (string) $def['data_boundary'],
			'disable_impact'      => (string) $def['disable_impact'],
			'enabled'             => $resolved['enabled'],
			'locked'              => $resolved['locked'],
			'lock_reason'         => $resolved['lock_reason'],
			'can_custom_endpoint' => $can_ep,
		);
	}
}
