<?php
/**
 * Deterministic L0 read-only plan recommender for `wpcy/recommend-plan`.
 *
 * Generates concise configuration diffs and 2–4 on-demand plugins for
 * `auto`, `domestic_corp`, `crossborder_shop`, `minimal_blog`, and `multisite_network`.
 * Automatically strips WenPai/Weixiaoduo commercial promos when OEM `hide_links` is active.
 *
 * @package WenPai\ChinaYes\Agent
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Agent;

use WenPai\ChinaYes\Config\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deterministic recommendation builder based solely on structured site profile signals.
 */
final class PlanRecommender {

	public const GOALS = array(
		'auto',
		'domestic_corp',
		'crossborder_shop',
		'minimal_blog',
		'multisite_network',
	);

	/**
	 * Build a structured recommendation plan for the given goal.
	 *
	 * @param string                    $goal         One of `GOALS`.
	 * @param Repository|null           $repository   Optional settings repository.
	 * @param array<string, mixed>|null $profile Optional prebuilt site profile (for tests).
	 * @return array<string, mixed>
	 */
	public static function recommend( string $goal = 'auto', ?Repository $repository = null, ?array $profile = null ): array {
		$norm_goal = in_array( $goal, self::GOALS, true ) ? $goal : 'auto';
		$snap      = is_array( $profile ) ? $profile : SiteProfileBuilder::build( $repository );
		$resolved  = self::resolve_goal( $norm_goal, $snap );
		$hide_eco  = ! empty( $snap['oem']['hide_links'] );

		$settings_diff        = self::build_settings_diff( $resolved, $snap );
		$recommended_plugins  = $hide_eco ? array() : self::build_recommended_plugins( $resolved, $snap );
		$recommended_services = self::build_recommended_services( $resolved, $snap, $hide_eco );
		$risk_level           = array() !== $recommended_plugins ? 'L2' : 'L1';

		$plan = array(
			'goal'                 => $norm_goal,
			'resolved_goal'        => $resolved,
			'oem_filtered'         => $hide_eco,
			'risk_level'           => $risk_level,
			'summary'              => self::goal_summary( $resolved, $hide_eco ),
			'settings_diff'        => $settings_diff,
			'recommended_plugins'  => $recommended_plugins,
			'recommended_services' => $recommended_services,
		);

		AgentAuditLog::record(
			'recommend_plan',
			'ok',
			'L0',
			sprintf( '生成「%s」方案（%s）', $resolved, $hide_eco ? '白标过滤商业项' : '标准建议' ),
			array(
				'goal'         => $resolved,
				'plugin_count' => count( $recommended_plugins ),
				'risk_level'   => $risk_level,
			)
		);

		return $plan;
	}

	/**
	 * Resolve `auto` to a concrete goal using deterministic profile signals.
	 *
	 * @param string               $goal    Normalized requested goal.
	 * @param array<string, mixed> $profile Site profile snapshot.
	 */
	private static function resolve_goal( string $goal, array $profile ): string {
		if ( 'auto' !== $goal ) {
			return $goal;
		}
		if ( ! empty( $profile['is_multisite'] ) ) {
			return 'multisite_network';
		}
		$wc   = ! empty( $profile['symptoms']['woocommerce_active'] );
		$prof = (string) ( $profile['acceleration']['profile'] ?? 'domestic' );
		if ( $wc && 'crossborder' === $prof ) {
			return 'crossborder_shop';
		}
		if ( 'minimal' === (string) ( $profile['ui_mode'] ?? 'standard' ) ) {
			return 'minimal_blog';
		}
		return 'domestic_corp';
	}

	/**
	 * Compute minimal deterministic configuration diff for the resolved goal.
	 *
	 * @param string               $resolved Concrete goal.
	 * @param array<string, mixed> $profile  Site profile snapshot.
	 * @return array<string, mixed>
	 */
	private static function build_settings_diff( string $resolved, array $profile ): array {
		$ad_count = (int) ( $profile['symptoms']['ad_heavy_plugin_count'] ?? 0 );

		switch ( $resolved ) {
			case 'crossborder_shop':
				return array(
					'profile'      => 'crossborder',
					'connectivity' => array(
						'wordpress_org' => 'auto',
						'public_assets' => array( 'scope' => 'admin' ),
						'avatar'        => 'cravatar_global',
						'captcha'       => 'recaptcha_net',
						'woocommerce'   => array(
							'payment_bypass'    => true,
							'geoip_accel'       => true,
							'block_admin_noise' => false,
						),
					),
					'admin'        => array(
						'hide_promo' => $ad_count > 0 ? true : (bool) ( $profile['acceleration']['hide_promo'] ?? true ),
					),
				);

			case 'minimal_blog':
				return array(
					'profile'      => 'domestic',
					'connectivity' => array(
						'wordpress_org'   => 'auto',
						'public_assets'   => array( 'scope' => 'both' ),
						'avatar'          => 'cravatar_cn',
						'heartbeat'       => 'on',
						'dashboard_feeds' => 'block',
					),
					'admin'        => array(
						'ui_mode'    => 'minimal',
						'hide_promo' => true,
					),
				);

			case 'multisite_network':
				return array(
					'profile'      => 'domestic',
					'connectivity' => array(
						'wordpress_org' => 'auto',
						'public_assets' => array( 'scope' => 'both' ),
						'avatar'        => 'cravatar_cn',
					),
					'admin'        => array(
						'hide_promo' => true,
					),
				);

			case 'domestic_corp':
			default:
				return array(
					'profile'      => 'domestic',
					'connectivity' => array(
						'wordpress_org'   => 'auto',
						'public_assets'   => array( 'scope' => 'both' ),
						'avatar'          => 'cravatar_cn',
						'captcha'         => 'recaptcha_net',
						'heartbeat'       => 'on',
						'dashboard_feeds' => 'block',
					),
					'admin'        => array(
						'hide_promo' => true,
					),
				);
		}
	}

	/**
	 * Recommend 2–4 on-demand official plugins (omitted when already installed or OEM hidden).
	 *
	 * @param string               $resolved Concrete goal.
	 * @param array<string, mixed> $profile  Site profile snapshot.
	 * @return list<array{slug: string, reason: string, risk_level: string}>
	 */
	private static function build_recommended_plugins( string $resolved, array $profile ): array {
		$installed = isset( $profile['wenpai_suite']['installed_slugs'] ) && is_array( $profile['wenpai_suite']['installed_slugs'] )
			? $profile['wenpai_suite']['installed_slugs']
			: array();
		$smtp_ok   = ! empty( $profile['symptoms']['smtp_configured'] );
		$wc_on     = ! empty( $profile['symptoms']['woocommerce_active'] );

		$candidates = array();
		if ( 'crossborder_shop' === $resolved ) {
			$candidates = array(
				array(
					'slug'   => 'wpslug',
					'reason' => '自动将商品与文章中文标题转为规范英文别名，便于海外检索收录。',
				),
				array(
					'slug'   => 'wp-chinese-converter',
					'reason' => '提供简繁体自动转换能力，服务港澳台及海外中文买家。',
				),
				array(
					'slug'   => 'feimail-smtp',
					'reason' => '保障订单确认、发货与找回密码邮件稳定送达。',
				),
			);
		} elseif ( 'minimal_blog' === $resolved ) {
			$candidates = array(
				array(
					'slug'   => 'wpavatar',
					'reason' => '加速评论区头像并支持首字头像与本地缓存。',
				),
				array(
					'slug'   => 'wpslug',
					'reason' => '文章发布时自动生成简洁英文固定链接。',
				),
			);
		} elseif ( 'multisite_network' === $resolved ) {
			$candidates = array(
				array(
					'slug'   => 'wp-multisite-dashboard',
					'reason' => '在网络后台集中巡检子站点状态并批量管理插件与主题。',
				),
				array(
					'slug'   => 'wpbee',
					'reason' => '接入多站点集中编排与远程健康巡检能力。',
				),
				array(
					'slug'   => 'wpbridge',
					'reason' => '统一接管全网文派生态更新通道与目录。',
				),
			);
		} else {
			$candidates = array(
				array(
					'slug'   => 'wpavatar',
					'reason' => '提供国内低延迟头像与本地缓存，提升企业站评论与后台加载体验。',
				),
				array(
					'slug'   => 'wpslug',
					'reason' => '自动转换中文标题与媒体文件名，改善链接规范度。',
				),
				array(
					'slug'   => 'wpicp',
					'reason' => '规范展示工信部 ICP 与公安联网备案标识。',
				),
			);
		}

		if ( $wc_on && ! $smtp_ok ) {
			$has_smtp = false;
			foreach ( $candidates as $item ) {
				if ( 'feimail-smtp' === $item['slug'] ) {
					$has_smtp = true;
					break;
				}
			}
			if ( ! $has_smtp ) {
				$candidates[] = array(
					'slug'   => 'feimail-smtp',
					'reason' => '检测到已启用 WooCommerce 且未配置独立 SMTP，建议补充事务发信通道。',
				);
			}
		}

		$out = array();
		foreach ( $candidates as $cand ) {
			if ( in_array( $cand['slug'], $installed, true ) ) {
				continue;
			}
			$out[] = array(
				'slug'       => $cand['slug'],
				'reason'     => $cand['reason'],
				'risk_level' => 'L2',
			);
			if ( count( $out ) >= 4 ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Build lightweight structured `recommended_services` reminders for MCP / Agent consumers.
	 *
	 * @param string               $resolved Concrete goal.
	 * @param array<string, mixed> $profile  Site profile snapshot.
	 * @param bool                 $hide_eco Whether OEM white-label hides WenPai/Weixiaoduo promos.
	 * @return list<array{id: string, reason: string, action: string}>
	 */
	private static function build_recommended_services( string $resolved, array $profile, bool $hide_eco ): array {
		$items    = array();
		$ad_count = (int) ( $profile['symptoms']['ad_heavy_plugin_count'] ?? 0 );
		$hide_on  = ! empty( $profile['acceleration']['hide_promo'] );

		if ( $ad_count > 0 && ! $hide_on ) {
			$items[] = array(
				'id'     => 'promo_adblock',
				'reason' => sprintf( '检测到 %d 款高频推广条插件，建议开启后台纯 CSS 去广告。', $ad_count ),
				'action' => 'enable_hide_promo',
			);
		}

		if ( $hide_eco ) {
			return $items;
		}

		if ( ! empty( $profile['symptoms']['woocommerce_active'] ) && empty( $profile['symptoms']['smtp_configured'] ) ) {
			$items[] = array(
				'id'     => 'feimail_smtp',
				'reason' => 'WooCommerce 商城尚未检测到独立 SMTP 通道，可询问站长是否安装菲邮 SMTP。',
				'action' => 'suggest_install_feimail_smtp',
			);
		}

		if ( 'multisite_network' === $resolved && ! empty( $profile['is_multisite'] ) ) {
			$items[] = array(
				'id'     => 'multisite_dashboard',
				'reason' => '当前为多站点网络，可了解文派多站点仪表盘集中巡检方案。',
				'action' => 'suggest_multisite_dashboard',
			);
		}

		return $items;
	}

	/**
	 * Single-sentence explanation for the resolved goal.
	 *
	 * @param string $resolved Concrete goal.
	 * @param bool   $hide_eco OEM links hidden flag.
	 */
	private static function goal_summary( string $resolved, bool $hide_eco ): string {
		$map  = array(
			'domestic_corp'     => '按国内企业站策略启用全量国内加速、后台减噪与常用配套建议。',
			'crossborder_shop'  => '按跨境商城策略保留海外访客直连与支付网关保护，仅加速运营后台。',
			'minimal_blog'      => '按极简博客策略保留核心加速并切换为三标签极简界面。',
			'multisite_network' => '按多站点网络策略统一全网镜像与静态资源加速配置。',
		);
		$base = $map[ $resolved ] ?? $map['domestic_corp'];
		return $hide_eco ? $base . '（已按 OEM 白标策略省略第三方生态推荐。）' : $base;
	}
}
