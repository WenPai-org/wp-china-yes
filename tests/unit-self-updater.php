<?php
/**
 * Offline unit tests for wp-china-yes Update URI, SelfUpdater, and wpcy_is_available().
 *
 * Run: php tests/unit-self-updater.php
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

// Minimal offline WordPress hook & WP_Error stubs.
$GLOBALS['wpcy_test_filters']       = array();
$GLOBALS['wpcy_test_filter_values'] = array();

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public string $code;
		public string $message;

		public function __construct( string $code = '', string $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		$GLOBALS['wpcy_test_filters'][ $tag ][] = array(
			'callback'      => $callback,
			'priority'      => $priority,
			'accepted_args' => $accepted_args,
		);
		return true;
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( string $tag, $value, ...$args ) {
		if ( array_key_exists( $tag, $GLOBALS['wpcy_test_filter_values'] ) ) {
			return $GLOBALS['wpcy_test_filter_values'][ $tag ];
		}
		return $value;
	}
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'WenPai\\ChinaYes\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$file = dirname( __DIR__ ) . '/src/' . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once dirname( __DIR__ ) . '/src/Core/CloudCompliance.php';
require_once dirname( __DIR__ ) . '/src/Core/SelfUpdater.php';

use WenPai\ChinaYes\Core\SelfUpdater;

$pass = 0;
$fail = 0;

function wpcy_assert( bool $cond, string $label ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "PASS: {$label}\n";
	} else {
		++$fail;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
}

// 1. Plugin header checks (Update URI, Tested up to 7.2, D-56 Plugin Name & Description, wpcy_is_available present).
$main_file = file_get_contents( dirname( __DIR__ ) . '/wp-china-yes.php' );
wpcy_assert( is_string( $main_file ), 'wp-china-yes.php readable' );
wpcy_assert( false !== strpos( $main_file, "Plugin Name: 文派叶子\n" ), 'Plugin Name aligned to pure-Chinese 文派叶子 (D-56)' );
wpcy_assert( false !== strpos( $main_file, 'Description: 文派叶子（WPCY.COM）：' ), 'Description starts with 文派叶子（WPCY.COM）： (D-56)' );
wpcy_assert( false !== strpos( $main_file, 'Update URI: https://updates.wenpai.net' ), 'Update URI declared in plugin header' );
wpcy_assert( false !== strpos( $main_file, 'Tested up to: 7.2' ), 'Tested up to aligned to 7.2' );
wpcy_assert( false !== strpos( $main_file, 'function wpcy_is_available(): bool' ), 'wpcy_is_available() declared in wp-china-yes.php' );
wpcy_assert( false !== strpos( $main_file, "version_compare( PHP_VERSION, '8.0.0', '<' )" ), 'wp-china-yes.php has PHP 8.0 runtime guard' );
$bisheng_pos = strpos( $main_file, "'bisheng_plugin_manifests'" );
$boot_pos    = strpos( $main_file, 'Plugin::boot()' );
wpcy_assert( false !== $bisheng_pos && false !== $boot_pos && $bisheng_pos < $boot_pos, 'bisheng_plugin_manifests registered before early Plugin::boot() return' );

// 2. Ruleset.php cravatar.cn transition comment check.
$ruleset_src = file_get_contents( dirname( __DIR__ ) . '/src/Privacy/DataResidency/Ruleset.php' );
wpcy_assert(
	is_string( $ruleset_src ) && false !== strpos( $ruleset_src, '历史 301 重定向兼容保护' ) && false !== strpos( $ruleset_src, "'cravatar.cn'" ),
	'Ruleset.php preserves cravatar.cn with legacy 301 transition comment'
);

// 3. Default hook registration.
$GLOBALS['wpcy_test_filters']       = array();
$GLOBALS['wpcy_test_filter_values'] = array();
$calls                              = 0;
$updater                            = new SelfUpdater(
	'wp-china-yes/wp-china-yes.php',
	'3.9.3',
	static function ( string $url, array $args, bool $is_post ) use ( &$calls ) {
		++$calls;
		if ( $is_post && false !== strpos( $url, '/update-check' ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'plugins' => array(
							'wp-china-yes/wp-china-yes.php' => array(
								'id'           => 'wp-china-yes/wp-china-yes.php',
								'slug'         => 'wp-china-yes',
								'version'      => '4.0.0',
								'url'          => 'https://example.org/invalid',
								'package'      => 'https://updates.wenpai.net/downloads/wp-china-yes-4.0.0.zip',
								'icons'        => array(
									'1x'  => 'https://wpcy.com/icon-128.png',
									'svg' => 'https://wpcy.com/broken.svg',
								),
								'tested'       => '7.2',
								'requires_php' => '8.0',
							),
						),
					)
				),
			);
		}
		if ( ! $is_post && false !== strpos( $url, '/plugins/wp-china-yes/info' ) ) {
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode(
					array(
						'name'          => 'WPCY.COM',
						'slug'          => 'wp-china-yes',
						'version'       => '4.0.0',
						'homepage'      => 'https://wpcy.com',
						'download_link' => 'https://updates.wenpai.net/downloads/wp-china-yes-4.0.0.zip',
					)
				),
			);
		}
		return array(
			'response' => array( 'code' => 404 ),
			'body'     => '',
		);
	}
);
wpcy_assert( $updater->is_registered(), 'SelfUpdater registers hooks by default' );
wpcy_assert( isset( $GLOBALS['wpcy_test_filters']['update_plugins_updates.wenpai.net'] ), 'registers update_plugins_updates.wenpai.net filter' );
wpcy_assert( isset( $GLOBALS['wpcy_test_filters']['plugins_api'] ), 'registers plugins_api filter' );

// 4. Pass-through for unrelated plugins (zero HTTP calls).
$other = $updater->check_update( false, array(), 'other-plugin/other.php', array() );
wpcy_assert( false === $other && 0 === $calls, 'check_update passes through unrelated plugins with 0 HTTP calls' );

// 5. Yield without duplicate HTTP call when $update is already populated.
$existing = (object) array( 'new_version' => '4.0.1' );
$yielded  = $updater->check_update( $existing, array(), 'wp-china-yes/wp-china-yes.php', array() );
wpcy_assert( $yielded === $existing && 0 === $calls, 'check_update yields when update object already populated' );

// 6. Upgrade response when remote version > current version (svg stripped, homepage normalized).
$res = $updater->check_update( false, array(), 'wp-china-yes/wp-china-yes.php', array() );
wpcy_assert( is_object( $res ) && '4.0.0' === $res->new_version, 'check_update returns upgrade object for newer version' );
wpcy_assert( ! isset( $res->icons['svg'] ) && isset( $res->icons['1x'] ), 'normalize_update_assets strips svg icon' );
wpcy_assert( 'https://wpcy.com' === $res->url, 'normalize_update_assets enforces wpcy.com homepage fallback' );

// 7. plugins_api returns info for wp-china-yes and passes through other slugs/actions.
$info = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'wp-china-yes' ) );
wpcy_assert( is_object( $info ) && 'WPCY.COM' === $info->name && '4.0.0' === $info->version, 'plugin_info returns metadata for wp-china-yes' );
$other_info = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'other-plugin' ) );
wpcy_assert( false === $other_info, 'plugin_info passes through unrelated slugs' );

// 8. Override filter yields without registering hooks.
$GLOBALS['wpcy_test_filters']       = array();
$GLOBALS['wpcy_test_filter_values'] = array( 'wpcy_updater_override' => true );
$overridden                         = new SelfUpdater( 'wp-china-yes/wp-china-yes.php', '3.9.3' );
wpcy_assert( ! $overridden->is_registered() && empty( $GLOBALS['wpcy_test_filters'] ), 'wpcy_updater_override yields cleanly' );

$GLOBALS['wpcy_test_filters']       = array();
$GLOBALS['wpcy_test_filter_values'] = array( 'wenpai_updater_override' => true );
$overridden2                        = new SelfUpdater( 'wp-china-yes/wp-china-yes.php', '3.9.3' );
wpcy_assert( ! $overridden2->is_registered() && empty( $GLOBALS['wpcy_test_filters'] ), 'wenpai_updater_override yields cleanly' );

// 9. Silent degradation on HTTP 500, invalid JSON, WP_Error, and thrown exception.
$GLOBALS['wpcy_test_filter_values'] = array();
foreach (
	array(
		'http_500'  => static fn() => array(
			'response' => array( 'code' => 500 ),
			'body'     => 'error',
		),
		'bad_json'  => static fn() => array(
			'response' => array( 'code' => 200 ),
			'body'     => '{bad-json',
		),
		'wp_error'  => static fn() => new WP_Error( 'http_request_failed', 'timeout' ),
		'exception' => static function () {
			throw new RuntimeException( 'network down' );
		},
	) as $case => $transport
) {
	$u   = new SelfUpdater( 'wp-china-yes/wp-china-yes.php', '3.9.3', $transport );
	$out = $u->check_update( false, array(), 'wp-china-yes/wp-china-yes.php', array() );
	wpcy_assert( false === $out, "check_update silently degrades on {$case}" );
}

// 10. Public wpcy_is_available() probe runtime check via isolated definition.
if ( ! defined( 'CHINA_YES_VERSION' ) ) {
	define( 'CHINA_YES_VERSION', '3.9.3' );
}
if ( ! function_exists( 'wpcy_is_available' ) ) {
	function wpcy_is_available(): bool {
		return defined( 'CHINA_YES_VERSION' ) && '' !== (string) CHINA_YES_VERSION;
	}
}
wpcy_assert( true === wpcy_is_available(), 'wpcy_is_available() returns true when CHINA_YES_VERSION is defined' );

wpcy_assert( 5 === SelfUpdater::HTTP_TIMEOUT, 'SelfUpdater HTTP timeout capped at 5s' );
wpcy_assert( 900 === SelfUpdater::NEG_CACHE_TTL, 'SelfUpdater negative cache TTL set to 900s' );

echo "\nSUMMARY: pass={$pass} fail={$fail}\n";
exit( 0 === $fail ? 0 : 1 );
