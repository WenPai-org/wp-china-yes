<?php
/**
 * Extracted internal helpers for Schema.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait SchemaSectionsTrait {

	/**
	 * Connectivity object schema.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private static function connectivity(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'wordpress_org', 'public_assets', 'avatar', 'heartbeat', 'dashboard_feeds' ),
			'properties'           => array(
				'wordpress_org'           => array(
					'type'    => 'string',
					'enum'    => array( 'auto', 'off' ),
					'default' => 'auto',
				),
				'public_assets'           => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'items', 'scope' ),
					'properties'           => array(
						'items' => array(
							'type'        => 'array',
							'uniqueItems' => true,
							'items'       => array(
								'type' => 'string',
								'enum' => self::PUBLIC_ASSETS,
							),
							'default'     => self::PUBLIC_ASSETS,
						),
						'scope' => array(
							'type'    => 'string',
							'enum'    => self::SCOPES,
							'default' => 'both',
						),
					),
				),
				'avatar'                  => array(
					'type'    => 'string',
					'enum'    => self::AVATAR,
					'default' => 'cravatar_cn',
				),
				'heartbeat'               => array(
					'type'    => 'string',
					'enum'    => array( 'on', 'off' ),
					'default' => 'off',
				),
				'dashboard_feeds'         => array(
					'type'    => 'string',
					'enum'    => array( 'block', 'allow' ),
					'default' => 'allow',
				),
				'admin_locale_follow'     => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'browser_fallback_loader' => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'purge_cache_on_failover' => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'auto_recommend'          => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'icon_photos'             => self::icon_photos(),
				'captcha'                 => array(
					'type'    => 'string',
					'enum'    => self::CAPTCHA,
					'default' => 'recaptcha_net',
				),
				'woocommerce'             => self::woocommerce(),
			),
		);
	}

	/**
	 * MotuCloud icon / photo connectivity. Missing key is filled on read.
	 *
	 * Schema default stays off with empty bases (server not ready). Scene
	 * matrix sets enabled on / admin; empty bases still skip rewrite.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private static function icon_photos(): array {
		$empty = array(
			'enabled'         => 'off',
			'mirrored_base'   => '',
			'native_api_base' => '',
		);

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'enabled', 'mirrored_base', 'native_api_base' ),
			'default'              => $empty,
			'properties'           => array(
				'enabled'         => array(
					'type'    => 'string',
					'enum'    => array( 'off', 'on', 'admin' ),
					'default' => 'off',
				),
				'mirrored_base'   => array(
					'type'      => 'string',
					'maxLength' => 2048,
					'default'   => '',
				),
				'native_api_base' => array(
					'type'      => 'string',
					'maxLength' => 2048,
					'default'   => '',
				),
			),
		);
	}

	/**
	 * Conditional WooCommerce acceleration & payment protection settings.
	 *
	 * @since 4.1.0
	 *
	 * @return array<string, mixed>
	 */
	private static function woocommerce(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(
				'payment_bypass'    => true,
				'geoip_accel'       => true,
				'block_admin_noise' => true,
			),
			'properties'           => array(
				'payment_bypass'    => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'geoip_accel'       => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'block_admin_noise' => array(
					'type'    => 'boolean',
					'default' => true,
				),
			),
		);
	}

	/**
	 * Admin experience object schema.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private static function admin(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'hide_promo' ),
			'default'              => array(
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
			'properties'           => array(
				'hide_promo'         => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'promo_exempt_slugs' => array(
					'type'        => 'array',
					'maxItems'    => 100,
					'uniqueItems' => true,
					'items'       => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 128,
						'pattern'   => '^[a-z0-9][a-z0-9_-]{0,127}$',
					),
					'default'     => array(),
				),
				'ui_mode'            => array(
					'type'    => 'string',
					'enum'    => array( 'standard', 'minimal', 'agent' ),
					'default' => 'standard',
				),
				'news_enabled'       => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'group_suite_menus'  => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'menu_naming_mode'   => array(
					'type'    => 'string',
					'enum'    => array( 'brand', 'functional' ),
					'default' => 'brand',
				),
				'whitelabel'         => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'default'              => array(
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
					'properties'           => array(
						'enabled'         => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'brand_name'      => array(
							'type'      => 'string',
							'maxLength' => 64,
							'default'   => '',
						),
						'help_url'        => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'feedback_url'    => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'docs_url'        => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'news_feed_url'   => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'logo_url'        => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'hide_logo'       => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'hide_links'      => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'promo_hidden'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'promo_badge'     => array(
							'type'      => 'string',
							'maxLength' => 32,
							'default'   => '',
						),
						'promo_title'     => array(
							'type'      => 'string',
							'maxLength' => 80,
							'default'   => '',
						),
						'promo_desc'      => array(
							'type'      => 'string',
							'maxLength' => 200,
							'default'   => '',
						),
						'promo_cta_label' => array(
							'type'      => 'string',
							'maxLength' => 32,
							'default'   => '',
						),
						'promo_cta_url'   => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'studio_mode'     => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'workspace_name'  => array(
							'type'      => 'string',
							'maxLength' => 64,
							'default'   => '',
						),
						'workspace_url'   => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'status_page_url' => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'ticket_url'      => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'icon_style'      => array(
							'type'    => 'string',
							'enum'    => array( 'brand', 'font' ),
							'default' => 'brand',
						),
						'author_name'     => array(
							'type'      => 'string',
							'maxLength' => 64,
							'default'   => '',
						),
						'author_uri'      => array(
							'type'      => 'string',
							'maxLength' => 300,
							'default'   => '',
						),
						'agency_mode'     => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'agency_key'      => array(
							'type'      => 'string',
							'maxLength' => 64,
							'pattern'   => '^$|^[A-Za-z0-9_-]{16,64}$',
							'default'   => '',
						),
					),
				),
			),
		);
	}

	/**
	 * Optional-modules object schema.
	 *
	 * @since 4.0.0
	 *
	 * @param bool $allow_site_blocklist Whether to include the network-only site_blocklist key.
	 * @return array<string, mixed>
	 */
	private static function modules( bool $allow_site_blocklist = true ): array {
		$properties = array(
			'notice_control' => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'windfonts'      => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'noise_block'    => array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'enabled' ),
				'default'              => array(
					'enabled' => true,
				),
				'properties'           => array(
					'enabled' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			),
		);

		if ( $allow_site_blocklist ) {
			$properties['site_blocklist'] = self::site_blocklist();
		}

		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'notice_control', 'windfonts' ),
			'properties'           => $properties,
		);
	}

	/**
	 * L2 site blocklist object. Network-level; not in site overrides.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private static function site_blocklist(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'enabled', 'hosts' ),
			'default'              => array(
				'enabled' => true,
				'hosts'   => array(),
			),
			'properties'           => array(
				'enabled' => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'hosts'   => array(
					'type'     => 'array',
					'maxItems' => 20,
					'default'  => array(),
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'host', 'match' ),
						'properties'           => array(
							'host'  => array(
								'type'      => 'string',
								'minLength' => 1,
								'maxLength' => 253,
								'pattern'   => '^[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?(\\.[A-Za-z0-9]([A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$',
							),
							'match' => array(
								'type'    => 'string',
								'enum'    => array( 'exact', 'suffix' ),
								'default' => 'exact',
							),
							'note'  => array(
								'type'      => 'string',
								'maxLength' => 200,
								'default'   => '',
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Optional (not in required[]). Structure from spec after M0 close-out.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private static function integrations(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'windfonts' => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'fonts' => array(
							'type'     => 'array',
							'maxItems' => 20,
							'items'    => array(
								'type'                 => 'object',
								'additionalProperties' => false,
								'required'             => array( 'family', 'selector' ),
								'properties'           => array(
									'family'   => array(
										'type'    => 'string',
										'pattern' => '^[a-z0-9-]{1,64}$',
									),
									'subset'   => array(
										'type'    => 'string',
										'enum'    => array( 'full', 'zh', 'zh-common', 'en' ),
										'default' => 'full',
									),
									'selector' => array(
										'type'      => 'string',
										'maxLength' => 200,
									),
									'enable'   => array(
										'type'    => 'boolean',
										'default' => true,
									),
								),
							),
							'default'  => array(),
						),
					),
				),
			),
		);
	}
}
