<?php
/**
 * First-install site record & idle WP-Cron registration to the WenPai license server.
 *
 * Design principles:
 * - Zero impact on activation or admin page rendering: `activate()` and `admin_init` ONLY
 *   persist the local record (`wpcy_install_record`) and schedule an asynchronous WP-Cron
 *   event (`wpcy_install_register_sync`) with a 60-second idle delay.
 * - Local / dev / staging / private-IP environments are recorded locally only and NEVER
 *   sent to `license.wenpai.net`, keeping production conversion analytics clean.
 * - Lifecycle delta sync: detects dev->prod launch, domain migration/clone, free->commercial
 *   tier conversion, and plugin upgrades via `sync_hash`; unchanged sites emit zero requests.
 * - Zero plaintext user PII (no plaintext admin email, user names, post content, or secrets);
 *   sends irreversible keyed `admin_email_hash` only when Eco Experience Program is enabled.
 *
 * @package WenPai\ChinaYes\Core
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Services\SiteBinding\ChallengeClient;
use WenPai\ChinaYes\Services\SiteBinding\ProvisioningClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records immutable first-install metadata locally and syncs lifecycle deltas asynchronously via WP-Cron.
 */
final class InstallRegistration {

	/**
	 * Local option storing immutable first-install snapshot & sync state (autoload=false).
	 *
	 * @var string
	 */
	public const RECORD_OPTION = 'wpcy_install_record';

	/**
	 * Dedicated single-shot WP-Cron hook for idle background sync.
	 *
	 * @var string
	 */
	public const CRON_HOOK = 'wpcy_install_register_sync';

	/**
	 * Transient key preventing repeated sync attempts within 24 hours.
	 *
	 * @var string
	 */
	public const BACKOFF_TRANSIENT = 'wpcy_install_reg_backoff';

	/**
	 * Default license server installation registration endpoint.
	 *
	 * @var string
	 */
	public const DEFAULT_ENDPOINT = 'https://license.wenpai.net/api/v1/sites/install';

	/**
	 * Idle delay (seconds) before the scheduled WP-Cron sync fires.
	 *
	 * @var int
	 */
	public const IDLE_DELAY_SECONDS = 60;

	/**
	 * Maximum automated retry attempts per unique `sync_hash` before pausing until state changes.
	 *
	 * @var int
	 */
	public const MAX_ATTEMPTS = 3;

	/**
	 * Ensure the local first-install record (`site_uuid`, `installed_at`, `initial_domain`) exists.
	 *
	 * Pure local DB write (< 1 ms, zero network I/O). Never overwrites original `installed_at`
	 * or `initial_domain` once captured.
	 *
	 * @return array<string, mixed> Persisted install record.
	 */
	public static function ensure_local_record(): array {
		$existing = function_exists( 'get_option' ) ? get_option( self::RECORD_OPTION, array() ) : array();
		if ( is_array( $existing ) && ! empty( $existing['site_uuid'] ) && ! empty( $existing['installed_at'] ) ) {
			return $existing;
		}

		$installed_at = '';
		if ( function_exists( 'get_option' ) ) {
			$raw_at = get_option( 'wpcy_installed_at', '' );
			if ( is_string( $raw_at ) && '' !== $raw_at ) {
				$installed_at = $raw_at;
			}
		}
		if ( '' === $installed_at ) {
			$installed_at = gmdate( 'Y-m-d\TH:i:s\Z' );
			if ( function_exists( 'update_option' ) ) {
				update_option( 'wpcy_installed_at', $installed_at, false );
			}
		}

		$site_uuid = self::ensure_site_uuid();
		$site_url  = function_exists( 'home_url' ) ? (string) home_url() : '';
		$domain    = self::extract_host( $site_url );
		$version   = defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0';
		$env       = self::detect_environment( $domain );

		$record = array(
			'site_uuid'              => $site_uuid,
			'initial_domain'         => $domain,
			'initial_url'            => $site_url,
			'initial_environment'    => $env,
			'installed_at'           => $installed_at,
			'initial_version'        => $version,
			'first_prod_domain'      => 'production' === $env ? $domain : '',
			'launched_at'            => 'production' === $env ? $installed_at : '',
			'last_synced_hash'       => '',
			'last_synced_domain'     => '',
			'last_synced_tier'       => '',
			'last_synced_version'    => '',
			'last_synced_at'         => '',
			'failed_hash'            => '',
			'attempts'               => 0,
			'owner_site_count'       => 0,
			'same_root_domain_count' => 0,
			'recommend_tier'         => '',
		);

		if ( function_exists( 'update_option' ) ) {
			update_option( self::RECORD_OPTION, $record, false );
		}

		return $record;
	}

	/**
	 * Lightweight `admin_init` & `activate` entrypoint: records locally and queues idle WP-Cron sync.
	 *
	 * Zero network I/O on the foreground request.
	 *
	 * @return void
	 */
	public static function schedule_if_needed(): void {
		$record = self::ensure_local_record();
		if ( ! self::should_sync( $record ) ) {
			return;
		}
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}
		if ( false !== wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		wp_schedule_single_event( time() + self::IDLE_DELAY_SECONDS, self::CRON_HOOK );
	}

	/**
	 * WordPress `admin_init` callback (pure local check + cron enqueue, zero HTTP).
	 *
	 * @return void
	 */
	public static function on_admin_init(): void {
		self::schedule_if_needed();
	}

	/**
	 * WordPress WP-Cron callback that performs the actual asynchronous sync when idle.
	 *
	 * @return void
	 */
	public static function on_cron_sync(): void {
		self::sync_now();
	}

	/**
	 * Detect environment (`local`, `development`, `staging`, or `production`) from WordPress
	 * environment type and host heuristics.
	 *
	 * @param string $host Lowercase hostname (no scheme or port).
	 * @return string One of `local`, `development`, `staging`, `production`.
	 */
	public static function detect_environment( string $host ): string {
		$host = strtolower( trim( $host ) );
		if ( '' === $host || self::is_local_or_private_host( $host ) ) {
			return 'local';
		}

		if ( function_exists( 'wp_get_environment_type' ) ) {
			$wp_env = strtolower( trim( (string) wp_get_environment_type() ) );
			if ( in_array( $wp_env, array( 'local', 'development', 'staging' ), true ) ) {
				return $wp_env;
			}
		}

		if ( preg_match( '/^(?:dev|local|stage|staging|test|qa|preview|sandbox|demo)\./i', $host ) ) {
			return 'staging';
		}

		return 'production';
	}

	/**
	 * Whether a hostname points to localhost, a reserved dev TLD, or an RFC1918/loopback IP.
	 *
	 * @param string $host Lowercase hostname.
	 * @return bool
	 */
	public static function is_local_or_private_host( string $host ): bool {
		$host = strtolower( trim( $host, " \t\n\r\0\x0B[]" ) );
		if ( '' === $host ) {
			return true;
		}
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1', '0.0.0.0' ), true ) ) { // wenpai-lint-disable-line copy-hard-bans.
			return true;
		}
		if ( false === strpos( $host, '.' ) ) {
			return true;
		}
		if ( preg_match( '/\.(?:local|localhost|test|invalid|example|lan|internal|home|arpa|loc|dev\.local)$/i', $host ) ) {
			return true;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$is_public_ip = false !== filter_var(
				$host,
				FILTER_VALIDATE_IP,
				FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
			);
			return ! $is_public_ip;
		}
		return false;
	}

	/**
	 * Determine whether the current site state warrants an asynchronous idle sync.
	 *
	 * @param array<string, mixed> $record Local install record.
	 * @return bool
	 */
	public static function should_sync( array $record ): bool {
		if ( defined( 'WENPAI_OFFLINE_MODE' ) && (bool) constant( 'WENPAI_OFFLINE_MODE' ) ) {
			return false;
		}
		if ( ! ChallengeClient::outbound_allowed() ) {
			return false;
		}

		$payload = self::build_payload( $record );
		if ( '' === $payload['site_uuid'] ) {
			return false;
		}

		$allow_non_prod = function_exists( 'apply_filters' )
			&& (bool) apply_filters( 'wpcy_install_register_allow_non_prod', false, $payload['environment'] );
		if ( 'production' !== $payload['environment'] && ! $allow_non_prod ) {
			return false;
		}

		$hash = self::payload_sync_hash( $payload );
		if ( '' !== (string) ( $record['last_synced_hash'] ?? '' ) && $hash === (string) $record['last_synced_hash'] ) {
			return false;
		}

		$same_failed = $hash === (string) ( $record['failed_hash'] ?? '' );
		if ( $same_failed && (int) ( $record['attempts'] ?? 0 ) >= self::MAX_ATTEMPTS ) {
			return false;
		}

		if ( function_exists( 'get_transient' ) && false !== get_transient( self::BACKOFF_TRANSIENT ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Build the installation & lifecycle delta payload sent to `license.wenpai.net`.
	 *
	 * @param array<string, mixed> $record Local install record.
	 * @return array<string, mixed>
	 */
	public static function build_payload( array $record ): array {
		$site_url = function_exists( 'home_url' ) ? (string) home_url() : (string) ( $record['initial_url'] ?? '' );
		$domain   = self::extract_host( $site_url );
		if ( '' === $domain ) {
			$domain = (string) ( $record['initial_domain'] ?? '' );
		}

		$env          = self::detect_environment( $domain );
		$version      = defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0';
		$tier         = WhiteLabel::is_entitled() ? 'oem' : 'free';
		$prev_domain  = (string) ( $record['last_synced_domain'] ?? '' );
		$prev_tier    = (string) ( $record['last_synced_tier'] ?? '' );
		$prev_version = (string) ( $record['last_synced_version'] ?? '' );
		$first_prod   = (string) ( $record['first_prod_domain'] ?? '' );
		$launched_at  = (string) ( $record['launched_at'] ?? '' );

		if ( 'production' === $env && '' === $first_prod ) {
			$first_prod  = $domain;
			$launched_at = gmdate( 'Y-m-d\TH:i:s\Z' );
		}

		$event = 'install';
		if ( '' === $prev_domain && 'production' === $env && 'production' !== (string) ( $record['initial_environment'] ?? 'production' ) ) {
			$event = 'dev_to_prod';
		} elseif ( '' !== $prev_domain && $prev_domain !== $domain ) {
			$event = 'domain_changed';
		} elseif ( '' !== $prev_tier && $prev_tier !== $tier ) {
			$event = 'tier_changed';
		} elseif ( '' !== $prev_version && $prev_version !== $version ) {
			$event = 'version_changed';
		}

		$wp_ver = '';
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) ) {
			$wp_ver = $GLOBALS['wp_version'];
		}
		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';

		$payload = array(
			'event'             => $event,
			'plugin_slug'       => 'wp-china-yes',
			'plugin_version'    => $version,
			'site_uuid'         => (string) ( $record['site_uuid'] ?? '' ),
			'environment'       => $env,
			'initial_domain'    => (string) ( $record['initial_domain'] ?? $domain ),
			'first_prod_domain' => $first_prod,
			'previous_domain'   => ( '' !== $prev_domain && $prev_domain !== $domain ) ? $prev_domain : '',
			'site_domain'       => $domain,
			'site_url'          => $site_url,
			'installed_at'      => (string) ( $record['installed_at'] ?? '' ),
			'launched_at'       => $launched_at,
			'initial_version'   => (string) ( $record['initial_version'] ?? $version ),
			'license_tier'      => $tier,
			'wp_version'        => $wp_ver,
			'php_version'       => PHP_VERSION,
			'locale'            => $locale,
			'is_multisite'      => function_exists( 'is_multisite' ) && is_multisite(),
		);

		if ( SuiteTelemetry::is_enabled() && function_exists( 'get_option' ) ) {
			$raw_email = get_option( 'admin_email', '' );
			$email     = is_string( $raw_email ) ? strtolower( trim( $raw_email ) ) : '';
			if ( '' !== $email ) {
				$payload['admin_email_hash'] = hash_hmac( 'sha256', $email, 'wenpai-owner-cluster-v1' );
			}
		}

		return $payload;
	}

	/**
	 * Compute a deterministic fingerprint of fields that warrant a lifecycle sync when changed.
	 *
	 * @param array<string, mixed> $payload Registration payload.
	 * @return string SHA-256 hex digest.
	 */
	public static function payload_sync_hash( array $payload ): string {
		$key = implode(
			'|',
			array(
				(string) ( $payload['site_uuid'] ?? '' ),
				(string) ( $payload['site_domain'] ?? '' ),
				(string) ( $payload['license_tier'] ?? '' ),
				(string) ( $payload['plugin_version'] ?? '' ),
				(string) ( $payload['wp_version'] ?? '' ),
				! empty( $payload['is_multisite'] ) ? '1' : '0',
				(string) ( $payload['admin_email_hash'] ?? '' ),
			)
		);
		return hash( 'sha256', $key );
	}

	/**
	 * Execute the background registration POST to `license.wenpai.net` (WP-Cron context only).
	 *
	 * @return bool True when an HTTP sync request was dispatched.
	 */
	public static function sync_now(): bool {
		$record = self::ensure_local_record();
		if ( ! self::should_sync( $record ) ) {
			return false;
		}
		if ( ! function_exists( 'wp_remote_post' ) ) {
			return false;
		}

		$endpoint = self::endpoint_url();
		if ( '' === $endpoint || 0 !== strpos( $endpoint, 'https://' ) ) {
			return false;
		}

		$payload = self::build_payload( $record );
		$hash    = self::payload_sync_hash( $payload );

		if ( 'production' === $payload['environment'] && '' === (string) ( $record['first_prod_domain'] ?? '' ) ) {
			$record['first_prod_domain'] = (string) $payload['first_prod_domain'];
			$record['launched_at']       = (string) $payload['launched_at'];
		}

		if ( $hash !== (string) ( $record['failed_hash'] ?? '' ) ) {
			$record['failed_hash'] = $hash;
			$record['attempts']    = 0;
		}
		$record['attempts'] = (int) ( $record['attempts'] ?? 0 ) + 1;

		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::BACKOFF_TRANSIENT, 1, defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
		}

		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback when wp_json_encode stub absent.
		if ( ! is_string( $encoded ) ) {
			return false;
		}

		$response = wp_remote_post( // wenpai-lint-disable-line no-sync-http-on-render -- async activation/cron registration only.
			$endpoint,
			array(
				'timeout'     => 3,
				'redirection' => 0,
				'blocking'    => true,
				'sslverify'   => true,
				'headers'     => array_merge(
					array(
						'Content-Type' => 'application/json; charset=utf-8',
						'Accept'       => 'application/json',
					),
					CloudCompliance::request_headers()
				),
				'body'        => $encoded,
			)
		);

		if ( ! ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) ) {
			CloudCompliance::ingest_response( $response );
			$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
			if ( $code >= 200 && $code < 300 ) {
				$record['last_synced_hash']    = $hash;
				$record['last_synced_domain']  = (string) $payload['site_domain'];
				$record['last_synced_tier']    = (string) $payload['license_tier'];
				$record['last_synced_version'] = (string) $payload['plugin_version'];
				$record['last_synced_at']      = gmdate( 'Y-m-d\TH:i:s\Z' );
				$record['failed_hash']         = '';
				$record['attempts']            = 0;
				$record                        = self::merge_server_aggregation( $record, $response );
			}
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::RECORD_OPTION, $record, false );
		}

		return true;
	}

	/**
	 * Parse optional server-side fleet aggregation fields from a 2xx JSON response into the local record.
	 *
	 * @param array<string, mixed> $record   Existing install record.
	 * @param mixed                $response Raw wp_remote_post response.
	 * @return array<string, mixed>
	 */
	private static function merge_server_aggregation( array $record, $response ): array {
		$raw_body = '';
		if ( function_exists( 'wp_remote_retrieve_body' ) ) {
			$raw_body = (string) wp_remote_retrieve_body( $response );
		} elseif ( is_array( $response ) && isset( $response['body'] ) && is_string( $response['body'] ) ) {
			$raw_body = $response['body'];
		}
		if ( '' === trim( $raw_body ) ) {
			return $record;
		}
		$decoded = json_decode( $raw_body, true );
		if ( ! is_array( $decoded ) ) {
			return $record;
		}
		$source = $decoded;
		if ( ! isset( $source['owner_site_count'] ) && ! isset( $source['same_root_domain_count'] ) && ! isset( $source['recommend_tier'] )
			&& isset( $decoded['data'] ) && is_array( $decoded['data'] )
		) {
			$source = $decoded['data'];
		}

		if ( isset( $source['owner_site_count'] ) && is_numeric( $source['owner_site_count'] ) ) {
			$record['owner_site_count'] = max( 0, (int) $source['owner_site_count'] );
		}
		if ( isset( $source['same_root_domain_count'] ) && is_numeric( $source['same_root_domain_count'] ) ) {
			$record['same_root_domain_count'] = max( 0, (int) $source['same_root_domain_count'] );
		}
		if ( isset( $source['recommend_tier'] ) && is_string( $source['recommend_tier'] ) ) {
			$tier                     = strtolower( trim( $source['recommend_tier'] ) );
			$record['recommend_tier'] = in_array( $tier, array( '', 'multisite', 'cluster' ), true ) ? $tier : '';
		}

		return $record;
	}

	/**
	 * Resolve the registration endpoint URL (filterable for staging or custom servers).
	 *
	 * @return string
	 */
	public static function endpoint_url(): string {
		$api_root = ProvisioningClient::api_root();
		$url      = '' !== $api_root ? $api_root . '/sites/install' : self::DEFAULT_ENDPOINT;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_install_register_url', $url );
			if ( is_string( $filtered ) ) {
				$url = trim( $filtered );
			}
		}
		return $url;
	}

	/**
	 * Ensure `site_uuid` exists in `wpcy_site_identity` and return it.
	 *
	 * @return string
	 */
	private static function ensure_site_uuid(): string {
		if ( class_exists( Repository::class ) && function_exists( 'get_option' ) ) {
			$identity = ( new Repository() )->get_identity();
			if ( isset( $identity['site_uuid'] ) && is_string( $identity['site_uuid'] ) && '' !== $identity['site_uuid'] ) {
				return $identity['site_uuid'];
			}
		}
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Extract host from a URL cleanly.
	 *
	 * @param string $url Raw URL string.
	 * @return string
	 */
	private static function extract_host( string $url ): string {
		if ( '' === $url ) {
			return '';
		}
		$parsed = function_exists( 'wp_parse_url' )
			? wp_parse_url( $url, PHP_URL_HOST )
			: parse_url( $url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback when wp_parse_url stub absent.
		return is_string( $parsed ) ? strtolower( trim( $parsed ) ) : '';
	}
}
