<?php
/**
 * Register `wp wpcy` commands when WP-CLI is the current SAPI.
 *
 * Loaded from Core\Plugin::boot() on CLI. WPCY_CLI_REGISTERED prevents
 * a second registration. No-op on web.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

if ( ! class_exists( '\WP_CLI' ) ) {
	return;
}

if ( defined( 'WPCY_CLI_REGISTERED' ) ) {
	return;
}

define( 'WPCY_CLI_REGISTERED', true );

$wpcy_config  = new \WenPai\ChinaYes\Config\Repository();
$wpcy_checker = new \WenPai\ChinaYes\Diagnostics\Checker( null, null, null, $wpcy_config );

\WP_CLI::add_command( 'wpcy status', new \WenPai\ChinaYes\Cli\StatusCommand( $wpcy_checker, $wpcy_config ) );
\WP_CLI::add_command( 'wpcy doctor', new \WenPai\ChinaYes\Cli\DoctorCommand( $wpcy_checker, $wpcy_config ) );
\WP_CLI::add_command( 'wpcy config', new \WenPai\ChinaYes\Cli\ConfigCommand( $wpcy_config ) );
\WP_CLI::add_command( 'wpcy migrate', new \WenPai\ChinaYes\Cli\MigrateCommand() );
\WP_CLI::add_command( 'wpcy mode', new \WenPai\ChinaYes\Cli\ModeCommand( $wpcy_config ) );
\WP_CLI::add_command( 'wpcy plan', new \WenPai\ChinaYes\Cli\PlanCommand( $wpcy_config ) );
\WP_CLI::add_command( 'wpcy audit', new \WenPai\ChinaYes\Cli\AuditCommand() );
\WP_CLI::add_command( 'wpcy integrity', new \WenPai\ChinaYes\Cli\IntegrityCommand() );
$wpcy_demo = new \WenPai\ChinaYes\Demo\DemoCliCommand();
\WP_CLI::add_command( 'wp-china-yes demo', $wpcy_demo );
\WP_CLI::add_command( 'wpcy demo', $wpcy_demo );

( new \WenPai\ChinaYes\Diagnostics\SiteHealth( $wpcy_checker ) )->register();
