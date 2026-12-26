<?php
/**
 * Admin React app: four menu pages and build/ enqueue.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin;

use WenPai\ChinaYes\Admin\Announcements\AnnouncementsModule;
use WenPai\ChinaYes\Admin\Views\BrandIcons;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Diagnostics\RouteGroups;
use WenPai\ChinaYes\Migration\LegacyReader;
use WenPai\ChinaYes\Migration\Runner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers 文派叶子 menu pages and loads the compiled admin app.
 *
 * Recovery (?page=wpcy-recovery) stays on RecoveryPage, not this module.
 */
final class AdminModule implements Module {
	use AdminModuleWidgetsTrait;


	/**
	 * Overview / parent menu slug.
	 *
	 * @since 4.0.0
	 */
	public const SLUG = 'wpcy';

	/**
	 * Script and style handle.
	 *
	 * @since 4.0.0
	 */
	public const HANDLE = 'wpcy-admin';

	/**
	 * Per-site option (get_option / update_option, not a network option) set
	 * once the first-run redirect to the wizard has happened on this site.
	 *
	 * @since 4.0.0
	 */
	public const ONBOARDING_REDIRECTED = 'wpcy_onboarding_redirected';

	/**
	 * Network-admin settings slug (same React page, network context).
	 *
	 * @since 4.0.0
	 */
	public const NETWORK_SLUG = 'wpcy-connect';

	/**
	 * Pages served by the React app (not the PHP recovery page).
	 *
	 * @since 4.0.0
	 * @var list<string>
	 */
	public const APP_PAGES = array(
		'wpcy',
		'wpcy-connect',
		'wpcy-features',
		'wpcy-services',
		'wpcy-licenses',
		'wpcy-diagnose',
		'wpcy-onboarding',
	);

	/**
	 * Settings snapshot for the bootstrap payload.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Constructor. Does not register hooks.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository $repository Settings access.
	 */
	public function __construct( Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'admin';
	}

	/**
	 * Admin screens only.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return array( Environment::ADMIN );
	}

	/**
	 * No module graph edges.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * Hook admin_menu, network_admin_menu, admin_init (first-run redirect and
	 * wizard guard), admin_head (hide the wizard submenu), admin_enqueue_scripts
	 * and init. Constructor does not register hooks.
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_pages' ), 5 );
		add_action( 'admin_menu', array( $this, 'append_legacy_suite_submenus' ), 999 );
		add_action( 'network_admin_menu', array( $this, 'add_network_pages' ) );
		add_action( 'wp_admin_page_not_found', array( $this, 'redirect_legacy_options_url' ), 1 );
		add_action( 'admin_page_access_denied', array( $this, 'redirect_legacy_options_url' ) );
		add_action( 'admin_init', array( $this, 'handle_agency_access' ), 0 );
		add_action( 'admin_init', array( $this, 'handle_safe_mode_reset' ), 0 );
		add_action( 'admin_init', array( $this, 'maybe_redirect_wrong_parent' ), 1 );
		add_action( 'admin_init', array( $this, 'maybe_redirect_onboarding' ) );
		add_action( 'admin_head', array( $this, 'hide_onboarding_submenu' ) );
		add_action( 'admin_head', array( $this, 'collapse_internal_submenus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'register_dashboard_news_widget' ), 20 );
		add_action( 'init', array( $this, 'register_user_meta' ) );
		add_action( 'init', array( BrandIcons::class, 'register_wp_menu_icon_hook' ), 20 );
		add_filter( 'parent_file', array( $this, 'highlight_parent_menu_for_grouped' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_parent_submenu_for_tabs' ) );
		add_action( 'in_admin_header', array( SuiteMenuHelper::class, 'restore_pagenow' ), 1 );
		add_filter( 'wenpai_admin_ui_suite_parent_slug', array( $this, 'filter_suite_parent_slug' ), 10, 2 );
		add_filter( 'wenpai_admin_menu_naming_mode', array( $this, 'filter_menu_naming_mode' ) );
		add_filter( 'wenpai_site_region_profile', array( $this, 'filter_site_region_profile' ) );
		add_filter( 'admin_footer_text', array( $this, 'filter_admin_footer_text' ), 20 );
		add_action( 'admin_init', array( $this, 'register_plugin_list_links' ), 5 );
		WhiteLabel::register( $this->repository );
	}

	/**
	 * Expose active sidebar naming mode (`brand` or `functional`) to companion plugins.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $mode Default naming mode passed through filter.
	 * @return string
	 */
	public function filter_menu_naming_mode( $mode = 'brand' ): string {
		unset( $mode );
		return SuiteMenuHelper::resolve_naming_mode( $this->repository->all() );
	}

	/**
	 * Expose the active site region profile (`domestic`, `crossborder`, `mixed`) to companion plugins.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $profile Default profile string passed through the filter.
	 * @return string
	 */
	public function filter_site_region_profile( $profile = '' ): string {
		$settings = $this->repository->all();
		$raw      = isset( $settings['profile'] ) && is_string( $settings['profile'] ) ? sanitize_key( $settings['profile'] ) : '';
		if ( in_array( $raw, array( 'domestic', 'crossborder', 'mixed' ), true ) ) {
			return $raw;
		}
		return is_string( $profile ) && '' !== $profile ? $profile : 'domestic';
	}

	/**
	 * Register standardized WordPress Plugins list (`plugins.php`) action and row meta links.
	 *
	 * Runs on `admin_init` after `wenpai-admin-ui` boots on `plugins_loaded` priority 1.
	 *
	 * @since 4.1.0
	 */
	public function register_plugin_list_links(): void {
		if ( ! defined( 'CHINA_YES_PLUGIN_FILE' ) ) {
			return;
		}
		$plugin_file = (string) constant( 'CHINA_YES_PLUGIN_FILE' );
		if ( class_exists( '\Wenpai_Admin_Shell', false ) ) {
			\Wenpai_Admin_Shell::register_plugin_links(
				$plugin_file,
				array(
					'slug'         => 'wp-china-yes',
					'menu_slug'    => self::SLUG,
					'homepage_url' => 'https://wpcy.com',
					'docs_url'     => 'https://wpcy.com/document',
					'support_url'  => 'https://wpcy.com/go/support',
				)
			);
		}
		if ( function_exists( 'plugin_basename' ) ) {
			$basename = plugin_basename( $plugin_file );
			add_filter( 'plugin_action_links_' . $basename, array( $this, 'filter_plugin_action_links' ), 20 );
			add_filter( 'network_admin_plugin_action_links_' . $basename, array( $this, 'filter_plugin_action_links' ), 20 );
		}
	}

	/**
	 * Append the Safe Mode escape hatch link (`重置界面模式`) on `plugins.php` when `ui_mode !== 'standard'`.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $links Existing plugin action links.
	 * @return mixed
	 */
	public function filter_plugin_action_links( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}
		$settings = $this->repository->all();
		if ( ! $this->in_network_admin() && AgencyMode::should_hide_menu( $settings ) ) {
			foreach ( $links as $key => $link_html ) {
				if ( is_string( $link_html ) && false !== strpos( $link_html, 'page=' . self::SLUG ) ) {
					unset( $links[ $key ] );
				}
			}
			return $links;
		}
		$reset_link = UiMode::plugin_action_reset_link( $settings );
		if ( '' !== $reset_link ) {
			$links['wpcy_reset_ui_mode'] = $reset_link;
		}
		return $links;
	}

	/**
	 * Handle Safe Mode escape hatch reset (`plugins.php?action=wpcy_reset_ui_mode&_wpnonce=...`).
	 *
	 * @since 4.1.0
	 */
	public function handle_safe_mode_reset(): void {
		if ( ! UiMode::handle_safe_mode_reset_request( $this->repository ) ) {
			return;
		}
		$target = ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'network_admin_url' ) )
			? network_admin_url( 'plugins.php?wpcy_mode_reset=1' )
			: ( function_exists( 'admin_url' ) ? admin_url( 'plugins.php?wpcy_mode_reset=1' ) : 'plugins.php?wpcy_mode_reset=1' );
		if ( function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( $target );
			exit;
		}
	}

	/**
	 * Append a restrained WenPai Leaf attribution to the WordPress admin footer.
	 *
	 * Applies only to administrators inside wp-admin (never frontend HTML), stays
	 * completely untouched when White-Label is active, and can be disabled via the
	 * `wpcy_admin_footer_credit` filter.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $text Default WordPress admin footer text.
	 * @return mixed
	 */
	public function filter_admin_footer_text( $text ) {
		if ( ! is_string( $text ) ) {
			return $text;
		}
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'manage_options' ) ) {
			return $text;
		}
		if ( function_exists( 'apply_filters' ) && ! (bool) apply_filters( 'wpcy_admin_footer_credit', true ) ) {
			return $text;
		}
		$settings = $this->repository->all();
		$wl       = WhiteLabel::resolve( $settings );
		if ( ! empty( $wl['enabled'] ) ) {
			return $text;
		}
		return sprintf(
			/* translators: %s: WenPai Leaf website link */
			__( '感谢使用 WordPress · 本站加速由 %s 提供支持', 'wp-china-yes' ),
			'<a href="https://wpcy.com/" target="_blank" rel="noopener noreferrer">' . esc_html__( '文派叶子', 'wp-china-yes' ) . '</a>'
		);
	}

	/**
	 * Return `wpcy` as parent menu slug for WenPai companion plugins when suite menu grouping is enabled.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $parent_slug Default parent slug ('').
	 * @param mixed $slug        Companion plugin menu slug.
	 */
	public function filter_suite_parent_slug( $parent_slug, $slug = '' ): string {
		return SuiteMenuHelper::filter_suite_parent_slug( $this->repository, $this->in_network_admin(), $parent_slug, $slug );
	}

	/**
	 * Append submenu shortcuts under 文派叶子 for active companion plugins not yet using kit 0.12.2+ menu hook.
	 *
	 * Keeps WordPress `$_parent_pages` intact so `settings_page_<slug>` callbacks never 403.
	 *
	 * @since 4.0.0
	 */
	public function append_legacy_suite_submenus(): void {
		SuiteMenuHelper::append_legacy_suite_submenus( $this->repository, $this->in_network_admin() );
	}

	/**
	 * Redirect top-level pages opened under options-general.php (or companion pages opened under
	 * the wrong parent script / alias slug) so links never 403 or render the wrong screen.
	 *
	 * @since 4.0.0
	 */
	public function maybe_redirect_wrong_parent(): void {
		SuiteMenuHelper::maybe_redirect_wrong_parent( $this->current_page(), $this->is_app_screen(), $this->in_network_admin() );
	}

	/**
	 * Redirect legacy 3.x ?page=wp-china-yes, options-general.php?page=wpcy* links, or companion
	 * alias URLs (e.g. options-general.php?page=wpavatar -> ?page=wpavatar-settings) on access denied.
	 *
	 * @since 4.0.0
	 */
	public function redirect_legacy_options_url(): void {
		SuiteMenuHelper::redirect_legacy_options_url( $this->current_page(), $this->is_app_screen(), $this->in_network_admin() );
	}

	/**
	 * Top-level 文派叶子 plus five primary tabs and hidden onboarding wizard.
	 *
	 * @since 4.0.0
	 */
	public function add_pages(): void {
		$cap        = 'manage_options';
		$settings   = $this->repository->all();
		$menu_name  = WhiteLabel::menu_name( $settings );
		$brand_name = WhiteLabel::brand_name( $settings );
		$cb         = array( $this, 'render' );

		\Wenpai_Admin_Menu::register(
			array(
				'slug'         => self::SLUG,
				'label'        => $menu_name,
				'title'        => __( '概览', 'wp-china-yes' ),
				'capability'   => $cap,
				'render'       => $cb,
				'top_level'    => true,
				'icon'         => $this->menu_icon(),
				'position'     => 80,
				'legacy_slugs' => array( 'wp-china-yes' ),
				'submenus'     => array(
					array(
						'slug'   => self::SLUG,
						'label'  => $brand_name,
						'render' => $cb,
					),
					array(
						'slug'   => 'wpcy-connect',
						'label'  => __( '设置', 'wp-china-yes' ),
						'render' => $cb,
					),
					array(
						'slug'   => 'wpcy-features',
						'label'  => __( '功能', 'wp-china-yes' ),
						'render' => $cb,
					),
					array(
						'slug'   => 'wpcy-services',
						'label'  => __( '服务', 'wp-china-yes' ),
						'render' => $cb,
					),
					array(
						'slug'   => 'wpcy-licenses',
						'label'  => __( '通行证', 'wp-china-yes' ),
						'render' => $cb,
					),
					array(
						'slug'   => 'wpcy-diagnose',
						'label'  => __( '诊断', 'wp-china-yes' ),
						'render' => $cb,
					),
					array(
						'slug'   => 'wpcy-onboarding',
						'label'  => __( '首次设置', 'wp-china-yes' ),
						'render' => $cb,
					),
				),
			)
		);
	}

	/**
	 * Hide the wizard from the sidebar without unregistering it.
	 *
	 * Runs on admin_head, after core's page access check: removing the
	 * submenu during admin_menu makes ?page=wpcy-onboarding answer
	 * "Sorry, you are not allowed to access this page". The hook has to run
	 * on every admin screen because the sidebar is rendered on every screen.
	 *
	 * @since 4.0.0
	 */
	public function hide_onboarding_submenu(): void {
		if ( function_exists( 'remove_submenu_page' ) ) {
			remove_submenu_page( self::SLUG, 'wpcy-onboarding' );
		}
	}

	/**
	 * Hide WPCY's own horizontal-tab pages from the WP left sidebar after access checks pass,
	 * and collapse the submenu completely unless companion WenPai plugins are grouped under it.
	 *
	 * @since 4.0.0
	 */
	/**
	 * Handle `?wpcy_access=<key>` unlock requests in Agency Mode and strip the key via 302 redirect.
	 *
	 * @since 4.1.0
	 */
	public function handle_agency_access(): void {
		if ( $this->in_network_admin() || ! $this->is_app_screen() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- secret entry key verified via hash_equals() and capability check.
		if ( ! isset( $_GET[ AgencyMode::QUERY_PARAM ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw token compared in constant time via hash_equals().
		$provided = wp_unslash( (string) $_GET[ AgencyMode::QUERY_PARAM ] );
		$settings = $this->repository->all();
		if ( AgencyMode::try_unlock_from_request( $settings, $provided ) ) {
			wp_safe_redirect( AgencyMode::clean_redirect_url( $this->current_page() ) );
			exit;
		}
	}

	/**
	 * Hide WPCY internal submenus (or the entire top-level menu in Agency Mode) on admin_head.
	 *
	 * @since 4.0.0
	 */
	public function collapse_internal_submenus(): void {
		$settings = $this->repository->all();
		if ( ! $this->in_network_admin() && AgencyMode::should_hide_menu( $settings ) ) {
			if ( function_exists( 'remove_menu_page' ) ) {
				remove_menu_page( self::SLUG );
			}
			return;
		}
		SuiteMenuHelper::collapse_internal_submenus( $settings );
	}

	/**
	 * Keep the target WenPai hub expanded in the WP sidebar when viewing a grouped companion page.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $parent_file Current parent file.
	 * @return mixed
	 */
	public function highlight_parent_menu_for_grouped( $parent_file ) {
		return SuiteMenuHelper::filter_parent_file( $this->current_page(), $parent_file );
	}

	/**
	 * Keep the first submenu entry (`wpcy`) or grouped companion entry highlighted in the WP sidebar.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $submenu_file Current submenu slug.
	 * @return mixed
	 */
	public function highlight_parent_submenu_for_tabs( $submenu_file ) {
		$page = $this->current_page();
		if ( in_array( $page, array( 'wpcy-connect', 'wpcy-features', 'wpcy-services', 'wpcy-licenses', 'wpcy-diagnose' ), true ) ) {
			return self::SLUG;
		}
		return SuiteMenuHelper::filter_submenu_file( $page, $submenu_file );
	}

	/**
	 * Network admin: 叶子 / 文派 / custom brand → settings only (CO-06 network view).
	 *
	 * Reads and writes wpcy_network_settings through /network-settings.
	 *
	 * @since 4.0.0
	 */
	public function add_network_pages(): void {
		\Wenpai_Admin_Menu::register(
			array(
				'slug'       => self::NETWORK_SLUG,
				'label'      => WhiteLabel::menu_name( $this->repository->all() ),
				'title'      => __( '设置', 'wp-china-yes' ),
				'capability' => 'manage_network_options',
				'render'     => array( $this, 'render' ),
				'top_level'  => true,
				'network'    => true,
				'icon'       => $this->menu_icon(),
				'position'   => 80,
			)
		);
	}

	/**
	 * On admin_init: keep read-only subsites out of the wizard, then send a
	 * fresh site to the wizard once (spec §2).
	 *
	 * @since 4.0.0
	 */
	public function maybe_redirect_onboarding(): void {
		$blocked = $this->locked_wizard_target();
		if ( '' !== $blocked ) {
			wp_safe_redirect( $blocked );
			exit;
		}

		$target = $this->onboarding_redirect_target();
		if ( '' === $target ) {
			return;
		}

		update_option( self::ONBOARDING_REDIRECTED, '1', false );
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Settings URL when a read-only subsite (CO-06) opens the wizard, else
	 * empty string. The wizard writes the scene, which the subsite cannot.
	 *
	 * @since 4.0.0
	 */
	public function locked_wizard_target(): string {
		if ( 'wpcy-onboarding' !== $this->current_page() || ! $this->network_locked() ) {
			return '';
		}

		return self::app_url( 'wpcy-connect' );
	}

	/**
	 * Wizard URL when the first-run redirect applies, else empty string.
	 *
	 * Applies to a single site and to the multisite main site. Subsites follow
	 * the network (L-7 ⑤) and the network admin has no wizard. Skipped for
	 * 3.x upgrades (migration report, or a 3.x option whose migration has not
	 * produced a report yet) and in recovery mode. The marker is per site.
	 *
	 * @since 4.0.0
	 */
	public function onboarding_redirect_target(): string {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return '';
		}
		if ( $this->in_network_admin() ) {
			return '';
		}
		if ( function_exists( 'is_multisite' ) && is_multisite()
			&& ( ! function_exists( 'is_main_site' ) || ! is_main_site() ) ) {
			return '';
		}
		if ( ! $this->is_app_screen() ) {
			return '';
		}
		if ( 'wpcy-onboarding' === $this->current_page() ) {
			return '';
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		if ( '' !== (string) get_option( self::ONBOARDING_REDIRECTED, '' ) ) {
			return '';
		}
		if ( true === $this->repository->get( 'recovery_mode', false ) ) {
			return '';
		}
		$confirmed = $this->repository->get( 'profile_confirmed_at' );
		if ( is_string( $confirmed ) && '' !== $confirmed ) {
			return '';
		}
		if ( array() !== ( new Runner() )->stored_report() ) {
			return '';
		}
		if ( ( new LegacyReader() )->exists() ) {
			return '';
		}

		return self::app_url( 'wpcy-onboarding' );
	}

	/**
	 * User meta for Hero collapse (OV-10).
	 *
	 * @since 4.0.0
	 */
	public function register_user_meta(): void {
		if ( ! function_exists( 'register_meta' ) ) {
			return;
		}

		register_meta(
			'user',
			'wpcy_overview_hero_collapsed',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'show_in_rest'      => true,
				'default'           => false,
				'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
					unset( $allowed, $meta_key );

					return current_user_can( 'edit_user', (int) $object_id );
				},
				'sanitize_callback' => static function ( $value ) {
					return (bool) $value;
				},
			)
		);

		register_meta(
			'user',
			'wpcy_settings_view',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'default'           => 'simple',
				'auth_callback'     => static function ( $allowed, $meta_key, $object_id ) {
					unset( $allowed, $meta_key );

					return current_user_can( 'edit_user', (int) $object_id );
				},
				'sanitize_callback' => static function ( $value ) {
					return 'advanced' === $value ? 'advanced' : 'simple';
				},
			)
		);
	}
}
