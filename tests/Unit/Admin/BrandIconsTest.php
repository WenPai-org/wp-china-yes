<?php
/**
 * Tests for Admin\Views\BrandIcons local SVG registry and admin view integration.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Admin\Views\BrandIcons;
use WenPai\ChinaYes\Admin\Views\KitUi;
use WenPai\ChinaYes\Admin\Views\ServiceCatalog;

require_once __DIR__ . '/wp-admin-stubs.php';
require_once __DIR__ . '/KitRendererTestTrait.php';

/**
 * Verifies local brand SVG loading, WP sidebar data URI, and view integration.
 */
class BrandIconsTest extends TestCase {
	use KitRendererTestTrait;

	/**
	 * Every canonical brand ships local mark and rounded SVGs without external URLs or inline styles.
	 *
	 * @return void
	 */
	public function test_all_registered_brands_have_clean_local_svgs(): void {
		BrandIcons::clear_cache();

		foreach ( BrandIcons::brands() as $brand ) {
			foreach ( array( 'mark', 'rounded' ) as $variant ) {
				$this->assertTrue( BrandIcons::has( $brand, $variant ), "Missing local SVG for {$brand}-{$variant}" );
				$svg = BrandIcons::svg( $brand, $variant, 'wpcy-brand-svg' );
				$this->assertStringStartsWith( '<svg ', $svg );
				$this->assertStringContainsString( 'class="wpcy-brand-svg"', $svg );
				$this->assertStringContainsString( 'aria-hidden="true"', $svg );
				$this->assertStringNotContainsString( 'style="', $svg );
				$this->assertStringNotContainsString( 'http://', str_replace( 'http://www.w3.org/2000/svg', '', $svg ) );
				$this->assertStringNotContainsString( 'https://', $svg );
			}
		}

		$this->assertSame( '', BrandIcons::svg( '../etc/passwd' ) );
		$this->assertSame( '', BrandIcons::svg( 'wpcy', 'nonexistent' ) );
	}

	/**
	 * Service ids and companion slugs resolve to the expected canonical brand keys.
	 *
	 * @return void
	 */
	public function test_alias_resolution_and_unmapped_slugs(): void {
		$this->assertSame( 'wpcy', BrandIcons::resolve( 'wp-china-yes' ) );
		$this->assertSame( 'cravatar', BrandIcons::resolve( 'wpavatar' ) );
		$this->assertSame( 'admincdn', BrandIcons::resolve( 'wpstatic' ) );
		$this->assertSame( 'windfonts', BrandIcons::resolve( 'wpfonts' ) );
		$this->assertSame( 'wpmind', BrandIcons::resolve( 'ai' ) );
		$this->assertSame( 'bisheng', BrandIcons::resolve( 'bisheng' ) );
		$this->assertSame( 'wpbridge', BrandIcons::resolve( 'wporg' ) );
		$this->assertSame( 'wpbridge', BrandIcons::resolve( 'wpbridge' ) );
		$this->assertSame( 'motucloud', BrandIcons::resolve( 'wpphoto' ) );
		$this->assertSame( 'wenpai', BrandIcons::resolve( 'wenpai' ) );
		$this->assertSame( 'wptea', BrandIcons::resolve( 'wptea' ) );
		$this->assertSame( 'feibisi', BrandIcons::resolve( 'feibisi' ) );
		$this->assertSame( 'cyberforums', BrandIcons::resolve( 'cyberforums-connect' ) );
		$this->assertSame( 'feimail', BrandIcons::resolve( 'feimail-smtp' ) );
		$this->assertSame( 'wpmultisite', BrandIcons::resolve( 'wpmultisite' ) );
		$this->assertSame( 'yudi', BrandIcons::resolve( 'yudi' ) );
		$this->assertSame( 'wpbee', BrandIcons::resolve( 'wpbee' ) );
		$this->assertSame( 'modiqi', BrandIcons::resolve( 'modiqi-seo' ) );
		$this->assertSame( '', BrandIcons::resolve( 'wpcaptcha' ) );
		$this->assertSame( '', BrandIcons::resolve( 'wpslug' ) );
	}

	/**
	 * WordPress sidebar menu icon uses bundled `wpcy-outline` with explicit monochrome white paint.
	 *
	 * @return void
	 */
	public function test_menu_icon_data_uri_uses_white_outline_svg(): void {
		$uri = BrandIcons::menu_icon_data_uri( 'wpcy' );
		$this->assertStringStartsWith( 'data:image/svg+xml;base64,', $uri );

		$decoded = base64_decode( substr( $uri, strlen( 'data:image/svg+xml;base64,' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- verifying test data URI output.
		$this->assertIsString( $decoded );
		$this->assertStringStartsWith( '<svg ', $decoded );
		$this->assertStringContainsString( 'fill="white"', $decoded );
		$this->assertStringContainsString( 'fill-rule="evenodd"', $decoded );
		$this->assertStringNotContainsString( 'fill="none"', $decoded );
		$this->assertStringNotContainsString( 'currentColor', $decoded );
		$this->assertSame( 5, substr_count( $decoded, '<path' ), 'Sidebar menu SVG should omit the small top-right leaf inner vein.' );

		$outline = BrandIcons::svg( 'wpcy', 'outline' );
		$this->assertSame( 5, substr_count( $outline, '<path' ), 'Outline SVG should omit the small top-right leaf inner vein.' );
	}

	/**
	 * Topbar leaf mark, Overview grid, Services hub, and Service Detail render bundled brand SVGs cleanly.
	 *
	 * @return void
	 */
	public function test_admin_views_render_bundled_brand_icons(): void {
		$topbar = KitUi::leaf_mark();
		$this->assertStringContainsString( 'wpcy-brand-svg--topbar', $topbar );
		$this->assertStringContainsString( '#8BC53F', $topbar );
		$this->assertStringNotContainsString( '<rect', $topbar, 'Topbar mark must be transparent wpcy-mark without rounded green background box.' );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'windfonts' ) );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'motucloud' ) );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'cravatar' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'wptea' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'admincdn' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'modiqi' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'wpcy' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'wpbridge' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'wpmind' ) );

		$catalog = ServiceCatalog::catalog();
		$this->assertSame( 'cravatar', $catalog['cravatar']['brand_icon'] ?? '' );
		$this->assertSame( 'admincdn', $catalog['admincdn']['brand_icon'] ?? '' );
		$this->assertSame( 'wpbridge', $catalog['wporg']['brand_icon'] ?? '' );
		$this->assertSame( 'wpbee', $catalog['wpbee']['brand_icon'] ?? '' );
		$this->assertSame( 'motucloud', $catalog['motucloud']['brand_icon'] ?? '' );
		$this->assertSame( 'wpmind', $catalog['ai']['brand_icon'] ?? '' );
		$this->assertSame( 'windfonts', $catalog['windfonts']['brand_icon'] ?? '' );
		$this->assertSame( 'bisheng', $catalog['bisheng']['brand_icon'] ?? '' );

		$overview = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( 'wpcy-brand-svg--topbar', $overview );
		$this->assertStringContainsString( 'wpcy-brand-svg--grid', $overview );

		$services = $this->render_page( 'wpcy-services' );
		$this->assertStringContainsString( 'wpcy-brand-svg--card', $services );
		$this->assertStringContainsString( 'wpcy-brand-svg--row', $services );

		$detail = $this->render_page( 'wpcy-services', array(), array( 'service' => 'cravatar' ) );
		$this->assertStringContainsString( 'wpcy-brand-svg--row', $detail );

		$features = $this->render_page( 'wpcy-features' );
		$this->assertStringContainsString( 'wpcy-brand-svg--card', $features );

		$news_detail = $this->render_page( 'wpcy-features', array(), array( 'module' => 'news' ) );
		$this->assertStringContainsString( 'wpcy-brand-svg--row', $news_detail );
	}
}
