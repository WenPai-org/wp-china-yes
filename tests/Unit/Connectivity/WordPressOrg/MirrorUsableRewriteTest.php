<?php
/**
 * PHPUnit rewrite of tests/test-wporg-mirror-fallback.php.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Connectivity\WordPressOrg;

require_once dirname( __DIR__ ) . '/wp-error-stub.php';

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Connectivity\WordPressOrg\MirrorProbe;
use WenPai\ChinaYes\Connectivity\WordPressOrg\Origins;
use WenPai\ChinaYes\Connectivity\WordPressOrg\WordPressOrgModule;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Tests\Unit\Connectivity\MapConfig;
use WP_Error;

require_once __DIR__ . '/MirrorUsableTestTrait.php';

/**
 * Covers WordPress.org mirror rewrite routing, TTL caching, and request hardening.
 */
class MirrorUsableRewriteTest extends TestCase {
	use MirrorUsableTestTrait;

	/**
	 * Rewrites split by upstream host; query strings are kept.
	 *
	 * @testdox 改写按来源主机分流：元数据走 API 源，安装包走包源
	 */
	public function test_rewrite_splits_by_upstream_host(): void {
		$this->assertSame(
			Origins::PACKAGE_ORIGIN . '/plugin/classic-editor.zip',
			$this->rewritten_url( 'https://downloads.wordpress.org/plugin/classic-editor.zip' ),
			'downloads.wordpress.org 的安装包 => 包源（3.9 曾错写成元数据源，导致 JSON 404）'
		);
		$this->assertSame(
			Origins::PACKAGE_ORIGIN . '/translation/core/6.5/zh_CN.zip',
			$this->rewritten_url( 'https://downloads.wordpress.org/translation/core/6.5/zh_CN.zip' ),
			'downloads.wordpress.org 的语言包 => 包源'
		);
		$this->assertSame(
			Origins::API_ORIGIN . '/plugins/update-check/1.1/',
			$this->rewritten_url( 'https://api.wordpress.org/plugins/update-check/1.1/' ),
			'api.wordpress.org 的元数据 => 元数据源'
		);
		$this->assertSame(
			Origins::API_ORIGIN . '/plugins/info/1.2/?action=query_plugins',
			$this->rewritten_url( 'https://api.wordpress.org/plugins/info/1.2/?action=query_plugins' ),
			'查询串被保留'
		);
		$this->assertSame(
			'',
			$this->rewritten_url( 'https://example.com/plugin/foo.zip' ),
			'非 WordPress.org 主机不改写'
		);
	}

	/**
	 * Three is_usable() calls issue one HTTP probe.
	 *
	 * @testdox 状态缓存：不能每次请求都去探测
	 */
	public function test_usable_state_is_cached_across_calls(): void {
		$this->transients = array();
		$this->http_calls = 0;
		$this->canned     = array(
			'code'    => 200,
			'headers' => array( 'content-type' => 'application/zip' ),
		);

		$probe = $this->new_probe();
		$probe->is_usable();
		$probe->is_usable();
		$probe->is_usable();

		$this->assertSame( 1, $this->http_calls, '三次调用只探测一次（实得 ' . $this->http_calls . ' 次）' );
	}

	/**
	 * Down TTL is shorter than up TTL so recovery is faster.
	 *
	 * @testdox 不可用状态同样被缓存，但 TTL 更短以便自动恢复
	 */
	public function test_down_ttl_is_shorter_than_up_ttl(): void {
		$this->assertLessThan(
			Origins::UP_TTL,
			Origins::DOWN_TTL,
			'不可用 TTL 短于可用 TTL（镜像修好后能较快恢复加速）'
		);
	}

	/**
	 * Baseline: metadata still rewrites; packages do not without entitlement.
	 */
	public function test_without_package_entitlement_only_metadata_rewrites(): void {
		$module                                 = $this->new_module( false );
		$this->transients[ Origins::STATE_KEY ] = 'up';

		$this->assertNull(
			$module->rewritten_url( 'https://downloads.wordpress.org/plugin/classic-editor.zip' )
		);
		$this->assertSame(
			Origins::API_ORIGIN . '/plugins/update-check/1.1/',
			$module->rewritten_url( 'https://api.wordpress.org/plugins/update-check/1.1/' )
		);
	}

	/**
	 * Unusable mirror leaves the upstream URL untouched.
	 */
	public function test_unusable_mirror_does_not_rewrite(): void {
		$module                                 = $this->new_module( true );
		$this->transients[ Origins::STATE_KEY ] = 'down';

		$this->assertNull(
			$module->rewritten_url( 'https://api.wordpress.org/plugins/update-check/1.1/' )
		);
		$this->assertNull(
			$module->rewritten_url( 'https://downloads.wordpress.org/plugin/classic-editor.zip' )
		);
	}

	/**
	 * Enabled() is false when off, in recovery, or rewrite is disabled.
	 */
	public function test_enabled_requires_auto_and_not_recovery(): void {
		$module = $this->new_module( true );
		$env    = new Environment( Environment::ADMIN, true );

		$this->assertTrue(
			$module->enabled(
				new MapConfig(
					array(
						'connectivity.wordpress_org' => 'auto',
						'recovery_mode'              => false,
					)
				),
				$env
			)
		);
		$this->assertFalse(
			$module->enabled(
				new MapConfig(
					array(
						'connectivity.wordpress_org' => 'off',
						'recovery_mode'              => false,
					)
				),
				$env
			)
		);
		$this->assertFalse(
			$module->enabled(
				new MapConfig(
					array(
						'connectivity.wordpress_org' => 'auto',
						'recovery_mode'              => true,
					)
				),
				$env
			)
		);
		$this->assertFalse(
			$module->enabled(
				new MapConfig(
					array(
						'connectivity.wordpress_org' => 'auto',
						'recovery_mode'              => false,
					)
				),
				new Environment( Environment::ADMIN, false )
			)
		);
	}

	/**
	 * Module id matches the config path.
	 */
	public function test_id_is_connectivity_wordpress_org(): void {
		$this->assertSame( 'connectivity.wordpress_org', $this->new_module( true )->id() );
	}

	/**
	 * Rewritten requests cap timeout at 10s and set sslverify true.
	 */
	public function test_rewritten_request_sslverify_true_and_timeout_at_most_ten(): void {
		$this->transients[ Origins::STATE_KEY ] = 'up';
		$captured                               = array();
		$module                                 = new WordPressOrgModule(
			$this->new_probe(),
			static function ( $url, $args ) use ( &$captured ) {
				$captured = is_array( $args ) ? $args : array();
				return $url;
			},
			static function () {
				return true;
			}
		);

		$module->filter_wordpress_org(
			false,
			array(
				'timeout'   => 30,
				'sslverify' => false,
			),
			'https://api.wordpress.org/core/version-check/1.7/'
		);

		$this->assertTrue( $captured['sslverify'] );
		$this->assertLessThanOrEqual( 10, $captured['timeout'] );
		$this->assertGreaterThan( 0, $captured['timeout'] );
		$this->assertTrue( $module->last_request_args()['sslverify'] );
		$this->assertLessThanOrEqual( 10, $module->last_request_args()['timeout'] );
	}

	/**
	 * Metadata API requests stay capped at 10s while streaming/archive downloads allow up to 120s.
	 */
	public function test_download_timeout_budget_distinguishes_api_and_streaming_packages(): void {
		$this->transients[ Origins::STATE_KEY ] = 'up';
		$captured                               = array();
		$module                                 = new WordPressOrgModule(
			$this->new_probe(),
			static function ( $url, $args ) use ( &$captured ) {
				$captured = is_array( $args ) ? $args : array();
				return array(
					'code' => 200,
					'body' => $url,
				);
			},
			static function () {
				return true;
			}
		);

		// Non-streaming API request with timeout => 30 is still clamped to 10s.
		$module->filter_wordpress_org(
			false,
			array( 'timeout' => 30 ),
			'https://api.wordpress.org/plugins/update-check/1.1/'
		);
		$this->assertSame( 10.0, $captured['timeout'] );

		// Streaming ZIP download with stream => true, timeout => 300 keeps timeout => 120s.
		$module->filter_wordpress_org(
			false,
			array(
				'stream'  => true,
				'timeout' => 300,
			),
			'https://downloads.wordpress.org/plugin/classic-editor.zip'
		);
		$this->assertSame( 120.0, $captured['timeout'] );
		$this->assertSame( 120.0, $module->last_request_args()['timeout'] );

		// Archive download (.tar.gz / uppercase .ZIP) gets >= 30s floor and 60s default on non-positive timeout.
		$module->filter_wordpress_org(
			false,
			array( 'timeout' => 0 ),
			'https://downloads.wordpress.org/release/wordpress-6.8.tar.gz'
		);
		$this->assertSame( 60.0, $captured['timeout'] );

		$module->filter_wordpress_org(
			false,
			array( 'timeout' => 15 ),
			'https://downloads.wordpress.org/plugin/EXAMPLE.ZIP'
		);
		$this->assertSame( 30.0, $captured['timeout'] );
	}
}
