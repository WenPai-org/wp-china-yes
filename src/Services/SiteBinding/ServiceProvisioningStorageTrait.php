<?php
/**
 * Storage, capability, caller-isolation, and cache helpers for ServiceProvisioningModule.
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
 * Non-autoload option storage, binding verification, multisite/nonce guards, and per-service isolation.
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
	 * Enforce write capability, multisite `allow_site_override=false` lock, `network_only` gate,
	 * HTTP write method, and Nonce verification before token issuance or card redemption.
	 *
	 * @param string               $service_slug Sanitized service slug (may be empty prior to slug check).
	 * @param array<string, mixed> $context      Optional caller auth context (`nonce`, `nonce_action`, `method`).
	 * @param bool                 $is_redeem    True for wallet card redemption, false for token provisioning.
	 * @return WP_Error|null Null when authorized, WP_Error otherwise.
	 */
	private function verify_mutation_authorization( string $service_slug, array $context = array(), bool $is_redeem = false ): ?WP_Error {
		if ( defined( 'WP_CLI' ) && (bool) constant( 'WP_CLI' ) ) {
			return null;
		}

		if ( ! function_exists( 'current_user_can' ) ) {
			return new WP_Error(
				'wpcy_provisioning_forbidden',
				__( '当前账号没有权限执行此操作。', 'wp-china-yes' ),
				array( 'status' => 403 )
			);
		}

		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				return new WP_Error(
					'wpcy_provisioning_forbidden',
					__( '当前账号没有网络管理权限。', 'wp-china-yes' ),
					array( 'status' => 403 )
				);
			}
		} else {
			if ( ! current_user_can( 'manage_options' ) ) {
				return new WP_Error(
					'wpcy_provisioning_forbidden',
					__( '当前账号没有权限申领服务令牌。', 'wp-china-yes' ),
					array( 'status' => 403 )
				);
			}

			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				if ( false === $this->repository->get( 'allow_site_override', true ) && ! current_user_can( 'manage_network_options' ) ) {
					return new WP_Error(
						'wpcy_network_locked',
						__( '网络管理员已锁定子站点配置，当前账号无权执行此操作。', 'wp-china-yes' ),
						array( 'status' => 403 )
					);
				}

				if ( ! $is_redeem && '' !== $service_slug && ServiceProvisioningSanitizer::is_network_only_service( $service_slug ) && ! current_user_can( 'manage_network_options' ) ) {
					return new WP_Error(
						'wpcy_provisioning_forbidden',
						__( '该服务仅限多站点网络管理员授权开通。', 'wp-china-yes' ),
						array( 'status' => 403 )
					);
				}
			}
		}

		$method = '';
		if ( isset( $context['method'] ) && is_string( $context['method'] ) ) {
			$method = strtoupper( trim( $context['method'] ) );
		} elseif ( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- normalized via strtoupper/trim and strict allowlist below.
			$raw_method = function_exists( 'wp_unslash' ) ? (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) : $_SERVER['REQUEST_METHOD'];
			$method     = strtoupper( trim( $raw_method ) );
		}

		if ( ! in_array( $method, array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) ) {
			return new WP_Error(
				'wpcy_provisioning_method_not_allowed',
				__( '禁止在非写请求中静默开通服务或核销充值卡。', 'wp-china-yes' ),
				array( 'status' => 405 )
			);
		}

		if ( ! $this->verify_request_nonce( $service_slug, $context ) ) {
			return new WP_Error(
				'wpcy_provisioning_invalid_nonce',
				__( '安全校验未通过（Nonce 无效或缺失），请刷新页面后重试。', 'wp-china-yes' ),
				array( 'status' => 403 )
			);
		}

		return null;
	}

	/**
	 * Verify a cryptographic WordPress Nonce from referer hooks, explicit context, REST header, or POST fields.
	 *
	 * @param string               $service_slug Sanitized service slug.
	 * @param array<string, mixed> $context      Optional caller auth context.
	 * @return bool
	 */
	private function verify_request_nonce( string $service_slug, array $context ): bool {
		if ( $this->referer_verified ) {
			return true;
		}
		if ( ! function_exists( 'wp_verify_nonce' ) ) {
			return false;
		}

		$default_actions = array( 'wp_rest', 'wpcy_provision_service', 'wpcy_wallet_redeem' );
		if ( '' !== $service_slug ) {
			$default_actions[] = $service_slug . '_ajax';
			$default_actions[] = $service_slug . '_nonce';
		}

		if ( isset( $context['nonce'] ) && is_string( $context['nonce'] ) && '' !== trim( $context['nonce'] ) ) {
			$nonce   = trim( $context['nonce'] );
			$actions = isset( $context['nonce_action'] ) && is_string( $context['nonce_action'] ) && '' !== trim( $context['nonce_action'] )
				? array( trim( $context['nonce_action'] ) )
				: $default_actions;
			foreach ( $actions as $action ) {
				if ( false !== wp_verify_nonce( $nonce, $action ) ) {
					return true;
				}
			}
			return false;
		}

		if ( isset( $_SERVER['HTTP_X_WP_NONCE'] ) && is_string( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified via wp_verify_nonce.
			$raw_hdr    = function_exists( 'wp_unslash' ) ? (string) wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) : $_SERVER['HTTP_X_WP_NONCE'];
			$rest_nonce = trim( $raw_hdr );
			if ( '' !== $rest_nonce && false !== wp_verify_nonce( $rest_nonce, 'wp_rest' ) ) {
				return true;
			}
		}

		foreach ( array( '_wpnonce', 'nonce' ) as $field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- this method performs the nonce verification.
			if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified via wp_verify_nonce.
			$raw_field = function_exists( 'wp_unslash' ) ? (string) wp_unslash( $_POST[ $field ] ) : $_POST[ $field ];
			$candidate = trim( $raw_field );
			if ( '' === $candidate ) {
				continue;
			}
			foreach ( $default_actions as $action ) {
				if ( false !== wp_verify_nonce( $candidate, $action ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Verify that the calling PHP frame belongs to the plugin owning `$slug`.
	 *
	 * Blocks cross-plugin token enumeration, theme/uploads callers, and `eval()` frames.
	 *
	 * @param string                                $slug  Exact declared service slug.
	 * @param array<int, array<string, mixed>>|null $trace Optional backtrace override for deterministic unit tests.
	 * @return bool
	 */
	private function is_caller_authorized_for_service( string $slug, ?array $trace = null ): bool {
		$allowed_dirs = ServiceProvisioningSanitizer::allowed_plugin_dirs_for_slug( $slug );
		if ( array() === $allowed_dirs ) {
			return false;
		}

		$frames    = null !== $trace ? $trace : debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 20 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- security boundary enforcing per-plugin credential isolation (spec §3.1).
		$wpcy_root = defined( 'CHINA_YES_PLUGIN_PATH' )
			? rtrim( str_replace( '\\', '/', (string) CHINA_YES_PLUGIN_PATH ), '/' ) . '/'
			: rtrim( str_replace( '\\', '/', dirname( __DIR__, 3 ) ), '/' ) . '/';

		$caller_file = '';
		foreach ( $frames as $frame ) {
			$file = isset( $frame['file'] ) && is_string( $frame['file'] ) ? str_replace( '\\', '/', $frame['file'] ) : '';
			if ( '' === $file ) {
				continue;
			}
			if ( false !== strpos( $file, "eval()'d code" ) ) {
				return false;
			}
			if (
				$file === $wpcy_root . 'src/Services/SiteBinding/ServiceProvisioningModule.php'
				|| $file === $wpcy_root . 'src/Services/SiteBinding/ServiceProvisioningStorageTrait.php'
				|| 1 === preg_match( '#/wp-includes/(?:plugin|class-wp-hook)\.php$#', $file )
				|| 1 === preg_match( '#tests/Unit/(?:Services/SiteBinding/wp-binding-stubs|Rest/wp-rest-stubs(?:-part2)?|Admin/wp-admin-stubs(?:-part2)?)\.php$#', $file )
			) {
				continue;
			}
			$caller_file = $file;
			break;
		}

		if ( '' === $caller_file ) {
			return false;
		}

		if ( 0 === strpos( $caller_file, $wpcy_root . 'src/' ) ) {
			return in_array( $slug, array( 'wp-china-yes', 'wpcy' ), true );
		}

		if ( 0 === strpos( $caller_file, $wpcy_root . 'tests/' ) ) {
			return ChallengeClient::is_test_environment() || class_exists( '\PHPUnit\Framework\TestCase', false );
		}

		$plugin_dir = self::extract_plugin_dir_from_path( $caller_file, $wpcy_root );
		if ( '' === $plugin_dir ) {
			return false;
		}

		return in_array( $plugin_dir, $allowed_dirs, true );
	}

	/**
	 * Extract the top-level plugin directory slug from a normalized caller file path.
	 *
	 * Rejects themes, mu-plugins, uploads, and files outside recognized plugins roots.
	 *
	 * @param string $caller_file Normalized forward-slash file path.
	 * @param string $wpcy_root   Normalized trailing-slash WPCY plugin root.
	 * @return string
	 */
	private static function extract_plugin_dir_from_path( string $caller_file, string $wpcy_root ): string {
		$raw_plugin_dir = defined( 'WP_PLUGIN_DIR' ) ? constant( 'WP_PLUGIN_DIR' ) : null;
		if ( is_string( $raw_plugin_dir ) && '' !== $raw_plugin_dir ) {
			$plugins_root = rtrim( str_replace( '\\', '/', $raw_plugin_dir ), '/' ) . '/';
			if ( 0 === strpos( $caller_file, $plugins_root ) ) {
				$rel   = substr( $caller_file, strlen( $plugins_root ) );
				$slash = strpos( $rel, '/' );
				return false !== $slash ? strtolower( substr( $rel, 0, $slash ) ) : '';
			}
		}

		if ( 1 === preg_match( '#/(?:wp-content|app)/plugins/([A-Za-z0-9._-]+)/#', $caller_file, $matches ) ) {
			return strtolower( $matches[1] );
		}

		$sibling_root = dirname( rtrim( $wpcy_root, '/' ) ) . '/';
		if ( '/plugins/' === substr( $sibling_root, -9 ) && 0 === strpos( $caller_file, $sibling_root ) ) {
			$rel   = substr( $caller_file, strlen( $sibling_root ) );
			$slash = strpos( $rel, '/' );
			return false !== $slash ? strtolower( substr( $rel, 0, $slash ) ) : '';
		}

		return '';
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
	 * Read and unseal the stored service credential strictly for `$slug` (internal storage read).
	 *
	 * Enforces that the decrypted token matches `wpw_{$slug}_*`.
	 *
	 * @param string $slug Exact declared service slug.
	 * @return array{token: string, prefix: string, scopes: list<string>, expires_at: string|null}|null
	 */
	private function read_own_service_credential( string $slug ): ?array {
		if ( ! ServiceProvisioningSanitizer::is_allowed_service_slug( $slug ) || ! $this->is_site_bound() ) {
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

		$expected_prefix = 'wpw_' . $slug . '_';
		if ( 0 !== strpos( $token, $expected_prefix ) ) {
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
	 * Resolve `$source_service`'s own sealed token for wallet redemption ONLY when it holds `redeem` scope.
	 *
	 * Never borrows tokens from any other service; returns null otherwise so the client
	 * falls back to site-credential HMAC-SHA256 headers.
	 *
	 * @param string $source_service Calling plugin slug.
	 * @return string|null
	 */
	private function resolve_redeem_service_token( string $source_service ): ?string {
		$cred = $this->read_own_service_credential( $source_service );
		if ( ! is_array( $cred ) || '' === $cred['token'] ) {
			return null;
		}
		if ( ! in_array( 'redeem', $cred['scopes'], true ) ) {
			return null;
		}

		return $cred['token'];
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
