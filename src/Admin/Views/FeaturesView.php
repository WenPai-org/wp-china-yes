<?php
/**
 * WPCY Features screen and feature module detail views (`?page=wpcy-features`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\MaintenanceModule;
use WenPai\ChinaYes\Admin\NoticeControl\NoticeCenter;
use WenPai\ChinaYes\Admin\NoticeControl\PromoRules;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Agent\AgentAbilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPCY Features screen and feature module detail views (`?page=wpcy-features`).
 */
final class FeaturesView {
	use FeaturesViewDetailsTrait;


	/**
	 * Features screen (`?page=wpcy-features`): built-in governance & delivery modules.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are locked.
	 */
	public static function render( array $settings, bool $locked = false ): void {
		$locked = $locked || UiMode::is_soft_locked( $settings );
		$module = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( (string) $_GET['module'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only module routing.
		if ( 'locale' === $module ) {
			self::render_feature_locale( $settings, $locked );
			return;
		}
		if ( 'news' === $module ) {
			self::render_feature_news( $settings, $locked );
			return;
		}
		if ( 'outbound' === $module ) {
			OutboundView::render( $locked );
			return;
		}
		if ( 'noise' === $module ) {
			self::render_feature_noise( $settings, $locked );
			return;
		}
		if ( 'whitelabel' === $module ) {
			WhiteLabelView::render( $settings, $locked );
			return;
		}

		$conn          = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$locale_follow = ! isset( $conn['admin_locale_follow'] ) || (bool) $conn['admin_locale_follow'];
		$heartbeat     = 'on' === (string) ( $conn['heartbeat'] ?? 'off' );
		$feeds         = 'block' === (string) ( $conn['dashboard_feeds'] ?? 'allow' );
		$notice_ctrl   = ! isset( $settings['modules']['notice_control'] ) || (bool) $settings['modules']['notice_control'];
		$hide_promo    = ! isset( $settings['admin']['hide_promo'] ) || (bool) $settings['admin']['hide_promo'];
		$ad_detected   = PromoRules::detect_active_ad_plugins();
		$noise_on      = $heartbeat || $feeds || $notice_ctrl || $hide_promo;
		$bl_raw        = isset( $settings['modules']['site_blocklist'] ) && is_array( $settings['modules']['site_blocklist'] ) ? $settings['modules']['site_blocklist'] : array();
		$bl_on         = ! empty( $bl_raw['enabled'] );
		$bl_count      = isset( $bl_raw['hosts'] ) && is_array( $bl_raw['hosts'] ) ? count( $bl_raw['hosts'] ) : 0;
		$wl            = WhiteLabel::resolve( $settings );

		\Wenpai_Admin_Shell::page_head(
			__( '功能', 'wp-china-yes' )
		);

		$maint_on      = MaintenanceModule::is_enabled();
		$mode_state    = UiMode::resolve( $settings );
		$mode_label    = UiMode::mode_label( $mode_state['mode'] );
		$ability_count = AgentAbilities::registered_count();
		$ability_ready = $ability_count > 0;
		$news_enabled  = ! isset( $settings['admin']['news_enabled'] ) || (bool) $settings['admin']['news_enabled'];

		$modules = array(
			array(
				'id'         => 'locale',
				'icon'       => 'map',
				'title'      => __( '前后台语言分离', 'wp-china-yes' ),
				'desc'       => __( '前台保持访客语言，管理后台跟随当前管理员语言。', 'wp-china-yes' ),
				'active'     => $locale_follow,
				'pill'       => $locale_follow ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'pill_state' => $locale_follow ? 'ok' : 'mute',
				'metric'     => $locale_follow ? __( '跟随管理员语言', 'wp-china-yes' ) : __( '前后台同一语言', 'wp-china-yes' ),
				'url'        => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'locale' ) ),
				'toggle'     => 'admin_locale_follow',
			),
			array(
				'id'         => 'noise',
				'icon'       => 'settings',
				'title'      => __( '后台减噪与通知治理', 'wp-china-yes' ),
				'desc'       => __( '收纳非关键通知、隐藏营销横幅并减少后台慢请求。', 'wp-china-yes' ),
				'active'     => $noise_on,
				'pill'       => $noise_on ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'pill_state' => $noise_on ? 'ok' : 'mute',
				'metric'     => ( $hide_promo && $ad_detected['plugin_count'] >= 1 )
					? PromoRules::matched_summary_message( $ad_detected )
					: ( ( $notice_ctrl || $hide_promo )
						? __( '通知收纳已生效', 'wp-china-yes' )
						: __( '按需开启减噪', 'wp-china-yes' ) ),
				'url'        => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'noise' ) ),
			),
			array(
				'id'         => 'news',
				'icon'       => 'feedback',
				'brand'      => $wl['enabled'] ? '' : 'wptea',
				'title'      => __( '资讯与公告源', 'wp-china-yes' ),
				'desc'       => $wl['enabled']
					? __( '在概览与仪表盘展示站点维护通知与自定义公告源。', 'wp-china-yes' )
					: __( '订阅中文社区动态与维护通知，白标可换自有源。', 'wp-china-yes' ),
				'active'     => $news_enabled,
				'pill'       => $news_enabled ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'pill_state' => $news_enabled ? 'ok' : 'mute',
				'metric'     => ! $news_enabled
					? __( '已关闭公告推送', 'wp-china-yes' )
					: ( ( $wl['enabled'] && '' !== $wl['news_feed_url'] )
						? __( '白标自定义公告源', 'wp-china-yes' )
						: ( $wl['enabled'] ? __( '支持接入自有公告源', 'wp-china-yes' ) : __( '默认源来自文派茶馆', 'wp-china-yes' ) ) ),
				'url'        => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'news' ) ),
				'toggle'     => 'admin_news_enabled',
			),
			array(
				'id'         => 'outbound',
				'icon'       => 'info',
				'title'      => __( '外链治理', 'wp-china-yes' ),
				'desc'       => __( '按域名阻断慢请求，支持实时检测外部网址连接策略。', 'wp-china-yes' ),
				'active'     => $bl_on,
				'pill'       => $bl_on ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'pill_state' => $bl_on ? 'ok' : 'mute',
				'metric'     => $bl_count > 0
					? sprintf( /* translators: %d: host count */ __( '已设 %d 个拦截域名', 'wp-china-yes' ), $bl_count )
					: __( '核心白名单生效中', 'wp-china-yes' ),
				'url'        => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'outbound' ) ),
			),
			array(
				'id'         => 'maintenance',
				'icon'       => 'shield-check',
				'title'      => __( '站点维护模式', 'wp-china-yes' ),
				'desc'       => __( '开启前台 HTTP 503 维护公告页，管理员与后台登录始终保持可用。', 'wp-china-yes' ),
				'active'     => $maint_on,
				'pill'       => $maint_on ? __( '维护中', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'pill_state' => $maint_on ? 'warn' : 'mute',
				'metric'     => $maint_on
					? __( '前台维护中（管理员可访问）', 'wp-china-yes' )
					: __( '前台正常访问', 'wp-china-yes' ),
				'url'        => KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => 'tools' ) ),
				'btn'        => __( '管理', 'wp-china-yes' ),
			),
			array(
				'id'         => 'agent',
				'icon'       => 'sparkle',
				'title'      => __( 'AI 协同与 Agent 模式', 'wp-china-yes' ),
				'desc'       => __( '开放 WordPress Abilities 接口，支持 Agent 软锁定、变更审计日志与快照回滚。', 'wp-china-yes' ),
				'active'     => $ability_ready,
				'pill'       => ! $ability_ready
					? __( '需 WP 7.0+', 'wp-china-yes' )
					: ( UiMode::MODE_AGENT === $mode_state['mode']
						? __( 'Agent 模式', 'wp-china-yes' )
						: __( '已就绪', 'wp-china-yes' ) ),
				'pill_state' => $ability_ready ? 'ok' : 'mute',
				'metric'     => $ability_ready
					? sprintf(
						/* translators: 1: abilities count, 2: current mode label */
						__( '已注册 %1$d 项能力 · 当前：%2$s', 'wp-china-yes' ),
						$ability_count,
						$mode_label
					)
					: sprintf(
						/* translators: %s: current mode label */
						__( '需 WP 7.0+ Abilities · 当前：%s', 'wp-china-yes' ),
						$mode_label
					),
				'url'        => KitUi::page_url( 'wpcy-connect' ) . '#wpcy-ui-prefs',
				'btn'        => __( '管理', 'wp-china-yes' ),
			),
		);

		/**
		 * Filters the built-in feature module cards rendered on the WPCY Features screen (`wpcy-features`).
		 *
		 * @since 4.1.0
		 *
		 * @param list<array<string, mixed>> $modules  Ordered list of built-in feature module descriptors.
		 * @param array<string, mixed>       $settings Current WPCY settings snapshot.
		 */
		$filtered_modules = function_exists( 'apply_filters' )
			? apply_filters( 'wpcy_feature_modules', $modules, $settings )
			: $modules;
		if ( is_array( $filtered_modules ) ) {
			$modules = array_values( array_filter( $filtered_modules, 'is_array' ) );
		}

		echo '<div class="wenpai-stack" data-wpcy-screen="features">';
		AgentViewHelpers::render_agent_lock_banner( $settings );

		if ( ! $hide_promo && $ad_detected['plugin_count'] >= 1 ) {
			\Wenpai_Admin_UI::next(
				array(
					'state'   => 'warn',
					'icon'    => 'shield-check',
					'title'   => __( '检测到含高频推广条的第三方插件', 'wp-china-yes' ),
					'desc'    => PromoRules::advisory_message( $ad_detected ),
					'attrs'   => array( 'data-wpcy-adblock-prompt' => '1' ),
					'actions' => $locked
						? array()
						: array(
							array(
								'label'   => __( '开启去广告', 'wp-china-yes' ),
								'type'    => 'button',
								'variant' => 'primary',
								'attrs'   => array( 'data-wpcy-enable-hide-promo' => '1' ),
							),
						),
				)
			);
		}

		if ( ! empty( $modules ) ) {
			$grid_items = array();
			foreach ( $modules as $mod ) {
				$mod_id        = isset( $mod['id'] ) && is_string( $mod['id'] ) ? $mod['id'] : '';
				$mod_title     = isset( $mod['title'] ) && is_string( $mod['title'] ) ? $mod['title'] : '';
				$mod_desc      = isset( $mod['desc'] ) && is_string( $mod['desc'] ) ? $mod['desc'] : '';
				$mod_icon      = isset( $mod['icon'] ) && is_string( $mod['icon'] ) ? $mod['icon'] : 'settings';
				$mod_url       = isset( $mod['url'] ) && is_string( $mod['url'] ) ? $mod['url'] : '';
				$mod_metric    = isset( $mod['metric'] ) && is_string( $mod['metric'] ) ? $mod['metric'] : '';
				$mod_pill      = isset( $mod['pill'] ) && is_string( $mod['pill'] ) ? $mod['pill'] : __( '已开启', 'wp-china-yes' );
				$mod_pill_st   = isset( $mod['pill_state'] ) && is_string( $mod['pill_state'] )
					? $mod['pill_state']
					: ( ! empty( $mod['active'] ) ? 'ok' : 'mute' );
				$mod_btn       = isset( $mod['btn'] ) && is_string( $mod['btn'] ) && '' !== $mod['btn']
					? $mod['btn']
					: __( '配置', 'wp-china-yes' );
				$ctl_html      = ! empty( $mod['toggle'] ) && is_string( $mod['toggle'] )
					? KitUi::switch_control( $mod['toggle'], ! empty( $mod['active'] ), $locked, array( 'data-wpcy-instant' => '1' ), false )
					: \Wenpai_Admin_UI::pill_html(
						array(
							'text'  => $mod_pill,
							'state' => $mod_pill_st,
						)
					);
				$mod_brand_svg = ! empty( $mod['brand'] ) && is_string( $mod['brand'] )
					? BrandIcons::ui_svg( $mod['brand'], 'wpcy-brand-svg wpcy-brand-svg--card' )
					: '';
				$grid_items[]  = array(
					'title'          => $mod_title,
					'desc'           => $mod_desc,
					'icon'           => $mod_icon,
					'icon_html'      => $mod_brand_svg,
					'tone'           => '',
					'control_html'   => $ctl_html,
					'status'         => $mod_metric,
					'action_label'   => $mod_btn,
					'action_url'     => $mod_url,
					'action_variant' => 'ghost',
					'attrs'          => array( 'data-wpcy-core-card' => $mod_id ),
				);
			}
			\Wenpai_Admin_UI::module_grid( array( 'items' => $grid_items ) );
		}

		// Dedicated commercial agency delivery card below the symmetric built-in feature grid.
		$oem_entitled = ! empty( $wl['entitled'] );
		$oem_active   = ! empty( $wl['enabled'] );
		$oem_pill     = ! $oem_entitled
			? __( '需授权', 'wp-china-yes' )
			: ( ! empty( $wl['locked'] ) ? __( '常量锁定', 'wp-china-yes' ) : ( $oem_active ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ) ) );
		$oem_desc     = $oem_active && '' !== $wl['brand_name']
			? sprintf( /* translators: %s: brand name */ __( '当前品牌：%s · 全站配套组件已同步自有品牌、图标风格与支持入口。', 'wp-china-yes' ), $wl['brand_name'] )
			: __( '统一替换品牌名、图标风格、反馈/文档链接、作者信息与代理商入口。', 'wp-china-yes' );
		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '商业白标与机构交付', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array( 'data-wpcy-oem-card' => '1' ),
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'sparkle',
				'state'        => $oem_active ? 'ok' : '',
				'title'        => __( '建站机构 OEM', 'wp-china-yes' ),
				'desc'         => $oem_desc,
				'pill'         => array(
					'text'  => $oem_pill,
					'state' => $oem_active ? 'ok' : 'mute',
				),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => ! $oem_entitled ? __( '查看白标项', 'wp-china-yes' ) : __( '配置', 'wp-china-yes' ),
						'href'    => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'whitelabel' ) ),
						'variant' => ! $oem_entitled ? 'secondary' : 'ghost',
						'size'    => 'sm',
					)
				),
			)
		);
		\Wenpai_Admin_UI::card_close();
		echo '</div>';
	}

	/**
	 * Feature module detail: News & Announcements Feed (`?page=wpcy-features&module=news`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are locked.
	 */
	private static function render_feature_news( array $settings, bool $locked ): void {
		$back_url  = KitUi::page_url( 'wpcy-features' );
		$wl        = WhiteLabel::resolve( $settings );
		$wl_locked = $locked || $wl['locked'] || ! $wl['entitled'];
		$wl_url    = KitUi::page_url( 'wpcy-features', false, array( 'module' => 'whitelabel' ) );

		$aside_html = '';
		if ( ! $wl_locked ) {
			$aside_html = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '保存新闻源', 'wp-china-yes' ),
					'type'    => 'submit',
					'variant' => 'primary',
					'form'    => 'wpcy-settings-form',
				)
			);
		}

		\Wenpai_Admin_Shell::subpage_head(
			array(
				'title'      => __( '资讯与公告源', 'wp-china-yes' ),
				'back_url'   => $back_url,
				'back_label' => __( '返回功能列表', 'wp-china-yes' ),
				'lede'       => '',
				'aside_html' => $aside_html,
			)
		);
		echo '<div class="wenpai-stack" data-wpcy-screen="feature-news">';
		\Wenpai_Admin_UI::card_open(
			array(
				'title' => $wl['enabled'] ? __( '站内公告与维护通知', 'wp-china-yes' ) : __( '文派茶馆与官方通知', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		$news_enabled   = ! isset( $settings['admin']['news_enabled'] ) || (bool) $settings['admin']['news_enabled'];
		$news_brand_svg = $wl['enabled']
			? ''
			: BrandIcons::ui_svg( 'wptea', 'wpcy-brand-svg wpcy-brand-svg--row' );
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'feedback',
				'icon_html'    => $news_brand_svg,
				'state'        => $news_enabled ? 'ok' : 'mute',
				'title'        => __( '启用资讯与公告推送', 'wp-china-yes' ),
				'desc'         => $wl['enabled']
					? __( '每日自动同步一次公告动态，默认显示 5 条，超出可下拉滑动查看。', 'wp-china-yes' )
					: __( '每日同步一次文派茶馆动态，默认显示 5 条，超出可下拉滑动查看。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => $news_enabled ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
					'state' => $news_enabled ? 'ok' : 'mute',
				),
				'control_html' => KitUi::toggle_control( 'admin_news_enabled', $news_enabled, $locked ),
			)
		);
		\Wenpai_Admin_UI::card_close();

		if ( ! $wl['entitled'] ) {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '自有品牌新闻源', 'wp-china-yes' ),
					'tile'  => false,
				)
			);
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => 'sparkle',
					'title'        => __( '自定义公告推送接口', 'wp-china-yes' ),
					'desc'         => __( '开通白标授权后，可将默认资讯源替换为团队自有的客户公告地址。', 'wp-china-yes' ),
					'pill'         => array(
						'text'  => __( '需授权', 'wp-china-yes' ),
						'state' => 'mute',
					),
					'control_html' => \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '查看建站机构 OEM', 'wp-china-yes' ),
							'href'    => $wl_url,
							'variant' => 'secondary',
							'size'    => 'sm',
						)
					),
				)
			);
			\Wenpai_Admin_UI::card_close();
		} else {
			echo '<form id="wpcy-settings-form" class="wenpai-stack" data-wpcy-network="0">';
			$profile   = (string) ( $settings['profile'] ?? 'domestic' );
			$conn      = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
			$mirror    = KitUi::conn_mirror( $conn );
			$avatar    = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
			$scope     = KitUi::conn_scope( $settings, $conn );
			$heartbeat = 'on' === (string) ( $conn['heartbeat'] ?? 'off' );
			$feeds     = 'block' === (string) ( $conn['dashboard_feeds'] ?? 'allow' );
			echo '<input type="hidden" name="profile" value="' . esc_attr( $profile ) . '">';
			echo '<input type="hidden" name="wporg_mirror" value="' . esc_attr( $mirror ) . '">';
			echo '<input type="hidden" name="public_assets_scope" value="' . esc_attr( $scope ) . '">';
			echo '<input type="hidden" name="avatar_source" value="' . esc_attr( $avatar ) . '">';
			if ( $heartbeat ) {
				echo '<input type="hidden" name="heartbeat" value="1">';
			}
			if ( $feeds ) {
				echo '<input type="hidden" name="dashboard_feeds" value="1">';
			}
			if ( ! $wl_locked ) {
				echo '<input type="hidden" name="wl_enabled" value="' . ( $wl['enabled'] ? '1' : '0' ) . '">';
				echo '<input type="hidden" name="wl_brand_name" value="' . esc_attr( $wl['brand_name'] ) . '">';
				echo '<input type="hidden" name="wl_help_url" value="' . esc_attr( $wl['help_url'] ) . '">';
				echo '<input type="hidden" name="wl_feedback_url" value="' . esc_attr( $wl['feedback_url'] ) . '">';
				echo '<input type="hidden" name="wl_docs_url" value="' . esc_attr( $wl['docs_url'] ) . '">';
				echo '<input type="hidden" name="wl_logo_url" value="' . esc_attr( $wl['logo_url'] ) . '">';
				if ( $wl['hide_logo'] ) {
					echo '<input type="hidden" name="wl_hide_logo" value="1">';
				}
				if ( $wl['hide_links'] ) {
					echo '<input type="hidden" name="wl_hide_links" value="1">';
				}
				if ( $wl['promo_hidden'] ) {
					echo '<input type="hidden" name="wl_promo_hidden" value="1">';
				}
				echo '<input type="hidden" name="wl_promo_badge" value="' . esc_attr( $wl['promo_badge'] ) . '">';
				echo '<input type="hidden" name="wl_promo_title" value="' . esc_attr( $wl['promo_title'] ) . '">';
				echo '<input type="hidden" name="wl_promo_desc" value="' . esc_attr( $wl['promo_desc'] ) . '">';
				echo '<input type="hidden" name="wl_promo_cta_label" value="' . esc_attr( $wl['promo_cta_label'] ) . '">';
				echo '<input type="hidden" name="wl_promo_cta_url" value="' . esc_attr( $wl['promo_cta_url'] ) . '">';
				if ( ! empty( $wl['studio_mode'] ) ) {
					echo '<input type="hidden" name="wl_studio_mode" value="1">';
				}
				echo '<input type="hidden" name="wl_workspace_name" value="' . esc_attr( $wl['workspace_name'] ) . '">';
				echo '<input type="hidden" name="wl_workspace_url" value="' . esc_attr( $wl['workspace_url'] ) . '">';
				echo '<input type="hidden" name="wl_status_page_url" value="' . esc_attr( $wl['status_page_url'] ) . '">';
				echo '<input type="hidden" name="wl_ticket_url" value="' . esc_attr( $wl['ticket_url'] ) . '">';
				echo '<input type="hidden" name="wl_icon_style" value="' . esc_attr( $wl['icon_style'] ) . '">';
				echo '<input type="hidden" name="wl_author_name" value="' . esc_attr( $wl['author_name'] ) . '">';
				echo '<input type="hidden" name="wl_author_uri" value="' . esc_attr( $wl['author_uri'] ) . '">';
				if ( ! empty( $wl['agency_mode'] ) ) {
					echo '<input type="hidden" name="wl_agency_mode" value="1">';
				}
				echo '<input type="hidden" name="wl_agency_key" value="' . esc_attr( $wl['agency_key'] ) . '">';
			}

			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '自有品牌新闻源', 'wp-china-yes' ),
					'tile'  => false,
				)
			);
			// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside field_row_input.
			echo KitUi::field_row_input(
				'wl_news_feed_url',
				'url',
				__( '自定义新闻源地址', 'wp-china-yes' ),
				__( '需返回包含标题、链接与摘要的 HTTPS 公告列表；留空保持默认源。', 'wp-china-yes' ),
				$wl['news_feed_url'],
				__( '输入公告接口 HTTPS 地址', 'wp-china-yes' ),
				300,
				$wl_locked
			);
			// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
			\Wenpai_Admin_UI::card_close();
			if ( ! $wl_locked ) {
				\Wenpai_Admin_UI::savebar(
					array(
						'submit_label' => __( '保存新闻源', 'wp-china-yes' ),
					)
				);
			}
			echo '</form>';
		}
		echo '</div>';
	}
}
