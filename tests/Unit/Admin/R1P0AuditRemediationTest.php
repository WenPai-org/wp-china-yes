<?php
/**
 * Regression unit tests for R1 P0/visual audit remediation items (WPCY-P0-01 through WPCY-P0-07 + screenshot copy fixes).
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\AdminModule;
use WenPai\ChinaYes\Admin\ProbeSnapshot;
use WenPai\ChinaYes\Admin\ProvidersView;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\Views\OverviewWidgets;
use WenPai\ChinaYes\Admin\Views\ServiceCatalog;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Agent\AgentGovernance;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Diagnostics\HealthAudit;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Covers R1 P0 fixes: crossborder scope context, OEM neutralization, ARCH-STRAT-2026-30 recommendations,
 * Diagnose fixes, quota sync attributes, fake-green elimination, destructive confirm gates, and copy hygiene.
 */
final class R1P0AuditRemediationTest extends TestCase {
	use KitRendererTestTrait {
		setUp as private trait_set_up;
	}

	/**
	 * Reset global stores before each test.
	 */
	protected function setUp(): void {
		$this->trait_set_up();
		AdminStore::$caps['manage_options']         = true;
		AdminStore::$caps['manage_network_options'] = true;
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
	 * WPCY-P0-02: `bootstrap_payload()['siteContext']` exposes profile & default_public_assets_scope (`admin` for crossborder).
	 */
	public function test_site_context_exposes_crossborder_default_public_assets_scope(): void {
		$repo = new Repository();
		$repo->set( 'profile', 'crossborder' );
		$payload = ( new AdminModule( $repo ) )->bootstrap_payload();

		$this->assertSame( 'crossborder', $payload['siteContext']['profile'] );
		$this->assertSame( 'admin', $payload['siteContext']['default_public_assets_scope'] );

		$repo->set( 'profile', 'domestic' );
		$dom_payload = ( new AdminModule( $repo ) )->bootstrap_payload();
		$this->assertSame( 'domestic', $dom_payload['siteContext']['profile'] );
		$this->assertSame( 'both', $dom_payload['siteContext']['default_public_assets_scope'] );
	}

	/**
	 * WPCY-P0-03: OEM white-label neutralizes blank brand_name, ProbeSnapshot, RecoveryPage,
	 * ServiceCatalog, ServicesView, ProvidersView, and hides HelpView cloud benefit row.
	 */
	public function test_oem_whitelabel_eliminates_all_brand_leaks(): void {
		AdminStore::$hooks['wpcy_whitelabel_entitled'][] = static function (): bool {
			return true;
		};

		$wl_settings                                      = Defaults::settings();
		$wl_settings['admin']['whitelabel']['enabled']    = true;
		$wl_settings['admin']['whitelabel']['brand_name'] = '';

		// Blank custom brand_name under white-label returns neutral fallback `站点加速`.
		$this->assertSame( '站点加速', WhiteLabel::brand_name( $wl_settings ) );

		// ProbeSnapshot neutralizes browser node labels when white-label is active.
		$wl_items = ProbeSnapshot::diagnose_browser_items( true );
		$labels   = implode( ' ', array_column( $wl_items, 'label' ) );
		foreach ( array( 'Cravatar', 'adminCDN', 'Windfonts', '墨图', '无言' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $labels );
		}

		// ServiceCatalog neutralizes all third-party/WenPai ecosystem brand strings.
		$wl_catalog = ServiceCatalog::catalog( true );
		$serialized = (string) wp_json_encode( $wl_catalog, JSON_UNESCAPED_UNICODE );
		foreach ( array( 'Windfonts', 'MotuCloud', 'Bisheng', 'WordYeah', '墨图爱可', '墨图云集', '笔笙编辑器', '文风字体', 'WPTEA' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $serialized );
		}

		// ServicesView neutralizes directory titles under white-label even when hide_links is false.
		$svc_html = $this->render_page( 'wpcy-services', $wl_settings );
		$this->assertStringContainsString( '配套扩展目录', $svc_html );
		$this->assertStringNotContainsString( '文派生态目录', $svc_html );
		$this->assertStringNotContainsString( '浏览更多文派生态插件', $svc_html );

		// ProvidersView neutralizes store names and bridge tips when white-label is active.
		ob_start();
		ProvidersView::render_card( WhiteLabel::resolve( $wl_settings ), false );
		$prov_html = (string) ob_get_clean();
		$this->assertStringContainsString( 'data-wpcy-providers-card="1"', $prov_html );
		foreach ( array( '薇晓朵商城', '文派集市', '文派云桥', '文派叶子', '云桥已接管' ) as $leak ) {
			$this->assertStringNotContainsString( $leak, $prov_html );
		}

		// HelpView hides `云端体验权益` row when white-label is active.
		$help_html = $this->render_page( 'wpcy-help', $wl_settings );
		$this->assertStringNotContainsString( '云端体验权益', $help_html );
	}

	/**
	 * WPCY-P0-04: Recommendations align with ARCH-STRAT-2026-30 (zero Tier-3 frozen slugs in Overview 10-grid,
	 * Wizard starters, Services top-3, and scenario bundles).
	 */
	public function test_recommendations_align_with_arch_strat_2026_30(): void {
		$frozen = array( 'wpslug', 'wpcomments', 'wp-chinese-converter', 'wpicp' );

		$grid_items = OverviewWidgets::overview_suite_components( Defaults::settings() );
		$this->assertCount( 10, $grid_items );
		$grid_slugs = array_map(
			static function ( array $it ): string {
				return (string) ( $it['attrs']['data-wpcy-suite-slug'] ?? '' );
			},
			$grid_items
		);
		foreach ( $frozen as $slug ) {
			$this->assertNotContains( $slug, $grid_slugs );
		}
		foreach ( array( 'wpbridge', 'wpmind', 'wpsss', 'wpfonts', 'bisheng', 'wpbee', 'wpcaptcha', 'wp-multisite-dashboard', 'wpavatar', 'wpphoto' ) as $flagship ) {
			$this->assertContains( $flagship, $grid_slugs );
		}

		foreach ( array( 'domestic', 'crossborder', 'mixed' ) as $profile ) {
			$starters      = ConflictDetector::wizard_starter_items( $profile );
			$starter_slugs = array_column( $starters, 'slug' );
			foreach ( $frozen as $slug ) {
				$this->assertNotContains( $slug, $starter_slugs );
			}
			foreach ( $starter_slugs as $slug ) {
				$this->assertTrue( ConflictDetector::is_companion_installable( $slug ) );
			}
		}

		$bundles_html = $this->render_page( 'wpcy-services', Defaults::settings(), array( 'section' => 'bundles' ) );
		foreach ( array( 'wpslug', 'wpcomments', 'wp-chinese-converter' ) as $slug ) {
			$this->assertStringNotContainsString( $slug, $bundles_html );
		}
	}

	/**
	 * WPCY-P0-05, WPCY-P0-06 & WPCY-P0-07: Diagnose dedup/conditional Agent tools, HealthAudit copy,
	 * quota data-wpcy-quota-id, fake-green elimination, and destructive confirm gates / lock respect.
	 */
	public function test_diagnose_quotas_fake_greens_and_confirm_gates(): void {
		// Diagnose Audit section does NOT render duplicate Agent tools card; Tools section hides it when idle in standard mode.
		$audit_html = $this->render_page( 'wpcy-diagnose', Defaults::settings(), array( 'section' => 'audit' ) );
		$this->assertStringNotContainsString( 'data-wpcy-agent-tools-card="1"', $audit_html );

		$tools_idle_html = $this->render_page( 'wpcy-diagnose', Defaults::settings(), array( 'section' => 'tools' ) );
		$this->assertStringNotContainsString( 'data-wpcy-agent-tools-card="1"', $tools_idle_html );

		// When a snapshot exists, Tools section renders Agent tools card with confirm gate on snapshot rollback button.
		AgentGovernance::capture_snapshot( Defaults::settings(), 'test-snap' );
		$tools_snap_html = $this->render_page( 'wpcy-diagnose', Defaults::settings(), array( 'section' => 'tools' ) );
		$this->assertStringContainsString( 'data-wpcy-agent-tools-card="1"', $tools_snap_html );
		$this->assertStringContainsString( 'data-wpcy-rollback-snapshot=', $tools_snap_html );
		$this->assertStringContainsString( 'data-wenpai-confirm=', $tools_snap_html );

		// HealthAudit points to 「连通性测速」 tab rather than non-existent top button.
		$audit = HealthAudit::evaluate( Defaults::settings(), array() );
		$probe = array_values(
			array_filter(
				$audit['items'],
				static function ( array $it ): bool {
					return 'probes' === $it['id'];
				}
			)
		)[0];
		$this->assertStringContainsString( '连通性测速', $probe['detail'] );
		$this->assertStringNotContainsString( '点击上方「开始检测」', $probe['detail'] );

		// Locked Diagnose view disables recovery mode button.
		$agent_settings                     = Defaults::settings();
		$agent_settings['admin']['ui_mode'] = UiMode::MODE_AGENT;
		$locked_diag_html                   = $this->render_page( 'wpcy-diagnose', $agent_settings, array( 'section' => 'audit' ) );
		$this->assertMatchesRegularExpression( '/disabled[^>]*data-wpcy-action="recovery-on"|data-wpcy-action="recovery-on"[^>]*disabled/', $locked_diag_html );

		// Overview quota list emits `data-wpcy-quota-id` for deterministic JS matching.
		$quota_html = OverviewWidgets::overview_quota_list_html( '?page=wpcy-services', Defaults::settings(), false, array() );
		$this->assertStringContainsString( 'data-wpcy-quota-id="wpfonts"', $quota_html );
		$this->assertStringContainsString( 'data-wpcy-quota-id="admincdn"', $quota_html );

		// When Abilities count === 0 (WP < 7.0), Agent Hub & Features Agent card use mute `需 WP 7.0+` (no fake green).
		$agent_ov_html = $this->render_page( 'wpcy', $agent_settings );
		$this->assertStringContainsString( '需 WP 7.0+', $agent_ov_html );
		$this->assertStringNotContainsString( '已开放 0 项能力', $agent_ov_html );
		$this->assertStringNotContainsString( '0 项就绪', $agent_ov_html );

		$feat_html = $this->render_page( 'wpcy-features', Defaults::settings() );
		$this->assertStringContainsString( '需 WP 7.0+', $feat_html );
		$this->assertStringNotContainsString( '已注册 0 项能力', $feat_html );

		// ProvidersView disconnect button carries destructive `data-wenpai-confirm`.
		ob_start();
		ProvidersView::render_card( WhiteLabel::resolve( Defaults::settings() ), false );
		$prov_html = (string) ob_get_clean();
		$this->assertStringContainsString( 'data-wpcy-prov-disconnect=', $prov_html );
		$this->assertStringContainsString( 'data-wenpai-confirm-danger="1"', $prov_html );

		// Bound ServicesView header renders non-destructive `查看通行证` instead of `解除绑定`.
		OptionStore::$options['wpcy_site_identity'] = array(
			'site_uuid' => 'test-uuid',
			'binding'   => array( 'status' => 'bound' ),
		);
		$bound_svc_html                             = $this->render_page( 'wpcy-services', Defaults::settings() );
		$this->assertStringContainsString( '查看通行证', $bound_svc_html );
		$this->assertStringNotContainsString( '解除绑定', $bound_svc_html );
	}

	/**
	 * Screenshot copy fixes: accurate WPMaps copy, clean ServiceCatalog labels, Overview ad slot copy/URL, no duplicate 按日汇总.
	 */
	public function test_live_screenshot_copy_and_url_fixes(): void {
		$catalog = ServiceCatalog::catalog( false );
		$this->assertSame( '墨图 3D 街区名片与多门店地图', $catalog['wpmaps']['short_desc'] );
		foreach ( $catalog as $spec ) {
			$this->assertDoesNotMatchRegularExpression( '/·\s*WP[A-Za-z0-9]+/', $spec['short_desc'] );
			$this->assertDoesNotMatchRegularExpression( '/[（(]WP[A-Za-z0-9]+[）)]/', $spec['plugin_name'] );
		}

		$ad = OverviewWidgets::overview_ad_slot_args( WhiteLabel::resolve( Defaults::settings() ), '?page=wpcy-services' );
		$this->assertIsArray( $ad );
		$this->assertSame( '客户交付站点？启用全套白标', $ad['slides'][0]['title'] );
		$this->assertSame( '生态精选', $ad['slides'][1]['foot_meta'] );
		$this->assertStringContainsString( 'wpcy-licenses', $ad['slides'][2]['cta_url'] );

		$ov_html = $this->render_page( 'wpcy', Defaults::settings() );
		$this->assertSame( 1, substr_count( $ov_html, '按日汇总' ) );
	}
}
