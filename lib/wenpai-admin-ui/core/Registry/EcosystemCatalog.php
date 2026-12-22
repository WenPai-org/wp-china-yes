<?php
/**
 * Canonical 22-item WenPai open-source ecosystem service registry (ARCH-STD-2026-12 v1.1).
 *
 * Pure read-only data dictionary consumed by EcoServiceGuard and AllowlistExporter.
 * Zero outbound HTTP.
 *
 * @package WenPai\PluginCore\Registry
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Registry;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Read-only catalog of all 22 standard WenPai ecosystem services.
 */
final class EcosystemCatalog {

	/**
	 * Return all 22 canonical service definitions keyed by service_id.
	 *
	 * @return array<string, array{
	 *     id: string,
	 *     label: string,
	 *     tier: int,
	 *     mode: string,
	 *     domains: array<int, string>,
	 *     data_boundary: string,
	 *     disable_impact: string,
	 *     default_enabled: bool,
	 *     requires_wallet: bool
	 * }>
	 */
	public static function all(): array {
		return array(
			'wenpai_license'        => array(
				'id'              => 'wenpai_license',
				'label'           => '文派商业授权检测',
				'tier'            => 0,
				'mode'            => 'required',
				'domains'         => array( 'license.wenpai.net' ),
				'data_boundary'   => '站点 UUID、插件版本与商业授权标识（未激活商业版时零付费外呼）',
				'disable_impact'  => '不可禁用（未激活商业版时无付费外呼；激活后享 7 天异常宽限）',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'wpbridge_updates'      => array(
				'id'              => 'wpbridge_updates',
				'label'           => '文派云桥安全更新',
				'tier'            => 0,
				'mode'            => 'required',
				'domains'         => array( 'updates.wenpai.net' ),
				'data_boundary'   => '当前插件 slug 与已安装版本号（用于安全补丁检测与签名校验）',
				'disable_impact'  => '不可禁用（支持切为仅手动检查或企业私有镜像）',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'wordyeah_edge_sync'    => array(
				'id'              => 'wordyeah_edge_sync',
				'label'           => '无言验证节点同步',
				'tier'            => 0,
				'mode'            => 'required',
				'domains'         => array( 'captcha.wenpai.net', 'captcha.wuyan.org' ),
				'data_boundary'   => '人机验证挑战票据与节点健康元数据',
				'disable_impact'  => '无言核心主干，不可禁用（可切换境内/海外/自建节点）',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'deerlogin_sso'         => array(
				'id'              => 'deerlogin_sso',
				'label'           => 'DeerLogin 统一身份认证',
				'tier'            => 1,
				'mode'            => 'linked',
				'domains'         => array( 'sso.deerlogin.com' ),
				'data_boundary'   => 'OIDC/OAuth2 PKCE 授权码与匿名主体标识',
				'disable_impact'  => '停用后仅保留本地管理员登录与自建 OIDC（停用前强制校验防锁死）',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'wenpai_wallet'         => array(
				'id'              => 'wenpai_wallet',
				'label'           => '文派共享积分钱包',
				'tier'            => 1,
				'mode'            => 'linked',
				'domains'         => array( 'license.wenpai.net' ),
				'data_boundary'   => '按服务隔离的 wpw_* 令牌、站点 UUID 与积分核销流水',
				'disable_impact'  => '停用后隐藏「积分与账单」与余额提示，并联动将付费云服务回退免费本地层',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'wenpai_data_antispam'  => array(
				'id'              => 'wenpai_data_antispam',
				'label'           => '文派数聚情报与云端反垃圾',
				'tier'            => 2,
				'mode'            => 'cloud_moat',
				'domains'         => array( 'data.wenpai.net', 'api.wordyeah.com' ),
				'data_boundary'   => '待检测文本特征摘要、请求 IP 信誉查询与威胁情报规则版本号',
				'disable_impact'  => '停用后后端短路零请求，隐藏云同步入口，仅留本地验证',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'huiyu_image_audit'     => array(
				'id'              => 'huiyu_image_audit',
				'label'           => '会语审图（独立视觉媒体审查平台）',
				'tier'            => 2,
				'mode'            => 'cloud_moat',
				'domains'         => array( 'huiyu.wenpai.net' ),
				'data_boundary'   => '用户上传图片/头像的媒体摘要或受控送审流',
				'disable_impact'  => '停用后关闭图片自动送审，仅保留本地文件格式与尺寸校验',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'motusnap_visual'       => array(
				'id'              => 'motusnap_visual',
				'label'           => '墨图实景截图核验',
				'tier'            => 2,
				'mode'            => 'cloud_moat',
				'domains'         => array( 'shots.motucloud.com' ),
				'data_boundary'   => '目标公开页面 URL 与视口渲染参数',
				'disable_impact'  => '停用后后端拒绝截图调用，隐藏「拍摄实景」，仅保留本地挂载检测',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'feimail_transactional' => array(
				'id'              => 'feimail_transactional',
				'label'           => '菲邮 feiMail 事务邮件发送',
				'tier'            => 2,
				'mode'            => 'cloud_byo',
				'domains'         => array( 'api.feimail.com', 'send.feimail.com' ),
				'data_boundary'   => '收件人地址、事务通知主题与正文载荷',
				'disable_impact'  => '停用后关闭云端一键告警/邀请邮件；支持开源版切换自有兼容发信端点',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'wpmind_ai_gateway'     => array(
				'id'              => 'wpmind_ai_gateway',
				'label'           => 'WPMind 文派心思 AI 网关',
				'tier'            => 2,
				'mode'            => 'cloud_byo',
				'domains'         => array( 'api.wpmind.com', 'mind-api.wenpai.net' ),
				'data_boundary'   => '主动提交的 AI 提示词上下文与模型推理参数',
				'disable_impact'  => '停用后隐藏 AI 摘要/翻译/复判入口；支持开源版切换自有 OpenAI 兼容端点（BYOK）',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'wpsss_storage'         => array(
				'id'              => 'wpsss_storage',
				'label'           => '文派智储 WPSSS 对象存储',
				'tier'            => 2,
				'mode'            => 'cloud_byo',
				'domains'         => array( 'oss.wenpai.net' ),
				'data_boundary'   => '媒体附件、备份归档与对象存储签名头',
				'disable_impact'  => '停用后附件/截图/备份仅存本地磁盘；支持自由配置自有 S3/OSS/R2',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'cybercdn_edge'         => array(
				'id'              => 'cybercdn_edge',
				'label'           => 'CyberCDN 边缘加速与防护',
				'tier'            => 2,
				'mode'            => 'cloud_moat',
				'domains'         => array( 'api.cybercdn.com' ),
				'data_boundary'   => '缓存刷新路径、边缘防爬虫规则与源站回源策略',
				'disable_impact'  => '停用后停止自动同步边缘防爬虫策略与回源规则，改由本地维护源站配置',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'admincdn_assets'       => array(
				'id'              => 'admincdn_assets',
				'label'           => 'AdminCDN 静态资源国内加速',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'cdn.admincdn.com' ),
				'data_boundary'   => '公开核心/插件静态 JS/CSS 版本路径请求',
				'disable_impact'  => '停用后自动回退至系统/插件随包自带的本地静态资源，零外部静态库外呼',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'windfonts_cloud'       => array(
				'id'              => 'windfonts_cloud',
				'label'           => 'WindFonts 文风云云端字体',
				'tier'            => 2,
				'mode'            => 'cloud_moat',
				'domains'         => array( 'api.windfonts.com' ),
				'data_boundary'   => '页面字符集子集化请求与开源商用字体切片拉取',
				'disable_impact'  => '停用后关闭中文字体动态子集化与云端加载，回退系统默认字体栈',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'motucloud_media'       => array(
				'id'              => 'motucloud_media',
				'label'           => '墨图云集（图标在线同步 / 图库 / 地图瓦片）',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'icons.motucloud.com', 'maps.motucloud.com' ),
				'data_boundary'   => '图标/图库检索关键词与公开地图瓦片坐标',
				'disable_impact'  => '停用后仅保留随包内置离线 .woff2 图标与本地资源，隐藏在线素材/瓦片拉取',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'wpcy_icp_compliance'   => array(
				'id'              => 'wpcy_icp_compliance',
				'label'           => '文派备案与《广告法》词库巡检',
				'tier'            => 2,
				'mode'            => 'cloud_moat',
				'domains'         => array( 'data.wenpai.net' ),
				'data_boundary'   => '合规词库增量版本号与备案公示校验元数据',
				'disable_impact'  => '停用后仅保留插件随包离线基础词表，停止云端最新合规词库增量更新',
				'default_enabled' => true,
				'requires_wallet' => true,
			),
			'wenpai_shortlink'      => array(
				'id'              => 'wenpai_shortlink',
				'label'           => '文派短链服务',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'wenpai.cn' ),
				'data_boundary'   => '待缩短的目标公开分享链接',
				'disable_impact'  => '停用后分享与邀请统一输出完整原始链接',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'cocobook_kb_mcp'       => array(
				'id'              => 'cocobook_kb_mcp',
				'label'           => '酷可在线帮助文档与知识库',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'docs.cocobook.com', 'mcp.cocobook.com' ),
				'data_boundary'   => '文档章节路径或帮助检索关键词',
				'disable_impact'  => '停用后隐藏在线帮助检索，仅保留内置静态说明',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'cravatar_media'        => array(
				'id'              => 'cravatar_media',
				'label'           => 'Cravatar 头像与站点图标',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'cravatar.com' ),
				'data_boundary'   => '头像哈希摘要（SHA-256/MD5）与尺寸参数',
				'disable_impact'  => '停用后展示随包官方 Cravatar 默认神秘人（cravatar-mp.webp）与本地首字母徽标，零外部图片请求',
				'default_enabled' => true,
				'requires_wallet' => false,
			),
			'chatwoot_support'      => array(
				'id'              => 'chatwoot_support',
				'label'           => '文派在线客服与工单入口',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'support.weixiaoduo.com' ),
				'data_boundary'   => '用户主动发起客服会话时提交的诊断摘要与消息内容',
				'disable_impact'  => '默认关闭（Opt-in），停用后后台零客服脚本加载',
				'default_enabled' => false,
				'requires_wallet' => false,
			),
			'telemetry_bugsink'     => array(
				'id'              => 'telemetry_bugsink',
				'label'           => '匿名故障诊断上报',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'bugsink.wenpai.net' ),
				'data_boundary'   => '经 LogScrubber 脱敏后的崩溃异常类名、相对行号与 PHP/WP 版本号',
				'disable_impact'  => '默认关闭（Opt-in），仅用户主动开启后发送脱敏异常摘要',
				'default_enabled' => false,
				'requires_wallet' => false,
			),
			'telemetry_usage'       => array(
				'id'              => 'telemetry_usage',
				'label'           => '匿名使用情况统计',
				'tier'            => 3,
				'mode'            => 'experience',
				'domains'         => array( 'updates.wenpai.net' ),
				'data_boundary'   => '不可逆站点哈希、插件与环境版本号及已启用功能标识（零域名、零邮箱、零 IP、零密钥）',
				'disable_impact'  => '默认关闭（Opt-in），停用后不向统计节点发送任何周期性使用统计',
				'default_enabled' => false,
				'requires_wallet' => false,
			),
		);
	}

	/**
	 * Fetch a single canonical service definition by ID.
	 *
	 * @param string $service_id Canonical service ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $service_id ): ?array {
		$all = self::all();
		return isset( $all[ $service_id ] ) ? $all[ $service_id ] : null;
	}

	/**
	 * Check whether a service ID exists in the canonical catalog.
	 *
	 * @param string $service_id Candidate service ID.
	 * @return bool
	 */
	public static function has( string $service_id ): bool {
		return null !== self::get( $service_id );
	}

	/**
	 * Return ordered list of all 22 canonical service IDs.
	 *
	 * @return array<int, string>
	 */
	public static function ids(): array {
		return array_keys( self::all() );
	}
}
