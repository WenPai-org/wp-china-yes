<?php
/**
 * Self-update package SHA-256 & detached Ed25519 signature verifier (ARCH-STD-2026-15 §2.1).
 *
 * @package WenPai\PluginCore\Updater
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Updater;

use WenPai\PluginCore\Http\SafeHttpClient;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Package digest and Ed25519 signature guard for UpdaterClient.
 */
final class UpdaterIntegrityGuard {

	public const CANONICAL_HEADER = 'WENPAI-RELEASE-SIGNATURE-V1';
	public const TRANSIENT_PREFIX = 'wenpai_upd_int_';

	/**
	 * Instance scalar config: plugin_file, slug, strict.
	 *
	 * @var array{plugin_file: string, slug: string, strict: bool}
	 */
	private array $cfg;

	/**
	 * Trusted Ed25519 public keyring keyed by kid.
	 *
	 * @var array<string, array{public_key: string, not_before: string, not_after: string}>
	 */
	private array $public_keys;

	/**
	 * Safe HTTP downloader.
	 *
	 * @var SafeHttpClient
	 */
	private SafeHttpClient $http_client;

	/**
	 * Verified artifact path & digest between priority 1 and PHP_INT_MAX.
	 *
	 * @var array{path: string, sha256: string}|null
	 */
	private ?array $verified_download = null;

	/**
	 * Temp file path downloaded and owned by this guard.
	 *
	 * @var string
	 */
	private string $own_download = '';

	/**
	 * Constructor.
	 *
	 * @param string               $plugin_file Plugin basename.
	 * @param string               $slug        Plugin slug.
	 * @param SafeHttpClient       $http_client Safe HTTP downloader.
	 * @param array<string, mixed> $options     Optional public_keys, strict_signature.
	 */
	public function __construct( string $plugin_file, string $slug, SafeHttpClient $http_client, array $options = array() ) {
		$strict            = ! empty( $options['strict_signature'] ) || defined( 'WPBRIDGE_SELF_UPDATE_PUBLIC_KEYS' );
		$this->cfg         = array(
			'plugin_file' => $plugin_file,
			'slug'        => $slug,
			'strict'      => $strict,
		);
		$this->http_client = $http_client;
		$this->public_keys = self::resolve_keyring( isset( $options['public_keys'] ) && is_array( $options['public_keys'] ) ? $options['public_keys'] : null, $strict );
	}

	/**
	 * Parse and fail-closed validate `sha256` and `checksum_sha256` fields.
	 *
	 * @param array<string, mixed> $data Update payload for one plugin.
	 * @return array{sha256: string, valid: bool, error: string}
	 */
	public static function parse_sha256_fields( array $data ): array {
		$resolved = '';
		foreach ( array( 'sha256', 'checksum_sha256' ) as $field ) {
			if ( ! array_key_exists( $field, $data ) || null === $data[ $field ] ) {
				continue;
			}
			if ( ! is_string( $data[ $field ] ) ) {
				return self::digest_tuple( '', false, 'malformed_type' );
			}
			$val = strtolower( trim( $data[ $field ] ) );
			if ( '' === $val ) {
				continue;
			}
			if ( 1 !== preg_match( '/^[a-f0-9]{64}$/', $val ) ) {
				return self::digest_tuple( '', false, 'malformed_hex' );
			}
			if ( '' !== $resolved && ! hash_equals( $resolved, $val ) ) {
				return self::digest_tuple( '', false, 'digest_conflict' );
			}
			$resolved = $val;
		}
		return self::digest_tuple( $resolved, true, '' );
	}

	/**
	 * Build canonical `WENPAI-RELEASE-SIGNATURE-V1` message for detached Ed25519 verification.
	 *
	 * @param array<string, mixed> $record Record with slug, version, artifact_file, artifact_size, sha256, artifact_signed_at.
	 * @return string
	 */
	public static function canonical_message( array $record ): string {
		return self::CANONICAL_HEADER . "\n"
			. 'slug:' . (string) ( $record['slug'] ?? '' ) . "\n"
			. 'version:' . (string) ( $record['version'] ?? '' ) . "\n"
			. 'file:' . (string) ( $record['artifact_file'] ?? '' ) . "\n"
			. 'size:' . (int) ( $record['artifact_size'] ?? 0 ) . "\n"
			. 'sha256:' . (string) ( $record['sha256'] ?? '' ) . "\n"
			. 'signed_at:' . (string) ( $record['artifact_signed_at'] ?? '' ) . "\n";
	}

	/**
	 * Validate update metadata during `check_update` and persist integrity record when present.
	 *
	 * @param array<string, mixed> $data        Remote plugin update payload.
	 * @param string               $package_url Validated HTTPS package URL.
	 * @param string               $new_version Validated remote version.
	 * @return array<string, mixed>|null
	 */
	public function validate_and_remember( array $data, string $package_url, string $new_version ): ?array {
		$digest = self::parse_sha256_fields( $data );
		if ( ! $digest['valid'] ) {
			return null;
		}

		$sha256          = $digest['sha256'];
		$sig             = isset( $data['signature'] ) && is_string( $data['signature'] ) ? trim( $data['signature'] ) : '';
		$sig_kid         = isset( $data['signature_kid'] ) && is_string( $data['signature_kid'] ) ? trim( $data['signature_kid'] ) : '';
		$sig_scheme      = isset( $data['signature_scheme'] ) && is_string( $data['signature_scheme'] ) ? strtolower( trim( $data['signature_scheme'] ) ) : ( '' !== $sig ? 'ed25519' : '' );
		$server_required = ! empty( $data['signature_required'] );
		$strict          = $this->cfg['strict'];

		if ( ( $strict && array() === $this->public_keys ) || ( ( $strict || $server_required ) && ( '' === $sig || '' === $sha256 ) ) ) {
			return null;
		}

		$verify_sig = $strict || ( array() !== $this->public_keys && ( $server_required || '' !== $sig || '' !== $sig_kid ) );
		if ( $verify_sig && ( 'ed25519' !== $sig_scheme || ! isset( $this->public_keys[ $sig_kid ] ) || '' === $sha256 ) ) {
			return null;
		}

		$record = array(
			'plugin_file'        => $this->cfg['plugin_file'],
			'slug'               => $this->cfg['slug'],
			'version'            => $new_version,
			'package'            => $package_url,
			'sha256'             => $sha256,
			'signature_required' => $verify_sig,
			'signature_scheme'   => $sig_scheme,
			'signature_kid'      => $sig_kid,
			'signature'          => $sig,
			'artifact_file'      => isset( $data['artifact_file'] ) && is_string( $data['artifact_file'] ) && '' !== trim( $data['artifact_file'] ) ? basename( trim( $data['artifact_file'] ) ) : ( $this->cfg['slug'] . '-' . $new_version . '.zip' ),
			'artifact_size'      => isset( $data['artifact_size'] ) && is_numeric( $data['artifact_size'] ) ? max( 0, (int) $data['artifact_size'] ) : 0,
			'artifact_signed_at' => isset( $data['artifact_signed_at'] ) && is_string( $data['artifact_signed_at'] ) ? trim( $data['artifact_signed_at'] ) : '',
		);

		if ( ( '' !== $sha256 || $verify_sig ) && function_exists( 'set_site_transient' ) ) {
			set_site_transient( $this->record_key( $package_url ), $record, 86400 );
			set_site_transient( $this->latest_key(), $record, 86400 );
		}
		return $record;
	}

	/**
	 * Hook callback (`upgrader_pre_download`, priority 1): download & verify SHA-256 + Ed25519 + ZIP safety.
	 *
	 * @param mixed $reply      Prior filter reply.
	 * @param mixed $package    Package URL.
	 * @param mixed $upgrader   WP_Upgrader instance.
	 * @param mixed $hook_extra Upgrade context array.
	 * @return mixed
	 */
	public function enforce_pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		$this->verified_download = null;
		$this->own_download      = '';

		if ( ! is_string( $package ) || ! $this->matches_self_upgrade( $package, $hook_extra ) || is_wp_error( $reply ) ) {
			return $reply;
		}

		$record = $this->load_record( $package );
		if ( null === $record ) {
			return $this->cfg['strict']
				? new \WP_Error( 'wenpai_updater_missing_integrity', '严格验签模式下缺少更新包完整性记录，已拒绝安装。' )
				: $reply;
		}
		if ( '' === $record['sha256'] && empty( $record['signature_required'] ) ) {
			return $reply;
		}

		if ( false === $reply ) {
			$downloaded = $this->http_client->download( $package, 300, array( 'allow_render_phase' => true ) );
			if ( is_wp_error( $downloaded ) ) {
				return $downloaded;
			}
			$file               = $downloaded;
			$this->own_download = $downloaded;
		} elseif ( is_string( $reply ) && '' !== $reply && ! is_link( $reply ) && is_file( $reply ) ) {
			$file = $reply;
		} else {
			return new \WP_Error( 'wenpai_updater_unverifiable_file', '更新包下载路径无效或为符号链接，已中止安装。' );
		}

		$check = $this->verify_local_artifact( $file, $record );
		if ( is_wp_error( $check ) ) {
			$this->cleanup_own_file( $file );
			return $check;
		}

		$this->verified_download = array(
			'path'   => $file,
			'sha256' => strtolower( (string) hash_file( 'sha256', $file ) ),
		);
		return $file;
	}

	/**
	 * Hook callback (`upgrader_pre_download`, priority PHP_INT_MAX): ensure verified file was not swapped or mutated.
	 *
	 * @param mixed $reply      Download path or WP_Error.
	 * @param mixed $package    Package URL.
	 * @param mixed $upgrader   WP_Upgrader instance.
	 * @param mixed $hook_extra Upgrade context.
	 * @return mixed
	 */
	public function verify_final_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		unset( $upgrader );
		$verified                = $this->verified_download;
		$this->verified_download = null;

		if ( null === $verified || ! is_string( $package ) || ! $this->matches_self_upgrade( $package, $hook_extra ) ) {
			$this->own_download = '';
			return $reply;
		}
		if ( is_wp_error( $reply ) ) {
			$this->cleanup_own_file( $verified['path'] );
			return $reply;
		}

		$unchanged = is_string( $reply ) && $reply === $verified['path'] && ! is_link( $reply ) && is_file( $reply )
			&& hash_equals( $verified['sha256'], strtolower( (string) hash_file( 'sha256', $reply ) ) );

		if ( ! $unchanged ) {
			$this->cleanup_own_file( $verified['path'] );
			return new \WP_Error( 'wenpai_updater_package_tampered', '更新包在验签后被替换或篡改，已中止安装。' );
		}
		$this->own_download = '';
		return $reply;
	}

	/**
	 * Verify a local file against SHA-256, detached Ed25519 signature, and ZIP traversal rules.
	 *
	 * @param string               $file   Local file path.
	 * @param array<string, mixed> $record Expected integrity metadata.
	 * @return true|\WP_Error
	 */
	public function verify_local_artifact( string $file, array $record ) {
		if ( '' === $file || is_link( $file ) || ! is_file( $file ) ) {
			return new \WP_Error( 'wenpai_updater_invalid_file', '更新包文件不存在或为符号链接。' );
		}

		$actual_sha = strtolower( (string) hash_file( 'sha256', $file ) );
		if ( '' !== (string) $record['sha256'] && ! hash_equals( (string) $record['sha256'], $actual_sha ) ) {
			return new \WP_Error( 'wenpai_updater_sha256_mismatch', '更新包 SHA-256 摘要校验失败，已中止安装。' );
		}

		if ( $this->cfg['strict'] || ! empty( $record['signature_required'] ) ) {
			$expected_size = (int) ( $record['artifact_size'] ?? 0 );
			$actual_size   = filesize( $file );
			if ( $expected_size > 0 && ( ! is_int( $actual_size ) || $actual_size !== $expected_size ) ) {
				return new \WP_Error( 'wenpai_updater_size_mismatch', '更新包字节大小与签名记录不一致。' );
			}
			if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
				return new \WP_Error( 'wenpai_updater_sodium_missing', '当前 PHP 缺少 ext-sodium，无法验证 Ed25519 更新签名。' );
			}

			$kid = (string) ( $record['signature_kid'] ?? '' );
			if ( '' === $kid || ! isset( $this->public_keys[ $kid ] ) ) {
				return new \WP_Error( 'wenpai_updater_untrusted_kid', '更新包签名密钥 ID 未受信任。' );
			}

			$pub = UpdaterInfoFormatter::decode_base64_flexible( $this->public_keys[ $kid ]['public_key'] );
			$sig = UpdaterInfoFormatter::decode_base64_flexible( (string) ( $record['signature'] ?? '' ) );
			if ( ! is_string( $pub ) || 32 !== strlen( $pub ) || ! is_string( $sig ) || 64 !== strlen( $sig ) ) {
				return new \WP_Error( 'wenpai_updater_invalid_signature', '更新包 Ed25519 签名或公钥长度无效。' );
			}

			$record['sha256'] = $actual_sha;
			if ( ! sodium_crypto_sign_verify_detached( $sig, self::canonical_message( $record ), $pub ) ) {
				return new \WP_Error( 'wenpai_updater_signature_mismatch', '更新包 Ed25519 数字签名校验未通过，已中止安装。' );
			}
		}

		return UpdaterInfoFormatter::verify_zip_safety( $file );
	}

	/**
	 * Flush stored integrity transients for this plugin.
	 *
	 * @return void
	 */
	public function flush(): void {
		if ( ! function_exists( 'get_site_transient' ) || ! function_exists( 'delete_site_transient' ) ) {
			return;
		}
		$latest = get_site_transient( $this->latest_key() );
		if ( is_array( $latest ) && ! empty( $latest['package'] ) ) {
			delete_site_transient( $this->record_key( (string) $latest['package'] ) );
		}
		delete_site_transient( $this->latest_key() );
	}

	/**
	 * Build digest result tuple.
	 *
	 * @param string $sha256 Resolved digest.
	 * @param bool   $valid  Valid flag.
	 * @param string $error  Error code.
	 * @return array{sha256: string, valid: bool, error: string}
	 */
	private static function digest_tuple( string $sha256, bool $valid, string $error ): array {
		return array(
			'sha256' => $sha256,
			'valid'  => $valid,
			'error'  => $error,
		);
	}

	/**
	 * Resolve normalized Ed25519 keyring from options or deployment constants.
	 *
	 * @param array<string, mixed>|null $explicit Explicit keyring from options.
	 * @param bool                      $strict   Whether strict self-update mode is active.
	 * @return array<string, array{public_key: string, not_before: string, not_after: string}>
	 */
	private static function resolve_keyring( ?array $explicit, bool $strict ): array {
		$raw = $explicit;
		if ( null === $raw ) {
			if ( defined( 'WPBRIDGE_SELF_UPDATE_PUBLIC_KEYS' ) && is_array( constant( 'WPBRIDGE_SELF_UPDATE_PUBLIC_KEYS' ) ) ) {
				$raw = constant( 'WPBRIDGE_SELF_UPDATE_PUBLIC_KEYS' );
			} elseif ( defined( 'WENPAI_UPDATER_PUBLIC_KEYS' ) && is_array( constant( 'WENPAI_UPDATER_PUBLIC_KEYS' ) ) ) {
				$raw = constant( 'WENPAI_UPDATER_PUBLIC_KEYS' );
			} elseif ( ! $strict && defined( 'WPBRIDGE_ARTIFACT_PUBLIC_KEYS' ) && is_array( constant( 'WPBRIDGE_ARTIFACT_PUBLIC_KEYS' ) ) ) {
				$raw = constant( 'WPBRIDGE_ARTIFACT_PUBLIC_KEYS' );
			}
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$ring = array();
		foreach ( $raw as $kid => $entry ) {
			$pub = is_array( $entry ) ? ( isset( $entry['public_key'] ) ? $entry['public_key'] : '' ) : $entry;
			if ( is_string( $kid ) && '' !== trim( $kid ) && is_string( $pub ) ) {
				$decoded = UpdaterInfoFormatter::decode_base64_flexible( $pub );
				if ( is_string( $decoded ) && 32 === strlen( $decoded ) ) {
					$ring[ trim( $kid ) ] = array(
						'public_key' => trim( $pub ),
						'not_before' => is_array( $entry ) && isset( $entry['not_before'] ) ? (string) $entry['not_before'] : '',
						'not_after'  => is_array( $entry ) && isset( $entry['not_after'] ) ? (string) $entry['not_after'] : '',
					);
				}
			}
		}
		return $ring;
	}

	/**
	 * Determine whether `upgrader_pre_download` pertains to this plugin.
	 *
	 * @param string $package    Package URL.
	 * @param mixed  $hook_extra Upgrade context.
	 * @return bool
	 */
	private function matches_self_upgrade( string $package, $hook_extra ): bool {
		if ( is_array( $hook_extra ) && isset( $hook_extra['plugin'] ) && is_string( $hook_extra['plugin'] ) ) {
			return $hook_extra['plugin'] === $this->cfg['plugin_file'];
		}
		if ( is_array( $hook_extra ) && isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) && array() !== $hook_extra['plugins'] ) {
			return array( $this->cfg['plugin_file'] ) === array_values( $hook_extra['plugins'] );
		}
		return null !== $this->load_record( $package );
	}

	/**
	 * Load remembered integrity record by package URL or latest plugin record.
	 *
	 * @param string $package Package URL.
	 * @return array<string, mixed>|null
	 */
	private function load_record( string $package ): ?array {
		if ( ! function_exists( 'get_site_transient' ) ) {
			return null;
		}
		$rec = get_site_transient( $this->record_key( $package ) );
		if ( is_array( $rec ) && ( $rec['plugin_file'] ?? '' ) === $this->cfg['plugin_file'] ) {
			return $rec;
		}
		$latest = get_site_transient( $this->latest_key() );
		return ( is_array( $latest ) && ( $latest['package'] ?? '' ) === $package ) ? $latest : null;
	}

	/**
	 * Delete owned temporary file safely (never deletes caller-supplied files or symlinks).
	 *
	 * @param string $path Candidate file path.
	 * @return void
	 */
	private function cleanup_own_file( string $path ): void {
		if ( '' !== $this->own_download && $path === $this->own_download && ! is_link( $this->own_download ) && is_file( $this->own_download ) ) {
			if ( function_exists( 'wp_delete_file' ) ) {
				wp_delete_file( $this->own_download );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Offline CLI fallback when wp_delete_file is absent.
				unlink( $this->own_download );
			}
		}
		$this->own_download = '';
	}

	/**
	 * Transient key for a specific package URL.
	 *
	 * @param string $package Package URL.
	 * @return string
	 */
	private function record_key( string $package ): string {
		return self::TRANSIENT_PREFIX . substr( hash( 'sha256', $this->cfg['plugin_file'] . '|' . $package ), 0, 20 );
	}

	/**
	 * Transient key for this plugin's latest integrity record.
	 *
	 * @return string
	 */
	private function latest_key(): string {
		return self::TRANSIENT_PREFIX . 'lat_' . substr( md5( $this->cfg['plugin_file'] ), 0, 16 );
	}
}
