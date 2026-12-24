<?php
/**
 * Zero-network multi-site & cluster fleet detector using local DB signals and cached server hints.
 *
 * Strictly zero outbound HTTP and zero PII:
 * - Detects WordPress Multisite installations missing WPMultisite Dashboard (`WPMUD_VERSION`).
 * - Counts distinct WordPress `*_options` table prefixes inside the same database (7-day transient,
 *   safe fallback to 1 on SQLite, missing `$wpdb`, or query failure with zero PHP warnings).
 * - Merges cached server-side aggregation counters from `wpcy_install_record`.
 *
 * @package WenPai\ChinaYes\Diagnostics
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

use WenPai\ChinaYes\Admin\Announcements\AnnouncementsModule;
use WenPai\ChinaYes\Core\InstallRegistration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves multi-site / cluster ownership tier for dynamic Overview guidance.
 */
final class FleetDetector {

	/**
	 * Transient caching same-database WordPress `*_options` table count for 7 days.
	 *
	 * @var string
	 */
	public const DB_COUNT_TRANSIENT = 'wpcy_fleet_db_wp_count';

	/**
	 * Cache lifetime in seconds (7 days).
	 *
	 * @var int
	 */
	public const DB_COUNT_TTL = 604800;

	/**
	 * Option storing user dismissal of the Overview fleet promo card (autoload=false).
	 *
	 * @var string
	 */
	public const DISMISS_OPTION = 'wpcy_dismiss_fleet_promo';

	/**
	 * Optional announcement dismiss id fallback.
	 *
	 * @var string
	 */
	public const DISMISS_ANNOUNCEMENT_ID = 'promo.fleet';

	/**
	 * Allowed recommendation tier values.
	 *
	 * @var list<string>
	 */
	private const ALLOWED_TIERS = array( '', 'multisite_dashboard', 'multisite', 'cluster' );

	/**
	 * Detect fleet scale and recommendation tier without any network I/O.
	 *
	 * @return array{
	 *     is_multisite: bool,
	 *     has_multisite_dashboard: bool,
	 *     db_wp_count: int,
	 *     server_site_count: int,
	 *     effective_site_count: int,
	 *     recommend_tier: string
	 * }
	 */
	public static function detect(): array {
		$is_multisite = function_exists( 'is_multisite' ) && is_multisite();
		$has_wpmud    = defined( 'WPMUD_VERSION' ) || ConflictDetector::is_companion_active( 'wp-multisite-dashboard' );
		$db_wp_count  = self::count_same_db_wp_installs();

		$record             = function_exists( 'get_option' ) ? get_option( InstallRegistration::RECORD_OPTION, array() ) : array();
		$record             = is_array( $record ) ? $record : array();
		$server_owner_count = isset( $record['owner_site_count'] ) && is_numeric( $record['owner_site_count'] )
			? max( 0, (int) $record['owner_site_count'] )
			: 0;
		$server_root_count  = isset( $record['same_root_domain_count'] ) && is_numeric( $record['same_root_domain_count'] )
			? max( 0, (int) $record['same_root_domain_count'] )
			: 0;
		$server_tier        = isset( $record['recommend_tier'] ) && is_string( $record['recommend_tier'] )
			? strtolower( trim( $record['recommend_tier'] ) )
			: '';

		$server_site_count    = max( $server_owner_count, $server_root_count );
		$effective_site_count = max( 1, $db_wp_count, $server_owner_count, $server_root_count );

		$recommend_tier = self::resolve_tier( $is_multisite, $has_wpmud, $effective_site_count, $server_tier );

		$snapshot = array(
			'is_multisite'            => $is_multisite,
			'has_multisite_dashboard' => $has_wpmud,
			'db_wp_count'             => $db_wp_count,
			'server_site_count'       => $server_site_count,
			'effective_site_count'    => $effective_site_count,
			'recommend_tier'          => $recommend_tier,
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_fleet_snapshot', $snapshot );
			if ( is_array( $filtered ) ) {
				$snapshot = self::normalize_snapshot( $filtered, $snapshot );
			}
		}

		return $snapshot;
	}

	/**
	 * Whether the current site has dismissed the dynamic fleet promo card.
	 *
	 * @return bool
	 */
	public static function is_promo_dismissed(): bool {
		if ( ! function_exists( 'get_option' ) ) {
			return false;
		}
		if ( (bool) get_option( self::DISMISS_OPTION, false ) ) {
			return true;
		}
		$dismissed = get_option( AnnouncementsModule::DISMISSED_OPTION, array() );
		return is_array( $dismissed ) && in_array( self::DISMISS_ANNOUNCEMENT_ID, $dismissed, true );
	}

	/**
	 * Persist dismissal of the dynamic fleet promo card cleanly (autoload=false).
	 *
	 * @return void
	 */
	public static function dismiss_promo(): void {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::DISMISS_OPTION, 1, false );
		}
	}

	/**
	 * Count WordPress `*_options` tables in the active database, cached for 7 days.
	 *
	 * Gracefully falls back to `1` on SQLite, missing `$wpdb`, or DB errors with zero PHP warnings.
	 *
	 * @return int Count >= 1.
	 */
	public static function count_same_db_wp_installs(): int {
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( self::DB_COUNT_TRANSIENT );
			if ( false !== $cached && is_numeric( $cached ) ) {
				return max( 1, (int) $cached );
			}
		}

		$count = 1;
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && method_exists( $GLOBALS['wpdb'], 'get_col' ) ) {
			$wpdb          = $GLOBALS['wpdb'];
			$is_sqlite     = defined( 'DB_ENGINE' ) && 'sqlite' === strtolower( (string) constant( 'DB_ENGINE' ) );
			$class_name    = strtolower( get_class( $wpdb ) );
			$is_sqlite_cls = false !== strpos( $class_name, 'sqlite' );

			if ( ! $is_sqlite && ! $is_sqlite_cls ) {
				$prev_suppress = null;
				if ( method_exists( $wpdb, 'suppress_errors' ) ) {
					$prev_suppress = $wpdb->suppress_errors( true );
				}
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- read-only table prefix count cached in 7-day transient wpcy_fleet_db_wp_count.
					$tables = $wpdb->get_col( "SHOW TABLES LIKE '%\\_options'" );
					if ( is_array( $tables ) ) {
						$valid = array_filter(
							$tables,
							static function ( $table ): bool {
								return is_string( $table ) && '' !== trim( $table );
							}
						);
						if ( count( $valid ) > 0 ) {
							$count = count( $valid );
						}
					}
				} catch ( \Throwable $e ) {
					$count = 1;
				}
				if ( null !== $prev_suppress && method_exists( $wpdb, 'suppress_errors' ) ) {
					$wpdb->suppress_errors( (bool) $prev_suppress );
				}
			}
		}

		if ( function_exists( 'set_transient' ) ) {
			$ttl = defined( 'DAY_IN_SECONDS' ) ? 7 * (int) DAY_IN_SECONDS : self::DB_COUNT_TTL;
			set_transient( self::DB_COUNT_TRANSIENT, $count, $ttl );
		}

		return $count;
	}

	/**
	 * Resolve recommendation tier from computed signals.
	 *
	 * @param bool   $is_multisite         Whether WordPress Multisite is active.
	 * @param bool   $has_wpmud            Whether WPMultisite Dashboard is active.
	 * @param int    $effective_site_count Effective site count (>= 1).
	 * @param string $server_tier          Optional server-hinted tier.
	 * @return string One of `''`, `'multisite_dashboard'`, `'multisite'`, `'cluster'`.
	 */
	private static function resolve_tier( bool $is_multisite, bool $has_wpmud, int $effective_site_count, string $server_tier ): string {
		if ( $is_multisite ) {
			return $has_wpmud ? '' : 'multisite_dashboard';
		}

		if ( $effective_site_count >= 5 || 'cluster' === $server_tier ) {
			return 'cluster';
		}

		if ( $effective_site_count >= 3 || 'multisite' === $server_tier ) {
			return 'multisite';
		}

		return '';
	}

	/**
	 * Sanitize and normalize a filtered `wpcy_fleet_snapshot` array.
	 *
	 * @param array<string, mixed> $filtered Filtered candidate snapshot.
	 * @param array<string, mixed> $fallback Baseline snapshot.
	 * @return array{
	 *     is_multisite: bool,
	 *     has_multisite_dashboard: bool,
	 *     db_wp_count: int,
	 *     server_site_count: int,
	 *     effective_site_count: int,
	 *     recommend_tier: string
	 * }
	 */
	private static function normalize_snapshot( array $filtered, array $fallback ): array {
		$is_ms   = array_key_exists( 'is_multisite', $filtered ) ? (bool) $filtered['is_multisite'] : ! empty( $fallback['is_multisite'] );
		$has_mud = array_key_exists( 'has_multisite_dashboard', $filtered ) ? (bool) $filtered['has_multisite_dashboard'] : ! empty( $fallback['has_multisite_dashboard'] );
		$db_cnt  = isset( $filtered['db_wp_count'] ) && is_numeric( $filtered['db_wp_count'] ) ? max( 1, (int) $filtered['db_wp_count'] ) : max( 1, (int) ( $fallback['db_wp_count'] ?? 1 ) );
		$srv_cnt = isset( $filtered['server_site_count'] ) && is_numeric( $filtered['server_site_count'] ) ? max( 0, (int) $filtered['server_site_count'] ) : max( 0, (int) ( $fallback['server_site_count'] ?? 0 ) );
		$eff_cnt = isset( $filtered['effective_site_count'] ) && is_numeric( $filtered['effective_site_count'] )
			? max( 1, (int) $filtered['effective_site_count'] )
			: max( 1, $db_cnt, $srv_cnt );

		if ( array_key_exists( 'recommend_tier', $filtered ) && is_string( $filtered['recommend_tier'] ) ) {
			$raw_tier = strtolower( trim( $filtered['recommend_tier'] ) );
			$tier     = in_array( $raw_tier, self::ALLOWED_TIERS, true ) ? $raw_tier : '';
		} else {
			$tier = self::resolve_tier( $is_ms, $has_mud, $eff_cnt, '' );
		}

		return array(
			'is_multisite'            => $is_ms,
			'has_multisite_dashboard' => $has_mud,
			'db_wp_count'             => $db_cnt,
			'server_site_count'       => $srv_cnt,
			'effective_site_count'    => $eff_cnt,
			'recommend_tier'          => $tier,
		);
	}
}
