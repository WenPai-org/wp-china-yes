<?php
/**
 * Signed HTTP client for WPCY service token provisioning and wallet redemption.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\LogScrubber;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends HMAC-SHA256 signed requests to license.wenpai.net/api/v1/{provisioning,wallet}.
 */
final class ProvisioningClient {
	use ProvisioningHttpTrait;

	/**
	 * Default production API root for provisioning and wallet endpoints.
	 *
	 * @since 4.1.0
	 */
	public const DEFAULT_API = 'https://license.wenpai.net/api/v1';

	/**
	 * Filter overriding the provisioning/wallet API base URL for tests or staging.
	 *
	 * @since 4.1.0
	 */
	public const FILTER_API = 'wpcy_provisioning_api';

	/**
	 * Default timeout in seconds for interactive issue/redeem requests.
	 *
	 * @since 4.1.0
	 */
	public const TIMEOUT_DEFAULT = 10;

	/**
	 * Short timeout in seconds for best-effort revoke requests during site unbind.
	 *
	 * @since 4.1.0
	 */
	public const TIMEOUT_REVOKE = 3;

	/**
	 * Kernel logger. Null skips log lines.
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * HTTP POST callable. Defaults to wp_remote_post.
	 *
	 * @var callable
	 */
	private $http;

	/**
	 * Log scrubber used to ensure zero secret leakage in diagnostics.
	 *
	 * @var LogScrubber
	 */
	private LogScrubber $scrubber;

	/**
	 * Constructor. Does not register hooks and does not send HTTP.
	 *
	 * @since 4.1.0
	 *
	 * @param Logger|null   $logger Failure sink.
	 * @param callable|null $http   `fn(string $url, array $args): array|WP_Error`.
	 */
	public function __construct( $logger = null, $http = null ) {
		$this->logger   = $logger instanceof Logger ? $logger : null;
		$this->http     = null !== $http ? $http : 'wp_remote_post';
		$this->scrubber = new LogScrubber();
	}

	/**
	 * Resolve the configured API base URL (filterable for staging and tests).
	 *
	 * @since 4.1.0
	 */
	public static function api_base(): string {
		$base = self::DEFAULT_API;

		if ( defined( 'WPCY_PROVISIONING_API' ) && is_string( WPCY_PROVISIONING_API ) ) {
			$base = WPCY_PROVISIONING_API;
		} else {
			$services_base = ChallengeClient::api_base();
			if ( $services_base !== ChallengeClient::DEFAULT_API ) {
				$base = self::derive_from_services_base( $services_base );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_provisioning_api', $base );
			if ( is_string( $filtered ) ) {
				$base = $filtered;
			}
		}

		return function_exists( 'untrailingslashit' ) ? untrailingslashit( trim( $base ) ) : rtrim( trim( $base ), '/' );
	}

	/**
	 * Resolve `{base}/api/v1` with a single `/api/v1` suffix.
	 *
	 * @since 4.1.0
	 */
	public static function api_root(): string {
		$base = self::api_base();
		if ( '' === $base ) {
			return '';
		}
		if ( preg_match( '#/api/v1$#', $base ) ) {
			return $base;
		}

		return $base . '/api/v1';
	}

	/**
	 * Whether outbound HTTPS requests are allowed for provisioning/wallet endpoints.
	 *
	 * @since 4.1.0
	 */
	public static function outbound_allowed(): bool {
		$base = self::api_base();
		return '' !== $base && 0 === strpos( $base, 'https://' );
	}

	/**
	 * Validate and normalize a service slug.
	 *
	 * @since 4.1.0
	 *
	 * @param string $slug Raw service slug.
	 */
	public static function sanitize_service_slug( string $slug ): string {
		return ServiceProvisioningSanitizer::sanitize_service_slug( $slug );
	}

	/**
	 * Normalize a recharge card code using Crockford Base32 rules.
	 *
	 * @since 4.1.0
	 *
	 * @param string $raw Raw user input.
	 */
	public static function normalize_card_code( string $raw ): string {
		return ServiceProvisioningSanitizer::normalize_card_code( $raw );
	}

	/**
	 * Extract non-secret card kind (`CASH`, `GIFT`, `PROMO`) from a normalized code.
	 *
	 * @since 4.1.0
	 *
	 * @param string $normalized Normalized code.
	 */
	public static function card_kind( string $normalized ): string {
		return ServiceProvisioningSanitizer::card_kind( $normalized );
	}

	/**
	 * Issue a scoped service token via `POST /api/v1/provisioning/issue`.
	 *
	 * @since 4.1.0
	 *
	 * @param string   $site_uuid       Site UUID.
	 * @param string   $site_credential Plaintext site grant credential. Never logged.
	 * @param string   $site_url        Site URL.
	 * @param string   $service_slug    Sanitized target service slug.
	 * @param string[] $scopes          Requested scopes.
	 * @param string   $plugin_version  Current plugin version.
	 * @return array<string, mixed>|WP_Error
	 */
	public function issue(
		string $site_uuid,
		string $site_credential,
		string $site_url,
		string $service_slug,
		array $scopes = array(),
		string $plugin_version = ''
	) {
		if ( ! self::outbound_allowed() ) {
			return self::unavailable();
		}

		$url  = self::api_root() . '/provisioning/issue';
		$body = array(
			'site_uuid'        => $site_uuid,
			'site_url'         => $site_url,
			'service_slug'     => $service_slug,
			'requested_scopes' => array_values( $scopes ),
			'plugin_version'   => $plugin_version,
		);

		return $this->signed_post(
			$url,
			$site_uuid,
			$site_credential,
			$body,
			self::TIMEOUT_DEFAULT,
			array( 'service_slug' => $service_slug ),
			'wpcy_provisioning_issue_failed',
			__( '暂时无法申领服务令牌，请稍后重试。', 'wp-china-yes' )
		);
	}

	/**
	 * Best-effort revoke via `POST /api/v1/provisioning/revoke` with short timeout.
	 *
	 * @since 4.1.0
	 *
	 * @param string      $site_uuid       Site UUID.
	 * @param string      $site_credential Plaintext site grant credential. Never logged.
	 * @param string|null $service_slug    Optional single service slug; null revokes all for site.
	 * @return bool True on 2xx or 404, false otherwise.
	 */
	public function revoke( string $site_uuid, string $site_credential, ?string $service_slug = null ): bool {
		if ( ! self::outbound_allowed() || '' === $site_uuid || '' === $site_credential ) {
			return false;
		}

		$url  = self::api_root() . '/provisioning/revoke';
		$body = array( 'site_uuid' => $site_uuid );
		if ( null !== $service_slug && '' !== $service_slug ) {
			$body['service_slug'] = $service_slug;
		} else {
			$body['all'] = true;
		}

		$request_id = self::new_id();
		$args       = $this->build_signed_args( $url, $site_uuid, $site_credential, $body, $request_id, self::TIMEOUT_REVOKE );
		$response   = call_user_func( $this->http, $url, $args );

		if ( is_wp_error( $response ) ) {
			$this->log_failure( 'Service provisioning revoke HTTP error.', $url, $request_id, 0, array() );
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( ( $code >= 200 && $code < 300 ) || 404 === $code ) {
			return true;
		}

		$this->log_failure( 'Service provisioning revoke HTTP status was not 2xx.', $url, $request_id, $code, array() );
		return false;
	}

	/**
	 * Redeem a recharge card via `POST /api/v1/wallet/redeem`.
	 *
	 * Prefers a provisioned site-scoped service token (`Authorization: Bearer wpw_<slug>_<hex>`)
	 * when supplied, and falls back to HMAC-signed site credential headers otherwise.
	 *
	 * @since 4.1.0
	 *
	 * @param string      $site_uuid       Site UUID.
	 * @param string      $site_credential Plaintext site grant credential. Never logged.
	 * @param string      $normalized_code Canonical `WP-<KIND>-XXXX-XXXX-XXXX` card code. Never logged.
	 * @param string      $source_service  Source plugin slug (default `wp-china-yes`).
	 * @param string|null $service_token   Optional provisioned `wpw_<slug>_<hex>` token. Never logged.
	 * @param string|null $idempotency_key Optional caller-supplied idempotency key.
	 * @return array<string, mixed>|WP_Error
	 */
	public function redeem(
		string $site_uuid,
		string $site_credential,
		string $normalized_code,
		string $source_service = 'wp-china-yes',
		?string $service_token = null,
		?string $idempotency_key = null
	) {
		if ( ! self::outbound_allowed() ) {
			return self::unavailable();
		}

		$resolved_idem = null !== $idempotency_key && 1 === preg_match( '/^[A-Za-z0-9:_-]{8,128}$/', $idempotency_key )
			? $idempotency_key
			: 'redeem_' . self::new_id();
		$url           = self::api_root() . '/wallet/redeem';
		$body          = array(
			'code'            => $normalized_code,
			'site_uuid'       => $site_uuid,
			'source_service'  => $source_service,
			'idempotency_key' => $resolved_idem,
		);

		return $this->signed_post(
			$url,
			$site_uuid,
			$site_credential,
			$body,
			self::TIMEOUT_DEFAULT,
			array(
				'card_kind'      => self::card_kind( $normalized_code ),
				'source_service' => $source_service,
			),
			'wpcy_wallet_redeem_failed',
			__( '暂时无法完成充值卡核销，请核对卡密或稍后重试。', 'wp-china-yes' ),
			$resolved_idem,
			$service_token
		);
	}

	/**
	 * Generic unavailable error when outbound is disabled or non-HTTPS.
	 *
	 * @since 4.1.0
	 */
	public static function unavailable(): WP_Error {
		return new WP_Error(
			'wpcy_provisioning_unavailable',
			__( '暂时无法连接文派服务，请稍后重试。', 'wp-china-yes' ),
			array( 'status' => 503 )
		);
	}
}
