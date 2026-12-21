<?php
/**
 * Storage, capability, and cache helpers for ServiceProvisioningModule.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

use WenPai\ChinaYes\Core\Logger;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Non-autoload option storage, binding verification, and post-provisioning notification helpers.
 */
trait ServiceProvisioningStorageTrait {

	/**
	 * Fire post-provisioning notification with sanitized metadata only.
	 *
	 * @param string               $slug      Target service slug.
	 * @param array<string, mixed> $sanitized Sanitized metadata.
	 */
	private function notify_credential_ready( string $slug, array $sanitized ): void {
		if ( ! function_exists( 'do_action' ) ) {
			return;
		}
		try {
			do_action( 'wenpai_service_credential_ready', $slug, $sanitized );
		} catch ( \Throwable $e ) {
			if ( $this->logger instanceof Logger ) {
				$this->logger->log(
					'warning',
					'Post-provisioning hook threw an exception.',
					array(
						'service_slug' => $slug,
						'exception'    => get_class( $e ),
					)
				);
			}
		}
	}

	/**
	 * Update cached sanitized wallet status from an issue response when present.
	 *
	 * @param array<string, mixed> $response Server response.
	 * @return array<string, mixed>
	 */
	private function sync_wallet_cache_from_response( array $response ): array {
		if ( isset( $response['wallet_status'] ) && is_array( $response['wallet_status'] ) ) {
			$wallet = ServiceProvisioningSanitizer::sanitize_wallet_status( $response['wallet_status'] );
			$this->write_wallet_cache( $wallet, $response['account_label'] ?? null );
			return $wallet;
		}
		$existing = $this->read_wallet_cache();
		$wallet   = ServiceProvisioningSanitizer::sanitize_wallet_status( $existing['wallet_status'] ?? array() );
		if ( isset( $response['account_label'] ) ) {
			$this->write_wallet_cache( $wallet, $response['account_label'] );
		}

		return $wallet;
	}

	/**
	 * Verify capability for token provisioning.
	 */
	private static function current_admin_can_provision(): bool {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return current_user_can( 'manage_network_options' );
		}

		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the site is currently bound in `wpcy_site_identity`.
	 */
	private function is_site_bound(): bool {
		$doc     = $this->repository->get_identity();
		$binding = isset( $doc['binding'] ) && is_array( $doc['binding'] ) ? $doc['binding'] : array();
		return 'bound' === (string) ( $binding['status'] ?? '' );
	}

	/**
	 * Resolve bound site UUID and unsealed site grant credential, or return WP_Error.
	 *
	 * @return array{site_uuid: string, credential: string}|WP_Error
	 */
	private function bound_context() {
		$doc       = $this->repository->get_identity();
		$binding   = isset( $doc['binding'] ) && is_array( $doc['binding'] ) ? $doc['binding'] : array();
		$site_uuid = isset( $doc['site_uuid'] ) && is_string( $doc['site_uuid'] ) ? trim( $doc['site_uuid'] ) : '';
		$sealed    = isset( $binding['credential'] ) && is_string( $binding['credential'] ) ? $binding['credential'] : '';

		if ( 'bound' !== (string) ( $binding['status'] ?? '' ) || '' === $site_uuid || '' === $sealed ) {
			return new WP_Error(
				'wpcy_site_not_bound',
				__( '当前站点尚未绑定文派通行证，无法继续操作。', 'wp-china-yes' ),
				array( 'status' => 412 )
			);
		}

		$credential = $this->site_credentials->open( $sealed );
		if ( ! is_string( $credential ) || '' === $credential ) {
			return new WP_Error(
				'wpcy_site_credential_invalid',
				__( '站点通行证凭据无法读取，请重新绑定本站。', 'wp-china-yes' ),
				array( 'status' => 412 )
			);
		}

		return array(
			'site_uuid'  => $site_uuid,
			'credential' => $credential,
		);
	}

	/**
	 * Resolve an existing sealed site-scoped service token for wallet redemption when present.
	 *
	 * Prefers `$source_service` (or `wpcy`), then any already-provisioned service token on this site.
	 * Returns null when no scoped token is stored yet so the client falls back to site-HMAC headers.
	 *
	 * @param string $source_service Calling plugin slug.
	 * @return string|null
	 */
	private function resolve_redeem_service_token( string $source_service ) {
		$all = $this->read_sealed_map();
		if ( array() === $all ) {
			return null;
		}
		$candidates = array_values( array_unique( array_merge( array( $source_service, 'wpcy' ), array_keys( $all ) ) ) );
		foreach ( $candidates as $slug ) {
			$cred = $this->filter_service_credential( null, (string) $slug );
			if ( is_array( $cred ) && '' !== $cred['token'] ) {
				return $cred['token'];
			}
		}

		return null;
	}

	/**
	 * Read sealed service credentials map from non-autoload option.
	 *
	 * @return array<string, mixed>
	 */
	private function read_sealed_map(): array {
		$raw = function_exists( 'get_option' ) ? get_option( self::CREDENTIALS_OPTION, array() ) : array();
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Persist sealed service credentials map with `autoload = false`.
	 *
	 * @param array<string, mixed> $map Sealed credentials keyed by slug.
	 */
	private function write_sealed_map( array $map ): void {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::CREDENTIALS_OPTION, $map, false );
		}
	}

	/**
	 * Read cached sanitized wallet metadata from non-autoload option.
	 *
	 * @return array<string, mixed>
	 */
	private function read_wallet_cache(): array {
		$raw = function_exists( 'get_option' ) ? get_option( self::WALLET_CACHE_OPTION, array() ) : array();
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Persist sanitized wallet snapshot with `autoload = false`.
	 *
	 * @param array<string, mixed> $wallet_status Sanitized wallet payload.
	 * @param mixed                $account_label Optional raw account label.
	 */
	private function write_wallet_cache( array $wallet_status, $account_label = null ): void {
		if ( ! function_exists( 'update_option' ) ) {
			return;
		}
		$existing = $this->read_wallet_cache();
		$label    = null !== $account_label
			? ServiceProvisioningSanitizer::sanitize_account_label( $account_label )
			: ServiceProvisioningSanitizer::sanitize_account_label( $existing['account_label'] ?? '' );

		update_option(
			self::WALLET_CACHE_OPTION,
			array(
				'account_label' => $label,
				'wallet_status' => ServiceProvisioningSanitizer::sanitize_wallet_status( $wallet_status ),
				'updated_at'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
			),
			false
		);
	}
}
