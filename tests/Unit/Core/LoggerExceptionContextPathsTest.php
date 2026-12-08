<?php
/**
 * Unit tests for Logger exception context handling.
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Core;

require_once __DIR__ . '/LoggerExceptionContextTrait.php';

use PHPUnit\Framework\TestCase;
use RuntimeException;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Core\ModuleRegistry;

/**
 * Path redaction unit tests for Logger exception context handling.
 */
class LoggerExceptionContextPathsTest extends TestCase {
	use LoggerExceptionContextTrait;

	/**
	 * Review-164 c9767d7 2c (Windows): directories with spaces do not leak.
	 */
	public function test_windows_path_with_spaces_is_hidden() {
		$this->log_exception( 'C:\Program Files\Acme Corp\alice\wp-config.php' );
		$this->log_exception( 'open C:\Program Files (x86)\Acme\alice smith\cache.json failed' );
		$logged = $this->logged();

		foreach ( array( 'Program Files', 'Acme', 'alice', 'smith', 'x86' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $logged );
		}
		$this->assertStringContainsString( '[RuntimeException: [path]/wp-config.php @ ', $logged );
		$this->assertStringContainsString( 'open [path]/cache.json failed', $logged );
	}

	/**
	 * Review-164 c9767d7 2c (Unix): directories with spaces do not leak.
	 */
	public function test_unix_path_with_spaces_is_hidden() {
		$this->log_exception( '/home/alice smith/public_html/wp-config.php' );
		$this->log_exception( 'read /Users/alice/Library/Application Support/WPCY/cache.json failed' );
		$logged = $this->logged();

		foreach ( array( 'alice', 'smith', 'public_html', 'Application Support', 'Library' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $logged );
		}
		$this->assertStringContainsString( '[RuntimeException: [path]/wp-config.php @ ', $logged );
		$this->assertStringContainsString( 'read [path]/cache.json failed', $logged );
	}

	/**
	 * Review-164 c9767d7 (non-blocking): URL-encoded separators are masked.
	 */
	public function test_url_encoded_key_value_is_masked() {
		$this->log_exception( 'form body token%3Dsupersecret and api_key%3dK123xyz password%3Ahunter2' );
		$logged = $this->logged();

		foreach ( array( 'supersecret', 'K123xyz', 'hunter2' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $logged );
		}
		$this->assertStringContainsString( 'token%3D*** and api_key%3d*** password%3A***', $logged );
	}

	/**
	 * Review-164 c9767d7 (non-blocking): URL userinfo hides the user name too;
	 * the host stays for diagnosis.
	 */
	public function test_url_userinfo_is_masked() {
		$this->log_exception( 'connect https://bob:pa55w0rd@api.example.com/v1 refused' );
		$logged = $this->logged();

		$this->assertStringNotContainsString( 'bob', $logged );
		$this->assertStringNotContainsString( 'pa55w0rd', $logged );
		$this->assertStringContainsString( 'connect https://***@api.example.com/v1 refused', $logged );
	}

	/**
	 * The raw pre-mask cut drops the token it falls into: a shrinking mask
	 * (here a long path) cannot pull half a secret into the 300-byte line.
	 */
	public function test_raw_cut_drops_the_token_it_falls_into() {
		$prefix = '/' . str_repeat( 'dir/', 294 ) . 'file.php ';
		$this->assertSame( 1186, strlen( $prefix ) );
		$this->log_exception( $prefix . str_repeat( 'deadbeef', 5 ) . str_repeat( ' tail', 200 ) );
		$logged = $this->logged();

		$this->assertStringNotContainsString( 'dea', $logged );
		$this->assertStringContainsString( '[RuntimeException: [path]/file.php… @ ', $logged );
	}

	/**
	 * Review-164 f7e09b8: a token longer than 64 bytes across the raw cut is
	 * dropped whole. A compressible prefix (hex run → ***) would otherwise
	 * pull a sub-32-character key prefix into the line.
	 */
	public function test_raw_cut_drops_a_long_token_whole() {
		$token = 'Zm9vYmFy4QWxY2VkTOPSECRETab12cd34' . str_repeat( 'Zm9vYmFy4QWxY2Vk', 6 );
		$this->assertGreaterThan( 64, strlen( $token ) );
		$last = strlen( $token ) - 6;

		// 0-based token start; 1105 leaves the longest (31-character) prefix in f7e09b8.
		foreach ( array( 1105, 1130, 1104, 1150, 1199 ) as $start ) {
			$prefix = substr( str_repeat( 'ab', 600 ), 0, $start - 1 ) . ' ';
			$this->log_exception( $prefix . $token . ' tail' );
		}

		$lines = explode( "\n", trim( $this->logged() ) );
		$this->assertCount( 5, $lines );
		foreach ( $lines as $line ) {
			$this->assertSame( 1, preg_match( '/\[RuntimeException: (.*) @ tests\//', $line, $m ), $line );
			for ( $i = 0; $i <= $last; $i++ ) {
				$this->assertStringNotContainsString( substr( $token, $i, 6 ), $m[1], $line );
			}
			$this->assertSame( '***…', $m[1], $line );
		}
	}

	/**
	 * Review-164 f7e09b8 (non-blocking): a directory name of more than five
	 * words does not leak.
	 */
	public function test_path_with_long_multi_word_directory_is_hidden() {
		$this->log_exception( '/home/alice/My Very Long Folder Name Here Now/secret.txt' );
		$this->log_exception( 'D:\Users\alice\My Very Long Folder Name Here Now\secret.txt' );
		$logged = $this->logged();

		foreach ( array( 'alice', 'Folder', 'Here Now' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $logged );
		}
		$this->assertSame( 2, substr_count( $logged, '[RuntimeException: [path]/secret.txt @ ' ) );
	}

	/**
	 * A raw message over the cap without any whitespace keeps nothing raw.
	 */
	public function test_raw_cut_without_whitespace_keeps_nothing() {
		$this->log_exception( 'x' . str_repeat( 'Zm9vYmFy4QWxY2Vk', 100 ) );

		$this->assertStringContainsString( '[RuntimeException: … @ tests/', $this->logged() );
	}

	/**
	 * Review-164 28a67ca 1: a long message without ASCII whitespace keeps its
	 * text (Chinese, U+3000, NBSP, compact JSON), not just "…".
	 */
	public function test_long_message_without_ascii_whitespace_keeps_text() {
		$json  = '[' . implode( ',', array_fill( 0, 25, '{"code":"http_request_failed","message":"cURL error 28","data":{"status":503}}' ) ) . ']';
		$cases = array(
			'cjk'   => array( str_repeat( '数据库连接失败请稍后重试', 50 ), '数据库连接失败请稍后重试数据库连接失败' ),
			'u3000' => array( str_repeat( "连接超时\u{3000}timeout\u{3000}", 100 ), "连接超时\u{3000}timeout\u{3000}连接超时" ),
			'nbsp'  => array( str_repeat( "request\u{00A0}timeout\u{00A0}", 150 ), "request\u{00A0}timeout\u{00A0}request" ),
			'json'  => array( $json, '[{"code":"http_request_failed","message":"cURL error 28","data":{"status":503}},' ),
		);
		foreach ( $cases as $case ) {
			$this->assertGreaterThan( 1200, strlen( $case[0] ) );
			$this->log_exception( $case[0] );
		}

		$lines = explode( "\n", trim( $this->logged() ) );
		$this->assertCount( 4, $lines );
		foreach ( array_values( $cases ) as $i => $case ) {
			$this->assertTrue( mb_check_encoding( $lines[ $i ], 'UTF-8' ), (string) $i );
			$this->assertStringContainsString( '[RuntimeException: ' . $case[1], $lines[ $i ] );
			$this->assertStringContainsString( '… @ tests/', $lines[ $i ] );
		}
	}

	/**
	 * Review-164 28a67ca 1: with the new separators a key across the raw cut
	 * still leaves no piece, whatever ends the text before it.
	 */
	public function test_raw_cut_drops_a_long_token_after_unicode_or_json_separators() {
		$token  = 'Zm9vYmFy4QWxY2VkTOPSECRETab12cd34' . str_repeat( 'Zm9vYmFy4QWxY2Vk', 6 );
		$last   = strlen( $token ) - 6;
		$before = array( '，', "\u{3000}", "\u{00A0}", '中', '","api_key":"', ',"token=', '(', ';' );
		foreach ( $before as $separator ) {
			foreach ( array( 1105, 1130, 1199 ) as $start ) {
				$prefix = substr( str_repeat( 'ab', 700 ), 0, $start - strlen( $separator ) ) . $separator;
				$this->log_exception( $prefix . $token . ' tail' );
			}
		}

		$lines = explode( "\n", trim( $this->logged() ) );
		$this->assertCount( 24, $lines );
		foreach ( $lines as $line ) {
			$this->assertSame( 1, preg_match( '/\[RuntimeException: (.*) @ tests\//', $line, $m ), $line );
			for ( $i = 0; $i <= $last; $i++ ) {
				$this->assertStringNotContainsString( substr( $token, $i, 6 ), $m[1], $line );
			}
			$this->assertTrue( mb_check_encoding( $line, 'UTF-8' ), $line );
		}
	}

	/**
	 * Review-164 28a67ca 2: prose with " /word" and a later "x/y" is not taken
	 * for a path.
	 */
	public function test_prose_with_slashes_is_not_taken_for_a_path() {
		$messages = array(
			'see /docs for details about the and/or operator in the manual',
			'error near /token in this very long sentence, answer yes/no',
			'expected 3 /4 parts, got 2/3',
			'use /data or /tmp only; HTTP/1.1 text/html 2026/10/21',
		);
		foreach ( $messages as $message ) {
			$this->log_exception( $message );
		}
		$logged = $this->logged();

		foreach ( $messages as $message ) {
			$this->assertStringContainsString( '[RuntimeException: ' . $message . ' @ ', $logged );
		}
		$this->assertStringNotContainsString( '[path]', $logged );
	}

	/**
	 * Review-164 28a67ca 2: user names with spaces under common roots and on
	 * Windows still do not leak.
	 */
	public function test_user_names_with_spaces_still_hidden() {
		$this->log_exception( 'open /home/alice smith/public_html/wp-config.php failed' );
		$this->log_exception( 'open /Users/alice smith/Sites/wp/wp-config.php failed' );
		$this->log_exception( 'open /var/www/alice smith/wp-config.php failed' );
		$this->log_exception( 'open C:\Users\alice smith\AppData\Local\wp-config.php failed' );
		$this->log_exception( 'open /srv/a/b/c/wp-config.php failed' );
		$logged = $this->logged();

		foreach ( array( 'alice', 'smith', 'public_html', 'Sites', 'AppData', '/srv' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $logged );
		}
		$this->assertSame( 5, substr_count( $logged, 'open [path]/wp-config.php failed' ) );
	}

	/**
	 * Review-168 6a720ff: a user name with spaces under a root that is not a
	 * common one (/chroot, /u01) does not leak either.
	 */
	public function test_user_names_with_spaces_under_any_root_are_hidden() {
		$this->log_exception( '/chroot/home/alice smith/site/wp-config.php not readable' );
		$this->log_exception( '/u01/app/alice smith/wp/index.php failed' );
		$this->log_exception( 'open /opt2/a b/c d e/f/x.php failed' );
		$logged = $this->logged();

		foreach ( array( 'alice', 'smith', 'chroot', 'u01', 'site/', 'wp/', 'opt2', 'c d e' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $logged );
		}
		$this->assertStringContainsString( '[RuntimeException: [path]/wp-config.php not readable @ ', $logged );
		$this->assertStringContainsString( '[RuntimeException: [path]/index.php failed @ ', $logged );
		$this->assertStringContainsString( '[RuntimeException: open [path]/x.php failed @ ', $logged );
	}

	/**
	 * A URL user name with a separator byte in it does not leak when the raw
	 * cut falls inside the userinfo (inside the token, or right at "(").
	 */
	public function test_raw_cut_inside_url_userinfo_keeps_no_user_name() {
		$this->log_exception( str_repeat( 'ab', 590 ) . ' https://bob(' . str_repeat( 'y', 40 ) . ':pw@h.example.com/x tail' );
		$this->log_exception( str_repeat( 'ab', 594 ) . ' https://bob(x:pw@h.example.com/x tail' );
		$lines = explode( "\n", trim( $this->logged() ) );

		$this->assertCount( 2, $lines );
		foreach ( $lines as $line ) {
			$this->assertStringNotContainsString( 'bob', $line );
			$this->assertStringContainsString( '[RuntimeException: *** https… @ ', $line );
		}
	}

	/**
	 * Review-168 follow-up 1, set back by review-169-2e15bcf: prose after a
	 * URL path that has a "/" further on cannot be told from a user
	 * directory (the directory may hold spaces, commas and Chinese
	 * punctuation), so it is masked as in e423f4b: more masking, no leak.
	 */
	public function test_prose_after_a_url_path_is_not_taken_for_a_directory() {
		$this->log_exception( '调用 /wp-json/wpcy/v1 失败，请检查 and/or 设置' );
		$this->log_exception( '调用 /wp-json/wpcy/v1 失败。请检查 and/or 设置' );
		$this->log_exception( '请求 /wp-json/wp/v2/posts 返回 404：请检查 网络/代理' );
		$this->log_exception( 'use /api/v1 then foo bar/baz' );
		$logged = $this->logged();

		$this->assertSame( 2, substr_count( $logged, '[RuntimeException: 调用 [path]/or 设置 @ ' ) );
		$this->assertStringContainsString( '[RuntimeException: 请求 [path]/代理 @ ', $logged );
		$this->assertStringContainsString( '[RuntimeException: use [path]/baz @ ', $logged );
	}

	/**
	 * Review-168 follow-up 1: user names with spaces still do not leak, also
	 * at the end of a path and before a file name with spaces.
	 */
	public function test_spaced_user_directories_are_still_hidden() {
		$messages = array(
			'/chroot/home/alice smith/x.php failed'       => '[path]/x.php failed',
			'/u01/app/alice smith/wp/index.php failed'    => '[path]/index.php failed',
			'/home/alice smith/public_html/wp-config.php' => '[path]/wp-config.php',
			'cannot open /home/alice smith/ now'          => 'cannot open [path]/ now',
			'read /home/alice smith/My Notes.txt failed'  => 'read [path]/My Notes.txt failed',
			'read /Users/Alice Smith/Local Sites/a/b.php ok' => 'read [path]/b.php ok',
			'C:\Users\alice smith\AppData\x.log'          => '[path]/x.log',
			'C:\Program Files\Acme Corp\alice\x.dll'      => '[path]/x.dll',
		);
		foreach ( array_keys( $messages ) as $message ) {
			$this->log_exception( $message );
		}
		$logged = $this->logged();

		foreach ( array( 'alice', 'Alice', 'smith', 'Smith', 'chroot', 'u01', 'Program', 'Local Sites' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $logged );
		}
		foreach ( $messages as $expected ) {
			$this->assertStringContainsString( '[RuntimeException: ' . $expected . ' @ ', $logged );
		}
	}

	/**
	 * Review-168 follow-up 2: a complete URL before the raw cut is kept; a cut
	 * inside a userinfo still hides the user name.
	 */
	public function test_raw_cut_keeps_a_complete_url() {
		$this->log_exception( '无法连接到https://api.wenpai.net，' . str_repeat( '请稍后重试', 100 ) );
		$this->log_exception( 'GET https://api.wenpai.net' . str_repeat( ' x', 600 ) );
		$this->log_exception( str_repeat( 'ab', 590 ) . ' https://bob(' . str_repeat( 'y', 40 ) . ':pw@h.example.com/x tail' );
		$lines = explode( "\n", trim( $this->logged() ) );

		$this->assertCount( 3, $lines );
		$this->assertStringContainsString( '[RuntimeException: 无法连接到https://api.wenpai.net，请稍后重试', $lines[0] );
		$this->assertStringContainsString( '[RuntimeException: GET https://api.wenpai.net x x', $lines[1] );
		$this->assertStringNotContainsString( 'bob', $lines[2] );
	}

	/**
	 * Review-168 follow-up 3a: JSON-escaped base64 (\/ and \\) is masked.
	 */
	public function test_json_escaped_base64_is_masked() {
		$this->log_exception( 'x "Zm9vYmFy4QWx\/Y2VkTOPSECRETab12cd34\/Zm9vYmFy4QWxY2Vk"' );
		$this->log_exception( 'x "Zm9vYmFy4QWx\\\\Y2VkTOPSECRETab12cd34Zm9vYmFy4QWxY2Vk"' );
		$this->log_exception( 'x AbCdEfGh\\' . str_repeat( 'Zm9vYmFy4QWxY2Vk', 6 ) );
		$logged = $this->logged();

		foreach ( array( 'Zm9vYm', 'TOPSECRET', 'AbCdEfGh', 'Y2Vk' ) as $piece ) {
			$this->assertStringNotContainsString( $piece, $logged );
		}
		$this->assertSame( 2, substr_count( $logged, '[RuntimeException: x "***" @ ' ) );
		$this->assertStringContainsString( '[RuntimeException: x *** @ ', $logged );
	}

	/**
	 * Review-168 follow-up 3b: a key with one of ! " ' | ~ $ inside is masked
	 * as a whole, the part before the separator included.
	 */
	public function test_key_with_inner_separator_is_masked_whole() {
		foreach ( array( '!', '"', "'", '|', '~', '$', '^', '%' ) as $sep ) {
			$this->log_exception( 'key material Zm9vYmFy4QWxY2Vk' . $sep . 'Zm9vYmFy4QWxY2VkTOPSECRETab12cd34 end' );
			$this->log_exception( 'hex 0123456789abcdef0123456789abcdef01234567' . $sep . '89abcdef end' );
		}
		$lines = explode( "\n", trim( $this->logged() ) );

		$this->assertCount( 16, $lines );
		foreach ( $lines as $line ) {
			$this->assertStringNotContainsString( 'Zm9vYm', $line );
			$this->assertStringNotContainsString( '89abcdef', $line );
			$this->assertSame( 1, preg_match( '/\[RuntimeException: (?:key material|hex) \*\*\* end @ /', $line ), $line );
		}
	}

	/**
	 * Review-168 follow-up 3b at the raw cut: a key "A'B" cut inside B, or
	 * right at the separator, keeps no part of A.
	 */
	public function test_raw_cut_inside_a_key_with_inner_separator_keeps_no_part() {
		$a = 'Zm9vYmFy4QWxY2VkTOPSECRETab12cd';
		$b = str_repeat( 'Qk9QU0VDUkVUMTIz', 4 );
		foreach ( array( '!', '"', "'" ) as $sep ) {
			foreach ( array( 1110, 1150, 1168, 1169 ) as $start ) {
				$prefix = substr( str_repeat( 'ab', 700 ), 0, $start - 1 ) . ' ';
				$this->log_exception( $prefix . $a . $sep . $b . ' tail' );
			}
		}
		$lines = explode( "\n", trim( $this->logged() ) );

		$this->assertCount( 12, $lines );
		$last = strlen( $a ) - 6;
		foreach ( $lines as $line ) {
			for ( $i = 0; $i <= $last; $i++ ) {
				$this->assertStringNotContainsString( substr( $a, $i, 6 ), $line );
			}
			$this->assertStringNotContainsString( 'Qk9QU0', $line );
		}
	}
}
