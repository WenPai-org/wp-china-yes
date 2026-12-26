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
		 * Active shell-level row/card icon style ('bare', 'tile', 'none', or '').
		 * Reset on close() so pages never leak state into later renders.
		 *
		 * @var string
		 */
		private static $row_icon_style = '';

		/**
		 * Active shell slug & whether top-bar feedback was rendered (D-53 dedupe, reset on close).
		 *
		 * @var string
		 */
		private static $active_slug = '';

		/**
		 * Whether open() rendered a top-bar feedback link (D-53 footer dedupe).
		 *
		 * @var bool
		 */
		private static $topbar_feedback = false;

		/**
		 * Return the active shell-level icon style for rows, folds, and cards.
		 *
		 * @return string 'bare'|'tile'|'none'|''.
		 */
		public static function row_icon_style() {
			return self::$row_icon_style;
		}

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
		 *     @type string $row_icon_style  Optional page-wide row/fold/card icon style: 'bare' (17px light-line
		 *                                   Plan B icons), 'tile' (default 36px box), or 'none' (0.15.0+).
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

			$slug       = isset( $args['slug'] ) && is_string( $args['slug'] ) ? sanitize_key( $args['slug'] ) : '';
			$icon_style = isset( $args['row_icon_style'] ) && is_string( $args['row_icon_style'] ) ? sanitize_key( $args['row_icon_style'] ) : '';
			if ( ! in_array( $icon_style, array( 'bare', 'tile', 'none' ), true ) ) {
				$icon_style = '';
			}
			self::$row_icon_style  = $icon_style;
			self::$active_slug     = $slug;
			self::$topbar_feedback = false;
			$app_cls               = 'wenpai-app' . ( 'bare' === $icon_style ? ' wenpai-app--bare-icons' : '' );
			$ctrl_state            = self::resolve_shell_control_state( $args, $slug );
			$ctrl_attrs            = '';
			if ( ! empty( $ctrl_state['active'] ) && 'hybrid' !== $ctrl_state['mode'] ) {
				$ctrl_attrs .= ' data-control-mode="' . esc_attr( $ctrl_state['mode'] ) . '"';
				if ( 'agent_only' === $ctrl_state['mode'] && ! empty( $ctrl_state['break_glass_active'] ) ) {
					$ctrl_attrs .= ' data-break-glass="active"';
					if ( null !== $ctrl_state['break_glass_until'] ) {
						$ctrl_attrs .= ' data-break-glass-until="' . esc_attr( (string) $ctrl_state['break_glass_until'] ) . '"';
					}
				}
			}
			echo '<div class="' . esc_attr( $app_cls ) . '"' . ( '' !== $slug ? ' data-wenpai-product="' . esc_attr( $slug ) . '"' : '' ) . $ctrl_attrs . self::dev_audit_attrs( 'shell_open' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $ctrl_attrs and dev_audit_attrs() escape attribute values.
			echo '<div class="wenpai-top"><div class="wenpai-wrap">';
			echo '<div class="wenpai-head">';
			echo '<a class="wenpai-brand" href="' . esc_url( $home ) . '">';
			echo '<span class="wenpai-mark">' . $mark . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- product SVG.
			echo '<span class="wenpai-name">' . esc_html( $name ) . '</span>';
			echo '</a>';
			if ( array() !== $tabs ) {
				echo '<nav class="wenpai-tabs" aria-label="' . esc_attr( $name ) . '"' . self::dev_audit_attrs( 'shell_tabs' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dev_audit_attrs() escapes attribute values.
				foreach ( $tabs as $tab ) {
					$id    = isset( $tab['id'] ) ? $tab['id'] : '';
					$label = isset( $tab['label'] ) ? $tab['label'] : '';
					$url   = isset( $tab['url'] ) ? $tab['url'] : '';
					$icon  = isset( $tab['icon_html'] ) ? $tab['icon_html'] : '';
					$cls   = 'wenpai-tab';
					$cur   = '';
					if ( $id === $current ) {
						$cls .= ' is-active';
						$cur  = ' aria-current="page"';
					}
					echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '"' . $cur . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute.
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
				$hl   = isset( $args['help_label'] ) ? $args['help_label'] : '帮助';
				$hcl  = 'btn btn-ghost wenpai-head-action';
				$hcur = '';
				if ( 'help' === $current ) {
					$hcl .= ' is-active';
					$hcur = ' aria-current="page"';
				}
				$hicon = isset( $args['help_icon_html'] ) ? $args['help_icon_html'] : '';
				echo '<a class="' . esc_attr( $hcl ) . '" href="' . esc_url( $args['help_url'] ) . '"' . $hcur . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute.
				echo $hicon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- product SVG.
				echo '<span class="wenpai-head-label">' . esc_html( $hl ) . '</span>';
				echo '</a>';
			}
			if ( ! empty( $args['feedback_url'] ) ) {
				$furl          = (string) $args['feedback_url'];
				$is_default_fb = self::is_default_feedback_host( $furl );
				if ( $is_default_fb ) {
					$wl = self::whitelabel_state( $args );
					if ( $wl['active'] ) {
						$furl          = ( '' !== $wl['override_url'] && ! self::is_default_feedback_host( $wl['override_url'] ) )
							? self::sanitize_http_url( $wl['override_url'] )
							: '';
						$is_default_fb = false;
					}
				}
				if ( '' !== $furl ) {
					if ( $is_default_fb && '' !== $slug && class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'outbound_url' ) ) {
						$furl = Wenpai_Admin_UI::outbound_url( $furl, $slug, 'topbar_feedback' );
					}
					self::$topbar_feedback = true;
					$fl                    = isset( $args['feedback_label'] ) ? $args['feedback_label'] : '反馈';
					$ficon                 = isset( $args['feedback_icon_html'] ) ? $args['feedback_icon_html'] : '';
					echo '<a class="btn btn-ghost wenpai-head-action" href="' . esc_url( $furl ) . '" target="_blank" rel="noopener noreferrer">';
					echo $ficon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- product SVG.
					echo '<span class="wenpai-head-label">' . esc_html( $fl ) . '</span>';
					echo self::new_tab_hint( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in new_tab_hint().
					echo '</a>';
				}
			}
			echo '</div>';
			echo '</div></div></div>';
			if ( ! empty( $ctrl_state['active'] ) && 'hybrid' !== $ctrl_state['mode'] && class_exists( 'Wenpai_Admin_UI', false ) ) {
				$bar_cfg                = isset( $args['control_bar'] ) && is_array( $args['control_bar'] ) ? $args['control_bar'] : array();
				$bar_cfg['plugin_slug'] = $slug;
				$bar_cfg['state']       = $ctrl_state;
				echo Wenpai_Admin_UI::agent_control_mode_bar_html( $bar_cfg ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside agent_control_mode_bar_html().
			}
			$mc = isset( $args['main_class'] ) ? ' ' . $args['main_class'] : '';
			echo '<main class="' . esc_attr( 'wenpai-main wenpai-wrap' . $mc ) . '">';
		}

		/**
		 * Close main + footer.
		 *
		 * @param array $args Same as open(); uses version / doc_url / doc_label / links / new_tab_label.
		 */
		public static function close( $args = array() ) {
			$args = is_array( $args ) ? $args : array();
			$slug = isset( $args['slug'] ) && is_scalar( $args['slug'] ) ? sanitize_key( (string) $args['slug'] ) : self::$active_slug;
			if ( '' !== $slug && ! isset( $args['slug'] ) ) {
				$args['slug'] = $slug;
			}
			$wl  = self::whitelabel_state( $args );
			$ver = isset( $args['version'] ) ? $args['version'] : '';
			$doc = isset( $args['doc_url'] ) && is_scalar( $args['doc_url'] ) ? trim( (string) $args['doc_url'] ) : '';
			$dl  = isset( $args['doc_label'] ) && is_scalar( $args['doc_label'] ) ? (string) $args['doc_label'] : '';

			echo '<footer class="foot"' . self::dev_audit_attrs( 'shell_footer' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dev_audit_attrs() escapes attribute values.
			if ( '' !== $ver ) {
				echo '<span>' . esc_html( $ver ) . '</span>';
			}
			$raw_links = isset( $args['links'] ) && is_array( $args['links'] ) ? $args['links'] : array();
			if ( '' !== $doc ) {
				array_unshift(
					$raw_links,
					array(
						'url'   => $doc,
						'label' => $dl,
					)
				);
			}
			if ( isset( $args['feedback'] ) && ! self::$topbar_feedback ) {
				$fb = self::resolve_feedback( $args['feedback'], $args );
				if ( '' !== $fb['url'] ) {
					$raw_links[] = array(
						'url'   => $fb['url'],
						'label' => $fb['label'],
					);
				}
			}
			$seen_urls = array();
			$links     = array();
			foreach ( $raw_links as $link ) {
				if ( ! is_array( $link ) ) {
					continue;
				}
				if ( empty( $link['url'] ) ) {
					if ( isset( $link['text'] ) && is_scalar( $link['text'] ) && '' !== (string) $link['text'] ) {
						$links[] = $link;
					}
					continue;
				}
				$href = trim( (string) $link['url'] );
				$norm = rtrim( $href, '/' );
				if ( isset( $seen_urls[ $norm ] ) ) {
					continue;
				}
				$is_official = self::is_official_ecosystem_url( $href );
				if ( $wl['active'] && $is_official ) {
					continue;
				}
				$seen_urls[ $norm ] = true;
				if ( $is_official && ! $wl['active'] && '' !== $slug && class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'outbound_url' ) ) {
					$href = Wenpai_Admin_UI::outbound_url( $href, $slug, 'footer', array( 'whitelabel' => false ) );
				}
				$link['url'] = $href;
				$links[]     = $link;
			}
			if ( array() !== $links ) {
				echo '<span class="r">';
				foreach ( $links as $link ) {
					if ( empty( $link['url'] ) ) {
						echo '<span>' . esc_html( (string) $link['text'] ) . '</span>';
						continue;
					}
					echo '<a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( isset( $link['label'] ) ? $link['label'] : '' ) . self::new_tab_hint( $args ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in new_tab_hint().
				}
				echo '</span>';
			}
			echo '</footer>';
			echo '</main>';
			echo '</div>';
			self::$row_icon_style  = '';
			self::$active_slug     = '';
			self::$topbar_feedback = false;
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
			echo '<div class="wenpai-page-head"' . self::dev_audit_attrs( 'shell_page_head' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dev_audit_attrs() escapes attribute values.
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

			echo '<div class="wenpai-subhead"' . self::dev_audit_attrs( 'shell_subpage_head' ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dev_audit_attrs() escapes attribute values.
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
		 * Register standardized WordPress Plugins list (`plugins.php`) action links and row meta links.
		 *
		 * Action links prepend 「设置」 (plus optional extra actions such as 「模板库」).
		 * Row meta appends 「插件主页」 / 「文档」 (D-56: drops 「问题反馈」 from plugins.php) while respecting white-label `hide_links`.
		 *
		 * @since 0.15.0
		 *
		 * @param string $plugin_file Absolute path to the main plugin file (`__FILE__`).
		 * @param array  $args {
		 *     Plugin links configuration.
		 *
		 *     @type string $slug           Plugin slug (e.g. `wpmind`, `bisheng`, `wp-china-yes`).
		 *     @type string $settings_url   Canonical settings URL. Falls back to `Wenpai_Admin_Menu::url( $menu_slug )`.
		 *     @type string $menu_slug      Admin menu slug when `$settings_url` is omitted.
		 *     @type string $settings_label Action label. Default `'设置'`.
		 *     @type array  $extra_actions  Optional list of `array( 'label' => string, 'url' => string )` after 「设置」.
		 *     @type string $homepage_url   Optional plugin homepage URL.
		 *     @type string $docs_url       Optional documentation URL.
		 *     @type string $support_url    Optional support / feedback URL.
		 *     @type string $capability     Required capability for settings link. Default `'manage_options'`.
		 * }
		 * @return void
		 */
		public static function register_plugin_links( $plugin_file, array $args = array() ) {
			if ( ! is_string( $plugin_file ) || '' === $plugin_file || ! function_exists( 'add_filter' ) || ! function_exists( 'plugin_basename' ) ) {
				return;
			}
			$basename       = plugin_basename( $plugin_file );
			$slug           = isset( $args['slug'] ) && is_scalar( $args['slug'] ) ? sanitize_key( (string) $args['slug'] ) : sanitize_key( dirname( $basename ) );
			$menu_slug      = isset( $args['menu_slug'] ) && is_scalar( $args['menu_slug'] ) ? sanitize_key( (string) $args['menu_slug'] ) : $slug;
			$settings_label = isset( $args['settings_label'] ) && is_scalar( $args['settings_label'] ) && '' !== trim( (string) $args['settings_label'] )
				? (string) $args['settings_label']
				: '设置';
			$capability     = isset( $args['capability'] ) && is_scalar( $args['capability'] ) && '' !== trim( (string) $args['capability'] )
				? (string) $args['capability']
				: 'manage_options';
			$extra_actions  = isset( $args['extra_actions'] ) && is_array( $args['extra_actions'] ) ? $args['extra_actions'] : array();

			$action_cb = static function ( $links ) use ( $args, $menu_slug, $settings_label, $capability, $extra_actions ) {
				$links      = is_array( $links ) ? $links : array();
				$in_network = function_exists( 'is_network_admin' ) && is_network_admin();
				$req_cap    = $in_network && 'manage_options' === $capability ? 'manage_network_options' : $capability;
				if ( function_exists( 'current_user_can' ) && ! current_user_can( $req_cap ) ) {
					return $links;
				}
				$url = '';
				if ( $in_network && isset( $args['network_settings_url'] ) && is_scalar( $args['network_settings_url'] ) ) {
					$url = trim( (string) $args['network_settings_url'] );
				}
				if ( '' === $url && isset( $args['settings_url'] ) && is_scalar( $args['settings_url'] ) ) {
					$url = trim( (string) $args['settings_url'] );
				}
				if ( '' === $url && '' !== $menu_slug && class_exists( 'Wenpai_Admin_Menu', false ) ) {
					$url = Wenpai_Admin_Menu::url( $menu_slug );
				}
				$prepended = array();
				if ( '' !== $url ) {
					$prepended[] = '<a href="' . esc_url( $url ) . '">' . esc_html( $settings_label ) . '</a>';
				}
				foreach ( $extra_actions as $act ) {
					if ( ! is_array( $act ) || empty( $act['label'] ) || empty( $act['url'] ) ) {
						continue;
					}
					$act_cap = isset( $act['capability'] ) && is_scalar( $act['capability'] ) ? (string) $act['capability'] : '';
					if ( '' !== $act_cap && function_exists( 'current_user_can' ) && ! current_user_can( $act_cap ) ) {
						continue;
					}
					$prepended[] = '<a href="' . esc_url( (string) $act['url'] ) . '">' . esc_html( (string) $act['label'] ) . '</a>';
				}
				return array_merge( $prepended, $links );
			};
			add_filter( 'plugin_action_links_' . $basename, $action_cb );
			if ( ! empty( $args['network'] ) || ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
				add_filter( 'network_admin_plugin_action_links_' . $basename, $action_cb );
			}

			add_filter(
				'plugin_row_meta',
				static function ( $links, $file ) use ( $basename, $slug, $args ) {
					$links = is_array( $links ) ? $links : array();
					if ( $file !== $basename ) {
						return $links;
					}
					$defaults = array(
						'docs_url'     => isset( $args['docs_url'] ) && is_scalar( $args['docs_url'] ) ? trim( (string) $args['docs_url'] ) : '',
						'feedback_url' => isset( $args['support_url'] ) && is_scalar( $args['support_url'] ) ? trim( (string) $args['support_url'] ) : '',
						'homepage_url' => isset( $args['homepage_url'] ) && is_scalar( $args['homepage_url'] ) ? trim( (string) $args['homepage_url'] ) : '',
						'hide_links'   => false,
					);
					$display  = function_exists( 'apply_filters' )
						? apply_filters( 'wenpai_plugin_display', $defaults, $slug ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide display contract.
						: $defaults;
					if ( ! is_array( $display ) ) {
						$display = $defaults;
					}
					$hide_links = ! empty( $display['hide_links'] )
						|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );

					$existing_urls = array();
					foreach ( $links as $idx => $link_html ) {
						if ( is_string( $link_html ) && preg_match( '/href=[\'"]([^\'"]+)[\'"]/i', $link_html, $m ) ) {
							$norm = rtrim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), '/' );
							if ( $hide_links && '' !== $defaults['homepage_url'] && rtrim( $defaults['homepage_url'], '/' ) === $norm ) {
								unset( $links[ $idx ] );
								continue;
							}
							$existing_urls[ $norm ] = true;
						}
					}

					$docs_label = isset( $args['docs_label'] ) && is_scalar( $args['docs_label'] ) && '' !== trim( (string) $args['docs_label'] )
						? trim( (string) $args['docs_label'] )
						: '文档';

					$meta_map = array(
						array(
							'url'   => $hide_links ? '' : ( ! empty( $display['homepage_url'] ) ? (string) $display['homepage_url'] : $defaults['homepage_url'] ),
							'label' => '插件主页',
						),
						array(
							'url'   => ! empty( $display['docs_url'] ) ? (string) $display['docs_url'] : ( $hide_links ? '' : $defaults['docs_url'] ),
							'label' => $docs_label,
						),
					);

					foreach ( $meta_map as $item ) {
						$href = trim( (string) $item['url'] );
						if ( '' === $href || ! preg_match( '#^https?://#i', $href ) ) {
							continue;
						}
						$norm_href = rtrim( $href, '/' );
						if ( isset( $existing_urls[ $norm_href ] ) ) {
							continue;
						}
						$existing_urls[ $norm_href ] = true;
						if ( ! $hide_links && self::is_official_ecosystem_url( $href ) && class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'outbound_url' ) ) {
							$href = Wenpai_Admin_UI::outbound_url( $href, $slug, 'plugins_list', array( 'whitelabel' => false ) );
						}
						$links[] = '<a href="' . esc_url( $href ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $item['label'] ) . '</a>';
					}
					return array_values( $links );
				},
				10,
				2
			);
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

		/**
		 * Dev-only source attributes when WENPAI_DEV_AUDIT is enabled (zero output otherwise).
		 *
		 * @param string $component Logical shell surface name.
		 * @return string
		 */
		private static function dev_audit_attrs( $component ) {
			if ( ! defined( 'WENPAI_DEV_AUDIT' ) || ! WENPAI_DEV_AUDIT ) {
				return '';
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				$ui_file = __DIR__ . '/class-wenpai-admin-ui.php';
				if ( is_readable( $ui_file ) ) {
					require_once $ui_file;
				}
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) ) {
				return '';
			}
			return Wenpai_Admin_UI::dev_audit_attrs( $component );
		}
	}
}
