<?php
/**
 * Standard Demo-Data Fixture Pack for WPCY (DEMO-STD-2026-21).
 *
 * Provides deterministic, zero-PII empty/demo/error/multisite states for UX QA,
 * tutorials, storefront shots, and agent verification with exact snapshot rollback.
 *
 * @package WenPai\ChinaYes\Demo
 * @since   3.9.3
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Demo;


if ( ! defined( ABSPATH ) ) {
	exit;
}

use WenPai\ChinaYes\Config\MultisiteStore;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Core\SuiteTelemetry;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Stats\Counters;
use WenPai\ChinaYes\Stats\Events;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Manages idempotent demo seeding, snapshot backup, exact reset, and read-only status.
 */
final class DemoFixtures {

	/**
	 * Pre-demo backup option key.
	 */
	public const BACKUP_OPTION = '_wpcy_demo_backup';

	/**
	 * Active demo state option key.
	 */
	public const STATE_OPTION = '_wpcy_demo_state';

	/**
	 * Synthetic demo summary option key.
	 */
	public const STATS_OPTION = '_wpcy_demo_stats';

	/**
	 * Allowed demo fixture states.
	 */
	public const ALLOWED_STATES = array( 'empty', 'demo', 'error', 'multisite' );

	/**
	 * Sentinel for options absent before seeding.
	 */
	public const MISSING_MARKER = '__wpcy_demo_missing__';

	/**
	 * Check whether environment guard permits mutating demo state.
	 *
	 * @param bool $allow_prod Explicit override for production environment.
	 * @return true|\WP_Error
	 */
	public static function check_environment_guard( bool $allow_prod = false ) {
		$env = function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'local';
		if ( 'production' === $env && ! $allow_prod ) {
			return new \WP_Error(
				'wpcy_demo_prod_blocked',
				__( '当前站点环境为 production，禁止直接写入演示数据；如确需执行，请显式传入 --allow-prod。', 'wp-china-yes' )
			);
		}
		return true;
	}

	/**
	 * Seed deterministic zero-PII demo fixtures for a target state (idempotent backup).
	 *
	 * @param string $state      Target state: empty|demo|error|multisite.
	 * @param bool   $allow_prod Allow execution when wp_get_environment_type() === 'production'.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function seed( string $state = 'demo', bool $allow_prod = false ) {
		$guard = self::check_environment_guard( $allow_prod );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
			return $guard;
		}
		$clean_state = strtolower( trim( $state ) );
		if ( ! in_array( $clean_state, self::ALLOWED_STATES, true ) ) {
			return new \WP_Error( 'wpcy_demo_invalid_state', sprintf( /* translators: %s: allowed demo states */ __( '无效的演示状态，支持：%s', 'wp-china-yes' ), implode( ', ', self::ALLOWED_STATES ) ) );
		}

		self::ensure_backup_snapshot( 'multisite' === $clean_state );

		$fixture = DemoCatalog::fixture_for_state( $clean_state );
		update_option( Schema::SETTINGS, $fixture['settings'], true );
		update_option( Counters::OPTION, $fixture['stats'], false );
		update_option( Events::OPTION, $fixture['events'], false );
		update_option( SuiteTelemetry::OPT_IN_OPTION, 0, false );
		update_option( 'wpcy_onboarding_redirected', '1', false );

		if ( array() === $fixture['diagnostics'] ) {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( Checker::STORE_KEY );
			}
		} elseif ( function_exists( 'set_transient' ) ) {
			set_transient( Checker::STORE_KEY, $fixture['diagnostics'], 3600 );
		}

		if ( 'multisite' === $clean_state ) {
			self::apply_multisite_fixture( $fixture );
		}

		update_option(
			self::STATE_OPTION,
			array(
				'state'     => $clean_state,
				'seeded_at' => gmdate( 'c' ),
			),
			false
		);
		update_option( self::STATS_OPTION, $fixture['summary'], false );
		return self::status();
	}

	/**
	 * Restore exact pre-demo options and delete all _wpcy_demo_* keys with zero residue.
	 *
	 * @param bool $allow_prod Allow execution when wp_get_environment_type() === 'production'.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function reset( bool $allow_prod = false ) {
		$guard = self::check_environment_guard( $allow_prod );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $guard ) ) {
			return $guard;
		}

		$backup = get_option( self::BACKUP_OPTION, self::MISSING_MARKER );
		if ( is_array( $backup ) ) {
			if ( isset( $backup['site'] ) && is_array( $backup['site'] ) ) {
				self::restore_option_map( $backup['site'], false );
			}
			if ( array_key_exists( 'diagnostics', $backup ) ) {
				if ( self::MISSING_MARKER === $backup['diagnostics'] ) {
					if ( function_exists( 'delete_transient' ) ) {
						delete_transient( Checker::STORE_KEY );
					}
				} elseif ( function_exists( 'set_transient' ) ) {
					set_transient( Checker::STORE_KEY, $backup['diagnostics'], 3600 );
				}
			}
			if ( isset( $backup['network'] ) && is_array( $backup['network'] ) && function_exists( 'update_site_option' ) ) {
				self::restore_option_map( $backup['network'], true );
			}
			if ( isset( $backup['blog_2'] ) && is_array( $backup['blog_2'] ) && self::has_blog( 2 ) ) {
				switch_to_blog( 2 );
				try {
					self::restore_option_map( $backup['blog_2'], false );
				} finally {
					restore_current_blog();
				}
			}
		}

		$demo_keys = array( self::BACKUP_OPTION, self::STATE_OPTION, self::STATS_OPTION );
		array_map( 'delete_option', $demo_keys );
		if ( self::has_blog( 2 ) ) {
			switch_to_blog( 2 );
			try {
				array_map( 'delete_option', $demo_keys );
			} finally {
				restore_current_blog();
			}
		}

		MultisiteStore::reset_for_tests();
		return self::status();
	}

	/**
	 * Return read-only status of the demo fixture pack.
	 *
	 * @return array{active: bool, state: string, has_backup: bool, environment: string, is_multisite: bool, seeded_at: string, demo_option_count: int}
	 */
	public static function status(): array {
		$state_raw = get_option( self::STATE_OPTION, self::MISSING_MARKER );
		$backup    = get_option( self::BACKUP_OPTION, self::MISSING_MARKER );
		$stats     = get_option( self::STATS_OPTION, self::MISSING_MARKER );
		$count     = 0;
		foreach ( array( $backup, $state_raw, $stats ) as $val ) {
			if ( self::MISSING_MARKER !== $val ) {
				++$count;
			}
		}
		$active = is_array( $state_raw ) && ! empty( $state_raw['state'] );
		return array(
			'active'            => $active,
			'state'             => $active ? (string) $state_raw['state'] : 'none',
			'has_backup'        => self::MISSING_MARKER !== $backup,
			'environment'       => function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'local',
			'is_multisite'      => function_exists( 'is_multisite' ) && is_multisite(),
			'seeded_at'         => $active && isset( $state_raw['seeded_at'] ) ? (string) $state_raw['seeded_at'] : '',
			'demo_option_count' => $count,
		);
	}

	/**
	 * Capture pre-demo options idempotently (never overwrites an existing backup snapshot).
	 *
	 * @param bool $include_multisite Whether to snapshot network options and blog 2.
	 * @return void
	 */
	private static function ensure_backup_snapshot( bool $include_multisite ): void {
		if ( self::MISSING_MARKER !== get_option( self::BACKUP_OPTION, self::MISSING_MARKER ) ) {
			return;
		}
		$site_keys = array( Schema::SETTINGS, Schema::SITE_OVERRIDES, Counters::OPTION, Events::OPTION, SuiteTelemetry::OPT_IN_OPTION, MultisiteStore::STORE_OPTION, 'wpcy_onboarding_redirected' );
		$site_snap = array();
		foreach ( $site_keys as $key ) {
			$site_snap[ $key ] = get_option( $key, self::MISSING_MARKER );
		}
		$diag_val = function_exists( 'get_transient' ) ? get_transient( Checker::STORE_KEY ) : false;
		$backup   = array(
			'captured_at' => gmdate( 'c' ),
			'site'        => $site_snap,
			'diagnostics' => false === $diag_val ? self::MISSING_MARKER : $diag_val,
		);
		$is_ms    = function_exists( 'is_multisite' ) && is_multisite();
		if ( ( $include_multisite || $is_ms ) && function_exists( 'get_site_option' ) ) {
			$net_snap = array();
			foreach ( array( Schema::NETWORK_SETTINGS, MultisiteStore::STORE_OPTION, 'wenpai_core_hide_subsite_menu_wp-china-yes' ) as $nkey ) {
				$net_snap[ $nkey ] = get_site_option( $nkey, self::MISSING_MARKER );
			}
			$backup['network'] = $net_snap;
		}
		if ( $include_multisite && self::has_blog( 2 ) ) {
			switch_to_blog( 2 );
			try {
				$b2_snap = array();
				foreach ( array( Schema::SITE_OVERRIDES, MultisiteStore::STORE_OPTION, Counters::OPTION, Events::OPTION ) as $bkey ) {
					$b2_snap[ $bkey ] = get_option( $bkey, self::MISSING_MARKER );
				}
				$backup['blog_2'] = $b2_snap;
			} finally {
				restore_current_blog();
			}
		}
		update_option( self::BACKUP_OPTION, $backup, false );
	}

	/**
	 * Apply multisite network settings, locked keys, and optional blog 2 override.
	 *
	 * @param array<string, mixed> $fixture Multisite fixture bundle.
	 * @return void
	 */
	private static function apply_multisite_fixture( array $fixture ): void {
		if ( function_exists( 'update_site_option' ) && isset( $fixture['network_settings'] ) && is_array( $fixture['network_settings'] ) ) {
			update_site_option( Schema::NETWORK_SETTINGS, $fixture['network_settings'] );
			MultisiteStore::sync_from_network_document( $fixture['network_settings'] );
		}
		if ( isset( $fixture['locked_keys'] ) && is_array( $fixture['locked_keys'] ) && function_exists( 'update_site_option' ) ) {
			$store                  = MultisiteStore::store();
			$raw                    = null !== $store ? $store->read_raw( true ) : array();
			$raw['_network_locked'] = array_values( array_map( 'strval', $fixture['locked_keys'] ) );
			update_site_option( MultisiteStore::STORE_OPTION, $raw );
		}
		if ( function_exists( 'update_site_option' ) ) {
			update_site_option( 'wenpai_core_hide_subsite_menu_wp-china-yes', ! empty( $fixture['hide_menu'] ) );
		}
		if ( isset( $fixture['blog_2_overrides'] ) && is_array( $fixture['blog_2_overrides'] ) && self::has_blog( 2 ) ) {
			switch_to_blog( 2 );
			try {
				update_option( Schema::SITE_OVERRIDES, $fixture['blog_2_overrides'], true );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Restore a backed-up key => value map, deleting keys that held MISSING_MARKER.
	 *
	 * @param array<string, mixed> $map        Backed-up key => value map.
	 * @param bool                 $is_network True to restore network site_options.
	 * @return void
	 */
	private static function restore_option_map( array $map, bool $is_network ): void {
		foreach ( $map as $key => $val ) {
			$name = (string) $key;
			if ( self::MISSING_MARKER === $val ) {
				if ( $is_network ) {
					if ( function_exists( 'delete_site_option' ) ) {
						delete_site_option( $name );
					}
				} else {
					delete_option( $name );
				}
			} elseif ( $is_network ) {
				if ( function_exists( 'update_site_option' ) ) {
					update_site_option( $name, $val );
				}
			} else {
				update_option( $name, $val, in_array( $name, array( Schema::SETTINGS, Schema::SITE_OVERRIDES ), true ) );
			}
		}
	}

	/**
	 * Whether a multisite subsite blog ID exists and switching API is loaded.
	 *
	 * @param int $blog_id Target blog ID.
	 * @return bool
	 */
	private static function has_blog( int $blog_id ): bool {
		return function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' ) && function_exists( 'get_site' ) && null !== get_site( $blog_id );
	}
}
