<?php
/**
 * Suite submenu grouping, sidebar pruning, and legacy URL rescue helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin;

use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles companion suite submenu grouping, sidebar collapse, and canonical page redirects.
 */
final class SuiteMenuHelper {

	/**
	 * Legacy companion plugin slugs eligible for opt-in submenu grouping under 文派叶子.
	 *
	 * @var list<string>
	 */
	private const SUITE_SLUGS = array(
		'wpslug',
		'wpsss',
		'wpavatar',
		'wpavatar-settings',
		'wpcomments',
		'wpcomments-settings',
		'wp-chinese-converter',
		'wpicp',
		'wpicp_license_settings',
		'wpstatic',
		'wpfonts',
		'wpphoto',
		'wpmind',
		'wpbridge',
		'bisheng',
		'wpbee',
		'wpcaptcha',
		'wpdate',
		'wpmaps',
		'wpdocs',
		'feimail-smtp',
		'cyberforums-connect',
		'wenpai-ambient',
	);

	/**
	 * Sidebar display labels for WenPai suite plugins in brand vs functional naming modes.
	 *
	 * @var array<string, array{brand: string, functional: string}>
	 */
	private const NAMING_MAP = array(
		'wpcy'                 => array(
			'brand'      => '叶子',
			'functional' => '加速',
		),
		'wp-china-yes'         => array(
			'brand'      => '叶子',
			'functional' => '加速',
		),
		'wpslug'               => array(
			'brand'      => '素格',
			'functional' => '别名',
		),
		'wpmind'               => array(
			'brand'      => '心思',
			'functional' => '智能',
		),
		'bisheng'              => array(
			'brand'      => '笔笙',
			'functional' => '建站',
		),
		'wpbee'                => array(
			'brand'      => '小蜜蜂',
			'functional' => '运维',
		),
		'wpbridge'             => array(
			'brand'      => '云桥',
			'functional' => '更新',
		),
		'wpsss'                => array(
			'brand'      => '智储',
			'functional' => '存储',
		),
		'wp-chinese-converter' => array(
			'brand'      => '译词',
			'functional' => '简繁',
		),
		'wpfonts'              => array(
			'brand'      => '字库',
			'functional' => '字库',
		),
		'wpphoto'              => array(
			'brand'      => '墨图',
			'functional' => '图库',
		),
		'wpicp'                => array(
			'brand'      => '备案',
			'functional' => '备案',
		),
		'wpavatar'             => array(
			'brand'      => '头像',
			'functional' => '头像',
		),
		'wpavatar-settings'    => array(
			'brand'      => '头像',
			'functional' => '头像',
		),
		'wpcomments'           => array(
			'brand'      => '品注',
			'functional' => '评论',
		),
		'wpcomments-settings'  => array(
			'brand'      => '品注',
			'functional' => '评论',
		),
		'wpdocs'               => array(
			'brand'      => '文档',
			'functional' => '文档',
		),
		'wpcaptcha'            => array(
			'brand'      => '验证',
			'functional' => '验证',
		),
		'wpdate'               => array(
			'brand'      => '日历',
			'functional' => '日历',
		),
		'wpmaps'               => array(
			'brand'      => '地图',
			'functional' => '地图',
		),
		'feimail-smtp'         => array(
			'brand'      => '菲邮',
			'functional' => '邮件',
		),
		'cyberforums-connect'  => array(
			'brand'      => '社区',
			'functional' => '社区',
		),
		'wenpai-ambient'       => array(
			'brand'      => '氛围',
			'functional' => '氛围',
		),
	);

	/**
	 * Resolve effective menu naming mode (`brand` or `functional`) from settings.
	 *
	 * @since 4.1.0
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return string
	 */
	public static function resolve_naming_mode( array $settings ): string {
		$raw = isset( $settings['admin'] ) && is_array( $settings['admin'] ) && isset( $settings['admin']['menu_naming_mode'] )
			? (string) $settings['admin']['menu_naming_mode']
			: 'brand';
		return 'functional' === $raw ? 'functional' : 'brand';
	}

	/**
	 * Resolve a WenPai plugin sidebar label for the requested naming mode.
	 *
	 * Accepts bare slugs (`wpslug`) or full submenu targets (`options-general.php?page=wpslug`).
	 * Returns empty string when the slug is not a managed WenPai plugin.
	 *
	 * @since 4.1.0
	 *
	 * @param string $slug Menu slug or submenu URL target.
	 * @param string $mode Naming mode (`brand` or `functional`).
	 * @return string
	 */
	public static function menu_label_for_slug( string $slug, string $mode = 'brand' ): string {
		$clean = trim( $slug );
		if ( false !== strpos( $clean, 'page=' ) ) {
			$parts = explode( 'page=', $clean, 2 );
			$clean = explode( '&', $parts[1], 2 )[0];
		}
		$clean = sanitize_key( $clean );
		if ( ! isset( self::NAMING_MAP[ $clean ] ) ) {
			return '';
		}
		return 'functional' === $mode
			? self::NAMING_MAP[ $clean ]['functional']
			: self::NAMING_MAP[ $clean ]['brand'];
	}

	/**
	 * Return all companion menu slugs eligible for opt-in submenu grouping under 文派叶子,
	 * merging the shared kit SSOT (`ecosystem-catalog.php`) with legacy page slug aliases.
	 *
	 * @since 4.1.0
	 *
	 * @return list<string>
	 */
	public static function suite_slugs(): array {
		$slugs = self::SUITE_SLUGS;
		if ( class_exists( '\Wenpai_Admin_UI', false ) ) {
			$catalog = \Wenpai_Admin_UI::affiliated_plugins_catalog();
			foreach ( $catalog as $slug => $entry ) {
				if ( 'wp-china-yes' === $slug ) {
					continue;
				}
				$slugs[] = $slug;
				if ( ! empty( $entry['menu_slug'] ) && is_string( $entry['menu_slug'] ) ) {
					$slugs[] = sanitize_key( $entry['menu_slug'] );
				}
			}
		}
		return array_values( array_unique( array_filter( $slugs ) ) );
	}

	/**
	 * Strip leading "文派" brand prefix from grouped submenu labels so children under "文派" stay concise.
	 *
	 * @param string $label Raw submenu label (e.g. 文派叶子, 文派小蜜蜂, 心思).
	 */
	public static function strip_wenpai_prefix( string $label ): string {
		$trimmed = trim( $label );
		if ( 0 !== strpos( $trimmed, '文派' ) ) {
			return $label;
		}
		$rest = substr( $trimmed, strlen( '文派' ) );
		return '' !== trim( $rest ) ? ltrim( $rest ) : $label;
	}

	/**
	 * Flagship top-level hubs that keep their own top-level sidebar menu even when grouping is on.
	 *
	 * @var list<string>
	 */
	private const STANDALONE_HUBS = array(
		'bisheng',
		'wpmind',
	);

	/**
	 * Visual & design plugins grouped under Bisheng when Bisheng is active (fallback: wpcy).
	 *
	 * @var list<string>
	 */
	private const BISHENG_CHILDREN = array(
		'wpfonts',
		'wpphoto',
	);

	/**
	 * AI & MCP companion plugins grouped under WPMind when WPMind is active (fallback: wpcy).
	 *
	 * @var list<string>
	 */
	private const WPMIND_CHILDREN = array(
		'wpbee',
	);

	/**
	 * Options-general.php submenu slugs copied into a WenPai hub, queued for safe pruning on admin_head.
	 *
	 * @var array<string, string> Map of slug => target hub slug.
	 */
	private static array $moved_from_options = array();

	/**
	 * Top-level menu slugs copied into a WenPai hub, queued for safe pruning on admin_head.
	 *
	 * @var array<string, string> Map of slug => target hub slug.
	 */
	private static array $moved_from_top = array();

	/**
	 * Grouped child slug => array{parent: string, target: string} for sidebar highlight.
	 *
	 * @var array<string, array{parent: string, target: string}>
	 */
	private static array $grouped_routes = array();

	/**
	 * Saved original `$GLOBALS['pagenow']` when temporarily overridden during `menu-header.php`.
	 *
	 * @var string
	 */
	private static string $saved_pagenow = '';

	/**
	 * Reset in-memory menu routing state (for unit tests).
	 */
	public static function reset_menu_state(): void {
		self::$moved_from_options = array();
		self::$moved_from_top     = array();
		self::$grouped_routes     = array();
		self::$saved_pagenow      = '';
	}

	/**
	 * Check whether a top-level admin menu slug is currently registered in `$GLOBALS['menu']`.
	 *
	 * @param string $hub_slug Top-level menu slug (`bisheng`, `wpmind`, `wpcy`).
	 */
	private static function has_top_menu( string $hub_slug ): bool {
		if ( ! isset( $GLOBALS['menu'] ) || ! is_array( $GLOBALS['menu'] ) ) {
			return false;
		}
		foreach ( $GLOBALS['menu'] as $item ) {
			if ( is_array( $item ) && isset( $item[2] ) && $hub_slug === (string) $item[2] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Resolve which of the three WenPai hubs (`wpcy`, `bisheng`, `wpmind`) owns a given plugin slug.
	 *
	 * Returns `''` for flagship standalone hubs (`bisheng`, `wpmind`, `wpcy`) so they are never
	 * swallowed into another menu. Falls back to `wpcy` when `bisheng` or `wpmind` is not installed.
	 *
	 * @since 4.1.0
	 *
	 * @param string $slug Plugin menu slug.
	 * @return string Hub slug (`wpcy`, `bisheng`, `wpmind`) or `''` if standalone.
	 */
	public static function target_hub_for_slug( string $slug ): string {
		$clean = sanitize_key( $slug );
		if ( '' === $clean || AdminModule::SLUG === $clean || 0 === strpos( $clean, AdminModule::SLUG . '-' ) ) {
			return '';
		}
		if ( in_array( $clean, self::STANDALONE_HUBS, true ) ) {
			return '';
		}
		if ( in_array( $clean, self::BISHENG_CHILDREN, true ) ) {
			return self::has_top_menu( 'bisheng' ) ? 'bisheng' : AdminModule::SLUG;
		}
		if ( in_array( $clean, self::WPMIND_CHILDREN, true ) ) {
			return self::has_top_menu( 'wpmind' ) ? 'wpmind' : AdminModule::SLUG;
		}
		return AdminModule::SLUG;
	}

	/**
	 * Resolve active sidebar `parent_file` when viewing a grouped companion page.
	 *
	 * Temporarily neutralizes `$GLOBALS['self']` and `$GLOBALS['pagenow']` during `menu-header.php`
	 * so WordPress `get_admin_page_parent()` does not reset `$parent_file` back to `options-general.php`.
	 * `restore_pagenow()` restores `$GLOBALS['pagenow']` on `in_admin_header` before page content renders.
	 *
	 * @since 4.1.0
	 *
	 * @param string $page        Current `?page=` slug.
	 * @param mixed  $parent_file Default WordPress parent_file.
	 * @return mixed
	 */
	public static function filter_parent_file( string $page, $parent_file ) {
		if ( '' !== $page && isset( self::$grouped_routes[ $page ] ) ) {
			$adm_file = sprintf( '%s.php', 'admin' );
			if ( isset( $GLOBALS['self'] ) && 'options-general.php' === $GLOBALS['self'] ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- prevents menu-header.php from double-opening Settings when page is grouped under WenPai hub.
				$GLOBALS['self'] = $adm_file;
			}
			if ( isset( $GLOBALS['pagenow'] ) && 'options-general.php' === $GLOBALS['pagenow'] ) {
				self::$saved_pagenow = (string) $GLOBALS['pagenow'];
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- prevents get_admin_page_parent() from resetting parent_file during sidebar render; restored on in_admin_header.
				$GLOBALS['pagenow'] = $adm_file;
			}
			return self::$grouped_routes[ $page ]['parent'];
		}
		return $parent_file;
	}

	/**
	 * Restore `$GLOBALS['pagenow']` immediately after `menu-header.php` finishes rendering the sidebar.
	 *
	 * @since 4.1.0
	 */
	public static function restore_pagenow(): void {
		if ( '' !== self::$saved_pagenow ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restores pagenow saved during sidebar highlight.
			$GLOBALS['pagenow']  = self::$saved_pagenow;
			self::$saved_pagenow = '';
		}
	}

	/**
	 * Resolve active sidebar `submenu_file` when viewing a grouped companion page.
	 *
	 * @since 4.1.0
	 *
	 * @param string $page         Current `?page=` slug.
	 * @param mixed  $submenu_file Default WordPress submenu_file.
	 * @return mixed
	 */
	public static function filter_submenu_file( string $page, $submenu_file ) {
		if ( '' !== $page && isset( self::$grouped_routes[ $page ] ) ) {
			return self::$grouped_routes[ $page ]['target'];
		}
		return $submenu_file;
	}

	/**
	 * Ensure `$GLOBALS['submenu'][$hub]` exists and starts with the hub's own primary entry
	 * before appending child plugin shortcuts under a standalone hub (`bisheng` / `wpmind`).
	 *
	 * @param string $hub Top-level hub slug.
	 */
	private static function ensure_hub_submenu( string $hub ): void {
		if ( ! isset( $GLOBALS['menu'] ) || ! is_array( $GLOBALS['menu'] ) ) {
			return;
		}
		$hub_top = null;
		foreach ( $GLOBALS['menu'] as $top_item ) {
			if ( is_array( $top_item ) && isset( $top_item[0], $top_item[1], $top_item[2] ) && $hub === (string) $top_item[2] ) {
				$page_title = isset( $top_item[3] ) && is_string( $top_item[3] ) && '' !== $top_item[3]
					? $top_item[3]
					: (string) $top_item[0];
				$hub_top    = array( (string) $top_item[0], (string) $top_item[1], $hub, $page_title );
				break;
			}
		}
		if ( null === $hub_top ) {
			return;
		}
		if ( ! isset( $GLOBALS['submenu'][ $hub ] ) || ! is_array( $GLOBALS['submenu'][ $hub ] ) || array() === $GLOBALS['submenu'][ $hub ] ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- initializes hub submenu with its own entry before appending grouped children.
			$GLOBALS['submenu'][ $hub ] = array( $hub_top );
			return;
		}
		foreach ( $GLOBALS['submenu'][ $hub ] as $entry ) {
			if ( is_array( $entry ) && isset( $entry[2] ) && $hub === (string) $entry[2] ) {
				return;
			}
		}
		// Prepend hub's own entry when a child (e.g. wpbee) registered before the hub (e.g. wpmind).
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- ensures hub's own entry sits first in its submenu.
		array_unshift( $GLOBALS['submenu'][ $hub ], $hub_top );
	}

	/**
	 * Return target hub slug (`wpcy`, `bisheng`, or `wpmind`) for WenPai companion plugins
	 * when suite menu grouping is enabled; standalone hubs (`bisheng`, `wpmind`) keep top-level.
	 *
	 * @param Repository $repository  Settings access.
	 * @param bool       $in_network  Whether inside network admin.
	 * @param mixed      $parent_slug Default parent slug ('').
	 * @param mixed      $slug        Companion plugin menu slug.
	 */
	public static function filter_suite_parent_slug( Repository $repository, bool $in_network, $parent_slug, $slug = '' ): string {
		if ( $in_network ) {
			return is_string( $parent_slug ) ? $parent_slug : '';
		}
		$clean = is_string( $slug ) ? sanitize_key( $slug ) : '';
		if ( '' === $clean || AdminModule::SLUG === $clean || 0 === strpos( $clean, AdminModule::SLUG . '-' ) ) {
			return is_string( $parent_slug ) ? $parent_slug : '';
		}
		$settings = $repository->all();
		if ( empty( $settings['admin']['group_suite_menus'] ) || AgencyMode::should_hide_menu( $settings ) ) {
			return is_string( $parent_slug ) ? $parent_slug : '';
		}
		if ( in_array( $clean, self::STANDALONE_HUBS, true ) ) {
			return is_string( $parent_slug ) ? $parent_slug : '';
		}
		// Defer Bisheng/WPMind children to admin_menu:999 if their target hub has not registered
		// yet (e.g. wpbee loads alphabetically before wpmind), so WordPress hooknames never 404.
		if ( in_array( $clean, self::BISHENG_CHILDREN, true ) && ! self::has_top_menu( 'bisheng' ) && ConflictDetector::is_companion_active( 'bisheng' ) ) {
			return is_string( $parent_slug ) ? $parent_slug : '';
		}
		if ( in_array( $clean, self::WPMIND_CHILDREN, true ) && ! self::has_top_menu( 'wpmind' ) && ConflictDetector::is_companion_active( 'wpmind' ) ) {
			return is_string( $parent_slug ) ? $parent_slug : '';
		}
		$hub = self::target_hub_for_slug( $clean );
		return '' !== $hub ? $hub : ( is_string( $parent_slug ) ? $parent_slug : '' );
	}

	/**
	 * Route legacy/top-level companion plugins into the three WenPai hubs (`wpcy`, `bisheng`, `wpmind`),
	 * recording original positions so `collapse_internal_submenus()` prunes leftovers safely on `admin_head`.
	 *
	 * @param Repository $repository Settings access.
	 * @param bool       $in_network Whether inside network admin.
	 */
	public static function append_legacy_suite_submenus( Repository $repository, bool $in_network ): void {
		if ( $in_network ) {
			return;
		}
		$settings = $repository->all();
		if ( empty( $settings['admin']['group_suite_menus'] ) || AgencyMode::should_hide_menu( $settings ) ) {
			return;
		}
		if ( ! isset( $GLOBALS['submenu'][ AdminModule::SLUG ] ) || ! is_array( $GLOBALS['submenu'][ AdminModule::SLUG ] ) ) {
			return;
		}

		$existing_by_hub = array();
		$get_existing    = static function ( string $hub ) use ( &$existing_by_hub ): array {
			if ( ! isset( $existing_by_hub[ $hub ] ) ) {
				$map = array();
				if ( isset( $GLOBALS['submenu'][ $hub ] ) && is_array( $GLOBALS['submenu'][ $hub ] ) ) {
					foreach ( $GLOBALS['submenu'][ $hub ] as $entry ) {
						if ( is_array( $entry ) && isset( $entry[2] ) ) {
							$map[ (string) $entry[2] ] = true;
						}
					}
				}
				$existing_by_hub[ $hub ] = $map;
			}
			return $existing_by_hub[ $hub ];
		};

		$suite_slugs = self::suite_slugs();
		if ( isset( $GLOBALS['submenu']['options-general.php'] ) && is_array( $GLOBALS['submenu']['options-general.php'] ) ) {
			foreach ( $GLOBALS['submenu']['options-general.php'] as $item ) {
				if ( ! is_array( $item ) || ! isset( $item[0], $item[1], $item[2] ) ) {
					continue;
				}
				$item_slug = (string) $item[2];
				if ( ! in_array( $item_slug, $suite_slugs, true ) ) {
					continue;
				}
				$hub = self::target_hub_for_slug( $item_slug );
				if ( '' === $hub ) {
					continue;
				}
				self::ensure_hub_submenu( $hub );
				$existing = $get_existing( $hub );
				$target   = 'options-general.php?page=' . $item_slug;
				if ( ! isset( $existing[ $item_slug ] ) && ! isset( $existing[ $target ] ) ) {
					$page_title = isset( $item[3] ) && is_string( $item[3] ) && '' !== $item[3]
						? $item[3]
						: (string) $item[0];
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- appending opt-in suite shortcut to target hub submenu.
					$GLOBALS['submenu'][ $hub ][]       = array( (string) $item[0], (string) $item[1], $target, $page_title );
					$existing_by_hub[ $hub ][ $target ] = true;
				}
				self::$moved_from_options[ $item_slug ] = $hub;
				self::$grouped_routes[ $item_slug ]     = array(
					'parent' => $hub,
					'target' => $target,
				);
			}
		}

		if ( isset( $GLOBALS['menu'] ) && is_array( $GLOBALS['menu'] ) ) {
			$adm_script = 'admin';
			$adm_entry  = $adm_script . '.php?page=';
			foreach ( $GLOBALS['menu'] as $top_item ) {
				if ( ! is_array( $top_item ) || ! isset( $top_item[0], $top_item[1], $top_item[2] ) ) {
					continue;
				}
				$top_slug = (string) $top_item[2];
				if ( ! in_array( $top_slug, $suite_slugs, true ) ) {
					continue;
				}
				$hub = self::target_hub_for_slug( $top_slug );
				if ( '' === $hub || $hub === $top_slug ) {
					continue;
				}
				self::ensure_hub_submenu( $hub );
				$existing = $get_existing( $hub );
				$target   = $adm_entry . $top_slug;
				if ( ! isset( $existing[ $top_slug ] ) && ! isset( $existing[ $target ] ) ) {
					$page_title = isset( $top_item[3] ) && is_string( $top_item[3] ) && '' !== $top_item[3]
						? $top_item[3]
						: (string) $top_item[0];
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- appending opt-in suite shortcut to target hub submenu.
					$GLOBALS['submenu'][ $hub ][]       = array( (string) $top_item[0], (string) $top_item[1], $target, $page_title );
					$existing_by_hub[ $hub ][ $target ] = true;
				}
				self::$moved_from_top[ $top_slug ] = $hub;
				self::$grouped_routes[ $top_slug ] = array(
					'parent' => $hub,
					'target' => $target,
				);
			}
		}

		// Ensure standalone hubs that already received children via filter_suite_parent_slug
		// (e.g. wpbee registering before wpmind alphabetically) start with their own primary entry.
		foreach ( self::STANDALONE_HUBS as $hub_slug ) {
			if ( isset( $GLOBALS['submenu'][ $hub_slug ] ) && is_array( $GLOBALS['submenu'][ $hub_slug ] ) && array() !== $GLOBALS['submenu'][ $hub_slug ] ) {
				self::ensure_hub_submenu( $hub_slug );
			}
		}
	}

	/**
	 * Hide WPCY's own horizontal-tab pages from the WP left sidebar after access checks pass,
	 * prune leftover duplicate entries for grouped companions without causing 403s, and apply
	 * brand vs functional sidebar naming across all three WenPai hubs.
	 *
	 * @param array<string, mixed> $settings Optional settings snapshot for naming mode resolution.
	 */
	public static function collapse_internal_submenus( array $settings = array() ): void {
		$internal_tabs = array( 'wpcy-connect', 'wpcy-features', 'wpcy-services', 'wpcy-licenses', 'wpcy-diagnose', 'wpcy-onboarding' );
		if ( function_exists( 'remove_submenu_page' ) ) {
			foreach ( array( 'wpcy-connect', 'wpcy-features', 'wpcy-services', 'wpcy-licenses', 'wpcy-diagnose' ) as $tab_slug ) {
				remove_submenu_page( AdminModule::SLUG, $tab_slug );
			}
		}
		if ( isset( $GLOBALS['submenu'][ AdminModule::SLUG ] ) && is_array( $GLOBALS['submenu'][ AdminModule::SLUG ] ) ) {
			foreach ( $GLOBALS['submenu'][ AdminModule::SLUG ] as $idx => $entry ) {
				if ( is_array( $entry ) && isset( $entry[2] ) && in_array( (string) $entry[2], $internal_tabs, true ) ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- pruning own horizontal-tab slugs from sidebar submenu.
					unset( $GLOBALS['submenu'][ AdminModule::SLUG ][ $idx ] );
				}
			}
			if ( 1 === count( $GLOBALS['submenu'][ AdminModule::SLUG ] ) ) {
				$only = reset( $GLOBALS['submenu'][ AdminModule::SLUG ] );
				if ( is_array( $only ) && isset( $only[2] ) && AdminModule::SLUG === (string) $only[2] ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- mirrors wp-admin/includes/menu.php single-item submenu collapse so no empty dropdown renders.
					unset( $GLOBALS['submenu'][ AdminModule::SLUG ] );
				}
			}
		}

		// Safely prune leftover original sidebar items after WordPress access checks have already passed.
		if ( array() !== self::$moved_from_options && isset( $GLOBALS['submenu']['options-general.php'] ) && is_array( $GLOBALS['submenu']['options-general.php'] ) ) {
			foreach ( $GLOBALS['submenu']['options-general.php'] as $idx => $entry ) {
				if ( is_array( $entry ) && isset( $entry[2] ) && isset( self::$moved_from_options[ (string) $entry[2] ] ) ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- removes visual duplicate under Settings after auth check passed.
					unset( $GLOBALS['submenu']['options-general.php'][ $idx ] );
				}
			}
		}
		if ( array() !== self::$moved_from_top && isset( $GLOBALS['menu'] ) && is_array( $GLOBALS['menu'] ) ) {
			foreach ( $GLOBALS['menu'] as $idx => $entry ) {
				if ( is_array( $entry ) && isset( $entry[2] ) && isset( self::$moved_from_top[ (string) $entry[2] ] ) ) {
					$old_slug = (string) $entry[2];
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- removes visual duplicate top-level menu after auth check passed.
					unset( $GLOBALS['menu'][ $idx ] );
					if ( isset( $GLOBALS['submenu'][ $old_slug ] ) ) {
						// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- removes orphaned submenu of moved top-level plugin.
						unset( $GLOBALS['submenu'][ $old_slug ] );
					}
				}
			}
		}

		$wl             = WhiteLabel::resolve( $settings );
		$effective_mode = $wl['enabled'] ? 'functional' : self::resolve_naming_mode( $settings );
		$grouped        = ! empty( $settings['admin']['group_suite_menus'] );

		foreach ( array( AdminModule::SLUG, 'bisheng', 'wpmind' ) as $hub_slug ) {
			if ( ! isset( $GLOBALS['submenu'][ $hub_slug ] ) || ! is_array( $GLOBALS['submenu'][ $hub_slug ] ) ) {
				continue;
			}
			foreach ( $GLOBALS['submenu'][ $hub_slug ] as $idx => $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry[0], $entry[2] ) || ! is_string( $entry[0] ) ) {
					continue;
				}
				$mapped = self::menu_label_for_slug( (string) $entry[2], $effective_mode );
				if ( '' !== $mapped ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- applies suite brand/functional naming mode under WenPai hubs.
					$GLOBALS['submenu'][ $hub_slug ][ $idx ][0] = $mapped;
					continue;
				}
				$short = self::strip_wenpai_prefix( $entry[0] );
				if ( $short !== $entry[0] ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- strips redundant brand prefix under grouped parent menu.
					$GLOBALS['submenu'][ $hub_slug ][ $idx ][0] = $short;
				}
			}
		}

		if ( isset( $GLOBALS['submenu']['options-general.php'] ) && is_array( $GLOBALS['submenu']['options-general.php'] ) ) {
			foreach ( $GLOBALS['submenu']['options-general.php'] as $idx => $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry[2] ) ) {
					continue;
				}
				$mapped = self::menu_label_for_slug( (string) $entry[2], $effective_mode );
				if ( '' !== $mapped ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- applies suite brand/functional naming mode to Settings submenus.
					$GLOBALS['submenu']['options-general.php'][ $idx ][0] = $mapped;
				}
			}
		}

		if ( isset( $GLOBALS['menu'] ) && is_array( $GLOBALS['menu'] ) ) {
			foreach ( $GLOBALS['menu'] as $idx => $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry[2] ) ) {
					continue;
				}
				$top_slug = (string) $entry[2];
				if ( AdminModule::SLUG === $top_slug && ( $grouped || $wl['enabled'] ) ) {
					if ( $wl['enabled'] ) {
						// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- preserves configured white-label hub menu label.
						$GLOBALS['menu'][ $idx ][0] = WhiteLabel::menu_name( $settings );
					}
					continue;
				}
				$mapped = self::menu_label_for_slug( $top_slug, $effective_mode );
				if ( '' !== $mapped ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- applies suite brand/functional naming mode to top-level WenPai menus.
					$GLOBALS['menu'][ $idx ][0] = $mapped;
				}
			}
		}
	}

	/**
	 * Redirect top-level pages opened under options-general.php or companion alias slugs.
	 *
	 * @param string $slug          Current ?page= slug.
	 * @param bool   $is_app_screen Whether current page is one of AdminModule::APP_PAGES.
	 * @param bool   $in_network    Whether inside network admin.
	 */
	public static function maybe_redirect_wrong_parent( string $slug, bool $is_app_screen, bool $in_network ): void {
		$script = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		if ( '' === $script && isset( $_SERVER['SCRIPT_NAME'] ) ) {
			$script = basename( sanitize_text_field( wp_unslash( (string) $_SERVER['SCRIPT_NAME'] ) ) );
		}
		if ( 'options-general.php' === $script && ( 'wp-china-yes' === $slug || $is_app_screen ) ) {
			self::redirect_legacy_options_url( $slug, $is_app_screen, $in_network );
			return;
		}
		self::rescue_companion_page_url( $slug, $is_app_screen, $in_network, $script );
	}

	/**
	 * Redirect legacy 3.x ?page=wp-china-yes, options-general.php?page=wpcy* links, or companion alias URLs.
	 *
	 * @param string $slug          Current ?page= slug.
	 * @param bool   $is_app_screen Whether current page is one of AdminModule::APP_PAGES.
	 * @param bool   $in_network    Whether inside network admin.
	 */
	public static function redirect_legacy_options_url( string $slug, bool $is_app_screen, bool $in_network ): void {
		if ( $in_network || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( 'wp-china-yes' === $slug ) {
			$slug = AdminModule::SLUG;
		} elseif ( ! $is_app_screen || '' === $slug ) {
			self::rescue_companion_page_url( $slug, $is_app_screen, $in_network, '' );
			return;
		}
		$extra = self::preserved_query_args();
		wp_safe_redirect( AdminModule::app_url( $slug, $extra ) );
		exit;
	}

	/**
	 * Redirect a companion plugin settings request when opened with an alias slug or wrong parent script.
	 *
	 * @param string $slug           Current ?page= slug.
	 * @param bool   $is_app_screen  Whether current page is one of AdminModule::APP_PAGES.
	 * @param bool   $in_network     Whether inside network admin.
	 * @param string $current_script Current `pagenow` basename, or `''` on access denied.
	 */
	private static function rescue_companion_page_url( string $slug, bool $is_app_screen, bool $in_network, string $current_script ): void {
		if ( $in_network || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( '' === $slug || $is_app_screen ) {
			return;
		}
		$live_url = ConflictDetector::resolve_live_url_for_page_slug( $slug );
		if ( '' === $live_url ) {
			return;
		}
		if ( '' !== $current_script ) {
			$parts       = function_exists( 'wp_parse_url' ) ? wp_parse_url( $live_url ) : parse_url( $live_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback for standalone unit tests.
			$target_file = is_array( $parts ) && isset( $parts['path'] ) ? basename( (string) $parts['path'] ) : '';
			$query_vars  = array();
			if ( is_array( $parts ) && isset( $parts['query'] ) ) {
				parse_str( (string) $parts['query'], $query_vars );
			}
			$target_page = isset( $query_vars['page'] ) && is_string( $query_vars['page'] ) ? $query_vars['page'] : '';
			if ( $target_file === $current_script && $target_page === $slug ) {
				return;
			}
		}
		$extra = self::preserved_query_args();
		if ( array() !== $extra && function_exists( 'add_query_arg' ) ) {
			$live_url = (string) add_query_arg( $extra, $live_url );
		}
		wp_safe_redirect( $live_url );
		exit;
	}

	/**
	 * Collect safe scalar query parameters (excluding `page`) to preserve across canonical 302 redirects.
	 *
	 * @return array<string, string>
	 */
	private static function preserved_query_args(): array {
		$extra = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- preserving safe read-only navigation query args across 302.
		foreach ( $_GET as $key => $val ) {
			$clean_key = sanitize_key( (string) $key );
			if ( '' === $clean_key || 'page' === $clean_key || ! is_scalar( $val ) ) {
				continue;
			}
			$extra[ $clean_key ] = sanitize_text_field( wp_unslash( (string) $val ) );
		}
		return $extra;
	}
}
