<?php
/**
 * WenPai Passport & Scoped Service Token Consumer Client (ARCH-STD-2026-15 §2.2).
 *
 * @package WenPai\PluginCore\Passport
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Passport;

use WenPai\PluginCore\Security\SecretBox;
use WenPai\PluginCore\Wallet\WalletStatusParser;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Single-service isolated consumer for WenPai Passport site identity and service tokens.
 */
final class PassportClient {

	/**
	 * Immutable service slug bound at construction time.
	 *
	 * @var string
	 */
	private string $service_slug;

	/**
	 * Optional wp-config.php token constant name.
	 *
	 * @var string
	 */
	private string $token_constant;

	/**
	 * Local standalone fallback option name (stored encrypted, autoload = false).
	 *
	 * @var string
	 */
	private string $token_option;

	/**
	 * Local standalone site_uuid option name when WPCY is absent.
	 *
	 * @var string
	 */
	private string $site_uuid_option;

	/**
	 * Legacy wenpai_sign_cloud_request scope string.
	 *
	 * @var string
	 */
	private string $sign_scope;

	/**
	 * Legacy wenpai_sign_cloud_request target URL.
	 *
	 * @var string
	 */
	private string $sign_target;

	/**
	 * Default scopes requested on one-click token provisioning.
	 *
	 * @var array<int, string>
	 */
	private array $default_scopes;

	/**
	 * Additional non-BYOK cache option keys cleared on `wenpai_site_unbound`.
	 *
	 * @var array<int, string>
	 */
	private array $cache_options;

	/**
	 * Purpose-isolated SecretBox for standalone token storage.
	 *
	 * @var SecretBox
	 */
	private SecretBox $secret_box;

	/**
	 * Whether lifecycle hooks have been registered on this instance.
	 *
	 * @var bool
	 */
	private bool $lifecycle_registered = false;

	/**
	 * Constructor. Locks `$service_slug` for the lifetime of this client instance.
	 *
	 * @param string               $service_slug Canonical service slug (`^[a-z0-9][a-z0-9_-]{0,63}$`).
	 * @param array<string, mixed> $options      Optional token_constant, token_option, site_uuid_option, sign_scope, sign_target, default_scopes, cache_options, secret_box.
	 * @throws \InvalidArgumentException When $service_slug fails strict format validation.
	 */
	public function __construct( string $service_slug, array $options = array() ) {
		$validated = IdentitySanitizer::validate_strict_slug( $service_slug );
		if ( '' === $validated ) {
			throw new \InvalidArgumentException( 'Invalid WenPai Passport service_slug.' );
		}

		$this->service_slug     = $validated;
		$opt_prefix             = str_replace( '-', '_', $validated );
		$this->token_constant   = isset( $options['token_constant'] ) && is_string( $options['token_constant'] ) ? trim( $options['token_constant'] ) : '';
		$this->token_option     = isset( $options['token_option'] ) && is_string( $options['token_option'] ) && '' !== trim( $options['token_option'] ) ? trim( $options['token_option'] ) : ( $opt_prefix . '_cloud_token' );
		$this->site_uuid_option = isset( $options['site_uuid_option'] ) && is_string( $options['site_uuid_option'] ) && '' !== trim( $options['site_uuid_option'] ) ? trim( $options['site_uuid_option'] ) : ( $opt_prefix . '_site_uuid' );
		$this->sign_scope       = isset( $options['sign_scope'] ) && is_string( $options['sign_scope'] ) ? trim( $options['sign_scope'] ) : $validated;
		$this->sign_target      = isset( $options['sign_target'] ) && is_string( $options['sign_target'] ) ? trim( $options['sign_target'] ) : '';
		$this->default_scopes   = isset( $options['default_scopes'] ) && is_array( $options['default_scopes'] ) ? IdentitySanitizer::sanitize_scopes( $options['default_scopes'] ) : array( 'read', 'charge', 'redeem' );
		$this->cache_options    = isset( $options['cache_options'] ) && is_array( $options['cache_options'] ) ? $options['cache_options'] : array();
		$this->secret_box       = isset( $options['secret_box'] ) && $options['secret_box'] instanceof SecretBox ? $options['secret_box'] : new SecretBox( 'wenpai_passport_standalone:' . $validated );
	}

	/**
	 * Return the locked service slug for this client.
	 *
	 * @return string
	 */
	public function get_service_slug(): string {
		return $this->service_slug;
	}

	/**
	 * Read sanitized WPCY site identity (render-safe, zero HTTP, zero secrets/emails).
	 *
	 * @return array<string, mixed>
	 */
	public function get_site_identity(): array {
		$empty = array(
			'available'     => false,
			'bound'         => false,
			'site_uuid'     => '',
			'account_label' => '',
			'wallet_status' => WalletStatusParser::default_status( $this->service_slug ),
		);
		if ( ! function_exists( 'apply_filters' ) ) {
			return $empty;
		}

		$raw = apply_filters( 'wenpai_site_identity', null );
		if ( ! is_array( $raw ) ) {
			$raw = apply_filters( 'wenpai_site_binding', null );
			if ( ! is_array( $raw ) ) {
				return $empty;
			}
		}

		$entitlements = isset( $raw['wallet_status'] ) ? $raw['wallet_status'] : apply_filters( 'wenpai_site_entitlements', null, $this->service_slug );
		$site_uuid    = IdentitySanitizer::sanitize_site_uuid( isset( $raw['site_uuid'] ) ? $raw['site_uuid'] : '' );

		return array(
			'available'     => true,
			'bound'         => ! empty( $raw['bound'] ) && '' !== $site_uuid,
			'site_uuid'     => $site_uuid,
			'account_label' => IdentitySanitizer::sanitize_account_label( isset( $raw['account_label'] ) ? $raw['account_label'] : '' ),
			'wallet_status' => WalletStatusParser::sanitize_status( $entitlements, $this->service_slug ),
		);
	}

	/**
	 * Read WPCY-provisioned token strictly for this instance's locked `$service_slug`.
	 *
	 * @return array{token: string, prefix: string, scopes: array<int, string>, expires_at: string|null}|null
	 */
	public function get_service_credential(): ?array {
		if ( ! function_exists( 'apply_filters' ) ) {
			return null;
		}
		$raw = apply_filters( 'wenpai_service_credential', null, $this->service_slug );
		if ( ! is_array( $raw ) || empty( $raw['token'] ) || ! is_string( $raw['token'] ) ) {
			return null;
		}

		$token = trim( $raw['token'] );
		if ( '' === $token || ( 0 === strpos( $token, 'wpw_' ) && 0 !== strpos( $token, 'wpw_' . $this->service_slug . '_' ) ) ) {
			return null;
		}

		$raw_prefix = isset( $raw['prefix'] ) && is_string( $raw['prefix'] ) ? $raw['prefix'] : '';
		$expires_at = isset( $raw['expires_at'] ) && is_string( $raw['expires_at'] ) && '' !== trim( $raw['expires_at'] ) ? trim( $raw['expires_at'] ) : null;

		return array(
			'token'      => $token,
			'prefix'     => IdentitySanitizer::build_token_prefix( $token, $raw_prefix ),
			'scopes'     => IdentitySanitizer::sanitize_scopes( isset( $raw['scopes'] ) ? $raw['scopes'] : array() ),
			'expires_at' => $expires_at,
		);
	}

	/**
	 * Resolve effective service token across 4-tier priority chain (constant > wpcy > sign_hook > standalone).
	 *
	 * @return array{token: string, source: string, prefix: string}
	 */
	public function resolve_token(): array {
		if ( '' !== $this->token_constant && defined( $this->token_constant ) ) {
			$const_val = constant( $this->token_constant );
			if ( is_string( $const_val ) && '' !== trim( $const_val ) ) {
				$tok = trim( $const_val );
				return array(
					'token'  => $tok,
					'source' => 'constant',
					'prefix' => IdentitySanitizer::build_token_prefix( $tok ),
				);
			}
		}

		$wpcy = $this->get_service_credential();
		if ( null !== $wpcy && '' !== $wpcy['token'] ) {
			return array(
				'token'  => $wpcy['token'],
				'source' => 'wpcy',
				'prefix' => $wpcy['prefix'],
			);
		}

		if ( function_exists( 'apply_filters' ) ) {
			$hook_t = IdentitySanitizer::extract_legacy_sign_token( apply_filters( 'wenpai_sign_cloud_request', null, $this->sign_scope, $this->sign_target ) );
			if ( '' !== $hook_t ) {
				return array(
					'token'  => $hook_t,
					'source' => 'sign_hook',
					'prefix' => IdentitySanitizer::build_token_prefix( $hook_t ),
				);
			}
		}

		$standalone = $this->read_standalone_token();
		if ( '' !== $standalone ) {
			return array(
				'token'  => $standalone,
				'source' => 'standalone',
				'prefix' => IdentitySanitizer::build_token_prefix( $standalone ),
			);
		}

		return array(
			'token'  => '',
			'source' => 'none',
			'prefix' => '',
		);
	}

	/**
	 * Request one-click service token issuance from WPCY (`wenpai_request_service_token`).
	 *
	 * @param array<int, string> $scopes Requested scopes (uses default_scopes when empty).
	 * @return array<string, mixed>|\WP_Error
	 */
	public function request_service_token( array $scopes = array() ) {
		if ( ! $this->has_issuance_capability() ) {
			return new \WP_Error( 'wenpai_passport_forbidden', '权限不足，仅站点或网络管理员可申领服务令牌。', array( 'status' => 403 ) );
		}
		if ( ! function_exists( 'apply_filters' ) ) {
			return new \WP_Error( 'wenpai_passport_unavailable', '当前环境不支持通行证钩子调用。', array( 'status' => 503 ) );
		}

		$clean_scopes = IdentitySanitizer::sanitize_scopes( $scopes );
		$result       = apply_filters( 'wenpai_request_service_token', null, $this->service_slug, array() !== $clean_scopes ? $clean_scopes : $this->default_scopes );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( ! is_array( $result ) ) {
			return new \WP_Error( 'wenpai_passport_unavailable', '当前站点尚未安装或绑定文派叶子通行证。', array( 'status' => 503 ) );
		}

		return IdentitySanitizer::sanitize_issued_metadata( $result, $this->service_slug );
	}

	/**
	 * Bind idempotent `wenpai_site_unbound` and `wenpai_service_credential_ready` lifecycle hooks.
	 *
	 * @param callable|null $on_unbound Optional fn(string $site_uuid): void.
	 * @param callable|null $on_ready   Optional fn(array $sanitized_meta): void.
	 * @return void
	 */
	public function register_lifecycle_hooks( $on_unbound = null, $on_ready = null ): void {
		if ( $this->lifecycle_registered || ! function_exists( 'add_action' ) ) {
			return;
		}
		$this->lifecycle_registered = true;

		add_action(
			'wenpai_site_unbound',
			function ( $site_uuid = '' ) use ( $on_unbound ): void {
				$clean_uuid = is_string( $site_uuid ) ? IdentitySanitizer::sanitize_site_uuid( $site_uuid ) : '';
				$this->clear_wpcy_local_state( $clean_uuid );
				if ( is_callable( $on_unbound ) ) {
					call_user_func( $on_unbound, $clean_uuid );
				}
			},
			10,
			1
		);

		add_action(
			'wenpai_service_credential_ready',
			function ( $slug = '', $meta = array() ) use ( $on_ready ): void {
				if ( is_string( $slug ) && $slug === $this->service_slug && is_callable( $on_ready ) ) {
					$safe_meta = IdentitySanitizer::sanitize_issued_metadata( is_array( $meta ) ? $meta : array(), $this->service_slug );
					call_user_func( $on_ready, $safe_meta );
				}
			},
			10,
			2
		);
	}

	/**
	 * Resolve site_uuid (WPCY identity -> legacy binding -> local standalone UUIDv4).
	 *
	 * @param bool $create_if_missing Generate and store RFC 4122 UUIDv4 (autoload=false) when absent.
	 * @return string
	 */
	public function resolve_site_uuid( bool $create_if_missing = false ): string {
		$identity = $this->get_site_identity();
		if ( '' !== $identity['site_uuid'] ) {
			return $identity['site_uuid'];
		}
		if ( function_exists( 'get_option' ) ) {
			$stored = IdentitySanitizer::sanitize_site_uuid( get_option( $this->site_uuid_option, '' ) );
			if ( '' !== $stored ) {
				return $stored;
			}
		}
		if ( ! $create_if_missing ) {
			return '';
		}

		$uuid = IdentitySanitizer::generate_uuid_v4();
		if ( function_exists( 'update_option' ) ) {
			update_option( $this->site_uuid_option, $uuid, false );
		}
		return $uuid;
	}

	/**
	 * Persist a standalone fallback token encrypted via SecretBox (`autoload = false`).
	 *
	 * @param string $token Raw token to seal.
	 * @return bool
	 */
	public function save_standalone_token( string $token ): bool {
		$trimmed = trim( $token );
		if ( '' === $trimmed || ! function_exists( 'update_option' ) ) {
			return false;
		}
		$sealed = $this->secret_box->seal( $trimmed );
		return null !== $sealed && (bool) update_option( $this->token_option, $sealed, false );
	}

	/**
	 * Purge WPCY-provisioned local state on site unbind while preserving user BYOK keys.
	 *
	 * @param string $site_uuid Optional unbound site UUID.
	 * @return void
	 */
	public function clear_wpcy_local_state( string $site_uuid = '' ): void {
		unset( $site_uuid );
		if ( ! function_exists( 'delete_option' ) ) {
			return;
		}
		$current = $this->read_standalone_token();
		if ( '' !== $current && 0 === strpos( $current, 'wpw_' ) ) {
			delete_option( $this->token_option );
		}
		foreach ( $this->cache_options as $opt ) {
			if ( is_string( $opt ) && '' !== $opt ) {
				delete_option( $opt );
			}
		}
	}

	/**
	 * Determine whether WenPai passport/billing branding is hidden by whitelabel configuration.
	 *
	 * @param string $plugin_slug Owning plugin slug.
	 * @return bool
	 */
	public static function is_whitelabel_hidden( string $plugin_slug ): bool {
		if ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) ) {
			return true;
		}
		if ( ! function_exists( 'apply_filters' ) ) {
			return false;
		}
		$wl = apply_filters( 'wenpai_admin_ui_whitelabel_config', array(), $plugin_slug );
		if ( is_array( $wl ) && ( ! empty( $wl['enabled'] ) || ! empty( $wl['hide_links'] ) || ! empty( $wl['hide_passport'] ) || ! empty( $wl['hide_billing'] ) ) ) {
			return true;
		}
		$disp = apply_filters( 'wenpai_plugin_display', array(), $plugin_slug );
		return is_array( $disp ) && ( ! empty( $disp['whitelabel'] ) || ! empty( $disp['hide_links'] ) || ! empty( $disp['hidden'] ) );
	}

	/**
	 * Read and decrypt standalone option token (directly supporting legacy plaintext).
	 *
	 * @return string
	 */
	private function read_standalone_token(): string {
		if ( ! function_exists( 'get_option' ) ) {
			return '';
		}
		$raw = get_option( $this->token_option, '' );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return '';
		}
		$trimmed = trim( $raw );
		if ( 0 === strpos( $trimmed, SecretBox::PREFIX_SODIUM ) || 0 === strpos( $trimmed, SecretBox::PREFIX_OPENSSL ) ) {
			$opened = $this->secret_box->open( $trimmed );
			return is_string( $opened ) ? trim( $opened ) : '';
		}
		return $trimmed;
	}

	/**
	 * Check required capability for token issuance.
	 *
	 * @return bool
	 */
	private function has_issuance_capability(): bool {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		$in_net   = function_exists( 'is_network_admin' ) && is_network_admin();
		$net_only = function_exists( 'is_multisite' ) && is_multisite() && IdentitySanitizer::is_network_only_service( $this->service_slug );
		return ( $in_net || $net_only ) ? current_user_can( 'manage_network_options' ) : current_user_can( 'manage_options' );
	}
}
