<?php
/**
 * Unit tests for `scripts/generate-integrity-manifest.php` and `CloudCompliance` manifest verification.
 *
 * @package WenPai\ChinaYes\Tests\Unit\Core
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Core\CloudCompliance;

/**
 * Verifies deterministic manifest generation, tamper detection, CLI `--verify`, and Ed25519 signing.
 */
final class IntegrityManifestGeneratorTest extends TestCase {

	/**
	 * Temporary staging directories created during tests for cleanup.
	 *
	 * @var list<string>
	 */
	private array $tmp_dirs = array();

	/**
	 * Remove any temporary fixture directories after each test.
	 */
	protected function tearDown(): void {
		foreach ( $this->tmp_dirs as $dir ) {
			$this->remove_tree( $dir );
		}
		$this->tmp_dirs = array();
		parent::tearDown();
	}

	/**
	 * Generator outputs valid schema v1 manifest with deterministic build_sig,
	 * passes CloudCompliance::check_integrity(), and passes `--verify`.
	 */
	public function test_generator_produces_deterministic_manifest_and_passes_runtime_and_cli_verify(): void {
		$stage = $this->stage_covered_files();
		$out   = $stage . '/' . CloudCompliance::INTEGRITY_FILE;

		$gen1 = $this->run_generator( array( '--dir', $stage, '--out', $out ) );
		$this->assertSame( 0, $gen1['exit_code'], 'First generate failed: ' . $gen1['stderr'] );
		$this->assertFileExists( $out );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading temp fixture manifest in unit test.
		$manifest1 = json_decode( (string) file_get_contents( $out ), true );
		$this->assertIsArray( $manifest1 );
		$this->assertSame( 1, $manifest1['schema_version'] );
		$this->assertSame( 'wp-china-yes', $manifest1['product'] );
		$this->assertSame( 'sha256', $manifest1['algorithm'] );
		$this->assertNotEmpty( $manifest1['version'] );
		$this->assertNotEmpty( $manifest1['generated_at'] );
		$this->assertArrayNotHasKey( 'signature', $manifest1 );
		$this->assertIsArray( $manifest1['files'] );
		$this->assertCount( count( CloudCompliance::COVERED_FILES ), $manifest1['files'] );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', (string) $manifest1['build_sig'] );
		$this->assertSame(
			CloudCompliance::compute_build_sig( $manifest1['files'] ),
			$manifest1['build_sig']
		);

		// Re-generating on identical tree yields the exact same deterministic build_sig.
		$gen2 = $this->run_generator( array( '--dir', $stage, '--out', $out ) );
		$this->assertSame( 0, $gen2['exit_code'], 'Second generate failed: ' . $gen2['stderr'] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading temp fixture manifest in unit test.
		$manifest2 = json_decode( (string) file_get_contents( $out ), true );
		$this->assertIsArray( $manifest2 );
		$this->assertSame( $manifest1['build_sig'], $manifest2['build_sig'] );
		$this->assertSame( $manifest1['files'], $manifest2['files'] );

		// Runtime CloudCompliance helpers read build_sig and pass check_integrity().
		$this->assertSame( $manifest1['build_sig'], CloudCompliance::read_build_sig( $stage ) );
		$report = CloudCompliance::check_integrity( $stage );
		$this->assertSame( 'ok', $report['status'] );
		$this->assertTrue( $report['clean'] );
		$this->assertTrue( $report['manifest_present'] );
		$this->assertSame( count( CloudCompliance::COVERED_FILES ), $report['checked_files'] );
		$this->assertSame( array(), $report['mismatches'] );
		$this->assertSame( array(), $report['missing'] );

		// CLI --verify exits 0 on unmodified tree.
		$verify = $this->run_generator( array( '--dir', $stage, '--out', $out, '--verify' ) );
		$this->assertSame( 0, $verify['exit_code'], '--verify should exit 0 on clean tree: ' . $verify['stderr'] );
	}

	/**
	 * Modifying 1 byte in a covered file triggers both CloudCompliance::check_integrity()
	 * mismatch detection and non-zero exit from CLI `--verify`.
	 */
	public function test_single_byte_modification_triggers_tamper_detection(): void {
		$stage  = $this->stage_covered_files();
		$out    = $stage . '/' . CloudCompliance::INTEGRITY_FILE;
		$target = 'src/Admin/WhiteLabel.php';

		$gen = $this->run_generator( array( '--dir', $stage, '--out', $out ) );
		$this->assertSame( 0, $gen['exit_code'], $gen['stderr'] );

		// Append a single byte (space) to a covered file.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tampering isolated temp copy in unit test.
		file_put_contents( $stage . '/' . $target, ' ', FILE_APPEND );

		$report = CloudCompliance::check_integrity( $stage );
		$this->assertSame( 'modified', $report['status'] );
		$this->assertFalse( $report['clean'] );
		$this->assertSame( array( $target ), $report['mismatches'] );

		$verify = $this->run_generator( array( '--dir', $stage, '--out', $out, '--verify' ) );
		$this->assertNotSame( 0, $verify['exit_code'], '--verify must exit non-zero on modified file' );
		$this->assertStringContainsString( $target, $verify['stderr'] );
	}

	/**
	 * Tampering with build_sig inside wpcy-integrity.json is detected by both
	 * CloudCompliance::check_integrity() and CLI `--verify`.
	 */
	public function test_tampered_build_sig_is_detected(): void {
		$stage = $this->stage_covered_files();
		$out   = $stage . '/' . CloudCompliance::INTEGRITY_FILE;

		$gen = $this->run_generator( array( '--dir', $stage, '--out', $out ) );
		$this->assertSame( 0, $gen['exit_code'], $gen['stderr'] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading temp fixture manifest in unit test.
		$manifest              = json_decode( (string) file_get_contents( $out ), true );
		$manifest['build_sig'] = str_repeat( '0', 64 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.json_encode_json_encode -- mutating isolated temp manifest in unit test.
		file_put_contents( $out, (string) json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );

		$report = CloudCompliance::check_integrity( $stage );
		$this->assertSame( 'modified', $report['status'] );
		$this->assertFalse( $report['clean'] );
		$this->assertContains( CloudCompliance::INTEGRITY_FILE, $report['mismatches'] );

		$verify = $this->run_generator( array( '--dir', $stage, '--out', $out, '--verify' ) );
		$this->assertNotSame( 0, $verify['exit_code'], '--verify must fail when build_sig does not match files' );
	}

	/**
	 * Optional Ed25519 signature is attached when WPCY_INTEGRITY_PRIVATE_KEY is set
	 * and verified when WPCY_INTEGRITY_PUBLIC_KEY is provided.
	 */
	public function test_optional_ed25519_signature_generation_and_verification(): void {
		if ( ! function_exists( 'sodium_crypto_sign_keypair' ) ) {
			$this->markTestSkipped( 'ext-sodium is not available.' );
		}

		$stage   = $this->stage_covered_files();
		$out     = $stage . '/' . CloudCompliance::INTEGRITY_FILE;
		$keypair = sodium_crypto_sign_keypair();
		$priv    = sodium_bin2base64( sodium_crypto_sign_secretkey( $keypair ), SODIUM_BASE64_VARIANT_ORIGINAL );
		$pub     = sodium_bin2base64( sodium_crypto_sign_publickey( $keypair ), SODIUM_BASE64_VARIANT_ORIGINAL );

		$gen = $this->run_generator(
			array( '--dir', $stage, '--out', $out ),
			array( 'WPCY_INTEGRITY_PRIVATE_KEY' => $priv )
		);
		$this->assertSame( 0, $gen['exit_code'], $gen['stderr'] );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading temp fixture manifest in unit test.
		$manifest = json_decode( (string) file_get_contents( $out ), true );
		$this->assertIsArray( $manifest );
		$this->assertArrayHasKey( 'signature', $manifest );
		$this->assertIsString( $manifest['signature'] );
		$this->assertNotSame( '', $manifest['signature'] );

		$verify = $this->run_generator(
			array( '--dir', $stage, '--out', $out, '--verify' ),
			array( 'WPCY_INTEGRITY_PUBLIC_KEY' => $pub )
		);
		$this->assertSame( 0, $verify['exit_code'], $verify['stderr'] );

		// Wrong public key fails verification.
		$wrong_pub  = sodium_bin2base64(
			sodium_crypto_sign_publickey( sodium_crypto_sign_keypair() ),
			SODIUM_BASE64_VARIANT_ORIGINAL
		);
		$bad_verify = $this->run_generator(
			array( '--dir', $stage, '--out', $out, '--verify' ),
			array( 'WPCY_INTEGRITY_PUBLIC_KEY' => $wrong_pub )
		);
		$this->assertNotSame( 0, $bad_verify['exit_code'] );
	}

	/**
	 * Copy all covered plugin files into an isolated temporary plugin tree.
	 */
	private function stage_covered_files(): string {
		$repo_root = dirname( __DIR__, 3 );
		$stage     = sys_get_temp_dir() . '/wpcy-manifest-test-' . bin2hex( random_bytes( 6 ) );
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- creating isolated temporary fixture copy in unit test.
		mkdir( $stage, 0755, true );
		$this->tmp_dirs[] = $stage;

		foreach ( CloudCompliance::COVERED_FILES as $rel ) {
			$src = $repo_root . '/' . $rel;
			$dst = $stage . '/' . $rel;
			$dir = dirname( $dst );
			if ( ! is_dir( $dir ) ) {
				mkdir( $dir, 0755, true );
			}
			file_put_contents( $dst, (string) file_get_contents( $src ) );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return $stage;
	}

	/**
	 * Invoke `scripts/generate-integrity-manifest.php` in a subprocess.
	 *
	 * @param array<int, string>    $args Command arguments.
	 * @param array<string, string> $env  Extra environment variables.
	 * @return array{exit_code: int, stdout: string, stderr: string}
	 */
	private function run_generator( array $args, array $env = array() ): array {
		$script  = dirname( __DIR__, 3 ) . '/scripts/generate-integrity-manifest.php';
		$cmd     = array_merge( array( PHP_BINARY, $script ), $args );
		$spec    = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$cur_env = $_ENV;
		if ( array() === $cur_env ) {
			$cur_env = getenv();
			if ( ! is_array( $cur_env ) ) {
				$cur_env = array();
			}
		}
		unset( $cur_env['WPCY_INTEGRITY_PRIVATE_KEY'], $cur_env['WPCY_INTEGRITY_PUBLIC_KEY'] );
		$proc_env = array_merge( $cur_env, $env );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- invoking CLI script in unit test.
		$proc = proc_open( $cmd, $spec, $pipes, dirname( __DIR__, 3 ), $proc_env );
		$this->assertIsResource( $proc, 'Failed to start generator subprocess.' );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing subprocess pipes in unit test.
		fclose( $pipes[0] );
		$stdout = (string) stream_get_contents( $pipes[1] );
		$stderr = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_close -- collecting subprocess exit code in unit test.
		$code = proc_close( $proc );

		return array(
			'exit_code' => $code,
			'stdout'    => $stdout,
			'stderr'    => $stderr,
		);
	}

	/**
	 * Recursively remove a temporary directory created by this test.
	 *
	 * @param string $dir Directory path under system temp directory.
	 */
	private function remove_tree( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		if ( ! is_array( $items ) ) {
			return;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- cleaning isolated temp directory in unit test.
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				$this->remove_tree( $path );
			} else {
				unlink( $path );
			}
		}
		rmdir( $dir );
		// phpcs:enable WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
