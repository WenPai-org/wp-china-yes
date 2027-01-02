<?php
/**
 * Semantic name → inline RemixIcon line path.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Wenpai_Admin_Icons', false ) ) {
	/**
	 * Product plugins call svg( 'help' ). Do not pass remote SVG.
	 */
	class Wenpai_Admin_Icons {

		/**
		 * Official WenPai ecosystem brand marks (default viewBox 0 0 24 24; optional per-mark viewBox/transform).
		 *
		 * Each mark preserves its official brand colors so it is never tinted to arbitrary
		 * semantic states (warn/ok/mute) in topbars, service cards, or affiliated plugin catalogs.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		private static function brand_paths() {
			static $brands = null;
			if ( null === $brands ) {
				$file   = __DIR__ . '/data/brand-icons.php';
				$brands = is_readable( $file ) ? include $file : array();
				if ( ! is_array( $brands ) ) {
					$brands = array();
				}
			}
			return $brands;
		}

		/**
		 * Lucide stroke icons (ISC). Multi-path; not Remix fill.
		 *
		 * @return array<string, list<string>>
		 */
		private static function lucide_paths() {
			return array(
				// lucide-static feather (stroke).
				'feather' => array(
					'M12.67 19a2 2 0 0 0 1.416-.588l6.154-6.172a6 6 0 0 0-8.49-8.49L5.586 9.914A2 2 0 0 0 5 11.328V18a1 1 0 0 0 1 1z',
					'M16 8 2 22',
					'M17.5 15H9',
				),
			);
		}

		/**
		 * Remix fill paths from icons/paths.php, read once per request.
		 *
		 * @return array<string, string>
		 */
		private static function fill_paths() {
			static $paths = null;
			if ( null === $paths ) {
				$dir   = function_exists( 'wenpai_admin_ui_winner_dir' ) ? wenpai_admin_ui_winner_dir() : dirname( __DIR__ );
				$file  = $dir . '/icons/paths.php';
				$paths = is_readable( $file ) ? include $file : array();
				if ( ! is_array( $paths ) ) {
					$paths = array();
				}
			}
			return $paths;
		}

		/**
		 * Whether a semantic icon name exists (svg() falls back to info; this does not).
		 *
		 * @param string $name Semantic key.
		 * @return bool
		 */
		public static function has( $name ) {
			$name = (string) $name;
			if ( '' === $name ) {
				return false;
			}
			$brands = self::brand_paths();
			$lucide = self::lucide_paths();
			$paths  = self::fill_paths();
			return isset( $brands[ $name ] ) || isset( $lucide[ $name ] ) || ! empty( $paths[ $name ] );
		}

		/**
		 * Every icon name (brand + lucide + fill), deduplicated and sorted.
		 *
		 * For pickers such as the settings `icon` field; has() stays the
		 * single-name check.
		 *
		 * @return string[]
		 */
		public static function names() {
			$names = array_merge( array_keys( self::brand_paths() ), array_keys( self::lucide_paths() ), array_keys( self::fill_paths() ) );
			$names = array_values( array_unique( $names ) );
			sort( $names, SORT_STRING );
			return $names;
		}

		/**
		 * Inline SVG markup for a semantic icon name.
		 *
		 * @param string $name  Semantic key from icons/map.json or brand_paths().
		 * @param string $class CSS class, default wenpai-ico.
		 * @return string Safe HTML.
		 */
		public static function svg( $name, $class = 'wenpai-ico' ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound -- Public API; renaming would break PHP 8 named-argument callers.
			$brands = self::brand_paths();
			if ( isset( $brands[ $name ] ) ) {
				$mark     = $brands[ $name ];
				$view_box = ! empty( $mark['viewBox'] ) ? (string) $mark['viewBox'] : '0 0 24 24';
				$inner    = '';
				foreach ( (array) ( $mark['paths'] ?? array() ) as $layer ) {
					if ( empty( $layer['d'] ) ) {
						continue;
					}
					$attrs = '';
					if ( ! empty( $layer['fill'] ) ) {
						$attrs .= ' fill="' . esc_attr( (string) $layer['fill'] ) . '"';
					}
					if ( ! empty( $layer['rule'] ) ) {
						$rule   = esc_attr( (string) $layer['rule'] );
						$attrs .= ' fill-rule="' . $rule . '" clip-rule="' . $rule . '"';
					}
					$inner .= '<path' . $attrs . ' d="' . esc_attr( (string) $layer['d'] ) . '"/>';
				}
				if ( ! empty( $mark['transform'] ) ) {
					$inner = '<g transform="' . esc_attr( (string) $mark['transform'] ) . '">' . $inner . '</g>';
				}
				if ( ! empty( $mark['stroke'] ) ) {
					return '<svg class="' . esc_attr( $class ) . '" data-wenpai-brand-mark="1" viewBox="' . esc_attr( $view_box ) . '" fill="none" stroke="' . esc_attr( (string) $mark['stroke'] ) . '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
				}
				return '<svg class="' . esc_attr( $class ) . '" data-wenpai-brand-mark="1" viewBox="' . esc_attr( $view_box ) . '" fill="none" aria-hidden="true">' . $inner . '</svg>';
			}
			$lucide = self::lucide_paths();
			if ( isset( $lucide[ $name ] ) ) {
				$inner = '';
				foreach ( $lucide[ $name ] as $d ) {
					$inner .= '<path d="' . esc_attr( $d ) . '"/>';
				}
				return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
			}
			$paths = self::fill_paths();
			if ( ! isset( $paths[ $name ] ) && defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( '_doing_it_wrong' ) ) {
				$bad_key = is_scalar( $name ) ? (string) $name : gettype( $name );
				_doing_it_wrong( 'Wenpai_Admin_Icons::svg', sprintf( 'Unknown icon key 「%s」; falling back to 「info」.', $bad_key ), '0.19.0' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain developer message escaped by WP core.
			}
			$d = isset( $paths[ $name ] ) ? $paths[ $name ] : ( isset( $paths['info'] ) ? $paths['info'] : '' );
			if ( '' === $d ) {
				return '';
			}
			return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . esc_attr( $d ) . '"/></svg>';
		}
	}
}
