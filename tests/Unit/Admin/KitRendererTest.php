<?php
/**
 * Tests for Admin\KitRenderer primary screens, subviews, and whitelabel rendering.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\KitRenderer;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies all 5 tabs, module subviews, dynamic catalog merge, help, and wizard render cleanly.
 */
class KitRendererTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * All 5 primary tabs, wizard, and built-in help render expected twin layout and zero inline styles.
	 */
	public function test_five_tabs_wizard_and_help_render_cleanly(): void {
		$overview = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( 'data-wpcy-screen="overview"', $overview );
		$this->assertStringContainsString( '通道详情', $overview );
		$this->assertStringContainsString( '调整设置', $overview );
		$this->assertStringContainsString( '开始测速', $overview );
		$this->assertStringContainsString( '近 7 日加速趋势', $overview );
		$this->assertStringContainsString( '核心节点测速', $overview );
		$this->assertStringContainsString( '服务用量额度', $overview );
		$this->assertStringContainsString( '近期运行记录', $overview );
		$this->assertStringContainsString( '茶馆动态', $overview );
		$this->assertStringContainsString( '精选推荐', $overview );
		$this->assertStringNotContainsString( 'data-wenpai-ad-dismiss', $overview );
		$this->assertStringContainsString( '快捷应用', $overview );
		$this->assertStringContainsString( '国内自建加速源已接管', $overview );
		$this->assertStringContainsString( '萌芽加速前后台已启用', $overview );
		$this->assertStringContainsString( '系统内置头像', $overview );
		$this->assertStringContainsString( '初认头像中国节点已启用', $overview );
		$this->assertStringContainsString( '译笺前后台语言已分离', $overview );
		$this->assertStringContainsString( '未同步实时额度', $overview );
		$this->assertStringNotContainsString( 'inline-size:24%', $overview );
		$this->assertStringContainsString( 'Windfonts 字体分片服务', $overview );
		$this->assertStringContainsString( '文派心思 AI 接口服务', $overview );
		$this->assertStringContainsString( '文派组件', $overview );
		$this->assertStringContainsString( 'wenpai-icon-grid--5', $overview );
		$this->assertStringNotContainsString( 'wenpai-icon-box__badge', $overview );
		$this->assertStringContainsString( 'data-wpcy-suite-slug="wpavatar"', $overview );
		$this->assertStringContainsString( 'data-wpcy-suite-slug="wpfonts"', $overview );
		$this->assertStringContainsString( '全部应用', $overview );
		$this->assertStringContainsString( '常用工具', $overview );
		$this->assertStringNotContainsString( '工具预留', $overview );
		$this->assertStringContainsString( 'data-wpcy-sug-row="sug.feeds"', $overview );
		$this->assertStringContainsString( 'data-wpcy-sug-row="sug.passport"', $overview );
		$this->assertStringContainsString( 'wpcy-features', $overview );
		$overview_no_meter = (string) preg_replace( '/<i style="inline-size:[0-9]+%"><\/i>/', '', $overview );
		$this->assertStringNotContainsString( 'style="', $overview_no_meter );

		$settings = $this->render_page( 'wpcy-connect', array( 'profile' => 'crossborder' ) );
		$this->assertStringContainsString( 'data-wpcy-screen="settings"', $settings );
		$this->assertStringContainsString( 'wenpai-measure-wide', $settings );
		$this->assertStringContainsString( 'WenPai.org 镜像与中文语言包', $settings );
		$this->assertStringContainsString( '服务器与访客均在大陆，前后台启用国内加速。', $settings );
		$this->assertStringContainsString( '海外访客直连保障支付顺畅，仅加速运营后台。', $settings );
		$this->assertStringContainsString( '兼顾海内外访客，加速选项可按需细分线路。', $settings );
		$this->assertStringContainsString( 'data-wpcy-apply-preset="1"', $settings );
		$this->assertStringContainsString( '应用当前场景推荐', $settings );
		$this->assertStringContainsString( 'data-wpcy-ui-prefs-card="1"', $settings );
		$this->assertStringContainsString( '后台界面与菜单', $settings );
		$this->assertStringContainsString( 'data-wpcy-ui-mode="1"', $settings );
		$this->assertStringContainsString( 'admin_group_suite_menus', $settings );
		$this->assertStringContainsString( 'data-wpcy-naming-mode="1"', $settings );
		$this->assertStringContainsString( '品牌名称', $settings );
		$this->assertStringContainsString( '功能名称', $settings );
		$this->assertStringContainsString( 'data-wpcy-icon-mode="1"', $settings );
		$this->assertStringNotContainsString( 'style="', $settings );

		$features = $this->render_page( 'wpcy-features' );
		$this->assertStringContainsString( 'data-wpcy-screen="features"', $features );
		$this->assertStringContainsString( 'wenpai-module-grid', $features );
		$this->assertStringContainsString( 'btn-ghost', $features );
		$this->assertStringContainsString( '前后台语言分离', $features );
		$this->assertStringContainsString( '资讯与公告源', $features );
		$this->assertStringContainsString( '默认源来自 WPTEA', $features );
		$this->assertStringContainsString( '站点维护模式', $features );
		$this->assertStringContainsString( 'AI 协同与 Agent 模式', $features );
		$this->assertStringContainsString( '商业白标与机构交付', $features );
		$this->assertStringNotContainsString( 'data-wpcy-ui-mode="1"', $features );
		$this->assertStringNotContainsString( 'data-wpcy-naming-mode="1"', $features );
		$this->assertStringNotContainsString( 'data-wpcy-icon-mode="1"', $features );
		$this->assertStringContainsString( '查看白标项', $features );
		$this->assertStringNotContainsString( 'style="', $features );

		// Dynamic remote catalog merge on Services screen.
		set_transient(
			'wpcy_catalog',
			array(
				'services' => array(
					array(
						'id'          => 'wpbackup',
						'category'    => 'ops',
						'title'       => '云盾备份',
						'short_desc'  => '整站增量备份与异地容灾 · WPBackup',
						'plugin_name' => '文派备份（WPBackup）',
						'plugin_slug' => 'wpbackup',
					),
				),
			),
			3600
		);
		$services = $this->render_page( 'wpcy-services' );
		$this->assertStringContainsString( 'data-wpcy-screen="services"', $services );
		$this->assertStringContainsString( 'wenpai-module-grid', $services );
		$this->assertStringContainsString( '云盾备份', $services );
		$this->assertStringContainsString( 'https://wpcy.com/', $services );
		$this->assertStringNotContainsString( 'style="', $services );

		$partners = $this->render_page( 'wpcy-services', array(), array( 'section' => 'partners' ) );
		$this->assertStringContainsString( '生态伙伴插件', $partners );
		$this->assertStringContainsString( '菲邮 SMTP', $partners );
		$this->assertStringContainsString( '赛博论坛 CyberForums', $partners );
		$this->assertStringNotContainsString( '薇晓朵支付宝', $partners );

		$services_apps = $this->render_page( 'wpcy-services', array(), array( 'section' => 'apps' ) );
		$this->assertStringContainsString( '文派数聚轻便应用', $services_apps );
		$this->assertStringContainsString( 'adminCDN 外链体检', $services_apps );
		$this->assertStringContainsString( '云端轻便工具箱', $services_apps );
		$this->assertStringContainsString( 'data-wpcy-apps-section="1"', $services_apps );
		$this->assertStringNotContainsString( 'style="', $services_apps );

		$diagnose = $this->render_page( 'wpcy-diagnose' );
		$this->assertStringContainsString( 'data-wpcy-screen="diagnose"', $diagnose );
		$this->assertStringContainsString( '国内化体检与自动修复', $diagnose );
		$this->assertStringContainsString( 'adminCDN 智能慢资源识别', $diagnose );
		$this->assertStringContainsString( '体检与修复', $diagnose );
		$this->assertStringContainsString( '连通性测速', $diagnose );
		$this->assertStringContainsString( '安全自检', $diagnose );
		$this->assertStringContainsString( '组件与冲突', $diagnose );
		$this->assertStringContainsString( '常用工具', $diagnose );

		$diagnose_net = $this->render_page( 'wpcy-diagnose', array(), array( 'section' => 'network' ) );
		$this->assertStringContainsString( '服务器出站连通性', $diagnose_net );
		$this->assertStringContainsString( '当前浏览器连通性', $diagnose_net );

		$diagnose_sec = $this->render_page( 'wpcy-diagnose', array(), array( 'section' => 'security' ) );
		$this->assertStringContainsString( '运行时与安全自检', $diagnose_sec );
		$this->assertStringContainsString( 'data-wpcy-action="security-scan"', $diagnose_sec );
		$this->assertStringContainsString( 'data-wpcy-security-item="php_eol"', $diagnose_sec );
		$this->assertStringContainsString( 'data-wpcy-security-item="wp_integrity"', $diagnose_sec );
		$this->assertStringContainsString( 'data-wpcy-security-item="pkg_vuln"', $diagnose_sec );
		$this->assertStringNotContainsString( 'style="', $diagnose_sec );

		$diagnose_env = $this->render_page( 'wpcy-diagnose', array(), array( 'section' => 'env' ) );
		$this->assertStringContainsString( '组件互联与冲突检测', $diagnose_env );
		$this->assertStringContainsString( '未检测到同类改写或失效镜像冲突', $diagnose_env );

		$diagnose_tools = $this->render_page( 'wpcy-diagnose', array(), array( 'section' => 'tools' ) );
		$this->assertStringContainsString( '缓存与站点维护', $diagnose_tools );
		$this->assertStringContainsString( 'data-wpcy-tool="flush-updates"', $diagnose_tools );
		$this->assertStringContainsString( 'data-wpcy-tool="clear-transients"', $diagnose_tools );
		$this->assertStringContainsString( 'data-wpcy-tool="toggle-maintenance"', $diagnose_tools );
		$this->assertStringContainsString( 'data-wpcy-tool="site-snapshot"', $diagnose_tools );
		$this->assertStringContainsString( 'data-wpcy-open-tools-card="1"', $diagnose_tools );
		$this->assertStringContainsString( '站外开放诊断工具', $diagnose_tools );
		$this->assertStringContainsString( 'WordPress 速度与字体体检', $diagnose_tools );
		$this->assertStringContainsString( 'https://tools.modiqi.com/', $diagnose_tools );
		$this->assertStringNotContainsString( 'style="', $diagnose_tools );

		$wizard = $this->render_page( 'wpcy-onboarding' );
		$this->assertStringContainsString( 'data-wpcy-screen="wizard"', $wizard );
		$this->assertStringContainsString( '环境与冲突检测', $wizard );
		$this->assertStringContainsString( '装机组件推荐', $wizard );
		$this->assertStringContainsString( 'data-wpcy-starter-slug="wpavatar"', $wizard );
		$this->assertStringNotContainsString( 'style="', $wizard );

		$help = $this->render_page( 'wpcy', array(), array( 'view' => 'help' ) );
		$this->assertStringContainsString( '帮助与支持', $help );
		$this->assertStringContainsString( '技术支持↗', $help );
		$this->assertStringNotContainsString( '技术支持与问题反馈', $help );
	}

	/**
	 * Feature detail subviews and paid White-Label gate vs unlocked state render accurately.
	 */
	public function test_feature_subviews_and_whitelabel_gate_states(): void {
		foreach ( array( 'locale', 'noise', 'news', 'outbound' ) as $mod ) {
			$html = $this->render_page( 'wpcy-features', array(), array( 'module' => $mod ) );
			$this->assertNotEmpty( $html );
			$this->assertStringNotContainsString( 'style="', $html );
			if ( 'outbound' === $mod ) {
				$this->assertStringContainsString( '核心业务域名', $html );
				$this->assertStringContainsString( '始终放行', $html );
				$this->assertStringNotContainsString( '正在读取…', $html );
				$this->assertStringNotContainsString( '正在读取近期记录…', $html );
			}
		}

		$settings_html = $this->render_page( 'wpcy-connect' );
		$this->assertMatchesRegularExpression(
			'/<div class="field-ctl"><label class="opt"><input type="checkbox" id="wpcy-f-auto_recommend"[^>]*><span>[^<]*<\/span><\/label><p class="hint wpcy-auto-recommend-hint" data-wpcy-auto-recommend-hint="1"/',
			$settings_html
		);

		// Unentitled white-label view shows locked gate card and disabled inputs.
		$gated = $this->render_page( 'wpcy-features', array(), array( 'module' => 'whitelabel' ) );
		$this->assertStringContainsString( '商业白标授权', $gated );
		$this->assertStringContainsString( 'https://wpcy.com/go/oem', $gated );

		// Entitled white-label view unlocks save button and custom news feed input (wrapped transient format).
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				'fetched_at'   => '2026-11-21T00:00:00Z',
				'entitlements' => array(
					array(
						'service' => 'oem',
						'status'  => 'active',
					),
				),
			),
			3600
		);
		$unlocked = $this->render_page(
			'wpcy-features',
			array(
				'admin' => array(
					'whitelabel' => array(
						'enabled'       => true,
						'brand_name'    => '星云建站',
						'news_feed_url' => 'https://nebula.example.com/news.json',
					),
				),
			),
			array( 'module' => 'whitelabel' )
		);
		$this->assertStringContainsString( '保存白标设置', $unlocked );
		$this->assertStringContainsString( '星云建站', $unlocked );
		$this->assertStringNotContainsString( '商业白标授权', $unlocked );
	}

	/**
	 * Overview SSR hydrates cached server probe results and switches cleanly in recovery mode.
	 */
	public function test_overview_hydrates_cached_probes_and_recovery_mode(): void {
		set_transient(
			'wpcy_diagnostics_results',
			array(
				array(
					'target'     => 'api.wenpai.net',
					'result'     => 'ok',
					'latency_ms' => 38,
					'checked_at' => '2026-11-21T03:30:00Z',
				),
				array(
					'target'     => 'cdnjs.admincdn.com',
					'result'     => 'ok',
					'latency_ms' => 24,
					'checked_at' => '2026-11-21T03:30:00Z',
				),
				array(
					'target'     => 'cn.cravatar.com',
					'result'     => 'fallback',
					'latency_ms' => 112,
					'checked_at' => '2026-11-21T03:30:00Z',
				),
			),
			3600
		);

		$hydrated = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( '38<small>ms</small>', $hydrated );
		$this->assertStringContainsString( '24<small>ms</small>', $hydrated );
		$this->assertStringContainsString( '112<small>ms</small>', $hydrated );
		$this->assertStringContainsString( '58 <small>ms</small>', $hydrated );
		$this->assertStringContainsString( '11-21 11:30 更新', $hydrated );
		$this->assertStringContainsString( '1 项通道发生自动回退', $hydrated );

		$recovery = $this->render_page( 'wpcy', array( 'recovery_mode' => true ) );
		$this->assertStringContainsString( '恢复模式生效中，镜像与静态加速已暂停', $recovery );
		$recovery_no_meter = (string) preg_replace( '/<i style="inline-size:[0-9]+%"><\/i>/', '', $recovery );
		$this->assertStringNotContainsString( 'style="', $recovery_no_meter );
	}

	/**
	 * White-Label agency promo slot customization, promo_hidden expansion, dismissed suggestions,
	 * and native WP Dashboard news widget all render cleanly.
	 */
	public function test_whitelabel_agency_promo_slot_suggestions_and_dashboard_widget(): void {
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'active',
				),
			),
			3600
		);

		// 1. Agency customizes Overview promo slot for their own brand services (zero close button).
		$agency_promo = $this->render_page(
			'wpcy',
			array(
				'connectivity' => array(
					'dashboard_feeds' => 'block',
				),
				'admin'        => array(
					'whitelabel' => array(
						'enabled'         => true,
						'brand_name'      => '星云建站',
						'hide_links'      => true,
						'promo_hidden'    => false,
						'promo_badge'     => '年度运维',
						'promo_title'     => '云服务器续费立减 20%',
						'promo_desc'      => '含每日异地备份与专属工程师响应。',
						'promo_cta_label' => '联系专属顾问 ↗',
						'promo_cta_url'   => 'https://nebula.example.com/renew',
					),
				),
			)
		);
		$this->assertStringContainsString( '星云建站 · 专属服务', $agency_promo );
		$this->assertStringContainsString( '云服务器续费立减 20%', $agency_promo );
		$this->assertStringContainsString( 'https://nebula.example.com/renew', $agency_promo );
		$this->assertStringNotContainsString( 'data-wenpai-ad-dismiss', $agency_promo );
		$this->assertStringNotContainsString( 'data-wpcy-sug-row=', $agency_promo );

		// 2. Agency turns on promo_hidden in White-Label settings -> ad_slot omitted, right card spans full width.
		$hidden_promo = $this->render_page(
			'wpcy',
			array(
				'admin' => array(
					'whitelabel' => array(
						'enabled'      => true,
						'brand_name'   => '星云建站',
						'promo_hidden' => true,
					),
				),
			)
		);
		$this->assertStringNotContainsString( 'data-wenpai-ad-slot', $hidden_promo );
		$this->assertStringContainsString( 'wenpai-split--reverse wenpai-split--equal is-single', $hidden_promo );

		// 3. Dismissed suggestion IDs in wpcy_announcements_dismissed are suppressed on SSR.
		update_option( 'wpcy_announcements_dismissed', array( 'sug.feeds', 'sug.passport' ) );
		$dismissed_overview = $this->render_page( 'wpcy' );
		$this->assertStringNotContainsString( 'data-wpcy-sug-row="sug.feeds"', $dismissed_overview );
		$this->assertStringNotContainsString( 'data-wpcy-sug-row="sug.passport"', $dismissed_overview );

		// 4. Native WP Dashboard replacement news widget renders cleanly.
		ob_start();
		KitRenderer::render_dashboard_news_widget(
			Defaults::settings(),
			array(
				array(
					'id'           => 'rel-681',
					'category'     => 'release',
					'title'        => 'WordPress 6.8.1 中文维护包说明',
					'url'          => 'https://wptea.com/rel-681',
					'published_at' => '2026-11-20T10:00:00Z',
				),
			)
		);
		$widget_html = (string) ob_get_clean();
		$this->assertStringContainsString( 'WordPress 6.8.1 中文维护包说明', $widget_html );
		$this->assertStringContainsString( '已替换默认慢速海外新闻源', $widget_html );
		$this->assertStringNotContainsString( 'style="', $widget_html );
	}

	/**
	 * ServicesView keeps the 3 built-in core cards pinned first and triage-sorts active companion cards
	 * into attention (`bad`/`warn`) -> healthy (`ok`) -> muted/other stably.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_services_module_grid_triage_sorts_attention_companions_after_builtins(): void {
		if ( ! function_exists( '\get_plugins' ) ) {
			eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- isolated process WP plugin registry stub for triage sort test.
				'function get_plugins() {
					return array(
						"wpmind/wpmind.php" => array( "Version" => "2.0.0" ),
						"wpsss/wpsss.php"   => array( "Version" => "1.5.0" ),
						"wpslug/wpslug.php" => array( "Version" => "1.4.0" ),
						"wpbee/wpbee.php"   => array( "Version" => "1.0.0" ),
					);
				}'
			);
		}
		\WenPai\ChinaYes\Tests\Unit\Config\OptionStore::$options['active_plugins'] = array(
			'wpmind/wpmind.php',
			'wpsss/wpsss.php',
			'wpslug/wpslug.php',
			'wpbee/wpbee.php',
		);

		AdminStore::$hooks['wpcy_service_status'][] = static function ( $reports ): array {
			$reports            = is_array( $reports ) ? $reports : array();
			$reports['ai']      = array(
				'pill'  => '运行中',
				'state' => 'ok',
			);
			$reports['storage'] = array(
				'pill'  => '待配置',
				'state' => 'warn',
			);
			$reports['slug']    = array(
				'pill'  => '未启用',
				'state' => 'mute',
			);
			$reports['wpbee']   = array(
				'pill'  => '待接入',
				'state' => 'bad',
			);
			return $reports;
		};

		$services_html = $this->render_page( 'wpcy-services' );
		preg_match_all( '/data-wpcy-core-card="([^"]+)"/', $services_html, $matches );
		$order = $matches[1];

		$this->assertSame( array( 'wporg', 'admincdn', 'cravatar', 'storage', 'wpbee', 'ai', 'slug' ), $order );
	}
}
