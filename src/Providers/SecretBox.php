<?php
/**
 * Sodium secretbox with a purpose-scoped key. Same algorithm as CredentialStore.
 *
 * Resolves WordPress auth salt safely even before `wp-includes/pluggable.php` loads
 * by reading `wp-config.php` auth/salt constants, and fails closed (`null`) in
 * production when no cryptographic key material is configured.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seals plaintext as Base64(nonce || ciphertext). Never logs plaintext.
 */
final class SecretBox {

	/**
	 * Default WordPress `wp-config-sample.php` placeholder phrase that must never be accepted as entropy.
	 *
	 * @since 4.1.1
	 */
	public const WP_PLACEHOLDER_PHRASE = 'put your unique phrase here';

	/**
	 * Key-derivation purpose, e.g. provider:weixiaoduo-mall.
	 *
	 * @var string
	 */
	private string $purpose;

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param string $purpose Non-empty purpose string mixed into the key.
	 */
	public function __construct( string $purpose ) {
		$this->purpose = $purpose;
	}

	/**
	 * Seal a secret. Returns Base64(nonce || ciphertext), or null (fail-closed) when key/sodium is unavailable.
	 *
	 * @since 4.0.0
	 *
	 * @param string $plaintext Secret. Never logged.
	 * @return string|null Null when sodium or auth key material is unavailable.
	 */
	public function seal( string $plaintext ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return null;
		}

		$key = $this->key();
		if ( null === $key ) {
			return null;
		}

		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = sodium_crypto_secretbox( $plaintext, $nonce, $key );

		return base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- sodium ciphertext encoding required by providers.md §2.
	}

	/**
	 * Open a stored secret. Returns null on failure or missing key material. Never logs plaintext.
	 *
	 * @since 4.0.0
	 *
	 * @param string $stored Base64 ciphertext.
	 * @return string|null
	 */
	public function open( string $stored ) {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return null;
		}

		$key = $this->key();
		if ( null === $key ) {
			return null;
		}

		$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- inverse of seal().
		if ( ! is_string( $raw ) ) {
			return null;
		}

		$nonce_size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
		if ( strlen( $raw ) < $nonce_size ) {
			return null;
		}

		$nonce = substr( $raw, 0, $nonce_size );
		$box   = substr( $raw, $nonce_size );
		$plain = sodium_crypto_secretbox_open( $box, $nonce, $key );

		return is_string( $plain ) ? $plain : null;
	}

	/**
	 * Resolve WordPress auth salt safely across both `plugins_loaded` (before `pluggable.php`) and runtime.
	 *
	 * Priority:
	 * 1. `wp_salt( 'auth' )` when `pluggable.php` is loaded and returns non-empty, non-placeholder material.
	 * 2. `AUTH_KEY . AUTH_SALT` from `wp-config.php` (identical to `wp_salt( 'auth' )` output).
	 * 3. Combined non-placeholder `AUTH_KEY` / `SECURE_AUTH_KEY` / `AUTH_SALT` / `SECURE_AUTH_SALT` constants.
	 * 4. `'wpcy-test-salt'` ONLY in explicit unit-test environments (`WPCY_TESTING` or `WP_TESTS_DOMAIN`) when no WP constants exist.
	 * 5. Otherwise `null` (fail-closed in production).
	 *
	 * @since 4.1.1
	 *
	 * @return string|null
	 */
	public static function resolve_auth_salt(): ?string {
		if ( function_exists( 'wp_salt' ) ) {
			$salt = (string) wp_salt( 'auth' );
			if (
				'' !== trim( $salt )
				&& self::WP_PLACEHOLDER_PHRASE !== trim( $salt )
				&& self::WP_PLACEHOLDER_PHRASE . self::WP_PLACEHOLDER_PHRASE !== trim( $salt )
			) {
				return $salt;
			}
		}

		$auth_key  = self::read_wp_secret_constant( 'AUTH_KEY' );
		$auth_salt = self::read_wp_secret_constant( 'AUTH_SALT' );
		if ( '' !== $auth_key && '' !== $auth_salt ) {
			return $auth_key . $auth_salt;
		}

		$parts = array_values(
			array_filter(
				array(
					$auth_key,
					self::read_wp_secret_constant( 'SECURE_AUTH_KEY' ),
					$auth_salt,
					self::read_wp_secret_constant( 'SECURE_AUTH_SALT' ),
				),
				static function ( string $item ): bool {
					return '' !== $item;
				}
			)
		);
		if ( array() !== $parts ) {
			return implode( '|', $parts );
		}

		if ( ( defined( 'WPCY_TESTING' ) && (bool) constant( 'WPCY_TESTING' ) ) || defined( 'WP_TESTS_DOMAIN' ) ) {
			return 'wpcy-test-salt';
		}

		return null;
	}

	/**
	 * Read a `wp-config.php` secret constant, rejecting empty or sample placeholder values.
	 *
	 * @param string $name Constant name.
	 * @return string
	 */
	private static function read_wp_secret_constant( string $name ): string {
		if ( ! defined( $name ) ) {
			return '';
		}
		$value = constant( $name );
		if ( ! is_string( $value ) ) {
			return '';
		}
		$trimmed = trim( $value );
		if ( '' === $trimmed || self::WP_PLACEHOLDER_PHRASE === strtolower( $trimmed ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * 32-byte secretbox key, or null when no valid auth salt is available.
	 *
	 * @since 4.0.0
	 *
	 * @return string|null
	 */
	private function key(): ?string {
		$salt = self::resolve_auth_salt();
		if ( null === $salt ) {
			return null;
		}

		return hash( 'sha256', $salt . '|' . $this->purpose, true );
	}
}
