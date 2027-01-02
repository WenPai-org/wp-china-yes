<?php
/**
 * Plugin Name: 文派叶子
 * Plugin URI: https://wpcy.com
 * Description: 文派叶子（WPCY.COM）：文派开源生态基础设施插件，提供 WordPress 国内镜像加速、公共前端库与头像加速、菜单收纳与统一站点通行证。
 * Author: 文派开源
 * Author URI: https://wpcy.com
 * Version: 4.0.0
 * Update URI: https://updates.wenpai.net
 * License: GPLv3 or later
 * Text Domain: wp-china-yes
 * Domain Path: /languages
 * Network: True
 * Requires at least: 4.9
 * Tested up to: 7.2
 * Requires PHP: 8.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package WenPai\ChinaYes
 */

defined( 'ABSPATH' ) || exit;

define( 'CHINA_YES_VERSION', '4.0.0' );
define( 'CHINA_YES_PLUGIN_FILE', __FILE__ );
define( 'CHINA_YES_PLUGIN_URL', plugin_dir_url( CHINA_YES_PLUGIN_FILE ) );
define( 'CHINA_YES_PLUGIN_PATH', plugin_dir_path( CHINA_YES_PLUGIN_FILE ) );

if ( version_compare( PHP_VERSION, '8.0.0', '<' ) ) {
	if ( function_exists( 'add_action' ) ) {
		$wpcy_php_notice = static function () {
			$msg = function_exists( 'esc_html__' )
				? esc_html__( '文派叶子（WPCY.COM）需要 PHP 8.0 或更高版本，当前环境版本过低，插件已暂停加载。', 'wp-china-yes' )
				: '文派叶子（WPCY.COM）需要 PHP 8.0 或更高版本，当前环境版本过低，插件已暂停加载。';
			echo '<div class="notice notice-error"><p>' . $msg . '</p></div>';
		};
		add_action( 'admin_notices', $wpcy_php_notice );
		add_action( 'network_admin_notices', $wpcy_php_notice );
	}
	return;
}

if ( ! function_exists( 'wpcy_is_available' ) ) {
	/**
	 * Public read-only interop probe indicating WPCY.COM (wp-china-yes) is loaded.
	 *
	 * @return bool
	 */
	function wpcy_is_available(): bool {
		return defined( 'CHINA_YES_VERSION' ) && '' !== (string) CHINA_YES_VERSION;
	}
}

if ( file_exists( CHINA_YES_PLUGIN_PATH . 'lib/wenpai-admin-ui/php/load.php' ) ) {
	require_once CHINA_YES_PLUGIN_PATH . 'lib/wenpai-admin-ui/php/load.php';
}
if ( file_exists( CHINA_YES_PLUGIN_PATH . 'lib/wenpai-admin-ui/core/load.php' ) ) {
	require_once CHINA_YES_PLUGIN_PATH . 'lib/wenpai-admin-ui/core/load.php';
}

if ( ! function_exists( 'wpcy_register_fallback_autoloader' ) ) {
	/**
	 * Register a zero-dependency PSR-4 autoloader for WenPai\ChinaYes\* -> src/.
	 *
	 * Used when vendor/autoload.php is absent (e.g. source install or vendor-free ZIP).
	 *
	 * @return void
	 */
	function wpcy_register_fallback_autoloader(): void {
		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;

		$base_real = realpath( __DIR__ . '/src' );
		if ( false === $base_real ) {
			return;
		}
		$base_prefix = rtrim( $base_real, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;

		spl_autoload_register(
			static function ( string $class_name ) use ( $base_prefix ): void {
				$ns_prefix = 'WenPai\\ChinaYes\\';
				$ns_len    = strlen( $ns_prefix );
				if ( 0 !== strncmp( $class_name, $ns_prefix, $ns_len ) ) {
					return;
				}

				$relative = substr( $class_name, $ns_len );
				if (
					'' === $relative
					|| false !== strpos( $relative, '..' )
					|| false !== strpos( $relative, '/' )
					|| false !== strpos( $relative, "\0" )
				) {
					return;
				}

				$candidate = $base_prefix . str_replace( '\\', DIRECTORY_SEPARATOR, $relative ) . '.php';
				$real_file = realpath( $candidate );
				if (
					false === $real_file
					|| 0 !== strpos( $real_file, $base_prefix )
					|| ! is_readable( $real_file )
				) {
					return;
				}

				require_once $real_file;
			}
		);
	}
}

if ( is_readable( CHINA_YES_PLUGIN_PATH . 'vendor/autoload.php' ) ) {
	require_once CHINA_YES_PLUGIN_PATH . 'vendor/autoload.php';
} else {
	wpcy_register_fallback_autoloader();
}

// Bisheng Open Plugin Editable Contract v1.0 (zero lock-in; lazy path registration only).
if ( function_exists( 'add_filter' ) ) {
	add_filter(
		'bisheng_plugin_manifests',
		static function ( $manifests ) {
			if ( is_array( $manifests ) ) {
				$manifests['wp-china-yes'] = __DIR__ . '/bisheng.json';
			}
			return $manifests;
		}
	);
}

if ( ! defined( 'CHINA_YES_SKIP_BOOT' ) || ! CHINA_YES_SKIP_BOOT ) {
	if ( class_exists( '\\WenPai\\ChinaYes\\Core\\Plugin' ) ) {
		\WenPai\ChinaYes\Core\Plugin::boot();
		return;
	}

	add_action(
		'admin_notices',
		static function (): void {
			echo '<div class="notice notice-error"><p>WPCY.COM: Autoloader failed to load plugin core classes.</p></div>';
		}
	);
}
