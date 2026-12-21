<?php
/**
 * Encrypt binding credentials with WordPress auth salt and sodium secretbox.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\SiteBinding;

use WenPai\ChinaYes\Providers\SecretBox;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seals plaintext credentials as Base64 for wpcy_site_identity.binding.credential.
 *
 * Algorithm: SHA-256 of resolved WordPress auth salt (`wp_salt('auth')` or `wp-config.php`
 * `AUTH_KEY`/`AUTH_SALT`/`SECURE_AUTH_*` constants before `pluggable.php` loads) as the
 * secretbox key; fails closed (`null`) in production if no key material exists.
 */
final class CredentialStore {

	/**
	 * Seal a credential. Returns Base64(nonce || ciphertext), or null when sodium/key is unavailable.
	 *
	 * @since 4.0.0
	 *
	 * @param string $plaintext Secret from the license server. Never logged.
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

		return base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- sodium ciphertext encoding required by spec §4.
	}

	/**
	 * Open a stored credential. Returns null on failure or missing key material. Never logs plaintext.
	 *
	 * @since 4.0.0
	 *
	 * @param string $stored Base64 ciphertext from the identity option.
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
	 * Binary 32-byte key from `SecretBox::resolve_auth_salt()`, or null when fail-closed.
	 *
	 * @since 4.0.0
	 *
	 * @return string|null Binary 32-byte key or null.
	 */
	private function key(): ?string {
		$salt = SecretBox::resolve_auth_salt();
		if ( null === $salt ) {
			return null;
		}

		return hash( 'sha256', $salt, true );
	}
}
