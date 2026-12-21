<?php
/**
 * LogScrubber masking, auth-scheme, path, and formatting helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LogScrubber masking, auth-scheme, path, and formatting helpers.
 */
trait LogScrubberMaskTrait {

	/**
	 * Masking pipeline for Logger::log() message and string context values.
	 *
	 * Preserves redacted `?api_key=***` / `?license_key=***` diagnostic markers on URLs
	 * while stripping every other query parameter and running the full `mask()` pipeline.
	 *
	 * @param string $text Raw log message or context string.
	 */
	public function mask_log_text( string $text ): string {
		$redacted = $this->redact_query_secrets( $text );
		$marked   = preg_replace_callback(
			'#(\bhttps?://[^\s?\#]+)\?([^\s\#]*)#i',
			static function ( array $m ): string {
				$kept = array();
				foreach ( array( 'api_key', 'license_key' ) as $param ) {
					if ( 1 === preg_match( '/(?:^|&)(' . $param . ')=\*\*\*(?:&|$)/i', $m[2], $pm ) ) {
						$kept[] = $pm[1] . "=\x02STARS\x02";
					}
				}
				return array() === $kept ? $m[1] : $m[1] . "\x02Q\x02" . implode( '&', $kept );
			},
			$redacted
		);
		$masked   = $this->mask( is_string( $marked ) ? $marked : $redacted );

		return str_replace( array( "\x02Q\x02", "\x02STARS\x02" ), array( '?', '***' ), $masked );
	}

	/**
	 * Masking pipeline for one log line. Order matters.
	 *
	 * @param string $text Raw text.
	 */
	public function mask( string $text ): string {
		$text = $this->strip_controls( $text );
		$text = $this->sql_redactor->redact( $text );
		$text = strtr(
			$text,
			array(
				'\\\\' => '\\\\',
				'\\/'  => "\x01/",
			)
		);
		$text = $this->replace( '#\b([a-z][a-z0-9+.-]*:\x01?/\x01?/)[^\s/?\#@]++@#i', '$1***@', $text );
		$text = $this->replace( '#\b((?i:file|phar):)(\x01?/\x01?/)localhost(?=/)#', '$1$2', $text );
		$text = $this->mask_escaped_runs( $text );
		$text = str_replace( "\x01", '', $this->relative_paths( $text ) );
		$text = $this->redact_query_secrets( $text );

		$text = $this->redact_auth_schemes( $text, false );
		$text = $this->redact_key_values( $text );

		$patterns = array(
			'#(\bhttps?://[^\s?\#]+)\?[^\s\#]*#i'         => '$1',
			'#\?[^\s?\#=&:@]*+[=:@][^\s\#]*#'             => '',
			'/\bWP(?:[ \-_]|\xE2\x80[\x93\x94]){0,4}(?:CASH|GIFT|PROMO)(?:(?:[ \-_]|\xE2\x80[\x93\x94]){0,4}[A-Z0-9]){12}\b/i' => 'WP-***',
			'/\bwpw_[a-z0-9][a-z0-9_-]*_[A-Za-z0-9_-]{6,}\b/i' => 'wpw_***',
			'/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i'    => '***@***',
			'/\b(?:\d{1,3}\.){3}\d{1,3}\b/'               => '***',
			'/\b(?:[0-9a-f]{1,4}:){2,7}[0-9a-f]{1,4}\b/i' => '***',
		);
		foreach ( $patterns as $pattern => $replacement ) {
			$text = $this->replace( $pattern, $replacement, $text );
		}
		$text = $this->redact_auth_schemes( $text, true );

		$masked = preg_replace_callback(
			'#(?<![\w\\\\/.-])(?:[A-Za-z0-9+/_-]|\\\\[\\\\/])++(?:[!"\'|~$^`%\\\\](?:[A-Za-z0-9+/_-]|\\\\[\\\\/])++(?!:))*+={0,2}#',
			static function ( array $m ): string {
				return self::is_key_run( $m[0] ) ? '***' : $m[0];
			},
			$text
		);
		$text   = is_string( $masked ) ? $masked : $text;
		$text   = $this->replace( '/\b[0-9a-f]{32,}\b/i', '***', $text );

		$masked = preg_replace_callback(
			'#(?<=\*\*\*)[A-Za-z0-9+/_-]{32,}+={0,2}#',
			static function ( array $m ): string {
				return false === strpbrk( $m[0], '0123456789' ) ? $m[0] : '***';
			},
			$text
		);

		return is_string( $masked ) ? $masked : $text;
	}

	/**
	 * Bearer / Basic credentials become "Bearer ***".
	 *
	 * @param string $text  Text.
	 * @param bool   $glued Pass for glued scheme words.
	 */
	private function redact_auth_schemes( string $text, bool $glued ): string {
		$masked = preg_replace_callback(
			'/([A-Za-z0-9]?)((?:Bearer|Basic)(?:\s++(?:Bearer|Basic)(?=\s))*+)\s++((?:(?!(?:Bearer|Basic)\s)[^\s,;"\'])*+)/i',
			static function ( array $m ) use ( $text, $glued ): string {
				$at       = $m[2][1];
				$is_glued = $at > 0 && 1 === preg_match( '/[A-Za-z0-9]/', $text[ $at - 1 ] ) && strlen( $m[2][0] ) === strcspn( $m[2][0], " \t\n\r\v\f" );
				$value    = $m[3][0];
				if ( $is_glued !== $glued || '' === $value ) {
					return $m[0][0];
				}
				$keys = '/((?<![a-z0-9])(?:[a-z_]*key|[a-z_]*token|password|passwd|pwd|secret|credential|authorization|auth)(?:[=:]|%3D|%3A))/i';
				if ( $glued ) {
					if ( 1 === preg_match( $keys, $value ) || 1 !== preg_match( '/[0-9+\/=_.-]|.[A-Z]|^[a-f]{8}/', $value ) ) {
						return $m[0][0];
					}
					return $m[1][0] . $m[2][0] . ' ***';
				}
				$q = strpos( $value, '?' );
				if ( false !== $q && false === strpos( $value, '#', $q ) && 1 === preg_match( '/\G\?[^\s?\#=&]++=/', $text, $qm, 0, $m[3][1] + $q ) ) {
					return 0 === $q ? $m[0][0] : $m[1][0] . $m[2][0] . ' ***' . substr( $value, $q );
				}
				$parts = preg_split( $keys, $value, -1, PREG_SPLIT_DELIM_CAPTURE );
				if ( is_array( $parts ) && count( $parts ) > 1 ) {
					$out = '';
					foreach ( $parts as $i => $part ) {
						$out .= ( 1 === $i % 2 || '' === $part ) ? $part : '***';
					}
					return $out === $value ? $m[0][0] : $m[1][0] . $m[2][0] . ' ' . $out;
				}
				return $m[1][0] . $m[2][0] . ' ***';
			},
			$text,
			-1,
			$found,
			PREG_OFFSET_CAPTURE
		);

		return is_string( $masked ) ? $masked : $text;
	}

	/**
	 * Preg_replace() that keeps the input when the pattern fails.
	 *
	 * @param string $pattern     Regex.
	 * @param string $replacement Replacement.
	 * @param string $text        Subject.
	 */
	private function replace( string $pattern, string $replacement, string $text ): string {
		$replaced = preg_replace( $pattern, $replacement, $text );
		return is_string( $replaced ) ? $replaced : $text;
	}

	/**
	 * Control characters, line/paragraph separators and bidi controls become one space per run.
	 *
	 * @param string $text Raw text.
	 */
	private function strip_controls( string $text ): string {
		$clean = preg_replace( '/[\p{Cc}\p{Zl}\p{Zp}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', ' ', $text );
		if ( ! is_string( $clean ) ) {
			$clean = preg_replace( '/(?:[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xD8\x9C|\xE2\x80[\x8E\x8F\xA8-\xAE]|\xE2\x81[\xA6-\xA9])+/', ' ', $text );
		}

		return is_string( $clean ) ? $clean : '';
	}

	/**
	 * Whether a base64-like run is masked: 32+ bytes with a digit, unless it is a PHP class name.
	 *
	 * @param string $run Run matched by the base64-like rule.
	 */
	private static function is_key_run( string $run ): bool {
		if ( strlen( $run ) < 32 || false === strpbrk( $run, '0123456789' ) ) {
			return false;
		}
		if ( 1 !== preg_match( '/^\\\\?+(?:(?:[A-Z][a-z]++)++[0-9]{0,4}+\\\\{1,2}+){2,}+(?:[A-Z][a-z]++)++[0-9]{0,4}+$/D', $run ) ) {
			return true;
		}
		foreach ( preg_split( '/\\\\++/', $run ) as $part ) {
			if ( strlen( $part ) >= 32 && false !== strpbrk( $part, '0123456789' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Length of $run without a URL scheme at its end.
	 *
	 * @param string $run  Base64-like run.
	 * @param string $next Text right after the run.
	 */
	private static function run_without_scheme( string $run, string $next ): int {
		if ( 0 === strncmp( $next, '://', 3 ) && 1 === preg_match( '#^(.*/)[a-z][a-z0-9+.-]*+$#isD', $run, $m ) ) {
			return strlen( $m[1] );
		}
		return strlen( $run );
	}

	/**
	 * Mask base64-like runs that hold an escaped slash before the path rule splits them.
	 *
	 * @param string $text Text with escaped slashes marked.
	 */
	private function mask_escaped_runs( string $text ): string {
		if ( false === strpos( $text, "\x01" ) ) {
			return $text;
		}
		$paths = array();
		if ( preg_match_all( self::UNIX_PATH, $text, $pm, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $pm[0] as $p ) {
				$paths[] = array( $p[1], $p[1] + strlen( $p[0] ) );
			}
		}
		$next   = 0;
		$masked = preg_replace_callback(
			'#(?<![\w\\\\/.\x01-])(?!/)(?:[A-Za-z0-9+/_-]|\\\\\\\\|\x01/)++#',
			static function ( array $m ) use ( $paths, &$next, $text ): string {
				$run   = $m[0][0];
				$start = $m[0][1];
				$run   = substr( $run, 0, self::run_without_scheme( $run, (string) substr( $text, $start + strlen( $run ), 3 ) ) );
				if ( 1 === preg_match( '#^(.*)\x01/[A-Za-z_/]*+$#s', $run, $w ) ) {
					$run = $w[1];
				}
				if ( '' === $run || "\x01" === $run[0] || false === strpos( $run, "\x01" ) || '@' === substr( $text, $start + strlen( $m[0][0] ), 1 ) ) {
					return $m[0][0];
				}
				$end   = $start + strlen( $run );
				$count = count( $paths );
				while ( $next < $count && $paths[ $next ][1] <= $start ) {
					++$next;
				}
				for ( $i = $next; $i < $count && $paths[ $i ][0] < $end; $i++ ) {
					if ( $paths[ $i ][0] < $start || $paths[ $i ][1] > $end ) {
						return $m[0][0];
					}
				}
				if ( ! self::is_key_run( str_replace( "\x01", '', $run ) ) ) {
					return $m[0][0];
				}
				return '***' . substr( $m[0][0], strlen( $run ) );
			},
			$text,
			-1,
			$runs,
			PREG_OFFSET_CAPTURE
		);

		return is_string( $masked ) ? $masked : $text;
	}

	/**
	 * Plugin paths become relative; other absolute paths keep the file name.
	 *
	 * @param string $text Text without control characters.
	 */
	private function relative_paths( string $text ): string {
		$root = dirname( __DIR__, 2 );
		$text = str_replace(
			array( $root . '/', $root . '\\', str_replace( '/', '\\', $root ) . '\\' ),
			'',
			$text
		);

		$text = $this->replace( '#(?<!\w)(?:[A-Za-z]:|(?:\\\\){2,4}[^\s\\\\/\x01]++)[\\\\/\x01]++(?:[^\s\\\\/:*?"\'<>|\x01]++(?: ++[^\s\\\\/:*?"\'<>|\x01]++)*+[\\\\/\x01]++)*+#', '[path]/', $text );

		return $this->replace( self::UNIX_PATH, '[path]/', $text );
	}

	/**
	 * Mask key=value / "key":"value" secrets.
	 *
	 * @param string $text Text.
	 */
	private function redact_key_values( string $text ): string {
		$masked = preg_replace_callback(
			'/(["\']?)\b((?:[a-z_]*key|[a-z_]*token|[a-z_]*secret|[a-z_]*credential|card_code|code_verifier|password|passwd|pwd|authorization|auth))\1(\s*(?:[=:]|%3D|%3A)\s*)(?!(?:Bearer|Basic)\s\*\*\*)("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|[^\s&,;}\]]+)/i',
			static function ( array $m ): string {
				$quote = substr( $m[4], 0, 1 );
				$value = ( '"' === $quote || "'" === $quote ) ? $quote . '***' . $quote : '***';
				return $m[1] . $m[2] . $m[1] . $m[3] . $value;
			},
			$text
		);

		return is_string( $masked ) ? $masked : $text;
	}

	/**
	 * Cut to at most $max bytes without splitting a UTF-8 character.
	 *
	 * @param string $text   Text.
	 * @param int    $max    Byte limit.
	 * @param bool   $use_mb Use mb_strcut() (false: substr() plus trailing fix-up).
	 */
	public function utf8_cut( string $text, int $max, bool $use_mb ): string {
		if ( $use_mb ) {
			return mb_strcut( $text, 0, $max, 'UTF-8' );
		}

		$cut = substr( $text, 0, $max );

		return $this->replace( '/(?:[\xC0-\xDF]|[\xE0-\xEF][\x80-\xBF]?|[\xF0-\xF7][\x80-\xBF]{0,2})$/', '', $cut );
	}

	/**
	 * Class name safe for one log line.
	 *
	 * @param string $name Class name.
	 */
	private function class_label( string $name ): string {
		$nul = strpos( $name, "\0" );
		if ( false !== $nul ) {
			$name = substr( $name, 0, $nul );
		}

		return (string) preg_replace( '/[^A-Za-z0-9_\\\\@]/', '', $name );
	}

	/**
	 * File path relative to the plugin root; basename when outside it.
	 *
	 * @param string $file Absolute file path.
	 */
	private function relative_file( string $file ): string {
		$file = $this->strip_controls( $file );
		$root = dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR;
		if ( 0 === strpos( $file, $root ) ) {
			return str_replace( DIRECTORY_SEPARATOR, '/', substr( $file, strlen( $root ) ) );
		}

		return basename( str_replace( '\\', '/', $file ) );
	}
}
