<?php
/**
 * Suite-wide White-Label feature detail view (`?page=wpcy-features&module=whitelabel`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\AgencyMode;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the White-Label configuration screen.
 */
final class WhiteLabelView {

	/**
	 * Render Suite-wide White-Label view (`?page=wpcy-features&module=whitelabel`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are locked.
	 */
	public static function render( array $settings, bool $locked ): void {
		$is_minimal = UiMode::is_minimal( $settings );
		$back_url   = KitUi::page_url( $is_minimal ? 'wpcy-connect' : 'wpcy-features' );
		$profile    = (string) ( $settings['profile'] ?? 'domestic' );
		$conn       = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror     = KitUi::conn_mirror( $conn );
		$avatar     = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
		$heartbeat  = 'on' === (string) ( $conn['heartbeat'] ?? 'off' );
		$feeds      = 'block' === (string) ( $conn['dashboard_feeds'] ?? 'allow' );
		$scope      = KitUi::conn_scope( $settings, $conn );
		WhiteLabel::schedule_async_license_refresh();
		$wl        = WhiteLabel::resolve( $settings );
		$entitled  = ! empty( $wl['entitled'] );
		$wl_locked = $locked || $wl['locked'] || ! $entitled;

		$aside_html = '';
		if ( ! $wl_locked ) {
			$aside_html = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '保存白标设置', 'wp-china-yes' ),
					'type'    => 'submit',
					'variant' => 'primary',
					'form'    => 'wpcy-settings-form',
				)
			);
		}

		\Wenpai_Admin_Shell::subpage_head(
			array(
				'title'      => __( '建站机构 OEM', 'wp-china-yes' ),
				'back_url'   => $back_url,
				'back_label' => $is_minimal ? __( '返回设置', 'wp-china-yes' ) : __( '返回功能列表', 'wp-china-yes' ),
				'lede'       => $entitled ? ( $wl['enabled'] ? __( '将全站配套扩展插件统一替换为自有品牌名称与支持入口。', 'wp-china-yes' ) : __( '将全站文派系列插件统一替换为自有品牌名称与支持入口。', 'wp-china-yes' ) ) : '',
				'aside_html' => $aside_html,
			)
		);
		echo '<div class="wenpai-stack" data-wpcy-screen="feature-whitelabel">';
		if ( ! $entitled ) {
			$oem_url = 'https://wpcy.com/go/oem';
			if ( function_exists( 'get_option' ) ) {
				$ident = get_option( Schema::SITE_IDENTITY, array() );
				if ( is_array( $ident ) && ! empty( $ident['site_uuid'] ) && is_string( $ident['site_uuid'] ) ) {
					$oem_url = function_exists( 'add_query_arg' )
						? (string) add_query_arg( 'site_uuid', $ident['site_uuid'], $oem_url )
						: $oem_url . '?site_uuid=' . rawurlencode( $ident['site_uuid'] );
				}
			}
			$is_bound   = KitUi::is_site_bound();
			$primary_bt = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '开通授权', 'wp-china-yes' ),
					'href'    => $oem_url,
					'variant' => 'primary',
					'target'  => '_blank',
				)
			);
			$bind_bt    = ! $is_bound
				? \Wenpai_Admin_UI::button_html(
					array(
						'label'    => __( '绑定本站同步授权', 'wp-china-yes' ),
						'type'     => 'button',
						'variant'  => 'secondary',
						'disabled' => $locked,
						'attrs'    => array(
							'data-wpcy-action'    => 'bind',
							'data-wpcy-bind-mode' => 'oem-sync',
						),
					)
				)
				: '';
			$pillars    = array(
				array(
					'icon' => 'sparkle',
					'desc' => __( '品牌名、作者署名与字体图标', 'wp-china-yes' ),
				),
				array(
					'icon' => 'layout',
					'desc' => __( '自有帮助、工单与客户公告源', 'wp-china-yes' ),
				),
				array(
					'icon' => 'shield-check',
					'desc' => __( '专属密钥入口与自有推荐位', 'wp-china-yes' ),
				),
				array(
					'icon' => 'tools',
					'desc' => __( '72 小时离线缓存与常量锁定', 'wp-china-yes' ),
				),
			);

			echo '<section class="card wpcy-oem-card" data-wpcy-oem-showcase="1">';
			echo '<div class="wpcy-oem-head">';
			echo '<div class="wpcy-oem-head__copy">';
			echo '<div class="wpcy-oem-kicker">';
			echo '<span class="wpcy-oem-eyebrow">' . esc_html__( '商业白标授权', 'wp-china-yes' ) . '</span>';
			$unentitled_pill = \Wenpai_Admin_UI::pill_html(
				array(
					'text'  => __( '未授权', 'wp-china-yes' ),
					'state' => 'mute',
				)
			);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside pill_html.
			echo $unentitled_pill;
			echo '</div>';
			echo '<h2 class="wpcy-oem-title">' . esc_html__( '用你的品牌，交付全站文派插件', 'wp-china-yes' ) . '</h2>';
			echo '<p class="wpcy-oem-desc">' . esc_html__( '一次配置同步全站品牌名称、图标风格、文档入口与作者署名，不影响加速与更新。', 'wp-china-yes' ) . '</p>';
			echo '</div>';
			echo '<div class="wpcy-oem-actions">';
			if ( '' !== $bind_bt ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside button_html.
				echo $bind_bt;
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside button_html.
			echo $primary_bt;
			echo '</div>';
			echo '</div>';
			echo '<div class="wpcy-oem-features">';
			foreach ( $pillars as $pillar ) {
				echo '<div class="wpcy-oem-feat">';
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe SVG from kit_icon.
				echo '<span class="wpcy-oem-feat__ico" aria-hidden="true">' . KitUi::kit_icon( $pillar['icon'] ) . '</span>';
				echo '<span class="wpcy-oem-feat__d">' . esc_html( $pillar['desc'] ) . '</span>';
				echo '</div>';
			}
			echo '</div>';
			echo '</section>';
		} elseif ( $wl['locked'] ) {
			\Wenpai_Admin_UI::notice(
				array(
					'tone' => 'info',
					'text' => __( '当前白标参数已通过 wp-config.php 常量锁定，后台处于只读保护状态。', 'wp-china-yes' ),
				)
			);
		}
		echo '<form id="wpcy-settings-form" class="wenpai-stack" data-wpcy-network="0">';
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

		if ( $entitled ) {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '品牌定制项', 'wp-china-yes' ),
					'tile'  => false,
				)
			);
		} else {
			$fold_chevron = class_exists( '\Wenpai_Admin_Icons', false ) && \Wenpai_Admin_Icons::has( 'chevron-down' )
				? \Wenpai_Admin_Icons::svg( 'chevron-down', 'wenpai-ico wenpai-fold__chevron' )
				: '';
			$fold_ico     = '<span class="wenpai-row-ico">' . KitUi::kit_icon( 'settings' ) . '</span>';
			echo '<details class="card wenpai-disclosure" data-wpcy-oem-preview-fold="1">';
			echo '<summary class="wenpai-disclosure__summary">';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe SVG from kit_icon.
			echo $fold_ico;
			echo '<span class="wenpai-disclosure__head"><span class="wenpai-disclosure__title">' . esc_html__( '品牌定制项', 'wp-china-yes' ) . '</span></span>';
			echo '<span class="wenpai-disclosure__meta">' . esc_html__( '开通授权后可编辑', 'wp-china-yes' ) . '</span>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe SVG from kit icon registry.
			echo $fold_chevron . '</summary>';
			echo '<div class="wenpai-disclosure__body">';
		}
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'sparkle',
				'state'        => $wl['enabled'] ? 'ok' : '',
				'title'        => __( '启用全套白标模式', 'wp-china-yes' ),
				'desc'         => $wl['enabled']
					? __( '向全站配套插件同步下方品牌设置，留空项保留默认，不影响更新通道。', 'wp-china-yes' )
					: __( '向全站文派插件同步下方品牌设置，留空项保留默认，不影响更新通道。', 'wp-china-yes' ),
				'control_html' => KitUi::switch_control( 'wl_enabled', $wl['enabled'], $wl_locked, array( 'data-wpcy-wl-toggle' => '1' ) ),
			)
		);
		echo '<div class="wenpai-stack--xs" data-wpcy-wl-fields="1"' . ( ( $wl['enabled'] || ! $entitled ) ? '' : ' hidden' ) . '>';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside field_row_* helpers.
		echo KitUi::field_row_input( 'wl_brand_name', 'text', __( '品牌名称', 'wp-china-yes' ), $wl['enabled'] ? __( '替换顶栏品牌名、左侧菜单名与插件列表署名。', 'wp-china-yes' ) : __( '替换顶栏品牌名、左侧菜单名与插件列表署名；留空时左侧菜单默认显示「文派」。', 'wp-china-yes' ), $wl['brand_name'], __( '例如：某某数字建站', 'wp-china-yes' ), 64, $wl_locked );
		echo KitUi::field_row_select(
			'wl_icon_style',
			__( '品牌图标风格', 'wp-china-yes' ),
			__( '选择展示品牌图标或单色字体图标。', 'wp-china-yes' ),
			array(
				'brand' => __( '品牌图标', 'wp-china-yes' ),
				'font'  => __( '字体图标（单色线框）', 'wp-china-yes' ),
			),
			$wl['icon_style'],
			$wl_locked
		);
		echo KitUi::field_row_input( 'wl_author_name', 'text', __( '全局插件作者名称', 'wp-china-yes' ), __( '留空沿用品牌名称，仅改列表显示，不影响更新。', 'wp-china-yes' ), $wl['author_name'], __( '例如：某某数字科技', 'wp-china-yes' ), 64, $wl_locked );
		echo KitUi::field_row_input( 'wl_author_uri', 'url', __( '全局插件作者链接', 'wp-china-yes' ), __( '留空沿用产品文档地址。', 'wp-china-yes' ), $wl['author_uri'], __( '输入机构官网地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_input( 'wl_help_url', 'url', __( '帮助中心地址', 'wp-china-yes' ), '', $wl['help_url'], __( '输入帮助中心地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_input( 'wl_feedback_url', 'url', __( '工单与反馈地址', 'wp-china-yes' ), '', $wl['feedback_url'], __( '输入工单或反馈地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_input( 'wl_docs_url', 'url', __( '产品文档地址', 'wp-china-yes' ), '', $wl['docs_url'], __( '输入文档中心地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_input( 'wl_news_feed_url', 'url', __( '自定义新闻源地址', 'wp-china-yes' ), __( '概览页 HTTPS 公告列表接口地址，留空保持默认源。', 'wp-china-yes' ), $wl['news_feed_url'], __( '输入公告接口 HTTPS 地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_input( 'wl_logo_url', 'url', __( '自定义图标地址', 'wp-china-yes' ), __( '建议使用 44×44 正方形透明背景 PNG 或 SVG。', 'wp-china-yes' ), $wl['logo_url'], __( '输入图标 PNG 或 SVG 地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_checkbox( 'wl_hide_logo', __( '隐藏顶栏品牌图标', 'wp-china-yes' ), __( '仅显示纯文字品牌名称', 'wp-china-yes' ), $wl['hide_logo'], $wl_locked );
		echo KitUi::field_row_checkbox( 'wl_hide_links', __( '隐藏未安装扩展与默认外链', 'wp-china-yes' ), __( '隐藏「服务」页未安装插件推荐及未自定义地址的默认链接', 'wp-china-yes' ), $wl['hide_links'], $wl_locked );
		echo KitUi::field_row_checkbox( 'wl_promo_hidden', __( '在概览页隐藏左侧推荐卡片', 'wp-china-yes' ), __( '概览页默认不提供关闭按钮；勾选后隐藏左下推荐位，不勾选时可作为你的代理商品牌服务推荐位。', 'wp-china-yes' ), $wl['promo_hidden'], $wl_locked );
		echo '<div class="wenpai-stack--xs" data-wpcy-wl-promo-fields="1"' . ( $wl['promo_hidden'] ? ' hidden' : '' ) . '>';
		echo KitUi::field_row_input( 'wl_promo_badge', 'text', __( '概览推荐位标签', 'wp-china-yes' ), __( '留空默认显示「专属服务」。', 'wp-china-yes' ), $wl['promo_badge'], __( '例如：年度运维', 'wp-china-yes' ), 32, $wl_locked );
		echo KitUi::field_row_input( 'wl_promo_title', 'text', __( '概览推荐位标题', 'wp-china-yes' ), __( '面向客户展示你的主机续费、年度护航或定制开发信息；留空按品牌名自动生成。', 'wp-china-yes' ), $wl['promo_title'], __( '例如：云服务器续费与年度安全护航专享', 'wp-china-yes' ), 80, $wl_locked );
		echo KitUi::field_row_input( 'wl_promo_desc', 'text', __( '概览推荐位说明', 'wp-china-yes' ), '', $wl['promo_desc'], __( '例如：含每日异地备份、SSL 续签与专属工程师支持。', 'wp-china-yes' ), 200, $wl_locked );
		echo KitUi::field_row_input( 'wl_promo_cta_label', 'text', __( '推荐位按钮文字', 'wp-china-yes' ), '', $wl['promo_cta_label'], __( '例如：联系专属顾问 ↗', 'wp-china-yes' ), 32, $wl_locked );
		echo KitUi::field_row_input( 'wl_promo_cta_url', 'url', __( '推荐位跳转地址', 'wp-china-yes' ), __( '留空时默认复用上方的工单或帮助中心地址。', 'wp-china-yes' ), $wl['promo_cta_url'], __( '输入服务介绍页地址', 'wp-china-yes' ), 300, $wl_locked );
		echo '</div>';
		echo KitUi::field_row_checkbox( 'wl_studio_mode', __( '启用工作室交付卡（工作空间替换）', 'wp-china-yes' ), __( '将「服务」与「诊断」页中的托管工作空间卡片替换为自有工作室入口，并隐藏官方商业云服务推荐。', 'wp-china-yes' ), $wl['studio_mode'], $wl_locked );
		echo '<div class="wenpai-stack--xs" data-wpcy-wl-studio-fields="1"' . ( $wl['studio_mode'] ? '' : ' hidden' ) . '>';
		echo KitUi::field_row_input( 'wl_workspace_name', 'text', __( '工作室工作空间名称', 'wp-china-yes' ), __( '留空时按上方品牌名称自动组合。', 'wp-china-yes' ), $wl['workspace_name'], __( '例如：星云建站托管工作空间', 'wp-china-yes' ), 64, $wl_locked );
		echo KitUi::field_row_input( 'wl_workspace_url', 'url', __( '工作空间入口地址', 'wp-china-yes' ), __( '指向你的客户工作空间或运维门户。', 'wp-china-yes' ), $wl['workspace_url'], __( '输入工作空间 HTTPS 地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_input( 'wl_status_page_url', 'url', __( '客户状态页地址', 'wp-china-yes' ), __( '选填，展示站外监控状态页或维护公告。', 'wp-china-yes' ), $wl['status_page_url'], __( '输入状态页 HTTPS 地址', 'wp-china-yes' ), 300, $wl_locked );
		echo KitUi::field_row_input( 'wl_ticket_url', 'url', __( '专属工单入口地址', 'wp-china-yes' ), __( '选填，留空时复用上方工单与反馈地址。', 'wp-china-yes' ), $wl['ticket_url'], __( '输入专属工单地址', 'wp-china-yes' ), 300, $wl_locked );
		echo '</div>';
		echo KitUi::field_row_checkbox( 'wl_agency_mode', __( '代理商模式', 'wp-china-yes' ), __( '隐藏侧栏菜单，仅限专属地址访问（解锁 12 小时有效）。', 'wp-china-yes' ), $wl['agency_mode'], $wl_locked );
		echo '<div class="wenpai-stack--xs" data-wpcy-wl-agency-fields="1"' . ( $wl['agency_mode'] ? '' : ' hidden' ) . '>';
		$has_agency_key = '' !== (string) $wl['agency_key'];
		$key_secret_ctl = \Wenpai_Admin_UI::secret_input_html(
			array(
				'id'          => 'wpcy-f-wl_agency_key',
				'name'        => 'wl_agency_key',
				'saved'       => $has_agency_key,
				'disabled'    => $wl_locked,
				'placeholder' => $has_agency_key
					? __( '留空保持当前密钥不变，输入新密钥可轮换', 'wp-china-yes' )
					: __( '留空保存时自动生成 20 位密钥', 'wp-china-yes' ),
				'attrs'       => array( 'maxlength' => '64' ),
			)
		);
		echo '<div class="wenpai-field field wenpai-field--row wenpai-field--secret' . ( $wl_locked ? ' is-disabled' : '' ) . '">';
		echo '<div class="field-label"><label for="wpcy-f-wl_agency_key">' . esc_html__( '专属访问密钥', 'wp-china-yes' ) . '</label></div>';
		echo '<div class="field-ctl">' . $key_secret_ctl . '<p class="wenpai-field__desc">' . esc_html__( '16–24 位字母、数字、连字符或下划线；留空保持不变或首次自动生成。', 'wp-china-yes' ) . '</p></div></div>';
		if ( '' !== $wl['agency_key'] ) {
			$entry_url = AgencyMode::entry_url( $wl['agency_key'] );
			echo '<div class="field"><div class="field-label">' . esc_html__( '专属入口地址', 'wp-china-yes' ) . '</div><div class="field-v"><div class="wpcy-agency-entry"><code>' . esc_html( $entry_url ) . '</code>'
				. \Wenpai_Admin_UI::copy_button_html(
					array(
						'text'    => $entry_url,
						'label'   => __( '复制入口', 'wp-china-yes' ),
						'variant' => 'secondary',
						'class'   => 'btn-sm',
					)
				)
				. '</div><p class="section-desc">' . esc_html__( "应急恢复：在 wp-config.php 添加 define('WPCY_AGENCY_UNLOCK', true); 即可恢复菜单。", 'wp-china-yes' ) . '</p></div></div>';
		} else {
			echo '<div class="field"><div class="field-label">' . esc_html__( '应急恢复常量', 'wp-china-yes' ) . '</div><div class="field-v"><p class="section-desc">' . esc_html__( "保存后自动生成专属入口地址；若遗忘密钥，在 wp-config.php 添加 define('WPCY_AGENCY_UNLOCK', true); 即可恢复访问。", 'wp-china-yes' ) . '</p></div></div>';
		}
		echo '</div>';
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		\Wenpai_Admin_UI::fold_list(
			array(
				'items' => array(
					array(
						'icon'      => 'info',
						'title'     => __( '部署锁定说明（wp-config.php）', 'wp-china-yes' ),
						'desc'      => __( '交付客户站时可通过 PHP 常量固定白标参数，防止后台误改', 'wp-china-yes' ),
						'body_html' => self::render_constants_reference_html(),
					),
				),
			)
		);
		echo '</div>';
		if ( $entitled ) {
			\Wenpai_Admin_UI::card_close();
		} else {
			echo '</div></details>';
		}
		if ( ! $wl_locked ) {
			\Wenpai_Admin_UI::savebar(
				array(
					'submit_label' => __( '保存白标设置', 'wp-china-yes' ),
				)
			);
		}
		echo '</form>';
		if ( ! $entitled ) {
			self::render_legal_notice();
		}
		echo '</div>';
	}

	/**
	 * Render the quiet open-source license, trademark, and per-site grant footer.
	 *
	 * Automatically hidden once commercial white-label license is active.
	 */
	private static function render_legal_notice(): void {
		$site_host = '';
		if ( function_exists( 'home_url' ) ) {
			$raw_url = (string) home_url();
			$parsed  = function_exists( 'wp_parse_url' ) ? wp_parse_url( $raw_url, PHP_URL_HOST ) : parse_url( $raw_url, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback when wp_parse_url stub absent.
			if ( is_string( $parsed ) && '' !== $parsed ) {
				$site_host = $parsed;
			}
		}

		$effective_text = __( '自启用起生效', 'wp-china-yes' );
		if ( function_exists( 'get_option' ) ) {
			$installed_opt = get_option( 'wpcy_installed_at', '' );
			$installed_raw = is_string( $installed_opt ) ? $installed_opt : '';
			if ( '' === $installed_raw ) {
				$install_rec   = get_option( 'wpcy_install_record', array() );
				$installed_raw = is_array( $install_rec ) ? (string) ( $install_rec['installed_at'] ?? '' ) : '';
			}
			if ( '' !== $installed_raw && preg_match( '/^(\d{4}-\d{2}-\d{2})/', $installed_raw, $m ) ) {
				$effective_text = sprintf(
					/* translators: %s: installation date (YYYY-MM-DD) */
					__( '自 %s 安装起生效', 'wp-china-yes' ),
					$m[1]
				);
			}
		}

		$grant_line = '' !== $site_host
			? sprintf(
				/* translators: 1: site domain, 2: effective date text */
				__( '授予站点 %1$s：开源免费使用（%2$s）', 'wp-china-yes' ),
				$site_host,
				$effective_text
			)
			: sprintf(
				/* translators: %s: effective date text */
				__( '当前站点授权：开源免费使用（%s）', 'wp-china-yes' ),
				$effective_text
			);

		$clauses = array(
			array(
				__( '代码许可', 'wp-china-yes' ),
				__( '本插件及文派开源生态全部 WordPress 产品代码均 100% 开源无加密，依 GNU GPLv3+ 协议自由使用、修改与商用。', 'wp-china-yes' ),
			),
			array(
				__( '品牌商标', 'wp-china-yes' ),
				__( '开源许可仅涵盖代码本身；「文派®」「墨图®」「文风™」「笔笙®」「寻鹿®」「竹莺®」「译笺®」「无言™」「WPCY®」「Multisite®」「WPMultisite®」等注册商标、图形标识与默认署名权受法律保护，未经商业白标（OEM）授权不得移除或替换为第三方品牌。', 'wp-china-yes' ),
			),
			array(
				__( '云服务与分发', 'wp-china-yes' ),
				__( '文派叶子（WPCY.COM）免费云端加速与更新服务仅面向个人及企业终端站点提供，不适用于云厂商、主机托管机构及主机面板的批量预装分发；如需将本插件及生态组件封装至系统镜像或托管模板，须取得书面商业授权。', 'wp-china-yes' ),
			),
		);

		echo '<div class="wpcy-oem-legal" data-wpcy-oem-legal="1">';
		echo '<div class="wpcy-oem-legal__head">';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe SVG from kit_icon.
		echo '<span class="wpcy-oem-legal__ico" aria-hidden="true">' . KitUi::kit_icon( 'shield-check' ) . '</span>';
		echo '<span class="wpcy-oem-legal__title">' . esc_html__( '开源许可与商标授权声明', 'wp-china-yes' ) . '</span>';
		echo '<span class="wpcy-oem-legal__hint">' . esc_html__( '启用白标许可后本声明自动隐藏', 'wp-china-yes' ) . '</span>';
		echo '<a class="wpcy-oem-legal__link" href="https://wpcy.com/agreement" target="_blank" rel="noopener noreferrer">' . esc_html__( '用户协议 ↗', 'wp-china-yes' ) . '<span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wp-china-yes' ) . '</span></a>';
		echo '</div>';
		echo '<dl class="wpcy-oem-legal__list">';
		foreach ( $clauses as $clause ) {
			echo '<div class="wpcy-oem-legal__row">';
			echo '<dt class="wpcy-oem-legal__term">' . esc_html( $clause[0] ) . '</dt>';
			echo '<dd class="wpcy-oem-legal__desc">' . esc_html( $clause[1] ) . '</dd>';
			echo '</div>';
		}
		echo '</dl>';
		echo '<div class="wpcy-oem-legal__foot">';
		echo '<span class="wpcy-oem-legal__grant">' . esc_html( $grant_line ) . '</span>';
		echo '<span class="wpcy-oem-legal__issuer">'
			. esc_html__( '服务与权利主体：', 'wp-china-yes' )
			. '<a class="wpcy-oem-legal__issuer-link" href="https://wpcy.com/about/investor" target="_blank" rel="noopener noreferrer">'
			. esc_html__( '文派（广州）科技有限公司 · 汉中菲比斯网络技术有限公司 · 莫蒂奇数字技术（苏州）有限公司', 'wp-china-yes' )
			. '<span class="screen-reader-text">' . esc_html__( '（在新标签页打开）', 'wp-china-yes' ) . '</span></a>'
			. '</span>';
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Render a structured 2-column wp-config.php constant reference table.
	 *
	 * @return string
	 */
	private static function render_constants_reference_html(): string {
		$rows = array(
			array( 'WPCY_WHITELABEL', __( '设为 true 锁定白标开关，后台转为只读', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_NAME', __( '自定义品牌名称（顶栏与菜单）', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_ICON_STYLE', __( '品牌图标风格（brand 或 font）', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_AUTHOR_NAME', __( '插件列表全局作者名称', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_AUTHOR_URI', __( '插件列表全局作者链接', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_NEWS_URL', __( '自定义概览公告源接口地址', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_HIDE_PROMO', __( '设为 true 隐藏概览左下推荐位', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_STUDIO_MODE', __( '设为 true 启用工作室交付卡模式', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_WORKSPACE_URL', __( '工作室工作空间入口地址', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_STATUS_URL', __( '客户状态页地址', 'wp-china-yes' ) ),
			array( 'WPCY_WHITELABEL_TICKET_URL', __( '专属工单入口地址', 'wp-china-yes' ) ),
			array( 'WPCY_AGENCY_MODE', __( '设为 true 隐藏侧栏菜单', 'wp-china-yes' ) ),
			array( 'WPCY_AGENCY_KEY', __( '代理商隐身专属访问密钥', 'wp-china-yes' ) ),
			array( 'WPCY_AGENCY_UNLOCK', __( '设为 true 应急恢复侧栏菜单', 'wp-china-yes' ) ),
		);

		$html  = '<p class="wpcy-const-intro">' . esc_html__( '在 wp-config.php 中定义以下常量即可固定参数，避免客户在后台误改：', 'wp-china-yes' ) . '</p>';
		$html .= '<div class="wpcy-const-wrap"><table class="wpcy-const-table"><tbody>';
		foreach ( $rows as $pair ) {
			$html .= '<tr><td class="wpcy-const-table__name"><code>' . esc_html( $pair[0] ) . '</code></td><td class="wpcy-const-table__desc">' . esc_html( $pair[1] ) . '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		return $html;
	}
}
