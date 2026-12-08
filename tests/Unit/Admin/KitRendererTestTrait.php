<?php
/**
 * Shared setup and rendering helpers for KitRenderer PHPUnit tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use WenPai\ChinaYes\Admin\KitRenderer;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

/**
 * Shared setup and rendering helpers for KitRenderer PHPUnit tests.
 */
trait KitRendererTestTrait {

	/**
	 * Load kit PHP helpers once and reset state.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		AdminStore::reset();
		OptionStore::reset();
		$_GET = array();

		self::ensure_kit_loaded();
	}

	/**
	 * Load minimal WP escaping helpers + vendored wenpai-admin-ui classes for unit process.
	 */
	private static function ensure_kit_loaded(): void {
		$kit_root = dirname( __DIR__, 3 ) . '/lib/wenpai-admin-ui';
		if ( ! function_exists( '\esc_html__' ) ) {
			eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- isolated global function shims in unit suite.
				'function esc_html__($s){return htmlspecialchars((string)$s,ENT_QUOTES,"UTF-8");}
				function esc_attr__($s){return htmlspecialchars((string)$s,ENT_QUOTES,"UTF-8");}
				function esc_url($s){return htmlspecialchars((string)$s,ENT_QUOTES,"UTF-8");}
				function esc_url_raw($s){return (string)$s;}
				function esc_textarea($s){return htmlspecialchars((string)$s,ENT_QUOTES,"UTF-8");}
				function absint($v){return abs((int)$v);}
				function wp_parse_args($a,$d=array()){return array_merge((array)$d,(array)$a);}
				function wp_strip_all_tags($s){return trim(strip_tags((string)$s));}
				function sanitize_text_field($s){return trim(strip_tags((string)$s));}
				function wp_unslash($s){return $s;}
				function wp_kses($s){return (string)$s;}
				function wp_kses_post($s){return (string)$s;}
				function wp_kses_allowed_html(){return array();}
				function checked($a,$b=true,$e=true){$r=(bool)$a===(bool)$b?" checked=\"checked\"":"";if($e){echo $r;}return $r;}
				function selected($a,$b,$e=true){$r=(string)$a===(string)$b?" selected=\"selected\"":"";if($e){echo $r;}return $r;}
				function disabled($a,$b=true,$e=true){$r=(bool)$a===(bool)$b?" disabled=\"disabled\"":"";if($e){echo $r;}return $r;}'
			);
		}
		foreach ( array( 'icons', 'menu', 'ui', 'action', 'settings', 'tools', 'shell' ) as $part ) {
			require_once $kit_root . '/php/class-wenpai-admin-' . $part . '.php';
		}
	}

	/**
	 * Render helper returning HTML output.
	 *
	 * @param string               $page     Page slug.
	 * @param array<string, mixed> $settings Optional settings override.
	 * @param array<string, mixed> $query    Optional $_GET override.
	 * @return string
	 */
	private function render_page( string $page, array $settings = array(), array $query = array() ): string {
		$_GET    = $query;
		$merged  = array_replace_recursive( Defaults::settings(), $settings );
		$payload = array(
			'pluginVersion' => '4.0.0',
			'settings'      => $merged,
			'capabilities'  => array(
				'network_admin'  => false,
				'network_locked' => false,
			),
			'links'         => array(
				'help' => 'https://wpcy.com/go/support',
			),
		);
		ob_start();
		KitRenderer::render( $page, $payload );
		return (string) ob_get_clean();
	}
}
