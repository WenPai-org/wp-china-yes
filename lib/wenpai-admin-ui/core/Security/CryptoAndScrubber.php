<?php
/**
 * Unified Security & Log Redaction Facade (ARCH-STD-2026-15 §2.6).
 *
 * Combines purpose-isolated SecretBox, bounded LogScrubber, and irreversible
 * HMAC-SHA256 key fingerprinting.
 *
 * @package WenPai\PluginCore\Security
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Security;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Static facade for SecretBox, LogScrubber, and secret fingerprinting.
 */
final class CryptoAndScrubber {

	/**
	 * Shared stateless LogScrubber singleton.
	 *
	 * @var LogScrubber|null
	 */
	private static ?LogScrubber $scrubber = null;

	/**
	 * Compute an irreversible 12-hex-char HMAC-SHA256 key fingerprint (aligned with WPMind Secrets).
	 *
	 * @param string $secret  Raw secret string.
	 * @param string $purpose Optional purpose domain.
	 * @return string Empty string when secret or auth salt is unavailable.
	 */
	public static function fingerprint( string $secret, string $purpose = 'default' ): string {
		if ( '' === $secret ) {
			return '';
		}
		$salt = SecretBox::resolve_auth_salt();
		if ( null === $salt ) {
			return '';
		}
		$mac_key = 'default' === $purpose ? $salt : ( $salt . '|' . $purpose );
		return substr( hash_hmac( 'sha256', $secret, $mac_key ), 0, 12 );
	}

	/**
	 * Create a purpose-isolated SecretBox instance.
	 *
	 * @param string        $purpose Key-derivation purpose identifier.
	 * @param callable|null $logger  Optional downgrade logger callback.
	 * @return SecretBox
	 */
	public static function box( string $purpose, $logger = null ): SecretBox {
		return new SecretBox( $purpose, $logger );
	}

	/**
	 * Scrub sensitive tokens, card codes, PII, and paths from text (300B bounded).
	 *
	 * @param string             $text          Raw text.
	 * @param array<int, string> $known_secrets Optional known secret originals.
	 * @return string
	 */
	public static function scrub_text( string $text, array $known_secrets = array() ): string {
		return self::scrubber()->scrub( $text, $known_secrets );
	}

	/**
	 * Redact sensitive tokens and PII without applying the 300B log length cap.
	 *
	 * @param string             $text          Raw text.
	 * @param array<int, string> $known_secrets Optional known secret originals.
	 * @return string
	 */
	public static function redact_text( string $text, array $known_secrets = array() ): string {
		return self::scrubber()->redact( $text, $known_secrets );
	}

	/**
	 * Return shared LogScrubber instance.
	 *
	 * @return LogScrubber
	 */
	public static function scrubber(): LogScrubber {
		if ( null === self::$scrubber ) {
			self::$scrubber = new LogScrubber();
		}
		return self::$scrubber;
	}
}
