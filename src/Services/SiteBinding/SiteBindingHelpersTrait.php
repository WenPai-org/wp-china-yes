<?php
/**
 * Extracted internal helpers for SiteBindingModule.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\LogScrubber;
use WenPai\ChinaYes\Services\Catalog\CatalogModule;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait SiteBindingHelpersTrait {

	/**
	 * Confirm the current pending challenge. Seals credential, status=bound.
	 *
	 * @since 4.0.0
	 *
	 * @return array{status: string, site_hash: string|null, bound_at: string|null, last_error: array{code: string, message: string}|null}|WP_Error
	 */
	public function confirm() {
		if ( ! ChallengeClient::outbound_allowed() ) {
			return ChallengeClient::unavailable();
		}

		$identity     = $this->repository->get_identity();
		$binding      = $this->binding_from( $identity );
		$challenge_id = (string) $binding['challenge_id'];
		if ( 'pending' !== $binding['status'] || '' === ChallengeClient::sanitize_id( $challenge_id ) ) {
			return $this->not_pending();
		}

		$stored  = $this->read_transient( $challenge_id );
		$expires = is_array( $stored ) && isset( $stored['expires_at'] ) && is_string( $stored['expires_at'] )
			? $stored['expires_at']
			: '';
		if ( $this->is_expired( $expires ) ) {
			return $this->not_pending();
		}

		$result = $this->client->confirm( $challenge_id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$sealed = $this->credentials->seal( $result['credential'] );
		if ( ! is_string( $sealed ) || '' === $sealed ) {
			$this->warn( 'Site binding credential could not be sealed.', array() );
			return ChallengeClient::unavailable();
		}

		$now     = gmdate( 'Y-m-d\TH:i:s\Z' );
		$binding = array(
			'status'             => 'bound',
			'site_hash'          => $result['site_hash'],
			'credential'         => $sealed,
			'bound_at'           => $now,
			'challenge_id'       => null,
			'last_error_code'    => null,
			'last_error_message' => null,
		);

		$identity['binding'] = $binding;
		$this->repository->set_identity( $identity );
		$this->delete_transient( $challenge_id );
		$this->clear_confirm_retry( $challenge_id );

		$snapshot = $this->snapshot();
		if ( function_exists( 'do_action' ) ) {
			try {
				/**
				 * Fires after a site binding challenge is confirmed and persisted.
				 *
				 * Receives the public binding snapshot (never the sealed or plaintext credential).
				 *
				 * @since 4.0.0
				 *
				 * @param array{status: string, site_hash: string|null, bound_at: string|null} $snapshot Public binding snapshot.
				 */
				do_action( 'wpcy_site_bound', $snapshot );
			} catch ( \Throwable $e ) {
				$this->warn(
					'Post-bind hook threw an exception.',
					array(
						'exception' => get_class( $e ),
					)
				);
			}
		}

		return $snapshot;
	}

	/**
	 * Cron callback: retry confirm() while pending; mark failed after 10 attempts.
	 *
	 * @since 4.0.0
	 */
	public function cron_confirm(): void {
		$binding = $this->binding();
		if ( 'pending' !== $binding['status'] ) {
			return;
		}

		$challenge_id = (string) $binding['challenge_id'];
		$confirmed    = $this->confirm();
		if ( ! is_wp_error( $confirmed ) && 'bound' === $confirmed['status'] ) {
			return;
		}

		if ( is_wp_error( $confirmed ) ) {
			$this->record_last_error( $confirmed );
			if ( 'wpcy_binding_not_pending' === $confirmed->get_error_code() ) {
				$this->mark_failed( $challenge_id );
				return;
			}
		}

		$attempts = $this->bump_attempts( $challenge_id );
		if ( $attempts >= self::MAX_CONFIRM_ATTEMPTS ) {
			$this->mark_failed( $challenge_id );
			return;
		}

		$this->schedule_confirm_retry();
	}

	/**
	 * Local revoke plus best-effort server connection revoke (`DELETE /v1/sites/{site_hash}/connection`).
	 *
	 * Local state is cleared first so offline or server-error revokes always succeed immediately.
	 *
	 * @since 4.0.0
	 *
	 * @return array{status: string, site_hash: string|null, bound_at: string|null, last_error: array{code: string, message: string}|null}
	 */
	public function revoke(): array {
		$identity     = $this->repository->get_identity();
		$site_uuid    = isset( $identity['site_uuid'] ) && is_string( $identity['site_uuid'] ) ? trim( $identity['site_uuid'] ) : '';
		$binding      = $this->binding_from( $identity );
		$challenge_id = (string) $binding['challenge_id'];
		$prev_status  = $binding['status'];
		$prev_hash    = is_string( $binding['site_hash'] ) ? $binding['site_hash'] : '';
		$prev_cred    = is_string( $binding['credential'] ) && '' !== $binding['credential']
			? $this->credentials->open( $binding['credential'] )
			: null;

		$binding['status']             = 'revoked';
		$binding['site_hash']          = null;
		$binding['bound_at']           = null;
		$binding['credential']         = null;
		$binding['challenge_id']       = null;
		$binding['last_error_code']    = null;
		$binding['last_error_message'] = null;
		$identity['binding']           = $binding;
		$this->repository->set_identity( $identity );

		if ( '' !== $challenge_id ) {
			$this->delete_transient( $challenge_id );
			$this->clear_confirm_retry( $challenge_id );
		} else {
			$this->clear_confirm_retry( '' );
		}

		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( EntitlementsModule::TRANSIENT_FRESH );
			delete_transient( EntitlementsModule::TRANSIENT_STALE );
			delete_transient( EntitlementsModule::TRANSIENT_BACKOFF );
			delete_transient( CatalogModule::TRANSIENT_FRESH );
			delete_transient( CatalogModule::TRANSIENT_STALE );
		}

		ServiceProvisioningModule::wipe_local_state();

		if ( 'bound' === $prev_status && '' !== $prev_hash && is_string( $prev_cred ) && '' !== $prev_cred ) {
			$this->client->revoke( $prev_hash, $prev_cred );
		}

		if ( 'bound' === $prev_status && '' !== $site_uuid && is_string( $prev_cred ) && '' !== $prev_cred ) {
			( new ProvisioningClient( $this->logger ) )->revoke( $site_uuid, $prev_cred );
		}

		if ( function_exists( 'do_action' ) ) {
			try {
				/**
				 * Fires after a site disconnects from its WenPai Passport so all
				 * downstream plugins wipe cached service tokens and wallet data.
				 *
				 * @since 4.1.0
				 *
				 * @param string $site_uuid Site UUID that was unbound.
				 */
				do_action( 'wenpai_site_unbound', $site_uuid );
			} catch ( \Throwable $e ) {
				$this->warn(
					'Post-unbind hook threw an exception.',
					array(
						'exception' => get_class( $e ),
					)
				);
			}
		}

		return $this->snapshot();
	}

	/**
	 * Current binding object with safe defaults.
	 *
	 * @return array{status: string, site_hash: string|null, credential: string|null, bound_at: string|null, challenge_id: string|null, last_error_code: string|null, last_error_message: string|null}
	 */
	private function binding(): array {
		return $this->binding_from( $this->repository->get_identity() );
	}

	/**
	 * Binding segment of an identity document.
	 *
	 * @param array<string, mixed> $identity Identity.
	 * @return array{status: string, site_hash: string|null, credential: string|null, bound_at: string|null, challenge_id: string|null, last_error_code: string|null, last_error_message: string|null}
	 */
	private function binding_from( array $identity ): array {
		$raw = isset( $identity['binding'] ) && is_array( $identity['binding'] ) ? $identity['binding'] : array();

		return array(
			'status'             => isset( $raw['status'] ) && is_string( $raw['status'] ) ? $raw['status'] : 'unbound',
			'site_hash'          => isset( $raw['site_hash'] ) && is_string( $raw['site_hash'] ) ? $raw['site_hash'] : null,
			'credential'         => isset( $raw['credential'] ) && is_string( $raw['credential'] ) ? $raw['credential'] : null,
			'bound_at'           => isset( $raw['bound_at'] ) && is_string( $raw['bound_at'] ) ? $raw['bound_at'] : null,
			'challenge_id'       => isset( $raw['challenge_id'] ) && is_string( $raw['challenge_id'] ) ? $raw['challenge_id'] : null,
			'last_error_code'    => isset( $raw['last_error_code'] ) && is_string( $raw['last_error_code'] ) && '' !== $raw['last_error_code'] ? $raw['last_error_code'] : null,
			'last_error_message' => isset( $raw['last_error_message'] ) && is_string( $raw['last_error_message'] ) && '' !== $raw['last_error_message'] ? $raw['last_error_message'] : null,
		);
	}

	/**
	 * Persist sanitized confirm failure metadata on the binding record.
	 *
	 * @param WP_Error $error Confirm failure.
	 */
	private function record_last_error( WP_Error $error ): void {
		$raw_code = (string) $error->get_error_code();
		$code     = substr( (string) preg_replace( '/[^a-zA-Z0-9._-]/', '', $raw_code ), 0, 64 );
		$raw_msg  = (string) $error->get_error_message();
		$scrubbed = ( new LogScrubber() )->scrub( $raw_msg );
		$clean    = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/', ' ', strip_tags( $scrubbed ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- sanitize stored error text even outside WP.
		if ( function_exists( 'mb_substr' ) ) {
			$clean = mb_substr( $clean, 0, 240, 'UTF-8' );
		} else {
			$clean = substr( $clean, 0, 240 );
		}

		$identity                      = $this->repository->get_identity();
		$binding                       = $this->binding_from( $identity );
		$binding['last_error_code']    = '' !== $code ? $code : 'wpcy_binding_confirm_failed';
		$binding['last_error_message'] = '' !== $clean ? $clean : __( '暂时无法完成站点绑定，请稍后重试。', 'wp-china-yes' );
		$identity['binding']           = $binding;
		$this->repository->set_identity( $identity );
	}

	/**
	 * Build the public `last_error` payload for snapshot() and start() responses.
	 *
	 * @param array{status: string, site_hash: string|null, credential: string|null, bound_at: string|null, challenge_id: string|null, last_error_code: string|null, last_error_message: string|null} $binding Binding record.
	 * @return array{code: string, message: string}|null
	 */
	private function format_last_error( array $binding ): ?array {
		if ( ! is_string( $binding['last_error_code'] ) || '' === $binding['last_error_code'] ) {
			return null;
		}

		return array(
			'code'    => $binding['last_error_code'],
			'message' => is_string( $binding['last_error_message'] ) ? $binding['last_error_message'] : '',
		);
	}

	/**
	 * Extract normalized lowercase host from a URL without relying on wp_parse_url's optional 2nd param.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private static function extract_host( string $url ): string {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return '';
		}
		$parts = function_exists( 'wp_parse_url' )
			? wp_parse_url( $trimmed )
			: parse_url( $trimmed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback when wp_parse_url stub absent.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		return strtolower( trim( $parts['host'] ) );
	}

	/**
	 * Persist pending identity fields and the short-lived token transient.
	 *
	 * @param array<string, mixed>                                                     $identity Current identity.
	 * @param array{challenge_id: string, challenge_token: string, expires_at: string} $result   Challenge response.
	 */
	private function store_pending( array $identity, array $result ): void {
		$previous = $this->binding_from( $identity );
		if ( is_string( $previous['challenge_id'] ) && '' !== $previous['challenge_id'] ) {
			$this->delete_transient( $previous['challenge_id'] );
		}

		$identity['binding'] = array(
			'status'             => 'pending',
			'site_hash'          => $previous['site_hash'],
			'credential'         => $previous['credential'],
			'bound_at'           => $previous['bound_at'],
			'challenge_id'       => $result['challenge_id'],
			'last_error_code'    => null,
			'last_error_message' => null,
		);
		$this->repository->set_identity( $identity );

		$ttl = $this->ttl_seconds( $result['expires_at'] );
		set_transient(
			self::TRANSIENT_PREFIX . $result['challenge_id'],
			array(
				'challenge_token' => $result['challenge_token'],
				'expires_at'      => $result['expires_at'],
			),
			$ttl
		);
	}

	/**
	 * Transient payload or null.
	 *
	 * @param string $challenge_id Id.
	 * @return array<string, mixed>|null
	 */
	private function read_transient( string $challenge_id ) {
		$stored = get_transient( self::TRANSIENT_PREFIX . $challenge_id );
		return is_array( $stored ) ? $stored : null;
	}

	/**
	 * Drop the short-lived token.
	 *
	 * @param string $challenge_id Id.
	 */
	private function delete_transient( string $challenge_id ): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::TRANSIENT_PREFIX . $challenge_id );
		}
	}

	/**
	 * Seconds until expires_at. Minimum 1 so set_transient still writes.
	 *
	 * @param string $expires_at UTC ISO 8601.
	 */
	private function ttl_seconds( string $expires_at ): int {
		$ts = strtotime( $expires_at );
		if ( false === $ts ) {
			return 1;
		}
		$ttl = $ts - time();
		return $ttl > 0 ? $ttl : 1;
	}

	/**
	 * Whether expires_at is missing or in the past.
	 *
	 * @param string $expires_at UTC ISO 8601.
	 */
	private function is_expired( string $expires_at ): bool {
		if ( '' === $expires_at ) {
			return true;
		}
		$ts = strtotime( $expires_at );
		if ( false === $ts ) {
			return true;
		}

		return $ts <= time();
	}

	/**
	 * Public site URL used in the challenge body.
	 */
	private function site_url(): string {
		if ( function_exists( 'site_url' ) ) {
			return (string) site_url();
		}

		return '';
	}

	/**
	 * Frozen public-endpoint error. HTTP 409 matches rest-api.md.
	 *
	 * @return WP_Error
	 */
	private function not_pending(): WP_Error {
		return new WP_Error(
			'wpcy_binding_not_pending',
			__( '暂时无法验证站点绑定，请重新发起绑定。', 'wp-china-yes' ),
			array(
				'status' => 409,
			)
		);
	}

	/**
	 * Warning without secrets.
	 *
	 * @param string               $message English log line.
	 * @param array<string, mixed> $context Host / path / request_id only.
	 */
	private function warn( string $message, array $context ): void {
		if ( $this->logger instanceof Logger ) {
			$this->logger->log( 'warning', $message, $context );
		}
	}

	/**
	 * Schedule a one-shot confirm retry in 60 seconds.
	 */
	private function schedule_confirm_retry(): void {
		if ( ! function_exists( 'wp_schedule_single_event' ) ) {
			return;
		}
		if ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( self::CRON_HOOK ) ) {
			return;
		}
		wp_schedule_single_event( time() + self::CONFIRM_RETRY_DELAY, self::CRON_HOOK );
	}

	/**
	 * Drop confirm retry state for a challenge.
	 *
	 * @param string $challenge_id Challenge id, or empty to only unschedule.
	 */
	private function clear_confirm_retry( string $challenge_id ): void {
		if ( '' !== $challenge_id ) {
			$this->delete_transient( 'attempts_' . $challenge_id );
		}
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Persist attempt count for a challenge.
	 *
	 * @param string $challenge_id Challenge id.
	 * @param int    $attempts     Count.
	 */
	private function write_attempts( string $challenge_id, int $attempts ): void {
		$id = ChallengeClient::sanitize_id( $challenge_id );
		if ( '' === $id || ! function_exists( 'set_transient' ) ) {
			return;
		}
		$ttl = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : 86400;
		set_transient( self::TRANSIENT_PREFIX . 'attempts_' . $id, $attempts, $ttl );
	}

	/**
	 * Increment and return the confirm attempt count.
	 *
	 * @param string $challenge_id Challenge id.
	 */
	private function bump_attempts( string $challenge_id ): int {
		$id = ChallengeClient::sanitize_id( $challenge_id );
		if ( '' === $id ) {
			return self::MAX_CONFIRM_ATTEMPTS;
		}
		$key    = self::TRANSIENT_PREFIX . 'attempts_' . $id;
		$stored = function_exists( 'get_transient' ) ? get_transient( $key ) : 0;
		$count  = is_numeric( $stored ) ? (int) $stored : 0;
		++$count;
		$this->write_attempts( $id, $count );
		return $count;
	}

	/**
	 * Mark the pending challenge failed so the user can start again.
	 *
	 * @param string $challenge_id Challenge id.
	 */
	private function mark_failed( string $challenge_id ): void {
		$identity                = $this->repository->get_identity();
		$binding                 = $this->binding_from( $identity );
		$binding['status']       = 'failed';
		$binding['challenge_id'] = null;
		$identity['binding']     = $binding;
		$this->repository->set_identity( $identity );
		$this->delete_transient( $challenge_id );
		$this->clear_confirm_retry( $challenge_id );
		$this->warn(
			'Site binding confirm retries exhausted.',
			array(
				'status' => 'failed',
			)
		);
	}

	/**
	 * Validate that a cloud-signing target is an HTTPS URL on an allowlisted host.
	 *
	 * @param string $target Target URL.
	 * @param string $scope  Validated request scope.
	 * @return bool
	 */
	private function is_allowed_cloud_target( string $target, string $scope ): bool {
		if ( '' === $target ) {
			return false;
		}

		$parts = function_exists( 'wp_parse_url' )
			? wp_parse_url( $target )
			: parse_url( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback when WordPress is not loaded.
		if ( ! is_array( $parts ) ) {
			return false;
		}

		$scheme = isset( $parts['scheme'] ) ? (string) $parts['scheme'] : '';
		$host   = isset( $parts['host'] ) ? strtolower( trim( (string) $parts['host'] ) ) : '';
		if ( 0 !== strcasecmp( $scheme, 'https' ) || '' === $host ) {
			return false;
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}

		$allowed_hosts = self::CLOUD_SIGN_DEFAULT_HOSTS;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_cloud_sign_allowed_hosts', $allowed_hosts, $scope, $target );
			if ( is_array( $filtered ) ) {
				$allowed_hosts = array();
				foreach ( $filtered as $candidate ) {
					if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
						$allowed_hosts[] = strtolower( trim( $candidate ) );
					}
				}
			}
		}

		return in_array( $host, $allowed_hosts, true );
	}

	/**
	 * Encode binary or UTF-8 bytes as unpadded RFC 4648 URL-safe Base64.
	 *
	 * @param string $raw Input bytes.
	 * @return string
	 */
	private static function base64url_encode( string $raw ): string {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe base64 encoding for signed bearer token segments.
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
	}
}
