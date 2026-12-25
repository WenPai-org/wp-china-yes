<?php
/**
 * Unit tests for Phase 1 growth, diagnostics & ad-blocking suite:
 * 1) InstallRegistration zero-PII salted admin_email_hash & server aggregation persistence,
 * 2) FleetDetector local DB / server tier resolution + dynamic Overview promo card & dismiss,
 * 3) SmtpAudit transactional mail diagnostics + OEM white-label neutrality,
 * 4) Expanded PromoRules (~50+ rules), per-active-plugin CSS pruning, and auto-detect UI prompts.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\NoticeControl\PromoRules;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\InstallRegistration;
use WenPai\ChinaYes\Core\SuiteTelemetry;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Diagnostics\FleetDetector;
use WenPai\ChinaYes\Diagnostics\HealthAudit;
use WenPai\ChinaYes\Diagnostics\SmtpAudit;
use WenPai\ChinaYes\Rest\ToolsController;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WP_REST_Request;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies Phase 1 growth, diagnostics, and ad-blocking functionality end-to-end.
 */
class Phase1GrowthDiagnosticsAdblockTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * Reset global stores and wpdb before each test.
	 */
	protected function setUp(): void {
		parent::setUp();
		AdminStore::reset();
		OptionStore::reset();
		unset( $GLOBALS['wpdb'] );
	}

	/**
	 * Clean up global stores and wpdb after each test.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		AdminStore::reset();
		OptionStore::reset();
		parent::tearDown();
	}

	/**
	 * Salted `admin_email_hash` is included ONLY when telemetry is enabled and email is non-empty,
	 * and raw admin email NEVER appears in the outbound payload.
	 */
	public function test_install_registration_salted_email_hash_and_zero_pii(): void {
		OptionStore::$options['admin_email']                   = '  Owner@WenPai.CN  ';
		OptionStore::$options[ SuiteTelemetry::OPT_IN_OPTION ] = 1;

		$record  = InstallRegistration::ensure_local_record();
		$payload = InstallRegistration::build_payload( $record );
		$expect  = hash_hmac( 'sha256', 'owner@wenpai.cn', 'wenpai-owner-cluster-v1' );

		$this->assertTrue( SuiteTelemetry::is_enabled() );
		$this->assertArrayHasKey( 'admin_email_hash', $payload );
		$this->assertSame( $expect, $payload['admin_email_hash'] );
		$encoded = (string) wp_json_encode( $payload );
		$this->assertStringNotContainsString( 'owner@wenpai.cn', strtolower( $encoded ) );
		$this->assertStringNotContainsString( 'Owner@WenPai.CN', $encoded );

		// When telemetry is disabled, admin_email_hash must be omitted.
		OptionStore::$options[ SuiteTelemetry::OPT_IN_OPTION ] = 0;
		$this->assertFalse( SuiteTelemetry::is_enabled() );
		$payload_off = InstallRegistration::build_payload( $record );
		$this->assertArrayNotHasKey( 'admin_email_hash', $payload_off );

		// When admin_email is empty, admin_email_hash must be omitted even if telemetry is enabled.
		OptionStore::$options[ SuiteTelemetry::OPT_IN_OPTION ] = 1;
		OptionStore::$options['admin_email']                   = '   ';
		$payload_empty = InstallRegistration::build_payload( $record );
		$this->assertArrayNotHasKey( 'admin_email_hash', $payload_empty );
	}

	/**
	 * `InstallRegistration::sync_now()` persists server fleet aggregation fields into `wpcy_install_record`.
	 */
	public function test_install_registration_sync_now_persists_server_aggregation_fields(): void {
		OptionStore::$options['admin_email']                         = 'ops@brand.cn';
		OptionStore::$options[ SuiteTelemetry::OPT_IN_OPTION ]       = 1;
		AdminStore::$hooks['wpcy_install_register_allow_non_prod'][] = static function (): bool {
			return true;
		};
		AdminStore::$http_responses[]                                = array(
			'code' => 200,
			'body' => (string) wp_json_encode(
				array(
					'owner_site_count'       => 6,
					'same_root_domain_count' => 3,
					'recommend_tier'         => 'cluster',
				)
			),
		);

		$dispatched = InstallRegistration::sync_now();
		$this->assertTrue( $dispatched );
		$this->assertCount( 1, AdminStore::$http );
		$sent_body = (string) ( AdminStore::$http[0]['args']['body'] ?? '' );
		$this->assertStringContainsString( 'admin_email_hash', $sent_body );
		$this->assertStringNotContainsString( 'ops@brand.cn', $sent_body );

		$stored = OptionStore::$options[ InstallRegistration::RECORD_OPTION ] ?? array();
		$this->assertIsArray( $stored );
		$this->assertSame( 6, $stored['owner_site_count'] );
		$this->assertSame( 3, $stored['same_root_domain_count'] );
		$this->assertSame( 'cluster', $stored['recommend_tier'] );
	}

	/**
	 * FleetDetector resolves DB prefixes safely, merges server hints, and respects multisite rules.
	 */
	public function test_fleet_detector_tiers_and_safe_db_fallback(): void {
		// Missing $wpdb gracefully falls back to 1 with empty recommend_tier.
		$base = FleetDetector::detect();
		$this->assertFalse( $base['is_multisite'] );
		$this->assertSame( 1, $base['db_wp_count'] );
		$this->assertSame( 1, $base['effective_site_count'] );
		$this->assertSame( '', $base['recommend_tier'] );

		// Throwing $wpdb falls back to 1 cleanly without emitting PHP warnings.
		AdminStore::$transients = array();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated unit test mock for wpdb.
		$GLOBALS['wpdb'] = new class() {
			/**
			 * Suppress errors stub.
			 *
			 * @param bool $suppress Flag.
			 */
			public function suppress_errors( bool $suppress = true ): bool {
				return $suppress;
			}

			/**
			 * Simulate SQLite/DB failure.
			 *
			 * @param string $query Query.
			 * @return list<string>
			 * @throws \RuntimeException Always throws to verify safe fallback.
			 */
			public function get_col( string $query ): array {
				if ( '' !== $query ) {
					throw new \RuntimeException( 'SQLite syntax error near SHOW TABLES' );
				}
				return array();
			}
		};
		$this->assertSame( 1, FleetDetector::count_same_db_wp_installs() );

		// Same-DB 3-4 WP installs -> multisite tier and caches 7-day transient.
		AdminStore::$transients = array();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- isolated unit test mock for wpdb.
		$GLOBALS['wpdb'] = new class() {
			/**
			 * Suppress errors stub.
			 *
			 * @param bool $suppress Flag.
			 */
			public function suppress_errors( bool $suppress = true ): bool {
				return $suppress;
			}

			/**
			 * Return 4 WordPress options tables.
			 *
			 * @param string $query Query.
			 * @return list<string>
			 */
			public function get_col( string $query ): array {
				unset( $query );
				return array( 'wp_options', 'site2_options', 'site3_options', 'site4_options' );
			}
		};
		$ms              = FleetDetector::detect();
		$this->assertSame( 4, $ms['db_wp_count'] );
		$this->assertSame( 4, $ms['effective_site_count'] );
		$this->assertSame( 'multisite', $ms['recommend_tier'] );
		$this->assertSame( 4, AdminStore::$transients[ FleetDetector::DB_COUNT_TRANSIENT ] );

		// 5+ sites from server aggregation -> cluster tier.
		OptionStore::$options[ InstallRegistration::RECORD_OPTION ] = array(
			'owner_site_count'       => 5,
			'same_root_domain_count' => 2,
			'recommend_tier'         => '',
		);
		$cluster = FleetDetector::detect();
		$this->assertSame( 5, $cluster['server_site_count'] );
		$this->assertSame( 5, $cluster['effective_site_count'] );
		$this->assertSame( 'cluster', $cluster['recommend_tier'] );

		// Multisite without dashboard -> multisite_dashboard; with dashboard -> ''.
		AdminStore::$hooks['wpcy_fleet_snapshot'] = array(
			static function (): array {
				return array(
					'is_multisite'            => true,
					'has_multisite_dashboard' => false,
					'db_wp_count'             => 1,
					'server_site_count'       => 1,
					'effective_site_count'    => 1,
				);
			},
		);
		$ms_dash                                  = FleetDetector::detect();
		$this->assertSame( 'multisite_dashboard', $ms_dash['recommend_tier'] );

		AdminStore::$hooks['wpcy_fleet_snapshot'] = array(
			static function (): array {
				return array(
					'is_multisite'            => true,
					'has_multisite_dashboard' => true,
					'db_wp_count'             => 1,
					'server_site_count'       => 1,
					'effective_site_count'    => 1,
				);
			},
		);
		$ms_with_dash                             = FleetDetector::detect();
		$this->assertSame( '', $ms_with_dash['recommend_tier'] );
	}

	/**
	 * Overview promo card adapts dynamically to fleet tiers, supports dismissal, and hides under OEM white-label.
	 */
	public function test_overview_promo_card_tiers_dismiss_and_oem_suppression(): void {
		// 1. multisite_dashboard tier.
		AdminStore::$hooks['wpcy_fleet_snapshot'] = array(
			static function (): array {
				return array(
					'is_multisite'            => true,
					'has_multisite_dashboard' => false,
					'db_wp_count'             => 1,
					'server_site_count'       => 0,
					'effective_site_count'    => 1,
					'recommend_tier'          => 'multisite_dashboard',
				);
			},
		);
		$html_dash                                = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( 'data-wpcy-fleet-promo="multisite_dashboard"', $html_dash );
		$this->assertStringContainsString( '多站点配套', $html_dash );
		$this->assertStringContainsString( '升级现代化多站点统一仪表盘', $html_dash );
		$this->assertStringContainsString( 'https://wpmultisite.com', $html_dash );
		$this->assertStringContainsString( 'data-wpcy-dismiss-fleet="1"', $html_dash );
		$this->assertStringContainsString( '不再提示', $html_dash );

		// 2. multisite tier (3 sites).
		AdminStore::$hooks['wpcy_fleet_snapshot'] = array(
			static function (): array {
				return array(
					'is_multisite'            => false,
					'has_multisite_dashboard' => false,
					'db_wp_count'             => 3,
					'server_site_count'       => 0,
					'effective_site_count'    => 3,
					'recommend_tier'          => 'multisite',
				);
			},
		);
		$html_ms                                  = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( 'data-wpcy-fleet-promo="multisite"', $html_ms );
		$this->assertStringContainsString( '检测到名下已有 3 个独立站点', $html_ms );
		$this->assertStringContainsString( '了解文派多站点 ↗', $html_ms );

		// 3. cluster tier (7 sites).
		AdminStore::$hooks['wpcy_fleet_snapshot'] = array(
			static function (): array {
				return array(
					'is_multisite'            => false,
					'has_multisite_dashboard' => false,
					'db_wp_count'             => 1,
					'server_site_count'       => 7,
					'effective_site_count'    => 7,
					'recommend_tier'          => 'cluster',
				);
			},
		);
		$html_cluster                             = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( 'data-wpcy-fleet-promo="cluster"', $html_cluster );
		$this->assertStringContainsString( '检测到名下已有 7 个站点，可升级站群托管', $html_cluster );
		$this->assertStringContainsString( 'https://www.weixiaoduo.com/multisite-services', $html_cluster );
		$this->assertStringContainsString( '了解薇晓朵站群 ↗', $html_cluster );

		// 4. OEM white-label strictly suppresses fleet promo.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array(
			static function (): bool {
				return true;
			},
		);
		$wl_settings                                   = Defaults::settings();
		$wl_settings['admin']['whitelabel']['enabled'] = true;
		$html_oem                                      = $this->render_page( 'wpcy', $wl_settings );
		$this->assertStringNotContainsString( 'data-wpcy-fleet-promo', $html_oem );
		$this->assertStringNotContainsString( 'weixiaoduo.com/multisite-services', $html_oem );
		$this->assertStringNotContainsString( 'data-wpcy-dismiss-fleet', $html_oem );
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array();

		// 5. Dismiss via ToolsController persists wpcy_dismiss_fleet_promo and falls back cleanly.
		$tools = new ToolsController( new Repository(), new Checker() );
		$resp  = $tools->dismiss_fleet_promo( new WP_REST_Request() );
		$this->assertSame( 200, $resp->get_status() );
		$this->assertTrue( FleetDetector::is_promo_dismissed() );

		$html_after_dismiss = $this->render_page( 'wpcy' );
		$this->assertStringNotContainsString( 'data-wpcy-fleet-promo', $html_after_dismiss );
		$this->assertStringNotContainsString( 'data-wpcy-dismiss-fleet', $html_after_dismiss );
		$this->assertStringContainsString( '精选推荐', $html_after_dismiss );
	}

	/**
	 * SmtpAudit detects missing SMTP, active SMTP plugins, `phpmailer_init` hooks, and OEM neutrality.
	 */
	public function test_smtp_audit_and_diagnose_view_rendering(): void {
		$settings = Defaults::settings();

		// Default site without SMTP / WooCommerce / open registration -> info severity + feiMail CTA.
		$missing_info = SmtpAudit::evaluate( $settings, array() );
		$this->assertFalse( $missing_info['configured'] );
		$this->assertSame( 'info', $missing_info['severity'] );
		$this->assertSame( '事务邮件发信通道', $missing_info['label'] );
		$this->assertSame( '了解菲邮 SMTP', $missing_info['action_label'] );
		$this->assertStringContainsString( 'section=partners', $missing_info['action_url'] );

		// WooCommerce active or users_can_register truthy -> warn severity.
		$missing_wc = SmtpAudit::evaluate( $settings, array( 'woocommerce/woocommerce.php' ) );
		$this->assertSame( 'warn', $missing_wc['severity'] );
		$this->assertSame( 'warn', $missing_wc['status'] );

		OptionStore::$options['users_can_register'] = '1';
		$missing_reg                                = SmtpAudit::evaluate( $settings, array() );
		$this->assertSame( 'warn', $missing_reg['severity'] );
		OptionStore::$options['users_can_register'] = '0';

		// Active feimail-smtp -> ok + 已由菲邮接管.
		$feimail = SmtpAudit::evaluate( $settings, array( 'feimail-smtp/feimail-smtp.php' ) );
		$this->assertTrue( $feimail['configured'] );
		$this->assertTrue( $feimail['feimail_active'] );
		$this->assertSame( 'ok', $feimail['status'] );
		$this->assertSame( '已由菲邮接管', $feimail['pill'] );

		// Active wp-mail-smtp -> ok + 已配置 SMTP.
		$wpms = SmtpAudit::evaluate( $settings, array( 'wp-mail-smtp/wp_mail_smtp.php' ) );
		$this->assertTrue( $wpms['configured'] );
		$this->assertFalse( $wpms['feimail_active'] );
		$this->assertSame( 'ok', $wpms['status'] );
		$this->assertSame( '已配置 SMTP', $wpms['pill'] );

		// Custom phpmailer_init hook -> ok + 已配置 SMTP.
		AdminStore::$hooks['phpmailer_init'][] = static function (): void {};
		$hook_ok                               = SmtpAudit::evaluate( $settings, array() );
		$this->assertTrue( $hook_ok['configured'] );
		$this->assertSame( 'ok', $hook_ok['status'] );
		$this->assertSame( '已配置 SMTP', $hook_ok['pill'] );
		AdminStore::$hooks['phpmailer_init'] = array();

		// HealthAudit preserves 6 scored items while exposing smtp key.
		$audit = HealthAudit::evaluate( $settings, array() );
		$this->assertCount( 6, $audit['items'] );
		$this->assertArrayHasKey( 'smtp', $audit );

		// DiagnoseView renders ecosystem audit links, feiMail DNS checker, and 3 real local-status rows (no generic 70+ row).
		$diag_html = $this->render_page( 'wpcy-diagnose', $settings );
		$this->assertStringContainsString( 'data-wpcy-audit-item="smtp"', $diag_html );
		$this->assertStringContainsString( '事务邮件发信通道', $diag_html );
		$this->assertStringNotContainsString( '了解菲邮 SMTP', $diag_html );
		$this->assertStringNotContainsString( '前往安装菲邮', $diag_html );
		$this->assertStringContainsString( '发信检测', $diag_html );
		$this->assertStringContainsString( 'https://feimail.com/dns/?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=smtp', $diag_html );
		$this->assertStringContainsString( '接口测试', $diag_html );
		$this->assertStringContainsString( 'https://wpcy.com/checker?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=wporg', $diag_html );
		$this->assertStringContainsString( '资源体检', $diag_html );
		$this->assertStringContainsString( 'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=public_assets', $diag_html );
		$this->assertStringContainsString( '头像体检', $diag_html );
		$this->assertStringContainsString( 'https://cravatar.com/site-audit/?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=avatar', $diag_html );
		$this->assertStringContainsString( '速度体检', $diag_html );
		$this->assertStringContainsString( 'https://tools.modiqi.com/tools/wp-speed-fonts?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=conflicts', $diag_html );
		$this->assertStringNotContainsString( '>工具箱<', $diag_html );
		$this->assertStringContainsString( '节点测试', $diag_html );
		$this->assertStringContainsString( 'https://wpcy.com/checker?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=probes', $diag_html );
		$this->assertStringContainsString( '外链体检', $diag_html );
		$this->assertStringContainsString( 'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=slow_resource', $diag_html );

		// Generic 70+ / 打开工具箱 row is removed from #wpcy-audit and replaced with 3 real local-status rows.
		$this->assertStringNotContainsString( 'data-wpcy-audit-item="modiqi_tools"', $diag_html );
		$this->assertStringNotContainsString( '70+ 工具', $diag_html );
		$this->assertStringNotContainsString( '打开工具箱', $diag_html );

		$this->assertStringContainsString( 'data-wpcy-audit-item="https_security"', $diag_html );
		$this->assertStringContainsString( 'HTTPS 与安全响应头', $diag_html );
		$this->assertStringContainsString( '建议启用 HTTPS', $diag_html );
		$this->assertStringContainsString( '安全头体检', $diag_html );
		$this->assertStringContainsString( 'https://tools.modiqi.com/tools/http-security?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=http_security', $diag_html );

		$this->assertStringContainsString( 'data-wpcy-audit-item="seo_sitemap"', $diag_html );
		$this->assertStringContainsString( '搜索引擎收录与 Sitemap', $diag_html );
		$this->assertStringContainsString( '允许收录', $diag_html );
		$this->assertStringContainsString( '收录体检', $diag_html );
		$this->assertStringContainsString( 'https://tools.modiqi.com/tools/sitemap?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=sitemap', $diag_html );

		$this->assertStringContainsString( 'data-wpcy-audit-item="ai_crawlers"', $diag_html );
		$this->assertStringContainsString( 'AI 爬虫与 llms.txt 可见度', $diag_html );
		$this->assertStringContainsString( '未配置', $diag_html );
		$this->assertStringContainsString( 'AI 爬虫检测', $diag_html );
		$this->assertStringContainsString( 'https://tools.modiqi.com/tools/ai-crawlers?utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=ai_crawlers', $diag_html );

		// Local status pills reflect real WordPress options & active companion state.
		OptionStore::$options['blog_public']    = '0';
		OptionStore::$options['active_plugins'] = array( 'wpmind/wpmind.php' );
		$diag_toggled                           = $this->render_page( 'wpcy-diagnose', $settings );
		$this->assertStringContainsString( '已禁止索引', $diag_toggled );
		$this->assertStringContainsString( '已就绪', $diag_toggled );
		OptionStore::$options['blog_public']    = '1';
		OptionStore::$options['active_plugins'] = array();

		// Security section renders 在线核验 external ghost links for all 4 rows when non-OEM.
		$sec_html = $this->render_page( 'wpcy-diagnose', $settings, array( 'section' => 'security' ) );
		$this->assertSame( 4, substr_count( $sec_html, '>在线核验<' ) );
		$this->assertStringContainsString( 'https://data.wenpai.net/examples/eol.html?utm_source=wpcy_plugin&amp;utm_medium=security_audit&amp;utm_content=php_eol', $sec_html );
		$this->assertStringContainsString( 'https://data.wenpai.net/examples/eol.html?utm_source=wpcy_plugin&amp;utm_medium=security_audit&amp;utm_content=wp_eol', $sec_html );
		$this->assertStringContainsString( 'https://data.wenpai.net/examples/wp-integrity.html?utm_source=wpcy_plugin&amp;utm_medium=security_audit&amp;utm_content=wp_integrity', $sec_html );
		$this->assertStringContainsString( 'https://data.wenpai.net/examples/pkg-vuln.html?utm_source=wpcy_plugin&amp;utm_medium=security_audit&amp;utm_content=pkg_vuln', $sec_html );

		// Configured SMTP site still gets 发信检测 for SPF/DKIM/DMARC verification when non-OEM.
		OptionStore::$options['active_plugins'] = array( 'feimail-smtp/feimail-smtp.php' );
		$diag_smtp_ok                           = $this->render_page( 'wpcy-diagnose', $settings );
		$this->assertStringContainsString( '发信检测', $diag_smtp_ok );
		$this->assertStringNotContainsString( '了解菲邮 SMTP', $diag_smtp_ok );
		OptionStore::$options['active_plugins'] = array();

		// Under OEM white-label: neutral advice with zero third-party brand link, and configured pill is 已配置.
		AdminStore::$hooks['wpcy_whitelabel_entitled'] = array(
			static function (): bool {
				return true;
			},
		);
		$wl_settings                                   = Defaults::settings();
		$wl_settings['admin']['whitelabel']['enabled'] = true;

		$oem_missing = SmtpAudit::evaluate( $wl_settings, array() );
		$this->assertSame( '', $oem_missing['action_label'] );
		$this->assertSame( '', $oem_missing['action_url'] );
		$this->assertStringContainsString( '建议配置独立 SMTP 发信通道以提升到达率。', $oem_missing['detail'] );

		$oem_ok = SmtpAudit::evaluate( $wl_settings, array( 'feimail-smtp/feimail-smtp.php' ) );
		$this->assertSame( '已配置', $oem_ok['pill'] );

		$diag_oem_html = $this->render_page( 'wpcy-diagnose', $wl_settings );
		$this->assertStringContainsString( '建议配置独立 SMTP 发信通道以提升到达率。', $diag_oem_html );
		$this->assertStringNotContainsString( '了解菲邮 SMTP', $diag_oem_html );

		// Under OEM hide_links: suppress all external ecosystem tool links across Audit, Security, and Tools sections,
		// while preserving the 3 real local-status rows cleanly without external buttons.
		$wl_settings['admin']['whitelabel']['hide_links'] = true;
		$diag_oem_hidden                                  = $this->render_page( 'wpcy-diagnose', $wl_settings );
		$this->assertStringContainsString( 'data-wpcy-audit-item="https_security"', $diag_oem_hidden );
		$this->assertStringContainsString( 'data-wpcy-audit-item="seo_sitemap"', $diag_oem_hidden );
		$this->assertStringContainsString( 'data-wpcy-audit-item="ai_crawlers"', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>外链体检<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>发信检测<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>接口测试<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>资源体检<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>头像体检<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>节点测试<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>速度体检<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>安全头体检<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>收录体检<', $diag_oem_hidden );
		$this->assertStringNotContainsString( '>AI 爬虫检测<', $diag_oem_hidden );
		$this->assertStringNotContainsString( 'feimail.com/dns', $diag_oem_hidden );
		$this->assertStringNotContainsString( 'feimail.com/smtp', $diag_oem_hidden );
		$this->assertStringNotContainsString( 'wpcy.com/checker', $diag_oem_hidden );
		$this->assertStringNotContainsString( 'cravatar.com/site-audit', $diag_oem_hidden );
		$this->assertStringNotContainsString( 'admincdn.com/lab', $diag_oem_hidden );
		$this->assertStringNotContainsString( 'tools.modiqi.com', $diag_oem_hidden );
		$this->assertStringNotContainsString( 'data-wpcy-audit-item="modiqi_tools"', $diag_oem_hidden );

		$sec_oem_hidden = $this->render_page( 'wpcy-diagnose', $wl_settings, array( 'section' => 'security' ) );
		$this->assertStringNotContainsString( '>在线核验<', $sec_oem_hidden );
		$this->assertStringNotContainsString( 'data.wenpai.net/examples/', $sec_oem_hidden );

		$tools_oem_hidden = $this->render_page( 'wpcy-diagnose', $wl_settings, array( 'section' => 'tools' ) );
		$this->assertStringNotContainsString( 'data-wpcy-open-tools-card="1"', $tools_oem_hidden );
		$this->assertStringNotContainsString( 'tools.modiqi.com', $tools_oem_hidden );
	}

	/**
	 * Expanded PromoRules (~50+ selectors) all pass safety checks, detect active ad-heavy plugins accurately,
	 * and prune CSS cleanly to active plugins + universal SDKs.
	 */
	public function test_promo_rules_expanded_catalog_detection_and_css_pruning(): void {
		$rules = PromoRules::builtin_rules();
		$this->assertGreaterThanOrEqual( 42, count( $rules ) );

		foreach ( $rules as $rule ) {
			$sel = $rule['selector'];
			$this->assertFalse( PromoRules::is_protected_selector( $sel ), 'Must not be protected: ' . $sel );
			$this->assertSame( $sel, PromoRules::sanitize_selector( $sel ), 'Must pass sanitizer unchanged: ' . $sel );
		}

		// Default active_selectors(null) preserves full catalog.
		$all = PromoRules::active_selectors();
		$this->assertCount( count( $rules ), $all );

		// Detection accuracy for active ad-heavy plugins (including slug basenames and YITH prefix).
		$detected = PromoRules::detect_active_ad_plugins(
			array(
				'wordpress-seo/wp-seo.php',
				'elementor/elementor.php',
				'yith-woocommerce-wishlist/init.php',
				'akismet/akismet.php',
			)
		);
		$this->assertSame( 3, $detected['plugin_count'] );
		$this->assertSame( 9, $detected['rule_count'] );
		$slugs = array_column( $detected['plugins'], 'slug' );
		$this->assertSame( array( 'wordpress-seo', 'yith', 'elementor' ), $slugs );

		// Per-active-plugin CSS pruning: wordpress-seo includes Yoast + universal SDKs, excludes unrelated plugins.
		$pruned_css = PromoRules::build_css( array( 'wordpress-seo' ) );
		$this->assertStringContainsString( '.yst-license-notice', $pruned_css );
		$this->assertStringContainsString( '#sidebar-container.wpseo_content_cell', $pruned_css );
		$this->assertStringContainsString( '.fs-notice.promotion', $pruned_css );
		$this->assertStringContainsString( '#sui-cross-sell-footer', $pruned_css );
		$this->assertStringContainsString( '.bsf-notice-promo', $pruned_css );

		$this->assertStringNotContainsString( '.e-notice--extended', $pruned_css );
		$this->assertStringNotContainsString( '.wpforms-review-notice', $pruned_css );
		$this->assertStringNotContainsString( '.updraft-ad-container', $pruned_css );
		$this->assertStringNotContainsString( '.wc-connect-banner', $pruned_css );
	}

	/**
	 * FeaturesView & DiagnoseView show one-click ad-block prompt when hide_promo is OFF,
	 * and live matched summary when hide_promo is ON.
	 */
	public function test_adblock_ui_prompt_when_off_and_live_summary_when_on(): void {
		OptionStore::$options['active_plugins'] = array(
			'wordpress-seo/wp-seo.php',
			'elementor/elementor.php',
		);

		// 1. hide_promo OFF -> shows quiet prompt + one-click button in Features, Noise detail, and Diagnose.
		$off_settings                        = Defaults::settings();
		$off_settings['admin']['hide_promo'] = false;

		$feat_off = $this->render_page( 'wpcy-features', $off_settings );
		$this->assertStringContainsString( 'data-wpcy-adblock-prompt="1"', $feat_off );
		$this->assertStringContainsString( 'data-wpcy-enable-hide-promo="1"', $feat_off );
		$this->assertStringContainsString( '一键开启去广告', $feat_off );
		$this->assertStringContainsString( 'Yoast SEO、Elementor 等 2 款含高频推广条的第三方插件', $feat_off );

		$noise_off = $this->render_page( 'wpcy-features', $off_settings, array( 'module' => 'noise' ) );
		$this->assertStringContainsString( 'data-wpcy-enable-hide-promo="1"', $noise_off );
		$this->assertStringContainsString( '一键开启去广告', $noise_off );

		$diag_off = $this->render_page( 'wpcy-diagnose', $off_settings );
		$this->assertStringContainsString( 'data-wpcy-audit-item="promo_adblock"', $diag_off );
		$this->assertStringContainsString( 'data-wpcy-enable-hide-promo="1"', $diag_off );
		$this->assertStringContainsString( '一键开启去广告', $diag_off );

		// 2. hide_promo ON -> shows live matched count summary and NO one-click prompt button.
		$on_settings                        = Defaults::settings();
		$on_settings['admin']['hide_promo'] = true;
		$expected_summary                   = '已为当前站点匹配 2 款第三方插件的 8 条广告屏蔽规则（核心更新与安全告警始终保留）';

		$feat_on = $this->render_page( 'wpcy-features', $on_settings );
		$this->assertStringNotContainsString( 'data-wpcy-enable-hide-promo="1"', $feat_on );
		$this->assertStringContainsString( $expected_summary, $feat_on );

		$noise_on = $this->render_page( 'wpcy-features', $on_settings, array( 'module' => 'noise' ) );
		$this->assertStringNotContainsString( 'data-wpcy-enable-hide-promo="1"', $noise_on );
		$this->assertStringContainsString( $expected_summary, $noise_on );

		$diag_on = $this->render_page( 'wpcy-diagnose', $on_settings );
		$this->assertStringContainsString( 'data-wpcy-audit-item="promo_adblock"', $diag_on );
		$this->assertStringNotContainsString( 'data-wpcy-enable-hide-promo="1"', $diag_on );
		$this->assertStringContainsString( $expected_summary, $diag_on );
		$this->assertStringContainsString( '已匹配 8 条', $diag_on );

		// 3. Zero active ad-heavy plugins -> neither prompt nor promo_adblock row renders.
		OptionStore::$options['active_plugins'] = array();
		$diag_clean                             = $this->render_page( 'wpcy-diagnose', $off_settings );
		$this->assertStringNotContainsString( 'data-wpcy-audit-item="promo_adblock"', $diag_clean );
	}
}
