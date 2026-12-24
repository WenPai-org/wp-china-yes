<?php
/**
 * WPCY Features screen and feature module detail views (`?page=wpcy-features`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\NoticeControl\NoticeCenter;
use WenPai\ChinaYes\Admin\NoticeControl\PromoRules;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;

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

		$modules = array(
			array(
				'id'     => 'locale',
				'icon'   => 'map',
				'title'  => __( '前后台语言分离', 'wp-china-yes' ),
				'desc'   => __( '前台保持访客语言，管理后台跟随当前管理员语言。', 'wp-china-yes' ),
				'active' => $locale_follow,
				'pill'   => $locale_follow ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'metric' => $locale_follow ? __( '跟随管理员语言', 'wp-china-yes' ) : __( '前后台同一语言', 'wp-china-yes' ),
				'url'    => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'locale' ) ),
				'toggle' => 'admin_locale_follow',
			),
			array(
				'id'     => 'noise',
				'icon'   => 'settings',
				'title'  => __( '后台减噪与通知治理', 'wp-china-yes' ),
				'desc'   => __( '收纳非关键通知、隐藏营销横幅并减少后台慢请求。', 'wp-china-yes' ),
				'active' => $noise_on,
				'pill'   => $noise_on ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'metric' => ( $hide_promo && $ad_detected['plugin_count'] >= 1 )
					? PromoRules::matched_summary_message( $ad_detected )
					: ( ( $notice_ctrl || $hide_promo )
						? __( '通知收纳已生效', 'wp-china-yes' )
						: __( '按需开启减噪', 'wp-china-yes' ) ),
				'url'    => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'noise' ) ),
			),
			array(
				'id'     => 'news',
				'icon'   => 'feedback',
				'brand'  => ( $wl['enabled'] && '' !== $wl['news_feed_url'] ) ? '' : 'wptea',
				'title'  => __( '资讯与公告源', 'wp-china-yes' ),
				'desc'   => __( '订阅中文社区动态与维护通知，白标可换自有源。', 'wp-china-yes' ),
				'active' => true,
				'pill'   => __( '已开启', 'wp-china-yes' ),
				'metric' => ( $wl['enabled'] && '' !== $wl['news_feed_url'] )
					? __( '白标自定义公告源', 'wp-china-yes' )
					: __( '默认源来自 WPTEA', 'wp-china-yes' ),
				'url'    => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'news' ) ),
			),
			array(
				'id'     => 'outbound',
				'icon'   => 'info',
				'title'  => __( '外链治理', 'wp-china-yes' ),
				'desc'   => __( '按域名阻断慢请求，支持实时检测外部网址连接策略。', 'wp-china-yes' ),
				'active' => $bl_on,
				'pill'   => $bl_on ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
				'metric' => $bl_count > 0
					? sprintf( /* translators: %d: host count */ __( '已设 %d 个拦截域名', 'wp-china-yes' ), $bl_count )
					: __( '核心白名单生效中', 'wp-china-yes' ),
				'url'    => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'outbound' ) ),
			),
			array(
				'id'     => 'whitelabel',
				'icon'   => 'sparkle',
				'title'  => __( '建站机构 OEM', 'wp-china-yes' ),
				'desc'   => __( '统一替换品牌名、图标风格、反馈/文档链接、作者信息与代理商入口。', 'wp-china-yes' ),
				'active' => $wl['enabled'],
				'pill'   => ! $wl['entitled']
					? __( '需授权', 'wp-china-yes' )
					: ( $wl['locked'] ? __( '常量锁定', 'wp-china-yes' ) : ( $wl['enabled'] ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ) ) ),
				'metric' => ! $wl['entitled']
					? __( '商业交付 · 需授权', 'wp-china-yes' )
					: ( $wl['enabled']
						? ( '' !== $wl['brand_name'] ? sprintf( /* translators: %s: brand name */ __( '当前品牌：%s', 'wp-china-yes' ), $wl['brand_name'] ) : __( '全套白标已生效', 'wp-china-yes' ) )
						: __( '已获授权，开启即生效', 'wp-china-yes' ) ),
				'url'    => KitUi::page_url( 'wpcy-features', false, array( 'module' => 'whitelabel' ) ),
				'btn'    => ! $wl['entitled'] ? __( '查看白标项', 'wp-china-yes' ) : __( '配置', 'wp-china-yes' ),
			),
		);

		$active_mods   = array();
		$inactive_mods = array();
		foreach ( $modules as $mod ) {
			if ( ! empty( $mod['active'] ) ) {
				$active_mods[] = $mod;
			} else {
				$inactive_mods[] = $mod;
			}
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
								'label'   => __( '一键开启去广告', 'wp-china-yes' ),
								'type'    => 'button',
								'variant' => 'primary',
								'attrs'   => array( 'data-wpcy-enable-hide-promo' => '1' ),
							),
						),
				)
			);
		}

		if ( ! empty( $active_mods ) ) {
			$grid_items = array();
			foreach ( $active_mods as $mod ) {
				$ctl_html      = ! empty( $mod['toggle'] )
					? KitUi::switch_control( (string) $mod['toggle'], true, $locked, array( 'data-wpcy-instant' => '1' ), false )
					: \Wenpai_Admin_UI::pill_html(
						array(
							'text'  => $mod['pill'],
							'state' => 'ok',
						)
					);
				$mod_brand_svg = ! empty( $mod['brand'] )
					? BrandIcons::ui_svg( (string) $mod['brand'], 'wpcy-brand-svg wpcy-brand-svg--card' )
					: '';
				$grid_items[]  = array(
					'title'          => $mod['title'],
					'desc'           => $mod['desc'],
					'icon'           => $mod['icon'],
					'icon_html'      => $mod_brand_svg,
					'tone'           => '',
					'control_html'   => $ctl_html,
					'status'         => $mod['metric'],
					'action_label'   => ! empty( $mod['btn'] ) ? (string) $mod['btn'] : __( '配置', 'wp-china-yes' ),
					'action_url'     => $mod['url'],
					'action_variant' => 'ghost',
					'attrs'          => array( 'data-wpcy-core-card' => $mod['id'] ),
				);
			}
			\Wenpai_Admin_UI::module_grid( array( 'items' => $grid_items ) );
		}

		$naming_mode = \WenPai\ChinaYes\Admin\SuiteMenuHelper::resolve_naming_mode( $settings );

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '更多内置功能', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		AgentViewHelpers::render_mode_selector_row( $settings, $locked );
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'layout',
				'title'        => __( '插件菜单名称风格', 'wp-china-yes' ),
				'tip'          => __( '切换全站文派插件的菜单显示名称：品牌名称显示文派系列短名（如叶子、素格、心思、智储），功能名称直观标注用途（如加速、别名、智能、存储）。开启全套白标时以自定义品牌名为准。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::seg_radio_html(
					array(
						'name'     => 'admin_menu_naming_mode',
						'value'    => $naming_mode,
						'label'    => __( '插件菜单名称风格', 'wp-china-yes' ),
						'disabled' => $locked,
						'items'    => array(
							'brand'      => __( '品牌名称', 'wp-china-yes' ),
							'functional' => __( '功能名称', 'wp-china-yes' ),
						),
						'attrs'    => array( 'data-wpcy-naming-mode' => '1' ),
					)
				),
			)
		);
		$icon_can_switch = ! empty( $wl['enabled'] ) && ! $locked && ! $wl['locked'];
		$icon_style_val  = $wl['enabled'] ? $wl['icon_style'] : 'brand';
		$icon_seg_html   = \Wenpai_Admin_UI::seg_radio_html(
			array(
				'name'     => 'wl_icon_style',
				'value'    => $icon_style_val,
				'label'    => __( '品牌图标风格', 'wp-china-yes' ),
				'disabled' => ! $icon_can_switch,
				'items'    => array(
					'brand' => __( '品牌图标', 'wp-china-yes' ),
					'font'  => __( '字体图标', 'wp-china-yes' ),
				),
				'attrs'    => array( 'data-wpcy-icon-mode' => '1' ),
			)
		);
		$icon_row_args   = array(
			'icon'         => 'image',
			'title'        => __( '品牌图标风格', 'wp-china-yes' ),
			'tip'          => __( '开启建站机构 OEM 后可切换为极简字体图标。', 'wp-china-yes' ),
			'control_html' => $icon_seg_html,
		);
		\Wenpai_Admin_UI::row( $icon_row_args );
		foreach ( $inactive_mods as $mod ) {
			$is_gated      = 'whitelabel' === $mod['id'] && ! $wl['entitled'];
			$mod_brand_svg = ! empty( $mod['brand'] )
				? BrandIcons::ui_svg( (string) $mod['brand'], 'wpcy-brand-svg wpcy-brand-svg--row' )
				: '';
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => $mod['icon'],
					'icon_html'    => $mod_brand_svg,
					'title'        => $mod['title'],
					'desc'         => $mod['desc'],
					'pill'         => array(
						'text'  => $mod['pill'],
						'state' => 'mute',
					),
					'control_html' => \Wenpai_Admin_UI::button_html(
						array(
							'label'   => ! empty( $mod['btn'] ) ? (string) $mod['btn'] : __( '配置', 'wp-china-yes' ),
							'href'    => $mod['url'],
							'variant' => $is_gated ? 'secondary' : 'ghost',
							'size'    => 'sm',
						)
					),
				)
			);
		}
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
				'title' => __( '文派茶馆与官方通知', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		$news_brand_svg = ( $wl['enabled'] && '' !== $wl['news_feed_url'] )
			? ''
			: BrandIcons::ui_svg( 'wptea', 'wpcy-brand-svg wpcy-brand-svg--row' );
		\Wenpai_Admin_UI::row(
			array(
				'icon'      => 'feedback',
				'icon_html' => $news_brand_svg,
				'state'     => 'ok',
				'title'     => __( '启用资讯与公告推送', 'wp-china-yes' ),
				'desc'      => __( '每日同步一次文派茶馆动态，默认显示 5 条，超出可下拉滑动查看。', 'wp-china-yes' ),
				'pill'      => array(
					'text'  => __( '已开启', 'wp-china-yes' ),
					'state' => 'ok',
				),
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
				'https://wenpai.org/wp-json/agency/v1/news',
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
