<?php
/**
 * Offline unit tests for wp-china-yes zero-dependency PSR-4 fallback autoloader.
 *
 * Verifies that WenPai\ChinaYes\* classes and sibling traits load cleanly when
 * vendor/autoload.php is absent, while ignoring foreign namespaces and guarding
 * against path traversal.
 *
 * Run: php tests/unit-autoload-fallback.php
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $root . '/' );
}
if ( ! defined( 'CHINA_YES_SKIP_BOOT' ) ) {
	define( 'CHINA_YES_SKIP_BOOT', true );
}

if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url( string $file ): string {
		return 'https://example.test/wp-content/plugins/wp-china-yes/';
	}
}
if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( string $file ): string {
		return rtrim( dirname( $file ), '/\\' ) . '/';
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return true;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		return true;
	}
}

$pass = 0;
$fail = 0;

function wpcy_af_assert( bool $cond, string $label ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "PASS: {$label}\n";
	} else {
		++$fail;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
}

// 1. Precondition: vendor/autoload.php must not be required for this test.
wpcy_af_assert(
	! is_readable( $root . '/vendor/autoload.php' ),
	'vendor/autoload.php absent in worktree (exercising fallback path)'
);

// 2. Load wp-china-yes.php directly to trigger fallback autoloader registration.
require_once $root . '/wp-china-yes.php';
wpcy_af_assert( function_exists( 'wpcy_is_available' ) && wpcy_is_available(), 'wpcy_is_available() returns true' );
wpcy_af_assert( function_exists( 'wpcy_register_fallback_autoloader' ), 'wpcy_register_fallback_autoloader() defined' );

// 3. Verify representative core classes resolve via fallback PSR-4 autoloader.
$classes = array(
	'WenPai\\ChinaYes\\Core\\Plugin',
	'WenPai\\ChinaYes\\Core\\SelfUpdater',
	'WenPai\\ChinaYes\\Admin\\AdminModule',
	'WenPai\\ChinaYes\\Config\\Repository',
	'WenPai\\ChinaYes\\Rest\\RestModule',
	'WenPai\\ChinaYes\\Privacy\\DataResidency\\Ruleset',
);
foreach ( $classes as $class_name ) {
	wpcy_af_assert( class_exists( $class_name ), "class autoloads: {$class_name}" );
}

// 4. Verify Wave 94 sibling traits resolve cleanly via fallback PSR-4 autoloader.
$traits = array(
	'WenPai\\ChinaYes\\Admin\\AdminModuleWidgetsTrait',
	'WenPai\\ChinaYes\\Config\\RepositoryInternalsTrait',
	'WenPai\\ChinaYes\\Rest\\RestModuleRoutesTrait',
	'WenPai\\ChinaYes\\Privacy\\DataResidency\\RulesetVerifyTrait',
);
foreach ( $traits as $trait_name ) {
	wpcy_af_assert( trait_exists( $trait_name ), "trait autoloads: {$trait_name}" );
}

// 5. Verify non-matching namespaces, missing classes, and traversal attempts fail gracefully.
wpcy_af_assert( ! class_exists( 'OtherVendor\\Foreign\\MissingClass' ), 'foreign namespace ignored gracefully' );
wpcy_af_assert( ! class_exists( 'WenPai\\ChinaYes\\DoesNotExist\\MissingClass' ), 'missing WenPai\\ChinaYes class returns false' );
wpcy_af_assert( ! class_exists( 'WenPai\\ChinaYes\\..\\wp-china-yes' ), 'path traversal attempt ignored safely' );

// 6. Verify wp-china-yes.php remains strictly <= 500 lines.
$main_lines = count( file( $root . '/wp-china-yes.php' ) ?: array() );
wpcy_af_assert( $main_lines > 0 && $main_lines <= 500, "wp-china-yes.php line count <= 500 ({$main_lines}L)" );

echo "\nSummary: {$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
