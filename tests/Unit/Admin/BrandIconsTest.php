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
		$this->assertSame( 'wpmultisite', BrandIcons::resolve( 'wp-multisite-dashboard' ) );
		$this->assertSame( 'yudi', BrandIcons::resolve( 'yudi' ) );
		$this->assertSame( 'wpbee', BrandIcons::resolve( 'wpbee' ) );
		$this->assertSame( 'modiqi', BrandIcons::resolve( 'modiqi-seo' ) );
		$this->assertSame( 'xunlu', BrandIcons::resolve( 'xunlu' ) );
		$this->assertSame( 'xunlu', BrandIcons::resolve( 'sharecms' ) );
		$this->assertSame( 'xunlu', BrandIcons::resolve( 'xunlu-geo' ) );
		$this->assertSame( 'wpcc', BrandIcons::resolve( 'wpcc' ) );
		$this->assertSame( 'wpcc', BrandIcons::resolve( 'wp-chinese-converter' ) );
		$this->assertSame( 'feicode', BrandIcons::resolve( 'feicode' ) );
		$this->assertSame( '', BrandIcons::resolve( 'wpcaptcha' ) );
		$this->assertSame( '', BrandIcons::resolve( 'wpslug' ) );
		$this->assertSame( '', BrandIcons::resolve( 'wpdate' ) );
		$this->assertSame( '', BrandIcons::resolve( 'wpicp' ) );
	}

	/**
	 * WordPress < 7.2 sidebar menu icon falls back to bundled Scheme 2 evenodd data URI,
	 * and WP 7.2 native `wpcy-menu-wp72.svg` + `wpcy-outline.svg` stay clean hollow double-leafs.
	 *
	 * @return void
	 */
	public function test_menu_icon_data_uri_uses_white_outline_svg(): void {
		$this->assertFalse( BrandIcons::register_wp_menu_icon() );
		$this->assertFalse( BrandIcons::is_wp_menu_icon_registered() );

		$uri = BrandIcons::wp_menu_icon();
		$this->assertSame( BrandIcons::menu_icon_data_uri( 'wpcy' ), $uri );
		$this->assertStringStartsWith( 'data:image/svg+xml;base64,', $uri );

		$decoded = base64_decode( substr( $uri, strlen( 'data:image/svg+xml;base64,' ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- verifying test data URI output.
		$this->assertIsString( $decoded );
		$this->assertStringStartsWith( '<svg ', $decoded );
		$this->assertStringContainsString( 'fill="white"', $decoded );
		$this->assertStringContainsString( 'fill-rule="evenodd"', $decoded );
		$this->assertStringNotContainsString( 'fill="none"', $decoded );
		$this->assertStringNotContainsString( 'stroke="', $decoded );
		$this->assertStringNotContainsString( 'currentColor', $decoded );
		$this->assertSame( 4, substr_count( $decoded, '<path' ), 'Scheme 2 fallback menu SVG has 2 hollow leaf outlines + 2 rounded stems.' );

		$outline = BrandIcons::svg( 'wpcy', 'outline' );
		$this->assertSame( 2, substr_count( $outline, '<path' ), 'Scheme 2 outline SVG has 2 hollow double-leaf paths.' );

		$this->assertTrue( BrandIcons::has( 'wpcy', 'menu-wp72' ) );
		$wp72_svg = BrandIcons::svg( 'wpcy', 'menu-wp72' );
		$this->assertStringContainsString( 'viewBox="0 0 24 24"', $wp72_svg );
		$this->assertStringContainsString( 'stroke-width="1.5"', $wp72_svg );
		$this->assertSame( 2, substr_count( $wp72_svg, '<path' ), 'Scheme 2 WP 7.2 menu SVG has 2 hollow double-leaf paths.' );
	}

	/**
	 * On WordPress 7.2+, `BrandIcons` registers `wenpai` collection + `wenpai/wpcy` icon once
	 * and `wp_menu_icon()` returns the namespaced icon name for native `.svg-icon > svg` rendering.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function test_wp72_icon_registry_dual_track_registers_and_returns_namespaced_icon(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- test fixture evaluation.
		eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- isolated process WP 7.2 core API stub for dual-track test.
			'
			class WP_Icon_Collections_Registry {
				public static $instance;
				public $collections = array();
				public $register_calls = 0;
				public static function get_instance() {
					if ( null === self::$instance ) {
						self::$instance = new self();
					}
					return self::$instance;
				}
				public function is_registered( $slug ) {
					return isset( $this->collections[ $slug ] );
				}
			}
			class WP_Icons_Registry {
				public static $instance;
				public $icons = array();
				public $register_calls = 0;
				public static function get_instance() {
					if ( null === self::$instance ) {
						self::$instance = new self();
					}
					return self::$instance;
				}
				public function is_registered( $name ) {
					return isset( $this->icons[ $name ] );
				}
			}
			function wp_is_valid_icon_name( $name ) {
				return is_string( $name ) && 1 === preg_match( "#^[a-z0-9_-]+/[a-z0-9_-]+$#", $name );
			}
			function wp_register_icon_collection( $slug, $args ) {
				$reg = WP_Icon_Collections_Registry::get_instance();
				++$reg->register_calls;
				$reg->collections[ $slug ] = $args;
				return true;
			}
			function wp_register_icon( $name, $args ) {
				$reg = WP_Icons_Registry::get_instance();
				++$reg->register_calls;
				$reg->icons[ $name ] = $args;
				return true;
			}
			function wp_get_icon( $name ) {
				$reg = WP_Icons_Registry::get_instance();
				return $reg->icons[ $name ]["content"] ?? "";
			}
			'
		);

		$this->assertTrue( BrandIcons::register_wp_menu_icon() );
		$this->assertTrue( BrandIcons::register_wp_menu_icon(), 'Repeated calls must be idempotent.' );
		$this->assertSame( 'wenpai/wpcy', BrandIcons::wp_menu_icon() );

		$collections = \WP_Icon_Collections_Registry::get_instance();
		$icons       = \WP_Icons_Registry::get_instance();

		$this->assertSame( 1, $collections->register_calls );
		$this->assertSame(
			array(
				'label'  => 'WenPai',
				'public' => false,
			),
			$collections->collections['wenpai']
		);
		$this->assertSame( 1, $icons->register_calls );
		$this->assertArrayHasKey( 'wenpai/wpcy', $icons->icons );
		$this->assertStringContainsString( 'viewBox="0 0 24 24"', $icons->icons['wenpai/wpcy']['content'] );
		$this->assertStringContainsString( 'stroke-width="1.5"', $icons->icons['wenpai/wpcy']['content'] );
		$this->assertStringContainsString( 'style="fill: none"', $icons->icons['wenpai/wpcy']['content'] );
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
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'modiqi' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'wpcy' ) );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'wpbridge' ) );
		$this->assertSame( 'mark', BrandIcons::preferred_variant( 'wpmind' ) );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'xunlu' ) );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'wpcc' ) );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'wp-chinese-converter' ) );
		$this->assertSame( 'rounded', BrandIcons::preferred_variant( 'feicode' ) );

		$catalog = ServiceCatalog::catalog();
		$this->assertSame( 'cravatar', $catalog['cravatar']['brand_icon'] ?? '' );
		$this->assertSame( 'admincdn', $catalog['admincdn']['brand_icon'] ?? '' );
		$this->assertSame( 'wpbridge', $catalog['wporg']['brand_icon'] ?? '' );
		$this->assertSame( 'wpbee', $catalog['wpbee']['brand_icon'] ?? '' );
		$this->assertSame( 'motucloud', $catalog['motucloud']['brand_icon'] ?? '' );
		$this->assertSame( 'wpmind', $catalog['ai']['brand_icon'] ?? '' );
		$this->assertSame( 'windfonts', $catalog['windfonts']['brand_icon'] ?? '' );
		$this->assertSame( 'bisheng', $catalog['bisheng']['brand_icon'] ?? '' );
		$this->assertSame( 'wpcc', $catalog['converter']['brand_icon'] ?? '' );

		$overview = $this->render_page( 'wpcy' );
		$this->assertStringContainsString( 'wpcy-brand-svg--topbar', $overview );
		$this->assertStringContainsString( 'wpcy-brand-svg--grid', $overview );

		$services = $this->render_page( 'wpcy-services' );
		$this->assertStringContainsString( 'wpcy-brand-svg--card', $services );
		$this->assertStringContainsString( 'wpcy-brand-svg--row', $services );
		$this->assertStringContainsString( '#B32D2E', $services, 'Services workspace GEO row should render Xunlu rounded brand SVG.' );
		$this->assertStringContainsString( '#4E9AF8', $services, 'Services catalog converter row should render WPCC rounded brand SVG.' );

		$detail = $this->render_page( 'wpcy-services', array(), array( 'service' => 'cravatar' ) );
		$this->assertStringContainsString( 'wpcy-brand-svg--row', $detail );

		$features = $this->render_page( 'wpcy-features' );
		$this->assertStringContainsString( 'wpcy-brand-svg--card', $features );

		$news_detail = $this->render_page( 'wpcy-features', array(), array( 'module' => 'news' ) );
		$this->assertStringContainsString( 'wpcy-brand-svg--row', $news_detail );

		$settings_html = $this->render_page( 'wpcy-connect' );
		$this->assertSame( 5, substr_count( $settings_html, 'wpcy-brand-svg--row' ), 'Settings core acceleration rows should render 5 brand SVGs (wpbridge, admincdn, windfonts, cravatar, motucloud).' );

		$wizard_html = $this->render_page( 'wpcy', array(), array( 'view' => 'wizard' ) );
		$this->assertStringContainsString( 'wpcy-brand-svg--row', $wizard_html );
	}

	/**
	 * `install_tab_icon_url()` returns empty string when `plugins_url()` is unavailable.
	 *
	 * @return void
	 */
	public function test_install_tab_icon_url_returns_empty_without_plugins_url(): void {
		$this->assertSame( '', BrandIcons::install_tab_icon_url( 'wp-china-yes' ) );
	}

	/**
	 * `install_tab_icon_url()` maps known slugs to local bundled rounded SVGs and falls back to `wenpai-rounded.svg`.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function test_install_tab_icon_url_resolves_local_rounded_svgs(): void {
		eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- isolated process WP plugins_url stub.
			'
			function plugins_url( $path = "", $plugin = "" ) {
				$base = basename( dirname( (string) $plugin ) );
				return "https://example.test/wp-content/plugins/" . $base . "/" . ltrim( (string) $path, "/" );
			}
			'
		);

		$this->assertSame(
			'https://example.test/wp-content/plugins/wp-china-yes/assets/icons/brand/wpcy-rounded.svg',
			BrandIcons::install_tab_icon_url( 'wp-china-yes' )
		);
		$this->assertSame(
			'https://example.test/wp-content/plugins/wp-china-yes/assets/icons/brand/wpmultisite-rounded.svg',
			BrandIcons::install_tab_icon_url( 'wp-multisite-dashboard' )
		);
		$this->assertSame(
			'https://example.test/wp-content/plugins/wp-china-yes/assets/icons/brand/wpbridge-rounded.svg',
			BrandIcons::install_tab_icon_url( 'wpbridge' )
		);
		$this->assertSame(
			'https://example.test/wp-content/plugins/wp-china-yes/assets/icons/brand/wpcc-rounded.svg',
			BrandIcons::install_tab_icon_url( 'wp-chinese-converter' )
		);
		$this->assertSame(
			'https://example.test/wp-content/plugins/wp-china-yes/assets/icons/brand/wenpai-rounded.svg',
			BrandIcons::install_tab_icon_url( 'wpslug' )
		);
		$this->assertSame(
			'https://example.test/wp-content/plugins/wp-china-yes/assets/icons/brand/wenpai-rounded.svg',
			BrandIcons::install_tab_icon_url( '' )
		);
	}
}
