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
		 * Official WenPai ecosystem brand marks (viewBox 0 0 24 24).
		 *
		 * Each mark preserves its official brand colors so it is never tinted to arbitrary
		 * semantic states (warn/ok/mute) in topbars, service cards, or affiliated plugin catalogs.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		private static function brand_paths() {
			return array(
				// Official WPMind crimson heart mark (#A52729, fill-rule evenodd).
				'wpmind'  => array(
					'paths' => array(
						array(
							'd'    => 'M11.90 5.89c-0.01 -0.01 -0.83 -0.86 -0.95 -0.97c-0.91 -0.76 -2.26 -1.23 -3.46 -1.17c-1.64 0.08 -3.14 0.81 -4.13 2.13c-0.74 1.00 -1.11 2.21 -1.06 3.47c0.01 0.24 0.08 0.47 0.10 0.70c0.02 0.22 0.11 0.67 0.21 0.85c0.08 0.13 0.13 0.31 0.19 0.44c0.16 0.37 0.42 0.78 0.69 1.10c0.59 0.69 8.44 8.49 8.45 8.49c0.02 0.01 0.06 -0.03 0.07 -0.04c0.34 -0.39 0.79 -0.73 1.13 -1.13c0.47 -0.54 1.03 -1.08 1.56 -1.58c1.10 -1.04 2.18 -2.13 3.22 -3.23c0.91 -0.95 1.97 -1.82 2.75 -2.87c0.20 -0.26 0.41 -0.65 0.52 -0.95c0.04 -0.10 0.08 -0.28 0.13 -0.37c0.16 -0.29 0.21 -0.77 0.24 -1.10c0.19 -1.76 -0.43 -3.29 -1.66 -4.52c-0.99 -0.99 -2.83 -1.70 -4.23 -1.41c-0.28 0.06 -0.73 0.05 -0.98 0.18c-0.19 0.11 -0.44 0.16 -0.65 0.25c-0.61 0.29 -1.15 0.66 -1.63 1.14c-0.15 0.15 -0.42 0.39 -0.51 0.59ZM16.52 10.50c0.21 -0.21 0.42 -0.30 0.59 -0.57c0.21 -0.34 0.09 -0.90 -0.10 -1.21c-0.13 -0.20 -0.38 -0.34 -0.58 -0.45c-0.20 -0.12 -0.59 -0.08 -0.82 -0.08c-0.03 -0.14 -0.05 -1.55 -0.01 -1.60c0.05 -0.07 0.75 0.03 0.85 0.04c2.20 0.25 3.16 3.21 1.53 4.72c-0.05 0.05 -0.25 0.29 -0.30 0.29c-0.09 0.00 -1.03 -1.00 -1.16 -1.14Z',
							'fill' => '#A52729',
							'rule' => 'evenodd',
						),
					),
				),
				// Official Bisheng folded-page two-tone mark (#24262b frame + #3f58e1 inner pane).
				'bisheng' => array(
					'paths' => array(
						array(
							'd'    => 'M12.2 8.2V2.2c0-.65-.78-.98-1.24-.52L5.3 7.34c-.35.35-.55.83-.55 1.33v12.13c0 .94.76 1.7 1.7 1.7h11.1c.94 0 1.7-.76 1.7-1.7V9.9c0-.94-.76-1.7-1.7-1.7H12.2zM6.7 20.65l5.05-5.05c.29-.29.45-.68.45-1.1V10.05h4.9c.28 0 .5.22.5.5v9.6c0 .28-.22.5-.5.5H6.7z',
							'fill' => '#24262b',
							'rule' => 'evenodd',
						),
						array(
							'd'    => 'M6.7 20.65l5.05-5.05c.29-.29.45-.68.45-1.1V10.05h4.9c.28 0 .5.22.5.5v9.6c0 .28-.22.5-.5.5H6.7z',
							'fill' => '#3f58e1',
						),
					),
				),
				// Official WPCY leaf brand mark (clean green outline leaf matching WPCY topbar).
				'wpcy'    => array(
					'stroke' => '#16a34a',
					'paths'  => array(
						array( 'd' => 'M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z' ),
						array( 'd' => 'M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12' ),
					),
				),
			);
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
				$mark  = $brands[ $name ];
				$inner = '';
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
				if ( ! empty( $mark['stroke'] ) ) {
					return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="none" stroke="' . esc_attr( (string) $mark['stroke'] ) . '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
				}
				return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="none" aria-hidden="true">' . $inner . '</svg>';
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
			$d     = isset( $paths[ $name ] ) ? $paths[ $name ] : ( isset( $paths['info'] ) ? $paths['info'] : '' );
			if ( '' === $d ) {
				return '';
			}
			return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . esc_attr( $d ) . '"/></svg>';
		}
	}
}
