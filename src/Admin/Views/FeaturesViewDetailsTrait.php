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
use WenPai\ChinaYes\Admin\WhiteLabel;

trait FeaturesViewDetailsTrait {
	/**
	 * Feature module detail: Admin/Frontend Locale Separation (`?page=wpcy-features&module=locale`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are locked.
	 */
	private static function render_feature_locale( array $settings, bool $locked ): void {
		$back_url      = KitUi::page_url( 'wpcy-features' );
		$conn          = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$locale_follow = ! isset( $conn['admin_locale_follow'] ) || (bool) $conn['admin_locale_follow'];
		$profile_url   = KitUi::wp_admin_link( 'profile.php' );

		\Wenpai_Admin_Shell::subpage_head(
			array(
				'title'      => __( '前后台语言分离', 'wp-china-yes' ),
				'back_url'   => $back_url,
				'back_label' => __( '返回功能列表', 'wp-china-yes' ),
				'lede'       => __( '前台保持访客语言，管理后台按当前管理员偏好独立显示。', 'wp-china-yes' ),
			)
		);
		echo '<div class="wenpai-stack" data-wpcy-screen="feature-locale">';

		echo '<form id="wpcy-settings-form" class="wenpai-stack" data-wpcy-network="0">';
		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '后台语言策略', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'map',
				'state'        => $locale_follow ? 'ok' : '',
				'title'        => __( '后台语言跟随当前管理员', 'wp-china-yes' ),
				'desc'         => __( '站点设为外语时，管理员在「个人资料」选择简体中文即可中文管理后台。', 'wp-china-yes' ),
				'control_html' => KitUi::toggle_control( 'admin_locale_follow', $locale_follow, $locked ),
			)
		);
		\Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '前台页面与搜索引擎语言标记保持站点原始设置。', 'wp-china-yes' ),
				'actions' => array(
					array(
						'label'   => __( '设置个人资料语言', 'wp-china-yes' ),
						'href'    => $profile_url,
						'variant' => 'secondary',
						'size'    => 'sm',
					),
				),
			)
		);
		\Wenpai_Admin_UI::card_close();
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Feature module detail: Admin Noise & Notice Governance (`?page=wpcy-features&module=noise`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are locked.
	 */
	private static function render_feature_noise( array $settings, bool $locked ): void {
		$back_url     = KitUi::page_url( 'wpcy-features' );
		$profile      = (string) ( $settings['profile'] ?? 'domestic' );
		$conn         = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror       = KitUi::conn_mirror( $conn );
		$avatar       = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
		$heartbeat    = 'on' === (string) ( $conn['heartbeat'] ?? 'off' );
		$feeds        = 'block' === (string) ( $conn['dashboard_feeds'] ?? 'allow' );
		$scope        = KitUi::conn_scope( $settings, $conn );
		$notice_ctrl  = ! isset( $settings['modules']['notice_control'] ) || (bool) $settings['modules']['notice_control'];
		$hide_promo   = ! isset( $settings['admin']['hide_promo'] ) || (bool) $settings['admin']['hide_promo'];
		$exempt_raw   = isset( $settings['admin']['promo_exempt_slugs'] ) && is_array( $settings['admin']['promo_exempt_slugs'] )
			? $settings['admin']['promo_exempt_slugs']
			: array();
		$exempt_slugs = array();
		foreach ( $exempt_raw as $ex_slug ) {
			if ( is_string( $ex_slug ) && '' !== trim( $ex_slug ) ) {
				$exempt_slugs[] = strtolower( trim( $ex_slug ) );
			}
		}
		$ad_detected = PromoRules::detect_active_ad_plugins();

		$aside_html = '';
		if ( ! $locked ) {
			$aside_html = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '保存设置', 'wp-china-yes' ),
					'type'    => 'submit',
					'variant' => 'primary',
					'form'    => 'wpcy-settings-form',
				)
			);
		}

		\Wenpai_Admin_Shell::subpage_head(
			array(
				'title'      => __( '后台减噪与通知治理', 'wp-china-yes' ),
				'back_url'   => $back_url,
				'back_label' => __( '返回功能列表', 'wp-china-yes' ),
				'lede'       => __( '收纳插件通知横幅，减少拖慢后台的轮询与外部请求。', 'wp-china-yes' ),
				'aside_html' => $aside_html,
			)
		);
		echo '<div class="wenpai-stack" data-wpcy-screen="feature-noise">';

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

		echo '<form id="wpcy-settings-form" class="wenpai-stack" data-wpcy-network="0">';
		echo '<input type="hidden" name="profile" value="' . esc_attr( $profile ) . '">';
		echo '<input type="hidden" name="wporg_mirror" value="' . esc_attr( $mirror ) . '">';
		echo '<input type="hidden" name="public_assets_scope" value="' . esc_attr( $scope ) . '">';
		echo '<input type="hidden" name="avatar_source" value="' . esc_attr( $avatar ) . '">';
		echo '<input type="hidden" name="noise_form" value="1">';
		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '通知收纳与请求减负', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		$promo_count = count( PromoRules::active_selectors() );
		$native_hub  = NoticeCenter::has_native_notification_center();
		$drawer_tip  = $native_hub
			? sprintf( /* translators: %s: active brand name */ __( '已检测到新版 WordPress 原生通知中心，%s自动退让不重复收纳。', 'wp-china-yes' ), WhiteLabel::brand_name( $settings ) )
			: __( '将第三方插件的非关键提示收纳到顶部工具栏「通知」抽屉，保留系统更新、错误与安全告警，并自动兼容新版 WordPress 通知中心。', 'wp-china-yes' );
		$promo_tip   = sprintf(
			/* translators: %d: count of curated built-in promo rules */
			__( '使用内置精选规则（当前 %d 条）隐藏主流插件常驻升级广告条与评分横幅，零远程拉取、零额外请求。', 'wp-china-yes' ),
			$promo_count
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'info',
				'title'        => __( '后台通知集中收纳', 'wp-china-yes' ),
				'tip'          => $drawer_tip,
				'control_html' => KitUi::switch_control( 'notice_control', $notice_ctrl, $locked ),
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'shield-check',
				'title'        => __( '隐藏第三方营销横幅', 'wp-china-yes' ),
				'desc'         => ( $hide_promo && $ad_detected['plugin_count'] >= 1 ) ? PromoRules::matched_summary_message( $ad_detected ) : '',
				'tip'          => $promo_tip,
				'control_html' => KitUi::switch_control( 'hide_promo', $hide_promo, $locked ),
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'refresh',
				'title'        => __( '降低后台心跳频率', 'wp-china-yes' ),
				'tip'          => __( '停用仪表盘轮询，编辑器自动保存间隔调整为 60 秒。', 'wp-china-yes' ),
				'control_html' => KitUi::switch_control( 'heartbeat', $heartbeat, $locked ),
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'cloud',
				'title'        => __( '屏蔽仪表盘外部资讯', 'wp-china-yes' ),
				'tip'          => __( '跳过后台首页对海外官方新闻与活动接口的同步请求。', 'wp-china-yes' ),
				'control_html' => KitUi::switch_control( 'dashboard_feeds', $feeds, $locked ),
			)
		);
		\Wenpai_Admin_UI::card_close();
		if ( $ad_detected['plugin_count'] >= 1 || array() !== $exempt_slugs ) {
			$exempt_plugins = $ad_detected['plugins'];
			$seen_slugs     = array();
			foreach ( $exempt_plugins as $ep ) {
				$seen_slugs[ $ep['slug'] ] = true;
			}
			foreach ( $exempt_slugs as $ex_slug ) {
				if ( ! isset( $seen_slugs[ $ex_slug ] ) ) {
					$exempt_plugins[] = array(
						'slug'       => $ex_slug,
						'name'       => $ex_slug,
						'rule_count' => 0,
					);
				}
			}

			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '单插件去广告豁免名单', 'wp-china-yes' ),
					'tile'  => false,
					'attrs' => array( 'data-wpcy-promo-exempt-card' => '1' ),
				)
			);
			foreach ( $exempt_plugins as $ep ) {
				$ep_slug    = (string) $ep['slug'];
				$ep_name    = (string) $ep['name'];
				$is_exempt  = in_array( $ep_slug, $exempt_slugs, true );
				$input_id   = 'wpcy-exempt-' . sanitize_html_class( $ep_slug );
				$chk        = $is_exempt ? ' checked="checked"' : '';
				$dis        = $locked ? ' disabled="disabled"' : '';
				$switch_ctl = '<span class="wenpai-switch">'
					. '<input type="checkbox" id="' . esc_attr( $input_id ) . '" class="wenpai-switch__input" name="promo_exempt_slugs[]" value="' . esc_attr( $ep_slug ) . '"' . $chk . $dis . '>'
					. '<span class="wenpai-switch__track" aria-hidden="true"></span>'
					. '<span class="wenpai-switch__state">' . esc_html( $is_exempt ? __( '已豁免', 'wp-china-yes' ) : __( '已屏蔽', 'wp-china-yes' ) ) . '</span>'
					. '</span>';
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'plug',
						'title'        => $ep_name,
						'desc'         => __( '开启豁免后，保留该插件自身的后台升级与授权激活横幅，不影响其他插件的去广告规则。', 'wp-china-yes' ),
						'control_html' => $switch_ctl,
						'attrs'        => array( 'data-wpcy-promo-exempt-slug' => $ep_slug ),
					)
				);
			}
			\Wenpai_Admin_UI::card_close();
		}
		if ( ! $locked ) {
			\Wenpai_Admin_UI::savebar(
				array(
					'submit_label' => __( '保存设置', 'wp-china-yes' ),
				)
			);
		}
		echo '</form>';
		echo '</div>';
	}
}
