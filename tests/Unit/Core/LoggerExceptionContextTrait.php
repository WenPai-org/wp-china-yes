<?php
/**
 * Shared test harness for LoggerExceptionContextTest suites.
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Core;

use RuntimeException;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Logger;

trait LoggerExceptionContextTrait {

	/**
	 * Temp file the error_log sink writes to.
	 *
	 * @var string
	 */
	private string $log_file = '';

	/**
	 * Previous error_log ini value.
	 *
	 * @var string|false
	 */
	private $previous = false;

	/**
	 * Point error_log at a temp file.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		$file = tempnam( sys_get_temp_dir(), 'wpcy-logger-' );
		$this->assertIsString( $file );
		$this->log_file = $file;
		// phpcs:ignore WordPress.PHP.IniSet.Risky -- capture Logger error_log sink.
		$this->previous = ini_set( 'error_log', $this->log_file );
	}

	/**
	 * Restore error_log and remove the temp file.
	 *
	 * @return void
	 */
	protected function tearDown(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		if ( is_string( $this->previous ) ) {
			// phpcs:ignore WordPress.PHP.IniSet.Risky -- restore error_log sink.
			ini_set( 'error_log', $this->previous );
		} else {
			ini_restore( 'error_log' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_ini_restore -- restore error_log sink.
		}
		if ( file_exists( $this->log_file ) ) {
			unlink( $this->log_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- temp log file.
		}
		parent::tearDown();
	}

	/**
	 * Log one RuntimeException with $message through Logger::error().
	 *
	 * @param string $message Exception message.
	 */
	private function log_exception( string $message ): void {
		( new Logger() )->error( 'Module register() failed: demo', array( 'exception' => new RuntimeException( $message ) ) );
	}

	/**
	 * Captured error_log output.
	 */
	private function logged(): string {
		return (string) file_get_contents( $this->log_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp log, not a remote URL.
	}
}
