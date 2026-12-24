<?php
/**
 * First-install site record & non-blocking registration to the WenPai license server.
 *
 * Persists immutable first-install metadata (`site_uuid`, `initial_domain`, `installed_at`,
 * `initial_version`) locally and posts an idempotent, non-blocking installation record to
 * `https://license.wenpai.net/api/v1/sites/install` for commercial conversion analytics.
 * Contains zero user PII (no admin email, user names, post content, or secrets).
 *
 * @package WenPai\ChinaYes\Core
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Services\SiteBinding\ChallengeClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records first-install site metadata locally and dispatches a one-time registration ping.
 */
final class InstallRegistration {

	/**
	 * Local option storing immutable first-install snapshot (autoload=false).
	 *
	 * @var string
	 */
	public const RECORD_OPTION = 'wpcy_install_record';

	/**
	 * Transient key preventing repeated registration attempts within 24 hours.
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
	 * Maximum automated retry attempts before pausing until the next version upgrade.
	 *
	 * @var int
	 */
	public const MAX_ATTEMPTS = 3;

	/**
	 * Ensure the local first-install record (`site_uuid`, `installed_at`, `initial_domain`) exists.
	 *
	 * Safe to call on plugin activation or first `admin_init`. Never overwrites original
	 * `installed_at` or `initial_domain` once captured.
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

		$record = array(
			'site_uuid'       => $site_uuid,
			'initial_domain'  => $domain,
			'initial_url'     => $site_url,
			'installed_at'    => $installed_at,
			'initial_version' => $version,
			'registered'      => false,
			'registered_at'   => '',
			'attempts'        => 0,
		);

		if ( function_exists( 'update_option' ) ) {
			update_option( self::RECORD_OPTION, $record, false );
		}

		return $record;
	}

	/**
	 * Build the installation registration payload sent to `license.wenpai.net`.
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

		$wp_ver = '';
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) ) {
			$wp_ver = $GLOBALS['wp_version'];
		}

		$locale = function_exists( 'get_locale' ) ? (string) get_locale() : '';

		return array(
			'plugin_slug'     => 'wp-china-yes',
			'plugin_version'  => defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0',
			'site_uuid'       => (string) ( $record['site_uuid'] ?? '' ),
			'initial_domain'  => (string) ( $record['initial_domain'] ?? $domain ),
			'site_domain'     => $domain,
			'site_url'        => $site_url,
			'installed_at'    => (string) ( $record['installed_at'] ?? '' ),
			'initial_version' => (string) ( $record['initial_version'] ?? '' ),
			'license_tier'    => WhiteLabel::is_entitled() ? 'oem' : 'free',
			'wp_version'      => $wp_ver,
			'php_version'     => PHP_VERSION,
			'locale'          => $locale,
			'is_multisite'    => function_exists( 'is_multisite' ) && is_multisite(),
		);
	}

	/**
	 * WordPress `admin_init` action callback (void return for PHPStan compliance).
	 *
	 * @return void
	 */
	public static function on_admin_init(): void {
		self::maybe_register();
	}

	/**
	 * Dispatch a one-time, non-blocking installation registration to the license server.
	 *
	 * Respects `WENPAI_OFFLINE_MODE`, outbound policy, 24h retry backoff, and max retry cap.
	 * Never throws and never delays admin page rendering.
	 *
	 * @return bool True when a registration HTTP request was dispatched.
	 */
	public static function maybe_register(): bool {
		$record = self::ensure_local_record();
		if ( ! empty( $record['registered'] ) ) {
			return false;
		}
		if ( (int) ( $record['attempts'] ?? 0 ) >= self::MAX_ATTEMPTS ) {
			return false;
		}
		if ( defined( 'WENPAI_OFFLINE_MODE' ) && (bool) constant( 'WENPAI_OFFLINE_MODE' ) ) {
			return false;
		}
		if ( ! ChallengeClient::outbound_allowed() ) {
			return false;
		}
		if ( function_exists( 'get_transient' ) && false !== get_transient( self::BACKOFF_TRANSIENT ) ) {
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
		if ( '' === $payload['site_uuid'] ) {
			return false;
		}

		$record['attempts'] = (int) ( $record['attempts'] ?? 0 ) + 1;
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::BACKOFF_TRANSIENT, 1, defined( 'DAY_IN_SECONDS' ) ? DAY_IN_SECONDS : 86400 );
		}

		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $payload ) : json_encode( $payload ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback when wp_json_encode stub absent.
		if ( ! is_string( $encoded ) ) {
			return false;
		}

		$response = wp_remote_post(
			$endpoint,
			array(
				'timeout'     => 2,
				'redirection' => 0,
				'blocking'    => false,
				'headers'     => array(
					'Content-Type' => 'application/json; charset=utf-8',
					'Accept'       => 'application/json',
				),
				'body'        => $encoded,
			)
		);

		if ( ! ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) ) {
			$code = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
			// Non-blocking requests return code 0 (dispatched) or 2xx when executed synchronously in tests.
			if ( 0 === $code || ( $code >= 200 && $code < 300 ) ) {
				$record['registered']    = true;
				$record['registered_at'] = gmdate( 'Y-m-d\TH:i:s\Z' );
			}
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::RECORD_OPTION, $record, false );
		}

		return true;
	}

	/**
	 * Resolve the registration endpoint URL (filterable for staging or custom servers).
	 *
	 * @return string
	 */
	public static function endpoint_url(): string {
		$url = self::DEFAULT_ENDPOINT;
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
