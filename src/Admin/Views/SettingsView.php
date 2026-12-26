<?php
/**
 * WPCY Settings & Network Settings screen (`?page=wpcy-connect`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\AgencyMode;
use WenPai\ChinaYes\Admin\SuiteMenuHelper;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Profile;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Connectivity\WooCommerce\WooCommerceModule;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPCY Settings & Network Settings screen (`?page=wpcy-connect`).
 */
final class SettingsView {

	/**
	 * Settings screen (`?page=wpcy-connect`): profile choice + core toggles + folded advanced rows.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Read-only subsite.
	 * @param bool                 $network  Network admin screen.
	 */
	public static function render( array $settings, bool $locked, bool $network ): void {
		$network_locked = $locked;
		$soft_locked    = ! $network && UiMode::is_soft_locked( $settings );
		$locked         = $network_locked || $soft_locked;
		$profile        = (string) ( $settings['profile'] ?? 'domestic' );
		$conn           = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror         = KitUi::conn_mirror( $conn );
		$avatar         = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
		$heartbeat      = 'on' === (string) ( $conn['heartbeat'] ?? 'off' );
		$feeds          = 'block' === (string) ( $conn['dashboard_feeds'] ?? 'allow' );
		$scope          = KitUi::conn_scope( $settings, $conn );
		$pa_items_raw   = isset( $conn['public_assets']['items'] ) && is_array( $conn['public_assets']['items'] )
			? $conn['public_assets']['items']
			: Schema::PUBLIC_ASSETS;
		$pa_items       = array_values( array_filter( $pa_items_raw, 'is_string' ) );
		$fonts_on       = 'off' !== $scope && in_array( 'google_fonts', $pa_items, true );
		$cdn_items      = array( 'google_ajax', 'cdnjs', 'jsdelivr', 'emoji' );
		$cdn_on         = 'off' !== $scope && array() !== array_intersect( $cdn_items, $pa_items );
		$icon_mode      = isset( $conn['icon_photos']['enabled'] ) ? (string) $conn['icon_photos']['enabled'] : 'off';
		$captcha_mode   = isset( $conn['captcha'] ) && is_string( $conn['captcha'] ) ? $conn['captcha'] : 'recaptcha_net';
		$wc_cfg         = isset( $conn['woocommerce'] ) && is_array( $conn['woocommerce'] ) ? $conn['woocommerce'] : array();
		$wc_pay_bypass  = ! array_key_exists( 'payment_bypass', $wc_cfg ) || (bool) $wc_cfg['payment_bypass'];
		$wc_geoip_accel = ! array_key_exists( 'geoip_accel', $wc_cfg ) || (bool) $wc_cfg['geoip_accel'];
		$wc_block_noise = array_key_exists( 'block_admin_noise', $wc_cfg )
			? (bool) $wc_cfg['block_admin_noise']
			: ( 'crossborder' !== $profile && 'inbound' !== $profile );
		$auto_recommend = ! array_key_exists( 'auto_recommend', $conn ) || (bool) $conn['auto_recommend'];
		$group_menus    = ! empty( $settings['admin']['group_suite_menus'] );
		$wl             = WhiteLabel::resolve( $settings );
		$hide_brand     = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );

		$lede = $network_locked
			? __( '当前站点继承网络设置，仅支持查看。', 'wp-china-yes' )
			: ( $soft_locked
				? __( '当前处于 Agent 托管软锁定状态，如需手动调整请先点击下方临时解锁。', 'wp-china-yes' )
				: ( $network
					? __( '设置子站默认加速策略与覆盖权限。', 'wp-china-yes' )
					: __( '常用开关即时生效；切换场景或高级参数后点击右上角保存。', 'wp-china-yes' ) ) );

		$aside = '';
		if ( ! $locked ) {
			if ( ! $network ) {
				$aside .= \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '配置向导', 'wp-china-yes' ),
						'href'    => KitUi::page_url( 'wpcy', false, array( 'view' => 'wizard' ) ),
						'variant' => 'secondary',
					)
				) . ' ';
			}
			$aside .= \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '保存设置', 'wp-china-yes' ),
					'type'    => 'submit',
					'variant' => 'primary',
					'form'    => 'wpcy-settings-form',
				)
			);
		}

		\Wenpai_Admin_Shell::page_head( __( '设置', 'wp-china-yes' ), $lede, $aside );

		echo '<div class="wenpai-stack" data-wpcy-screen="settings">';
		MultisiteUi::render_scope_banner( $network, $settings );
		if ( ! $network ) {
			AgentViewHelpers::render_minimal_mode_bar( $settings );
			AgentViewHelpers::render_agent_lock_banner( $settings );
		}
		if ( $locked && ! $soft_locked ) {
			\Wenpai_Admin_UI::notice(
				array(
					'tone' => 'info',
					'text' => __( '当前加速策略由网络管理员统一配置；如需单独调整，请在网络后台开启「允许子站覆盖」。', 'wp-china-yes' ),
				)
			);
		}

		$preset_map = array();
		foreach ( Profile::matrix() as $p_key => $p_cfg ) {
			$pc                   = $p_cfg['connectivity'];
			$wc_p                 = isset( $pc['woocommerce'] ) && is_array( $pc['woocommerce'] ) ? $pc['woocommerce'] : array();
			$preset_map[ $p_key ] = array(
				'wordpress_org'   => $pc['wordpress_org'],
				'public_assets'   => $pc['public_assets']['scope'],
				'avatar'          => $pc['avatar'],
				'icon_photos'     => $pc['icon_photos']['enabled'],
				'captcha'         => (string) ( $pc['captcha'] ?? 'recaptcha_net' ),
				'heartbeat'       => 'on' === $pc['heartbeat'],
				'dashboard_feeds' => 'block' === $pc['dashboard_feeds'],
				'woocommerce'     => array(
					'payment_bypass'    => ! array_key_exists( 'payment_bypass', $wc_p ) || (bool) $wc_p['payment_bypass'],
					'geoip_accel'       => ! array_key_exists( 'geoip_accel', $wc_p ) || (bool) $wc_p['geoip_accel'],
					'block_admin_noise' => ! array_key_exists( 'block_admin_noise', $wc_p ) || (bool) $wc_p['block_admin_noise'],
				),
			);
		}
		$presets_json = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $preset_map ) : (string) json_encode( $preset_map ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback for standalone unit tests.
		echo '<form id="wpcy-settings-form" class="wenpai-stack" data-wpcy-network="' . ( $network ? '1' : '0' ) . '" data-wpcy-profile-presets="' . esc_attr( $presets_json ) . '">';

		\Wenpai_Admin_UI::card_open();
		$profile_disabled = MultisiteUi::is_field_disabled( 'profile', $locked, $network );
		\Wenpai_Admin_UI::section_title(
			array(
				'title'        => __( '站点场景', 'wp-china-yes' ),
				'control_html' => MultisiteUi::field_control_suffix( 'profile', $network ),
			)
		);
		echo '<div class="choice-cards">';
		$scenes = KitUi::scene_descriptions();
		foreach ( $scenes as $key => $info ) {
			$is_on = $profile === $key;
			$cls   = $is_on ? 'choice is-on' : 'choice';
			echo '<label class="' . esc_attr( $cls ) . '"><input type="radio" name="profile" value="' . esc_attr( $key ) . '"';
			checked( $is_on );
			disabled( $profile_disabled );
			echo '><span><span class="t">' . esc_html( $info[0] ) . '</span><span class="d">' . esc_html( $info[1] ) . '</span></span></label>';
		}
		echo '</div>';
		echo '<p class="section-desc wpcy-scene-dirty-hint" data-wpcy-scene-dirty-hint="1" hidden>'
			. esc_html__( '已按所选场景联动预览，点击右上角「保存设置」生效。', 'wp-china-yes' )
			. '</p>';
		\Wenpai_Admin_UI::card_close();

		$preset_btn   = ! $locked
			? \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '应用当前场景推荐', 'wp-china-yes' ),
					'type'    => 'button',
					'variant' => 'ghost',
					'size'    => 'sm',
					'attrs'   => array( 'data-wpcy-apply-preset' => '1' ),
				)
			)
			: '';
		$wpbridge_on  = ! $network && ConflictDetector::is_companion_active( 'wpbridge' );
		$wpstatic_on  = ! $network && ConflictDetector::is_companion_active( 'wpstatic' );
		$wpfonts_on   = ! $network && ConflictDetector::is_companion_active( 'wpfonts' );
		$wpavatar_on  = ! $network && ConflictDetector::is_companion_active( 'wpavatar' );
		$wpphoto_on   = ! $network && ConflictDetector::is_companion_active( 'wpphoto' );
		$wpcaptcha_on = ! $network && ConflictDetector::is_companion_active( 'wpcaptcha' );
		$wl_active    = ! empty( $wl['enabled'] );
		$takeover_ui  = static function ( string $slug, string $file, string $short_name ) use ( $wl_active ): array {
			$pill_text = $wl_active
				? __( '已加速', 'wp-china-yes' )
				/* translators: %s: companion plugin short name */
				: sprintf( __( '已由%s接管', 'wp-china-yes' ), $short_name );
			return array(
				'pill'    => array(
					'text'  => $pill_text,
					'state' => 'ok',
				),
				'control' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '打开设置', 'wp-china-yes' ),
						'href'    => ConflictDetector::resolve_companion_admin_url( $slug, $file ),
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				),
			);
		};

		\Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '核心加速', 'wp-china-yes' ),
				'tile'              => false,
				'head_control_html' => $preset_btn,
			)
		);
		$render_core_row = static function ( string $icon, string $title, string $tip, string $toggle_name, bool $checked, ?array $takeover, string $lock_key, string $brand = '', ?bool $scope_admin_only = null ) use ( $locked, $network, $hide_brand ): void {
			$row_disabled = MultisiteUi::is_field_disabled( $lock_key, $locked, $network );
			$suffix       = MultisiteUi::field_control_suffix( $lock_key, $network );
			$toggle_attrs = array( 'data-wpcy-instant' => '1' );
			if ( $row_disabled ) {
				$toggle_attrs['data-wpcy-net-locked'] = '1';
			}
			$scope_badge = '';
			if ( null === $takeover && null !== $scope_admin_only ) {
				$scope_badge = \Wenpai_Admin_UI::pill_html(
					array(
						'text'  => __( '仅后台', 'wp-china-yes' ),
						'state' => 'mute',
						'class' => 'wpcy-scope-badge',
						'attrs' => array(
							'data-wpcy-scope-badge' => $toggle_name,
							'hidden'                => ! $scope_admin_only,
						),
					)
				);
			}
			$ctl_html  = null !== $takeover ? $takeover['control'] : KitUi::switch_control( $toggle_name, $checked, $row_disabled, $toggle_attrs );
			$brand_svg = ( ! $hide_brand && '' !== $brand )
				? BrandIcons::ui_svg( $brand, 'wpcy-brand-svg wpcy-brand-svg--row' )
				: '';
			$row_args  = array(
				'icon'         => $icon,
				'icon_html'    => $brand_svg,
				'title'        => $title,
				'tip'          => $tip,
				'control_html' => $scope_badge . $ctl_html . $suffix,
			);
			if ( null !== $takeover ) {
				$row_args['pill'] = $takeover['pill'];
			}
			\Wenpai_Admin_UI::row( $row_args );
		};

		$wporg_tk   = $wpbridge_on ? $takeover_ui( 'wpbridge', 'wpbridge/wpbridge.php', __( '云桥', 'wp-china-yes' ) ) : null;
		$static_tk  = $wpstatic_on ? $takeover_ui( 'wpstatic', 'wpstatic/wpstatic.php', __( '萌芽', 'wp-china-yes' ) ) : null;
		$fonts_tk   = $wpfonts_on ? $takeover_ui( 'wpfonts', 'wpfonts/wpfonts.php', __( '文风', 'wp-china-yes' ) ) : null;
		$avatar_tk  = $wpavatar_on ? $takeover_ui( 'wpavatar', 'wpavatar/wpavatar.php', __( '初认', 'wp-china-yes' ) ) : null;
		$photo_tk   = $wpphoto_on ? $takeover_ui( 'wpphoto', 'wpphoto/wpphoto.php', __( '墨图', 'wp-china-yes' ) ) : null;
		$captcha_tk = $wpcaptcha_on ? $takeover_ui( 'wpcaptcha', 'wpcaptcha/wpcaptcha.php', __( '无言', 'wp-china-yes' ) ) : null;

		$render_core_row(
			'cloud',
			$wl_active ? __( 'WordPress.org 镜像与中文语言包', 'wp-china-yes' ) : __( 'WenPai.org 镜像与中文语言包', 'wp-china-yes' ),
			$wpbridge_on
				? ( $wl_active
					? __( '生态插件目录与更新通道已由独立插件接管；下方折叠高级区仅保留停用后的回退配置。', 'wp-china-yes' )
					: __( '生态插件目录与更新通道已由云桥接管；下方折叠高级区仅保留停用独立插件后的回退配置。', 'wp-china-yes' ) )
				: __( '加速核心、插件、主题更新与简体中文语言包，异常自动回退官方源。', 'wp-china-yes' ),
			'wporg_enabled',
			'off' !== $mirror,
			$wporg_tk,
			'connectivity.wordpress_org',
			'wpbridge'
		);
		$render_core_row(
			'flash',
			$wl_active ? __( '公共前端库加速', 'wp-china-yes' ) : __( 'adminCDN 公共前端库加速', 'wp-china-yes' ),
			$wpstatic_on
				? ( $wl_active
					? __( '静态库托管与白名单规则已由独立插件接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' )
					: __( '静态库托管与白名单规则已由萌芽接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' ) )
				: __( '加速 CDNJS、jsDelivr、Google Ajax 与 Emoji 公共静态资源。', 'wp-china-yes' ),
			'public_assets_enabled',
			$cdn_on,
			$static_tk,
			'connectivity.public_assets.scope',
			'admincdn',
			'admin' === $scope && $cdn_on
		);
		$render_core_row(
			'feather',
			$wl_active ? __( '公共字体加速', 'wp-china-yes' ) : __( 'Windfonts 字体加速', 'wp-china-yes' ),
			$wpfonts_on
				? ( $wl_active
					? __( '网页字体托管与按需子集加载已由独立插件接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' )
					: __( 'Google fonts 加速、网页字体托管与按需子集加载已由文风云接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' ) )
				: ( $wl_active
					? __( '加速 Google Fonts 网页字体加载，异常自动回退官方源。', 'wp-china-yes' )
					: __( '由 adminCDN 提供底层节点加速 Google Fonts 网页字体，服务文风字体生态。', 'wp-china-yes' ) ),
			'windfonts_fonts_enabled',
			$fonts_on,
			$fonts_tk,
			'connectivity.public_assets.scope',
			'windfonts',
			'admin' === $scope && $fonts_on
		);
		$render_core_row(
			'image',
			$wl_active ? __( '公共头像加速', 'wp-china-yes' ) : __( 'Cravatar 公共头像加速', 'wp-china-yes' ),
			$wpavatar_on
				? ( $wl_active
					? __( '头像源切换、首字头像与本地缓存已由独立插件接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' )
					: __( '头像源切换、首字头像与本地缓存已由初认接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' ) )
				: __( '替代 Gravatar，提升评论区与后台头像加载速度。', 'wp-china-yes' ),
			'avatar_enabled',
			'off' !== $avatar,
			$avatar_tk,
			'connectivity.avatar',
			'cravatar'
		);
		$render_core_row(
			'sparkle',
			$wl_active ? __( '图标与免版权图库', 'wp-china-yes' ) : __( 'MotuCloud 图标与免版权图库', 'wp-china-yes' ),
			$wpphoto_on
				? ( $wl_active
					? __( '矢量图标与免版权配图检索已由独立插件接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' )
					: __( '矢量图标与免版权配图检索已由墨图接管；下方折叠高级区仅作停用后的回退配置。', 'wp-china-yes' ) )
				: __( '加速编辑器矢量图标与免版权图库检索接口。', 'wp-china-yes' ),
			'icon_photos_enabled',
			'off' !== $icon_mode,
			$photo_tk,
			'connectivity.icon_photos.enabled',
			'motucloud',
			'admin' === $icon_mode
		);
		$render_core_row(
			'shield-check',
			$wl_active ? __( '人机验证加速', 'wp-china-yes' ) : __( 'WordYeah 人机验证加速', 'wp-china-yes' ),
			$wpcaptcha_on
				? ( $wl_active
					? __( '登录与表单人机验证已由独立插件接管；下方折叠高级区仅保留停用后的回退配置。', 'wp-china-yes' )
					: __( '登录与表单人机验证已由无言核验接管；下方折叠高级区仅保留停用后的回退配置。', 'wp-china-yes' ) )
				: ( $wl_active
					? __( '将主题与表单插件中的 reCAPTCHA 切换为官方 recaptcha.net 直连通道，保障前后端验证顺畅。', 'wp-china-yes' )
					: __( '将主题与表单插件中的 Google reCAPTCHA 切换为官方 recaptcha.net 直连通道（不做第三方反代）；推荐搭配文派验证（无言核验）实现海内外双引擎兜底。', 'wp-china-yes' ) ),
			'captcha_enabled',
			'off' !== $captcha_mode,
			$captcha_tk,
			'connectivity.captcha'
		);

		$auto_hint    = '<p class="hint wpcy-auto-recommend-hint" data-wpcy-auto-recommend-hint="1"' . ( $auto_recommend ? '' : ' hidden' ) . '>'
			. esc_html__( '已按站点场景自动托管，关闭后可手工调整。', 'wp-china-yes' )
			. '</p>';
		$adv_html     = KitUi::field_row_checkbox(
			'auto_recommend',
			__( '使用推荐设置', 'wp-china-yes' ),
			__( '按站点场景自动选择线路与参数。', 'wp-china-yes' ),
			$auto_recommend,
			$locked,
			$auto_hint
		);
		$adv_html    .= '<div data-wpcy-adv-manual="1"' . ( $auto_recommend ? ' class="wpcy-adv-manual--locked"' : '' ) . '>';
		$lock_wporg   = MultisiteUi::is_field_disabled( 'connectivity.wordpress_org', $locked, $network );
		$lock_scope   = MultisiteUi::is_field_disabled( 'connectivity.public_assets.scope', $locked, $network );
		$lock_avt     = MultisiteUi::is_field_disabled( 'connectivity.avatar', $locked, $network );
		$lock_photo   = MultisiteUi::is_field_disabled( 'connectivity.icon_photos.enabled', $locked, $network );
		$lock_captcha = MultisiteUi::is_field_disabled( 'connectivity.captcha', $locked, $network );
		$lock_hb      = MultisiteUi::is_field_disabled( 'connectivity.heartbeat', $locked, $network );
		$lock_feed    = MultisiteUi::is_field_disabled( 'connectivity.dashboard_feeds', $locked, $network );
		$tag_locked   = static function ( string $html, bool $net_locked ): string {
			if ( ! $net_locked ) {
				return $html;
			}
			return (string) preg_replace( '/<(select|input)/', '<$1 data-wpcy-net-locked="1"', $html, 1 );
		};
		$adv_html    .= $tag_locked(
			KitUi::field_row_select(
				'wporg_mirror',
				__( 'WordPress.org 下载源', 'wp-china-yes' ),
				'',
				array(
					'auto' => $wl_active ? __( '国内自建加速镜像（异常自动回退）', 'wp-china-yes' ) : __( '国内 WenPai.org 自建加速镜像（异常自动回退）', 'wp-china-yes' ),
					'off'  => __( '直连 WordPress.org 官方源', 'wp-china-yes' ),
				),
				$mirror,
				$auto_recommend || $lock_wporg
			),
			$lock_wporg
		);
		$adv_html    .= $tag_locked(
			KitUi::field_row_select(
				'public_assets_scope',
				__( '公共前端库生效范围', 'wp-china-yes' ),
				__( '跨境站建议选「仅后台」，避免改写海外访客前台资源。', 'wp-china-yes' ),
				array(
					'both'     => __( '后台与前台同时加速', 'wp-china-yes' ),
					'admin'    => __( '仅后台加速', 'wp-china-yes' ),
					'frontend' => __( '仅前台加速', 'wp-china-yes' ),
					'off'      => __( '未开启', 'wp-china-yes' ),
				),
				$scope,
				$auto_recommend || $lock_scope
			),
			$lock_scope
		);
		$adv_html    .= $tag_locked(
			KitUi::field_row_select(
				'avatar_source',
				$wl_active ? __( '公共头像加速线路', 'wp-china-yes' ) : __( 'Cravatar 头像线路', 'wp-china-yes' ),
				'',
				array(
					'cravatar_cn'     => $wl_active ? __( '国内加速线路', 'wp-china-yes' ) : __( 'Cravatar 中国线路', 'wp-china-yes' ),
					'cravatar_global' => $wl_active ? __( '国际加速线路', 'wp-china-yes' ) : __( 'Cravatar 国际线路', 'wp-china-yes' ),
					'off'             => __( '未开启（使用原始 Gravatar）', 'wp-china-yes' ),
				),
				$avatar,
				$auto_recommend || $lock_avt
			),
			$lock_avt
		);
		$adv_html    .= $tag_locked(
			KitUi::field_row_select(
				'icon_photos_mode',
				__( '图标与图库镜像范围', 'wp-china-yes' ),
				'',
				array(
					'on'    => __( '后台与前台同时加速', 'wp-china-yes' ),
					'admin' => __( '仅后台加速', 'wp-china-yes' ),
					'off'   => __( '未开启', 'wp-china-yes' ),
				),
				$icon_mode,
				$auto_recommend || $lock_photo
			),
			$lock_photo
		);
		$adv_html    .= $tag_locked(
			KitUi::field_row_select(
				'captcha_mode',
				__( '人机验证线路', 'wp-china-yes' ),
				'',
				array(
					'recaptcha_net' => __( '官方 recaptcha.net 直连通道', 'wp-china-yes' ),
					'off'           => __( '未开启（保持原地址）', 'wp-china-yes' ),
				),
				$captcha_mode,
				$auto_recommend || $lock_captcha
			),
			$lock_captcha
		);
		$adv_html    .= $tag_locked(
			KitUi::field_row_checkbox( 'heartbeat', __( '降低后台心跳频率', 'wp-china-yes' ), __( '停用仪表盘轮询，编辑器自动保存间隔调整为 60 秒', 'wp-china-yes' ), $heartbeat, $auto_recommend || $lock_hb ),
			$lock_hb
		);
		$adv_html    .= $tag_locked(
			KitUi::field_row_checkbox( 'dashboard_feeds', __( '屏蔽仪表盘外部资讯', 'wp-china-yes' ), __( '跳过后台首页对海外官方活动与英文新闻源的连接', 'wp-china-yes' ), $feeds, $auto_recommend || $lock_feed ),
			$lock_feed
		);
		$adv_html    .= '</div>';

		$scope_summary = 'off' === $scope
			? __( '前端库未开启', 'wp-china-yes' )
			: ( 'admin' === $scope
				? __( '前端库仅后台', 'wp-china-yes' )
				: ( 'frontend' === $scope
					? __( '前端库仅前台', 'wp-china-yes' )
					: __( '前端库已开启', 'wp-china-yes' ) ) );
		$summary       = ( $auto_recommend ? __( '自动推荐', 'wp-china-yes' ) . ' · ' : '' )
			. ( 'off' === $mirror ? __( '直连官方源', 'wp-china-yes' ) : __( '国内镜像', 'wp-china-yes' ) )
			. ' · ' . $scope_summary
			. ' · ' . ( $heartbeat ? __( '心跳已降频', 'wp-china-yes' ) : __( '默认心跳频率', 'wp-china-yes' ) );

		$fold_html = \Wenpai_Admin_UI::fold_list_html(
			array(
				'items' => array(
					array(
						'icon'      => 'settings',
						'title'     => __( '高级线路与后台参数', 'wp-china-yes' ),
						'desc'      => $summary,
						'body_html' => $adv_html,
					),
				),
			)
		);
		$fold_html = str_replace(
			'<span class="wenpai-fold__desc">',
			'<span class="wenpai-fold__desc" data-wpcy-adv-summary="1">',
			$fold_html
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped kit fold_list_html output with static data attribute.
		echo $fold_html;
		\Wenpai_Admin_UI::card_close();

		if ( WooCommerceModule::is_woocommerce_active() ) {
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( 'WooCommerce 专项优化', 'wp-china-yes' ),
					'tile'  => false,
					'attrs' => array( 'data-wpcy-wc-card' => '1' ),
				)
			);
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => 'shield-check',
					'title'        => __( '支付网关与结账页零干扰保护', 'wp-china-yes' ),
					'tip'          => __( '自动放行 Stripe、PayPal、Apple Pay、Google Pay、Adyen、Klarna、Square、Razorpay、Braintree 与 3DS 验证脚本，并跳过购物车、结账页及 wc-api/wc-ajax 回调接口的前端改写。', 'wp-china-yes' ),
					'control_html' => KitUi::toggle_control( 'wc_payment_bypass', $wc_pay_bypass, $locked ),
				)
			);
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => 'map',
					'title'        => __( 'IP 地理位置检测加速', 'wp-china-yes' ),
					'tip'          => __( '优先读取 CDN 边缘国家响应头实现零延迟定位，并启用 24 小时哈希缓存；国内与混合场景同时补充国内可达的定位接口，避免海外查询超时。', 'wp-china-yes' ),
					'control_html' => KitUi::toggle_control( 'wc_geoip_accel', $wc_geoip_accel, $locked ),
				)
			);
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => 'equalizer',
					'title'        => __( '跳过 WooCommerce 后台海外营销与推送', 'wp-china-yes' ),
					'tip'          => __( '关闭后台扩展市场推荐与远程收件箱推送请求以减少卡顿，不影响订单、支付、退款、物流与税率等核心交易功能。', 'wp-china-yes' ),
					'control_html' => KitUi::toggle_control( 'wc_block_admin_noise', $wc_block_noise, $locked ),
				)
			);
			\Wenpai_Admin_UI::card_close();
		}

		if ( $network ) {
			MultisiteUi::render_network_policy_card( $settings );
			echo '</form>';
		} else {
			echo '</form>';
			$is_minimal = UiMode::is_minimal( $settings );
			$suite_lbl  = ( $wl['enabled'] && '' !== $wl['brand_name'] )
				? $wl['brand_name']
				: __( '文派', 'wp-china-yes' );
			\Wenpai_Admin_UI::card_open(
				array(
					'title' => __( '后台界面与菜单', 'wp-china-yes' ),
					'tile'  => false,
					'attrs' => array(
						'id'                      => 'wpcy-ui-prefs',
						'data-wpcy-ui-prefs-card' => '1',
					),
				)
			);
			AgentViewHelpers::render_mode_selector_row( $settings, $locked );
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => 'equalizer',
					'title'        => $wl_active
						? sprintf( /* translators: %s: left sidebar parent menu name */ __( '将配套插件收纳到「%s」菜单下', 'wp-china-yes' ), $suite_lbl )
						: sprintf( /* translators: %s: left sidebar parent menu name */ __( '将文派系列插件收纳到「%s」菜单下', 'wp-china-yes' ), $suite_lbl ),
					'tip'          => $wl_active
						? sprintf( /* translators: %s: left sidebar parent menu name */ __( '开启后将已启用的配套扩展插件整理收纳到左侧「%s」主菜单下，并自动清理原位置重复入口。', 'wp-china-yes' ), $suite_lbl )
						: __( '开启后按三核规则整理左侧菜单并自动清理原位置残留：基础与运维插件收纳至「文派」，字体与图库收纳至「笔笙」，小蜜蜂等 AI 协同收纳至「心思」（未安装笔笙或心思时自动归入「文派」）。', 'wp-china-yes' ),
					'control_html' => KitUi::toggle_control( 'admin_group_suite_menus', $group_menus, $locked ),
				)
			);
			if ( ! $is_minimal ) {
				$naming_mode = SuiteMenuHelper::resolve_naming_mode( $settings );
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'layout',
						'title'        => __( '插件菜单名称风格', 'wp-china-yes' ),
						'tip'          => $wl_active
							? __( '切换配套扩展插件的侧栏子菜单名称风格；启用全套白标时子菜单自动使用简洁功能名称。', 'wp-china-yes' )
							: __( '切换全站文派插件的菜单显示名称：品牌名称显示文派系列短名（如叶子、素格、心思、智储），功能名称直观标注用途（如加速、别名、智能、存储）。开启全套白标时以自定义品牌名为准。', 'wp-china-yes' ),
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
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'image',
						'title'        => __( '品牌图标风格', 'wp-china-yes' ),
						'desc'         => ! $icon_can_switch ? __( '开启建站机构 OEM 后可切换为极简字体图标。', 'wp-china-yes' ) : '',
						'tip'          => $icon_can_switch ? __( '切换插件品牌图标与极简字体图标样式。', 'wp-china-yes' ) : '',
						'control_html' => \Wenpai_Admin_UI::seg_radio_html(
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
						),
					)
				);
			}
			$wl_url = KitUi::page_url( 'wpcy-features', false, array( 'module' => 'whitelabel' ) );
			if ( $is_minimal ) {
				$oem_entitled = ! empty( $wl['entitled'] );
				$oem_pill_txt = ! $oem_entitled
					? __( '需授权', 'wp-china-yes' )
					: ( ! empty( $wl['locked'] ) ? __( '常量锁定', 'wp-china-yes' ) : ( ! empty( $wl['enabled'] ) ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ) ) );
				$oem_pill_st  = ! empty( $wl['enabled'] ) ? 'ok' : 'mute';
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'sparkle',
						'state'        => ! empty( $wl['enabled'] ) ? 'ok' : '',
						'title'        => __( '建站机构 OEM', 'wp-china-yes' ),
						'tip'          => __( '统一替换品牌名、图标风格、反馈/文档链接、作者信息与代理商入口。', 'wp-china-yes' ),
						'pill'         => array(
							'text'  => $oem_pill_txt,
							'state' => $oem_pill_st,
						),
						'control_html' => \Wenpai_Admin_UI::button_html(
							array(
								'label'   => ! $oem_entitled ? __( '查看白标项', 'wp-china-yes' ) : __( '配置', 'wp-china-yes' ),
								'href'    => $wl_url,
								'variant' => ! $oem_entitled ? 'secondary' : 'ghost',
								'size'    => 'sm',
							)
						),
					)
				);
			}
			if ( ! empty( $wl['enabled'] ) ) {
				$agency_on  = ! empty( $wl['agency_mode'] );
				$agency_key = (string) $wl['agency_key'];
				$agency_ctl = KitUi::toggle_control( 'wl_agency_mode', $agency_on, $locked || $wl['locked'] )
					. \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '配置密钥', 'wp-china-yes' ),
							'href'    => $wl_url,
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					);
				$agency_row = array(
					'icon'         => 'shield-check',
					'state'        => $agency_on ? 'ok' : '',
					'title'        => __( '代理商模式', 'wp-china-yes' ),
					'tip'          => __( '隐藏侧栏菜单，仅限专属地址访问。', 'wp-china-yes' ),
					'control_html' => $agency_ctl,
				);
				if ( $agency_on ) {
					$agency_row['pill'] = array(
						'text'  => __( '已隐藏菜单', 'wp-china-yes' ),
						'state' => 'ok',
					);
				}
				\Wenpai_Admin_UI::row( $agency_row );
				if ( $agency_on && '' !== $agency_key ) {
					$entry_url = AgencyMode::entry_url( $agency_key );
					$copy_html = \Wenpai_Admin_UI::copy_button_html(
						array(
							'text'    => $entry_url,
							'label'   => __( '复制入口', 'wp-china-yes' ),
							'variant' => 'secondary',
							'class'   => 'btn-sm',
						)
					);
					echo '<div class="wpcy-agency-callout"><div class="wpcy-agency-entry"><span>' . esc_html__( '专属入口：', 'wp-china-yes' ) . '</span><code>' . esc_html( $entry_url ) . '</code>';
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped kit copy_button_html output.
					echo $copy_html;
					echo '</div><p class="section-desc">' . esc_html__( "应急解锁常量：define('WPCY_AGENCY_UNLOCK', true);", 'wp-china-yes' ) . '</p></div>';
				}
			}
			\Wenpai_Admin_UI::card_close();
		}
		if ( ! $locked ) {
			\Wenpai_Admin_UI::savebar(
				array(
					'form'         => 'wpcy-settings-form',
					'submit_label' => __( '保存设置', 'wp-china-yes' ),
				)
			);
		}
		echo '</div>';
	}
}
