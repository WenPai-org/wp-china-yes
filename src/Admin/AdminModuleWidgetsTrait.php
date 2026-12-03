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
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Diagnostics\RouteGroups;
use WenPai\ChinaYes\Migration\LegacyReader;
use WenPai\ChinaYes\Migration\Runner;

trait AdminModuleWidgetsTrait {
	/**
	 * Canonical top-level admin page URL via Wenpai_Admin_Menu.
	 *
	 * @param string                $slug  Page slug.
	 * @param array<string, string> $extra Extra query args.
	 * @return string
	 */
	public static function app_url( string $slug, array $extra = array() ): string {
		if ( class_exists( '\Wenpai_Admin_Menu', false ) ) {
			return (string) \Wenpai_Admin_Menu::url( $slug, $extra );
		}
		$script = 'admin';
		$query  = '?page=' . rawurlencode( $slug );
		foreach ( $extra as $k => $v ) {
			$query .= '&' . rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v );
		}
		return function_exists( 'admin_url' ) ? (string) admin_url( $script . '.php' . $query ) : $query;
	}

	/**
	 * Current ?page= slug (read-only).
	 *
	 * @since 4.0.0
	 */
	private function current_page(): string {
		return isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page slug.
	}

	/**
	 * Mount point. Title lives in the React Page header.
	 *
	 * @since 4.0.0
	 */
	public function render(): void {
		if ( $this->in_network_admin() ) {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				wp_die( esc_html__( '暂时无法打开该页面，请确认你有管理权限。', 'wp-china-yes' ), 403 );
			}
			KitRenderer::render( self::NETWORK_SLUG, $this->bootstrap_payload() );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '暂时无法打开该页面，请确认你有管理权限。', 'wp-china-yes' ), 403 );
		}

		KitRenderer::render( $this->current_page(), $this->bootstrap_payload() );
	}

	/**
	 * Enqueue vendored wenpai-admin-ui kit and lightweight native JS on app screens.
	 *
	 * @since 4.0.0
	 *
	 * @param string $hook_suffix Current admin screen id.
	 */
	public function enqueue( string $hook_suffix ): void {
		$show_widget   = 'index.php' === $hook_suffix && $this->should_show_dashboard_news_widget( $this->repository->all() );
		$is_app_screen = $this->is_app_screen();
		$bootstrap     = $is_app_screen ? $this->bootstrap_payload() : array();

		AdminAssetEnqueuer::enqueue( $hook_suffix, $is_app_screen, $show_widget, $bootstrap );
	}

	/**
	 * Whether the current request is one of the four React pages.
	 *
	 * @since 4.0.0
	 */
	public function is_app_screen(): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page slug, capability checked at render.

		return in_array( $page, self::APP_PAGES, true );
	}

	/**
	 * Bootstrap object: nonce, REST root, capabilities, settings, links, providers.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function bootstrap_payload(): array {
		$nonce = '';
		if ( function_exists( 'wp_create_nonce' ) ) {
			$nonce = (string) wp_create_nonce( 'wp_rest' );
		}

		$rest_root = '';
		if ( function_exists( 'rest_url' ) ) {
			$rest_root = esc_url_raw( rest_url() );
		}

		$settings = $this->repository->all();

		return array(
			'nonce'         => $nonce,
			'restRoot'      => $rest_root,
			'capabilities'  => array(
				'manage_options'         => current_user_can( 'manage_options' ),
				'manage_network_options' => current_user_can( 'manage_network_options' ),
				'network_admin'          => $this->in_network_admin(),
				'network_locked'         => $this->network_locked(),
			),
			'settings'      => $settings,
			'pluginVersion' => defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '',
			'siteContext'   => $this->site_context(),
			'links'         => self::links(),
			'providers'     => self::providers(),
		);
	}

	/**
	 * Whether the replacement community/agency news widget should be registered on native WP Dashboard (`index.php`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public function should_show_dashboard_news_widget( array $settings ): bool {
		if ( ! empty( $settings['recovery_mode'] ) ) {
			return false;
		}
		$conn  = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$block = 'block' === (string) ( $conn['dashboard_feeds'] ?? 'allow' );
		if ( function_exists( 'apply_filters' ) ) {
			$block = (bool) apply_filters( 'wpcy_block_dashboard_feeds', $block );
		}
		if ( ! $block ) {
			return false;
		}
		$news_enabled = ! isset( $settings['admin']['news_enabled'] ) || (bool) $settings['admin']['news_enabled'];
		if ( ! $news_enabled ) {
			return false;
		}
		$wl = WhiteLabel::resolve( $settings );
		if ( $wl['enabled'] && $wl['hide_links'] && '' === $wl['news_feed_url'] ) {
			return false;
		}

		return true;
	}

	/**
	 * Register the fast domestic / white-label news widget on native WP Dashboard (`index.php`)
	 * when slow default WP events/news feeds are replaced.
	 */
	public function register_dashboard_news_widget(): void {
		if ( ! function_exists( 'wp_add_dashboard_widget' ) ) {
			return;
		}
		$settings = $this->repository->all();
		if ( ! $this->should_show_dashboard_news_widget( $settings ) ) {
			return;
		}
		$wl    = WhiteLabel::resolve( $settings );
		$title = $wl['enabled']
			? sprintf( /* translators: %s: agency brand name */ __( '%s 动态与公告', 'wp-china-yes' ), '' !== $wl['brand_name'] ? $wl['brand_name'] : __( '站点', 'wp-china-yes' ) )
			: __( '文派茶馆动态', 'wp-china-yes' );

		wp_add_dashboard_widget(
			'wpcy_dashboard_news',
			$title,
			array( $this, 'render_dashboard_news_widget' ),
			null,
			null,
			'side',
			'core'
		);
	}

	/**
	 * Render the native WP Dashboard replacement news widget via cached `AnnouncementsModule` items (zero blocking HTTP).
	 */
	public function render_dashboard_news_widget(): void {
		$settings      = $this->repository->all();
		$default_ann   = AnnouncementsModule::READ_URL;
		$ann_source    = function_exists( 'apply_filters' ) ? apply_filters( 'wpcy_announcements_source', $default_ann ) : $default_ann;
		$announcements = new AnnouncementsModule( $this->repository, is_string( $ann_source ) ? $ann_source : $default_ann );
		$cached        = $announcements->cached_document();
		if ( null === $cached && function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) ) {
			if ( ! wp_next_scheduled( AnnouncementsModule::CRON_HOOK ) ) {
				wp_schedule_single_event( time(), AnnouncementsModule::CRON_HOOK );
			}
		}
		$items = is_array( $cached ) ? $announcements->payload()['items'] : array();
		KitRenderer::render_dashboard_news_widget( $settings, $items );
	}

	/**
	 * Whether this request is the network admin screen.
	 *
	 * @since 4.0.0
	 */
	private function in_network_admin(): bool {
		return function_exists( 'is_network_admin' ) && is_network_admin();
	}

	/**
	 * CO-06 subsite read-only: multisite, site screen, and the network has not
	 * opened allow_site_override. Applies to super admins too: the server does
	 * not keep subsite writes while the override is closed, so network policy
	 * is edited in the network admin.
	 *
	 * @since 4.0.0
	 */
	public function network_locked(): bool {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return false;
		}
		if ( $this->in_network_admin() ) {
			return false;
		}

		return true !== $this->repository->get( 'allow_site_override' );
	}

	/**
	 * Placeholder URLs for shell / eco block. Coordinator to confirm.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public static function links(): array {
		return array(
			'help'      => 'https://wpcy.com/go/support',
			'feedback'  => 'https://wpcy.com/feedback',
			'changelog' => 'https://wpcy.com/changelog/',
			'site'      => 'https://wpcy.com/',
			'brands'    => array(
				'wenpai_org'  => 'https://wenpai.org/',
				'admincdn'    => 'https://admincdn.com/',
				'cravatar'    => 'https://cravatar.com/',
				'windfonts'   => 'https://windfonts.com/',
				'weixiaoduo'  => 'https://weixiaoduo.com/',
				'wenpai_open' => 'https://wenpai.org/',
			),
		);
	}

	/**
	 * Group id → brand original, from Diagnostics\RouteGroups.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, string>
	 */
	public static function providers(): array {
		$out = array();
		foreach ( RouteGroups::all() as $group ) {
			$out[ $group['id'] ] = $group['provider'];
		}

		return $out;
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

	/**
	 * Site context for host bridge init. No roles, no email.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function site_context(): array {
		$plugins = array();
		if ( function_exists( 'get_option' ) ) {
			$stored = get_option( 'active_plugins', array() );
			if ( is_array( $stored ) ) {
				foreach ( $stored as $slug ) {
					if ( is_string( $slug ) && '' !== $slug ) {
						$plugins[] = $slug;
					}
				}
			}
		}

		return array(
			'site_url'       => function_exists( 'site_url' ) ? site_url() : '',
			'wp_version'     => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '',
			'locale'         => function_exists( 'get_locale' ) ? get_locale() : 'en_US',
			'is_multisite'   => function_exists( 'is_multisite' ) ? is_multisite() : false,
			'user_can'       => array(
				'manage_options' => function_exists( 'current_user_can' ) ? current_user_can( 'manage_options' ) : false,
			),
			'active_plugins' => $plugins,
		);
	}

	/**
	 * RemixIcon leaf (prototype .wpcy-mark path) as a data-URI SVG.
	 *
	 * @since 4.0.0
	 */
	private function menu_icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="white"><path d="M20.998 3V5C20.998 14.6274 15.6255 19 8.99805 19L5.24077 18.9999C5.0786 19.912 4.99805 20.907 4.99805 22H2.99805C2.99805 20.6373 3.11376 19.3997 3.34381 18.2682C3.1133 16.9741 2.99805 15.2176 2.99805 13C2.99805 7.47715 7.4752 3 12.998 3C14.998 3 16.998 4 20.998 3ZM12.998 5C8.57977 5 4.99805 8.58172 4.99805 13C4.99805 13.3624 5.00125 13.7111 5.00759 14.0459C6.26198 12.0684 8.09902 10.5048 10.5019 9.13176L11.4942 10.8682C8.6393 12.4996 6.74554 14.3535 5.77329 16.9998L8.99805 17C15.0132 17 18.8692 13.0269 18.9949 5.38766C17.6229 5.52113 16.3481 5.436 14.7754 5.20009C13.6243 5.02742 13.3988 5 12.998 5Z"/></svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- menu icon data URI, not obfuscation.
	}
}
