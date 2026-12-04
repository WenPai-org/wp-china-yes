<?php
/**
 * Settings-plugin chrome: top bar, tabs, wrap, footer.
 * Strings are passed in by the product plugin (no kit text domain).
 *
 * Markup matches prototypes: .wenpai-top > .wenpai-wrap > .wenpai-head,
 * then main.wenpai-main.wenpai-wrap, footer.foot.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/traits/trait-wenpai-admin-shell-feedback.php';

if ( ! class_exists( 'Wenpai_Admin_Shell', false ) ) {
	/**
	 * Echoes markup. Product fills the inner pages.
	 */
	class Wenpai_Admin_Shell {

		use Wenpai_Admin_Shell_Feedback;

		/**
		 * Default Cyberforums prefilled topic endpoint.
		 *
		 * @var string
		 */
		const DEFAULT_FEEDBACK_BASE_URL = 'https://meta.cyberforums.com/new-topic';

		/**
		 * Default Cyberforums category ID (2 = WenPai.org / 文派开源).
		 *
		 * @var int
		 */
		const DEFAULT_FEEDBACK_CATEGORY_ID = 2;

		/**
		 * Echo the opening chrome: top bar, brand, tabs and main wrapper.
		 *
		 * @param array $args {
		 *     Shell arguments.
		 *
		 *     @type string $slug            Product slug (wpslug / wpsss). Printed as
		 *                                   data-wenpai-product on .wenpai-app (0.3.0+).
		 *     @type string $name            Product display name (already translated).
		 *     @type string $mark_html       Product SVG for .wenpai-mark.
		 *     @type string $home_url        Brand link. Defaults to first tab url.
		 *     @type string $current         Current tab id.
		 *     @type array  $tabs            array of array{ id, label, url, icon_html? }.
		 *     @type string $head_extra      Optional HTML after tabs (wizard exit). Caller escapes.
		 *     @type string $head_right_html Optional HTML at the start of .wenpai-head-right, before help. Caller escapes.
		 *     @type string $help_url        Optional.
		 *     @type string $help_label      Optional, already translated.
		 *     @type string $help_icon_html  Optional SVG, caller escapes.
		 *     @type string $feedback_url    Optional.
		 *     @type string $feedback_label  Optional.
		 *     @type string $feedback_icon_html Optional SVG.
		 *     @type string|array $feedback  Optional footer feedback link: URL string or feedback_url()
		 *                                   config array (plus optional 'label'). Rendered by close().
		 *     @type bool   $whitelabel      Optional explicit white-label flag.
		 *     @type string $version         Plugin version string.
		 *     @type string $doc_url         Footer doc link.
		 *     @type string $doc_label       Footer doc label.
		 *     @type array  $links           Footer links: array of array{ url, label } (0.2.5+). An
		 *                                   entry with 'text' and no url is plain text (escaped).
		 *     @type string $main_class      Extra classes on main.wenpai-main (0.2.5+), e.g. is-narrow.
		 *     @type string $new_tab_label   Screen-reader hint after the feedback and footer links,
		 *                                   which open in a new tab (0.3.0+). Default 「（在新标签页打开）」;
		 *                                   '' prints none. Pass it to close() too for the footer.
		 * }
		 */
		public static function open( $args ) {
			$name    = isset( $args['name'] ) ? $args['name'] : '';
			$mark    = isset( $args['mark_html'] ) ? $args['mark_html'] : '';
			$current = isset( $args['current'] ) ? $args['current'] : '';
			$tabs    = isset( $args['tabs'] ) && is_array( $args['tabs'] ) ? $args['tabs'] : array();
			$home    = isset( $args['home_url'] ) ? $args['home_url'] : '';
			if ( '' === $home && isset( $tabs[0]['url'] ) ) {
				$home = $tabs[0]['url'];
			}

			$slug = isset( $args['slug'] ) && is_string( $args['slug'] ) ? sanitize_key( $args['slug'] ) : '';
			echo '<div class="wenpai-app"' . ( '' !== $slug ? ' data-wenpai-product="' . esc_attr( $slug ) . '"' : '' ) . '>';
			echo '<div class="wenpai-top"><div class="wenpai-wrap">';
			echo '<div class="wenpai-head">';
			echo '<a class="wenpai-brand" href="' . esc_url( $home ) . '">';
			echo '<span class="wenpai-mark">' . $mark . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- product SVG.
			echo '<span class="wenpai-name">' . esc_html( $name ) . '</span>';
			echo '</a>';
			if ( array() !== $tabs ) {
				echo '<nav class="wenpai-tabs" aria-label="' . esc_attr( $name ) . '">';
				foreach ( $tabs as $tab ) {
					$id    = isset( $tab['id'] ) ? $tab['id'] : '';
					$label = isset( $tab['label'] ) ? $tab['label'] : '';
					$url   = isset( $tab['url'] ) ? $tab['url'] : '';
					$icon  = isset( $tab['icon_html'] ) ? $tab['icon_html'] : '';
					$cls   = 'wenpai-tab';
					if ( $id === $current ) {
						$cls .= ' is-active';
					}
					echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '">';
					echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- product SVG.
					echo esc_html( $label );
					echo '</a>';
				}
				echo '</nav>';
			}
			if ( ! empty( $args['head_extra'] ) ) {
				echo $args['head_extra']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller HTML.
			}
			echo '<div class="wenpai-head-right">';
			if ( ! empty( $args['head_right_html'] ) ) {
				echo $args['head_right_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller HTML.
			}
			if ( ! empty( $args['help_url'] ) ) {
				$hl  = isset( $args['help_label'] ) ? $args['help_label'] : '帮助';
				$hcl = 'btn btn-ghost wenpai-head-action';
				if ( 'help' === $current ) {
					$hcl .= ' is-active';
				}
				$hicon = isset( $args['help_icon_html'] ) ? $args['help_icon_html'] : '';
				echo '<a class="' . esc_attr( $hcl ) . '" href="' . esc_url( $args['help_url'] ) . '">';
				echo $hicon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- product SVG.
				echo '<span class="wenpai-head-label">' . esc_html( $hl ) . '</span>';
				echo '</a>';
			}
			if ( ! empty( $args['feedback_url'] ) ) {
				$furl = (string) $args['feedback_url'];
				if ( self::is_default_feedback_host( $furl ) ) {
					$wl = self::whitelabel_state( $args );
					if ( $wl['active'] ) {
						$furl = ( '' !== $wl['override_url'] && ! self::is_default_feedback_host( $wl['override_url'] ) )
							? self::sanitize_http_url( $wl['override_url'] )
							: '';
					}
				}
				if ( '' !== $furl ) {
					$fl    = isset( $args['feedback_label'] ) ? $args['feedback_label'] : '反馈';
					$ficon = isset( $args['feedback_icon_html'] ) ? $args['feedback_icon_html'] : '';
					echo '<a class="btn btn-ghost wenpai-head-action" href="' . esc_url( $furl ) . '" target="_blank" rel="noopener noreferrer">';
					echo $ficon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- product SVG.
					echo '<span class="wenpai-head-label">' . esc_html( $fl ) . '</span>';
					echo self::new_tab_hint( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in new_tab_hint().
					echo '</a>';
				}
			}
			echo '</div>';
			echo '</div></div></div>';
			$mc = isset( $args['main_class'] ) ? ' ' . $args['main_class'] : '';
			echo '<main class="' . esc_attr( 'wenpai-main wenpai-wrap' . $mc ) . '">';
		}

		/**
		 * Close main + footer.
		 *
		 * @param array $args Same as open(); uses version / doc_url / doc_label / links / new_tab_label.
		 */
		public static function close( $args = array() ) {
			$ver = isset( $args['version'] ) ? $args['version'] : '';
			$doc = isset( $args['doc_url'] ) ? $args['doc_url'] : '';
			$dl  = isset( $args['doc_label'] ) ? $args['doc_label'] : '';

			echo '<footer class="foot">';
			if ( '' !== $ver ) {
				echo '<span>' . esc_html( $ver ) . '</span>';
			}
			$links = isset( $args['links'] ) && is_array( $args['links'] ) ? $args['links'] : array();
			if ( '' !== $doc ) {
				array_unshift(
					$links,
					array(
						'url'   => $doc,
						'label' => $dl,
					)
				);
			}
			if ( isset( $args['feedback'] ) ) {
				$fb = self::resolve_feedback( $args['feedback'], $args );
				if ( '' !== $fb['url'] ) {
					$links[] = array(
						'url'   => $fb['url'],
						'label' => $fb['label'],
					);
				}
			}
			if ( array() !== $links ) {
				echo '<span class="r">';
				foreach ( $links as $link ) {
					if ( empty( $link['url'] ) ) {
						if ( isset( $link['text'] ) && is_scalar( $link['text'] ) && '' !== (string) $link['text'] ) {
							echo '<span>' . esc_html( (string) $link['text'] ) . '</span>';
						}
						continue;
					}
					echo '<a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( isset( $link['label'] ) ? $link['label'] : '' ) . self::new_tab_hint( $args ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in new_tab_hint().
				}
				echo '</span>';
			}
			echo '</footer>';
			echo '</main>';
			echo '</div>';
		}

		/**
		 * Page heading inside main.
		 *
		 * @param string $title           Already translated.
		 * @param string $lede            Already translated. Optional.
		 * @param string $aside           Optional HTML for .mode (escaped by caller).
		 * @param string $lede_extra_html Optional inline HTML appended inside .wenpai-lede (e.g. drawer_toggle_html(); escaped by caller).
		 */
		public static function page_head( $title, $lede = '', $aside = '', $lede_extra_html = '' ) {
			echo '<div class="wenpai-page-head">';
			echo '<div>';
			echo '<h1 class="wenpai-h1">' . esc_html( $title ) . '</h1>';
			if ( '' !== $lede || '' !== $lede_extra_html ) {
				echo '<p class="wenpai-lede">';
				if ( '' !== $lede ) {
					echo esc_html( $lede );
				}
				if ( '' !== $lede_extra_html ) {
					echo $lede_extra_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller HTML (e.g. Wenpai_Admin_UI::drawer_toggle_html).
				}
				echo '</p>';
			}
			echo '</div>';
			if ( '' !== $aside ) {
				echo '<div class="mode">' . $aside . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- caller HTML.
			}
			echo '</div>';
		}

		/**
		 * Drill-down subpage heading with back breadcrumb link above the page head (kit 0.12.0).
		 *
		 * @param array $args {
		 *     Subpage heading arguments.
		 *
		 *     @type string $title      Subpage h1 title (already translated).
		 *     @type string $back_url   Parent tab/directory URL.
		 *     @type string $back_label Back link label (e.g. 「返回功能列表」).
		 *     @type string $lede       Optional subtitle.
		 *     @type string $aside_html Optional HTML for .mode (pill, switch, or secondary action; caller escapes).
		 * }
		 */
		public static function subpage_head( $args = array() ) {
			$title      = isset( $args['title'] ) ? (string) $args['title'] : '';
			$back_url   = isset( $args['back_url'] ) ? (string) $args['back_url'] : '';
			$back_label = isset( $args['back_label'] ) ? (string) $args['back_label'] : '';
			$lede       = isset( $args['lede'] ) ? (string) $args['lede'] : '';
			$aside_html = isset( $args['aside_html'] ) ? (string) $args['aside_html'] : '';
			$arrow      = class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( 'arrow-left' ) : '';

			echo '<div class="wenpai-subhead">';
			if ( '' !== $back_url && '' !== $back_label ) {
				echo '<a class="wenpai-back" href="' . esc_url( $back_url ) . '">';
				echo $arrow; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Wenpai_Admin_Icons::svg() safe SVG.
				echo '<span>' . esc_html( $back_label ) . '</span>';
				echo '</a>';
			}
			self::page_head( $title, $lede, $aside_html );
			echo '</div>';
		}

		/**
		 * Screen-reader hint after a link that opens in a new tab (0.3.0+).
		 *
		 * @param array $args open() / close() args; new_tab_label overrides the text.
		 * @return string Escaped HTML, or '' when new_tab_label is ''.
		 */
		private static function new_tab_hint( $args ) {
			$label = isset( $args['new_tab_label'] ) ? (string) $args['new_tab_label'] : '（在新标签页打开）';
			return '' === $label ? '' : '<span class="screen-reader-text">' . esc_html( $label ) . '</span>';
		}
	}
}
