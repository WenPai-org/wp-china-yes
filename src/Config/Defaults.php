<?php
/**
 * Default values for WPCY options (spec “默认值汇总”).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static default table. Unknown paths are not invented here.
 */
final class Defaults {

	/**
	 * Site option defaults (`wpcy_settings`).
	 *
	 * `integrations` is in the JSON Schema (M0 close-out) but not the
	 * summary table; fonts default to [].
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		return array(
			'schema_version'       => Schema::VERSION,
			'profile'              => 'domestic',
			'profile_confirmed_at' => null,
			'connectivity'         => array(
				'auto_recommend'          => true,
				'wordpress_org'           => 'auto',
				'public_assets'           => array(
					'items' => Schema::PUBLIC_ASSETS,
					'scope' => 'both',
				),
				'avatar'                  => 'cravatar_cn',
				'heartbeat'               => 'off',
				'dashboard_feeds'         => 'allow',
				'admin_locale_follow'     => true,
				'browser_fallback_loader' => true,
				'purge_cache_on_failover' => true,
				'icon_photos'             => array(
					'enabled'         => 'off',
					'mirrored_base'   => '',
					'native_api_base' => '',
				),
				'captcha'                 => 'recaptcha_net',
				'woocommerce'             => array(
					'payment_bypass'    => true,
					'geoip_accel'       => true,
					'block_admin_noise' => true,
				),
			),
			'admin'                => array(
				'hide_promo'         => true,
				'promo_exempt_slugs' => array(),
				'ui_mode'            => 'standard',
				'news_enabled'       => true,
				'group_suite_menus'  => false,
				'menu_naming_mode'   => 'brand',
				'whitelabel'         => array(
					'enabled'         => false,
					'brand_name'      => '',
					'help_url'        => '',
					'feedback_url'    => '',
					'docs_url'        => '',
					'news_feed_url'   => '',
					'logo_url'        => '',
					'hide_logo'       => false,
					'hide_links'      => false,
					'promo_hidden'    => false,
					'promo_badge'     => '',
					'promo_title'     => '',
					'promo_desc'      => '',
					'promo_cta_label' => '',
					'promo_cta_url'   => '',
					'studio_mode'     => false,
					'workspace_name'  => '',
					'workspace_url'   => '',
					'status_page_url' => '',
					'ticket_url'      => '',
					'icon_style'      => 'brand',
					'author_name'     => '',
					'author_uri'      => '',
					'agency_mode'     => false,
					'agency_key'      => '',
				),
			),
			'modules'              => array(
				'notice_control' => true,
				'windfonts'      => false,
				'site_blocklist' => array(
					'enabled' => true,
					'hosts'   => array(),
				),
				'noise_block'    => array(
					'enabled' => true,
				),
			),
			'integrations'         => array(
				'windfonts' => array(
					'fonts' => array(),
				),
			),
			'diagnostics'          => array(
				'scheduled_checks'     => true,
				'client_probe_url'     => '',
				'client_probe_enabled' => true,
			),
			'data_residency'       => array(
				'ruleset_version' => 1,
			),
			'apps'                 => array(
				'disabled' => array(),
			),
			'recovery_mode'        => false,
		);
	}

	/**
	 * Network option defaults (`wpcy_network_settings`).
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public static function network_settings(): array {
		$defaults                        = self::settings();
		$defaults['allow_site_override'] = true;
		return $defaults;
	}

	/**
	 * Empty overlay: omitted segments do not override the network value.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public static function site_overrides(): array {
		return array(
			'schema_version' => Schema::VERSION,
		);
	}

	/**
	 * Identity defaults. `site_uuid` is generated on first read, not here.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public static function site_identity(): array {
		return array(
			'schema_version' => Schema::IDENTITY_VERSION,
			'site_uuid'      => '',
			'binding'        => array(
				'status'             => 'unbound',
				'site_hash'          => null,
				'credential'         => null,
				'bound_at'           => null,
				'challenge_id'       => null,
				'last_error_code'    => null,
				'last_error_message' => null,
			),
		);
	}

	/**
	 * Look up a dotted path in the site defaults table.
	 *
	 * @since 4.0.0
	 *
	 * @param string $path Dot-separated path.
	 * @return mixed|null Null when the path is not in the table.
	 */
	public static function get( string $path ) {
		return Repository::path_get( self::settings(), $path );
	}
}
