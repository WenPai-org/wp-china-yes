<?php
/**
 * Product plugins require this file only, at the top level of the plugin
 * main file, not inside a hook, for example with require_once of
 * __DIR__ . "/lib/wenpai-admin-ui/php/load.php".
 *
 * Each vendor copy registers itself. plugins_loaded (priority 1) then
 * requires the highest VERSION. A copy registered after that is ignored;
 * with WP_DEBUG on, _doing_it_wrong names the plugin that registered late.
 * wenpai_admin_ui_info() tells which copy is active. Do not require the
 * class-*.php files from the product plugin — that would declare classes
 * from a losing copy.
 *
 * A copy older than 0.2.5 (e.g. 0.2.3, shipped by wpsss) defines boot() with
 * only three class files. Whichever load.php is required first wins the
 * function names, so its boot() loads the winning copy but skips Settings and
 * Menu. wenpai_admin_ui_complete() (plugins_loaded priority 2) loads whatever
 * is missing; the old copy cannot define it.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wenpai_admin_ui_owner' ) ) {
	/**
	 * Best guess of the plugin (or theme) that ships a kit copy, from its path.
	 *
	 * @param string $dir Kit copy directory.
	 * @return string Plugin folder (e.g. wpslug), mu-plugins/{name}, theme:{name}, or the path.
	 */
	function wenpai_admin_ui_owner( $dir ) {
		$dir   = str_replace( '\\', '/', (string) $dir );
		$roots = array();
		if ( defined( 'WP_PLUGIN_DIR' ) ) {
			$roots[''] = WP_PLUGIN_DIR;
		}
		if ( defined( 'WPMU_PLUGIN_DIR' ) ) {
			$roots['mu-plugins/'] = WPMU_PLUGIN_DIR;
		}
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$roots['theme:'] = WP_CONTENT_DIR . '/themes';
		}
		foreach ( $roots as $prefix => $root ) {
			$root = rtrim( str_replace( '\\', '/', (string) $root ), '/' ) . '/';
			if ( 0 === strpos( $dir, $root ) ) {
				$rest = explode( '/', substr( $dir, strlen( $root ) ) );
				return $prefix . $rest[0];
			}
		}
		return $dir;
	}
}

if ( ! function_exists( 'wenpai_admin_ui_register' ) ) {
	/**
	 * Register this kit copy as a boot candidate.
	 *
	 * After boot (plugins_loaded priority 1) a copy can no longer win: it is
	 * recorded under 'late' in wenpai_admin_ui_info() and, with WP_DEBUG on,
	 * reported with _doing_it_wrong naming the plugin.
	 *
	 * @param string $version SemVer from VERSION file.
	 * @param string $dir     Absolute path to this kit copy (parent of php/).
	 */
	function wenpai_admin_ui_register( $version, $dir ) {
		if ( ! isset( $GLOBALS['wenpai_admin_ui_candidates'] ) || ! is_array( $GLOBALS['wenpai_admin_ui_candidates'] ) ) {
			$GLOBALS['wenpai_admin_ui_candidates'] = array();
		}
		$entry           = array(
			'version' => (string) $version,
			'dir'     => rtrim( (string) $dir, '/\\' ),
		);
		$entry['plugin'] = wenpai_admin_ui_owner( $entry['dir'] );

		// The same copy required twice (require instead of require_once) is not a second candidate.
		foreach ( $GLOBALS['wenpai_admin_ui_candidates'] as $known ) {
			if ( $known['dir'] === $entry['dir'] ) {
				return;
			}
		}

		if ( empty( $GLOBALS['wenpai_admin_ui_booted'] ) ) {
			$GLOBALS['wenpai_admin_ui_candidates'][] = $entry;
			return;
		}

		$GLOBALS['wenpai_admin_ui_late'][] = $entry;
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( '_doing_it_wrong' ) ) {
			$win = isset( $GLOBALS['wenpai_admin_ui_winner'] ) ? $GLOBALS['wenpai_admin_ui_winner'] : array(
				'version' => '?',
				'plugin'  => '?',
			);
			$msg = sprintf(
				'wenpai-admin-ui %1$s from 「%2$s」 was registered after plugins_loaded priority 1 and is ignored; %3$s from 「%4$s」 is active. Require lib/wenpai-admin-ui/php/load.php at the top level of the plugin main file, not inside a hook.',
				$entry['version'],
				$entry['plugin'],
				isset( $win['version'] ) ? $win['version'] : '?',
				isset( $win['plugin'] ) ? $win['plugin'] : '?'
			);
			_doing_it_wrong( 'wenpai_admin_ui_register', $msg, '0.3.0' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- developer log text built from version strings and plugin folder names, no HTML; core escapes it when displaying.
		}
	}
}

if ( ! function_exists( 'wenpai_admin_ui_should_boot' ) ) {
	/**
	 * Lazy-load guard: skip requiring admin UI classes on normal frontend requests.
	 *
	 * Preserves offline CLI unit tests (where is_admin() is not defined) and supports
	 * explicit frontend opt-in via the `wenpai_admin_ui_boot_on_frontend` filter.
	 *
	 * @since 0.16.0
	 *
	 * @return bool
	 */
	function wenpai_admin_ui_should_boot() {
		if ( ! function_exists( 'is_admin' ) ) {
			return true;
		}
		if ( is_admin() ) {
			return true;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		return function_exists( 'apply_filters' )
			&& (bool) apply_filters( 'wenpai_admin_ui_boot_on_frontend', false );
	}
}

if ( ! function_exists( 'wenpai_admin_ui_class_map' ) ) {
	/**
	 * Map of kit top-level class names to relative php/ filenames.
	 *
	 * @return array<string, string>
	 */
	function wenpai_admin_ui_class_map() {
		return array(
			'Wenpai_Admin_Loader'     => 'class-wenpai-admin-loader.php',
			'Wenpai_Admin_Shell'      => 'class-wenpai-admin-shell.php',
			'Wenpai_Admin_Icons'      => 'class-wenpai-admin-icons.php',
			'Wenpai_Admin_Menu'       => 'class-wenpai-admin-menu.php',
			'Wenpai_Admin_UI'         => 'class-wenpai-admin-ui.php',
			'Wenpai_Admin_Settings'   => 'class-wenpai-admin-settings.php',
			'Wenpai_Admin_Action'     => 'class-wenpai-admin-action.php',
			'Wenpai_Admin_Capability' => 'class-wenpai-admin-capability.php',
			'Wenpai_Admin_Tools'      => 'class-wenpai-admin-tools.php',
			'Wenpai_Admin_Collection' => 'class-wenpai-admin-collection.php',
		);
	}
}

if ( ! function_exists( 'wenpai_admin_ui_trait_map' ) ) {
	/**
	 * Map of modularized UI trait names to relative php/traits/ filenames.
	 *
	 * @since 0.18.0
	 *
	 * @return array<string, string>
	 */
	function wenpai_admin_ui_trait_map() {
		return array(
			'Wenpai_Admin_UI_Affiliated_Catalog' => 'traits/trait-wenpai-admin-ui-affiliated-catalog.php',
			'Wenpai_Admin_UI_Affiliated'         => 'traits/trait-wenpai-admin-ui-affiliated.php',
			'Wenpai_Admin_UI_Unlock_Gate'        => 'traits/trait-wenpai-admin-ui-unlock-gate.php',
			'Wenpai_Admin_UI_Forms'              => 'traits/trait-wenpai-admin-ui-forms.php',
		);
	}
}

if ( ! function_exists( 'wenpai_admin_ui_register_autoloader' ) ) {
	/**
	 * Register an on-demand SPL autoloader for Wenpai_Admin_* classes on frontend requests.
	 *
	 * Keeps zero eager file parsing on normal frontend loads while preventing fatal errors
	 * when legacy plugins call Wenpai_Admin_Settings::register() without an is_admin() guard.
	 *
	 * @param string $php_dir Winning kit copy's php/ directory (with trailing slash).
	 */
	function wenpai_admin_ui_register_autoloader( $php_dir ) {
		if ( ! empty( $GLOBALS['wenpai_admin_ui_autoloader_registered'] ) ) {
			return;
		}
		$GLOBALS['wenpai_admin_ui_autoloader_registered'] = true;
		$GLOBALS['wenpai_admin_ui_autoload_dir']          = $php_dir;
		spl_autoload_register(
			static function ( $class_name ) {
				$map = wenpai_admin_ui_class_map();
				if ( ! isset( $map[ $class_name ] ) && function_exists( 'wenpai_admin_ui_trait_map' ) ) {
					$map = wenpai_admin_ui_trait_map();
				}
				if ( ! isset( $map[ $class_name ] ) ) {
					return;
				}
				$base = isset( $GLOBALS['wenpai_admin_ui_autoload_dir'] ) ? (string) $GLOBALS['wenpai_admin_ui_autoload_dir'] : '';
				if ( '' === $base ) {
					return;
				}
				$path = $base . $map[ $class_name ];
				if ( is_readable( $path ) ) {
					require_once $path;
				}
			}
		);
	}
}

if ( ! function_exists( 'wenpai_admin_ui_boot' ) ) {
	/**
	 * Order kit copies: highest VERSION first. Two copies with the same
	 * version (e.g. two 0.3.0-dev snapshots) are ordered by directory path,
	 * so the winner does not depend on plugin load order. Snapshots are not
	 * compared by content or mtime: ship a real version before release.
	 *
	 * @param array $a Candidate ( version, dir ).
	 * @param array $b Candidate ( version, dir ).
	 * @return int
	 */
	function wenpai_admin_ui_compare( $a, $b ) {
		$c = version_compare( $b['version'], $a['version'] );
		return 0 !== $c ? $c : strcmp( $a['dir'], $b['dir'] );
	}

	/**
	 * Load the newest candidate. Safe to call more than once.
	 */
	function wenpai_admin_ui_boot() {
		if ( ! empty( $GLOBALS['wenpai_admin_ui_booted'] ) ) {
			return;
		}

		$candidates = isset( $GLOBALS['wenpai_admin_ui_candidates'] ) && is_array( $GLOBALS['wenpai_admin_ui_candidates'] )
			? $GLOBALS['wenpai_admin_ui_candidates']
			: array();

		if ( array() === $candidates ) {
			return;
		}

		usort( $candidates, 'wenpai_admin_ui_compare' );
		$winner = $candidates[0];

		if ( function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}

		if ( function_exists( 'wenpai_admin_ui_should_boot' ) && ! wenpai_admin_ui_should_boot() ) {
			$GLOBALS['wenpai_admin_ui_winner']   = $winner;
			$GLOBALS['wenpai_admin_ui_deferred'] = true;
			wenpai_admin_ui_register_autoloader( $winner['dir'] . '/php/' );
			return;
		}

		$GLOBALS['wenpai_admin_ui_deferred'] = false;
		$GLOBALS['wenpai_admin_ui_winner']   = $winner;
		$GLOBALS['wenpai_admin_ui_booted']   = true;

		$dir = $winner['dir'] . '/php/';
		foreach ( wenpai_admin_ui_class_map() as $file ) {
			$path = $dir . $file;
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	}
}

if ( ! function_exists( 'wenpai_admin_ui_info' ) ) {
	/**
	 * Which kit copy is active, for debugging and support.
	 *
	 * @return array{booted: bool, version: string, dir: string, plugin: string, candidates: array, late: array}
	 *         version/dir/plugin are '' before boot. Each candidate / late entry is
	 *         array{version, dir, plugin}.
	 */
	function wenpai_admin_ui_info() {
		$win = isset( $GLOBALS['wenpai_admin_ui_winner'] ) && is_array( $GLOBALS['wenpai_admin_ui_winner'] ) ? $GLOBALS['wenpai_admin_ui_winner'] : array();
		return array(
			'booted'     => ! empty( $GLOBALS['wenpai_admin_ui_booted'] ),
			'version'    => isset( $win['version'] ) ? (string) $win['version'] : '',
			'dir'        => isset( $win['dir'] ) ? (string) $win['dir'] : '',
			'plugin'     => isset( $win['plugin'] ) ? (string) $win['plugin'] : '',
			'candidates' => isset( $GLOBALS['wenpai_admin_ui_candidates'] ) && is_array( $GLOBALS['wenpai_admin_ui_candidates'] ) ? array_values( $GLOBALS['wenpai_admin_ui_candidates'] ) : array(),
			'late'       => isset( $GLOBALS['wenpai_admin_ui_late'] ) && is_array( $GLOBALS['wenpai_admin_ui_late'] ) ? array_values( $GLOBALS['wenpai_admin_ui_late'] ) : array(),
		);
	}
}

if ( ! function_exists( 'wenpai_admin_ui_winner_dir' ) ) {
	/**
	 * Absolute directory of the winning kit copy.
	 *
	 * @return string Empty before boot.
	 */
	function wenpai_admin_ui_winner_dir() {
		if ( empty( $GLOBALS['wenpai_admin_ui_winner']['dir'] ) ) {
			return '';
		}
		return (string) $GLOBALS['wenpai_admin_ui_winner']['dir'];
	}
}

wenpai_admin_ui_register(
	trim( (string) file_get_contents( dirname( __DIR__ ) . '/VERSION' ) ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local VERSION file shipped with the kit, not a remote URL; runs before WP_Filesystem is available.
	dirname( __DIR__ )
);

$wenpai_admin_ui_bundled_core = dirname( __DIR__ ) . '/core/load.php';
if ( is_readable( $wenpai_admin_ui_bundled_core ) ) {
	require_once $wenpai_admin_ui_bundled_core;
}
unset( $wenpai_admin_ui_bundled_core );

if ( ! function_exists( 'wenpai_admin_ui_complete' ) ) {
	/**
	 * Load class files a pre-0.2.5 boot() leaves out (0.3.0+).
	 *
	 * An older copy's boot() only requires Loader, Shell and Icons, and its
	 * function names win when that copy is required first (network-activated
	 * plugins load before regular ones). This runs right after boot and
	 * requires the rest from the winning copy, so a 0.3.0+ winner still gets
	 * Settings, Menu, UI, Action, Capability, Tools and Collection.
	 */
	function wenpai_admin_ui_complete() {
		if ( ! empty( $GLOBALS['wenpai_admin_ui_deferred'] ) || empty( $GLOBALS['wenpai_admin_ui_winner']['dir'] ) ) {
			return;
		}
		$dir = $GLOBALS['wenpai_admin_ui_winner']['dir'] . '/php/';
		// Glob, not a hard-coded list: this function body may come from an older
		// copy that was required first, so it must load whatever the winner ships.
		foreach ( (array) glob( $dir . 'class-wenpai-admin-*.php' ) as $path ) {
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'plugins_loaded', 'wenpai_admin_ui_boot', 1 );
	add_action( 'plugins_loaded', 'wenpai_admin_ui_complete', 2 );
}
