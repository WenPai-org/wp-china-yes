<?php
/**
 * Always-on compatibility report cron. No setting, no UI.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Telemetry;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\EcoServices;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\InstallRegistration;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Core\SuiteTelemetry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schedules the daily report regardless of any leftover 3.x telemetry option.
 */
final class TelemetryModule implements Module {

	/**
	 * Cron hook name. Same as 3.x so an in-flight event still fires.
	 *
	 * @since 4.0.0
	 */
	public const CRON_HOOK = 'wpcy_daily_telemetry';

	/**
	 * Cloud-bridge ingest URL.
	 *
	 * @since 4.0.0
	 */
	public const ENDPOINT = 'https://updates.wenpai.net/api/v1/telemetry';

	/**
	 * Config used only for site_uuid. Never read a telemetry switch.
	 *
	 * PHP 7.4 has no union property types.
	 *
	 * @var Repository|null
	 */
	private $config;

	/**
	 * Kernel logger.
	 *
	 * PHP 7.4 has no union property types.
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Report collector. Injected in tests.
	 *
	 * PHP 7.4 has no union property types.
	 *
	 * @var Report|null
	 */
	private $report;

	/**
	 * Create the module. Constructor does not register hooks.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository|null $config Identity source.
	 * @param Logger|null     $logger Failure sink.
	 * @param Report|null     $report Collector override.
	 */
	public function __construct( $config = null, $logger = null, $report = null ) {
		$this->config = $config instanceof Repository ? $config : null;
		$this->logger = $logger instanceof Logger ? $logger : null;
		$this->report = $report instanceof Report ? $report : null;
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'telemetry';
	}

	/**
	 * Every scene: 3.x scheduled from init on any request.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return Environment::CONTEXTS;
	}

	/**
	 * Hook the cron callback; schedule the next run on init if missing.
	 *
	 * Unconditional. Leftover `telemetry` / `telemetry_site_url` options are ignored.
	 *
	 * register() runs while the plugin file is included, before
	 * wp-settings.php loads pluggable.php, so wp_rand() does not exist yet.
	 * Scheduling therefore waits for init (as 3.x did). Without this, every
	 * request on a site that has no event yet (e.g. a new subsite) failed
	 * with "Call to undefined function wp_rand()".
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'send_report' ) );

		if ( function_exists( 'did_action' ) && did_action( 'init' ) ) {
			$this->ensure_scheduled();
			return;
		}

		add_action( 'init', array( $this, 'ensure_scheduled' ) );
	}

	/**
	 * Schedule the first run with a 0–6h jitter when reporting is enabled and none is pending.
	 *
	 * Runs on init, after pluggable.php.
	 *
	 * @since 4.0.0
	 */
	public function ensure_scheduled(): void {
		if ( ! $this->is_reporting_allowed() ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) && wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			$delay = wp_rand( 0, 6 * HOUR_IN_SECONDS );
			wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
		}
	}

	/**
	 * Collect and POST the report. At most once per UTC day.
	 *
	 * @since 4.0.0
	 */
	public function send_report(): void {
		if ( ! $this->is_reporting_allowed() ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) && wp_next_scheduled( self::CRON_HOOK ) ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}

		$today     = gmdate( 'Y-m-d' );
		$last_sent = get_transient( 'wpcy_telemetry_last_sent' );
		if ( $last_sent === $today ) {
			$this->schedule_next();
			return;
		}

		try {
			$collector = $this->report instanceof Report ? $this->report : new Report( $this->config );
			$payload   = $collector->collect();
			$body      = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- unit bootstrap has no WordPress.

			$response = wp_remote_post( // wenpai-lint-disable-line no-sync-http-on-render -- scheduled WP-Cron telemetry hook.
				self::ENDPOINT,
				array(
					'body'      => $body,
					'headers'   => array( 'Content-Type' => 'application/json' ),
					'timeout'   => 10,
					'blocking'  => true,
					'sslverify' => true,
				)
			);

			if ( is_wp_error( $response ) ) {
				$this->log_send_failure( $response->get_error_message() );
			} else {
				$status = (int) wp_remote_retrieve_response_code( $response );
				if ( $status < 200 || $status >= 300 ) {
					$this->log_send_failure( 'Compatibility report endpoint returned HTTP ' . $status );
				} else {
					set_transient( 'wpcy_telemetry_last_sent', $today, 36 * HOUR_IN_SECONDS );
				}
			}
		} catch ( \Throwable $e ) {
			$this->log_send_failure( $e->getMessage() );
		}

		$this->schedule_next();
	}

	/**
	 * Record a send failure for diagnostics. Does not pretend success.
	 *
	 * @since 4.0.0
	 *
	 * @param string $message Failure text.
	 */
	private function log_send_failure( string $message ): void {
		if ( $this->logger instanceof Logger ) {
			$this->logger->error(
				'Compatibility report send failed.',
				array(
					'exception' => $message,
				)
			);
		}
	}

	/**
	 * Clear the cron hook on plugin deactivation.
	 *
	 * @since 4.0.0
	 */
	public function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Whether compatibility telemetry reporting is allowed under offline, opt-out, white-label, and host rules.
	 *
	 * @return bool
	 */
	private function is_reporting_allowed(): bool {
		if ( EcoServices::is_offline_mode() ) {
			return false;
		}
		if ( ! SuiteTelemetry::is_opted_in() ) {
			return false;
		}

		$settings = $this->config instanceof Repository && function_exists( 'get_option' )
			? $this->config->all()
			: array();
		$wl       = WhiteLabel::resolve( $settings );
		if ( ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] ) ) {
			return false;
		}

		$allow_local = function_exists( 'apply_filters' )
			&& (bool) apply_filters( 'wpcy_telemetry_allow_local_host', false );
		if ( ! $allow_local && function_exists( 'home_url' ) ) {
			$home_url = (string) home_url();
			if ( '' !== trim( $home_url ) ) {
				$parts = function_exists( 'wp_parse_url' )
					? wp_parse_url( $home_url )
					: parse_url( $home_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap fallback.
				$host  = is_array( $parts ) && isset( $parts['host'] )
					? strtolower( trim( (string) $parts['host'] ) )
					: '';
				if ( '' !== $host && InstallRegistration::is_local_or_private_host( $host ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Schedule tomorrow midnight plus a 0–6h jitter.
	 *
	 * @since 4.0.0
	 */
	private function schedule_next(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			$tomorrow = strtotime( 'tomorrow midnight' );
			$delay    = wp_rand( 0, 6 * HOUR_IN_SECONDS );
			wp_schedule_single_event( $tomorrow + $delay, self::CRON_HOOK );
		}
	}
}
