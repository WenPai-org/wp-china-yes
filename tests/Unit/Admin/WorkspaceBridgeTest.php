<?php
/**
 * WorkspaceBridge and WorkspaceSection unit tests (Plan A three-company hub + Studio WhiteLabel).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\Views\WorkspaceSection;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\ChinaYes\Services\Workspace\WorkspaceBridge;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once dirname( __DIR__, 3 ) . '/lib/wenpai-admin-ui/php/load.php';

/**
 * Verifies workspace provider resolution, Studio WhiteLabel override, URL sanitization, and View rendering.
 */
class WorkspaceBridgeTest extends TestCase {

	/**
	 * Reset admin & option stubs before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		AdminStore::reset();
		OptionStore::reset();
	}

	/**
	 * Direct (non-white-label) sites expose Weixiaoduo Workspace plus Modiqi SEO and Xunlu GEO.
	 */
	public function test_default_provider_renders_three_company_cloud_services(): void {
		$settings = Defaults::settings();
		$provider = WorkspaceBridge::provider( $settings );

		$this->assertSame( 'weixiaoduo', $provider['slug'] );
		$this->assertFalse( $provider['is_whitelabel'] );
		$this->assertFalse( $provider['hidden'] );
		$this->assertStringStartsWith( 'https://account.weixiaoduo.com/sites?source=wpcy', $provider['workspace_url'] );
		if ( function_exists( 'home_url' ) ) {
			$this->assertStringContainsString( 'site_url=', $provider['workspace_url'] );
		}

		ob_start();
		WorkspaceSection::render_services_card( $settings );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '站点工作空间与增长服务', $html );
		$this->assertStringContainsString( '薇晓朵数字工作空间', $html );
		$this->assertStringContainsString( 'https://account.weixiaoduo.com/sites?source=wpcy', $html );
		$this->assertStringContainsString( 'utm_source=wpcy_plugin&amp;utm_medium=services&amp;utm_content=workspace', $html );
		$this->assertStringContainsString( 'https://modiqi.com?utm_source=wpcy_plugin&amp;utm_medium=services&amp;utm_content=modiqi_seo', $html );
		$this->assertStringContainsString( 'https://xunlu.cn/geo?utm_source=wpcy_plugin&amp;utm_medium=services&amp;utm_content=xunlu_geo', $html );
		$this->assertStringContainsString( '寻鹿提供', $html );
		$this->assertStringContainsString( '了解服务', $html );
		$this->assertStringNotContainsString( '了解寻鹿 GEO', $html );

		ob_start();
		WorkspaceSection::render_diagnose_row( $settings );
		$diag_html = (string) ob_get_clean();
		$this->assertStringContainsString( 'utm_source=wpcy_plugin&amp;utm_medium=diagnostics&amp;utm_content=workspace', $diag_html );
	}

	/**
	 * Entitled WhiteLabel with hide_links (no Studio URLs) hides the workspace card completely.
	 */
	public function test_whitelabel_hide_links_without_studio_hides_card(): void {
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'whitelabel',
					'status'  => 'active',
				),
			),
			3600
		);

		$settings                                      = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']    = true;
		$settings['admin']['whitelabel']['brand_name'] = '星云建站';
		$settings['admin']['whitelabel']['hide_links'] = true;

		$provider = WorkspaceBridge::provider( $settings );
		$this->assertTrue( $provider['hidden'] );

		ob_start();
		WorkspaceSection::render_services_card( $settings );
		$services_html = (string) ob_get_clean();
		$this->assertSame( '', $services_html );

		ob_start();
		WorkspaceSection::render_diagnose_row( $settings );
		$diagnose_html = (string) ob_get_clean();
		$this->assertSame( '', $diagnose_html );
	}

	/**
	 * Entitled WhiteLabel Studio Mode replaces workspace with agency brand and rejects unsafe URL schemes.
	 */
	public function test_whitelabel_studio_mode_replaces_workspace_and_blocks_xss_urls(): void {
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'granted',
				),
			),
			3600
		);

		$settings                                       = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']     = true;
		$settings['admin']['whitelabel']['brand_name']  = '星云数字';
		$settings['admin']['whitelabel']['studio_mode'] = true;
		$settings['admin']['whitelabel']['workspace_name']  = '星云托管工作空间';
		$settings['admin']['whitelabel']['workspace_url']   = 'https://ops.nebula.example.com';
		$settings['admin']['whitelabel']['status_page_url'] = 'https://status.nebula.example.com';
		$settings['admin']['whitelabel']['ticket_url']      = 'javascript:alert(1)';

		$provider = WorkspaceBridge::provider( $settings );
		$this->assertSame( 'whitelabel', $provider['slug'] );
		$this->assertTrue( $provider['is_whitelabel'] );
		$this->assertFalse( $provider['hidden'] );
		$this->assertSame( '星云托管工作空间', $provider['name'] );
		$this->assertSame( 'https://ops.nebula.example.com', $provider['workspace_url'] );
		$this->assertSame( 'https://status.nebula.example.com', $provider['status_page_url'] );
		$this->assertSame( '', $provider['ticket_url'] );

		ob_start();
		WorkspaceSection::render_services_card( $settings );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '星云托管工作空间', $html );
		$this->assertStringContainsString( 'https://ops.nebula.example.com', $html );
		$this->assertStringNotContainsString( 'utm_source=wpcy_plugin', $html );
		$this->assertStringContainsString( 'https://status.nebula.example.com', $html );
		$this->assertStringNotContainsString( 'account.weixiaoduo.com', $html );
		$this->assertStringNotContainsString( 'modiqi.com', $html );
		$this->assertStringNotContainsString( 'xunlu.cn', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
	}

	/**
	 * Live status contributed via `wenpai_workspace_status` renders on both Services and Diagnose views.
	 */
	public function test_workspace_status_filter_renders_connected_state(): void {
		add_filter(
			'wenpai_workspace_status',
			static function () {
				return array(
					'connected'     => true,
					'source'        => 'wpbee',
					'state'         => 'healthy',
					'state_label'   => '已接入托管',
					'summary'       => '已连接 · 模式：只管内容',
					'workspace_url' => 'https://account.weixiaoduo.com/sites',
					'manage_url'    => 'http://localhost:8910/wp-admin/admin.php?page=wpbee',
				);
			},
			10
		);

		$settings = Defaults::settings();
		$status   = WorkspaceBridge::status();
		$this->assertIsArray( $status );
		$this->assertTrue( $status['connected'] );
		$this->assertSame( 'wpbee', $status['source'] );

		ob_start();
		WorkspaceSection::render_services_card( $settings );
		$services_html = (string) ob_get_clean();
		$this->assertStringContainsString( '已接入托管', $services_html );
		$this->assertStringContainsString( '管理连接', $services_html );

		ob_start();
		WorkspaceSection::render_diagnose_row( $settings );
		$diagnose_html = (string) ob_get_clean();
		$this->assertStringContainsString( '已接入托管', $diagnose_html );
		$this->assertStringContainsString( '进入工作空间', $diagnose_html );
	}

	/**
	 * Degraded WPBee status renders 需重连 + 重新连接 on both Services and Diagnose views.
	 */
	public function test_workspace_degraded_state_renders_reconnect_in_services_and_diagnose(): void {
		add_filter(
			'wenpai_workspace_status',
			static function () {
				return array(
					'connected'     => false,
					'source'        => 'wpbee',
					'state'         => 'degraded',
					'state_label'   => '需重连',
					'summary'       => '凭证已过期，请重新授权连接。',
					'workspace_url' => 'https://account.weixiaoduo.com/sites',
					'manage_url'    => 'http://localhost:8910/wp-admin/admin.php?page=wpbee',
				);
			},
			10
		);

		$settings = Defaults::settings();

		ob_start();
		WorkspaceSection::render_services_card( $settings );
		$services_html = (string) ob_get_clean();
		$this->assertStringContainsString( '需重连', $services_html );
		$this->assertStringContainsString( '重新连接', $services_html );
		$this->assertStringNotContainsString( '免费 2 站', $services_html );

		ob_start();
		WorkspaceSection::render_diagnose_row( $settings );
		$diagnose_html = (string) ob_get_clean();
		$this->assertStringContainsString( '需重连', $diagnose_html );
		$this->assertStringContainsString( '重新连接', $diagnose_html );
		$this->assertStringNotContainsString( '站外可选', $diagnose_html );
	}

	/**
	 * WhiteLabel Studio Mode with blank workspace_url never falls back to WPBee's Weixiaoduo URL.
	 */
	public function test_whitelabel_studio_mode_blank_workspace_url_never_falls_back_to_weixiaoduo(): void {
		set_transient(
			EntitlementsModule::TRANSIENT_FRESH,
			array(
				array(
					'service' => 'oem',
					'status'  => 'granted',
				),
			),
			3600
		);
		add_filter(
			'wenpai_workspace_status',
			static function () {
				return array(
					'connected'     => true,
					'source'        => 'wpbee',
					'state'         => 'healthy',
					'state_label'   => '已接入托管',
					'summary'       => '已连接',
					'workspace_url' => 'https://account.weixiaoduo.com/sites',
					'manage_url'    => '',
				);
			},
			10
		);

		$settings                                       = Defaults::settings();
		$settings['admin']['whitelabel']['enabled']     = true;
		$settings['admin']['whitelabel']['brand_name']  = '星云数字';
		$settings['admin']['whitelabel']['studio_mode'] = true;
		$settings['admin']['whitelabel']['workspace_url']   = '';
		$settings['admin']['whitelabel']['status_page_url'] = 'https://status.nebula.example.com';

		ob_start();
		WorkspaceSection::render_services_card( $settings );
		$services_html = (string) ob_get_clean();
		$this->assertStringContainsString( 'https://status.nebula.example.com', $services_html );
		$this->assertStringNotContainsString( 'account.weixiaoduo.com', $services_html );

		ob_start();
		WorkspaceSection::render_diagnose_row( $settings );
		$diagnose_html = (string) ob_get_clean();
		$this->assertStringNotContainsString( 'account.weixiaoduo.com', $diagnose_html );
	}

	/**
	 * When wpbee is already rendered in the Services ecosystem grid, WorkspaceSection omits the duplicate manage CTA.
	 */
	public function test_workspace_services_card_deduplicates_rendered_connector_cta(): void {
		add_filter(
			'wenpai_workspace_status',
			static function () {
				return array(
					'connected'     => false,
					'source'        => 'wpbee',
					'state'         => 'pending',
					'state_label'   => '待接入',
					'summary'       => '待粘贴连接码完成站点接入',
					'workspace_url' => 'https://account.weixiaoduo.com/sites',
					'manage_url'    => 'http://localhost:8910/wp-admin/admin.php?page=wpbee',
				);
			},
			10
		);

		$settings = Defaults::settings();

		ob_start();
		WorkspaceSection::render_services_card( $settings, array( 'wpbee' ) );
		$dedup_html = (string) ob_get_clean();
		$this->assertStringNotContainsString( '去连接', $dedup_html );
		$this->assertStringContainsString( '进入工作空间', $dedup_html );
	}
}
