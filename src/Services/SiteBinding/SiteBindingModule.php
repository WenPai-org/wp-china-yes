<?php
/**
 * Anonymous site-binding challenge flow. Does not auto-start without a mock URL.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

use WenPai\ChinaYes\Admin\AdminModule;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\InstallRegistration;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Services\Catalog\CatalogModule;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * State machine: unbound → pending → bound | revoked.
 *
 * Challenge token lives in a transient (not wpcy_site_identity). The public
 * REST endpoint only returns it while status is pending and expires_at is
 * in the future. Credentials are sealed before they touch the option.
 */
final class SiteBindingModule implements Module {
	use SiteBindingHelpersTrait;

	/**
	 * Transient key prefix. Token is not a long-lived identity field.
	 *
	 * @since 4.0.0
	 */
	public const TRANSIENT_PREFIX = 'wpcy_binding_challenge_';

	/**
	 * One-shot cron hook that retries confirm() after start().
	 *
	 * @since 4.0.0
	 */
	public const CRON_HOOK = 'wpcy_binding_confirm';

	/**
	 * Maximum confirm attempts (in-request plus cron retries).
	 *
	 * @since 4.0.0
	 */
	public const MAX_CONFIRM_ATTEMPTS = 10;

	/**
	 * Seconds before the next confirm retry.
	 *
	 * @since 4.0.0
	 */
	public const CONFIRM_RETRY_DELAY = 60;

	/**
	 * Allowed scopes for `wenpai_sign_cloud_request`.
	 *
	 * @since 4.0.0
	 *
	 * @var list<string>
	 */
	public const CLOUD_SIGN_SCOPES = array(
		'mind:gateway',
		'wpmind:gateway',
	);

	/**
	 * Default trusted hosts for `wenpai_sign_cloud_request`.
	 *
	 * @since 4.0.0
	 *
	 * @var list<string>
	 */
	public const CLOUD_SIGN_DEFAULT_HOSTS = array(
		'mind-api.wenpai.net',
	);

	/**
	 * Short-lived derived bearer token TTL in seconds.
	 *
	 * @since 4.0.0
	 */
	public const CLOUD_SIGN_TTL = 300;

	/**
	 * Domain separation prefix when deriving per-scope HMAC keys from the site credential.
	 *
	 * @since 4.0.0
	 */
	public const CLOUD_SIGN_KDF_PREFIX = 'wenpai-cloud-sign-v1:';

	/**
	 * Settings / identity access.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * License-server client.
	 *
	 * @var ChallengeClient
	 */
	private ChallengeClient $client;

	/**
	 * Sodium sealer for binding.credential.
	 *
	 * @var CredentialStore
	 */
	private CredentialStore $credentials;

	/**
	 * Kernel logger. Null skips log lines.
	 *
	 * PHP 7.4 has no union property types.
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Constructor. Does not register hooks and does not start a challenge.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository           $repository  Identity access.
	 * @param Logger|null          $logger      Failure sink.
	 * @param ChallengeClient|null $client      HTTP client. Null builds the default.
	 * @param CredentialStore|null $credentials Sealer. Null builds the default.
	 */
	public function __construct( Repository $repository, $logger = null, $client = null, $credentials = null ) {
		$this->repository  = $repository;
		$this->logger      = $logger instanceof Logger ? $logger : null;
		$this->client      = $client instanceof ChallengeClient ? $client : new ChallengeClient( $this->logger );
		$this->credentials = $credentials instanceof CredentialStore ? $credentials : new CredentialStore();
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'services.site_binding';
	}

	/**
	 * Binding is consulted from REST, cron, and admin.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return Environment::CONTEXTS;
	}

	/**
	 * Ensure site_uuid exists when option writes are available. Never auto-POSTs.
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_action( self::CRON_HOOK, array( $this, 'cron_confirm' ) );
		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'wenpai_site_binding', array( $this, 'filter_suite_binding' ) );
			add_filter( 'wenpai_sign_cloud_request', array( $this, 'filter_sign_cloud_request' ), 10, 2 );
		}
		if ( ! function_exists( 'update_option' ) ) {
			return;
		}
		$this->repository->get_identity();
	}

	/**
	 * Suite-wide read-only site binding snapshot for companion WenPai plugins.
	 *
	 * Never exposes the sealed credential; standalone plugins inspect `managed`
	 * and `bound` so they do not render duplicate site-binding prompts when WPCY is active.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $binding Default binding payload from caller.
	 * @return array{managed: bool, provider: string, status: string, bound: bool, site_uuid: string, site_hash: string|null, bound_at: string|null, manage_url: string}
	 */
	public function filter_suite_binding( $binding = array() ): array {
		unset( $binding );
		$identity = $this->repository->get_identity();
		$snap     = $this->snapshot();

		return array(
			'managed'    => true,
			'provider'   => 'wp-china-yes',
			'status'     => $snap['status'],
			'bound'      => 'bound' === $snap['status'],
			'site_uuid'  => isset( $identity['site_uuid'] ) && is_string( $identity['site_uuid'] ) ? $identity['site_uuid'] : '',
			'site_hash'  => $snap['site_hash'],
			'bound_at'   => $snap['bound_at'],
			'manage_url' => AdminModule::app_url( 'wpcy-licenses' ),
		);
	}

	/**
	 * Derive a short-lived HMAC-SHA256 bearer token for trusted WenPai cloud endpoints.
	 *
	 * Never returns the raw site-binding credential. Passes through any already-populated
	 * non-empty token string unchanged, and returns `$token` untouched when the site is
	 * unbound, the credential cannot be unsealed, or scope/target validation fails.
	 *
	 * Token format: `v1.<base64url(payload_json)>.<base64url(hmac_sha256_raw)>`.
	 * Signing key: `hash_hmac( 'sha256', self::CLOUD_SIGN_KDF_PREFIX . $scope, $raw_credential, true )`.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $token   Incoming bearer token from caller or earlier filter.
	 * @param mixed $context Request context array containing `scope` and `target`.
	 * @return mixed
	 */
	public function filter_sign_cloud_request( $token = '', $context = array() ) {
		if ( is_string( $token ) && '' !== trim( $token ) ) {
			return $token;
		}

		if ( ! is_array( $context ) ) {
			return $token;
		}

		$scope = isset( $context['scope'] ) && is_string( $context['scope'] ) ? trim( $context['scope'] ) : '';
		if ( ! in_array( $scope, self::CLOUD_SIGN_SCOPES, true ) ) {
			return $token;
		}

		$target = isset( $context['target'] ) && is_string( $context['target'] ) ? trim( $context['target'] ) : '';
		if ( ! $this->is_allowed_cloud_target( $target, $scope ) ) {
			return $token;
		}

		$identity  = $this->repository->get_identity();
		$binding   = $this->binding_from( $identity );
		$site_uuid = isset( $identity['site_uuid'] ) && is_string( $identity['site_uuid'] ) ? trim( $identity['site_uuid'] ) : '';
		if ( 'bound' !== $binding['status'] || '' === $site_uuid ) {
			return $token;
		}

		if ( ! is_string( $binding['credential'] ) || '' === $binding['credential'] ) {
			return $token;
		}

		$raw_credential = $this->credentials->open( $binding['credential'] );
		if ( ! is_string( $raw_credential ) || '' === $raw_credential ) {
			return $token;
		}

		$iat     = time();
		$payload = array(
			'site_uuid' => $site_uuid,
			'site_hash' => $binding['site_hash'],
			'scope'     => $scope,
			'target'    => $target,
			'iat'       => $iat,
			'exp'       => $iat + self::CLOUD_SIGN_TTL,
			'nonce'     => bin2hex( random_bytes( 16 ) ),
		);

		$json = function_exists( 'wp_json_encode' )
			? wp_json_encode( $payload )
			: json_encode( $payload ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback when WordPress is not loaded.
		if ( ! is_string( $json ) ) {
			return $token;
		}

		$signing_input = 'v1.' . self::base64url_encode( $json );
		$secret        = hash_hmac( 'sha256', self::CLOUD_SIGN_KDF_PREFIX . $scope, $raw_credential, true );
		$signature     = hash_hmac( 'sha256', $signing_input, $secret, true );

		return $signing_input . '.' . self::base64url_encode( $signature );
	}

	/**
	 * Public snapshot for GET /binding. No credential, no challenge_token.
	 *
	 * @since 4.0.0
	 *
	 * @return array{status: string, site_hash: string|null, bound_at: string|null, last_error: array{code: string, message: string}|null}
	 */
	public function snapshot(): array {
		$binding = $this->binding();

		return array(
			'status'     => $binding['status'],
			'site_hash'  => $binding['site_hash'],
			'bound_at'   => $binding['bound_at'],
			'last_error' => $this->format_last_error( $binding ),
		);
	}

	/**
	 * POST a challenge and store pending state. Token goes to a transient.
	 *
	 * @since 4.0.0
	 *
	 * @return array{status: string, challenge_id?: string, expires_at?: string, site_hash?: string|null, bound_at?: string|null, last_error?: array{code: string, message: string}|null}|WP_Error
	 */
	public function start() {
		if ( ! ChallengeClient::outbound_allowed() ) {
			return ChallengeClient::unavailable();
		}

		$site_url    = $this->site_url();
		$site_host   = self::extract_host( $site_url );
		$allow_local = ChallengeClient::is_test_environment()
			|| ( function_exists( 'apply_filters' ) && (bool) apply_filters( 'wpcy_binding_allow_local_host', false, $site_url ) );
		if ( ! $allow_local && InstallRegistration::is_local_or_private_host( $site_host ) ) {
			return new WP_Error(
				'wpcy_binding_local_site',
				__( '本地或内网站点无法接受公网回调验证，请在公网可访问域名下绑定文派通行证。', 'wp-china-yes' ),
				array(
					'status' => 400,
				)
			);
		}

		$identity = $this->repository->get_identity();
		$body     = array(
			'site_url'       => $site_url,
			'site_uuid'      => (string) $identity['site_uuid'],
			'plugin_version' => defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '',
		);

		$result = $this->client->start( $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$this->store_pending( $identity, $result );
		$this->write_attempts( $result['challenge_id'], 0 );

		$confirmed = $this->confirm();
		if ( ! is_wp_error( $confirmed ) && 'bound' === $confirmed['status'] ) {
			return $confirmed;
		}

		if ( is_wp_error( $confirmed ) ) {
			$this->record_last_error( $confirmed );
		}

		$this->bump_attempts( $result['challenge_id'] );
		$this->schedule_confirm_retry();

		return array(
			'status'       => 'pending',
			'challenge_id' => $result['challenge_id'],
			'expires_at'   => $result['expires_at'],
			'last_error'   => $this->format_last_error( $this->binding() ),
		);
	}

	/**
	 * Public challenge token. Only pending and unexpired.
	 *
	 * @since 4.0.0
	 *
	 * @param string $challenge_id Query id.
	 * @return array{challenge_token: string}|WP_Error
	 */
	public function public_challenge( string $challenge_id ) {
		$id = ChallengeClient::sanitize_id( $challenge_id );
		if ( '' === $id ) {
			return $this->not_pending();
		}

		$binding = $this->binding();
		if ( 'pending' !== $binding['status'] || $id !== (string) $binding['challenge_id'] ) {
			return $this->not_pending();
		}

		$stored = $this->read_transient( $id );
		if ( ! is_array( $stored ) ) {
			return $this->not_pending();
		}

		$token   = isset( $stored['challenge_token'] ) && is_string( $stored['challenge_token'] ) ? $stored['challenge_token'] : '';
		$expires = isset( $stored['expires_at'] ) && is_string( $stored['expires_at'] ) ? $stored['expires_at'] : '';
		if ( '' === $token || $this->is_expired( $expires ) ) {
			return $this->not_pending();
		}

		return array(
			'challenge_token' => $token,
		);
	}
}
