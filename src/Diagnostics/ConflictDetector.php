<?php
/**
 * Detects third-party overlapping/broken acceleration plugins and active WenPai companion synergies.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides runtime handoff checks and structured conflict/synergy reports for Overview, Diagnose, and Wizard.
 */
final class ConflictDetector {
	use ConflictDetectorScanTrait;

	/**
	 * Allowlisted WenPai companion plugin metadata keyed by plugin slug.
	 *
	 * @var array<string, array{file: string, const: string, name: string, top: bool, pages: list<string>, installable: bool, url: string, synergy: string}>
	 */
	public const COMPANIONS = array(
		'wpavatar'               => array(
			'file'        => 'wpavatar/wpavatar.php',
			'const'       => 'WPAVATAR_VERSION',
			'name'        => '文派头像（WPAvatar）',
			'top'         => false,
			'pages'       => array( 'wpavatar-settings', 'wpavatar' ),
			'installable' => true,
			'url'         => 'https://wpcy.com/avatar',
			'synergy'     => '头像源切换、首字头像生成与本地缓存已自动交由文派头像接管，避免双重过滤。',
		),
		'wpfonts'                => array(
			'file'        => 'wpfonts/wpfonts.php',
			'const'       => 'WPFONTS_VERSION',
			'name'        => '文派字库（WPFonts）',
			'top'         => false,
			'pages'       => array( 'wpfonts', 'windfonts', 'wpwebfonts' ),
			'installable' => false,
			'url'         => 'https://wpcy.com/webfonts',
			'synergy'     => '中文字体切片与区块编辑器字体库已与文派字库协同工作。',
		),
		'wpsss'                  => array(
			'file'        => 'wpsss/wpsss.php',
			'const'       => 'WPSSS_VERSION',
			'name'        => '文派智储（WPSSS）',
			'top'         => true,
			'pages'       => array( 'wpsss' ),
			'installable' => true,
			'url'         => 'https://wpcy.com/wpsss',
			'synergy'     => '媒体库对象存储同步与自定义加速域名已由文派智储接管。',
		),
		'wpslug'                 => array(
			'file'        => 'wpslug/wpslug.php',
			'const'       => 'WPSLUG_VERSION',
			'name'        => '文派素格（WPSlug）',
			'top'         => false,
			'pages'       => array( 'wpslug' ),
			'installable' => true,
			'url'         => 'https://wpcy.com/slug',
			'synergy'     => '中文标题与媒体文件名转别名已由文派素格协同管理。',
		),
		'wpmind'                 => array(
			'file'        => 'wpmind/wpmind.php',
			'const'       => 'WPMIND_VERSION',
			'name'        => '文派心思（WPMind）',
			'top'         => true,
			'pages'       => array( 'wpmind' ),
			'installable' => true,
			'url'         => 'https://wpcy.com/mind',
			'synergy'     => '多模型 AI 接口路由与 GEO 搜索优化已由文派心思接管。',
		),
		'wpbridge'               => array(
			'file'        => 'wpbridge/wpbridge.php',
			'const'       => 'WPBRIDGE_VERSION',
			'name'        => '文派云桥（WPBridge）',
			'top'         => true,
			'pages'       => array( 'wpbridge' ),
			'installable' => true,
			'url'         => 'https://wpcy.com/bridge',
			'synergy'     => '生态插件目录浏览与商业更新通道已与文派云桥协同联动。',
		),
		'wpstatic'               => array(
			'file'        => 'wpstatic/wpstatic.php',
			'const'       => 'WPSTATIC_VERSION',
			'name'        => '萌芽静态加速（WPStatic）',
			'top'         => false,
			'pages'       => array( 'wpstatic', 'admincdn', 'wp-admincdn' ),
			'installable' => false,
			'url'         => 'https://wpcy.com/static',
			'synergy'     => '核心静态文件托管与公共库白名单已由萌芽静态加速接管。',
		),
		'wpcomments'             => array(
			'file'        => 'wpcomments/wpcomments.php',
			'const'       => 'WPCOMMENTS_VERSION',
			'name'        => '文派品注（WPComments）',
			'top'         => false,
			'pages'       => array( 'wpcomments-settings', 'wpcomments' ),
			'installable' => true,
			'url'         => 'https://wpcy.com/comments',
			'synergy'     => '评论审核流转与快捷回复模板已由文派品注接管。',
		),
		'wp-chinese-converter'   => array(
			'file'        => 'wp-chinese-converter/wp-chinese-converter.php',
			'const'       => 'WPCC_VERSION',
			'name'        => '文派译词（WPCC）',
			'top'         => false,
			'pages'       => array( 'wp-chinese-converter' ),
			'installable' => true,
			'url'         => 'https://wpcy.com/chinese-converter',
			'synergy'     => '多地区中文简繁转换与语言切换标记已由文派译词接管。',
		),
		'wpphoto'                => array(
			'file'        => 'wpphoto/wpphoto.php',
			'const'       => 'WPPHOTO_VERSION',
			'name'        => '墨图图库（WPPhoto）',
			'top'         => true,
			'pages'       => array( 'wpphoto' ),
			'installable' => false,
			'url'         => 'https://wpcy.com/photo',
			'synergy'     => '矢量图标检索与免版权配图插入已由墨图图库接管。',
		),
		'wpicp'                  => array(
			'file'        => 'wpicp/wpicp.php',
			'const'       => 'WPICP_VERSION',
			'name'        => '文派备案（WPICP）',
			'top'         => false,
			'pages'       => array( 'wpicp', 'wpicp_license_settings' ),
			'installable' => false,
			'url'         => 'https://wpcy.com/icp',
			'synergy'     => '前台页脚工信部 ICP 与公安联网备案标识已由文派备案接管。',
		),
		'bisheng'                => array(
			'file'        => 'bisheng/bisheng.php',
			'const'       => 'BISHENG_VERSION',
			'name'        => '笔笙编辑器（Bisheng）',
			'top'         => true,
			'pages'       => array( 'bisheng' ),
			'installable' => false,
			'url'         => 'https://bisheng.wenpai.cn',
			'synergy'     => 'AI 原生可视化 HTML 页面编辑与站点品牌样式已与笔笙编辑器协同。',
		),
		'wpdocs'                 => array(
			'file'        => 'wpdocs/wpdocs.php',
			'const'       => 'WPDOCS_VERSION',
			'name'        => '文派文档（WPDocs）',
			'top'         => true,
			'pages'       => array( 'wpdocs' ),
			'installable' => false,
			'url'         => 'https://wpcy.com/document',
			'synergy'     => '站点知识库与帮助文档目录已由文派文档协同管理。',
		),
		'wpbee'                  => array(
			'file'        => 'wpbee/wpbee.php',
			'const'       => 'WPBEE_VERSION',
			'name'        => '文派小蜜蜂（WPBee）',
			'top'         => false,
			'pages'       => array( 'wpbee' ),
			'installable' => false,
			'url'         => 'https://wpbee.com',
			'synergy'     => '多站点集中托管与远程运维通道已由文派小蜜蜂协同管理。',
		),
		'wpcaptcha'              => array(
			'file'        => 'wpcaptcha/wpcaptcha.php',
			'const'       => 'WPCAPTCHA_VERSION',
			'name'        => '文派验证（WPCaptcha）',
			'top'         => false,
			'pages'       => array( 'wpcaptcha' ),
			'installable' => false,
			'url'         => 'https://wpcy.com/captcha',
			'synergy'     => '登录与表单人机验证防护已由文派验证协同管理。',
		),
		'wpdate'                 => array(
			'file'        => 'wpdate/wpdate.php',
			'const'       => 'WPDATE_VERSION',
			'name'        => '文派日历（WPDate）',
			'top'         => false,
			'pages'       => array( 'wpdate' ),
			'installable' => false,
			'url'         => 'https://wpcy.com/date',
			'synergy'     => '中文农历、节气与日程显示已由文派日历协同管理。',
		),
		'wpmaps'                 => array(
			'file'        => 'wpmaps/wpmaps.php',
			'const'       => 'WPMAPS_VERSION',
			'name'        => '文派地图（WPMaps）',
			'top'         => false,
			'pages'       => array( 'wpmaps' ),
			'installable' => false,
			'url'         => 'https://maps.motucloud.com/',
			'synergy'     => '国内地图嵌入与位置名片展示已由文派地图协同管理。',
		),
		'wp-multisite-dashboard' => array(
			'file'        => 'wp-multisite-dashboard/wp-multisite-dashboard.php',
			'const'       => 'WPMUD_VERSION',
			'name'        => '文派多站点仪表盘（WPMultisite Dashboard）',
			'top'         => false,
			'pages'       => array( 'wpmud', 'wp-multisite-dashboard' ),
			'installable' => false,
			'url'         => 'https://wpmultisite.com',
			'synergy'     => '多站点网络总览与子站点批量运维已由文派多站点仪表盘协同管理。',
		),
	);

	/**
	 * Known third-party overlapping or defunct acceleration plugin signatures keyed by directory slug.
	 *
	 * @var array<string, array{name: string, category: string, level: string, reason: string}>
	 */
	private const CONFLICT_RULES = array(
		'useso-take-over-google'         => array(
			'name'     => '360 前端公共库替换（Useso）',
			'category' => 'assets',
			'level'    => 'bad',
			'reason'   => 'useso.com 节点早已停服关闭，继续开启会导致后台与前台请求长时间卡顿超时，建议立即停用。',
		),
		'wp-china-plus'                  => array(
			'name'     => 'WP-China-Plus',
			'category' => 'mirror',
			'level'    => 'warn',
			'reason'   => '与文派叶子同挂更新镜像和静态源替换钩子，同时启用会导致请求地址被重复改写，建议仅保留一款。',
		),
		'kill-the-linktr'                => array(
			'name'     => 'Kill The Linktr / 旧版镜像替换',
			'category' => 'mirror',
			'level'    => 'warn',
			'reason'   => '与内置 WP.org 国内镜像通道重叠，建议停用旧插件由文派叶子统一提供健康回退保护。',
		),
		'faster-updates'                 => array(
			'name'     => 'Faster Updates 镜像插件',
			'category' => 'mirror',
			'level'    => 'warn',
			'reason'   => '同样拦截 api.wordpress.org 更新请求，双插件并存易引发证书或下载源冲突。',
		),
		'google-font-fix'                => array(
			'name'     => 'Google Font Fix',
			'category' => 'assets',
			'level'    => 'warn',
			'reason'   => '旧版 Google 字体替换插件节点陈旧，且与内置 adminCDN 静态加速重复处理同一外部资源。',
		),
		'replace-google-fonts'           => array(
			'name'     => 'Replace Google Fonts',
			'category' => 'assets',
			'level'    => 'warn',
			'reason'   => '与文派叶子公共前端库加速范围重叠，建议停用旧替换插件以免二次改写样式地址。',
		),
		'disable-google-fonts'           => array(
			'name'     => 'Disable Google Fonts',
			'category' => 'assets',
			'level'    => 'warn',
			'reason'   => '直接清空字体样式队列会导致主题预设字族失效；保留文派叶子即可通过国内节点高速加载。',
		),
		'remove-google-fonts-references' => array(
			'name'     => 'Remove Google Fonts References',
			'category' => 'assets',
			'level'    => 'warn',
			'reason'   => '全页正则剥离字体链接会拦截 adminCDN 国内替换，无需与文派叶子同时开启。',
		),
		'gravatar-china'                 => array(
			'name'     => 'Gravatar China 头像替换',
			'category' => 'avatar',
			'level'    => 'warn',
			'reason'   => '与内置 Cravatar 头像通道重复挂载 get_avatar_url 钩子，建议只保留一处。',
		),
		'geekzu-gravatar'                => array(
			'name'     => '极客族 Gravatar 替换',
			'category' => 'avatar',
			'level'    => 'warn',
			'reason'   => '旧版头像源与内置 Cravatar 通道重复改写，停用后即可由 Cravatar 稳定加速。',
		),
	);

	/**
	 * Companion-conditional overlap rules (flagged when the corresponding WenPai companion is also active,
	 * or when two plugins in the same functional slot are active simultaneously).
	 *
	 * @var array<string, array{name: string, companion: string, level: string, reason: string}>
	 */
	private const COMPANION_OVERLAP_RULES = array(
		'wp-pinyin-slug'       => array(
			'name'      => 'WP Pinyin Slug',
			'companion' => 'wpslug',
			'level'     => 'warn',
			'reason'    => '与文派素格同挂 sanitize_title 钩子，双插件并存会导致文章或媒体别名被重复转写。',
		),
		'so-pinyin-slugs'      => array(
			'name'      => 'SO Pinyin Slugs',
			'companion' => 'wpslug',
			'level'     => 'warn',
			'reason'    => '与文派素格功能重叠，建议只保留一款拼音别名转换插件。',
		),
		'wenprise-pinyin-slug' => array(
			'name'      => 'Wenprise Pinyin Slug',
			'companion' => 'wpslug',
			'level'     => 'warn',
			'reason'    => '与文派素格同为标题转拼音插件，同时启用易引发固定链接二次截断。',
		),
		'aliyun-oss'           => array(
			'name'      => 'Aliyun OSS 第三方卸载插件',
			'companion' => 'wpsss',
			'level'     => 'warn',
			'reason'    => '与文派智储同时挂载媒体附件上传钩子会导致附件 URL 混乱，请仅保留一款存储插件。',
		),
		'wpcos'                => array(
			'name'      => 'WPCOS 腾讯云存储插件',
			'companion' => 'wpsss',
			'level'     => 'warn',
			'reason'    => '与文派智储同时接管媒体库会导致附件路径冲突，建议停用重复存储插件。',
		),
		'qiniu-cloud-storage'  => array(
			'name'      => '七牛云存储第三方插件',
			'companion' => 'wpsss',
			'level'     => 'warn',
			'reason'    => '与文派智储功能重叠，多插件同改媒体地址易导致前台缩略图失效。',
		),
	);

	/**
	 * Check whether a specific WenPai companion plugin is currently active.
	 *
	 * @param string $slug Companion plugin directory slug (e.g. `wpavatar`).
	 * @return bool
	 */
	public static function is_companion_active( string $slug ): bool {
		if ( ! isset( self::COMPANIONS[ $slug ] ) ) {
			return false;
		}
		$meta = self::COMPANIONS[ $slug ];
		if ( defined( $meta['const'] ) ) {
			return true;
		}
		$active_map = self::active_plugin_slugs();
		if ( isset( $active_map[ $slug ] ) ) {
			return true;
		}
		if ( 'wpstatic' === $slug ) {
			if ( defined( 'ADMINCDN_VERSION' ) || isset( $active_map['admincdn'] ) || isset( $active_map['wp-admincdn'] ) ) {
				return true;
			}
			if ( function_exists( 'apply_filters' ) && (bool) apply_filters( 'wpcy_admincdn_companion_active', false ) ) {
				return true;
			}
		}
		if ( 'wpfonts' === $slug ) {
			if ( defined( 'WINDFONTS_VERSION' ) || defined( 'WPWEBFONTS_VERSION' ) || isset( $active_map['windfonts'] ) || isset( $active_map['wpwebfonts'] ) ) {
				return true;
			}
			if ( function_exists( 'apply_filters' ) && (bool) apply_filters( 'wpcy_windfonts_companion_active', false ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a companion plugin currently has a public package available for one-click remote install.
	 *
	 * @param string $slug Companion plugin slug.
	 * @return bool
	 */
	public static function is_companion_installable( string $slug ): bool {
		return ! empty( self::COMPANIONS[ $slug ]['installable'] );
	}

	/**
	 * Resolve the live, guaranteed-accessible settings URL for an active companion plugin.
	 *
	 * Checks `Wenpai_Admin_Menu`, WordPress live `$_parent_pages` (across all candidate slugs such as
	 * `wpavatar-settings` vs `wpavatar` and `wpcomments-settings` vs `wpcomments`), and the plugin's
	 * own `plugin_action_links_*` filter before falling back safely.
	 *
	 * @param string $slug        Companion directory slug.
	 * @param string $plugin_file Optional relative plugin file path.
	 * @return string
	 */
	public static function resolve_companion_admin_url( string $slug, string $plugin_file = '' ): string {
		$adm_script = 'admin';
		$adm_file   = $adm_script . '.php';
		$meta       = self::COMPANIONS[ $slug ] ?? null;
		$candidates = null !== $meta ? $meta['pages'] : array( $slug );
		if ( ! in_array( $slug, $candidates, true ) ) {
			$candidates[] = $slug;
		}

		foreach ( $candidates as $cand ) {
			if ( class_exists( '\Wenpai_Admin_Menu', false ) && \Wenpai_Admin_Menu::owns_page( $cand ) ) {
				return (string) \Wenpai_Admin_Menu::url( $cand );
			}
		}

		$has_live_menu = isset( $GLOBALS['_parent_pages'] ) && is_array( $GLOBALS['_parent_pages'] ) && array() !== $GLOBALS['_parent_pages'];
		if ( $has_live_menu ) {
			$parents = $GLOBALS['_parent_pages'];
			foreach ( $candidates as $cand ) {
				if ( array_key_exists( $cand, $parents ) ) {
					$parent = (string) $parents[ $cand ];
					$entry  = ( '' !== $parent && ! array_key_exists( $parent, $parents ) ) ? $parent : $adm_file;
					$rel    = $entry . '?page=' . rawurlencode( $cand );
					return function_exists( 'admin_url' ) ? (string) admin_url( $rel ) : $rel;
				}
			}
		}

		$effective_file = '' !== $plugin_file ? $plugin_file : ( null !== $meta ? $meta['file'] : $slug . '/' . $slug . '.php' );
		if ( function_exists( 'apply_filters' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress plugin_action_links hook.
			$links = apply_filters( 'plugin_action_links_' . $effective_file, array() );
			if ( is_array( $links ) ) {
				foreach ( $links as $html ) {
					if ( is_string( $html ) && preg_match( '/href=["\']([^"\']*page=[^"\']+)["\']/i', $html, $m ) ) {
						return html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
					}
				}
			}
		}

		if ( $has_live_menu ) {
			$fallback_rel = 'plugins.php?s=' . rawurlencode( $slug );
			return function_exists( 'admin_url' ) ? (string) admin_url( $fallback_rel ) : $fallback_rel;
		}

		$primary_page = $candidates[0];
		$is_top       = null !== $meta && $meta['top'];
		$default_rel  = ( $is_top ? $adm_file : 'options-general.php' ) . '?page=' . rawurlencode( $primary_page );
		return function_exists( 'admin_url' ) ? (string) admin_url( $default_rel ) : $default_rel;
	}
}
