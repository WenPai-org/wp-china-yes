<?php
/**
 * Ecosystem service catalog and companion plugin detector for WPCY admin views.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\SuiteMenuHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides WenPai ecosystem service definitions, live status reports, and companion detection.
 */
final class ServiceCatalog {

	/**
	 * Collect live status reports from companion WenPai standalone plugins.
	 *
	 * @param array<string, mixed> $settings Current settings snapshot.
	 * @return array<string, array<string, string>>
	 */
	public static function status_reports( array $settings ): array {
		if ( ! function_exists( 'apply_filters' ) ) {
			return array();
		}
		$raw = apply_filters( 'wpcy_service_status', array(), $settings );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$clean = array();
		foreach ( $raw as $key => $entry ) {
			if ( ! is_string( $key ) || ! is_array( $entry ) ) {
				continue;
			}
			$clean[ sanitize_key( $key ) ] = array(
				'summary'      => isset( $entry['summary'] ) ? sanitize_text_field( (string) $entry['summary'] ) : '',
				'pill'         => isset( $entry['pill'] ) ? sanitize_text_field( (string) $entry['pill'] ) : '',
				'state'        => isset( $entry['state'] ) ? sanitize_key( (string) $entry['state'] ) : 'ok',
				'action_label' => isset( $entry['action_label'] ) ? sanitize_text_field( (string) $entry['action_label'] ) : '',
				'action_url'   => isset( $entry['action_url'] ) ? esc_url_raw( (string) $entry['action_url'] ) : '',
			);
		}
		return $clean;
	}

	/**
	 * Service catalog metadata and companion standalone plugin definitions.
	 *
	 * @param bool $whitelabel Whether active white-label mode should neutralize WenPai brand strings.
	 * @return array<string, array<string, string>>
	 */
	public static function catalog( bool $whitelabel = false ): array {
		$adm_script = 'admin';
		$adm_entry  = $adm_script . '.php?page=';
		$opt_entry  = 'options-general.php?page=';

		$catalog = array(
			'wporg'       => array(
				'group'         => 'builtin',
				'category'      => 'ops',
				'title'         => __( 'WP.org 镜像', 'wp-china-yes' ),
				'icon'          => 'cloud',
				'brand_icon'    => 'wpbridge',
				'short_desc'    => __( '核心、主题、插件与中文语言包国内高速镜像', 'wp-china-yes' ),
				'desc'          => __( '为 WordPress 核心、插件、主题更新与中文翻译包提供国内高速镜像及自动故障回退。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派云桥', 'wp-china-yes' ), // wenpai-lint-disable-line copy-hard-bans.
				'plugin_slug'   => 'wpbridge',
				'plugin_file'   => 'wpbridge/wpbridge.php',
				'plugin_admin'  => $adm_entry . 'wpbridge',
				'plugin_url'    => 'https://wpcy.com/bridge',
				'plugin_pitch'  => __( '在后台直接浏览与安装文派生态插件与主题目录，并管理商业版更新通道。', 'wp-china-yes' ),
				'takeover_desc' => __( '生态目录浏览与自定义更新通道已由文派云桥协同管理。', 'wp-china-yes' ), // wenpai-lint-disable-line copy-hard-bans.
			),
			'admincdn'    => array(
				'group'         => 'builtin',
				'category'      => 'ops',
				'title'         => __( '公共前端库', 'wp-china-yes' ),
				'icon'          => 'flash',
				'brand_icon'    => 'admincdn',
				'short_desc'    => __( 'Google Fonts、CDNJS、jsDelivr 与核心静态加速', 'wp-china-yes' ),
				'desc'          => __( '由萌芽静态加速提供常用开源前端库与静态资源的国内分发加速。', 'wp-china-yes' ),
				'plugin_name'   => __( '萌芽静态加速', 'wp-china-yes' ),
				'plugin_slug'   => 'wpstatic',
				'plugin_file'   => 'wpstatic/wpstatic.php',
				'plugin_admin'  => $opt_entry . 'wpstatic',
				'plugin_url'    => 'https://wpcy.com/static',
				'plugin_pitch'  => __( '按版本精细托管 WordPress 核心静态资源，并自定义公共库白名单规则。', 'wp-china-yes' ),
				'takeover_desc' => __( '核心静态资源托管与公共库白名单策略已由萌芽静态加速接管。', 'wp-china-yes' ),
			),
			'cravatar'    => array(
				'group'         => 'builtin',
				'category'      => 'media',
				'title'         => __( 'Cravatar 头像', 'wp-china-yes' ),
				'icon'          => 'image',
				'brand_icon'    => 'cravatar',
				'short_desc'    => __( 'Gravatar 国内替代与全球双线默认头像分发', 'wp-china-yes' ),
				'desc'          => __( '由 Cravatar 提供国内外双线头像加速，消除头像破图与跨海等待。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派头像', 'wp-china-yes' ),
				'plugin_slug'   => 'wpavatar',
				'plugin_file'   => 'wpavatar/wpavatar.php',
				'plugin_admin'  => $opt_entry . 'wpavatar-settings',
				'plugin_url'    => 'https://wpcy.com/avatar',
				'plugin_pitch'  => __( '开启用户本地上传头像、中文首字头像生成、默认矢量头像与本地缓存管理。', 'wp-china-yes' ),
				'takeover_desc' => __( '本地头像上传、首字头像生成与缓存策略已由文派头像接管。', 'wp-china-yes' ),
			),
			'noise'       => array(
				'group'         => 'ext',
				'category'      => 'ops',
				'title'         => __( '评论治理', 'wp-china-yes' ),
				'icon'          => 'feedback',
				'short_desc'    => __( '评论审核工作流、常用回复模板与垃圾评论拦截', 'wp-china-yes' ),
				'desc'          => __( '为站点评论区提供高效的审核流转、快捷回复模板与垃圾信息过滤。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派品注', 'wp-china-yes' ),
				'plugin_slug'   => 'wpcomments',
				'plugin_file'   => 'wpcomments/wpcomments.php',
				'plugin_admin'  => $opt_entry . 'wpcomments-settings',
				'plugin_url'    => 'https://wpcy.com/comments',
				'plugin_pitch'  => __( '提供常用回复短语、评论者身份标识与自动化垃圾评论拦截能力。', 'wp-china-yes' ),
				'takeover_desc' => __( '评论审核与常用回复工作流已由文派品注接管。', 'wp-china-yes' ),
			),
			'ai'          => array(
				'group'         => 'ext',
				'category'      => 'ai',
				'title'         => __( 'AI 智能与 GEO', 'wp-china-yes' ),
				'icon'          => 'wpmind',
				'brand_icon'    => 'wpmind',
				'short_desc'    => __( '多模型 AI 网关路由、写作辅助与生成式搜索优化', 'wp-china-yes' ),
				'desc'          => __( '统一接入国内外主流大模型接口，提供故障自动切换与 AI 搜索优化（GEO）。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派心思', 'wp-china-yes' ),
				'plugin_slug'   => 'wpmind',
				'plugin_file'   => 'wpmind/wpmind.php',
				'plugin_admin'  => $adm_entry . 'wpmind',
				'plugin_url'    => 'https://wpcy.com/mind',
				'plugin_pitch'  => __( '统一管理 DeepSeek、通义千问、OpenAI 等多服务商路由，内置 llms.txt 生成与内容辅助。', 'wp-china-yes' ),
				'takeover_desc' => __( '多模型 AI 网关与 GEO 生成式搜索优化已由文派心思接管。', 'wp-china-yes' ),
			),
			'storage'     => array(
				'group'         => 'ext',
				'category'      => 'media',
				'title'         => __( '对象存储', 'wp-china-yes' ),
				'icon'          => 'server',
				'short_desc'    => __( '媒体库附件自动同步至存储桶与自定义 CDN', 'wp-china-yes' ),
				'desc'          => __( '将本站上传的图片与媒体文件自动同步至阿里云 OSS、腾讯云 COS、华为云 OBS 或 S3 兼容存储桶。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派智储', 'wp-china-yes' ),
				'plugin_slug'   => 'wpsss',
				'plugin_file'   => 'wpsss/wpsss.php',
				'plugin_admin'  => $opt_entry . 'wpsss',
				'plugin_url'    => 'https://wpcy.com/wpsss',
				'plugin_pitch'  => __( '连接主流云厂商存储桶与自定义加速域名，支持历史媒体补传与连接自检。', 'wp-china-yes' ),
				'takeover_desc' => __( '媒体文件同步至存储桶与自定义加速域名已由文派智储接管。', 'wp-china-yes' ),
			),
			'compliance'  => array(
				'group'         => 'ext',
				'category'      => 'ops',
				'title'         => __( '政策合规', 'wp-china-yes' ),
				'icon'          => 'info',
				'short_desc'    => __( '工信部 ICP 备案号与公安联网备案规范展示', 'wp-china-yes' ),
				'desc'          => __( '在中国大陆运营站点页脚规范展示 ICP 备案号、公安网安备案号与经营许可信息。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派备案', 'wp-china-yes' ),
				'plugin_slug'   => 'wpicp',
				'plugin_file'   => 'wpicp/wpicp.php',
				'plugin_admin'  => $opt_entry . 'wpicp',
				'plugin_url'    => 'https://wpcy.com/icp',
				'plugin_pitch'  => __( '在站点页脚规范输出工信部 ICP 备案、公安联网备案标识及增值电信许可证信息。', 'wp-china-yes' ),
				'takeover_desc' => __( '前台页脚备案标识与合规公示已由文派备案接管。', 'wp-china-yes' ),
			),
			'windfonts'   => array(
				'group'         => 'ext',
				'category'      => 'media',
				'title'         => __( '中文字体', 'wp-china-yes' ),
				'icon'          => 'feather',
				'brand_icon'    => 'windfonts',
				'short_desc'    => __( 'Google Fonts 加速与云端 WOFF2 中文动态子集字体库', 'wp-china-yes' ),
				'desc'          => __( '通过文风字体自动加速主题与插件中的 Google Fonts 链接，并按需加载轻量中文 WOFF2 动态子集切片。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派字库', 'wp-china-yes' ),
				'plugin_slug'   => 'wpfonts',
				'plugin_file'   => 'wpfonts/wpfonts.php',
				'plugin_admin'  => $opt_entry . 'wpfonts',
				'plugin_url'    => 'https://wpcy.com/webfonts',
				'plugin_pitch'  => __( '自动替换主题与插件中的 Google Fonts 链接为国内加速节点，并提供免费商用中文字体库与古腾堡集成。', 'wp-china-yes' ),
				'takeover_desc' => __( 'Google Fonts 国内镜像加速、中文字库与古腾堡字体库已由文派字库接管。', 'wp-china-yes' ),
			),
			'motucloud'   => array(
				'group'         => 'ext',
				'category'      => 'media',
				'title'         => __( '图标与图库', 'wp-china-yes' ),
				'icon'          => 'image',
				'brand_icon'    => 'motucloud',
				'short_desc'    => __( '墨图爱可矢量图标与免版权高清图片库', 'wp-china-yes' ),
				'desc'          => __( '集成墨图云集开源矢量图标与免版权图库，由文派图库插件统一承载。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派图库', 'wp-china-yes' ),
				'plugin_slug'   => 'wpphoto',
				'plugin_file'   => 'wpphoto/wpphoto.php',
				'plugin_admin'  => $adm_entry . 'wpphoto',
				'plugin_url'    => 'https://wpcy.com/photo',
				'plugin_pitch'  => __( '在区块编辑器与媒体库内直接检索、插入墨图爱可 SVG 图标与免版权高清配图。', 'wp-china-yes' ),
				'takeover_desc' => __( '编辑器矢量图标选择与免版权图片检索已由文派图库接管。', 'wp-china-yes' ),
			),
			'slug'        => array(
				'group'         => 'ext',
				'category'      => 'chinese',
				'title'         => __( '中文体验优化', 'wp-china-yes' ),
				'icon'          => 'equalizer',
				'short_desc'    => __( '中文标题自动转拼音或英文固定链接别名', 'wp-china-yes' ),
				'desc'          => __( '自动将文章、分类法与上传媒体的中文名称转换为干净的拼音或英文别名。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派素格', 'wp-china-yes' ),
				'plugin_slug'   => 'wpslug',
				'plugin_file'   => 'wpslug/wpslug.php',
				'plugin_admin'  => $opt_entry . 'wpslug',
				'plugin_url'    => 'https://wpcy.com/slug',
				'plugin_pitch'  => __( '支持本地拼音、多语种翻译与音译别名生成，内置历史文章批量转换与自定义词表。', 'wp-china-yes' ),
				'takeover_desc' => __( '中文标题转别名与上传文件名规范化已由文派素格接管。', 'wp-china-yes' ),
			),
			'converter'   => array(
				'group'         => 'ext',
				'category'      => 'chinese',
				'title'         => __( '中文简繁转换', 'wp-china-yes' ),
				'icon'          => 'map',
				'brand_icon'    => 'wpcc',
				'short_desc'    => __( '大陆、港澳台及海外华人多地区简繁词汇转换', 'wp-china-yes' ),
				'desc'          => __( '面向跨地区华语访客提供准确的中文简繁转换、地域词汇适配与搜索引擎多地区标记。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派译词', 'wp-china-yes' ),
				'plugin_slug'   => 'wp-chinese-converter',
				'plugin_file'   => 'wp-chinese-converter/wp-chinese-converter.php',
				'plugin_admin'  => $opt_entry . 'wp-chinese-converter',
				'plugin_url'    => 'https://wpcy.com/chinese-converter',
				'plugin_pitch'  => __( '基于专业词汇表支持 6 种中文地区变体实时转换、访客语言自动识别与 hreflang 标记。', 'wp-china-yes' ),
				'takeover_desc' => __( '前台多地区中文简繁转换与词汇适配已由文派译词接管。', 'wp-china-yes' ),
			),
			'bisheng'     => array(
				'group'         => 'ext',
				'category'      => 'media',
				'title'         => __( '可视化页面编辑', 'wp-china-yes' ),
				'icon'          => 'bisheng',
				'brand_icon'    => 'bisheng',
				'short_desc'    => __( 'AI 原生可视化 HTML 页面编辑与整页模板库', 'wp-china-yes' ),
				'desc'          => __( '提供前台编辑、站点品牌样式同步、便携页面包与外部智能体协同接口。', 'wp-china-yes' ),
				'plugin_name'   => __( '笔笙编辑器', 'wp-china-yes' ),
				'plugin_slug'   => 'bisheng',
				'plugin_file'   => 'bisheng/bisheng.php',
				'plugin_admin'  => $adm_entry . 'bisheng',
				'plugin_url'    => 'https://bisheng.wenpai.cn',
				'plugin_pitch'  => __( '在前台直接编辑 HTML 页面与区段、套用整页模板，并与文派心思、文派字库协同。', 'wp-china-yes' ),
				'takeover_desc' => __( '前台实景 HTML 页面编辑与站点品牌样式已由笔笙编辑器接管。', 'wp-china-yes' ),
			),
			'wpdocs'      => array(
				'group'         => 'ext',
				'category'      => 'chinese',
				'title'         => __( '知识库与文档', 'wp-china-yes' ),
				'icon'          => 'layout',
				'short_desc'    => __( '站点知识库、帮助中心与多级文档目录', 'wp-china-yes' ),
				'desc'          => __( '为产品官网和团队站点构建结构化文档中心、全文检索与版本导航。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派文档', 'wp-china-yes' ),
				'plugin_slug'   => 'wpdocs',
				'plugin_file'   => 'wpdocs/wpdocs.php',
				'plugin_admin'  => $adm_entry . 'wpdocs',
				'plugin_url'    => 'https://wpcy.com/document',
				'plugin_pitch'  => __( '内置多级文档目录、目录大纲与 Markdown 导入，开箱搭建中文帮助中心。', 'wp-china-yes' ),
				'takeover_desc' => __( '站点帮助中心与知识库文档目录已由文派文档接管。', 'wp-china-yes' ),
			),
			'wpbee'       => array(
				'group'         => 'ext',
				'category'      => 'ops',
				'title'         => __( '多站点托管运维', 'wp-china-yes' ),
				'icon'          => 'server',
				'brand_icon'    => 'wpbee',
				'short_desc'    => __( '多站批量巡检、安全更新与远程运维连接器', 'wp-china-yes' ),
				'desc'          => __( '连接文派小蜜蜂控制台，集中查看多站点健康状态、安全巡检与批量维护任务。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派小蜜蜂', 'wp-china-yes' ),
				'plugin_slug'   => 'wpbee',
				'plugin_file'   => 'wpbee/wpbee.php',
				'plugin_admin'  => $adm_entry . 'wpbee',
				'plugin_url'    => 'https://wpbee.com',
				'plugin_pitch'  => __( '面向代理商与多站站长，集中纳管插件更新、运行状态与告警通知。', 'wp-china-yes' ),
				'takeover_desc' => __( '多站点集中托管与远程运维通道已由文派小蜜蜂接管。', 'wp-china-yes' ),
			),
			'wpcaptcha'   => array(
				'group'         => 'ext',
				'category'      => 'ops',
				'title'         => __( '人机验证防护', 'wp-china-yes' ),
				'icon'          => 'shield-check',
				'short_desc'    => __( '登录、评论与表单多源人机验证聚合盾', 'wp-china-yes' ),
				'desc'          => __( '支持国内外主流无感验证与本地图形验证码，拦截暴力破解与垃圾提交。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派验证', 'wp-china-yes' ),
				'plugin_slug'   => 'wpcaptcha',
				'plugin_file'   => 'wpcaptcha/wpcaptcha.php',
				'plugin_admin'  => $opt_entry . 'wpcaptcha',
				'plugin_url'    => 'https://wpcy.com/captcha',
				'plugin_pitch'  => __( '统一接入 Turnstile、极验、腾讯云与本地验证码，按场景保护登录、注册和表单。', 'wp-china-yes' ),
				'takeover_desc' => __( '站点登录与表单人机验证防护已由文派验证接管。', 'wp-china-yes' ),
			),
			'wpmultisite' => array(
				'group'         => 'ext',
				'category'      => 'ops',
				'title'         => __( '多站点管理中枢', 'wp-china-yes' ),
				'icon'          => 'layout',
				'brand_icon'    => 'wpmultisite',
				'short_desc'    => __( '多站点网络治理、蓝图建站与统一运维中枢', 'wp-china-yes' ),
				'desc'          => __( '为 WordPress 多站点网络提供子站蓝图开通、集中巡检与权限治理能力。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派多站点', 'wp-china-yes' ),
				'plugin_slug'   => 'wp-multisite-dashboard',
				'plugin_file'   => 'wp-multisite-dashboard/wp-multisite-dashboard.php',
				'plugin_admin'  => $adm_entry . 'wp-multisite-dashboard',
				'plugin_url'    => 'https://wpmultisite.com',
				'plugin_pitch'  => __( '统一管理多站点子站开通、蓝图模板分发与网络级巡检状态。', 'wp-china-yes' ),
				'takeover_desc' => __( '多站点网络治理与子站蓝图管理已由文派多站点接管。', 'wp-china-yes' ),
			),
			'wpdate'      => array(
				'group'         => 'ext',
				'category'      => 'chinese',
				'title'         => __( '中文农历与节气', 'wp-china-yes' ),
				'icon'          => 'overview',
				'short_desc'    => __( '农历日期、二十四节气与中文传统节日展示', 'wp-china-yes' ),
				'desc'          => __( '为中文站点提供准确的农历换算、传统节气日历与本土化日期格式。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派日历', 'wp-china-yes' ),
				'plugin_slug'   => 'wpdate',
				'plugin_file'   => 'wpdate/wpdate.php',
				'plugin_admin'  => $opt_entry . 'wpdate',
				'plugin_url'    => 'https://wpcy.com/date',
				'plugin_pitch'  => __( '提供古腾堡日历区块与简码，在文章、活动页或侧边栏展示中文农历与节气。', 'wp-china-yes' ),
				'takeover_desc' => __( '中文农历、节气与日程显示已由文派日历接管。', 'wp-china-yes' ),
			),
			'wpmaps'      => array(
				'group'         => 'ext',
				'category'      => 'media',
				'title'         => __( '中文地图名片', 'wp-china-yes' ),
				'icon'          => 'map',
				'short_desc'    => __( '墨图 3D 街区名片与多门店地图', 'wp-china-yes' ),
				'desc'          => __( '通过墨图 3D 街区矢量地图与合规地理编码，在联系页与门店页快速嵌入轻量地图名片。', 'wp-china-yes' ),
				'plugin_name'   => __( '文派地图', 'wp-china-yes' ),
				'plugin_slug'   => 'wpmaps',
				'plugin_file'   => 'wpmaps/wpmaps.php',
				'plugin_admin'  => $opt_entry . 'wpmaps',
				'plugin_url'    => 'https://maps.motucloud.com/',
				'plugin_pitch'  => __( '支持多门店标记、3D 街区视图与自定义主题色，轻松搭建合规中文地图名片。', 'wp-china-yes' ),
				'takeover_desc' => __( '国内地图嵌入与门店位置名片已由文派地图接管。', 'wp-china-yes' ),
			),
		);

		// Synchronize official WenPai metadata and auto-discover new entries from the shared kit SSOT (`ecosystem-catalog.php`).
		if ( class_exists( '\Wenpai_Admin_UI', false ) ) {
			$ssot       = \Wenpai_Admin_UI::affiliated_plugins_catalog();
			$slug_to_id = array();
			foreach ( $catalog as $cid => $cspec ) {
				$slug_to_id[ $cspec['plugin_slug'] ] = $cid;
			}
			foreach ( $ssot as $slug => $entry ) {
				if ( 'wp-china-yes' === $slug || self::is_internal_first_entry( $slug, $entry ) ) {
					continue;
				}
				$canonical_labels = array(
					'wpslug'     => __( '文派素格', 'wp-china-yes' ),
					'wpcomments' => __( '文派品注', 'wp-china-yes' ),
				);
				if ( isset( $slug_to_id[ $slug ] ) ) {
					$cid = $slug_to_id[ $slug ];
					if ( isset( $canonical_labels[ $slug ] ) ) {
						$catalog[ $cid ]['plugin_name'] = $canonical_labels[ $slug ];
					} elseif ( ! empty( $entry['label'] ) ) {
						$clean_lbl                      = trim( (string) preg_replace( '/[（(][A-Za-z0-9._\-\s]+[）)]/u', '', (string) $entry['label'] ) );
						$catalog[ $cid ]['plugin_name'] = '' !== $clean_lbl ? $clean_lbl : (string) $entry['label'];
					}
					if ( ! empty( $entry['url'] ) ) {
						$catalog[ $cid ]['plugin_url'] = (string) $entry['url'];
					}
					continue;
				}
				$raw_label        = (string) ( $entry['label'] ?? $slug );
				$label            = trim( (string) preg_replace( '/[（(][A-Za-z0-9._\-\s]+[）)]/u', '', $raw_label ) );
				$label            = '' !== $label ? $label : $raw_label;
				$short_title      = trim( (string) preg_replace( '/[（(].*$/u', '', $label ) );
				$default_desc     = (string) ( $entry['default_desc'] ?? '' );
				$detect_files     = isset( $entry['detect_files'] ) && is_array( $entry['detect_files'] ) ? $entry['detect_files'] : array();
				$plugin_file      = ! empty( $detect_files[0] ) ? (string) $detect_files[0] : $slug . '/' . $slug . '.php';
				$menu_slug        = ! empty( $entry['menu_slug'] ) ? (string) $entry['menu_slug'] : $slug;
				$brand_key        = BrandIcons::resolve( $slug );
				$catalog[ $slug ] = array(
					'group'         => 'ext',
					'category'      => ! empty( $entry['category'] ) ? sanitize_key( (string) $entry['category'] ) : 'ops',
					'title'         => '' !== $short_title ? $short_title : $label,
					'icon'          => ! empty( $entry['icon'] ) ? sanitize_key( (string) $entry['icon'] ) : 'sparkle',
					'brand_icon'    => $brand_key,
					'short_desc'    => $default_desc,
					'desc'          => $default_desc,
					'plugin_name'   => $label,
					'plugin_slug'   => $slug,
					'plugin_file'   => $plugin_file,
					'plugin_admin'  => $adm_entry . $menu_slug,
					'plugin_url'    => ! empty( $entry['url'] ) ? (string) $entry['url'] : 'https://wpcy.com/' . $slug,
					'plugin_pitch'  => $default_desc,
					/* translators: %s: companion plugin display name */
					'takeover_desc' => sprintf( __( '已由%s协同接管。', 'wp-china-yes' ), $label ),
				);
			}
		}

		if ( function_exists( 'get_transient' ) ) {
			$remote = get_transient( 'wpcy_catalog' );
			if ( ! is_array( $remote ) ) {
				$remote = get_transient( 'wpcy_catalog_stale' );
			}
			if ( is_array( $remote ) ) {
				$items = isset( $remote['services'] ) && is_array( $remote['services'] ) ? $remote['services'] : $remote;
				foreach ( $items as $row ) {
					if ( ! is_array( $row ) || empty( $row['id'] ) || empty( $row['title'] ) ) {
						continue;
					}
					$rid = sanitize_key( (string) $row['id'] );
					if ( '' === $rid || isset( $catalog[ $rid ] ) ) {
						continue;
					}
					$slug = ! empty( $row['plugin_slug'] ) ? sanitize_key( (string) $row['plugin_slug'] ) : $rid;
					if ( self::is_internal_first_entry( $rid, $row ) || self::is_internal_first_entry( $slug, $row ) ) {
						continue;
					}
					$catalog[ $rid ] = array(
						'group'         => 'ext',
						'category'      => ! empty( $row['category'] ) ? sanitize_key( (string) $row['category'] ) : 'ops',
						'title'         => sanitize_text_field( (string) $row['title'] ),
						'icon'          => ! empty( $row['icon'] ) ? sanitize_key( (string) $row['icon'] ) : 'sparkle',
						'short_desc'    => ! empty( $row['short_desc'] ) ? sanitize_text_field( (string) $row['short_desc'] ) : sanitize_text_field( (string) ( $row['desc'] ?? '' ) ),
						'desc'          => sanitize_text_field( (string) ( $row['desc'] ?? $row['short_desc'] ?? '' ) ),
						'plugin_name'   => sanitize_text_field( (string) ( $row['plugin_name'] ?? $row['title'] ) ),
						'plugin_slug'   => $slug,
						'plugin_file'   => ! empty( $row['plugin_file'] ) ? sanitize_text_field( (string) $row['plugin_file'] ) : $slug . '/' . $slug . '.php',
						'plugin_admin'  => ! empty( $row['plugin_admin'] ) ? sanitize_text_field( (string) $row['plugin_admin'] ) : $adm_entry . $slug,
						'plugin_url'    => ! empty( $row['plugin_url'] ) ? esc_url_raw( (string) $row['plugin_url'] ) : 'https://wpcy.com/' . $slug,
						'plugin_pitch'  => sanitize_text_field( (string) ( $row['plugin_pitch'] ?? $row['desc'] ?? '' ) ),
						'takeover_desc' => sanitize_text_field( (string) ( $row['takeover_desc'] ?? __( '已由对应文派独立插件协同接管。', 'wp-china-yes' ) ) ),
					);
				}
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_service_catalog', $catalog );
			if ( is_array( $filtered ) ) {
				$catalog = $filtered;
			}
		}

		return $whitelabel ? self::neutralize_catalog_for_whitelabel( $catalog ) : $catalog;
	}

	/**
	 * Neutralize WenPai / adminCDN / Cravatar brand wording inside service catalog entries under white-label mode.
	 *
	 * @param array<string, array<string, string>> $catalog Raw service catalog.
	 * @return array<string, array<string, string>>
	 */
	private static function neutralize_catalog_for_whitelabel( array $catalog ): array {
		$builtin_titles = array(
			'cravatar' => __( '公共头像加速', 'wp-china-yes' ),
		);
		foreach ( $catalog as $id => $spec ) {
			if ( isset( $builtin_titles[ $id ] ) ) {
				$spec['title'] = $builtin_titles[ $id ];
			} elseif ( isset( $spec['title'] ) ) {
				$spec['title'] = self::neutralize_text( $spec['title'] );
			}
			$slug = $spec['plugin_slug'] ?? $id;
			$func = SuiteMenuHelper::menu_label_for_slug( $slug, 'functional' );
			if ( '' !== $func ) {
				$spec['plugin_name'] = $func . __( '模块', 'wp-china-yes' );
			} elseif ( isset( $spec['plugin_name'] ) ) {
				$spec['plugin_name'] = self::neutralize_text( $spec['plugin_name'] );
			}
			foreach ( array( 'short_desc', 'desc', 'plugin_pitch', 'takeover_desc' ) as $field ) {
				if ( isset( $spec[ $field ] ) ) {
					$spec[ $field ] = self::neutralize_text( $spec[ $field ] );
				}
			}
			$catalog[ $id ] = $spec;
		}
		return $catalog;
	}

	/**
	 * Strip WenPai/mirror brand tokens from a catalog description string while preserving functionality wording.
	 *
	 * @param string $text Raw string.
	 */
	private static function neutralize_text( string $text ): string {
		$clean = (string) preg_replace( '/\s*·\s*(?:WenPai\.org|adminCDN|Cravatar[^·]*|Windfonts|MotuCloud|Bisheng|WordYeah|WP[A-Za-z0-9]+)$/u', '', $text );
		$clean = (string) preg_replace( '/[（(](?:WP[A-Za-z0-9]+|adminCDN|Windfonts|MotuCloud|Bisheng|WordYeah)[）)]/u', '', $clean );
		$map   = array(
			'萌芽静态加速'         => '核心静态加速模块',
			'萌芽加速（adminCDN）' => '国内静态分发节点',
			'WenPai.org'     => '国内加速镜像',
			'adminCDN'       => '公共静态加速',
			'Cravatar'       => '公共头像加速',
			'Windfonts'      => '网页字体加速',
			'MotuCloud'      => '公共素材图库',
			'Bisheng'        => '页面编辑模块',
			'WordYeah'       => '站点托管平台',
			'WPTEA'          => '站点公告源',
			'墨图爱可'           => '矢量图标',
			'墨图云集'           => '公共图库',
			'墨图拾光'           => '公共图库',
			'墨图 3D'          => '3D',
			'笔笙编辑器'          => '页面编辑模块',
			'文风字体'           => '网页字体加速',
			'文派生态'           => '配套扩展',
			'文派小蜜蜂控制台'       => '远程运维控制台',
			'文派云桥'           => '更新通道模块', // wenpai-lint-disable-line copy-hard-bans.
			'文派头像'           => '头像管理模块',
			'文派品注'           => '评论审核模块',
			'文派心思'           => '智能助手模块',
			'文派智储'           => '对象存储模块',
			'文派备案'           => '备案公示模块',
			'文派字库'           => '中文字库模块',
			'文派图库'           => '图库素材模块',
			'文派多站点'          => '多站点管理模块',
			'文派素格'           => '别名转换模块',
			'文派译词'           => '简繁转换模块',
			'文派文档'           => '文档目录模块',
			'文派小蜜蜂'          => '运维连接模块',
			'文派验证'           => '人机验证模块',
			'文派日历'           => '中文日历模块',
			'文派地图'           => '中文地图模块',
			'文派'             => '配套',
		);
		return trim( strtr( $clean, $map ) );
	}

	/**
	 * Check whether a catalog entry is platform internal-first (`wenpai-*` prefix,
	 * `public_catalog === false`, or `distribution === 'internal_first'`) and must
	 * stay out of the public Services directory.
	 *
	 * Owned sites with such plugins installed retain SuiteMenuHelper menu grouping.
	 *
	 * @param string               $slug  Plugin or service slug.
	 * @param array<string, mixed> $entry Raw catalog entry.
	 * @return bool
	 */
	private static function is_internal_first_entry( string $slug, array $entry ): bool {
		if ( 0 === strpos( $slug, 'wenpai-' ) ) {
			return true;
		}
		if ( isset( $entry['public_catalog'] ) && false === $entry['public_catalog'] ) {
			return true;
		}
		if ( isset( $entry['distribution'] ) && 'internal_first' === $entry['distribution'] ) {
			return true;
		}
		return false;
	}

	/**
	 * Detect whether a companion standalone plugin is installed and active.
	 *
	 * @param string $plugin_file Relative plugin file path.
	 * @param string $plugin_slug Plugin directory slug.
	 * @return array{installed: bool, active: bool, version: string}
	 */
	public static function detect_companion_plugin( string $plugin_file, string $plugin_slug ): array {
		$installed = false;
		$active    = false;
		$version   = '';

		if ( function_exists( 'get_plugins' ) ) {
			$all = get_plugins();
			if ( isset( $all[ $plugin_file ] ) ) {
				$installed = true;
				$version   = isset( $all[ $plugin_file ]['Version'] ) ? (string) $all[ $plugin_file ]['Version'] : '';
			} else {
				foreach ( $all as $file => $data ) {
					if ( 0 === strpos( (string) $file, $plugin_slug . '/' ) ) {
						$installed   = true;
						$plugin_file = (string) $file;
						$version     = isset( $data['Version'] ) ? (string) $data['Version'] : '';
						break;
					}
				}
			}
		}

		if ( $installed && function_exists( 'is_plugin_active' ) ) {
			$active = is_plugin_active( $plugin_file );
		} elseif ( $installed && function_exists( 'get_option' ) ) {
			$act    = (array) get_option( 'active_plugins', array() );
			$active = in_array( $plugin_file, $act, true );
		}

		return array(
			'installed' => $installed,
			'active'    => $active,
			'version'   => $version,
		);
	}
}
