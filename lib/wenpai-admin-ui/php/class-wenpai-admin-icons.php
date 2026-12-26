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
				// Official WPCY two-leaf brand mark (#111811 silhouette + #8BC53F leaf, viewBox 0 0 64 64).
				'wpcy'    => array(
					'viewBox'   => '0 0 64 64',
					'transform' => 'translate(2.8428 61.1002) scale(0.005695 -0.005695)',
					'paths'     => array(
						array(
							'd'    => 'M8578 9462 c-189 -98 -344 -218 -573 -443 -210 -206 -236 -221 -450 -248 -279 -36 -337 -44 -412 -56 -96 -17 -125 -23 -173 -35 -19 -5 -84 -21 -144 -36 -675 -162 -1241 -565 -1643 -1169 -154 -232 -212 -337 -419 -769 -285 -594 -443 -842 -717 -1123 -93 -95 -109 -117 -113 -150 -6 -46 21 -95 64 -117 44 -23 264 -79 457 -116 22 -5 67 -14 100 -20 166 -33 439 -71 735 -101 152 -16 802 -16 940 0 231 26 445 57 535 76 654 139 1092 387 1430 810 164 205 268 442 335 765 27 134 34 314 16 476 -36 337 -80 507 -218 843 -175 425 -176 483 -18 639 85 84 220 176 411 280 227 123 229 125 229 237 0 82 -37 161 -103 222 -94 87 -154 95 -269 35z M1625 6871 c-147 -30 -258 -112 -314 -230 -46 -99 -34 -317 36 -661 16 -79 67 -284 83 -335 75 -235 128 -370 233 -590 72 -150 72 -150 72 -275 0 -69 -6 -156 -14 -195 -57 -289 -56 -284 -93 -565 -29 -221 -31 -773 -5 -970 90 -655 330 -1191 712 -1589 310 -323 720 -562 1115 -651 111 -25 146 -32 255 -49 381 -61 850 -44 1335 48 137 26 386 86 548 132 17 5 47 13 65 18 202 56 599 192 792 271 516 212 1062 486 1362 684 33 23 96 63 140 90 184 115 429 300 449 338 20 38 14 101 -13 130 -18 21 -113 68 -137 68 -13 0 -39 10 -186 68 -173 68 -444 221 -630 355 -210 151 -374 288 -745 622 -379 341 -589 507 -887 698 -195 125 -616 315 -818 369 -19 5 -48 13 -65 18 -128 37 -277 67 -490 100 -147 22 -358 31 -900 40 -319 5 -609 14 -645 19 -36 6 -99 15 -140 21 -402 57 -547 233 -658 795 -11 55 -25 141 -32 190 -6 50 -16 119 -22 155 -6 37 -12 208 -12 395 -1 361 -1 359 -63 416 -69 65 -206 94 -328 70z',
							'fill' => '#111811',
							'rule' => 'evenodd',
						),
						array(
							'd'    => 'M7590 8523 c-572 -60 -1113 -222 -1412 -421 -23 -15 -51 -34 -64 -42 -183 -122 -251 -179 -399 -331 -256 -265 -386 -471 -702 -1108 -294 -594 -386 -752 -577 -990 -76 -93 -87 -119 -63 -139 6 -5 91 -26 187 -45 277 -56 408 -75 735 -109 162 -17 773 -17 935 0 725 75 1170 234 1548 554 255 215 425 516 494 873 20 108 18 454 -5 580 -32 179 -108 441 -161 558 -56 122 -117 281 -144 373 -37 131 -47 132 -127 17 -617 -887 -1277 -1571 -1960 -2029 -265 -177 -556 -346 -571 -331 -3 2 37 35 88 73 431 319 932 765 1233 1099 183 204 284 324 390 465 44 58 98 128 120 155 23 28 63 82 90 120 468 671 456 652 429 672 -10 7 -20 12 -23 11 -3 0 -22 -3 -41 -5z M2310 4681 c0 -10 94 -129 187 -236 79 -91 344 -341 448 -422 272 -212 557 -414 690 -489 11 -6 61 -36 110 -66 119 -73 380 -215 530 -288 149 -72 336 -160 341 -160 2 0 27 -11 56 -24 119 -54 321 -137 453 -186 77 -28 167 -62 201 -75 173 -67 580 -196 804 -255 147 -38 183 -51 172 -62 -6 -6 -35 -6 -83 1 -41 6 -135 20 -209 31 -74 11 -157 24 -185 30 -27 6 -63 13 -80 16 -16 3 -48 9 -70 14 -22 5 -85 19 -140 31 -391 83 -1022 298 -1415 481 -25 12 -88 41 -140 65 -401 186 -755 401 -1134 688 -270 204 -590 504 -749 702 -63 77 -73 85 -98 72 -19 -10 -23 -22 -49 -172 -144 -815 -96 -1515 143 -2067 247 -574 718 -1020 1266 -1200 233 -77 438 -109 746 -116 362 -9 711 26 1050 106 134 31 224 53 250 61 17 5 77 23 135 39 218 60 417 126 665 221 61 22 135 50 165 61 164 61 693 308 875 411 33 18 92 51 130 72 186 102 561 340 569 362 11 28 -10 43 -153 113 -344 168 -666 400 -1122 810 -64 58 -172 155 -240 216 -179 161 -399 338 -569 459 -329 234 -653 392 -1015 494 -344 97 -492 112 -1175 121 -674 9 -925 28 -1131 84 -134 37 -156 44 -176 55 -26 13 -53 15 -53 2z',
							'fill' => '#8BC53F',
							'rule' => 'evenodd',
						),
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
					return '<svg class="' . esc_attr( $class ) . '" viewBox="' . esc_attr( $view_box ) . '" fill="none" stroke="' . esc_attr( (string) $mark['stroke'] ) . '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
				}
				return '<svg class="' . esc_attr( $class ) . '" viewBox="' . esc_attr( $view_box ) . '" fill="none" aria-hidden="true">' . $inner . '</svg>';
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
