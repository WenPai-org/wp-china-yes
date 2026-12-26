<?php
/**
 * Enqueue the winning kit CSS/JS. Handle is always wenpai-admin-ui (or wenpai-admin-ui-embed when full => false).
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wenpai_Admin_Loader', false ) ) {
	/**
	 * Asset loader. Call after wenpai_admin_ui_boot().
	 */
	class Wenpai_Admin_Loader {

		const STYLE_HANDLE            = 'wenpai-admin-ui';
		const SCRIPT_HANDLE           = 'wenpai-admin-ui';
		const TOKENS_HANDLE           = 'wenpai-admin-ui-tokens';
		const EMBED_HANDLE            = 'wenpai-admin-ui-embed';
		const THEME_WEIXIAODUO_HANDLE = 'wenpai-admin-ui-theme-weixiaoduo';

		/**
		 * Extra admin body classes requested through enqueue( array( 'body' => ... ) ).
		 *
		 * @var string[]
		 */
		private static $body_classes = array();

		/**
		 * Register and enqueue the kit stylesheet and script.
		 *
		 * When $full is false (out-of-shell WordPress host surfaces such as media library
		 * columns or metaboxes), only the standalone < 3KB css/wenpai-embed.css is
		 * registered and enqueued; never wenpai-admin.css, wenpai-admin-wp.css, or
		 * js/wenpai-admin.js (v0.18.0).
		 *
		 * @param array $args {
		 *     Optional. Enqueue arguments.
		 *
		 *     @type string $body Optional body class for the product CSS, e.g.
		 *                        wpsss-admin. Added to the admin body (0.3.0+); a
		 *                        class the product already adds is not duplicated.
		 *     @type bool   $full  Whether to load the full-page shell CSS/JS (default true).
		 *                         Adds body.wenpai-ui-page when true; loads only
		 *                         wenpai-embed.css when false.
		 *     @type string $theme Optional brand preset ('weixiaoduo' loads css/wenpai-theme-weixiaoduo.css).
		 * }
		 */
		public static function enqueue( $args = array() ) {
			if ( ! function_exists( 'wp_register_style' ) ) {
				return;
			}

			$dir = function_exists( 'wenpai_admin_ui_winner_dir' ) ? wenpai_admin_ui_winner_dir() : '';
			if ( '' === $dir ) {
				return;
			}

			$ver = isset( $GLOBALS['wenpai_admin_ui_winner']['version'] )
				? (string) $GLOBALS['wenpai_admin_ui_winner']['version']
				: '0.0.1';
			$ref = $dir . '/VERSION';

			if ( ! empty( $args['body'] ) && is_string( $args['body'] ) ) {
				$extra = sanitize_html_class( $args['body'] );
				if ( '' !== $extra && ! in_array( $extra, self::$body_classes, true ) ) {
					self::$body_classes[] = $extra;
				}
				if ( false === has_filter( 'admin_body_class', array( __CLASS__, 'extra_body_class' ) ) ) {
					add_filter( 'admin_body_class', array( __CLASS__, 'extra_body_class' ) );
				}
			}

			$full = ! isset( $args['full'] ) || (bool) $args['full'];
			if ( ! $full ) {
				$embed_file = $dir . '/css/wenpai-embed.css';
				if ( is_readable( $embed_file ) ) {
					wp_register_style(
						self::EMBED_HANDLE,
						plugins_url( 'css/wenpai-embed.css', $ref ),
						array(),
						self::asset_ver( $ver, $embed_file )
					);
					wp_enqueue_style( self::EMBED_HANDLE );
				}
				return;
			}

			$tok_file = $dir . '/css/wenpai-tokens.css';
			$css_file = $dir . '/css/wenpai-admin.css';
			$wp_file  = $dir . '/css/wenpai-admin-wp.css';
			$js_file  = $dir . '/js/wenpai-admin.js';

			// Tokens first: wenpai-admin.css reads every color and size from them.
			$deps = array();
			if ( is_readable( $tok_file ) ) {
				wp_register_style(
					self::TOKENS_HANDLE,
					plugins_url( 'css/wenpai-tokens.css', $ref ),
					array(),
					self::asset_ver( $ver, $tok_file )
				);
				$deps[] = self::TOKENS_HANDLE;
			}
			wp_register_style(
				self::STYLE_HANDLE,
				plugins_url( 'css/wenpai-admin.css', $ref ),
				$deps,
				self::asset_ver( $ver, $css_file )
			);
			wp_register_style(
				self::STYLE_HANDLE . '-wp',
				plugins_url( 'css/wenpai-admin-wp.css', $ref ),
				array( self::STYLE_HANDLE ),
				self::asset_ver( $ver, $wp_file )
			);

			if ( is_readable( $css_file ) ) {
				wp_enqueue_style( self::STYLE_HANDLE );
			}

			if ( is_readable( $wp_file ) ) {
				wp_enqueue_style( self::STYLE_HANDLE . '-wp' );
				add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
			}

			$theme = isset( $args['theme'] ) && is_string( $args['theme'] ) ? sanitize_key( $args['theme'] ) : '';
			if ( '' === $theme && ! empty( $args['body'] ) && is_string( $args['body'] ) && 0 === strpos( $args['body'], 'wei-' ) ) {
				$theme = 'weixiaoduo';
			}
			if ( 'weixiaoduo' === $theme ) {
				$theme_file = $dir . '/css/wenpai-theme-weixiaoduo.css';
				if ( is_readable( $theme_file ) ) {
					wp_register_style(
						self::THEME_WEIXIAODUO_HANDLE,
						plugins_url( 'css/wenpai-theme-weixiaoduo.css', $ref ),
						array( self::STYLE_HANDLE ),
						self::asset_ver( $ver, $theme_file )
					);
					wp_enqueue_style( self::THEME_WEIXIAODUO_HANDLE );
				}
			}

			if ( is_readable( $js_file ) && function_exists( 'wp_register_script' ) ) {
				wp_register_script(
					self::SCRIPT_HANDLE,
					plugins_url( 'js/wenpai-admin.js', $ref ),
					array(),
					self::asset_ver( $ver, $js_file ),
					true
				);
				wp_enqueue_script( self::SCRIPT_HANDLE );
			}
		}

		/**
		 * Append filemtime to kit asset version so CSS/JS updates bust browser caches automatically.
		 *
		 * @param string $base_ver Base kit version (e.g. 0.15.0).
		 * @param string $file     Absolute local asset path.
		 * @return string
		 */
		private static function asset_ver( $base_ver, $file ) {
			if ( is_readable( $file ) ) {
				$mtime = filemtime( $file );
				if ( false !== $mtime && $mtime > 0 ) {
					return $base_ver . '.' . (string) $mtime;
				}
			}
			return $base_ver;
		}

		/**
		 * Full-page shell chrome. Product still adds body.{slug}-admin for its own CSS.
		 *
		 * @param string $classes Space-separated body classes.
		 * @return string
		 */
		public static function body_class( $classes ) {
			if ( false === strpos( ' ' . $classes . ' ', ' wenpai-ui-page ' ) ) {
				$classes .= ' wenpai-ui-page';
			}
			return $classes;
		}

		/**
		 * Body classes passed as enqueue( array( 'body' => ... ) ).
		 *
		 * @param string $classes Space-separated body classes.
		 * @return string
		 */
		public static function extra_body_class( $classes ) {
			foreach ( self::$body_classes as $c ) {
				if ( false === strpos( ' ' . $classes . ' ', ' ' . $c . ' ' ) ) {
					$classes .= ' ' . $c;
				}
			}
			return $classes;
		}
	}
}
