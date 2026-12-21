<?php
/**
 * Bounded, UTF-8-safe log and error message credential scrubber.
 *
 * Ensures secrets, recharge card codes, service tokens, emails, IPs, and
 * server paths are scrubbed without unbounded regex cost or half-cut secrets
 * at truncation boundaries.
 *
 * @package WenPai\PluginCore\Security
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Security;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Bounded credential and PII scrubber for logs, exceptions, and error payloads.
 */
final class LogScrubber {

	public const MASK             = '***';
	public const DEFAULT_MAX_BYTE = 300;
	public const MIN_SCAN_WINDOW  = 1200;

	/**
	 * Scrub arbitrary text with bounded scan window and UTF-8 safe output cap.
	 *
	 * 1. Replace known secrets (>= 6 bytes, longest-first).
	 * 2. Cap raw scan input to max(1200, 4 * $max_bytes) bytes, dropping any
	 *    half-cut trailing ASCII token so partial secrets cannot survive.
	 * 3. Apply full regex masking pipeline.
	 * 4. Truncate UTF-8 safely to $max_bytes, drop any split token at the
	 *    output cut, and re-run masking once more so zero half-secrets remain.
	 *
	 * @param string             $text          Input text.
	 * @param array<int, string> $known_secrets Optional known secret originals.
	 * @param int                $max_bytes     Maximum UTF-8 byte budget (default 300).
	 * @return string
	 */
	public function scrub( string $text, array $known_secrets = array(), int $max_bytes = self::DEFAULT_MAX_BYTE ): string {
		if ( '' === $text ) {
			return '';
		}

		$max_bytes   = max( 32, $max_bytes );
		$scan_window = max( self::MIN_SCAN_WINDOW, $max_bytes * 4 );

		$text      = LogScrubberPatterns::replace_known_secrets( $text, $known_secrets, self::MASK );
		$truncated = strlen( $text ) > $scan_window;

		if ( $truncated ) {
			$text = $this->cut_token_safe( $text, $scan_window );
		}

		$masked = LogScrubberPatterns::apply_all( $text, self::MASK );
		if ( ! $truncated && strlen( $masked ) <= $max_bytes ) {
			return $masked;
		}
		if ( strlen( $masked ) <= $max_bytes ) {
			return rtrim( $masked ) . '…';
		}

		$cut    = $this->cut_token_safe( $masked, $max_bytes );
		$masked = LogScrubberPatterns::apply_all( $cut, self::MASK );
		if ( strlen( $masked ) > $max_bytes ) {
			$masked = $this->utf8_cut( $masked, $max_bytes );
		}

		return rtrim( $masked ) . '…';
	}

	/**
	 * Redact all secrets and PII without applying the 300-byte log truncation cap.
	 *
	 * @param string             $text          Input text.
	 * @param array<int, string> $known_secrets Optional known secret originals.
	 * @return string
	 */
	public function redact( string $text, array $known_secrets = array() ): string {
		if ( '' === $text ) {
			return '';
		}
		$text = LogScrubberPatterns::replace_known_secrets( $text, $known_secrets, self::MASK );
		return LogScrubberPatterns::apply_all( $text, self::MASK );
	}

	/**
	 * Redact a Throwable (or exception array/string) into class, scrubbed message,
	 * and relative file:line, completely discarding stack traces and call arguments.
	 *
	 * @param mixed $throwable Throwable instance, array, or string.
	 * @return array{class: string, message: string, location: string}
	 */
	public function redact_exception( $throwable ): array {
		if ( $throwable instanceof \Throwable ) {
			$location = LogScrubberPatterns::relative_file( $throwable->getFile() ) . ':' . $throwable->getLine();
			return array(
				'class'    => get_class( $throwable ),
				'message'  => $this->scrub( $throwable->getMessage() ),
				'location' => $location,
			);
		}

		if ( is_array( $throwable ) ) {
			$class    = isset( $throwable['class'] ) && is_string( $throwable['class'] ) ? $throwable['class'] : '';
			$message  = isset( $throwable['message'] ) && is_string( $throwable['message'] ) ? $this->scrub( $throwable['message'] ) : '';
			$location = isset( $throwable['location'] ) && is_string( $throwable['location'] )
				? LogScrubberPatterns::sanitize_paths( $throwable['location'] )
				: '';
			return array(
				'class'    => $class,
				'message'  => $message,
				'location' => $location,
			);
		}

		return array(
			'class'    => '',
			'message'  => is_string( $throwable ) ? $this->scrub( $throwable ) : '',
			'location' => '',
		);
	}

	/**
	 * Cut UTF-8 string to $limit bytes and drop any trailing ASCII token split across the cut.
	 *
	 * Prevents e.g. `sk-abcdefghijklmnop...` cut at byte 300 into `sk-abc` from
	 * escaping regex detection and leaking the prefix of a secret key.
	 *
	 * @param string $text  UTF-8 string longer than $limit.
	 * @param int    $limit Byte limit.
	 * @return string
	 */
	private function cut_token_safe( string $text, int $limit ): string {
		$cut  = $this->utf8_cut( $text, $limit );
		$next = (string) substr( $text, strlen( $cut ), 1 );

		if ( '' !== $next && 0 < strspn( $next, LogScrubberPatterns::CUT_TOKEN_BYTES ) ) {
			$tail_len = strspn( strrev( $cut ), LogScrubberPatterns::CUT_TOKEN_BYTES );
			if ( $tail_len > 0 && $tail_len < strlen( $cut ) ) {
				$cut = (string) substr( $cut, 0, strlen( $cut ) - $tail_len );
			} elseif ( $tail_len >= strlen( $cut ) ) {
				// Entire window is a single unbroken ASCII token run: mask it rather than leaking half.
				return self::MASK;
			}
		}

		return rtrim( $cut, " \t\n\r\v\f?&#=:@" );
	}

	/**
	 * Cut a UTF-8 string to at most $max_bytes without splitting multi-byte codepoints.
	 *
	 * @param string $text      UTF-8 input.
	 * @param int    $max_bytes Maximum byte length.
	 * @return string
	 */
	private function utf8_cut( string $text, int $max_bytes ): string {
		if ( strlen( $text ) <= $max_bytes ) {
			return $text;
		}
		if ( function_exists( 'mb_strcut' ) ) {
			return mb_strcut( $text, 0, $max_bytes, 'UTF-8' );
		}

		$slice = (string) substr( $text, 0, $max_bytes );
		$len   = strlen( $slice );
		if ( 0 === $len ) {
			return '';
		}

		// Rewind trailing incomplete UTF-8 continuation sequence if cut mid-codepoint.
		$i = $len - 1;
		while ( $i >= 0 && $i >= $len - 4 && ( ord( $slice[ $i ] ) & 0xC0 ) === 0x80 ) {
			--$i;
		}
		if ( $i >= 0 && $i >= $len - 4 ) {
			$lead     = ord( $slice[ $i ] );
			$expected = 1;
			if ( ( $lead & 0xE0 ) === 0xC0 ) {
				$expected = 2;
			} elseif ( ( $lead & 0xF0 ) === 0xE0 ) {
				$expected = 3;
			} elseif ( ( $lead & 0xF8 ) === 0xF0 ) {
				$expected = 4;
			}
			if ( ( $len - $i ) < $expected ) {
				return (string) substr( $slice, 0, $i );
			}
		}

		return $slice;
	}
}
