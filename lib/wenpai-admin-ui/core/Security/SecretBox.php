<?php
/**
 * Purpose-isolated authenticated encryption (Sodium secretbox primary, OpenSSL AES-256-GCM fallback).
 *
 * Fails closed (`null`) when cryptographic extensions or WordPress auth salt
 * material are unavailable; never falls back to hardcoded test salts or plaintext.
 *
 * @package WenPai\PluginCore\Security
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Security;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Purpose-isolated symmetric authenticated encryption box.
 */
final class SecretBox {

	public const PREFIX_SODIUM         = 'v1:sodium:';
	public const PREFIX_OPENSSL        = 'v1:openssl:';
	public const WP_PLACEHOLDER_PHRASE = 'put your unique phrase here';

	private const OPENSSL_CIPHER = 'aes-256-gcm';
	private const GCM_IV_BYTES   = 12;
	private const GCM_TAG_BYTES  = 16;

	/**
	 * Key-derivation purpose identifier.
	 *
	 * @var string
	 */
	private string $purpose;

	/**
	 * Optional downgrade logger fn(string $level, string $msg): void.
	 *
	 * @var callable|null
	 */
	private $logger;

	/**
	 * Whether OpenSSL downgrade warning has already been emitted.
	 *
	 * @var bool
	 */
	private bool $warned_downgrade = false;

	/**
	 * Unit-test-only driver override ('sodium'|'openssl'|'none'|null).
	 *
	 * @var string|null
	 */
	private static ?string $test_driver = null;

	/**
	 * Constructor.
	 *
	 * @param string        $purpose Key-derivation purpose identifier.
	 * @param callable|null $logger  Optional logger for OpenSSL fallback notice.
	 */
	public function __construct( string $purpose, $logger = null ) {
		$this->purpose = trim( $purpose );
		$this->logger  = is_callable( $logger ) ? $logger : null;
	}

	/**
	 * Override active crypto driver strictly during offline unit tests.
	 *
	 * @param string|null $driver Driver name ('sodium', 'openssl', 'none') or null to reset.
	 * @return void
	 */
	public static function set_test_driver( ?string $driver ): void {
		if ( ! defined( 'WENPAI_CORE_UNIT_TEST' ) || ! WENPAI_CORE_UNIT_TEST ) {
			return;
		}
		if ( null === $driver || in_array( $driver, array( 'sodium', 'openssl', 'none' ), true ) ) {
			self::$test_driver = $driver;
		}
	}

	/**
	 * Return currently active encryption backend: 'sodium', 'openssl', or 'none'.
	 *
	 * @return string
	 */
	public static function active_driver(): string {
		if ( defined( 'WENPAI_CORE_UNIT_TEST' ) && WENPAI_CORE_UNIT_TEST && null !== self::$test_driver ) {
			return self::$test_driver;
		}
		if ( self::has_sodium() ) {
			return 'sodium';
		}
		return self::has_openssl_gcm() ? 'openssl' : 'none';
	}

	/**
	 * Encrypt plaintext into a purpose-bound authenticated token, or null on failure.
	 *
	 * @param string $plaintext Secret value (never logged).
	 * @return string|null
	 */
	public function seal( string $plaintext ): ?string {
		$key = '' !== $this->purpose ? $this->derive_key() : null;
		if ( null === $key ) {
			return null;
		}

		$driver = self::active_driver();
		try {
			if ( 'sodium' === $driver && self::has_sodium() ) {
				$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
				$box   = sodium_crypto_secretbox( $plaintext, $nonce, $key );
				return self::PREFIX_SODIUM . base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext serialization.
			}
			if ( 'openssl' === $driver && self::has_openssl_gcm() ) {
				$this->emit_downgrade_warning();
				$iv  = random_bytes( self::GCM_IV_BYTES );
				$tag = '';
				$ct  = openssl_encrypt( $plaintext, self::OPENSSL_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, 'wenpai-secretbox-v1|' . $this->purpose, self::GCM_TAG_BYTES );
				if ( ! is_string( $ct ) || self::GCM_TAG_BYTES !== strlen( $tag ) ) {
					return null;
				}
				return self::PREFIX_OPENSSL . base64_encode( $iv . $tag . $ct ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext serialization.
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return null;
	}

	/**
	 * Decrypt a stored token ('v1:sodium:', 'v1:openssl:', or legacy WPCY unprefixed sodium base64).
	 *
	 * @param string $stored Stored ciphertext string.
	 * @return string|null
	 */
	public function open( string $stored ): ?string {
		$key = ( '' !== $this->purpose && '' !== $stored && 'none' !== self::active_driver() ) ? $this->derive_key() : null;
		if ( null === $key ) {
			return null;
		}

		try {
			if ( 0 === strpos( $stored, self::PREFIX_SODIUM ) ) {
				return self::has_sodium() ? $this->open_sodium_raw( substr( $stored, strlen( self::PREFIX_SODIUM ) ), $key ) : null;
			}
			if ( 0 === strpos( $stored, self::PREFIX_OPENSSL ) ) {
				if ( ! self::has_openssl_gcm() ) {
					return null;
				}
				$raw     = base64_decode( substr( $stored, strlen( self::PREFIX_OPENSSL ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary ciphertext deserialization.
				$min_len = self::GCM_IV_BYTES + self::GCM_TAG_BYTES;
				if ( ! is_string( $raw ) || strlen( $raw ) < $min_len ) {
					return null;
				}
				$iv    = substr( $raw, 0, self::GCM_IV_BYTES );
				$tag   = substr( $raw, self::GCM_IV_BYTES, self::GCM_TAG_BYTES );
				$plain = openssl_decrypt( substr( $raw, $min_len ), self::OPENSSL_CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, 'wenpai-secretbox-v1|' . $this->purpose );
				return is_string( $plain ) ? $plain : null;
			}
			return self::has_sodium() ? $this->open_sodium_raw( $stored, $key ) : null;
		} catch ( \Throwable $e ) {
			unset( $e );
			return null;
		}
	}

	/**
	 * Resolve WordPress auth salt safely across plugins_loaded and runtime; returns null when unconfigured.
	 *
	 * @return string|null
	 */
	public static function resolve_auth_salt(): ?string {
		if ( function_exists( 'wp_salt' ) ) {
			$salt    = (string) wp_salt( 'auth' );
			$trimmed = strtolower( trim( $salt ) );
			if ( '' !== $trimmed && self::WP_PLACEHOLDER_PHRASE !== $trimmed && self::WP_PLACEHOLDER_PHRASE . self::WP_PLACEHOLDER_PHRASE !== $trimmed ) {
				return $salt;
			}
		}

		$auth_key  = self::read_secret_constant( 'AUTH_KEY' );
		$auth_salt = self::read_secret_constant( 'AUTH_SALT' );
		if ( '' !== $auth_key && '' !== $auth_salt ) {
			return $auth_key . $auth_salt;
		}

		$parts = array_values(
			array_filter(
				array(
					$auth_key,
					self::read_secret_constant( 'SECURE_AUTH_KEY' ),
					$auth_salt,
					self::read_secret_constant( 'SECURE_AUTH_SALT' ),
				),
				static function ( string $item ): bool {
					return '' !== $item;
				}
			)
		);
		return array() !== $parts ? implode( '|', $parts ) : null;
	}

	/**
	 * Read a non-empty, non-placeholder wp-config.php secret constant.
	 *
	 * @param string $name Constant name.
	 * @return string
	 */
	private static function read_secret_constant( string $name ): string {
		if ( ! defined( $name ) || ! is_string( constant( $name ) ) ) {
			return '';
		}
		$val     = (string) constant( $name );
		$trimmed = trim( $val );
		return ( '' === $trimmed || self::WP_PLACEHOLDER_PHRASE === strtolower( $trimmed ) ) ? '' : $val;
	}

	/**
	 * Open raw base64(nonce || sodium_box) payload.
	 *
	 * @param string $encoded Base64 string.
	 * @param string $key     32-byte key.
	 * @return string|null
	 */
	private function open_sodium_raw( string $encoded, string $key ): ?string {
		$raw       = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary ciphertext deserialization.
		$min_bytes = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;
		if ( ! is_string( $raw ) || strlen( $raw ) < $min_bytes ) {
			return null;
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, $key );
		return is_string( $plain ) ? $plain : null;
	}

	/**
	 * Derive 32-byte purpose-isolated key.
	 *
	 * @return string|null
	 */
	private function derive_key(): ?string {
		$salt = self::resolve_auth_salt();
		return null !== $salt ? hash( 'sha256', $salt . '|' . $this->purpose, true ) : null;
	}

	/**
	 * Emit OpenSSL downgrade warning at most once per instance.
	 *
	 * @return void
	 */
	private function emit_downgrade_warning(): void {
		if ( ! $this->warned_downgrade ) {
			$this->warned_downgrade = true;
			if ( null !== $this->logger ) {
				call_user_func( $this->logger, 'warning', 'WenPai PluginCore SecretBox degraded to OpenSSL AES-256-GCM because ext-sodium is unavailable.' );
			}
		}
	}

	/**
	 * Whether Sodium secretbox functions are available.
	 *
	 * @return bool
	 */
	private static function has_sodium(): bool {
		return function_exists( 'sodium_crypto_secretbox' ) && function_exists( 'sodium_crypto_secretbox_open' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) && defined( 'SODIUM_CRYPTO_SECRETBOX_MACBYTES' );
	}

	/**
	 * Whether OpenSSL AES-256-GCM is available.
	 *
	 * @return bool
	 */
	private static function has_openssl_gcm(): bool {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'openssl_decrypt' ) && function_exists( 'openssl_get_cipher_methods' ) && in_array( self::OPENSSL_CIPHER, openssl_get_cipher_methods(), true );
	}
}
