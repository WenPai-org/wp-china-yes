<?php
/**
 * Exception message and credential scrubber for the kernel logger.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

/**
 * Scrubs secrets, PII, control characters, and absolute paths from log text.
 */
final class LogScrubber {
	use LogScrubberMaskTrait;

	/**
	 * Maximum length of the scrubbed exception message in an error_log line.
	 *
	 * @var int
	 */
	private const EXCEPTION_MESSAGE_MAX = 300;

	/**
	 * Raw bytes of an exception message that are masked at all. Every regex
	 * in mask() sees at most this many bytes, whatever the message length.
	 *
	 * @var int
	 */
	private const EXCEPTION_MESSAGE_SCAN_MAX = 4 * self::EXCEPTION_MESSAGE_MAX;

	/**
	 * Cap for drop_open_query() / drop_open_userinfo() reading past the raw cut.
	 *
	 * Past this many bytes without a terminator, treat the open run as a match
	 * and drop it (more masking, no leak). Linear and bounded.
	 */
	private const DROP_OPEN_SCAN_MAX = 4096;

	/**
	 * Bytes that may belong to one token at the raw cut: printable ASCII
	 * except whitespace and the separators , ; " ' { } [ ] ( ) < > ! ?
	 *
	 * Bytes 0x80-0xFF (any non-ASCII character: CJK text, fullwidth
	 * punctuation, NBSP, U+3000) end a token.
	 *
	 * @var string
	 */
	private const CUT_TOKEN_BYTES = '#$%&*+-./0123456789:=@ABCDEFGHIJKLMNOPQRSTUVWXYZ\\^_`abcdefghijklmnopqrstuvwxyz|~';

	/**
	 * Unix directories, see relative_paths(). An escaped slash still marked
	 * with \x01 (see mask()) may start a path whatever is in front of it.
	 */
	private const UNIX_PATH = '#(?:(?<![\w.:/\]])|(?<=(?i:file://|phar://)))/(?:[^\s/:\'"()<>\[\]]++/)++(?:[^\s/:\'"()<>\[\]]++(?: ++[^\s/:\'"()<>\[\]]++)*+/)*+#';

	/**
	 * SQL literal redactor.
	 *
	 * @var LogSqlRedactor
	 */
	private LogSqlRedactor $sql_redactor;

	/**
	 * Constructor.
	 *
	 * @param LogSqlRedactor|null $sql_redactor Optional SQL literal redactor.
	 */
	public function __construct( ?LogSqlRedactor $sql_redactor = null ) {
		$this->sql_redactor = null !== $sql_redactor ? $sql_redactor : new LogSqlRedactor();
	}

	/**
	 * Keep class name and message only. Drop traces.
	 *
	 * @param mixed $value Throwable, array, or message string.
	 * @return array{class: string, message: string}
	 */
	public function redact_exception( $value ): array {
		if ( $value instanceof \Throwable ) {
			return array(
				'class'   => get_class( $value ),
				'message' => $value->getMessage(),
			);
		}

		if ( is_array( $value ) ) {
			$class   = isset( $value['class'] ) && is_string( $value['class'] ) ? $value['class'] : '';
			$message = isset( $value['message'] ) && is_string( $value['message'] ) ? $value['message'] : '';
			return array(
				'class'   => $class,
				'message' => $message,
			);
		}

		return array(
			'class'   => '',
			'message' => is_string( $value ) ? $value : '',
		);
	}

	/**
	 * Mask api_key= and license_key= query values. Never keeps the secret.
	 *
	 * @param string $value Raw string.
	 */
	public function redact_query_secrets( string $value ): string {
		$redacted = preg_replace( '/((?:api_key|license_key)=)([^&\s]*)/i', '$1***', $value );
		return is_string( $redacted ) ? $redacted : $value;
	}

	/**
	 * Error_log suffix for context['exception']: " [Class: message @ file:line]".
	 *
	 * Only class, scrubbed message, and file:line (relative to the plugin root,
	 * basename outside it). Never a stack trace or other context values.
	 *
	 * @param mixed $value Throwable, redacted array, message string, or null.
	 */
	public function exception_suffix( $value ): string {
		if ( null === $value ) {
			return '';
		}

		$where = '';
		if ( $value instanceof \Throwable ) {
			$class   = get_class( $value );
			$message = $value->getMessage();
			$where   = $this->relative_file( $value->getFile() ) . ':' . $value->getLine();
		} else {
			$info    = $this->redact_exception( $value );
			$class   = $info['class'];
			$message = $info['message'];
		}

		$class   = $this->class_label( $class );
		$message = $this->scrub( $message );
		if ( '' === $class && '' === $message ) {
			return '';
		}

		$text = '' === $class ? $message : $class . ': ' . $message;
		if ( '' !== $where ) {
			$text .= ' @ ' . $where;
		}

		return ' [' . $text . ']';
	}

	/**
	 * Mask secrets and personal data in free text, then cap its length.
	 *
	 * 1. Cut the raw text to EXCEPTION_MESSAGE_SCAN_MAX bytes, so masking
	 *    cost is bounded however long the message is; a token the cut falls
	 *    into is dropped.
	 * 2. Mask, cut to EXCEPTION_MESSAGE_MAX bytes, mask once more, so the
	 *    final cut never leaves half a secret behind.
	 *
	 * Every cut is UTF-8 safe.
	 *
	 * @param string $text Raw text (e.g. an exception message).
	 */
	public function scrub( string $text ): string {
		$use_mb    = function_exists( 'mb_strcut' );
		$truncated = strlen( $text ) > self::EXCEPTION_MESSAGE_SCAN_MAX;
		if ( $truncated ) {
			$text = $this->cut_raw( $text, $use_mb );
		}

		$text = $this->mask( $text );
		if ( ! $truncated && strlen( $text ) <= self::EXCEPTION_MESSAGE_MAX ) {
			return $text;
		}
		if ( strlen( $text ) <= self::EXCEPTION_MESSAGE_MAX ) {
			return $text . '…';
		}

		$text = $this->mask( $this->utf8_cut( $text, self::EXCEPTION_MESSAGE_MAX, $use_mb ) );
		if ( strlen( $text ) > self::EXCEPTION_MESSAGE_MAX ) {
			$text = $this->utf8_cut( $text, self::EXCEPTION_MESSAGE_MAX, $use_mb );
		}

		return $text . '…';
	}

	/**
	 * Cut raw text to EXCEPTION_MESSAGE_SCAN_MAX bytes before masking.
	 *
	 * @param string $text   Raw text longer than EXCEPTION_MESSAGE_SCAN_MAX.
	 * @param bool   $use_mb Use mb_strcut().
	 */
	private function cut_raw( string $text, bool $use_mb ): string {
		$cut  = $this->utf8_cut( $text, self::EXCEPTION_MESSAGE_SCAN_MAX, $use_mb );
		$next = substr( $text, strlen( $cut ), 1 );
		if ( '' !== $next && 0 < strspn( $next, self::CUT_TOKEN_BYTES ) ) {
			// Length of the trailing token run: one linear pass.
			$fragment = strspn( strrev( $cut ), self::CUT_TOKEN_BYTES );
			$cut      = substr( $cut, 0, strlen( $cut ) - $fragment );
		}

		// mask() reads a base64-like run across one of ! " ' (not token bytes),
		// so a key "A'B" cut inside B must not keep A: drop the run in front of
		// such a separator too, also when the cut is right at it. Each round
		// drops at least one byte.
		while ( true ) {
			$len  = strlen( $cut );
			$last = substr( $cut, -1 );
			$next = substr( $text, $len, 1 );
			if ( $this->is_run_join( $last ) && $this->is_base64_byte( substr( $cut, -2, 1 ) ) && $this->is_base64_byte( $next ) ) {
				$cut = substr( $cut, 0, -1 );
			} elseif ( ! $this->is_base64_byte( $last ) || ! $this->is_run_join( $next ) || ! $this->is_base64_byte( substr( $text, $len + 1, 1 ) ) ) {
				break;
			}
			$cut = substr( $cut, 0, strlen( $cut ) - strspn( strrev( $cut ), self::CUT_TOKEN_BYTES ) );
		}

		return rtrim( $this->drop_open_userinfo( $this->drop_open_query( $cut, $text ), $text ), " \t\n\r\v\f" );
	}

	/**
	 * Drop an unfinished query parameter name at the end of the raw cut.
	 *
	 * @param string $cut  Raw text after the cut.
	 * @param string $text Raw text before the cut ($cut is its prefix).
	 */
	private function drop_open_query( string $cut, string $text ): string {
		$query = strrpos( $cut, '?' );
		if ( false === $query ) {
			return $cut;
		}

		$stops = " \t\n\r\v\f?#=&:@";
		$kept  = strlen( $cut ) - $query - 1;
		if ( 0 === $kept || strcspn( $cut, $stops, $query + 1 ) < $kept ) {
			return $cut;
		}

		$rest_off = strlen( $cut );
		$limit    = min( strlen( $text ), $rest_off + self::DROP_OPEN_SCAN_MAX );
		$window   = substr( $text, $rest_off, $limit - $rest_off );
		$extra    = strcspn( $window, $stops );
		$name     = $kept + $extra;
		$term_at  = $query + 1 + $name;
		if ( $extra >= strlen( $window ) ) {
			return $limit < strlen( $text ) ? substr( $cut, 0, $query ) : $cut;
		}
		$term = $text[ $term_at ];
		if ( false === strpos( '=:@', $term ) ) {
			return $cut;
		}

		return substr( $cut, 0, $query );
	}

	/**
	 * One byte of the base64-like rule's alphabet.
	 *
	 * @param string $byte One byte or "".
	 */
	private function is_base64_byte( string $byte ): bool {
		return '' !== $byte && 1 === strspn( $byte, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/_-' );
	}

	/**
	 * A separator the base64-like rule reads across that is not a token byte.
	 *
	 * @param string $byte One byte or "".
	 */
	private function is_run_join( string $byte ): bool {
		return '' !== $byte && false !== strpos( '!"\'', $byte );
	}

	/**
	 * Drop an unfinished URL userinfo at the end of the raw cut.
	 *
	 * @param string $cut  Raw text after the cut.
	 * @param string $text Raw text before the cut ($cut is its prefix).
	 */
	private function drop_open_userinfo( string $cut, string $text ): string {
		$scheme = strrpos( $cut, '://' );
		if ( false === $scheme ) {
			return $cut;
		}

		$kept     = strlen( $cut ) - $scheme - 3;
		$rest_off = $scheme + 3;
		$limit    = min( strlen( $text ), $rest_off + self::DROP_OPEN_SCAN_MAX );
		$rest     = substr( $text, $rest_off, $limit - $rest_off );
		$stop     = strcspn( $rest, " \t\n\r\v\f/?#@" );
		if ( $stop >= strlen( $rest ) ) {
			if ( $limit < strlen( $text ) && $stop >= $kept ) {
				return substr( $cut, 0, $scheme );
			}
			return $cut;
		}
		if ( '@' !== $rest[ $stop ] || $stop < $kept ) {
			return $cut;
		}

		return substr( $cut, 0, $scheme );
	}
}
