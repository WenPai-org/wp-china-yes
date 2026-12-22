<?php
/**
 * Declarative one-call registrar for standard WenPai L0 ecosystem contracts.
 *
 * @package WenPai\PluginCore\Ecosystem
 */

namespace WenPai\PluginCore\Ecosystem;

use WenPai\PluginCore\Security\LogScrubber;
use WenPai\PluginCore\Storage\MultisiteOptionStore;
use WenPai\PluginCore\Telemetry\UsageBeacon;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Declarative L0 ecosystem contract registrar (display, diagnostics, service status, UsageBeacon).
 */
final class SuiteRegistrar {

	private const VALID_STATUSES = array( 'ok', 'warn', 'error', 'inactive' );
	private const WENPAI_DOMAINS = '/(?:^|\.)(?:wpcy\.com|wenpai\.org|wenpai\.net|wenpai\.cn)$/';

	/**
	 * Registered plugin specs and UsageBeacon instances.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $reg = array();

	/**
	 * Register L0 ecosystem filters and optional zero-PII UsageBeacon idempotently.
	 *
	 * @param array<string, mixed> $spec Declarative plugin spec.
	 * @return void
	 */
	public static function register( array $spec ): void {
		$slug = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( isset( $spec['slug'] ) ? (string) $spec['slug'] : '' ) ) );
		if ( '' === $slug || isset( self::$reg['specs'][ $slug ] ) ) {
			return;
		}
		$name                        = self::pick( $spec, 'name', self::pick( $spec, 'brand', $slug ) );
		self::$reg['specs'][ $slug ] = array(
			'slug'              => $slug,
			'name'              => $name,
			'plugin_name'       => self::pick( $spec, 'plugin_name', $name ),
			'version'           => self::pick( $spec, 'version', '' ),
			'homepage_url'      => self::pick( $spec, 'homepage_url', '' ),
			'docs_url'          => self::pick( $spec, 'docs_url', '' ),
			'support_url'       => self::pick( $spec, 'support_url', self::pick( $spec, 'feedback_url', '' ) ),
			'whitelabel'        => ! empty( $spec['whitelabel'] ),
			'hide_links'        => ! empty( $spec['hide_links'] ),
			'diagnostics'       => isset( $spec['diagnostics'] ) ? $spec['diagnostics'] : null,
			'status'            => isset( $spec['status'] ) ? $spec['status'] : null,
			'multisite_profile' => self::pick( $spec, 'multisite_profile', '' ),
			'store'             => isset( $spec['store'] ) && $spec['store'] instanceof MultisiteOptionStore ? $spec['store'] : null,
		);
		if ( function_exists( 'add_filter' ) ) {
			$disp = static function ( $display, $target = '' ) use ( $slug ) {
				$t = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( (string) $target ) ) );
				return ( $t === $slug && isset( self::$reg['specs'][ $slug ] ) ) ? self::merge_display( is_array( $display ) ? $display : array(), self::$reg['specs'][ $slug ] ) : $display;
			};
			$diag = static function ( $entries ) use ( $slug ) {
				return self::filter_diagnostics( is_array( $entries ) ? $entries : array(), $slug );
			};
			$stat = static function ( $statuses, $settings = array() ) use ( $slug ) {
				return self::filter_service_status( is_array( $statuses ) ? $statuses : array(), $slug, $settings );
			};
			add_filter( 'wenpai_plugin_display', $disp, 5, 2 );
			add_filter( 'wenpai_site_diagnostics', $diag, 10, 1 );
			add_filter( 'wenpai_admin_ui_site_diagnostics', $diag, 10, 1 );
			add_filter( 'wpcy_service_status', $stat, 10, 2 );
		}
		if ( ! empty( $spec['telemetry'] ) ) {
			$beacon = new UsageBeacon( $slug, self::$reg['specs'][ $slug ]['version'], is_array( $spec['telemetry'] ) ? $spec['telemetry'] : array() );
			$beacon->register_cron();
			self::$reg['beacons'][ $slug ] = $beacon;
		}
	}

	/**
	 * Resolve effective display metadata and white-label state for a plugin slug.
	 *
	 * @param string               $slug     Plugin slug.
	 * @param array<string, mixed> $defaults Optional fallback defaults.
	 * @return array{name: string, brand: string, plugin_name: string, homepage_url: string, docs_url: string, support_url: string, whitelabel: bool, hide_links: bool}
	 */
	public static function display_meta( string $slug, array $defaults = array() ): array {
		$clean = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $slug ) ) );
		$spec  = isset( self::$reg['specs'][ $clean ] ) ? self::$reg['specs'][ $clean ] : array();
		$base  = array(
			'name'         => self::pick( $defaults, 'name', self::pick( $defaults, 'brand', self::pick( $spec, 'name', $clean ) ) ),
			'brand'        => self::pick( $defaults, 'brand', self::pick( $defaults, 'name', self::pick( $spec, 'name', $clean ) ) ),
			'plugin_name'  => self::pick( $defaults, 'plugin_name', self::pick( $spec, 'plugin_name', $clean ) ),
			'homepage_url' => self::pick( $defaults, 'homepage_url', self::pick( $spec, 'homepage_url', '' ) ),
			'docs_url'     => self::pick( $defaults, 'docs_url', self::pick( $spec, 'docs_url', '' ) ),
			'support_url'  => self::pick( $defaults, 'support_url', self::pick( $defaults, 'feedback_url', self::pick( $spec, 'support_url', '' ) ) ),
			'whitelabel'   => ! empty( $defaults['whitelabel'] ) || ! empty( $spec['whitelabel'] ),
			'hide_links'   => ! empty( $defaults['hide_links'] ) || ! empty( $spec['hide_links'] ),
		);
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide display contract.
		$res      = function_exists( 'apply_filters' ) ? apply_filters( 'wenpai_plugin_display', $base, $clean ) : $base;
		$filtered = is_array( $res ) ? self::merge_display( $res, $base ) : $base;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide white-label contract.
		$wl   = function_exists( 'apply_filters' ) ? apply_filters( 'wenpai_admin_ui_whitelabel_config', array(), $clean ) : array();
		$is_w = ! empty( $filtered['whitelabel'] ) || ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) ) || ( is_array( $wl ) && ( ! empty( $wl['active'] ) || ! empty( $wl['enabled'] ) ) );
		$hide = $is_w || ! empty( $filtered['hide_links'] ) || ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) ) || ( is_array( $wl ) && ! empty( $wl['hide_links'] ) );
		$name = self::pick( $filtered, 'name', self::pick( $filtered, 'brand', $base['name'] ) );
		$out  = array(
			'name'         => $name,
			'brand'        => self::pick( $filtered, 'brand', $name ),
			'plugin_name'  => self::pick( $filtered, 'plugin_name', $base['plugin_name'] ),
			'homepage_url' => self::pick( $filtered, 'homepage_url', '' ),
			'docs_url'     => self::pick( $filtered, 'docs_url', '' ),
			'support_url'  => self::pick( $filtered, 'support_url', self::pick( $filtered, 'feedback_url', '' ) ),
			'whitelabel'   => $is_w,
			'hide_links'   => $hide,
		);
		if ( $hide ) {
			foreach ( array( 'homepage_url', 'docs_url', 'support_url' ) as $k ) {
				$host = '' !== $out[ $k ] ? strtolower( (string) ( function_exists( 'wp_parse_url' ) ? wp_parse_url( $out[ $k ], PHP_URL_HOST ) : parse_url( $out[ $k ], PHP_URL_HOST ) ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
				if ( '' !== $out[ $k ] && ( $out[ $k ] === $base[ $k ] || ( '' !== $host && 1 === preg_match( self::WENPAI_DOMAINS, $host ) ) ) ) {
					$out[ $k ] = '';
				}
			}
		}
		return $out;
	}

	/**
	 * Return registered UsageBeacon for a slug, if enabled in spec.
	 *
	 * @param string $slug Plugin slug.
	 * @return UsageBeacon|null
	 */
	public static function beacon( string $slug ): ?UsageBeacon {
		$clean = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $slug ) ) );
		return isset( self::$reg['beacons'][ $clean ] ) && self::$reg['beacons'][ $clean ] instanceof UsageBeacon ? self::$reg['beacons'][ $clean ] : null;
	}

	/**
	 * Reset in-memory registry for isolated unit tests.
	 *
	 * @return void
	 */
	public static function reset_for_tests(): void {
		self::$reg = array();
	}

	/**
	 * Merge defaults while respecting existing upstream white-label overrides.
	 *
	 * @param array<string, mixed> $upstream Existing display values.
	 * @param array<string, mixed> $defaults Plugin defaults.
	 * @return array<string, mixed>
	 */
	private static function merge_display( array $upstream, array $defaults ): array {
		$out = $upstream;
		foreach ( array( 'name', 'brand', 'plugin_name', 'homepage_url', 'docs_url', 'support_url' ) as $k ) {
			if ( ! ( isset( $upstream[ $k ] ) && is_string( $upstream[ $k ] ) && '' !== trim( $upstream[ $k ] ) ) && isset( $defaults[ $k ] ) ) {
				$out[ $k ] = $defaults[ $k ];
			}
		}
		$out['whitelabel'] = ! empty( $upstream['whitelabel'] ) || ! empty( $defaults['whitelabel'] );
		$out['hide_links'] = ! empty( $upstream['hide_links'] ) || ! empty( $defaults['hide_links'] ) || $out['whitelabel'];
		return $out;
	}

	/**
	 * Build scrubbed diagnostic entry for site diagnostics filters.
	 *
	 * @param array<string|int, mixed> $entries Existing diagnostic entries.
	 * @param string                   $slug    Plugin slug.
	 * @return array<string|int, mixed>
	 */
	private static function filter_diagnostics( array $entries, string $slug ): array {
		if ( ! isset( self::$reg['specs'][ $slug ] ) ) {
			return $entries;
		}
		$spec  = self::$reg['specs'][ $slug ];
		$disp  = self::display_meta( $slug );
		$scrub = new LogScrubber();
		$raw   = is_callable( $spec['diagnostics'] ) ? call_user_func( $spec['diagnostics'] ) : ( is_array( $spec['diagnostics'] ) ? $spec['diagnostics'] : array() );
		$diag  = is_string( $raw ) ? array( 'summary' => $raw ) : ( is_array( $raw ) ? $raw : array() );
		$store = $spec['store'] instanceof MultisiteOptionStore ? $spec['store'] : null;
		$h_raw = strtolower( trim( isset( $diag['health'] ) ? (string) $diag['health'] : ( isset( $diag['status'] ) ? (string) $diag['status'] : 'ok' ) ) );
		$entry = array(
			'slug'        => $slug,
			'label'       => $disp['name'],
			'plugin_name' => $disp['plugin_name'],
			'version'     => self::pick( $diag, 'version', $spec['version'] ),
			'health'      => in_array( $h_raw, self::VALID_STATUSES, true ) ? $h_raw : 'inactive',
			'multisite'   => array(
				'enabled' => function_exists( 'is_multisite' ) && is_multisite(),
				'profile' => $spec['multisite_profile'],
				'mode'    => null !== $store ? $store->get_mode() : '',
			),
			'summary'     => $scrub->scrub( self::pick( $diag, 'summary', '' ) ),
		);
		if ( isset( $diag['details'] ) && is_array( $diag['details'] ) ) {
			$walk             = static function ( array $a ) use ( $scrub, &$walk ): array {
				return array_map(
					static function ( $v ) use ( $scrub, &$walk ) {
						return is_string( $v ) ? $scrub->scrub( $v ) : ( is_array( $v ) ? $walk( $v ) : $v );
					},
					$a
				);
			};
			$entry['details'] = $walk( $diag['details'] );
		}
		$entries[ $slug ] = $entry;
		return $entries;
	}

	/**
	 * Build white-label-aware service status entry for wpcy_service_status.
	 *
	 * @param array<string, mixed> $statuses Existing service statuses.
	 * @param string               $slug     Plugin slug.
	 * @param mixed                $settings Optional WPCY settings snapshot.
	 * @return array<string, mixed>
	 */
	private static function filter_service_status( array $statuses, string $slug, $settings ): array {
		if ( ! isset( self::$reg['specs'][ $slug ] ) ) {
			return $statuses;
		}
		$spec              = self::$reg['specs'][ $slug ];
		$disp              = self::display_meta( $slug );
		$scrub             = new LogScrubber();
		$raw               = is_callable( $spec['status'] ) ? call_user_func( $spec['status'], $settings ) : ( is_array( $spec['status'] ) ? $spec['status'] : array() );
		$row               = is_array( $raw ) ? $raw : array();
		$s_raw             = strtolower( trim( isset( $row['status'] ) ? (string) $row['status'] : ( isset( $row['state'] ) ? (string) $row['state'] : 'inactive' ) ) );
		$status            = in_array( $s_raw, self::VALID_STATUSES, true ) ? $s_raw : 'inactive';
		$url               = self::pick( $row, 'action_url', '' );
		$host              = '' !== $url ? strtolower( (string) ( function_exists( 'wp_parse_url' ) ? wp_parse_url( $url, PHP_URL_HOST ) : parse_url( $url, PHP_URL_HOST ) ) ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$statuses[ $slug ] = array(
			'status'       => $status,
			'state'        => $status,
			'summary'      => $scrub->scrub( self::pick( $row, 'summary', '' ) ),
			'action_label' => self::pick( $row, 'action_label', '' ),
			'action_url'   => ( $disp['hide_links'] && '' !== $host && 1 === preg_match( self::WENPAI_DOMAINS, $host ) ) ? '' : $url,
		);
		return $statuses;
	}

	/**
	 * Read trimmed non-empty string value from array or return fallback.
	 *
	 * @param array<string, mixed> $arr      Source array.
	 * @param string               $key      Key name.
	 * @param string               $fallback Fallback string.
	 * @return string
	 */
	private static function pick( array $arr, string $key, string $fallback ): string {
		return isset( $arr[ $key ] ) && is_string( $arr[ $key ] ) && '' !== trim( $arr[ $key ] ) ? trim( $arr[ $key ] ) : $fallback;
	}
}
