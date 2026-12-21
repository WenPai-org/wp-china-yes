<?php
/**
 * Opt-in dev-only source-location tagging (WENPAI_DEV_AUDIT).
 *
 * Emits zero markup and runs zero backtraces unless WENPAI_DEV_AUDIT is
 * defined truthy, environment is not production, and the current user holds
 * manage_options.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Dev_Audit', false ) ) {
	/**
	 * Dev-only source markers for Wenpai_Admin_UI, Wenpai_Admin_Settings, and Wenpai_Admin_Shell.
	 */
	trait Wenpai_Admin_UI_Dev_Audit {

		/**
		 * Cached normalized paths to this kit copy's php/ directory.
		 *
		 * @var string[]|null
		 */
		private static $dev_audit_kit_dirs = null;

		/**
		 * Cached symlink target map: realpath prefix => owner prefix (e.g. 'bisheng::').
		 *
		 * @var array<string, string>|null
		 */
		private static $dev_audit_symlinks = null;

		/**
		 * Whether dev-only source tagging is active for this request and user.
		 *
		 * Strict gate:
		 * 1. WENPAI_DEV_AUDIT is defined and truthy.
		 * 2. wp_get_environment_type() (when available) is not 'production'.
		 * 3. current_user_can( 'manage_options' ) (when available) is true.
		 *
		 * @return bool
		 */
		public static function dev_audit_enabled() {
			if ( ! defined( 'WENPAI_DEV_AUDIT' ) || ! WENPAI_DEV_AUDIT ) {
				return false;
			}
			if ( function_exists( 'wp_get_environment_type' ) && 'production' === wp_get_environment_type() ) {
				return false;
			}
			if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
				return false;
			}
			return true;
		}

		/**
		 * Resolve the caller's safe relative source location.
		 *
		 * Returns '' immediately unless WENPAI_DEV_AUDIT is defined truthy and
		 * environment is not production. Output remains additionally gated by
		 * dev_audit_enabled() (which also checks manage_options).
		 *
		 * @return string Safe relative location (<slug>::<rel>:<line>, theme/<slug>::<rel>:<line>, or <basename>:<line>), or ''.
		 */
		public static function dev_audit_source() {
			if ( ! defined( 'WENPAI_DEV_AUDIT' ) || ! WENPAI_DEV_AUDIT ) {
				return '';
			}
			if ( function_exists( 'wp_get_environment_type' ) && 'production' === wp_get_environment_type() ) {
				return '';
			}
			$resolved = self::dev_audit_resolve_trace( false );
			return $resolved['src'];
		}

		/**
		 * Build escaped data-wenpai-* source attributes for dev-only inspection.
		 *
		 * Returns '' immediately when dev_audit_enabled() is false.
		 *
		 * @param string|false         $component Optional component name. Pass '' to auto-detect from the
		 *                                        immediate Wenpai_Admin_UI frame in backtrace, or false to omit data-wenpai-ui.
		 * @param array<string, mixed> $extra     Optional extra data-* attributes (e.g. data-wenpai-option,
		 *                                        data-wenpai-src, data-wenpai-render-src, data-wenpai-field-src).
		 * @return string Leading-space attribute string, or ''.
		 */
		public static function dev_audit_attrs( $component = '', array $extra = array() ) {
			if ( ! self::dev_audit_enabled() ) {
				return '';
			}

			$omit_ui    = ( false === $component );
			$ui_name    = ( ! $omit_ui && is_scalar( $component ) ) ? trim( (string) $component ) : '';
			$detect_ui  = ( ! $omit_ui && '' === $ui_name );
			$has_src    = isset( $extra['data-wenpai-src'] ) && is_scalar( $extra['data-wenpai-src'] ) && '' !== trim( (string) $extra['data-wenpai-src'] );
			$caller_src = '';

			if ( ! $has_src || $detect_ui ) {
				$resolved = self::dev_audit_resolve_trace( $detect_ui );
				if ( ! $has_src ) {
					$caller_src = $resolved['src'];
				}
				if ( $detect_ui ) {
					$ui_name = $resolved['component'];
				}
			}

			$attrs = array();
			if ( '' !== $caller_src ) {
				$attrs['data-wenpai-src'] = $caller_src;
			}
			if ( '' !== $ui_name ) {
				$clean_ui = preg_replace( '/[^a-zA-Z0-9_.:-]/', '', $ui_name );
				if ( '' !== $clean_ui ) {
					$attrs['data-wenpai-ui'] = $clean_ui;
				}
			}
			foreach ( $extra as $name => $value ) {
				$key = strtolower( (string) $name );
				if ( 0 !== strpos( $key, 'data-' ) || ! preg_match( '/^data-[a-z0-9_-]+$/', $key ) ) {
					continue;
				}
				if ( ! is_scalar( $value ) || '' === (string) $value ) {
					continue;
				}
				$attrs[ $key ] = (string) $value;
			}

			if ( array() === $attrs ) {
				return '';
			}

			$html = '';
			foreach ( $attrs as $name => $value ) {
				$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
			}
			return $html;
		}

		/**
		 * Inspect the call stack (bounded to 10 frames) for the first non-kit caller
		 * and optional immediate Wenpai_Admin_UI component name.
		 *
		 * @param bool $detect_component Whether to infer component name from the immediate Wenpai_Admin_UI frame.
		 * @return array{src: string, component: string}
		 */
		private static function dev_audit_resolve_trace( $detect_component ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Opt-in dev-only source tagging gated by WENPAI_DEV_AUDIT and non-production check.
			$frames    = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 10 );
			$internal  = array( 'dev_audit_resolve_trace', 'dev_audit_attrs', 'dev_audit_source', 'extra_attrs' );
			$component = '';
			$src       = '';

			foreach ( $frames as $frame ) {
				if ( $detect_component && '' === $component
					&& isset( $frame['class'], $frame['function'] )
					&& 'Wenpai_Admin_UI' === $frame['class']
					&& ! in_array( $frame['function'], $internal, true ) ) {
					$component = (string) preg_replace( array( '/^render_/', '/_html$/' ), '', (string) $frame['function'] );
				}

				if ( '' === $src && ! empty( $frame['file'] ) ) {
					$file = (string) $frame['file'];
					if ( ! self::dev_audit_is_kit_file( $file ) ) {
						$line = isset( $frame['line'] ) ? (int) $frame['line'] : 0;
						$src  = self::dev_audit_format_source( $file, $line );
					}
				}

				if ( '' !== $src && ( ! $detect_component || '' !== $component ) ) {
					break;
				}
			}

			return array(
				'src'       => $src,
				'component' => $component,
			);
		}

		/**
		 * Whether a file path belongs to wenpai-admin-ui/php/.
		 *
		 * @param string $file Absolute file path from backtrace.
		 * @return bool
		 */
		private static function dev_audit_is_kit_file( $file ) {
			$norm = str_replace( '\\', '/', (string) $file );
			if ( null === self::$dev_audit_kit_dirs ) {
				$raw                      = rtrim( str_replace( '\\', '/', dirname( __DIR__ ) ), '/' ) . '/';
				self::$dev_audit_kit_dirs = array( $raw );
				$real                     = realpath( dirname( __DIR__ ) );
				if ( false !== $real ) {
					$real_norm = rtrim( str_replace( '\\', '/', $real ), '/' ) . '/';
					if ( ! in_array( $real_norm, self::$dev_audit_kit_dirs, true ) ) {
						self::$dev_audit_kit_dirs[] = $real_norm;
					}
				}
			}

			foreach ( self::$dev_audit_kit_dirs as $dir ) {
				if ( 0 === strpos( $norm, $dir ) ) {
					return true;
				}
			}
			return false !== strpos( $norm, '/wenpai-admin-ui/php/' );
		}

		/**
		 * Convert an absolute file path and line number to a safe relative owner location.
		 * Never returns an absolute server path.
		 *
		 * @param string $file File path from backtrace.
		 * @param int    $line Line number from backtrace.
		 * @return string
		 */
		private static function dev_audit_format_source( $file, $line ) {
			$norm = str_replace( '\\', '/', (string) $file );
			$line = (int) $line;
			$sfx  = $line > 0 ? ':' . $line : '';

			if ( defined( 'WP_PLUGIN_DIR' ) && '' !== (string) WP_PLUGIN_DIR ) {
				$rel = self::dev_audit_strip_root( $norm, (string) WP_PLUGIN_DIR );
				if ( null !== $rel ) {
					return self::dev_audit_owner_loc( $rel, '', $sfx );
				}
			}

			if ( function_exists( 'get_theme_root' ) ) {
				$theme_root = (string) get_theme_root();
				if ( '' !== $theme_root ) {
					$rel = self::dev_audit_strip_root( $norm, $theme_root );
					if ( null !== $rel ) {
						return self::dev_audit_owner_loc( $rel, 'theme/', $sfx );
					}
				}
			}

			foreach ( self::dev_audit_symlink_map() as $real_prefix => $owner_prefix ) {
				if ( 0 === strpos( $norm, $real_prefix ) ) {
					return $owner_prefix . substr( $norm, strlen( $real_prefix ) ) . $sfx;
				}
			}

			if ( preg_match( '#/wp-content/plugins/([^/]+)/(.+)$#', $norm, $m )
				|| preg_match( '#/plugins/([^/]+)/(.+)$#', $norm, $m ) ) {
				return $m[1] . '::' . $m[2] . $sfx;
			}

			if ( preg_match( '#/wp-content/themes/([^/]+)/(.+)$#', $norm, $m )
				|| preg_match( '#/themes/([^/]+)/(.+)$#', $norm, $m ) ) {
				return 'theme/' . $m[1] . '::' . $m[2] . $sfx;
			}

			return basename( $norm ) . $sfx;
		}

		/**
		 * Strip a root directory prefix (raw or realpath) from a normalized file path.
		 *
		 * @param string $norm_file Forward-slash normalized file path.
		 * @param string $root      Root directory path.
		 * @return string|null Relative path under $root, or null when not matched.
		 */
		private static function dev_audit_strip_root( $norm_file, $root ) {
			$roots = array( rtrim( str_replace( '\\', '/', $root ), '/' ) );
			$real  = realpath( $root );
			if ( false !== $real ) {
				$real_norm = rtrim( str_replace( '\\', '/', $real ), '/' );
				if ( ! in_array( $real_norm, $roots, true ) ) {
					$roots[] = $real_norm;
				}
			}
			foreach ( $roots as $r ) {
				if ( '' === $r ) {
					continue;
				}
				$prefix = $r . '/';
				if ( 0 === strpos( $norm_file, $prefix ) ) {
					return substr( $norm_file, strlen( $prefix ) );
				}
			}
			return null;
		}

		/**
		 * Build a cached map of symlinked plugin/theme directories to owner prefixes.
		 * Resolves local dev setups where wp-content/plugins/<slug> symlinks to ~/Projects/<slug>.
		 *
		 * @return array<string, string> Map of normalized realpath/ => '<owner>::'.
		 */
		private static function dev_audit_symlink_map() {
			if ( null !== self::$dev_audit_symlinks ) {
				return self::$dev_audit_symlinks;
			}
			self::$dev_audit_symlinks = array();
			$roots                    = array();
			if ( defined( 'WP_PLUGIN_DIR' ) && '' !== (string) WP_PLUGIN_DIR ) {
				$roots[] = array( (string) WP_PLUGIN_DIR, '' );
			}
			if ( function_exists( 'get_theme_root' ) ) {
				$theme_root = (string) get_theme_root();
				if ( '' !== $theme_root ) {
					$roots[] = array( $theme_root, 'theme/' );
				}
			}
			foreach ( $roots as $pair ) {
				list( $root, $prefix ) = $pair;
				$entries               = glob( rtrim( $root, '/\\' ) . '/*', GLOB_ONLYDIR );
				if ( ! is_array( $entries ) ) {
					continue;
				}
				foreach ( $entries as $entry ) {
					if ( ! is_link( $entry ) ) {
						continue;
					}
					$real = realpath( $entry );
					if ( false === $real ) {
						continue;
					}
					$slug = basename( $entry );
					if ( '' === $slug ) {
						continue;
					}
					$key                              = rtrim( str_replace( '\\', '/', $real ), '/' ) . '/';
					self::$dev_audit_symlinks[ $key ] = $prefix . $slug . '::';
				}
			}
			return self::$dev_audit_symlinks;
		}

		/**
		 * Format a relative path under a plugins or themes root into <prefix><slug>::<rel><sfx>.
		 *
		 * @param string $rel    Relative path under root.
		 * @param string $prefix Owner prefix ('' for plugins, 'theme/' for themes).
		 * @param string $sfx    Line suffix (':123' or '').
		 * @return string
		 */
		private static function dev_audit_owner_loc( $rel, $prefix, $sfx ) {
			$rel = ltrim( (string) $rel, '/' );
			if ( false !== strpos( $rel, '/' ) ) {
				list( $slug, $sub ) = explode( '/', $rel, 2 );
				if ( '' !== $slug && '' !== $sub ) {
					return $prefix . $slug . '::' . $sub . $sfx;
				}
			}
			return basename( $rel ) . $sfx;
		}
	}
}
