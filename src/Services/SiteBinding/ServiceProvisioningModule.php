<?php
/**
 * WPCY Passport identity, per-service token provisioning, and wallet redemption module.
 *
 * Implements the four canonical cross-plugin PHP hooks:
 * `wenpai_site_identity`, `wenpai_service_credential`,
 * `wenpai_request_service_token`, and `wenpai_site_unbound`.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Providers\SecretBox;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seals per-service `wpw_<slug>_<hex>` credentials and exposes sanitized identity & wallet state.
 */
final class ServiceProvisioningModule implements Module {
	use ServiceProvisioningStorageTrait;

	/**
	 * Non-autoload option storing sealed per-service credentials keyed by `$service_slug`.
	 *
	 * @since 4.1.0
	 */
	public const CREDENTIALS_OPTION = 'wpcy_service_credentials';

	/**
	 * Non-autoload option caching sanitized `wallet_status` and non-email `account_label`.
	 *
	 * @since 4.1.0
	 */
	public const WALLET_CACHE_OPTION = 'wpcy_wallet_status';

	/**
	 * Dedicated SecretBox key-derivation purpose for service provisioning credentials.
	 *
	 * @since 4.1.0
	 */
	public const SECRET_PURPOSE = 'wpcy_service_provisioning';

	/**
	 * Canonical central checkout URL for quick credit top-ups.
	 *
	 * @since 4.1.0
	 */
	public const DEFAULT_TOPUP_URL = ServiceProvisioningSanitizer::DEFAULT_TOPUP_URL;

	/**
	 * Settings / identity repository.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Signed HTTP client for provisioning and wallet redemption.
	 *
	 * @var ProvisioningClient
	 */
	private ProvisioningClient $client;

	/**
	 * Site binding credential unsealer.
	 *
	 * @var CredentialStore
	 */
	private CredentialStore $site_credentials;

	/**
	 * Purpose-scoped Sodium SecretBox for per-service tokens.
	 *
	 * @var SecretBox
	 */
	private SecretBox $secret_box;

	/**
	 * Kernel logger. Null skips log lines.
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Constructor. Does not register hooks and does not send HTTP.
	 *
	 * @since 4.1.0
	 *
	 * @param Repository              $repository       Identity repository.
	 * @param Logger|null             $logger           Failure sink.
	 * @param ProvisioningClient|null $client           HTTP client. Null builds default.
	 * @param CredentialStore|null    $site_credentials Site binding unsealer. Null builds default.
	 * @param SecretBox|null          $secret_box       Per-service SecretBox. Null builds default.
	 */
	public function __construct(
		Repository $repository,
		$logger = null,
		$client = null,
		$site_credentials = null,
		$secret_box = null
	) {
		$this->repository       = $repository;
		$this->logger           = $logger instanceof Logger ? $logger : null;
		$this->client           = $client instanceof ProvisioningClient ? $client : new ProvisioningClient( $this->logger );
		$this->site_credentials = $site_credentials instanceof CredentialStore ? $site_credentials : new CredentialStore();
		$this->secret_box       = $secret_box instanceof SecretBox ? $secret_box : new SecretBox( self::SECRET_PURPOSE );
	}

	/**
	 * Module id.
	 *
	 * @since 4.1.0
	 */
	public function id(): string {
		return 'services.service_provisioning';
	}

	/**
	 * Provisioning hooks are consulted across admin, REST, cron, and CLI.
	 *
	 * @since 4.1.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return Environment::CONTEXTS;
	}

	/**
	 * Register the four canonical WPCY Passport & Service Provisioning hooks.
	 *
	 * @since 4.1.0
	 */
	public function register(): void {
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'wenpai_site_identity', array( $this, 'filter_site_identity' ), 10, 1 );
			add_filter( 'wenpai_service_credential', array( $this, 'filter_service_credential' ), 10, 2 );
			add_filter( 'wenpai_request_service_token', array( $this, 'filter_request_service_token' ), 10, 3 );
		}
		if ( function_exists( 'add_action' ) ) {
			add_action( 'wenpai_site_unbound', array( $this, 'on_site_unbound' ), 5, 1 );
		}
	}

	/**
	 * `wenpai_site_identity` filter: sanitized read-only passport identity and wallet summary.
	 *
	 * Never returns tokens, credentials, secrets, passwords, or raw email addresses.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $identity Incoming default value from caller.
	 * @return array{bound: bool, site_uuid: string, account_label: string, wallet_status: array<string, mixed>}
	 */
	public function filter_site_identity( $identity = null ): array {
		unset( $identity );
		$doc       = $this->repository->get_identity();
		$binding   = isset( $doc['binding'] ) && is_array( $doc['binding'] ) ? $doc['binding'] : array();
		$bound     = 'bound' === (string) ( $binding['status'] ?? '' );
		$site_uuid = isset( $doc['site_uuid'] ) && is_string( $doc['site_uuid'] ) ? $doc['site_uuid'] : '';

		if ( ! $bound ) {
			return array(
				'bound'         => false,
				'site_uuid'     => $site_uuid,
				'account_label' => '',
				'wallet_status' => ServiceProvisioningSanitizer::default_wallet_status(),
			);
		}

		$cached = $this->read_wallet_cache();

		return array(
			'bound'         => true,
			'site_uuid'     => $site_uuid,
			'account_label' => ServiceProvisioningSanitizer::sanitize_account_label( $cached['account_label'] ?? '' ),
			'wallet_status' => ServiceProvisioningSanitizer::sanitize_wallet_status( $cached['wallet_status'] ?? array() ),
		);
	}

	/**
	 * `wenpai_service_credential` filter: return decrypted token ONLY for the requested `$service_slug`.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $credential   Incoming default value (typically null).
	 * @param mixed $service_slug Target service slug (e.g. `wpmind`, `motusnap`).
	 * @return array{token: string, prefix: string, scopes: list<string>, expires_at: string|null}|null
	 */
	public function filter_service_credential( $credential = null, $service_slug = '' ) {
		unset( $credential );

		$slug = is_string( $service_slug ) ? ServiceProvisioningSanitizer::sanitize_service_slug( $service_slug ) : '';
		if ( '' === $slug || ! $this->is_site_bound() ) {
			return null;
		}

		$all = $this->read_sealed_map();
		$row = $all[ $slug ] ?? null;
		if ( ! is_array( $row ) ) {
			return null;
		}

		$sealed = isset( $row['sealed_token'] ) && is_string( $row['sealed_token'] ) ? $row['sealed_token'] : '';
		if ( '' === $sealed ) {
			return null;
		}

		$token = $this->secret_box->open( $sealed );
		if ( ! is_string( $token ) || '' === $token ) {
			return null;
		}

		$prefix     = isset( $row['prefix'] ) && is_string( $row['prefix'] ) ? $row['prefix'] : substr( $token, 0, 16 );
		$scopes     = ServiceProvisioningSanitizer::sanitize_scopes( $row['scopes'] ?? array() );
		$expires_at = isset( $row['expires_at'] ) && is_string( $row['expires_at'] ) && '' !== trim( $row['expires_at'] )
			? trim( $row['expires_at'] )
			: null;

		return array(
			'token'      => $token,
			'prefix'     => $prefix,
			'scopes'     => $scopes,
			'expires_at' => $expires_at,
		);
	}

	/**
	 * `wenpai_request_service_token` filter: request, seal, and cache a scoped service token.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $result       Incoming default value.
	 * @param mixed $service_slug Target service slug.
	 * @param mixed $scopes       Requested scopes array.
	 * @return array<string, mixed>|WP_Error
	 */
	public function filter_request_service_token( $result = null, $service_slug = '', $scopes = array() ) {
		unset( $result );

		if ( ! self::current_admin_can_provision() ) {
			return new WP_Error(
				'wpcy_provisioning_forbidden',
				__( '当前账号没有权限申领服务令牌。', 'wp-china-yes' ),
				array( 'status' => 403 )
			);
		}

		$slug = is_string( $service_slug ) ? ServiceProvisioningSanitizer::sanitize_service_slug( $service_slug ) : '';
		if ( '' === $slug ) {
			return new WP_Error(
				'wpcy_provisioning_invalid_service',
				__( '服务标识无效，无法申领令牌。', 'wp-china-yes' ),
				array( 'status' => 400 )
			);
		}

		$bound = $this->bound_context();
		if ( is_wp_error( $bound ) ) {
			return $bound;
		}

		$clean_scopes   = ServiceProvisioningSanitizer::sanitize_scopes( $scopes );
		$plugin_version = defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '';
		$site_url       = function_exists( 'site_url' ) ? (string) site_url() : '';

		$response = $this->client->issue(
			$bound['site_uuid'],
			$bound['credential'],
			$site_url,
			$slug,
			$clean_scopes,
			$plugin_version
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$token = isset( $response['token'] ) && is_string( $response['token'] ) ? trim( $response['token'] ) : '';
		if ( '' === $token || 1 !== preg_match( '/^wpw_[a-z0-9][a-z0-9_-]*_[A-Za-z0-9_-]+$/', $token ) ) {
			return new WP_Error(
				'wpcy_provisioning_invalid_token',
				__( '服务令牌响应格式异常，请稍后重试。', 'wp-china-yes' ),
				array( 'status' => 502 )
			);
		}

		$sealed = $this->secret_box->seal( $token );
		if ( ! is_string( $sealed ) || '' === $sealed ) {
			return new WP_Error(
				'wpcy_provisioning_seal_failed',
				__( '当前运行环境无法加密保存服务令牌。', 'wp-china-yes' ),
				array( 'status' => 500 )
			);
		}

		$credential_id  = isset( $response['credential_id'] ) && is_string( $response['credential_id'] ) ? trim( $response['credential_id'] ) : '';
		$prefix         = isset( $response['prefix'] ) && is_string( $response['prefix'] ) && '' !== trim( $response['prefix'] )
			? trim( $response['prefix'] )
			: substr( $token, 0, min( 16, strlen( $token ) ) );
		$granted_scopes = isset( $response['scopes'] ) && is_array( $response['scopes'] )
			? ServiceProvisioningSanitizer::sanitize_scopes( $response['scopes'] )
			: $clean_scopes;
		$expires_at     = isset( $response['expires_at'] ) && is_string( $response['expires_at'] ) && '' !== trim( $response['expires_at'] )
			? trim( $response['expires_at'] )
			: null;
		$monthly_cap    = isset( $response['monthly_cap_points'] ) && is_numeric( $response['monthly_cap_points'] )
			? (int) $response['monthly_cap_points']
			: null;

		$map          = $this->read_sealed_map();
		$map[ $slug ] = array(
			'sealed_token'  => $sealed,
			'credential_id' => $credential_id,
			'prefix'        => $prefix,
			'scopes'        => $granted_scopes,
			'expires_at'    => $expires_at,
			'issued_at'     => gmdate( 'Y-m-d\TH:i:s\Z' ),
		);
		$this->write_sealed_map( $map );

		$wallet_status = $this->sync_wallet_cache_from_response( $response );
		$sanitized     = array(
			'credential_id'      => $credential_id,
			'service_slug'       => $slug,
			'prefix'             => $prefix,
			'scopes'             => $granted_scopes,
			'expires_at'         => $expires_at,
			'monthly_cap_points' => $monthly_cap,
			'wallet_status'      => $wallet_status,
		);

		$this->notify_credential_ready( $slug, $sanitized );
		return $sanitized;
	}

	/**
	 * Redeem a recharge card (`WP-CASH` / `WP-GIFT` / `WP-PROMO`) via `POST /api/v1/wallet/redeem`.
	 *
	 * @since 4.1.0
	 *
	 * @param string $code           Raw recharge card code from admin form or caller.
	 * @param string $source_service Calling plugin slug (default `wp-china-yes`).
	 * @return array<string, mixed>|WP_Error
	 */
	public function redeem_card( string $code, string $source_service = 'wp-china-yes' ) {
		$normalized = ServiceProvisioningSanitizer::normalize_card_code( $code );
		if ( '' === $normalized ) {
			return new WP_Error(
				'wpcy_invalid_card_code',
				__( '充值卡密格式无效，请检查后重试。', 'wp-china-yes' ),
				array( 'status' => 400 )
			);
		}

		$bound = $this->bound_context();
		if ( is_wp_error( $bound ) ) {
			return $bound;
		}

		$clean_source = ServiceProvisioningSanitizer::sanitize_service_slug( $source_service );
		if ( '' === $clean_source ) {
			$clean_source = 'wp-china-yes';
		}

		$service_token = $this->resolve_redeem_service_token( $clean_source );
		$response      = $this->client->redeem( $bound['site_uuid'], $bound['credential'], $normalized, $clean_source, $service_token );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$wallet_raw = isset( $response['wallet_status'] ) && is_array( $response['wallet_status'] ) ? $response['wallet_status'] : $response;
		$wallet     = ServiceProvisioningSanitizer::sanitize_wallet_status( $wallet_raw );
		$this->write_wallet_cache( $wallet, $response['account_label'] ?? null );

		return array(
			'redeemed'      => true,
			'card_kind'     => ServiceProvisioningSanitizer::card_kind( $normalized ),
			'points_added'  => isset( $response['points_added'] ) && is_numeric( $response['points_added'] ) ? max( 0, (int) $response['points_added'] ) : 0,
			'bucket_type'   => isset( $response['bucket_type'] ) && is_string( $response['bucket_type'] ) ? sanitize_key( $response['bucket_type'] ) : '',
			'code_hint'     => isset( $response['code_hint'] ) && is_string( $response['code_hint'] ) ? trim( $response['code_hint'] ) : '',
			'wallet_status' => $wallet,
		);
	}

	/**
	 * `wenpai_site_unbound` action handler: wipe all local credentials and cached wallet state.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $site_uuid Unbound site UUID.
	 */
	public function on_site_unbound( $site_uuid = '' ): void {
		unset( $site_uuid );
		self::wipe_local_state();
	}

	/**
	 * Wipe all locally sealed service credentials and cached wallet metadata.
	 *
	 * @since 4.1.0
	 */
	public static function wipe_local_state(): void {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::CREDENTIALS_OPTION );
			delete_option( self::WALLET_CACHE_OPTION );
		}
	}

	/**
	 * Sanitize a `wallet_status` v2 payload against a strict allowlist.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $raw Raw wallet payload.
	 * @return array<string, mixed>
	 */
	public static function sanitize_wallet_status( $raw ): array {
		return ServiceProvisioningSanitizer::sanitize_wallet_status( $raw );
	}

	/**
	 * Safe empty wallet status snapshot.
	 *
	 * @since 4.1.0
	 *
	 * @return array<string, mixed>
	 */
	public static function default_wallet_status(): array {
		return ServiceProvisioningSanitizer::default_wallet_status();
	}
}
