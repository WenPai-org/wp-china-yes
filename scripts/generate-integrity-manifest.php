#!/usr/bin/env php
<?php
/**
 * Generate or verify the deterministic `wpcy-integrity.json` release manifest.
 *
 * Usage:
 *   php scripts/generate-integrity-manifest.php [--dir <plugin-root>] [--out <path>] [--version <ver>]
 *   php scripts/generate-integrity-manifest.php [--dir <plugin-root>] [--out <path>] --verify
 *
 * Optional environment variables:
 *   WPCY_INTEGRITY_PRIVATE_KEY  Base64 Ed25519 secret key (64-byte secret or 32-byte seed) for detached signing.
 *   WPCY_INTEGRITY_PUBLIC_KEY   Base64 Ed25519 public key (32-byte) to verify `signature` during `--verify`.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 1 );
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wordpress/' );
}

/**
 * Print CLI usage and exit.
 *
 * @param int $code Exit status code.
 */
function wpcy_integrity_usage( int $code = 1 ): void {
	$stream = 0 === $code ? STDOUT : STDERR;
	fwrite(
		$stream,
		"Usage: php scripts/generate-integrity-manifest.php [--dir <plugin-root>] [--out <path>] [--version <ver>] [--verify]\n"
	);
	exit( $code );
}

/**
 * Parse CLI arguments into normalized options.
 *
 * @param list<string> $argv Raw argument vector.
 * @return array{dir: string, out: string, version: string, verify: bool}
 */
function wpcy_integrity_parse_args( array $argv ): array {
	$args    = array_slice( $argv, 1 );
	$dir     = dirname( __DIR__ );
	$out     = '';
	$version = '';
	$verify  = false;
	$count   = count( $args );

	for ( $i = 0; $i < $count; $i++ ) {
		$arg = $args[ $i ];
		if ( '--help' === $arg || '-h' === $arg ) {
			wpcy_integrity_usage( 0 );
		}
		if ( '--verify' === $arg ) {
			$verify = true;
			continue;
		}
		if ( '--dir' === $arg ) {
			if ( $i + 1 >= $count ) {
				fwrite( STDERR, "Missing value for --dir\n" );
				wpcy_integrity_usage( 1 );
			}
			++$i;
			$dir = $args[ $i ];
			continue;
		}
		if ( 0 === strpos( $arg, '--dir=' ) ) {
			$dir = substr( $arg, 6 );
			continue;
		}
		if ( '--out' === $arg ) {
			if ( $i + 1 >= $count ) {
				fwrite( STDERR, "Missing value for --out\n" );
				wpcy_integrity_usage( 1 );
			}
			++$i;
			$out = $args[ $i ];
			continue;
		}
		if ( 0 === strpos( $arg, '--out=' ) ) {
			$out = substr( $arg, 6 );
			continue;
		}
		if ( '--version' === $arg ) {
			if ( $i + 1 >= $count ) {
				fwrite( STDERR, "Missing value for --version\n" );
				wpcy_integrity_usage( 1 );
			}
			++$i;
			$version = $args[ $i ];
			continue;
		}
		if ( 0 === strpos( $arg, '--version=' ) ) {
			$version = substr( $arg, 10 );
			continue;
		}
		fwrite( STDERR, "Unknown argument: {$arg}\n" );
		wpcy_integrity_usage( 1 );
	}

	$dir = rtrim( $dir, '/\\' );
	if ( '' === $dir || ! is_dir( $dir ) ) {
		fwrite( STDERR, "Plugin directory does not exist: {$dir}\n" );
		exit( 1 );
	}

	if ( '' === $out ) {
		$out = $dir . '/' . \WenPai\ChinaYes\Core\CloudCompliance::INTEGRITY_FILE;
	}

	return array(
		'dir'     => $dir,
		'out'     => $out,
		'version' => trim( $version ),
		'verify'  => $verify,
	);
}

/**
 * Load CloudCompliance directly without requiring Composer vendor/.
 *
 * @param string $plugin_dir Target plugin root directory.
 */
function wpcy_integrity_load_compliance( string $plugin_dir ): void {
	if ( class_exists( '\\WenPai\\ChinaYes\\Core\\CloudCompliance' ) ) {
		return;
	}

	$candidates = array(
		rtrim( $plugin_dir, '/\\' ) . '/src/Core/CloudCompliance.php',
		dirname( __DIR__ ) . '/src/Core/CloudCompliance.php',
	);

	foreach ( $candidates as $candidate ) {
		if ( is_readable( $candidate ) ) {
			require_once $candidate;
			if ( class_exists( '\\WenPai\\ChinaYes\\Core\\CloudCompliance' ) ) {
				return;
			}
		}
	}

	fwrite( STDERR, "Unable to load WenPai\\ChinaYes\\Core\\CloudCompliance.\n" );
	exit( 1 );
}

/**
 * Resolve plugin version from `wp-china-yes.php` header.
 *
 * @param string $plugin_dir Plugin root directory.
 */
function wpcy_integrity_detect_version( string $plugin_dir ): string {
	$main_file = $plugin_dir . '/wp-china-yes.php';
	if ( is_readable( $main_file ) ) {
		$head = file_get_contents( $main_file, false, null, 0, 8192 );
		if ( is_string( $head ) && preg_match( '/^\s*\*\s*Version:\s*([^\s]+)/m', $head, $matches ) ) {
			return trim( $matches[1] );
		}
	}
	return '0.0.0';
}

/**
 * Decode an Ed25519 private key (64-byte secret key or 32-byte seed) from Base64.
 *
 * @param string $b64 Base64 encoded key material.
 */
function wpcy_integrity_decode_secret_key( string $b64 ): string {
	if ( ! function_exists( 'sodium_crypto_sign_detached' ) ) {
		fwrite( STDERR, "ext-sodium is required when WPCY_INTEGRITY_PRIVATE_KEY is set.\n" );
		exit( 1 );
	}

	try {
		$raw = sodium_base642bin( trim( $b64 ), SODIUM_BASE64_VARIANT_ORIGINAL );
	} catch ( SodiumException $e ) {
		unset( $e );
		fwrite( STDERR, "WPCY_INTEGRITY_PRIVATE_KEY is not valid Base64.\n" );
		exit( 1 );
	}

	$len = strlen( $raw );
	if ( SODIUM_CRYPTO_SIGN_SECRETKEYBYTES === $len ) {
		return $raw;
	}
	if ( SODIUM_CRYPTO_SIGN_SEEDBYTES === $len ) {
		$keypair = sodium_crypto_sign_seed_keypair( $raw );
		return sodium_crypto_sign_secretkey( $keypair );
	}

	fwrite( STDERR, "WPCY_INTEGRITY_PRIVATE_KEY must decode to 32-byte seed or 64-byte Ed25519 secret key.\n" );
	exit( 1 );
}

/**
 * Verify an existing manifest file against the plugin root directory.
 *
 * @param string $dir Plugin root directory.
 * @param string $out Manifest JSON path.
 */
function wpcy_integrity_verify( string $dir, string $out ): int {
	if ( ! is_readable( $out ) ) {
		fwrite( STDERR, "Manifest not readable: {$out}\n" );
		return 1;
	}

	$raw     = file_get_contents( $out );
	$decoded = is_string( $raw ) ? json_decode( $raw, true ) : null;
	if ( ! is_array( $decoded ) ) {
		fwrite( STDERR, "Manifest is not valid JSON: {$out}\n" );
		return 1;
	}

	if ( ( $decoded['schema_version'] ?? null ) !== \WenPai\ChinaYes\Core\CloudCompliance::INTEGRITY_SCHEMA_VERSION ) {
		fwrite( STDERR, "Unsupported or missing schema_version.\n" );
		return 1;
	}
	if ( ( $decoded['product'] ?? '' ) !== 'wp-china-yes' ) {
		fwrite( STDERR, "Unexpected product identifier in manifest.\n" );
		return 1;
	}
	if ( ( $decoded['algorithm'] ?? '' ) !== 'sha256' ) {
		fwrite( STDERR, "Unsupported hash algorithm in manifest.\n" );
		return 1;
	}
	if ( ! isset( $decoded['files'] ) || ! is_array( $decoded['files'] ) || array() === $decoded['files'] ) {
		fwrite( STDERR, "Manifest files map is empty or invalid.\n" );
		return 1;
	}

	$declared_sig = isset( $decoded['build_sig'] ) && is_string( $decoded['build_sig'] )
		? strtolower( trim( $decoded['build_sig'] ) )
		: '';
	if ( ! preg_match( '/^[0-9a-f]{64}$/', $declared_sig ) ) {
		fwrite( STDERR, "Manifest build_sig is missing or not a 64-char SHA-256 hex digest.\n" );
		return 1;
	}

	$errors = array();
	foreach ( \WenPai\ChinaYes\Core\CloudCompliance::COVERED_FILES as $required_rel ) {
		if ( ! isset( $decoded['files'][ $required_rel ] ) || ! is_string( $decoded['files'][ $required_rel ] ) ) {
			$errors[] = "missing covered file entry: {$required_rel}";
		}
	}

	$normalized_files = array();
	foreach ( $decoded['files'] as $rel_path => $expected_hash ) {
		if ( ! is_string( $rel_path ) || ! is_string( $expected_hash ) ) {
			$errors[] = 'invalid non-string file entry in manifest';
			continue;
		}
		$rel = ltrim( str_replace( '\\', '/', $rel_path ), '/' );
		if ( '' === $rel || false !== strpos( $rel, '..' ) ) {
			$errors[] = "unsafe path in manifest: {$rel_path}";
			continue;
		}
		$expected_norm            = strtolower( trim( $expected_hash ) );
		$normalized_files[ $rel ] = $expected_norm;

		$abs = $dir . '/' . $rel;
		if ( ! is_readable( $abs ) ) {
			$errors[] = "missing file on disk: {$rel}";
			continue;
		}
		$actual = hash_file( 'sha256', $abs );
		if ( ! is_string( $actual ) || ! hash_equals( $expected_norm, strtolower( $actual ) ) ) {
			$errors[] = "checksum mismatch: {$rel}";
		}
	}

	$computed_sig = \WenPai\ChinaYes\Core\CloudCompliance::compute_build_sig( $normalized_files );
	if ( ! hash_equals( $computed_sig, $declared_sig ) ) {
		$errors[] = "build_sig mismatch: declared={$declared_sig} computed={$computed_sig}";
	}

	$default_manifest = realpath( $dir . '/' . \WenPai\ChinaYes\Core\CloudCompliance::INTEGRITY_FILE );
	$target_manifest  = realpath( $out );
	if ( false !== $default_manifest && $default_manifest === $target_manifest ) {
		$runtime_report = \WenPai\ChinaYes\Core\CloudCompliance::check_integrity( $dir );
		if ( 'ok' !== $runtime_report['status'] || ! $runtime_report['clean'] ) {
			$errors[] = 'CloudCompliance::check_integrity() reported ' . $runtime_report['status'];
		}
	}

	$pub_key_b64 = getenv( 'WPCY_INTEGRITY_PUBLIC_KEY' );
	if ( is_string( $pub_key_b64 ) && '' !== trim( $pub_key_b64 ) ) {
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			$errors[] = 'ext-sodium is required when WPCY_INTEGRITY_PUBLIC_KEY is set';
		} elseif ( empty( $decoded['signature'] ) || ! is_string( $decoded['signature'] ) ) {
			$errors[] = 'manifest signature is missing while WPCY_INTEGRITY_PUBLIC_KEY is set';
		} else {
			try {
				$pub_key = sodium_base642bin( trim( $pub_key_b64 ), SODIUM_BASE64_VARIANT_ORIGINAL );
				$sig_bin = sodium_base642bin( trim( $decoded['signature'] ), SODIUM_BASE64_VARIANT_ORIGINAL );
				$payload = \WenPai\ChinaYes\Core\CloudCompliance::canonical_manifest_payload( $decoded );
				if ( SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pub_key ) || ! sodium_crypto_sign_verify_detached( $sig_bin, $payload, $pub_key ) ) {
					$errors[] = 'Ed25519 signature verification failed';
				}
			} catch ( SodiumException $e ) {
				unset( $e );
				$errors[] = 'invalid Base64 public key or signature';
			}
		}
	}

	if ( array() !== $errors ) {
		foreach ( $errors as $err ) {
			fwrite( STDERR, "FAIL: {$err}\n" );
		}
		return 1;
	}

	fwrite( STDOUT, sprintf( "OK: verified %d files, build_sig=%s\n", count( $normalized_files ), $declared_sig ) );
	return 0;
}

/**
 * Generate a deterministic `wpcy-integrity.json` manifest for `$dir`.
 *
 * @param string $dir     Plugin root directory.
 * @param string $out     Output manifest path.
 * @param string $version Optional explicit version override.
 */
function wpcy_integrity_generate( string $dir, string $out, string $version ): int {
	$covered = \WenPai\ChinaYes\Core\CloudCompliance::COVERED_FILES;
	sort( $covered, SORT_STRING );

	$files   = array();
	$missing = array();
	foreach ( $covered as $rel ) {
		$abs = $dir . '/' . $rel;
		if ( ! is_readable( $abs ) ) {
			$missing[] = $rel;
			continue;
		}
		$digest = hash_file( 'sha256', $abs );
		if ( ! is_string( $digest ) ) {
			fwrite( STDERR, "Failed to hash file: {$abs}\n" );
			return 1;
		}
		$files[ $rel ] = strtolower( $digest );
	}

	if ( array() !== $missing ) {
		fwrite( STDERR, "Cannot generate manifest; missing covered file(s):\n" );
		foreach ( $missing as $rel ) {
			fwrite( STDERR, "  - {$rel}\n" );
		}
		return 1;
	}

	ksort( $files, SORT_STRING );
	$resolved_version = '' !== $version ? $version : wpcy_integrity_detect_version( $dir );
	$build_sig        = \WenPai\ChinaYes\Core\CloudCompliance::compute_build_sig( $files );

	$manifest = array(
		'schema_version' => \WenPai\ChinaYes\Core\CloudCompliance::INTEGRITY_SCHEMA_VERSION,
		'product'        => 'wp-china-yes',
		'version'        => $resolved_version,
		'algorithm'      => 'sha256',
		'generated_at'   => gmdate( 'Y-m-d\TH:i:s\Z' ),
		'files'          => $files,
		'build_sig'      => $build_sig,
	);

	$priv_key_b64 = getenv( 'WPCY_INTEGRITY_PRIVATE_KEY' );
	if ( is_string( $priv_key_b64 ) && '' !== trim( $priv_key_b64 ) ) {
		$secret                = wpcy_integrity_decode_secret_key( $priv_key_b64 );
		$payload               = \WenPai\ChinaYes\Core\CloudCompliance::canonical_manifest_payload( $manifest );
		$signature             = sodium_crypto_sign_detached( $payload, $secret );
		$manifest['signature'] = sodium_bin2base64( $signature, SODIUM_BASE64_VARIANT_ORIGINAL );
	}

	$flags   = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
	$encoded = json_encode( $manifest, $flags );
	if ( ! is_string( $encoded ) || '' === $encoded ) {
		fwrite( STDERR, "Failed to encode integrity manifest JSON.\n" );
		return 1;
	}

	$out_dir = dirname( $out );
	if ( ! is_dir( $out_dir ) && ! mkdir( $out_dir, 0755, true ) && ! is_dir( $out_dir ) ) {
		fwrite( STDERR, "Failed to create output directory: {$out_dir}\n" );
		return 1;
	}

	if ( false === file_put_contents( $out, $encoded . "\n" ) ) {
		fwrite( STDERR, "Failed to write manifest: {$out}\n" );
		return 1;
	}

	fwrite( STDOUT, sprintf( "Generated %s (%d files, build_sig=%s)\n", $out, count( $files ), $build_sig ) );
	return 0;
}

// Pre-scan --dir so CloudCompliance is loaded from the target tree when available.
$pre_dir = dirname( __DIR__ );
foreach ( array_slice( $argv, 1 ) as $idx => $token ) {
	if ( '--dir' === $token && isset( $argv[ $idx + 2 ] ) ) {
		$pre_dir = $argv[ $idx + 2 ];
	} elseif ( 0 === strpos( $token, '--dir=' ) ) {
		$pre_dir = substr( $token, 6 );
	}
}
wpcy_integrity_load_compliance( $pre_dir );

$opts = wpcy_integrity_parse_args( $argv );

if ( $opts['verify'] ) {
	exit( wpcy_integrity_verify( $opts['dir'], $opts['out'] ) );
}

exit( wpcy_integrity_generate( $opts['dir'], $opts['out'], $opts['version'] ) );
