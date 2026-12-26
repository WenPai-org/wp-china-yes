<?php
/**
 * Tests for Admin\ServiceCatalog public directory filtering of internal-first plugins.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\Views\ServiceCatalog;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies ServiceCatalog excludes `wenpai-*` and non-public internal-first entries.
 */
class ServiceCatalogTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * Public Services catalog excludes `wenpai-ambient` and any `wenpai-*` internal plugins.
	 *
	 * @return void
	 */
	public function test_catalog_excludes_wenpai_ambient_and_wenpai_prefix_plugins(): void {
		$catalog = ServiceCatalog::catalog();

		$this->assertArrayNotHasKey( 'wenpai-ambient', $catalog );
		$plugin_slugs = array();
		foreach ( $catalog as $id => $entry ) {
			$slug           = (string) ( $entry['plugin_slug'] ?? '' );
			$plugin_slugs[] = $slug;
			$this->assertStringStartsNotWith(
				'wenpai-',
				(string) $id,
				'Public service catalog key must not use internal wenpai-* prefix.'
			);
			$this->assertStringStartsNotWith(
				'wenpai-',
				$slug,
				'Public service catalog plugin_slug must not use internal wenpai-* prefix.'
			);
		}

		$this->assertContains( 'wpmind', $plugin_slugs );
		$this->assertArrayHasKey( 'bisheng', $catalog );
		$this->assertArrayHasKey( 'wpmaps', $catalog );

		$services_html = $this->render_page( 'wpcy-services' );
		$this->assertStringNotContainsString( 'wenpai-ambient', $services_html );
		$this->assertStringNotContainsString( '文派氛围', $services_html );
	}

	/**
	 * SSOT and remote catalog merges skip `wenpai-*`, `public_catalog => false`, and `distribution => internal_first`.
	 *
	 * @return void
	 */
	public function test_catalog_skips_internal_first_entries_from_ssot_and_remote(): void {
		add_filter(
			'wenpai_affiliated_plugins_catalog',
			static function ( array $items ): array {
				$items['wenpai-wallpapers'] = array(
					'slug'         => 'wenpai-wallpapers',
					'label'        => '文派壁纸（WenPai Wallpapers）',
					'icon'         => 'image',
					'default_desc' => '平台方自用壁纸组件',
				);
				$items['wptest-public']     = array(
					'slug'         => 'wptest-public',
					'label'        => '文派公开测试组件',
					'icon'         => 'sparkle',
					'default_desc' => '正常公开目录条目',
				);
				return $items;
			}
		);

		set_transient(
			'wpcy_catalog',
			array(
				'services' => array(
					array(
						'id'          => 'wenpai-marketplace',
						'title'       => '文派集市',
						'plugin_slug' => 'wenpai-marketplace',
					),
					array(
						'id'             => 'remote-hidden',
						'title'          => '远端隐藏服务',
						'plugin_slug'    => 'remote-hidden',
						'public_catalog' => false,
					),
					array(
						'id'           => 'remote-internal',
						'title'        => '远端内部服务',
						'plugin_slug'  => 'remote-internal',
						'distribution' => 'internal_first',
					),
					array(
						'id'          => 'wpbackup',
						'title'       => '云盾备份',
						'plugin_slug' => 'wpbackup',
					),
				),
			),
			3600
		);

		$catalog = ServiceCatalog::catalog();

		$this->assertArrayNotHasKey( 'wenpai-ambient', $catalog );
		$this->assertArrayNotHasKey( 'wenpai-wallpapers', $catalog );
		$this->assertArrayNotHasKey( 'wenpai-marketplace', $catalog );
		$this->assertArrayNotHasKey( 'remote-hidden', $catalog );
		$this->assertArrayNotHasKey( 'remote-internal', $catalog );
		$this->assertArrayHasKey( 'wptest-public', $catalog );
		$this->assertArrayHasKey( 'wpbackup', $catalog );
	}

	/**
	 * Default domestic scene features installable Tier-1/R1 flagship recommendations before folding the rest.
	 *
	 * @return void
	 */
	public function test_domestic_scene_recommends_tier1_installable_flagships(): void {
		$services_html = $this->render_page( 'wpcy-services', array( 'profile' => 'domestic' ) );
		$fold_pos      = strpos( $services_html, 'wenpai-folds' );
		$this->assertNotFalse( $fold_pos );
		$featured_html = substr( $services_html, 0, (int) $fold_pos );

		$this->assertStringContainsString( 'service=ai', $featured_html );
		$this->assertStringContainsString( 'service=storage', $featured_html );
		$this->assertStringContainsString( 'service=bisheng', $featured_html );
		$this->assertStringNotContainsString( 'service=slug', $featured_html );
		$this->assertStringNotContainsString( 'service=noise', $featured_html );
		$this->assertStringNotContainsString( 'service=converter', $featured_html );
		$this->assertStringNotContainsString( 'service=compliance', $featured_html );
	}
}
