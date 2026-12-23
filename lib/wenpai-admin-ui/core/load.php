<?php
/**
 * Highest-SemVer bootstrap loader for WenPai Plugin Core (ARCH-STD-2026-15).
 *
 * Product plugins require this file at the top level of their main plugin file
 * (`require_once __DIR__ . '/lib/wenpai-plugin-core/core/load.php';`) or
 * transitively via `wenpai-admin-ui/php/load.php`.
 *
 * @package WenPai\PluginCore
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

if ( ! function_exists( 'wenpai_plugin_core_owner' ) ) {
	/**
	 * Identify owning plugin, mu-plugin, or theme folder from a core copy directory.
	 *
	 * @param string $dir Core package root directory (parent of core/).
	 * @return string
	 */
	function wenpai_plugin_core_owner( $dir ) {
		$norm  = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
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
			$clean_root = rtrim( str_replace( '\\', '/', (string) $root ), '/' ) . '/';
			if ( 0 === strpos( $norm, $clean_root ) ) {
				$rest = explode( '/', substr( $norm, strlen( $clean_root ) ) );
				return $prefix . $rest[0];
			}
		}

		if ( 1 === preg_match( '#/([^/]+)/lib/(?:wenpai-admin-ui|wenpai-plugin-core)$#', $norm, $matches ) ) {
			return $matches[1];
		}

		return $norm;
	}
}

if ( ! function_exists( 'wenpai_plugin_core_register' ) ) {
	/**
	 * Register a vendor copy as a SemVer arbitration candidate.
	 *
	 * @param string $version SemVer string from VERSION file.
	 * @param string $dir     Absolute directory containing core/.
	 * @param string $channel Optional distribution channel ('standalone' or 'admin-ui').
	 * @return void
	 */
	function wenpai_plugin_core_register( $version, $dir, $channel = '' ) {
		if ( ! isset( $GLOBALS['wenpai_plugin_core_candidates'] ) || ! is_array( $GLOBALS['wenpai_plugin_core_candidates'] ) ) {
			$GLOBALS['wenpai_plugin_core_candidates'] = array();
		}

		$clean_dir = rtrim( (string) $dir, '/\\' );
		$norm_dir  = str_replace( '\\', '/', $clean_dir );
		$resolved  = (string) $channel;
		if ( '' === $resolved ) {
			$resolved = ( false !== strpos( $norm_dir, '/wenpai-admin-ui' ) || is_file( $clean_dir . '/php/load.php' ) )
				? 'admin-ui'
				: 'standalone';
		}

		$entry = array(
			'version' => trim( (string) $version ),
			'dir'     => $clean_dir,
			'plugin'  => wenpai_plugin_core_owner( $clean_dir ),
			'channel' => $resolved,
		);

		foreach ( $GLOBALS['wenpai_plugin_core_candidates'] as $known ) {
			if ( isset( $known['dir'] ) && str_replace( '\\', '/', (string) $known['dir'] ) === $norm_dir ) {
				return;
			}
		}

		if ( empty( $GLOBALS['wenpai_plugin_core_booted'] ) ) {
			$GLOBALS['wenpai_plugin_core_candidates'][] = $entry;
			return;
		}

		if ( ! isset( $GLOBALS['wenpai_plugin_core_late'] ) || ! is_array( $GLOBALS['wenpai_plugin_core_late'] ) ) {
			$GLOBALS['wenpai_plugin_core_late'] = array();
		}
		$GLOBALS['wenpai_plugin_core_late'][] = $entry;

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( '_doing_it_wrong' ) ) {
			$win = isset( $GLOBALS['wenpai_plugin_core_winner'] ) && is_array( $GLOBALS['wenpai_plugin_core_winner'] )
				? $GLOBALS['wenpai_plugin_core_winner']
				: array();
			$msg = sprintf(
				'wenpai-plugin-core %1$s from 「%2$s」 was registered after plugins_loaded priority 0 and is ignored; %3$s from 「%4$s」 is active. Require core/load.php at the top level of the plugin main file, not inside a hook.',
				$entry['version'],
				$entry['plugin'],
				isset( $win['version'] ) ? (string) $win['version'] : '?',
				isset( $win['plugin'] ) ? (string) $win['plugin'] : '?'
			);
			_doing_it_wrong( 'wenpai_plugin_core_register', $msg, '0.1.0' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Developer diagnostic message; WordPress escapes when rendering.
		}
	}
}

if ( ! function_exists( 'wenpai_plugin_core_compare' ) ) {
	/**
	 * Compare two candidate entries: highest SemVer first, ascending path tie-breaker.
	 *
	 * @param array<string, mixed> $a First candidate.
	 * @param array<string, mixed> $b Second candidate.
	 * @return int
	 */
	function wenpai_plugin_core_compare( $a, $b ) {
		$ver_a = isset( $a['version'] ) ? (string) $a['version'] : '0.0.0';
		$ver_b = isset( $b['version'] ) ? (string) $b['version'] : '0.0.0';
		$cmp   = version_compare( $ver_b, $ver_a );
		if ( 0 !== $cmp ) {
			return $cmp;
		}
		return strcmp(
			isset( $a['dir'] ) ? str_replace( '\\', '/', (string) $a['dir'] ) : '',
			isset( $b['dir'] ) ? str_replace( '\\', '/', (string) $b['dir'] ) : ''
		);
	}
}

if ( ! function_exists( 'wenpai_plugin_core_default_manifest' ) ) {
	/**
	 * Fallback ordered manifest list when core/manifest.php is unavailable.
	 *
	 * @return array<int, string>
	 */
	function wenpai_plugin_core_default_manifest() {
		return array(
			'Registry/EcosystemCatalog.php',
			'Security/SecretBox.php',
			'Security/LogScrubberPatterns.php',
			'Security/LogScrubber.php',
			'Security/CryptoAndScrubber.php',
			'Http/UrlValidator.php',
			'Http/CircuitBreaker.php',
			'Http/SignedRequestBuilder.php',
			'Http/SafeHttpClient.php',
			'Storage/OptionMergeHelper.php',
			'Storage/MultisiteOptionStore.php',
			'Jobs/BatchLock.php',
			'Storage/SchemaMigrator.php',
			'Ecosystem/AllowlistExporter.php',
			'Ecosystem/EcoServiceGuard.php',
			'Passport/IdentitySanitizer.php',
			'Passport/PassportClient.php',
			'Wallet/CardCodeNormalizer.php',
			'Wallet/WalletStatusParser.php',
			'Wallet/WalletClient.php',
			'Updater/UpdaterIntegrityGuard.php',
			'Updater/UpdaterInfoFormatter.php',
			'Updater/UpdaterClient.php',
			'ControlPlane/AgentControlState.php',
			'Telemetry/UsageBeacon.php',
			'Ecosystem/SuiteRegistrar.php',
			'Abilities/AbilityContract.php',
			'Abilities/WriteGuardStore.php',
			'Abilities/WriteGuard.php',
			'Environment/EnvironmentGuard.php',
		);
	}
}

if ( ! function_exists( 'wenpai_plugin_core_build_classmap' ) ) {
	/**
	 * Build a static FQCN => absolute file path classmap from the winning copy manifest.
	 *
	 * @param string $winner_dir Winning copy root directory.
	 * @return array<string, string>
	 */
	function wenpai_plugin_core_build_classmap( $winner_dir ) {
		$core_dir      = rtrim( (string) $winner_dir, '/\\' ) . '/core/';
		$manifest_file = $core_dir . 'manifest.php';
		$files         = is_readable( $manifest_file ) ? require $manifest_file : array();
		if ( ! is_array( $files ) || array() === $files ) {
			$files = wenpai_plugin_core_default_manifest();
		}

		$classmap = array();
		foreach ( $files as $rel ) {
			if ( ! is_string( $rel ) || '' === $rel ) {
				continue;
			}
			$clean_rel = ltrim( str_replace( '\\', '/', $rel ), '/' );
			if ( '.php' !== substr( $clean_rel, -4 ) ) {
				continue;
			}
			$fqcn              = 'WenPai\\PluginCore\\' . str_replace( '/', '\\', substr( $clean_rel, 0, -4 ) );
			$classmap[ $fqcn ] = $core_dir . $clean_rel;
		}
		return $classmap;
	}
}

if ( ! function_exists( 'wenpai_plugin_core_autoload' ) ) {
	/**
	 * Lazy-load WenPai\PluginCore\* classes on demand from the active classmap.
	 *
	 * @param string $class_name Fully-qualified class name.
	 * @return void
	 */
	function wenpai_plugin_core_autoload( $class_name ) {
		$fqcn = ltrim( (string) $class_name, '\\' );
		if ( 0 !== strpos( $fqcn, 'WenPai\\PluginCore\\' ) ) {
			return;
		}
		if ( isset( $GLOBALS['wenpai_plugin_core_classmap'][ $fqcn ] ) ) {
			$path = (string) $GLOBALS['wenpai_plugin_core_classmap'][ $fqcn ];
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	}
}

if ( ! function_exists( 'wenpai_plugin_core_register_autoloader' ) ) {
	/**
	 * Register or refresh the winning copy classmap autoloader (idempotent).
	 *
	 * @param string $winner_dir Winning copy root directory.
	 * @return void
	 */
	function wenpai_plugin_core_register_autoloader( $winner_dir ) {
		$clean_dir = rtrim( (string) $winner_dir, '/\\' );
		if ( '' === $clean_dir ) {
			return;
		}
		$GLOBALS['wenpai_plugin_core_classmap']        = wenpai_plugin_core_build_classmap( $clean_dir );
		$GLOBALS['wenpai_plugin_core_autoload_winner'] = $clean_dir;
		if ( empty( $GLOBALS['wenpai_plugin_core_autoload_registered'] ) ) {
			spl_autoload_register( 'wenpai_plugin_core_autoload' );
			$GLOBALS['wenpai_plugin_core_autoload_registered'] = true;
		}
	}
}

if ( ! function_exists( 'wenpai_plugin_core_require_manifest' ) ) {
	/**
	 * Eagerly require ordered runtime class files from the winning copy manifest.
	 *
	 * Retained for backward compatibility; normal boot uses lazy classmap autoloading.
	 *
	 * @param string $winner_dir Winning copy root directory.
	 * @return void
	 */
	function wenpai_plugin_core_require_manifest( $winner_dir ) {
		$classmap = wenpai_plugin_core_build_classmap( $winner_dir );
		foreach ( $classmap as $path ) {
			if ( is_readable( $path ) ) {
				require_once $path;
			}
		}
	}
}

if ( ! function_exists( 'wenpai_plugin_core_boot' ) ) {
	/**
	 * Arbitrate and boot the highest-SemVer candidate via lazy classmap autoloader. Idempotent.
	 *
	 * @return void
	 */
	function wenpai_plugin_core_boot() {
		if ( ! empty( $GLOBALS['wenpai_plugin_core_booted'] ) ) {
			return;
		}
		$candidates = isset( $GLOBALS['wenpai_plugin_core_candidates'] ) && is_array( $GLOBALS['wenpai_plugin_core_candidates'] )
			? $GLOBALS['wenpai_plugin_core_candidates']
			: array();
		if ( array() === $candidates ) {
			return;
		}

		usort( $candidates, 'wenpai_plugin_core_compare' );
		$winner                               = $candidates[0];
		$GLOBALS['wenpai_plugin_core_winner'] = $winner;
		$GLOBALS['wenpai_plugin_core_booted'] = true;

		wenpai_plugin_core_register_autoloader( (string) $winner['dir'] );
	}
}

if ( ! function_exists( 'wenpai_plugin_core_complete' ) ) {
	/**
	 * Ensure winning copy autoloader is registered when an older load.php booted first.
	 *
	 * Short-circuits with zero filesystem scans when the autoloader is already active
	 * for the winning directory.
	 *
	 * @return void
	 */
	function wenpai_plugin_core_complete() {
		if ( empty( $GLOBALS['wenpai_plugin_core_winner']['dir'] ) ) {
			return;
		}
		$winner_dir = rtrim( (string) $GLOBALS['wenpai_plugin_core_winner']['dir'], '/\\' );
		if ( ! empty( $GLOBALS['wenpai_plugin_core_autoload_registered'] )
			&& isset( $GLOBALS['wenpai_plugin_core_autoload_winner'] )
			&& $GLOBALS['wenpai_plugin_core_autoload_winner'] === $winner_dir ) {
			return;
		}
		wenpai_plugin_core_register_autoloader( $winner_dir );
	}
}

if ( ! function_exists( 'wenpai_plugin_core_info' ) ) {
	/**
	 * Return diagnostic state for the active WenPai Plugin Core copy.
	 *
	 * @return array<string, mixed>
	 */
	function wenpai_plugin_core_info() {
		$win = isset( $GLOBALS['wenpai_plugin_core_winner'] ) && is_array( $GLOBALS['wenpai_plugin_core_winner'] )
			? $GLOBALS['wenpai_plugin_core_winner']
			: array();
		return array(
			'booted'     => ! empty( $GLOBALS['wenpai_plugin_core_booted'] ),
			'version'    => isset( $win['version'] ) ? (string) $win['version'] : '',
			'dir'        => isset( $win['dir'] ) ? (string) $win['dir'] : '',
			'plugin'     => isset( $win['plugin'] ) ? (string) $win['plugin'] : '',
			'channel'    => isset( $win['channel'] ) ? (string) $win['channel'] : '',
			'candidates' => isset( $GLOBALS['wenpai_plugin_core_candidates'] ) && is_array( $GLOBALS['wenpai_plugin_core_candidates'] )
				? array_values( $GLOBALS['wenpai_plugin_core_candidates'] )
				: array(),
			'late'       => isset( $GLOBALS['wenpai_plugin_core_late'] ) && is_array( $GLOBALS['wenpai_plugin_core_late'] )
				? array_values( $GLOBALS['wenpai_plugin_core_late'] )
				: array(),
		);
	}
}

if ( ! function_exists( 'wenpai_plugin_core_winner_dir' ) ) {
	/**
	 * Return the absolute root directory of the winning core copy, or '' before boot.
	 *
	 * @return string
	 */
	function wenpai_plugin_core_winner_dir() {
		return empty( $GLOBALS['wenpai_plugin_core_winner']['dir'] )
			? ''
			: (string) $GLOBALS['wenpai_plugin_core_winner']['dir'];
	}
}

$wenpai_core_pkg_dir  = dirname( __DIR__ );
$wenpai_core_ver_path = is_readable( __DIR__ . '/VERSION' ) ? __DIR__ . '/VERSION' : $wenpai_core_pkg_dir . '/VERSION';
$wenpai_core_ver_str  = is_readable( $wenpai_core_ver_path )
	? trim( (string) file_get_contents( $wenpai_core_ver_path ) ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local VERSION file read prior to WP_Filesystem load.
	: '0.1.0';

wenpai_plugin_core_register( $wenpai_core_ver_str, $wenpai_core_pkg_dir );
unset( $wenpai_core_pkg_dir, $wenpai_core_ver_path, $wenpai_core_ver_str );

if ( function_exists( 'add_action' ) ) {
	add_action( 'plugins_loaded', 'wenpai_plugin_core_boot', 0 );
	add_action( 'plugins_loaded', 'wenpai_plugin_core_complete', 1 );
}
