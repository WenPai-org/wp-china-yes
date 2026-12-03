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
 * Sections map 1:1 onto tests/test-wporg-mirror-fallback.php.
 */
class MirrorUsableTest extends TestCase {
	use MirrorUsableTestTrait;

	/**
	 * Mirror is usable for 200/206/302 with a binary content type.
	 *
	 * @testdox 镜像可用
	 */
	public function test_mirror_usable_when_status_and_type_match(): void {
		$this->assertTrue(
			$this->probe_with(
				array(
					'code'    => 200,
					'headers' => array( 'content-type' => 'application/octet-stream' ),
				)
			),
			'200 + octet-stream => 可用'
		);
		$this->assertTrue(
			$this->probe_with(
				array(
					'code'    => 206,
					'headers' => array( 'content-type' => 'application/zip' ),
				)
			),
			'206(Range 正常返回) + zip => 可用'
		);
		$this->assertTrue(
			$this->probe_with(
				array(
					'code'    => 302,
					'headers' => array( 'content-type' => 'application/octet-stream' ),
				)
			),
			'302 => 可用'
		);
	}

	/**
	 * Real failure shapes (404 JSON, 504, 404 HTML) are unusable.
	 *
	 * @testdox 镜像不可用：本次故障的真实形态
	 */
	public function test_mirror_unusable_for_real_failure_shapes(): void {
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 404,
					'headers' => array( 'content-type' => 'application/json; charset=UTF-8' ),
				)
			),
			'404 + JSON(rest_no_route) => 不可用'
		);
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 504,
					'headers' => array(),
				)
			),
			'504 网关超时 => 不可用'
		);
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 404,
					'headers' => array( 'content-type' => 'text/html; charset=utf-8' ),
				)
			),
			'404 + HTML(主题化404页) => 不可用'
		);
	}

	/**
	 * HTTP 200 with JSON or HTML is still unusable.
	 *
	 * @testdox 关键：状态码 200 但内容类型不对，也必须判不可用
	 */
	public function test_http_200_wrong_content_type_is_unusable(): void {
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 200,
					'headers' => array( 'content-type' => 'application/json' ),
				)
			),
			'200 + JSON => 不可用（光看状态码会误判）'
		);
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 200,
					'headers' => array( 'content-type' => 'text/html; charset=utf-8' ),
				)
			),
			'200 + HTML => 不可用（同上）'
		);
	}

	/**
	 * Transport-layer WP_Error is unusable.
	 *
	 * @testdox 传输层失败
	 */
	public function test_transport_error_is_unusable(): void {
		$this->assertFalse( $this->probe_with( new WP_Error() ), 'WP_Error => 不可用' );
	}

	/**
	 * Probe URL is a real plugin zip with Range and a self-request flag.
	 *
	 * @testdox 探测路径必须是真实安装包路径
	 */
	public function test_probe_path_is_a_real_package_path(): void {
		$this->probe_with(
			array(
				'code'    => 200,
				'headers' => array( 'content-type' => 'application/zip' ),
			)
		);

		$this->assertNotFalse(
			strpos( $this->last_url, '/plugin/' ),
			'探测 /plugin/ 包路径而非根路径或 API 路径'
		);
		$this->assertNotFalse( strpos( $this->last_url, '.zip' ), '探测路径以 .zip 结尾' );
		$this->assertArrayHasKey( 'Range', $this->last_args['headers'], '带 Range 头，不下载整个安装包' );
		$this->assertNotEmpty( $this->last_args['_wp_china_yes'], '标记自身请求，避免被本过滤器再次改写' );
	}

	/**
	 * Tiny shell bodies with a correct type are still unusable.
	 *
	 * @testdox 体积校验：200 + 正确内容类型但只有十几字节的空壳，也必须判不可用
	 */
	public function test_tiny_shell_response_is_unusable(): void {
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 206,
					'headers' => array(
						'content-type'  => 'application/zip',
						'content-range' => 'bytes 0-0/14',
					),
				)
			),
			'206 + content-range 总体积 14B => 不可用'
		);
		$this->assertTrue(
			$this->probe_with(
				array(
					'code'    => 206,
					'headers' => array(
						'content-type'  => 'application/zip',
						'content-range' => 'bytes 0-0/87533',
					),
				)
			),
			'206 + 总体积 87533B => 可用'
		);
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 200,
					'headers' => array(
						'content-type'   => 'application/octet-stream',
						'content-length' => '14',
					),
				)
			),
			'200 + content-length 14B（上游忽略 Range）=> 不可用'
		);
		$this->assertTrue(
			$this->probe_with(
				array(
					'code'    => 200,
					'headers' => array(
						'content-type'   => 'application/octet-stream',
						'content-length' => '38489',
					),
				)
			),
			'200 + content-length 38489B => 可用'
		);
		$this->assertTrue(
			$this->probe_with(
				array(
					'code'    => 206,
					'headers' => array( 'content-type' => 'application/zip' ),
				)
			),
			'无体积头时不因体积判不可用（避免过度拒绝）'
		);
		$this->assertFalse(
			$this->probe_with(
				array(
					'code'    => 200,
					'headers' => array(
						'content-type'  => 'application/zip',
						'content-range' => 'bytes 0-0/1023',
					),
				)
			),
			'恰好低于阈值(1023B) => 不可用'
		);
	}

	/**
	 * Probe hits the package origin, never the metadata origin.
	 *
	 * @testdox 探测必须打**安装包主机**，不能打元数据主机
	 */
	public function test_probe_hits_package_origin_not_api_origin(): void {
		$this->probe_with(
			array(
				'code'    => 206,
				'headers' => array( 'content-type' => 'application/zip' ),
			)
		);

		$this->assertSame(
			0,
			strpos( $this->last_url, Origins::PACKAGE_ORIGIN ),
			'探测目标是安装包主机 ' . Origins::PACKAGE_ORIGIN
		);
		$this->assertFalse(
			0 === strpos( $this->last_url, Origins::API_ORIGIN . '/plugin/' ),
			'探测不打元数据主机（该路径在那里是永久 404）'
		);
		$this->assertNotSame(
			Origins::API_ORIGIN,
			Origins::PACKAGE_ORIGIN,
			'元数据源与安装包源是两个不同主机'
		);
	}
}
