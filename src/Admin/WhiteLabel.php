<?php
/**
 * Suite-wide white-label configuration resolver & `wenpai_plugin_display` hook provider.
 *
 * Implements the cross-plugin display-name contract (`docs/design/wenpai-admin-ui/display-names.md`):
 * WPCY registers `wenpai_plugin_display` once so every WenPai plugin (WPSlug, WPSSS, WPMind,
 * WPAvatar, WPFonts, WPComments, WPCC, WPICP, WPBridge, WPStatic, WPPhoto, and WPCY itself)
 * inherits white-label brand name, help URL, feedback URL, and docs URL without touching
 * plugin headers, textdomains, option prefixes, REST namespaces, or Update URIs.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin;

use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves white-label state and registers suite-wide display filters.
 */
final class WhiteLabel {

	/**
	 * WenPai ecosystem plugin directory prefixes eligible for `all_plugins` author display override.
	 *
	 * @var list<string>
	 */
	private const SUITE_PREFIXES = array(
		'wp-china-yes/',
		'wpbridge/',
		'wpstatic/',
		'wpavatar/',
		'wpfonts/',
		'wpphoto/',
		'wpsss/',
		'wpmind/',
		'wpicp/',
		'wpslug/',
		'wp-chinese-converter/',
		'wpcomments/',
		'wpdocs/',
		'wpdate/',
		'wpmaps/',
		'wpcaptcha/',
		'wpbee/',
		'bisheng/',
		'feimail-smtp/',
		'cyberforums-connect/',
		'wp-multisite-dashboard/',
		'wpmultisite-core/',
		'wp-domain-mapping/',
		'wpmultisite-provision/',
		'wpmultisite-sync/',
		'wpmultisite-commerce/',
	);

	/**
	 * Register suite-wide white-label hooks once.
	 *
	 * @param Repository $repository Settings repository.
	 */
	public static function register( Repository $repository ): void {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}

		add_filter(
			'wenpai_plugin_display',
			static function ( $display, $plugin_slug = '' ) use ( $repository ) {
				if ( ! is_array( $display ) ) {
					$display = array();
				}
				return self::filter_display( $display, $repository->all(), is_string( $plugin_slug ) ? $plugin_slug : '' );
			},
			20,
			2
		);

		// Legacy bridge for WPSlug before it migrates to `wenpai_plugin_display`.
		add_filter(
			'wpslug_brand_name',
			static function ( $brand ) use ( $repository ) {
				unset( $brand );
				$settings = $repository->all();
				$wl       = self::resolve( $settings );
				if ( $wl['enabled'] && '' !== $wl['brand_name'] ) {
					return $wl['brand_name'];
				}
				$mode = SuiteMenuHelper::resolve_naming_mode( $settings );
				if ( 'functional' === $mode ) {
					// wenpai-lint-disable-next-line copy -- explicit brand-mode naming switch requested for WPSlug.
					return self::can_translate() ? __( '文派别名', 'wp-china-yes' ) : '文派别名';
				}
				return self::can_translate() ? __( '文派素格', 'wp-china-yes' ) : '文派素格';
			},
			20
		);

		// Shared white-label config hook consumed by wenpai-admin-ui kit and core components.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide white-label contract.
		add_filter(
			'wenpai_admin_ui_whitelabel_config',
			static function ( $config, $plugin_slug = '', $args = array() ) use ( $repository ) {
				unset( $plugin_slug, $args );
				return self::filter_whitelabel_config( is_array( $config ) ? $config : array(), $repository->all() );
			},
			20,
			3
		);

		// Display-only author override on plugins.php (never alters plugin file headers or Update URI).
		add_filter(
			'all_plugins',
			static function ( $plugins ) use ( $repository ) {
				if ( ! is_array( $plugins ) ) {
					return $plugins;
				}
				return self::apply_all_plugins_override( $plugins, $repository->all() );
			},
			20
		);
	}

	/**
	 * Populate the `wenpai_admin_ui_whitelabel_config` contract from resolved white-label state.
	 *
	 * @param array<string, mixed> $config   Default white-label config passed by the kit or core.
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return array<string, mixed>
	 */
	public static function filter_whitelabel_config( array $config, array $settings ): array {
		$wl = self::resolve( $settings );
		if ( ! $wl['enabled'] ) {
			return $config;
		}
		$config['active']     = true;
		$config['enabled']    = true;
		$config['hide_links'] = (bool) $wl['hide_links'];
		$config['hide_logo']  = (bool) $wl['hide_logo'];
		$config['icon_style'] = $wl['icon_style'];
		if ( '' !== $wl['brand_name'] ) {
			$config['brand_name'] = $wl['brand_name'];
		}
		if ( '' !== $wl['help_url'] ) {
			$config['help_url'] = $wl['help_url'];
		}
		if ( '' !== $wl['feedback_url'] ) {
			$config['feedback_url'] = $wl['feedback_url'];
		}
		if ( '' !== $wl['docs_url'] ) {
			$config['docs_url'] = $wl['docs_url'];
		}
		if ( '' !== $wl['logo_url'] ) {
			$config['logo_url'] = $wl['logo_url'];
		}
		return $config;
	}

	/**
	 * Apply white-label overrides to a `wenpai_plugin_display` array.
	 * Unfilled keys remain at each plugin's own defaults unless `hide_links` clears default WenPai links.
	 *
	 * @param array<string, mixed> $display     Default display map from the calling plugin.
	 * @param array<string, mixed> $settings    Settings snapshot.
	 * @param string               $plugin_slug Optional calling plugin slug.
	 * @return array<string, mixed>
	 */
	public static function filter_display( array $display, array $settings, string $plugin_slug = '' ): array {
		$wl    = self::resolve( $settings );
		$clean = sanitize_key( $plugin_slug );
		if ( ! $wl['enabled'] ) {
			if ( 'wpslug' === $clean ) {
				$mode = SuiteMenuHelper::resolve_naming_mode( $settings );
				if ( 'functional' === $mode ) {
					// wenpai-lint-disable-next-line copy -- explicit brand-mode naming switch requested for WPSlug.
					$display['brand'] = self::can_translate() ? __( '文派别名', 'wp-china-yes' ) : '文派别名';
				} else {
					$display['brand'] = self::can_translate() ? __( '文派素格', 'wp-china-yes' ) : '文派素格';
				}
			}
			return $display;
		}

		$display['whitelabel'] = true;
		$display['hide_links'] = (bool) $wl['hide_links'];
		$display['icon_style'] = $wl['icon_style'];
		$display['logo_url']   = $wl['logo_url'];
		$display['hide_logo']  = (bool) $wl['hide_logo'];

		$is_wpcy = '' === $clean || 'wp-china-yes' === $clean || 'wpcy' === $clean;
		if ( $is_wpcy ) {
			$default_wpcy_brand    = self::can_translate() ? __( '站点加速', 'wp-china-yes' ) : '站点加速';
			$wpcy_brand            = '' !== $wl['brand_name'] ? $wl['brand_name'] : $default_wpcy_brand;
			$display['brand']      = $wpcy_brand;
			$display['name']       = $wpcy_brand;
			$display['menu_label'] = self::can_translate() ? __( '加速', 'wp-china-yes' ) : '加速';
		} else {
			$func = SuiteMenuHelper::menu_label_for_slug( $clean, 'functional' );
			if ( '' !== $func ) {
				$display['menu_label'] = $func;
			} elseif ( ! isset( $display['menu_label'] ) ) {
				$display['menu_label'] = '';
			}
			if ( '' !== $wl['brand_name'] ) {
				$composed = '' !== $func ? ( $wl['brand_name'] . ' · ' . $func ) : $wl['brand_name'];
			} else {
				$default_module = self::can_translate() ? __( '站点模块', 'wp-china-yes' ) : '站点模块';
				$composed       = '' !== $func ? $func : $default_module;
			}
			$display['brand'] = $composed;
			$display['name']  = $composed;
		}

		if ( '' !== $wl['help_url'] ) {
			$display['help_url'] = $wl['help_url'];
		} elseif ( $wl['hide_links'] ) {
			$display['help_url'] = '';
		}
		if ( '' !== $wl['feedback_url'] ) {
			$display['feedback_url'] = $wl['feedback_url'];
			$display['support_url']  = $wl['feedback_url'];
		} elseif ( $wl['hide_links'] ) {
			$display['feedback_url'] = '';
			$display['support_url']  = '';
		}
		if ( '' !== $wl['docs_url'] ) {
			$display['docs_url'] = $wl['docs_url'];
		} elseif ( $wl['hide_links'] ) {
			$display['docs_url'] = '';
		}
		if ( $wl['hide_links'] ) {
			$display['homepage_url'] = '';
		}
		if ( '' !== $wl['news_feed_url'] ) {
			$display['news_feed_url'] = $wl['news_feed_url'];
		} elseif ( $wl['hide_links'] ) {
			$display['news_feed_url'] = '';
		}

		return $display;
	}

	/**
	 * Apply display-only Author/AuthorURI/PluginURI white-label overrides on `plugins.php`.
	 *
	 * Never alters plugin file headers or Update URI. Falls back from `author_name` to `brand_name`
	 * and from `author_uri` to `docs_url` when custom author fields are left empty.
	 *
	 * @param array<string, mixed> $plugins  Plugins list from `all_plugins` filter.
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return array<string, mixed>
	 */
	public static function apply_all_plugins_override( array $plugins, array $settings ): array {
		$wl = self::resolve( $settings );
		if ( ! $wl['enabled'] ) {
			return $plugins;
		}
		$author_name = '' !== $wl['author_name'] ? $wl['author_name'] : $wl['brand_name'];
		$author_uri  = '' !== $wl['author_uri'] ? $wl['author_uri'] : $wl['docs_url'];
		$hide_links  = ! empty( $wl['hide_links'] );
		if ( '' === $author_name && '' === $author_uri && ! $hide_links ) {
			return $plugins;
		}
		foreach ( $plugins as $file => $data ) {
			if ( ! is_array( $data ) || ! self::is_suite_plugin( $file ) ) {
				continue;
			}
			if ( '' !== $author_name ) {
				$plugins[ $file ]['Author']     = $author_name;
				$plugins[ $file ]['AuthorName'] = $author_name;
			}
			if ( '' !== $author_uri ) {
				$plugins[ $file ]['AuthorURI'] = $author_uri;
				$plugins[ $file ]['PluginURI'] = '' !== $wl['docs_url'] ? $wl['docs_url'] : $author_uri;
			} elseif ( $hide_links ) {
				$plugins[ $file ]['AuthorURI'] = '';
				$plugins[ $file ]['PluginURI'] = '';
			}
		}
		return $plugins;
	}

	/**
	 * Paid entitlement service slugs that unlock suite-wide white-label.
	 *
	 * @var list<string>
	 */
	private const ENTITLEMENT_SLUGS = array( 'oem', 'whitelabel' );

	/**
	 * Entitlement statuses considered active.
	 *
	 * @var list<string>
	 */
	private const ACTIVE_STATUSES = array( 'active', 'ok', 'granted' );

	/**
	 * Whether this site holds an active paid white-label entitlement (or constant lock).
	 *
	 * Reads the 1h fresh / 72h stale `EntitlementsModule` cache so transient network blips
	 * never revert a licensed client site back to default branding.
	 */
	public static function is_entitled(): bool {
		if ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) ) {
			return true;
		}
		if ( function_exists( 'apply_filters' ) ) {
			if ( (bool) apply_filters( 'wpcy_whitelabel_entitled', false ) ) {
				return true;
			}
			foreach ( self::ENTITLEMENT_SLUGS as $slug ) {
				if ( (bool) apply_filters( 'wenpai_has_entitlement', false, $slug ) ) {
					return true;
				}
			}
		}
		if ( ! function_exists( 'get_transient' ) ) {
			return false;
		}

		$stored = get_transient( EntitlementsModule::TRANSIENT_FRESH );
		if ( ! is_array( $stored ) ) {
			$stored = get_transient( EntitlementsModule::TRANSIENT_STALE );
		}
		if ( ! is_array( $stored ) ) {
			return false;
		}
		$items = isset( $stored['entitlements'] ) && is_array( $stored['entitlements'] ) ? $stored['entitlements'] : $stored;

		foreach ( $items as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$service = isset( $row['service'] ) && is_string( $row['service'] ) ? strtolower( trim( $row['service'] ) ) : '';
			$status  = isset( $row['status'] ) && is_string( $row['status'] ) ? strtolower( trim( $row['status'] ) ) : '';
			if ( in_array( $service, self::ENTITLEMENT_SLUGS, true ) && in_array( $status, self::ACTIVE_STATUSES, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Trigger a single guarded license-cache refresh when rendering the WhiteLabel
	 * settings view on a bound site whose fresh cache is missing (cold cache).
	 *
	 * Never called from `is_entitled()` or frontend display filters so normal page
	 * requests stay strictly non-blocking.
	 *
	 * @since 4.0.0
	 */
	/**
	 * Schedule a non-blocking background refresh when the white-label cache is cold.
	 *
	 * Safe to call during GET admin renders: never executes synchronous wp_remote_get().
	 *
	 * @since 4.0.0
	 */
	public static function schedule_async_license_refresh(): void {
		if ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) ) {
			return;
		}
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'get_transient' ) ) {
			return;
		}
		$identity = get_option( 'wpcy_site_identity', array() );
		$bound    = is_array( $identity )
			&& isset( $identity['binding'] )
			&& is_array( $identity['binding'] )
			&& 'bound' === (string) ( $identity['binding']['status'] ?? '' );
		if ( ! $bound ) {
			return;
		}
		if ( is_array( get_transient( EntitlementsModule::TRANSIENT_FRESH ) ) ) {
			return;
		}
		if ( ! empty( get_transient( EntitlementsModule::TRANSIENT_BACKOFF ) ) ) {
			return;
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( 'wpcy_entitlements_maybe_refresh' ) ) {
			wp_schedule_single_event( time(), 'wpcy_entitlements_maybe_refresh' );
		}
	}

	/**
	 * Background / explicit refresh for white-label license cache.
	 *
	 * @since 4.0.0
	 */
	public static function maybe_refresh_license_cache(): void {
		if ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) ) {
			return;
		}
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'get_transient' ) ) {
			return;
		}
		$identity = get_option( 'wpcy_site_identity', array() );
		$bound    = is_array( $identity )
			&& isset( $identity['binding'] )
			&& is_array( $identity['binding'] )
			&& 'bound' === (string) ( $identity['binding']['status'] ?? '' );
		if ( ! $bound ) {
			return;
		}
		if ( is_array( get_transient( EntitlementsModule::TRANSIENT_FRESH ) ) ) {
			return;
		}
		if ( ! empty( get_transient( EntitlementsModule::TRANSIENT_BACKOFF ) ) ) {
			return;
		}
		if ( function_exists( 'has_action' ) && function_exists( 'do_action' ) && false !== has_action( 'wpcy_entitlements_maybe_refresh' ) ) {
			do_action( 'wpcy_entitlements_maybe_refresh' );
			return;
		}
		$entitlements = new EntitlementsModule( new Repository() );
		$entitlements->maybe_refresh_cold_cache();
	}

	/**
	 * Resolve effective white-label state from settings snapshot and optional PHP constants.
	 *
	 * Supported wp-config.php constants:
	 * - WPCY_WHITELABEL              (bool)   Force-enable and lock white-label in admin UI.
	 * - WPCY_WHITELABEL_NAME         (string) Override suite brand name.
	 * - WPCY_WHITELABEL_HELP_URL     (string) Override suite help URL.
	 * - WPCY_WHITELABEL_FEEDBACK_URL (string) Override suite feedback URL.
	 * - WPCY_WHITELABEL_DOCS_URL     (string) Override suite docs URL.
	 * - WPCY_WHITELABEL_LOGO         (string) Override logo image URL.
	 * - WPCY_WHITELABEL_HIDE_LOGO    (bool)   Hide default brand mark.
	 * - WPCY_WHITELABEL_HIDE_LINKS   (bool)   Hide uninstalled extension promos & default WenPai links.
	 * - WPCY_WHITELABEL_HIDE_PROMO   (bool)   Hide Overview bottom-left promo card completely.
	 * - WPCY_WHITELABEL_PROMO_BADGE  (string) Custom badge on Overview agency promo card.
	 * - WPCY_WHITELABEL_PROMO_TITLE  (string) Custom headline on Overview agency promo card.
	 * - WPCY_WHITELABEL_PROMO_DESC   (string) Custom description on Overview agency promo card.
	 * - WPCY_WHITELABEL_PROMO_CTA    (string) Custom CTA button label on Overview agency promo card.
	 * - WPCY_WHITELABEL_PROMO_URL       (string) Custom CTA URL on Overview agency promo card.
	 * - WPCY_WHITELABEL_STUDIO_MODE     (bool)   Enable Studio Workspace delivery card override.
	 * - WPCY_WHITELABEL_WORKSPACE_NAME  (string) Custom Studio Workspace title.
	 * - WPCY_WHITELABEL_WORKSPACE_URL   (string) Custom Studio Workspace URL.
	 * - WPCY_WHITELABEL_STATUS_URL      (string) Custom client status page URL.
	 * - WPCY_WHITELABEL_TICKET_URL      (string) Custom support ticket URL.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return array{entitled: bool, enabled: bool, locked: bool, brand_name: string, help_url: string, feedback_url: string, docs_url: string, news_feed_url: string, logo_url: string, hide_logo: bool, hide_links: bool, promo_hidden: bool, promo_badge: string, promo_title: string, promo_desc: string, promo_cta_label: string, promo_cta_url: string, studio_mode: bool, workspace_name: string, workspace_url: string, status_page_url: string, ticket_url: string, icon_style: string, author_name: string, author_uri: string, agency_mode: bool, agency_key: string}
	 */
	public static function resolve( array $settings ): array {
		$raw = isset( $settings['admin']['whitelabel'] ) && is_array( $settings['admin']['whitelabel'] )
			? $settings['admin']['whitelabel']
			: array();

		$entitled = self::is_entitled();
		$locked   = defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' );
		$enabled  = $entitled && ( $locked || ! empty( $raw['enabled'] ) );

		$brand_name      = self::resolve_string( $raw, 'brand_name', 'WPCY_WHITELABEL_NAME' );
		$help_url        = self::resolve_string( $raw, 'help_url', 'WPCY_WHITELABEL_HELP_URL' );
		$feedback_url    = self::resolve_string( $raw, 'feedback_url', 'WPCY_WHITELABEL_FEEDBACK_URL' );
		$docs_url        = self::resolve_string( $raw, 'docs_url', 'WPCY_WHITELABEL_DOCS_URL' );
		$news_feed_url   = self::resolve_string( $raw, 'news_feed_url', 'WPCY_WHITELABEL_NEWS_URL' );
		$logo_url        = self::resolve_string( $raw, 'logo_url', 'WPCY_WHITELABEL_LOGO' );
		$promo_badge     = self::resolve_string( $raw, 'promo_badge', 'WPCY_WHITELABEL_PROMO_BADGE' );
		$promo_title     = self::resolve_string( $raw, 'promo_title', 'WPCY_WHITELABEL_PROMO_TITLE' );
		$promo_desc      = self::resolve_string( $raw, 'promo_desc', 'WPCY_WHITELABEL_PROMO_DESC' );
		$promo_cta_label = self::resolve_string( $raw, 'promo_cta_label', 'WPCY_WHITELABEL_PROMO_CTA' );
		$promo_cta_url   = self::resolve_string( $raw, 'promo_cta_url', 'WPCY_WHITELABEL_PROMO_URL' );
		$workspace_name  = self::resolve_string( $raw, 'workspace_name', 'WPCY_WHITELABEL_WORKSPACE_NAME' );
		$workspace_url   = self::resolve_string( $raw, 'workspace_url', 'WPCY_WHITELABEL_WORKSPACE_URL' );
		$status_page_url = self::resolve_string( $raw, 'status_page_url', 'WPCY_WHITELABEL_STATUS_URL' );
		$ticket_url      = self::resolve_string( $raw, 'ticket_url', 'WPCY_WHITELABEL_TICKET_URL' );
		$author_name     = self::resolve_string( $raw, 'author_name', 'WPCY_WHITELABEL_AUTHOR_NAME' );
		$author_uri      = self::resolve_string( $raw, 'author_uri', 'WPCY_WHITELABEL_AUTHOR_URI' );
		$raw_icon_style  = self::resolve_string( $raw, 'icon_style', 'WPCY_WHITELABEL_ICON_STYLE' );
		$icon_style      = ( $enabled && 'font' === strtolower( $raw_icon_style ) ) ? 'font' : 'brand';
		$agency_key_raw  = self::resolve_string( $raw, 'agency_key', 'WPCY_AGENCY_KEY' );
		$agency_key      = AgencyMode::is_valid_key( $agency_key_raw ) ? $agency_key_raw : '';
		$agency_const    = defined( 'WPCY_AGENCY_MODE' ) ? (bool) constant( 'WPCY_AGENCY_MODE' ) : null;
		$agency_mode     = $enabled && ( null !== $agency_const ? $agency_const : ! empty( $raw['agency_mode'] ) );

		$studio_mode = ! empty( $raw['studio_mode'] );
		if ( defined( 'WPCY_WHITELABEL_STUDIO_MODE' ) ) {
			$studio_mode = (bool) constant( 'WPCY_WHITELABEL_STUDIO_MODE' );
		}

		$hide_logo = ! empty( $raw['hide_logo'] );
		if ( defined( 'WPCY_WHITELABEL_HIDE_LOGO' ) ) {
			$hide_logo = (bool) constant( 'WPCY_WHITELABEL_HIDE_LOGO' );
		}

		$hide_links = ! empty( $raw['hide_links'] );
		if ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) ) {
			$hide_links = (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' );
		} elseif ( $locked ) {
			$hide_links = true;
		}

		$promo_hidden = ! empty( $raw['promo_hidden'] );
		if ( defined( 'WPCY_WHITELABEL_HIDE_PROMO' ) ) {
			$promo_hidden = (bool) constant( 'WPCY_WHITELABEL_HIDE_PROMO' );
		}

		return array(
			'entitled'        => $entitled,
			'enabled'         => $enabled,
			'locked'          => $locked,
			'brand_name'      => $brand_name,
			'help_url'        => $help_url,
			'feedback_url'    => $feedback_url,
			'docs_url'        => $docs_url,
			'news_feed_url'   => $news_feed_url,
			'logo_url'        => $logo_url,
			'hide_logo'       => $hide_logo,
			'hide_links'      => $hide_links,
			'promo_hidden'    => $promo_hidden,
			'promo_badge'     => $promo_badge,
			'promo_title'     => $promo_title,
			'promo_desc'      => $promo_desc,
			'promo_cta_label' => $promo_cta_label,
			'promo_cta_url'   => $promo_cta_url,
			'studio_mode'     => $studio_mode,
			'workspace_name'  => $workspace_name,
			'workspace_url'   => $workspace_url,
			'status_page_url' => $status_page_url,
			'ticket_url'      => $ticket_url,
			'icon_style'      => $icon_style,
			'author_name'     => $author_name,
			'author_uri'      => $author_uri,
			'agency_mode'     => $agency_mode,
			'agency_key'      => $agency_key,
		);
	}

	/**
	 * Effective brand display name (neutral fallback `站点加速` when white-label is on with empty name,
	 * otherwise `文派叶子`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function brand_name( array $settings ): string {
		$wl = self::resolve( $settings );
		if ( $wl['enabled'] ) {
			if ( '' !== $wl['brand_name'] ) {
				return $wl['brand_name'];
			}
			return self::can_translate() ? __( '站点加速', 'wp-china-yes' ) : '站点加速';
		}
		return self::can_translate() ? __( '文派叶子', 'wp-china-yes' ) : '文派叶子';
	}

	/**
	 * Left wp-admin sidebar menu label:
	 * - Default (white-label off, suite grouping off): 叶子
	 * - Default (white-label off, suite grouping on): 文派
	 * - White-label enabled without custom brand name: 文派
	 * - White-label enabled with custom brand name: custom brand_name
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function menu_name( array $settings ): string {
		$wl = self::resolve( $settings );
		if ( ! $wl['enabled'] ) {
			if ( ! empty( $settings['admin']['group_suite_menus'] ) ) {
				return self::can_translate() ? __( '文派', 'wp-china-yes' ) : '文派';
			}
			$mode = SuiteMenuHelper::resolve_naming_mode( $settings );
			if ( 'functional' === $mode ) {
				return self::can_translate() ? __( '加速', 'wp-china-yes' ) : '加速';
			}
			return self::can_translate() ? __( '叶子', 'wp-china-yes' ) : '叶子';
		}
		if ( '' !== $wl['brand_name'] ) {
			return $wl['brand_name'];
		}
		return self::can_translate() ? __( '文派', 'wp-china-yes' ) : '文派';
	}

	/**
	 * Whether WordPress translation helpers (`__()`) are safe to call without triggering
	 * WordPress 6.7+ `_load_textdomain_just_in_time` notices before `init`.
	 *
	 * Companion plugins may invoke `wenpai_plugin_display` or `wpslug_brand_name` during
	 * `plugins_loaded` before `init`; during that window fall back to literal defaults.
	 */
	private static function can_translate(): bool {
		if ( ! function_exists( '__' ) ) {
			return false;
		}
		if ( function_exists( 'did_action' ) ) {
			return (bool) did_action( 'init' ) || ( function_exists( 'doing_action' ) && doing_action( 'init' ) );
		}
		return true;
	}

	/**
	 * Read a trimmed string from settings with optional wp-config.php constant override.
	 *
	 * @param array<string, mixed> $raw      Settings array.
	 * @param string               $key      Settings key.
	 * @param string               $constant Constant name.
	 */
	private static function resolve_string( array $raw, string $key, string $constant ): string {
		$val = isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) ? trim( $raw[ $key ] ) : '';
		if ( defined( $constant ) && is_string( constant( $constant ) ) ) {
			$val = trim( (string) constant( $constant ) );
		}
		return $val;
	}

	/**
	 * Check whether a plugin basename belongs to the WenPai plugin suite.
	 *
	 * @param string $plugin_file Plugin basename (dir/file.php).
	 */
	/**
	 * Return all suite plugin directory prefixes covered by display-only white-label overrides.
	 *
	 * @return list<string>
	 */
	public static function suite_prefixes(): array {
		return self::SUITE_PREFIXES;
	}

	/**
	 * Check whether a plugin basename belongs to the WenPai plugin suite.
	 *
	 * @param string $plugin_file Plugin basename (dir/file.php).
	 */
	private static function is_suite_plugin( string $plugin_file ): bool {
		foreach ( self::SUITE_PREFIXES as $prefix ) {
			if ( 0 === strpos( $plugin_file, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}
