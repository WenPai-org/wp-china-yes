<?php
/**
 * WP-CLI command entrypoint for WPCY Demo-Data Fixture Pack (DEMO-STD-2026-21).
 *
 * Usage:
 *   wp wp-china-yes demo seed [--state=empty|demo|error|multisite] [--allow-prod]
 *   wp wp-china-yes demo reset [--allow-prod]
 *   wp wp-china-yes demo status [--format=table|json|yaml]
 *
 * Also aliased under `wp wpcy demo <seed|reset|status>`.
 *
 * @package WenPai\ChinaYes\Demo
 * @since   3.9.3
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Demo;


if ( ! defined( ABSPATH ) ) {
	exit;
}

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Manages deterministic zero-PII demo states via WP-CLI.
 */
final class DemoCliCommand {

	/**
	 * Seed a deterministic WPCY demo fixture state.
	 *
	 * ## OPTIONS
	 *
	 * [--state=<state>]
	 * : Fixture state to apply (empty, demo, error, multisite).
	 * ---
	 * default: demo
	 * options:
	 *   - empty
	 *   - demo
	 *   - error
	 *   - multisite
	 * ---
	 *
	 * [--allow-prod]
	 * : Explicitly allow running when wp_get_environment_type() returns production.
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Named options.
	 * @return void
	 */
	public function seed( array $args, array $assoc_args ): void {
		unset( $args );
		$state      = isset( $assoc_args['state'] ) ? (string) $assoc_args['state'] : 'demo';
		$allow_prod = ! empty( $assoc_args['allow-prod'] );
		$result     = DemoFixtures::seed( $state, $allow_prod );

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			if ( class_exists( '\WP_CLI' ) ) {
				\WP_CLI::error( $result->get_error_message() );
			}
			return;
		}

		if ( class_exists( '\WP_CLI' ) ) {
			\WP_CLI::success(
				sprintf(
					'WPCY demo fixture seeded (state=%s, backup=%s).',
					(string) $result['state'],
					! empty( $result['has_backup'] ) ? 'saved' : 'none'
				)
			);
		}
	}

	/**
	 * Restore exact pre-demo options and remove all _wpcy_demo_* keys.
	 *
	 * ## OPTIONS
	 *
	 * [--allow-prod]
	 * : Explicitly allow running when wp_get_environment_type() returns production.
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Named options.
	 * @return void
	 */
	public function reset( array $args, array $assoc_args ): void {
		unset( $args );
		$allow_prod = ! empty( $assoc_args['allow-prod'] );
		$result     = DemoFixtures::reset( $allow_prod );

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $result ) ) {
			if ( class_exists( '\WP_CLI' ) ) {
				\WP_CLI::error( $result->get_error_message() );
			}
			return;
		}

		if ( class_exists( '\WP_CLI' ) ) {
			\WP_CLI::success( 'WPCY demo fixtures reset and original options restored.' );
		}
	}

	/**
	 * Display current WPCY demo fixture status.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Output format (table, json, yaml).
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * @param array<int, string>   $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Named options.
	 * @return void
	 */
	public function status( array $args, array $assoc_args ): void {
		unset( $args );
		$status = DemoFixtures::status();
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'table';

		if ( 'json' !== $format && function_exists( '\WP_CLI\Utils\format_items' ) ) {
			$rows = array(
				array(
					'active'            => $status['active'] ? 'yes' : 'no',
					'state'             => $status['state'],
					'has_backup'        => $status['has_backup'] ? 'yes' : 'no',
					'environment'       => $status['environment'],
					'is_multisite'      => $status['is_multisite'] ? 'yes' : 'no',
					'seeded_at'         => $status['seeded_at'],
					'demo_option_count' => (string) $status['demo_option_count'],
				),
			);
			\WP_CLI\Utils\format_items( $format, $rows, array( 'active', 'state', 'has_backup', 'environment', 'is_multisite', 'seeded_at', 'demo_option_count' ) );
			return;
		}

		if ( class_exists( '\WP_CLI' ) ) {
			\WP_CLI::line( (string) wp_json_encode( $status ) );
		}
	}
}
