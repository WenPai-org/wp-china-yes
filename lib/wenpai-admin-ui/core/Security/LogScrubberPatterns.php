<?php
/**
 * Regex masking rules, credential pattern matchers, and path sanitization for LogScrubber.
 *
 * @package WenPai\PluginCore\Security
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Security;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Stateless pattern redaction helpers for LogScrubber.
 */
final class LogScrubberPatterns {

	public const MIN_KNOWN_SECRET_LEN = 6;
	public const CUT_TOKEN_BYTES      = '#$%&*+-./0123456789:=@ABCDEFGHIJKLMNOPQRSTUVWXYZ\\^_`abcdefghijklmnopqrstuvwxyz|~';

	/**
	 * Replace caller-supplied known secret literals in descending length order.
	 *
	 * @param string             $text          Input text.
	 * @param array<int, string> $known_secrets Known secret values.
	 * @param string             $mask          Mask token.
	 * @return string
	 */
	public static function replace_known_secrets( string $text, array $known_secrets, string $mask ): string {
		if ( '' === $text || array() === $known_secrets ) {
			return $text;
		}

		$filtered = array();
		foreach ( $known_secrets as $secret ) {
			if ( is_string( $secret ) && strlen( trim( $secret ) ) >= self::MIN_KNOWN_SECRET_LEN ) {
				$filtered[] = trim( $secret );
			}
		}
		if ( array() === $filtered ) {
			return $text;
		}

		usort(
			$filtered,
			static function ( string $a, string $b ): int {
				return strlen( $b ) <=> strlen( $a );
			}
		);

		foreach ( $filtered as $secret ) {
			$text = str_replace( $secret, $mask, $text );
		}
		return $text;
	}

	/**
	 * Run full regex masking pipeline over arbitrary text.
	 *
	 * @param string $text Input text.
	 * @param string $mask Replacement mask ('***').
	 * @return string
	 */
	public static function apply_all( string $text, string $mask = '***' ): string {
		if ( '' === $text ) {
			return '';
		}

		$text = self::strip_controls( $text );
		$text = self::rx( '#\b([a-z][a-z0-9+.-]*://)[^\s/?\#@]+@#i', '$1' . $mask . '@', $text );

		$token_patterns = array(
			'/\bWP(?:[\s\-_]|[\x{2013}\x{2014}\x{FF0D}]){0,4}(?:CASH|GIFT|PROMO)(?:(?:[\s\-_]|[\x{2013}\x{2014}\x{FF0D}]){0,4}[A-Z0-9]){8,16}\b/iu' => 'WP-' . $mask,
			'/\bwpw_[a-z0-9][a-z0-9_-]*_[A-Za-z0-9_-]{4,}\b/i' => 'wpw_' . $mask,
			'/\bwmc_[A-Za-z0-9_-]{6,}\b/i'         => 'wmc_' . $mask,
			'/\bsk-(?:proj-)?[A-Za-z0-9_-]{6,}\b/' => 'sk-' . $mask,
			'#\bbce-v3/[A-Za-z0-9._~+/=-]+#'       => 'bce-v3/' . $mask,
		);
		foreach ( $token_patterns as $pattern => $replacement ) {
			$text = self::rx( $pattern, $replacement, $text );
		}

		$text = self::rx( '/(\b(?:Bearer|Basic)\s+)[A-Za-z0-9._~+\/=-]+/i', '$1' . $mask, $text );
		$text = self::rx(
			'/([?&](?:api_key|apikey|api-key|license_key|access_token|refresh_token|service_token|site_credential|card_code|secret|password|passwd|pwd|token|key|code|sig|signature)=)[^&#\s"\'<>]+/i',
			'$1' . $mask,
			$text
		);
		$text = self::rx(
			'/("(?:api_key|apikey|license_key|access_token|refresh_token|service_token|site_credential|card_code|secret|password|passwd|pwd|token|credential|authorization|signature)"\s*:\s*")[^"]*(")/i',
			'$1' . $mask . '$2',
			$text
		);
		$text = self::rx(
			'/(\b(?:api_key|apikey|license_key|access_token|refresh_token|service_token|site_credential|card_code|secret|password|passwd|pwd|token|credential)\s*[=:]\s*)([^\s,;"\'&<>]+)/i',
			'$1' . $mask,
			$text
		);

		$text    = self::rx( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $mask . '@' . $mask, $text );
		$ipv6_rx = '/(?<![:\w])(?:(?:[0-9a-f]{1,4}:){7}[0-9a-f]{1,4}|(?:[0-9a-f]{1,4}:){1,7}:(?:[0-9a-f]{1,4}(?::[0-9a-f]{1,4}){0,5})?|::(?:ffff:)?(?:\d{1,3}\.){3}\d{1,3}|::[0-9a-f]{1,4}(?::[0-9a-f]{1,4}){0,6})(?![:\w])/i';
		$text    = self::rx( $ipv6_rx, $mask, $text );
		$text    = self::rx( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', $mask, $text );

		$text = self::sanitize_paths( $text );
		$text = self::rx( '/\b[0-9a-f]{32,}\b/i', $mask, $text );

		$high = preg_replace_callback(
			'#(?<![\w\\\\/.-])[A-Za-z0-9+/_-]{32,}={0,2}#',
			static function ( array $m ) use ( $mask ): string {
				return self::is_high_entropy_key( $m[0] ) ? $mask : $m[0];
			},
			$text
		);

		return is_string( $high ) ? $high : $text;
	}

	/**
	 * Normalize control characters and bidi overrides to single spaces.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	public static function strip_controls( string $text ): string {
		$clean = preg_replace( '/[\p{Cc}\p{Zl}\p{Zp}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $text );
		if ( ! is_string( $clean ) ) {
			$clean = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text );
		}
		return is_string( $clean ) ? trim( $clean ) : '';
	}

	/**
	 * Collapse absolute Unix and Windows filesystem paths to non-sensitive relative form.
	 *
	 * @param string $text Text without control characters.
	 * @return string
	 */
	public static function sanitize_paths( string $text ): string {
		if ( defined( 'ABSPATH' ) && '' !== (string) ABSPATH ) {
			$abs  = rtrim( str_replace( '\\', '/', (string) ABSPATH ), '/' ) . '/';
			$text = str_replace( array( $abs, str_replace( '/', '\\', $abs ) ), '', $text );
		}

		$collapsed = preg_replace_callback(
			'#(?<![:\w])/(?:Users|home|var|srv|opt|etc|tmp|private|usr|mnt|Volumes)(?:/[^\s:\'"<>()\[\],;]+)+#',
			static function ( array $m ): string {
				$pos = strpos( $m[0], '/wp-content/' );
				return false !== $pos ? substr( $m[0], $pos + 1 ) : basename( $m[0] );
			},
			$text
		);
		if ( is_string( $collapsed ) ) {
			$text = $collapsed;
		}

		// Strip drive-prefixed Windows directory paths down to the leaf filename.
		$win = preg_replace_callback(
			'#\b[A-Za-z]:\\\\(?:[^\s:\'"<>()\[\],;\\\\]+\\\\)+[^\s:\'"<>()\[\],;\\\\]+#',
			static function ( array $m ): string {
				return basename( str_replace( '\\', '/', $m[0] ) );
			},
			$text
		);

		return is_string( $win ) ? $win : $text;
	}

	/**
	 * Convert an absolute file path to a short relative path for exception reporting.
	 *
	 * @param string $file File path from Throwable::getFile().
	 * @return string
	 */
	public static function relative_file( string $file ): string {
		$norm = str_replace( '\\', '/', $file );
		$pos  = strpos( $norm, '/wp-content/' );
		if ( false !== $pos ) {
			return substr( $norm, $pos + 1 );
		}
		$core_root = rtrim( str_replace( '\\', '/', dirname( __DIR__, 2 ) ), '/' ) . '/';
		return 0 === strpos( $norm, $core_root ) ? substr( $norm, strlen( $core_root ) ) : basename( $norm );
	}

	/**
	 * Determine whether a 32+ char token run looks like a secret key rather than a plain word.
	 *
	 * @param string $run Candidate run.
	 * @return bool
	 */
	private static function is_high_entropy_key( string $run ): bool {
		return strlen( $run ) >= 32 && false !== strpbrk( $run, '0123456789' );
	}

	/**
	 * Safe preg_replace wrapper.
	 *
	 * @param string $pattern     Regex pattern.
	 * @param string $replacement Replacement string.
	 * @param string $subject     Input string.
	 * @return string
	 */
	private static function rx( string $pattern, string $replacement, string $subject ): string {
		$out = preg_replace( $pattern, $replacement, $subject );
		return is_string( $out ) ? $out : $subject;
	}
}
