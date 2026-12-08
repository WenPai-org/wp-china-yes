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
 * Edge-case scrubbing unit tests for Logger exception context handling.
 */
class LoggerExceptionContextEdgeCasesTest extends TestCase {
	use LoggerExceptionContextTrait;

	/**
	 * Long Chinese and compact JSON messages are scrubbed in bounded time,
	 * through Logger and through mask() alone.
	 */
	public function test_long_cjk_and_json_messages_are_scrubbed_quickly() {
		$object = '{"code":"http_request_failed","message":"cURL error 28","data":{"status":503,"path":"/a/b"}}';
		$inputs = array(
			str_repeat( '数据库连接失败', 25000 ),
			str_repeat( "连接\u{3000}", 60000 ),
			'[' . implode( ',', array_fill( 0, 5600, $object ) ) . ']',
		);
		$mask   = new \ReflectionMethod( Logger::class, 'mask' );
		$mask->setAccessible( true );

		foreach ( $inputs as $input ) {
			$this->assertGreaterThan( 500000, strlen( $input ) );
			$start = microtime( true );
			$this->log_exception( $input );
			$elapsed = microtime( true ) - $start;
			$this->assertLessThan( 0.5, $elapsed, sprintf( 'Logger: %d bytes took %.3f s', strlen( $input ), $elapsed ) );

			$piece = substr( $input, 0, 200001 );
			$start = microtime( true );
			$mask->invoke( new Logger(), $piece );
			$elapsed = microtime( true ) - $start;
			$this->assertLessThan( 0.5, $elapsed, sprintf( 'mask(): %d bytes took %.3f s', strlen( $piece ), $elapsed ) );
		}
	}

	/**
	 * Review-169-06d92a2 A: a JSON-escaped path is hidden whatever is in
	 * front of its first slash (a scheme, a word), as on the raw text.
	 */
	public function test_json_escaped_path_after_a_word_or_scheme_is_hidden() {
		$cases = array(
			'{"file":"file:\/\/\/home\/alice smith\/wp-config.php"}' => 'file:[path]/wp-config.php',
			'{"f":"phar:\/\/\/home\/alice\/site\/x.phar"}' => 'phar:[path]/x.phar',
			'{"cwd":"src\/home\/alice\/x"}'                => 'src[path]/x',
			'data:{"dir":"x\/home\/alice\/site"}'          => 'x[path]/site',
			'{"path":"wp-content\/uploads\/alice\/passport.jpg"}' => 'wp-content[path]/passport.jpg',
			'{"url":"https:\/\/example.com\/home\/alice\/x.php"}' => 'https:[path]/x.php',
		);
		foreach ( $cases as $message => $expected ) {
			$this->log_exception( $message );
			$logged = $this->logged();
			$this->assertStringContainsString( $expected, $logged, $message );
		}
		$this->assertStringNotContainsString( 'alice', $logged );
		$this->assertStringNotContainsString( 'smith', $logged );
	}

	/**
	 * Review-169-06d92a2 A: file:// and phar:// with an empty host are
	 * followed by a local path; a URL path after a host stays readable.
	 */
	public function test_file_and_phar_url_with_an_empty_host_hide_the_path() {
		$this->log_exception( 'open file:///home/alice smith/wp-config.php failed' );
		$this->log_exception( 'include phar:///home/alice/site/x.phar/a.php' );
		$this->log_exception( 'see https://example.com/docs/x.php' );
		$logged = $this->logged();

		$this->assertStringContainsString( 'open file://[path]/wp-config.php failed', $logged );
		$this->assertStringContainsString( 'include phar://[path]/a.php', $logged );
		$this->assertStringContainsString( 'see https://example.com/docs/x.php', $logged );
		$this->assertStringNotContainsString( 'alice', $logged );
		$this->assertStringNotContainsString( 'smith', $logged );
	}

	/**
	 * Review-169-06d92a2 B: a key after a glued scheme word ("CdBearer
	 * token= <value>") is no scheme value; the key=value rule masks the value.
	 */
	public function test_glued_scheme_word_leaves_a_key_to_the_key_rule() {
		$cases = array(
			'x CdBearer token= {"k":")secretQ3Z'    => 'CdBearer token= ***',
			'token=Q0ZBasic token= CdQ1Z'           => 'token=*** token= ***',
			'Q0Z/home/%Q1ZBasic ，Basic Q2Z%Basic x' => '，Basic ***',
			'auth failed: Bearer token= secretQ4Z'  => 'Bearer token= ***',
		);
		foreach ( $cases as $message => $expected ) {
			$this->log_exception( $message );
			$this->assertStringContainsString( $expected, $this->logged(), $message );
		}
		$logged = $this->logged();
		foreach ( array( 'secretQ3Z', 'CdQ1Z', 'Q2Z', 'secretQ4Z' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $logged );
		}
	}

	/**
	 * Review-169-06d92a2 differential fuzz: a scheme value leaves a query
	 * string, a key and a glued scheme to their own rules, so nothing that
	 * e423f4b masked is shown.
	 */
	public function test_scheme_value_leaves_a_query_or_key_to_its_rule() {
		$cases = array(
			'Bearer Bearer ?@{"k":"Q0Z~(=SELECT .'         => 'Q0Z',
			'Basic Basic /home/.token=\'Q1ZQ2ZSELECT .Q3Z' => 'Q1Z',
			' Q0ZBearer pw=.)?{"k":"!，Q1Ztoken='           => 'Q1Z',
			'"Q0Z#|token=Q1ZBearer https://|?\')~Q2Z'      => 'Q2Z',
			'Bearer token=&Q0ZQ1Z&"/home/x'                => 'Q0Z',
			'Bearer Q0Z/bearerQ1ZQ2ZBearer token=@:{"k":"\'!Q3Z' => 'Q3Z',
			'Basic ~Basic  ~%?Q0Z"}|{"k":"AbQ1Zpw="'       => 'Q1Z',
		);
		foreach ( $cases as $message => $secret ) {
			$this->log_exception( $message );
			$line = (string) strrchr( "\n" . rtrim( $this->logged() ), "\n" );
			$this->assertStringNotContainsString( $secret, $line, $message );
		}
	}

	/**
	 * Review-169-06d92a2 differential fuzz: a key run with an escaped slash
	 * is masked whole, but leaves a path it is part of, a word after it and
	 * a key glued behind a hex key to their rules.
	 */
	public function test_escaped_key_run_leaves_paths_and_words_to_their_rules() {
		$cases = array(
			'CdZm9vYmFy4QWxY2VkZm9vYmFy4QWxY2VkQ0Z\/Q1Z，Q2Z/' => 'Q2Z',
			'Q1Z.deadbeefcafe0123deadbeefcafe0123/Zm9vYmFy4QWxY2VkZm9vYmFy4QWxY2VkQ2ZQ3ZBearer x' => 'Q2Z',
			'deadbeefcafe0123deadbeefcafe0123\/Basic Q0Zx.php' => 'Q0Z',
			'Zm9vYmFy4QWxY2VkZm9vYmFy4QWxY2Vk\/token=Q1Ztoken=' => 'Q1Z',
			'%Zm9vYmFy4QWxY2VkZm9vYmFy4QWxY2Vk\/Bearer Q1Z中文' => 'Q1Z',
			'& WHERE 中文(Ab|/Q0Z&Zm9vYmFy4QWxY2VkZm9vYmFy4QWxY2Vk\/Q1ZQ2Z' => 'Q0Z',
			'Q2Z\/Q3ZZm9vYmFy4QWxY2VkZm9vYmFy4QWxY2Vk@Updater2x.phpQ4ZQ5Z WHERE ' => 'Q4Z',
			'smithQ1Z?(Q2Z"deadbeefcafe0123deadbeefcafe0123Q3Z\/=' => 'Q2Z',
			'pw=x@bearerQ0ZZm9vYmFy4QWxY2VkZm9vYmFy4QWxY2VkQ1Z\/AbQ2Z/home/https://Q3Z=Q4Z?Q5Z' => 'Q5Z',
			'张 三!\\\\Q0Z\/Q1Zhttps://中文' => 'Q0Z',
			'Q0Z，\\\\\\/Cd|Q1ZQ2Z/Q3Z'   => 'Q1Z',
		);
		foreach ( $cases as $message => $secret ) {
			$this->log_exception( $message );
			$line = (string) strrchr( "\n" . rtrim( $this->logged() ), "\n" );
			$this->assertStringNotContainsString( $secret, $line, $message );
		}
		$this->log_exception( 'x "Zm9vYmFy4QWx\/Y2VkTOPSECRETab12cd34\/Zm9vYmFy4QWxY2Vk"' );
		$this->assertStringContainsString( '[RuntimeException: x "***" @ ', $this->logged() );
	}

	/**
	 * The rules changed for review-169-06d92a2 stay linear on 200 KB through
	 * mask() alone (no length cap in front).
	 */
	public function test_review_169_06d92a2_rules_are_linear_without_the_cap() {
		$mask = new \ReflectionMethod( Logger::class, 'mask' );
		$mask->setAccessible( true );

		$inputs = array(
			'bearer spaced'       => str_repeat( 'Bearer ', 28000 ),
			'basic spaced'        => str_repeat( 'Basic ', 33000 ),
			'bearer query'        => str_repeat( 'Bearer a?b=1 ', 15000 ),
			'bearer keys'         => str_repeat( 'Bearer a&token=b ', 12000 ),
			'glued bearer key'    => str_repeat( 'xBearer token= ', 13000 ),
			'escaped userinfo'    => str_repeat( 'x:\\/\\/a@', 25000 ),
			'escaped run, word'   => str_repeat( 'Ab1\\/Basic ', 18000 ),
			'escaped run, paths'  => str_repeat( 'Ab1\\/a/', 28000 ),
			'escaped run, scheme' => str_repeat( 'Ab1\\/x/https://', 13000 ),
			'escaped unc'         => str_repeat( '\\\\a\\/', 33000 ),
			'escaped file url'    => str_repeat( 'file:\\/\\/\\/a\\/', 14000 ),
		);
		foreach ( $inputs as $name => $input ) {
			$start = microtime( true );
			$mask->invoke( new Logger(), $input );
			$elapsed = microtime( true ) - $start;
			$this->assertLessThan( 0.5, $elapsed, sprintf( '%s: %d bytes took %.3f s', $name, strlen( $input ), $elapsed ) );
		}
	}

	/**
	 * Review-169-b588ed3: a 1200-byte cut that ends inside "?name" before its
	 * "=" (also after the run-join rounds dropped "=value\"...") drops the
	 * name from the "?" on: "#?name(=value\"..." kept "#?name(" from
	 * 61a5b39 on, where e423f4b hid it. Neither the name nor the value is
	 * shown wherever the cut falls.
	 */
	public function test_cut_inside_a_query_name_drops_it() {
		$this->log_exception( str_repeat( 'ab', 585 ) . '#?Ab1cdef(=Vv7secretval"beef1234 tail' . str_repeat( ' z', 200 ) );
		$line = (string) strrchr( "\n" . rtrim( $this->logged() ), "\n" );
		$this->assertStringContainsString( '[RuntimeException: ***#…', $line );

		foreach ( array( '#?Ab1cdef(=', '#?Ab1cdef!=', '?Ab1cdef(=' ) as $query ) {
			foreach ( array( '!', '"', "'" ) as $join ) {
				for ( $prefix = 1160; $prefix <= 1215; $prefix++ ) {
					$message = substr( str_repeat( 'ab', 640 ), 0, $prefix ) . $query . 'Vv7secretval' . $join . 'beef1234 tail' . str_repeat( ' z', 200 );
					$this->log_exception( $message );
					$line = (string) strrchr( "\n" . rtrim( $this->logged() ), "\n" );
					$this->assertStringNotContainsString( 'Ab1cdef', $line, $query . $join . ' after ' . $prefix );
					$this->assertStringNotContainsString( 'Vv7secretval', $line, $query . $join . ' after ' . $prefix );
				}
			}
		}

		// Only the open name goes: the text in front of it stays.
		$this->log_exception( str_repeat( '错', 390 ) . '#?Ab1cdef(=Vv7secretval"beef1234 tail' . str_repeat( ' z', 200 ) );
		$line = (string) strrchr( "\n" . rtrim( $this->logged() ), "\n" );
		$this->assertStringContainsString( '[RuntimeException: ' . str_repeat( '错', 100 ) . '…', $line );
	}


	/**
	 * Logger follow-ups: file://localhost and mixed-case File:/// hide the path.
	 */
	public function test_file_url_localhost_and_mixed_case_hide_the_path() {
		$cases = array(
			'open file://localhost/home/alice smith/wp-config.php failed' => 'open file://[path]/wp-config.php failed',
			'open File:///home/alice smith/wp-config.php failed' => 'open File://[path]/wp-config.php failed',
			'open fIlE:///home/alice/x.php failed' => 'open fIlE://[path]/x.php failed',
			'include phar://localhost/home/alice/site/x.phar/a.php' => 'include phar://[path]/a.php',
		);
		foreach ( $cases as $message => $expected ) {
			$this->log_exception( $message );
			$logged = $this->logged();
			$this->assertStringContainsString( $expected, $logged, $message );
		}
		$logged = $this->logged();
		$this->assertStringNotContainsString( 'alice', $logged );
		$this->assertStringNotContainsString( 'smith', $logged );
		$this->assertStringNotContainsString( 'localhost', $logged );
	}

	/**
	 * Logger follow-ups: JSON-escaped Windows / UNC paths with spaces hide the user.
	 */
	public function test_json_escaped_windows_and_unc_paths_with_spaces_are_hidden() {
		$cases = array(
			'{"path":"C:\\\\Users\\\\Alice Smith\\\\Documents\\\\secret.txt"}' => '[path]/secret.txt',
			'{"path":"\\\\\\\\server\\\\share name\\\\alice smith\\\\secret.txt"}' => '[path]/secret.txt',
			'{"path":"C:\\\/Users\\\/Alice Smith\\\/Documents\\\/secret.txt"}' => '[path]/secret.txt',
			'{"path":"\\\\\\\\server\\\/share name\\\/alice smith\\\/secret.txt"}' => '[path]/secret.txt',
		);
		foreach ( $cases as $message => $expected ) {
			$this->log_exception( $message );
			$logged = $this->logged();
			$this->assertStringContainsString( $expected, $logged, $message );
		}
		$logged = $this->logged();
		foreach ( array( 'Alice', 'alice', 'Smith', 'smith', 'share name', 'Users', 'Documents', 'server' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $logged );
		}
	}

	/**
	 * Logger follow-ups: untruncated "#?name(:" / "#?name(@" hide name and value.
	 */
	public function test_query_name_with_colon_or_at_separator_is_hidden() {
		$cases = array(
			'#?Ab1cdef(:Vv7secretval"beef1234' => array( 'Ab1cdef', 'Vv7secretval' ),
			'#?Ab1cdef(@Vv7secretval"beef1234' => array( 'Ab1cdef', 'Vv7secretval' ),
			'?token(:hunter2pass'              => array( 'token', 'hunter2pass' ),
			'?token(@hunter2pass'              => array( 'token', 'hunter2pass' ),
		);
		foreach ( $cases as $message => $secrets ) {
			$this->log_exception( $message );
			$line = (string) strrchr( "\n" . rtrim( $this->logged() ), "\n" );
			foreach ( $secrets as $secret ) {
				$this->assertStringNotContainsString( $secret, $line, $message );
			}
		}
	}

	/**
	 * Logger follow-ups: review-169-reply-b588ed3 unclosed SQL literal samples.
	 */
	public function test_unclosed_sql_literal_samples_hide_markers() {
		$samples = array(
			'IN : Updater2Q0ZUpdater2https://?Q1Z|)Cd{"k":"pw=SELECT \/ FROM https://\Q2Z\'',
			'SELECT  FROM ?Q0Z"}Q1Z~\/"}Q2Z，{"k":"Updater2==',
		);
		foreach ( $samples as $message ) {
			$this->log_exception( $message );
			$line = (string) strrchr( "\n" . rtrim( $this->logged() ), "\n" );
			foreach ( array( 'Q0Z', 'Q1Z', 'Q2Z' ) as $marker ) {
				$this->assertStringNotContainsString( $marker, $line, $message );
			}
		}
	}

	/**
	 * Logger follow-ups: drop_open_* forward read is capped (~4KB).
	 */
	public function test_drop_open_forward_read_is_capped() {
		$scrub = new \ReflectionMethod( Logger::class, 'scrub' );
		$scrub->setAccessible( true );
		$logger = new Logger();

		// Cut ends inside "?name"; terminator "=" sits just past the 4KB cap.
		$prefix  = str_repeat( 'ab', 600 );
		$open    = '#?Ab1cdef';
		$gap     = str_repeat( 'x', 5000 );
		$message = $prefix . $open . $gap . '=Vv7secretval"beef' . str_repeat( ' z', 200 );
		$out     = $scrub->invoke( $logger, $message );
		$this->assertStringNotContainsString( 'Ab1cdef', $out );
		$this->assertStringNotContainsString( 'Vv7secretval', $out );

		// Userinfo: cut ends inside user; "@host" past the cap → drop.
		$message = str_repeat( 'ab', 600 ) . 'https://bob' . str_repeat( 'x', 5000 ) . ':pw@host.example/x' . str_repeat( ' z', 200 );
		$out     = $scrub->invoke( $logger, $message );
		$this->assertStringNotContainsString( 'bob', $out );
		$this->assertStringNotContainsString( ':pw@', $out );
	}
}
