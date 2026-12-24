<?php
/**
 * Curated built-in promotional banner selector catalog, plugin display names, and slug aliases.
 *
 * Strictly targets commercial upsell/review banners of major third-party plugin families.
 * Never targets WordPress core updates, security alerts, or Site Health notices.
 *
 * @package WenPai\ChinaYes\Admin\NoticeControl
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\NoticeControl;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static data registry consumed by `PromoRules`.
 */
final class PromoRulesCatalog {

	/**
	 * Universal commercial SDK buckets always retained during per-active-plugin CSS pruning.
	 *
	 * @var list<string>
	 */
	public const UNIVERSAL_SDK_PLUGINS = array(
		'freemius',
		'wpmudev',
		'bsf',
	);

	/**
	 * Human-readable display names keyed by canonical rule plugin key.
	 *
	 * @var array<string, string>
	 */
	public const PLUGIN_NAMES = array(
		'woocommerce'                    => 'WooCommerce',
		'wpforms-lite'                   => 'WPForms',
		'all-in-one-seo-pack'            => 'All in One SEO',
		'google-analytics-for-wordpress' => 'MonsterInsights',
		'optinmonster'                   => 'OptinMonster',
		'wp-mail-smtp'                   => 'WP Mail SMTP',
		'insert-headers-and-footers'     => 'WPCode',
		'coming-soon'                    => 'SeedProd',
		'duplicator'                     => 'Duplicator',
		'instagram-feed'                 => 'Smash Balloon Instagram',
		'custom-facebook-feed'           => 'Smash Balloon Facebook',
		'wordpress-seo'                  => 'Yoast SEO',
		'yith'                           => 'YITH',
		'newfold'                        => 'Newfold',
		'elementor'                      => 'Elementor',
		'bsf'                            => 'Astra / Spectra',
		'wp-smushit'                     => 'Smush',
		'wpmudev'                        => 'WPMU DEV',
		'updraftplus'                    => 'UpdraftPlus',
		'wp-optimize'                    => 'WP-Optimize',
		'ml-slider'                      => 'MetaSlider',
		'extendify'                      => 'Extendify',
		'jetpack'                        => 'Jetpack',
		'freemius'                       => 'Freemius',
		'neve'                           => 'Neve',
		'themeisle'                      => 'ThemeIsle',
		'wp-rocket'                      => 'WP Rocket',
		'imagify'                        => 'Imagify',
		'revslider'                      => 'Slider Revolution',
		'js_composer'                    => 'WPBakery Page Builder',
		'really-simple-ssl'              => 'Really Simple SSL',
		'shortpixel-image-optimiser'     => 'ShortPixel',
		'seo-by-rank-math'               => 'Rank Math SEO',
	);

	/**
	 * Additional plugin/theme directory slug aliases mapped to a canonical rule plugin key.
	 *
	 * @var array<string, list<string>>
	 */
	public const PLUGIN_ALIASES = array(
		'wpforms-lite'                   => array( 'wpforms' ),
		'all-in-one-seo-pack'            => array( 'all-in-one-seo-pack-pro' ),
		'google-analytics-for-wordpress' => array( 'google-analytics-premium' ),
		'wp-mail-smtp'                   => array( 'wp-mail-smtp-pro' ),
		'insert-headers-and-footers'     => array( 'wpcode-premium' ),
		'coming-soon'                    => array( 'seedprod-coming-soon-pro-5' ),
		'duplicator'                     => array( 'duplicator-pro' ),
		'wordpress-seo'                  => array( 'wordpress-seo-premium' ),
		'elementor'                      => array( 'elementor-pro' ),
		'bsf'                            => array( 'astra-sites', 'astra-addon', 'ultimate-addons-for-gutenberg', 'cartflows', 'astra' ),
		'wp-smushit'                     => array( 'wp-smush-pro' ),
		'wpmudev'                        => array( 'wpmudev-updates', 'forminator', 'hummingbird-performance' ),
		'newfold'                        => array( 'bluehost-wordpress-plugin', 'hostgator-wordpress-plugin' ),
		'neve'                           => array( 'neve-pro-addon' ),
		'themeisle'                      => array( 'neve', 'otter-blocks', 'visualizer', 'feedzy-rss-feeds' ),
		'really-simple-ssl'              => array( 'really-simple-ssl-pro' ),
		'seo-by-rank-math'               => array( 'seo-by-rank-math-pro' ),
	);

	/**
	 * Directory slug prefixes that match a canonical rule plugin family.
	 *
	 * @var array<string, list<string>>
	 */
	public const PLUGIN_PREFIXES = array(
		'yith'    => array( 'yith-' ),
		'newfold' => array( 'nfd-' ),
	);

	/**
	 * Built-in curated promotional banner rules across major foreign ad-heavy plugin families.
	 *
	 * @return list<array{id: string, plugin: string, selector: string, label: string}>
	 */
	public static function rules(): array {
		return array(
			// WooCommerce.
			array(
				'id'       => 'woocommerce-connect-promo',
				'plugin'   => 'woocommerce',
				'selector' => '.wc-connect-banner',
				'label'    => 'WooCommerce 扩展推广横幅',
			),
			// Awesome Motive family.
			array(
				'id'       => 'wpforms-review-promo',
				'plugin'   => 'wpforms-lite',
				'selector' => '.wpforms-review-notice',
				'label'    => 'WPForms 评分推广条',
			),
			array(
				'id'       => 'wpforms-upgrade-bar',
				'plugin'   => 'wpforms-lite',
				'selector' => '#wpforms-header-temp',
				'label'    => 'WPForms 顶部升级横幅',
			),
			array(
				'id'       => 'wpforms-education-modal',
				'plugin'   => 'wpforms-lite',
				'selector' => '.wpforms-education-modal',
				'label'    => 'WPForms 商业功能引导弹窗',
			),
			array(
				'id'       => 'aioseo-review-promo',
				'plugin'   => 'all-in-one-seo-pack',
				'selector' => '.aioseo-review-plugin-cta',
				'label'    => 'All in One SEO 评分推广条',
			),
			array(
				'id'       => 'aioseo-upgrade-bar',
				'plugin'   => 'all-in-one-seo-pack',
				'selector' => '.aioseo-upgrade-bar',
				'label'    => 'All in One SEO 顶部升级横幅',
			),
			array(
				'id'       => 'monsterinsights-review-promo',
				'plugin'   => 'google-analytics-for-wordpress',
				'selector' => '.monsterinsights-notice-review',
				'label'    => 'MonsterInsights 评分与升级提示',
			),
			array(
				'id'       => 'monsterinsights-upgrade-bar',
				'plugin'   => 'google-analytics-for-wordpress',
				'selector' => '.monsterinsights-upgrade-bar',
				'label'    => 'MonsterInsights 顶部升级横幅',
			),
			array(
				'id'       => 'optinmonster-review-promo',
				'plugin'   => 'optinmonster',
				'selector' => '.om-review-notice',
				'label'    => 'OptinMonster 评分推广条',
			),
			array(
				'id'       => 'wp-mail-smtp-pro-banner',
				'plugin'   => 'wp-mail-smtp',
				'selector' => '#wp-mail-smtp-pro-banner',
				'label'    => 'WP Mail SMTP 顶部升级横幅',
			),
			array(
				'id'       => 'wp-mail-smtp-review',
				'plugin'   => 'wp-mail-smtp',
				'selector' => '.wp-mail-smtp-review-notice',
				'label'    => 'WP Mail SMTP 评分推广条',
			),
			array(
				'id'       => 'wpcode-notice-bar',
				'plugin'   => 'insert-headers-and-footers',
				'selector' => '#wpcode-notice-bar',
				'label'    => 'WPCode 顶部升级横幅',
			),
			array(
				'id'       => 'wpcode-pro-badge',
				'plugin'   => 'insert-headers-and-footers',
				'selector' => '.wpcode-pro-badge',
				'label'    => 'WPCode 付费升级徽章',
			),
			array(
				'id'       => 'seedprod-upgrade-bar',
				'plugin'   => 'coming-soon',
				'selector' => '#seedprod-header-temp',
				'label'    => 'SeedProd 顶部升级横幅',
			),
			array(
				'id'       => 'duplicator-pro-notice',
				'plugin'   => 'duplicator',
				'selector' => '.dup-pro-notice',
				'label'    => 'Duplicator 专业版推销条',
			),
			array(
				'id'       => 'duplicator-pro-banner',
				'plugin'   => 'duplicator',
				'selector' => '#dup-pro-banner',
				'label'    => 'Duplicator 专业版横幅',
			),
			array(
				'id'       => 'smash-balloon-sbi-review',
				'plugin'   => 'instagram-feed',
				'selector' => '.sbi-review-notice',
				'label'    => 'Smash Balloon Instagram 评分推广条',
			),
			array(
				'id'       => 'smash-balloon-cff-review',
				'plugin'   => 'custom-facebook-feed',
				'selector' => '.cff-review-notice',
				'label'    => 'Smash Balloon Facebook 评分推广条',
			),
			// Yoast / Newfold Digital / YITH.
			array(
				'id'       => 'yoast-license-promo',
				'plugin'   => 'wordpress-seo',
				'selector' => '.yst-license-notice',
				'label'    => 'Yoast SEO 高级版推销条',
			),
			array(
				'id'       => 'yoast-sidebar-upsell',
				'plugin'   => 'wordpress-seo',
				'selector' => '.yoast_premium_upsell',
				'label'    => 'Yoast SEO 侧栏升级广告',
			),
			array(
				'id'       => 'yoast-section-upsell',
				'plugin'   => 'wordpress-seo',
				'selector' => '.yoast-settings-section-upsell',
				'label'    => 'Yoast SEO 设置区推广卡',
			),
			array(
				'id'       => 'yoast-sidebar-container',
				'plugin'   => 'wordpress-seo',
				'selector' => '#sidebar-container.wpseo_content_cell',
				'label'    => 'Yoast SEO 右侧商业推广栏',
			),
			array(
				'id'       => 'yith-fw-banner',
				'plugin'   => 'yith',
				'selector' => '.yith-plugin-fw-banner',
				'label'    => 'YITH 框架推广横幅',
			),
			array(
				'id'       => 'newfold-notifications',
				'plugin'   => 'newfold',
				'selector' => '.newfold-notifications-wrapper',
				'label'    => 'Newfold 推广通知栏',
			),
			array(
				'id'       => 'newfold-notice-promo',
				'plugin'   => 'newfold',
				'selector' => '.nfd-notice-promo',
				'label'    => 'Newfold 促销横幅',
			),
			// Elementor.
			array(
				'id'       => 'elementor-extended-promo',
				'plugin'   => 'elementor',
				'selector' => '.e-notice--extended',
				'label'    => 'Elementor Pro 扩展推广条',
			),
			array(
				'id'       => 'elementor-promotion-notice',
				'plugin'   => 'elementor',
				'selector' => '.e-notice--promotion',
				'label'    => 'Elementor 商业促销横幅',
			),
			array(
				'id'       => 'elementor-go-pro-banner',
				'plugin'   => 'elementor',
				'selector' => '.e-admin-top-bar__secondary-area .e-admin-top-bar__bar-button--go-pro',
				'label'    => 'Elementor 顶栏升级按钮',
			),
			array(
				'id'       => 'elementor-message-promotion',
				'plugin'   => 'elementor',
				'selector' => '.elementor-message-promotion',
				'label'    => 'Elementor 升级推广消息条',
			),
			// Brainstorm Force (Astra / Spectra / CartFlows).
			array(
				'id'       => 'bsf-notice-promo',
				'plugin'   => 'bsf',
				'selector' => '.bsf-notice-promo',
				'label'    => 'Brainstorm Force 促销横幅',
			),
			array(
				'id'       => 'astra-promo-notice',
				'plugin'   => 'bsf',
				'selector' => '.astra-notice-wrapper.ast-promo',
				'label'    => 'Astra 商业推广通知',
			),
			array(
				'id'       => 'bsf-analytics-optin',
				'plugin'   => 'bsf',
				'selector' => '.bsf-analytics-optin-notice',
				'label'    => 'Brainstorm Force 遥测引导条',
			),
			// WPMU DEV (Smush / Forminator / Hummingbird).
			array(
				'id'       => 'smush-pro-upsell',
				'plugin'   => 'wp-smushit',
				'selector' => '#smush-box-pro-features',
				'label'    => 'Smush 高级版功能广告盒',
			),
			array(
				'id'       => 'wpmudev-cross-sell',
				'plugin'   => 'wpmudev',
				'selector' => '#sui-cross-sell-footer',
				'label'    => 'WPMU DEV 交叉推广页脚',
			),
			array(
				'id'       => 'wpmudev-notice-promo',
				'plugin'   => 'wpmudev',
				'selector' => '.wpmudev-notice-promo',
				'label'    => 'WPMU DEV 促销推广条',
			),
			array(
				'id'       => 'wpmudev-sui-upsell',
				'plugin'   => 'wpmudev',
				'selector' => '.sui-upsell-notice',
				'label'    => 'WPMU DEV 升级提示条',
			),
			// TeamUpdraft (UpdraftPlus / WP-Optimize / MetaSlider).
			array(
				'id'       => 'updraft-ad-container',
				'plugin'   => 'updraftplus',
				'selector' => '.updraft-ad-container',
				'label'    => 'UpdraftPlus 商业广告容器',
			),
			array(
				'id'       => 'updraft-central-notice',
				'plugin'   => 'updraftplus',
				'selector' => '#updraft-central-notice',
				'label'    => 'UpdraftCentral 推广通知',
			),
			array(
				'id'       => 'wpo-ad-container',
				'plugin'   => 'wp-optimize',
				'selector' => '.wpo-ad-container',
				'label'    => 'WP-Optimize 商业推广横幅',
			),
			array(
				'id'       => 'metaslider-optin',
				'plugin'   => 'ml-slider',
				'selector' => '#metaslider-optin-notice',
				'label'    => 'MetaSlider 推广订阅条',
			),
			// Other high-frequency foreign ad-nag plugins.
			array(
				'id'       => 'extendify-announcement',
				'plugin'   => 'extendify',
				'selector' => '#extendifysdk_announcement',
				'label'    => 'Extendify 推广横幅',
			),
			array(
				'id'       => 'jetpack-jitm-upgrade',
				'plugin'   => 'jetpack',
				'selector' => '.jitm-banner.is-upgrade-premium',
				'label'    => 'Jetpack 付费升级横幅',
			),
			array(
				'id'       => 'jetpack-jitm-card-upgrade',
				'plugin'   => 'jetpack',
				'selector' => '.jitm-card.is-upgrade-premium',
				'label'    => 'Jetpack 付费升级卡片',
			),
			array(
				'id'       => 'freemius-promo',
				'plugin'   => 'freemius',
				'selector' => '.fs-notice.promotion',
				'label'    => 'Freemius 通用促销横幅',
			),
			array(
				'id'       => 'neve-upsell',
				'plugin'   => 'neve',
				'selector' => '.neve-notice-upsell',
				'label'    => 'Neve 主题升级横幅',
			),
			array(
				'id'       => 'themeisle-sale-banner',
				'plugin'   => 'themeisle',
				'selector' => '.themeisle-sale-banner',
				'label'    => 'ThemeIsle 促销横幅',
			),
			array(
				'id'       => 'wp-rocket-imagify-upsell',
				'plugin'   => 'wp-rocket',
				'selector' => '.rocket-promo-banner',
				'label'    => 'WP Rocket 促销横幅',
			),
			array(
				'id'       => 'imagify-promo-banner',
				'plugin'   => 'imagify',
				'selector' => '.imagify-promo-banner',
				'label'    => 'Imagify 促销横幅',
			),
			array(
				'id'       => 'revslider-promo-notice',
				'plugin'   => 'revslider',
				'selector' => '.revslider-update-notice-wrap',
				'label'    => 'Slider Revolution 授权推广条',
			),
			array(
				'id'       => 'wpbakery-license-notice',
				'plugin'   => 'js_composer',
				'selector' => '.vc_license-activation-notice',
				'label'    => 'WPBakery 授权激活横幅',
			),
			array(
				'id'       => 'rsssl-pro-upsell',
				'plugin'   => 'really-simple-ssl',
				'selector' => '.rsssl-pro-upsell',
				'label'    => 'Really Simple SSL 专业版推广条',
			),
			array(
				'id'       => 'shortpixel-notice-promo',
				'plugin'   => 'shortpixel-image-optimiser',
				'selector' => '.shortpixel-notice-promo',
				'label'    => 'ShortPixel 促销横幅',
			),
			array(
				'id'       => 'rank-math-review-promo',
				'plugin'   => 'seo-by-rank-math',
				'selector' => '.rank-math-review-notice',
				'label'    => 'Rank Math 评分与升级提示',
			),
		);
	}
}
