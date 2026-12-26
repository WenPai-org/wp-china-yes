<?php
/**
 * Tests for Admin\KitRenderer companion synergy, quick tools, licenses, and entitlement refresh.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies ConflictDetector synergy, quick tools, licenses tab, and whitelabel cold-cache refresh.
 */
class KitRendererCompanionsAndEntitlementsTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * ConflictDetector surfaces overlapping plugins in Overview, Diagnose, and Wizard while pairing companions.
	 */
	public function test_conflict_detector_and_companion_synergy_across_screens(): void {
		update_option(
			'active_plugins',
			array(
				'useso-take-over-google/useso-take-over-google.php',
				'wpslug/wpslug.php',
				'wp-pinyin-slug/wp-pinyin-slug.php',
				'wpavatar/wpavatar.php',
			)
		);

		$overview = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( 'data-wpcy-sug-row="sug.conflict.useso-take-over-google"', $overview );
		$this->assertStringContainsString( 'data-wpcy-sug-row="sug.conflict.wp-pinyin-slug"', $overview );
		$this->assertStringContainsString( '初认头像加速源已接管', $overview );

		$diagnose = $this->render_page( 'wpcy-diagnose', array(), array( 'section' => 'env' ) );
		$this->assertStringContainsString( '360 前端公共库替换（Useso）', $diagnose );
		$this->assertStringContainsString( '失效节点冲突', $diagnose );
		$this->assertStringContainsString( 'WP Pinyin Slug', $diagnose );
		$this->assertStringContainsString( '文派头像', $diagnose );
		$this->assertStringContainsString( '协同接管', $diagnose );

		$wizard = $this->render_page( 'wpcy', array(), array( 'view' => 'wizard' ) );
		$this->assertStringContainsString( 'data-wpcy-screen="wizard"', $wizard );
		$this->assertStringContainsString( '360 前端公共库替换（Useso）', $wizard );
		$this->assertStringContainsString( '装机组件推荐', $wizard );
	}

	/**
	 * Companion menu resolver maps alias slugs (`wpavatar` -> `wpavatar-settings`), honors live
	 * `$_parent_pages`, and guarantees every Wizard Step 3 starter item is online-installable.
	 */
	public function test_companion_menu_resolution_and_starter_installability(): void {
		$this->assertStringContainsString(
			'options-general.php?page=wpavatar-settings',
			ConflictDetector::resolve_companion_admin_url( 'wpavatar' )
		);
		$this->assertStringContainsString(
			'options-general.php?page=wpcomments-settings',
			ConflictDetector::resolve_companion_admin_url( 'wpcomments' )
		);

		$prev_parents = $GLOBALS['_parent_pages'] ?? null;
		try {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- testing live WP menu table lookup.
			$GLOBALS['_parent_pages'] = array(
				'wpavatar-settings' => 'options-general.php',
				'wpsss'             => '',
			);
			$this->assertStringContainsString(
				'options-general.php?page=wpavatar-settings',
				ConflictDetector::resolve_live_url_for_page_slug( 'wpavatar' )
			);
			$this->assertStringContainsString(
				'?page=wpsss',
				ConflictDetector::resolve_live_url_for_page_slug( 'wpsss' )
			);
		} finally {
			if ( null === $prev_parents ) {
				unset( $GLOBALS['_parent_pages'] );
			} else {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring test state.
				$GLOBALS['_parent_pages'] = $prev_parents;
			}
		}

		foreach ( ConflictDetector::wizard_starter_items( 'domestic' ) as $starter ) {
			$this->assertTrue(
				ConflictDetector::is_companion_installable( $starter['slug'] ),
				'Wizard starter slug must have a public installable package: ' . $starter['slug']
			);
		}
	}

	/**
	 * Overview Quick Apps grid lists real WenPai Shuju & diagnostic shortcuts,
	 * while Diagnose -> `section=tools` hosts site maintenance actions and live maintenance state.
	 */
	public function test_overview_renders_built_in_quick_tools_and_maintenance_badge(): void {
		\WenPai\ChinaYes\Admin\MaintenanceModule::set_enabled( false );
		$html = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( '快捷应用', $html );
		$this->assertStringContainsString( '安全自检', $html );
		$this->assertStringContainsString( '国内化体检', $html );
		$this->assertStringContainsString( '常用工具', $html );
		$this->assertStringContainsString( '外链体检', $html );
		$this->assertStringContainsString( '数聚 API', $html );
		$this->assertStringContainsString( '全部应用', $html );
		$this->assertSame( 0, substr_count( $html, 'data-wpcy-quick="reserved-slot"' ) );

		$tools_html = $this->render_page( 'wpcy-diagnose', array(), array( 'section' => 'tools' ) );
		$this->assertStringContainsString( 'data-wpcy-tool="clear-transients"', $tools_html );
		$this->assertStringContainsString( '清理过期瞬态缓存', $tools_html );
		$this->assertStringContainsString( 'data-wpcy-tool="toggle-maintenance"', $tools_html );
		$this->assertStringContainsString( 'data-wpcy-maint-state="0"', $tools_html );
		$this->assertStringContainsString( 'data-wpcy-tool="site-snapshot"', $tools_html );
		$this->assertStringContainsString( '脱敏环境快照', $tools_html );

		\WenPai\ChinaYes\Admin\MaintenanceModule::set_enabled( true );
		$active_html = $this->render_page( 'wpcy-diagnose', array(), array( 'section' => 'tools' ) );
		$this->assertStringContainsString( '维护中', $active_html );
		$this->assertStringContainsString( '关闭维护', $active_html );
		$this->assertStringContainsString( 'data-wpcy-maint-state="1"', $active_html );
		\WenPai\ChinaYes\Admin\MaintenanceModule::set_enabled( false );
	}

	/**
	 * Overview applies `wpcy_quota_items` so companion plugins (e.g. WPMind) can render live balances,
	 * and Onboarding Wizard Step 2 includes WPMind in the starter list.
	 */
	public function test_overview_applies_wpcy_quota_items_filter_and_wizard_includes_wpmind(): void {
		$captured_context = null;
		$saw_wpmind_id    = false;

		add_filter(
			'wpcy_quota_items',
			static function ( $items, $context ) use ( &$captured_context, &$saw_wpmind_id ) {
				$captured_context = $context;
				if ( ! is_array( $items ) ) {
					$items = array();
				}
				foreach ( $items as $index => $row ) {
					if ( is_array( $row ) && 'wpmind' === ( $row['id'] ?? '' ) ) {
						$saw_wpmind_id   = true;
						$items[ $index ] = array(
							'id'           => 'wpmind',
							'name'         => '心思 AI 接口服务',
							'usage'        => '剩余 4,500 心思点数',
							'percent'      => 10,
							'note'         => '本月已用 500 / 5,000 心思点数',
							'action_label' => '管理算力',
							'action_url'   => 'admin.php?page=wpmind&tab=cloud',
						);
					}
				}
				$items[] = array(
					'id'      => 'custom_quota',
					'name'    => '扩展额度示例',
					'usage'   => '不限量',
					'percent' => null,
				);
				$items[] = 'invalid-row';
				$items[] = array( 'name' => '' );
				return $items;
			},
			10,
			2
		);

		$overview = $this->render_page( 'wpcy' );
		$this->assertTrue( $saw_wpmind_id );
		$this->assertIsArray( $captured_context );
		$this->assertArrayHasKey( 'services_url', $captured_context );
		$this->assertArrayHasKey( 'settings', $captured_context );
		$this->assertArrayHasKey( 'bound', $captured_context );
		$this->assertStringContainsString( '剩余 4,500 心思点数', $overview );
		$this->assertStringContainsString( '本月已用 500 / 5,000 心思点数', $overview );
		$this->assertStringContainsString( '管理算力', $overview );
		$this->assertStringContainsString( '扩展额度示例', $overview );
		$this->assertStringNotContainsString( '支持自有密钥或站点绑定额度', $overview );

		// Filter still runs even when remote wpcy_catalog transient supplies quotas.
		set_transient(
			'wpcy_catalog',
			array(
				'quotas' => array(
					array(
						'id'    => 'wpmind',
						'name'  => '心思 AI 接口服务',
						'usage' => '云端占位文案',
					),
				),
			),
			3600
		);
		$overview_with_catalog = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( '剩余 4,500 心思点数', $overview_with_catalog );
		$this->assertStringNotContainsString( '云端占位文案', $overview_with_catalog );

		$wizard = $this->render_page( 'wpcy-onboarding' );
		$this->assertStringContainsString( 'data-wpcy-starter-slug="wpmind"', $wizard );
		$this->assertStringContainsString( '文派心思', $wizard );
	}

	/**
	 * Commercial licenses & update providers live in their own top-level tab (`wpcy-licenses`)
	 * without duplicating `ProvidersView` inside `wpcy-services`.
	 */
	public function test_licenses_tab_renders_passport_and_providers_without_duplicating_on_services(): void {
		$licenses = $this->render_page( 'wpcy-licenses' );
		$this->assertStringContainsString( 'data-wpcy-screen="licenses"', $licenses );
		$this->assertStringContainsString( '站点通行证与服务权益', $licenses );
		$this->assertStringContainsString( 'data-wpcy-licenses-passport="1"', $licenses );
		$this->assertStringContainsString( '商业扩展授权与更新源', $licenses );
		$this->assertStringContainsString( 'data-wpcy-providers-card="1"', $licenses );
		$this->assertStringContainsString( '薇晓朵商城', $licenses );
		$this->assertStringContainsString( '文派集市', $licenses );
		$this->assertStringContainsString( 'page=wpcy-licenses', $licenses );
		$this->assertStringNotContainsString( 'style="', $licenses );

		$services = $this->render_page( 'wpcy-services' );
		$this->assertStringNotContainsString( 'data-wpcy-providers-card="1"', $services );
		$this->assertStringContainsString( 'page=wpcy-licenses', $services );
		$this->assertStringContainsString( '场景装机包', $services );

		$bundles = $this->render_page( 'wpcy-services', array(), array( 'section' => 'bundles' ) );
		$this->assertStringContainsString( 'data-wpcy-bundles="1"', $bundles );
		$this->assertStringContainsString( '场景推荐装机包', $bundles );
		$this->assertStringContainsString( '国内企业与官网组合', $bundles );
		$this->assertStringContainsString( '内容与社区组合', $bundles );
		$this->assertStringContainsString( '外贸与跨境组合', $bundles );

		$diagnose = $this->render_page( 'wpcy-diagnose' );
		$this->assertStringContainsString( 'data-wpcy-audit-card="1"', $diagnose );
		$this->assertStringContainsString( '国内化体检与自动修复', $diagnose );
		$this->assertStringContainsString( 'data-wpcy-audit-fix="1"', $diagnose );
		$this->assertStringNotContainsString( 'style="', $diagnose );
	}

	/**
	 * Cold cache on a bound site's WhiteLabel screen triggers one guarded refresh and unlocks immediately,
	 * while `WhiteLabel::is_entitled()` itself stays strictly non-blocking.
	 */
	public function test_whitelabel_cold_cache_guarded_refresh_unlocks_bound_site(): void {
		$repo                 = new Repository();
		$identity             = $repo->get_identity();
		$binding              = is_array( $identity['binding'] ) ? $identity['binding'] : array();
		$binding['status']    = 'bound';
		$binding['site_hash'] = 'site_hash_wl_cold_01';
		$identity['binding']  = $binding;
		$repo->set_identity( $identity );
		$repo->set_credential( 'cred_wl_cold_test' );

		add_filter(
			'wpcy_services_api',
			static function () {
				return 'https://mock.wpcy.test/v1';
			}
		);

		// Direct `WhiteLabel::is_entitled()` never performs outbound HTTP on a cold cache.
		$this->assertFalse( WhiteLabel::is_entitled() );
		$this->assertCount( 0, AdminStore::$http );

		AdminStore::$http_responses[] = array(
			'code' => 200,
			'body' => wp_json_encode(
				array(
					'entitlements' => array(
						array(
							'id'      => 'wpcy-oem-cold-1',
							'service' => 'oem',
							'tier'    => 'agency',
							'status'  => 'active',
							'quota'   => array(),
						),
					),
				)
			),
		);

		// GET render stays strictly non-blocking (0 synchronous outbound HTTP calls).
		$this->render_page( 'wpcy-features', array(), array( 'module' => 'whitelabel' ) );
		$this->assertCount( 0, AdminStore::$http );

		// Async cron / explicit refresh populates fresh cache and unlocks bound site.
		WhiteLabel::maybe_refresh_license_cache();
		$this->assertCount( 1, AdminStore::$http );
		$this->assertStringContainsString( '/v1/sites/site_hash_wl_cold_01/entitlements', AdminStore::$http[0]['url'] );

		$unlocked = $this->render_page( 'wpcy-features', array(), array( 'module' => 'whitelabel' ) );
		$this->assertStringContainsString( '保存白标设置', $unlocked );
		$this->assertStringNotContainsString( '商业白标授权', $unlocked );
		$this->assertDoesNotMatchRegularExpression( '/遥测|匿名数据|opt-in|entitlement|套餐|\bPro\b/u', $unlocked );

		// Warm fresh cache skips additional outbound HTTP calls.
		WhiteLabel::maybe_refresh_license_cache();
		$this->assertCount( 1, AdminStore::$http );
	}

	/**
	 * Failed cold-cache refresh on WhiteLabel view records short negative backoff and does not hammer upstream.
	 */
	public function test_whitelabel_cold_cache_failure_sets_backoff_and_avoids_hammering(): void {
		$repo                 = new Repository();
		$identity             = $repo->get_identity();
		$binding              = is_array( $identity['binding'] ) ? $identity['binding'] : array();
		$binding['status']    = 'bound';
		$binding['site_hash'] = 'site_hash_wl_fail_01';
		$identity['binding']  = $binding;
		$repo->set_identity( $identity );
		$repo->set_credential( 'cred_wl_fail_test' );

		add_filter(
			'wpcy_services_api',
			static function () {
				return 'https://mock.wpcy.test/v1';
			}
		);

		// GET render stays non-blocking even on cold cache.
		$first = $this->render_page( 'wpcy-features', array(), array( 'module' => 'whitelabel' ) );
		$this->assertCount( 0, AdminStore::$http );
		$this->assertStringContainsString( '商业白标授权', $first );

		// Empty response queue makes background wp_remote_get return WP_Error and set backoff.
		WhiteLabel::maybe_refresh_license_cache();
		$this->assertCount( 1, AdminStore::$http );
		$this->assertNotEmpty( get_transient( EntitlementsModule::TRANSIENT_BACKOFF ) );

		// Repeated refresh during backoff skips outbound HTTP completely.
		WhiteLabel::maybe_refresh_license_cache();
		$this->assertCount( 1, AdminStore::$http );
		$second = $this->render_page( 'wpcy-features', array(), array( 'module' => 'whitelabel' ) );
		$this->assertStringContainsString( '商业白标授权', $second );
	}
}
