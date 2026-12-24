<?php
/**
 * Comprehensive unit tests for Phase 2:
 * 1) Three operating modes (`standard` | `minimal` | `agent`), priority matrix,
 *    30m temporary human unlock, Safe Mode escape hatch, and `wp wpcy mode` CLI.
 * 2) WordPress 7.0+ Abilities (`wpcy/site-profile`, `wpcy/recommend-plan`, `wpcy/apply-plan`),
 *    5-layer Prompt Injection defense, L2 out-of-band confirmation, SSRF & allowlist guard,
 *    multisite hard isolation, hourly rate-limit breaker, 5-snapshot rollback, and audit export.
 * 3) Per-plugin ad-blocker exemption (`admin.promo_exempt_slugs`) in PromoRules & UI.
 * 4) Multi-channel CloudCompliance (3 canonical states, auto-clear, headers, banner, integrity check).
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\AdminModule;
use WenPai\ChinaYes\Admin\NoticeControl\PromoRules;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\Views\KitUi;
use WenPai\ChinaYes\Agent\AgentAuditLog;
use WenPai\ChinaYes\Agent\AgentGovernance;
use WenPai\ChinaYes\Agent\PlanApplier;
use WenPai\ChinaYes\Agent\PlanRecommender;
use WenPai\ChinaYes\Agent\SiteProfileBuilder;
use WenPai\ChinaYes\Cli\AuditCommand;
use WenPai\ChinaYes\Cli\IntegrityCommand;
use WenPai\ChinaYes\Cli\ModeCommand;
use WenPai\ChinaYes\Cli\PlanCommand;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Core\CloudCompliance;
use WenPai\ChinaYes\Rest\AgentController;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WP_REST_Request;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies Phase 2 operating modes, Agent governance, promo exemptions, and cloud compliance.
 */
final class Phase2ModesAgentComplianceTest extends TestCase {
	use KitRendererTestTrait {
		setUp as private trait_set_up;
	}

	/**
	 * Reset global option/admin stores before each test.
	 */
	protected function setUp(): void {
		$this->trait_set_up();
		AdminStore::$caps['manage_options']         = true;
		AdminStore::$caps['manage_network_options'] = true;
		AdminStore::$nonces['valid_nonce']          = true;
	}

	/**
	 * Clean up global stores after each test.
	 */
	protected function tearDown(): void {
		AdminStore::reset();
		OptionStore::reset();
		parent::tearDown();
	}

	/**
	 * Mode priority matrix (`WPCY_AGENT_LOCK` > `WPCY_UI_MODE` > OEM > `admin.ui_mode`),
	 * 30m temporary human unlock, minimal 3-tab collapse, and Safe Mode escape hatch.
	 */
	public function test_mode_priority_matrix_unlock_minimal_tabs_and_safe_reset(): void {
		$settings = Defaults::settings();
		$this->assertSame( UiMode::MODE_STANDARD, UiMode::effective_mode( $settings ) );
		$this->assertFalse( UiMode::is_minimal( $settings ) );
		$this->assertFalse( UiMode::is_agent( $settings ) );

		// Minimal mode collapses top navigation from 6 tabs to 3 (overview, settings, diagnose).
		$settings['admin']['ui_mode'] = UiMode::MODE_MINIMAL;
		$this->assertTrue( UiMode::is_minimal( $settings ) );
		$shell = KitUi::shell_args( 'overview', '4.1.0', array(), false, $settings );
		$ids   = array_column( $shell['tabs'], 'id' );
		$this->assertSame( array( 'overview', 'settings', 'diagnose' ), $ids );

		$min_html = $this->render_page( 'wpcy', $settings );
		$this->assertStringContainsString( 'data-wpcy-minimal-bar="1"', $min_html );
		$this->assertStringContainsString( '切换回标准模式', $min_html );
		$this->assertStringContainsString( 'btn-sm" data-wpcy-switch-mode="standard"', $min_html );
		$this->assertStringNotContainsString( '精选推荐', $min_html );

		// Minimal mode Settings card renders only the 2 essential rows (mode + menu grouping) and hides naming/icon style rows.
		$min_settings_html = $this->render_page( 'wpcy-connect', $settings );
		$this->assertStringContainsString( 'data-wpcy-ui-prefs-card="1"', $min_settings_html );
		$this->assertStringContainsString( 'data-wpcy-ui-mode="1"', $min_settings_html );
		$this->assertStringContainsString( 'admin_group_suite_menus', $min_settings_html );
		$this->assertStringNotContainsString( 'data-wpcy-naming-mode="1"', $min_settings_html );
		$this->assertStringNotContainsString( 'data-wpcy-icon-mode="1"', $min_settings_html );

		// Constant WPCY_UI_MODE overrides persisted admin.ui_mode.
		AdminStore::$hooks['wpcy_ui_mode_constant_override'][] = static function (): array {
			return array(
				'agent_lock' => false,
				'ui_mode'    => 'agent',
			);
		};
		$this->assertSame( UiMode::MODE_AGENT, UiMode::effective_mode( $settings ) );
		$this->assertTrue( UiMode::is_soft_locked( $settings, 1 ) );

		// 30-minute temporary human unlock flips soft lock off and reports remaining minutes.
		$this->assertTrue( UiMode::grant_temp_unlock( 1 ) );
		$this->assertFalse( UiMode::is_soft_locked( $settings, 1 ) );
		$this->assertGreaterThan( 0, UiMode::remaining_unlock_minutes( 1 ) );
		$this->assertTrue( UiMode::clear_temp_unlock( 1 ) );
		$this->assertTrue( UiMode::is_soft_locked( $settings, 1 ) );

		// WPCY_AGENT_LOCK overrides everything and blocks temporary unlock.
		AdminStore::$hooks['wpcy_ui_mode_constant_override'] = array(
			static function (): array {
				return array(
					'agent_lock' => true,
					'ui_mode'    => 'minimal',
				);
			},
		);
		$this->assertSame( UiMode::MODE_AGENT, UiMode::effective_mode( $settings ) );
		$this->assertTrue( UiMode::is_hard_locked() );
		$this->assertFalse( UiMode::grant_temp_unlock( 1 ) );
		$hard_html = $this->render_page( 'wpcy-connect', $settings );
		$this->assertStringContainsString( 'data-wpcy-agent-lock-bar="hard"', $hard_html );
		$this->assertStringNotContainsString( 'data-wpcy-agent-unlock', $hard_html );

		// Clear constant override and verify Safe Mode reset link + handler + ModeCommand CLI.
		AdminStore::$hooks['wpcy_ui_mode_constant_override'] = array();
		$repo = new Repository();
		$repo->set( 'admin.ui_mode', UiMode::MODE_AGENT );
		$link = UiMode::plugin_action_reset_link( $repo->all() );
		$this->assertStringContainsString( '重置界面模式', $link );
		$this->assertStringContainsString( UiMode::SAFE_RESET_ACTION, $link );

		// Invalid nonce is rejected; valid nonce resets to standard.
		$this->assertFalse(
			UiMode::handle_safe_mode_reset_request(
				$repo,
				array(
					'action'   => UiMode::SAFE_RESET_ACTION,
					'_wpnonce' => 'bad',
				)
			)
		);
		$this->assertTrue(
			UiMode::handle_safe_mode_reset_request(
				$repo,
				array(
					'action'   => UiMode::SAFE_RESET_ACTION,
					'_wpnonce' => 'valid_nonce',
				)
			)
		);
		$this->assertSame( UiMode::MODE_STANDARD, $repo->get( 'admin.ui_mode' ) );
		$this->assertSame( '', UiMode::plugin_action_reset_link( $repo->all() ) );

		// AdminModule filter_plugin_action_links appends reset link when non-standard.
		$admin_mod = new AdminModule( $repo );
		$repo->set( 'admin.ui_mode', UiMode::MODE_MINIMAL );
		$filtered_links = $admin_mod->filter_plugin_action_links( array( 'settings' => '<a href="#">设置</a>' ) );
		$this->assertArrayHasKey( 'wpcy_reset_ui_mode', $filtered_links );

		// ModeCommand CLI status / set / reset.
		$cli = new ModeCommand( $repo );
		$this->assertSame( UiMode::MODE_MINIMAL, $cli->status_data()['mode'] );
		$this->assertFalse( $cli->set_mode( 'invalid_mode' )['ok'] );
		$this->assertTrue( $cli->set_mode( UiMode::MODE_AGENT )['ok'] );
		$this->assertSame( UiMode::MODE_AGENT, $cli->status_data()['mode'] );
		$this->assertTrue( $cli->reset_mode()['ok'] );
		$this->assertSame( UiMode::MODE_STANDARD, $cli->status_data()['mode'] );
	}

	/**
	 * Agent Mode Overview Hub card respects OEM `wl_hide_links`, renders pending plans,
	 * and Features + Wizard views render the mode selector.
	 */
	public function test_agent_hub_oem_filtering_and_mode_selectors(): void {
		$settings                     = Defaults::settings();
		$settings['admin']['ui_mode'] = UiMode::MODE_AGENT;

		AgentGovernance::create_pending_plan(
			array( 'install_plugins' => array( 'wpslug' ) ),
			array( 'install_plugin' ),
			'安装文派素格插件'
		);

		$agent_html = $this->render_page( 'wpcy', $settings );
		$this->assertStringContainsString( 'Agent 托管状态台', $agent_html );
		$this->assertStringContainsString( 'data-wpcy-agent-base="wpmind"', $agent_html );
		$this->assertStringContainsString( 'data-wpcy-agent-base="wpbee"', $agent_html );
		$this->assertStringContainsString( 'data-wpcy-approve-plan=', $agent_html );
		$this->assertStringContainsString( 'data-wpcy-reject-plan=', $agent_html );

		// OEM white-label with hide_links strips WPMind/WPBee commercial links even in Agent Mode.
		AdminStore::$hooks['wpcy_whitelabel_entitled'][] = static function (): bool {
			return true;
		};
		$settings['admin']['whitelabel']['enabled']      = true;
		$settings['admin']['whitelabel']['hide_links']   = true;

		$oem_agent_html = $this->render_page( 'wpcy', $settings );
		$this->assertStringContainsString( 'Agent 托管状态台', $oem_agent_html );
		$this->assertStringNotContainsString( 'data-wpcy-agent-base="wpmind"', $oem_agent_html );
		$this->assertStringNotContainsString( 'data-wpcy-agent-base="wpbee"', $oem_agent_html );

		// Mode selector exists in Settings -> 后台界面与菜单 and Wizard Step 1 (moved out of Features).
		$std_settings  = Defaults::settings();
		$settings_html = $this->render_page( 'wpcy-connect', $std_settings );
		$this->assertStringContainsString( 'data-wpcy-ui-prefs-card="1"', $settings_html );
		$this->assertStringContainsString( 'data-wpcy-ui-mode="1"', $settings_html );
		$this->assertStringContainsString( 'data-wpcy-naming-mode="1"', $settings_html );
		$this->assertStringContainsString( 'data-wpcy-icon-mode="1"', $settings_html );
		$feat_html = $this->render_page( 'wpcy-features', $std_settings );
		$this->assertStringNotContainsString( 'data-wpcy-ui-mode="1"', $feat_html );
		$wiz_html = $this->render_page( 'wpcy-onboarding', $std_settings );
		$this->assertStringContainsString( 'data-wpcy-wizard-ui-mode="1"', $wiz_html );

		// Agency OEM mode row remains accessible in Minimal Mode Settings card.
		$oem_min                                       = Defaults::settings();
		$oem_min['admin']['ui_mode']                   = UiMode::MODE_MINIMAL;
		$oem_min['admin']['whitelabel']['enabled']     = true;
		$oem_min['admin']['whitelabel']['agency_mode'] = false;
		$oem_min_html                                  = $this->render_page( 'wpcy-connect', $oem_min );
		$this->assertStringContainsString( 'data-wpcy-ui-mode="1"', $oem_min_html );
		$this->assertStringContainsString( 'wl_agency_mode', $oem_min_html );
		$this->assertStringNotContainsString( 'data-wpcy-naming-mode="1"', $oem_min_html );
		$this->assertStringNotContainsString( 'data-wpcy-icon-mode="1"', $oem_min_html );
	}

	/**
	 * `wpcy/site-profile` emits strictly structured non-PII/non-secret signals,
	 * and `wpcy/recommend-plan` strips WenPai/Weixiaoduo promos under OEM `hide_links`.
	 */
	public function test_site_profile_zero_pii_and_recommend_plan_oem_stripping(): void {
		OptionStore::$options['admin_email'] = 'secret-owner@brand.example';
		$repo                                = new Repository();
		$repo->set( 'admin.whitelabel.agency_key', 'AbCdEfGhIjKlMnOpQrSt' );

		$profile = SiteProfileBuilder::build(
			$repo,
			array(
				'woocommerce/woocommerce.php',
				'elementor/elementor.php',
				'wpmind/wpmind.php',
			)
		);

		$this->assertTrue( $profile['symptoms']['woocommerce_active'] );
		$this->assertFalse( $profile['symptoms']['smtp_configured'] );
		$this->assertGreaterThanOrEqual( 1, $profile['symptoms']['ad_heavy_plugin_count'] );
		$this->assertTrue( $profile['wenpai_suite']['wpmind_active'] );
		$this->assertFalse( $profile['wenpai_suite']['wpbee_active'] );

		$encoded = (string) wp_json_encode( $profile );
		$this->assertStringNotContainsString( 'secret-owner@brand.example', $encoded );
		$this->assertStringNotContainsString( 'AbCdEfGhIjKlMnOpQrSt', $encoded );

		// Standard recommend-plan returns 2–4 plugins and structured services.
		$plan = PlanRecommender::recommend( 'crossborder_shop', $repo, $profile );
		$this->assertSame( 'crossborder_shop', $plan['resolved_goal'] );
		$this->assertFalse( $plan['oem_filtered'] );
		$this->assertNotEmpty( $plan['recommended_plugins'] );
		$this->assertLessThanOrEqual( 4, count( $plan['recommended_plugins'] ) );

		// OEM hide_links strips commercial plugins & WenPai/Weixiaoduo promos.
		$oem_profile                      = $profile;
		$oem_profile['oem']['enabled']    = true;
		$oem_profile['oem']['hide_links'] = true;
		$oem_plan                         = PlanRecommender::recommend( 'crossborder_shop', $repo, $oem_profile );
		$this->assertTrue( $oem_plan['oem_filtered'] );
		$this->assertSame( array(), $oem_plan['recommended_plugins'] );
		foreach ( $oem_plan['recommended_services'] as $svc ) {
			$this->assertNotSame( 'feimail_smtp', $svc['id'] );
			$this->assertNotSame( 'multisite_dashboard', $svc['id'] );
		}
	}

	/**
	 * `wpcy/apply-plan` enforces L1 snapshot+rollback, L2 out-of-band approval (ignoring confirmed:true),
	 * SSRF/slug allowlist rejection, multisite hard isolation, rate-limit circuit breaker, and audit export.
	 */
	public function test_apply_plan_security_defenses_rollback_multisite_rate_limit_and_audit(): void {
		$repo    = new Repository();
		$applier = new PlanApplier( $repo );

		// 1) L1 safe change executes directly, captures snapshot, and supports rollback.
		$l1 = $applier->apply(
			array(
				'summary'  => '开启后台心跳降频',
				'settings' => array(
					'connectivity' => array( 'heartbeat' => 'on' ),
				),
			)
		);
		$this->assertIsArray( $l1 );
		$this->assertSame( 'applied', $l1['status'] );
		$this->assertSame( 'L1', $l1['risk_level'] );
		$this->assertSame( 'on', $repo->get( 'connectivity.heartbeat' ) );
		$snap_id = (string) $l1['snapshot_id'];
		$this->assertNotSame( '', $snap_id );

		// Capture 6 total snapshots to verify 5-snapshot ring buffer cap.
		for ( $i = 0; $i < 5; ++$i ) {
			AgentGovernance::capture_snapshot( $repo->all(), 'snap-' . $i );
		}
		$this->assertCount( 5, AgentGovernance::list_snapshots() );

		// Re-apply an L1 change to capture a fresh snapshot and roll back to 'off'.
		$repo->set( 'connectivity.heartbeat', 'off' );
		$l1_b = $applier->apply(
			array(
				'summary'  => '切换心跳',
				'settings' => array( 'connectivity' => array( 'heartbeat' => 'on' ) ),
			)
		);
		$this->assertIsArray( $l1_b );
		$this->assertSame( 'on', $repo->get( 'connectivity.heartbeat' ) );
		$rolled = $applier->rollback_snapshot( (string) $l1_b['snapshot_id'] );
		$this->assertIsArray( $rolled );
		$this->assertSame( 'rolled_back', $rolled['status'] );
		$this->assertSame( 'off', $repo->get( 'connectivity.heartbeat' ) );

		// 2) L2 high-risk change IGNORES caller-supplied `confirmed: true` and returns pending_approval.
		$l2 = $applier->apply(
			array(
				'confirmed' => true,
				'summary'   => '关闭 WooCommerce 支付豁免',
				'settings'  => array(
					'connectivity' => array(
						'woocommerce' => array( 'payment_bypass' => false ),
					),
				),
			)
		);
		$this->assertIsArray( $l2 );
		$this->assertSame( 'pending_approval', $l2['status'] );
		$this->assertSame( 'L2', $l2['risk_level'] );
		$this->assertContains( 'disable_payment_bypass', $l2['l2_actions'] );
		$this->assertStringContainsString( '#wpcy-pending-plans', (string) $l2['approval_url'] );
		// Setting MUST NOT have changed yet!
		$this->assertTrue( (bool) $repo->get( 'connectivity.woocommerce.payment_bypass' ) );

		// Approve via REST AgentController -> executes cleanly.
		$ctrl                      = new AgentController( $repo );
		$approve_req               = new WP_REST_Request();
		$approve_req->params['id'] = $l2['plan_id'];
		$approve_res               = $ctrl->approve_plan( $approve_req );
		$this->assertNotInstanceOf( \WP_Error::class, $approve_res );
		$this->assertFalse( (bool) $repo->get( 'connectivity.woocommerce.payment_bypass' ) );

		// Reject a second L2 plan via PlanCommand CLI.
		$l2_unbind = $applier->apply(
			array(
				'confirmed'      => true,
				'unbind_license' => true,
			)
		);
		$this->assertSame( 'pending_approval', $l2_unbind['status'] );
		$plan_cli = new PlanCommand( $repo );
		ob_start();
		$reject_code = $plan_cli->reject( array( (string) $l2_unbind['plan_id'] ), array() );
		ob_end_clean();
		$this->assertSame( 0, $reject_code );
		$this->assertNull( AgentGovernance::get_pending_plan( (string) $l2_unbind['plan_id'] ) );

		// 3) Allowlist & SSRF guard rejects external ZIP URLs, unknown slugs, HTTP, and private/loopback IPs.
		$bad_zip = $applier->apply( array( 'install_plugins' => array( 'https://evil.example/p.zip' ) ) );
		$this->assertTrue( is_wp_error( $bad_zip ) );
		$this->assertSame( AgentGovernance::ERR_SLUG_NOT_ALLOWED, $bad_zip->get_error_code() );

		$bad_slug = $applier->apply( array( 'install_plugins' => array( 'random-untrusted-plugin' ) ) );
		$this->assertTrue( is_wp_error( $bad_slug ) );
		$this->assertSame( AgentGovernance::ERR_SLUG_NOT_ALLOWED, $bad_slug->get_error_code() );

		foreach ( array(
			'http://public.example.com/feed',
			'https://127.0.0.1/admin',
			'https://10.0.0.5/internal',
			'https://169.254.169.254/latest/meta-data/',
			'https://192.168.1.10/api',
			'https://172.16.0.1/hook',
			'https://[::1]/loopback',
			'https://localhost/test',
		) as $blocked_url ) {
			$err = $applier->apply(
				array(
					'settings' => array(
						'admin' => array(
							'whitelabel' => array( 'help_url' => $blocked_url ),
						),
					),
				)
			);
			$this->assertTrue( is_wp_error( $err ), 'Expected SSRF rejection for ' . $blocked_url );
			$this->assertSame( AgentGovernance::ERR_URL_BLOCKED, $err->get_error_code() );
		}

		// 4) Multisite hard isolation: subsite admin without manage_network_options gets 403.
		OptionStore::$multisite                     = true;
		AdminStore::$caps['manage_network_options'] = false;
		$ms_err                                     = $applier->apply(
			array(
				'settings' => array( 'admin' => array( 'ui_mode' => 'minimal' ) ),
			)
		);
		$this->assertTrue( is_wp_error( $ms_err ) );
		$this->assertSame( AgentGovernance::ERR_MULTISITE_CAP, $ms_err->get_error_code() );
		$this->assertSame( 403, $ms_err->get_error_data()['status'] );
		OptionStore::$multisite                     = false;
		AdminStore::$caps['manage_network_options'] = true;

		// 5) Rate-limit circuit breaker returns 429 WPCY_AGENT_RATE_LIMITED.
		AdminStore::$transients                               = array();
		AdminStore::$hooks['wpcy_agent_hourly_write_limit'][] = static function (): int {
			return 2;
		};
		$this->assertIsArray( $applier->apply( array( 'settings' => array( 'connectivity' => array( 'heartbeat' => 'on' ) ) ) ) );
		$this->assertIsArray( $applier->apply( array( 'settings' => array( 'connectivity' => array( 'heartbeat' => 'off' ) ) ) ) );
		$limited = $applier->apply( array( 'settings' => array( 'connectivity' => array( 'heartbeat' => 'on' ) ) ) );
		$this->assertTrue( is_wp_error( $limited ) );
		$this->assertSame( AgentGovernance::ERR_RATE_LIMITED, $limited->get_error_code() );
		$this->assertSame( 429, $limited->get_error_data()['status'] );

		// 6) Audit log scrubs secrets/PII and exports clean Markdown & JSON.
		AgentAuditLog::record(
			'apply_plan',
			'applied',
			'L1',
			'Contact ops@company.cn with Bearer tok_secret_123',
			array(
				'api_key'    => 'should-strip',
				'agency_key' => 'should-strip',
				'safe_field' => 'ok',
			)
		);
		$audit_cli = new AuditCommand();
		$md        = $audit_cli->render_export( 'markdown' );
		$json      = $audit_cli->render_export( 'json' );
		$this->assertStringContainsString( '| 时间（UTC） | 操作 |', $md );
		$this->assertStringNotContainsString( 'ops@company.cn', $md );
		$this->assertStringNotContainsString( 'tok_secret_123', $md );
		$this->assertStringNotContainsString( 'should-strip', $json );
		$decoded_audit = json_decode( $json, true );
		$this->assertIsArray( $decoded_audit );
		$this->assertGreaterThan( 0, $decoded_audit['count'] );
	}

	/**
	 * Per-plugin ad-blocker exemption (`admin.promo_exempt_slugs`) skips exempted plugin CSS
	 * while preserving other active plugins' promo rules.
	 */
	public function test_promo_exempt_slugs_skips_exempted_plugin_rules(): void {
		$active = array( 'elementor', 'wpforms-lite' );
		$all    = PromoRules::build_css( $active, array() );
		$exempt = PromoRules::build_css( $active, array( 'elementor' ) );

		$this->assertStringContainsString( '.e-notice', $all );
		$this->assertStringNotContainsString( '.e-notice', $exempt );
		$this->assertStringContainsString( '.wpforms-review-notice', $exempt );

		// Diagnose & Noise feature screen renders exemption control when ad plugins are active.
		OptionStore::$options['active_plugins']  = array( 'elementor/elementor.php' );
		$settings                                = Defaults::settings();
		$settings['admin']['promo_exempt_slugs'] = array( 'elementor' );

		$noise_html = $this->render_page( 'wpcy-features', $settings, array( 'module' => 'noise' ) );

		$this->assertStringContainsString( 'data-wpcy-promo-exempt-card="1"', $noise_html );
		$this->assertStringContainsString( 'data-wpcy-promo-exempt-slug="elementor"', $noise_html );
	}

	/**
	 * CloudCompliance covers all 3 canonical states, auto-clears on 200 recovery,
	 * attaches zero-PII headers, renders neutral Overview/Diagnose banners, and checks integrity.
	 */
	public function test_cloud_compliance_states_auto_clear_headers_banners_and_integrity(): void {
		$identity = ( new Repository() )->get_identity();
		$uuid     = (string) $identity['site_uuid'];
		$this->assertNotSame( '', $uuid );

		// 1) Request headers: default -> oem_unsigned -> oem_signed -> skipped in recovery mode.
		$std_headers = CloudCompliance::request_headers( Defaults::settings() );
		$this->assertSame( $uuid, $std_headers['X-WPCY-Site-UUID'] );
		$this->assertSame( 'default', $std_headers['X-WPCY-Brand-State'] );

		$unsigned_cfg                                   = Defaults::settings();
		$unsigned_cfg['admin']['whitelabel']['enabled'] = true;
		$unsigned_headers                               = CloudCompliance::request_headers( $unsigned_cfg );
		$this->assertSame( 'oem_unsigned', $unsigned_headers['X-WPCY-Brand-State'] );

		AdminStore::$hooks['wpcy_whitelabel_entitled'][] = static function (): bool {
			return true;
		};
		$signed_headers                                  = CloudCompliance::request_headers( $unsigned_cfg );
		$this->assertSame( 'oem_signed', $signed_headers['X-WPCY-Brand-State'] );

		$rec_cfg                  = Defaults::settings();
		$rec_cfg['recovery_mode'] = true;
		$this->assertSame( array(), CloudCompliance::request_headers( $rec_cfg ) );

		// 2) All 3 canonical compliance payloads.
		$unbound = CloudCompliance::payload_for_code( CloudCompliance::CODE_DOMAIN_UNBOUND );
		$this->assertIsArray( $unbound );
		$this->assertSame( 200, $unbound['status'] );

		$grace = CloudCompliance::payload_for_code( CloudCompliance::CODE_GRACE_WARNING, array( 'grace_ends_at' => '2027-01-01T00:00:00Z' ) );
		$this->assertIsArray( $grace );
		$this->assertCount( 3, $grace['resolution_options'] );

		// 3) Upstream 403 suspended persists state and renders neutral banner on Overview & Diagnose.
		$ingested = CloudCompliance::ingest_response(
			array(
				'response' => array( 'code' => 403 ),
				'body'     => (string) wp_json_encode(
					array(
						'code' => CloudCompliance::CODE_CLOUD_SUSPENDED,
					)
				),
			)
		);
		$this->assertIsArray( $ingested );
		$this->assertSame( CloudCompliance::CODE_CLOUD_SUSPENDED, $ingested['code'] );
		$this->assertCount( 3, $ingested['resolution_options'] );

		$ov_html   = $this->render_page( 'wpcy', Defaults::settings() );
		$diag_html = $this->render_page( 'wpcy-diagnose', Defaults::settings() );
		$this->assertStringContainsString( 'data-wpcy-compliance-banner="WPCY_UNLICENSED_OEM_CLOUD_SUSPENDED"', $ov_html );
		$this->assertStringContainsString( 'https://wpcy.com/go/self-hosted', $ov_html );
		$this->assertStringContainsString( 'data-wpcy-compliance-banner="WPCY_UNLICENSED_OEM_CLOUD_SUSPENDED"', $diag_html );

		// 4) Valid 200 recovery response automatically clears cached compliance state.
		CloudCompliance::ingest_response(
			array(
				'response' => array( 'code' => 200 ),
				'body'     => (string) wp_json_encode( array( 'ok' => true ) ),
			)
		);
		$this->assertNull( CloudCompliance::current_state() );

		// 5) Integrity check handles dev checkout, matching manifest, and tampered file.
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- isolated temp fixture directory in unit test.
		$tmp_dir = sys_get_temp_dir() . '/wpcy-integrity-test-' . bin2hex( random_bytes( 4 ) );
		mkdir( $tmp_dir, 0755, true );
		file_put_contents( $tmp_dir . '/core.php', "<?php\n// clean\n" );

		$dev_res = ( new IntegrityCommand() )->check_data( $tmp_dir );
		$this->assertSame( 'dev_checkout', $dev_res['status'] );
		$this->assertTrue( $dev_res['clean'] );

		$hash = hash_file( 'sha256', $tmp_dir . '/core.php' );
		file_put_contents(
			$tmp_dir . '/' . CloudCompliance::INTEGRITY_FILE,
			(string) wp_json_encode(
				array(
					'build_sig' => 'sig-test-1',
					'files'     => array( 'core.php' => $hash ),
				)
			)
		);
		$ok_res = CloudCompliance::check_integrity( $tmp_dir );
		$this->assertSame( 'ok', $ok_res['status'] );
		$this->assertTrue( $ok_res['clean'] );

		file_put_contents( $tmp_dir . '/core.php', "<?php\n// tampered\n" );
		$mod_res = CloudCompliance::check_integrity( $tmp_dir );
		$this->assertSame( 'modified', $mod_res['status'] );
		$this->assertFalse( $mod_res['clean'] );
		$this->assertSame( array( 'core.php' ), $mod_res['mismatches'] );

		unlink( $tmp_dir . '/core.php' );
		unlink( $tmp_dir . '/' . CloudCompliance::INTEGRITY_FILE );
		rmdir( $tmp_dir );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.unlink_unlink,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}
