<?php
/**
 * Unit tests for OnlineToolLinks public-host filtering, UTM builders, SlowResourceAudit URL,
 * and softened SecurityIntel unindexed core version copy.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Diagnostics;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Diagnostics\OnlineToolLinks;
use WenPai\ChinaYes\Diagnostics\SecurityIntel;
use WenPai\ChinaYes\Diagnostics\SlowResourceAudit;
use WenPai\ChinaYes\Diagnostics\StaticApiClient;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-diagnostics-stubs.php';

/**
 * Covers public vs private/local host filtering, online diagnostic tool URLs, and SecurityIntel copy.
 */
class OnlineToolLinksTest extends TestCase {

	/**
	 * Reset global option and diagnostics stores before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		OptionStore::reset();
		DiagnosticsStore::reset();
	}

	/**
	 * Public hostnames normalize cleanly while private, local, IP, and reserved-TLD hosts return empty string.
	 */
	public function test_public_site_host_accepts_public_domains_and_filters_private_hosts(): void {
		$this->assertSame( 'wenpai.org', OnlineToolLinks::public_site_host( 'https://WenPai.Org/' ) );
		$this->assertSame( 'shop.example.cn', OnlineToolLinks::public_site_host( 'https://SHOP.Example.CN:8443/checkout' ) );
		$this->assertSame( 'blog.site-01.co.uk', OnlineToolLinks::public_site_host( 'blog.site-01.co.uk.' ) );

		$blocked = array(
			'',
			'   ',
			'http://localhost:8888',
			'https://localhost',
			'http://127.0.0.1:8080',
			'http://192.168.1.50/wp',
			'http://10.0.0.5',
			'http://[::1]:8080/',
			'http://intranet/blog',
			'https://dev.local',
			'https://site.test',
			'https://app.localhost',
			'https://foo.invalid',
			'https://wp.internal',
			'https://box.lan',
			'https://nas.home',
			'https://demo.example',
		);

		foreach ( $blocked as $candidate ) {
			$this->assertSame( '', OnlineToolLinks::public_site_host( $candidate ), 'Must reject host: ' . $candidate );
		}
	}

	/**
	 * Link auditor URL appends url + autorun=1 only for public domains and omits them for local/private hosts.
	 */
	public function test_link_auditor_url_autofills_only_public_hosts(): void {
		$public_url = OnlineToolLinks::link_auditor_url( 'https://client-shop.cn/store' );
		$this->assertSame(
			'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource&url=client-shop.cn&autorun=1',
			$public_url
		);

		$local_url = OnlineToolLinks::link_auditor_url( 'http://my-dev.local:8888' );
		$this->assertSame(
			'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource',
			$local_url
		);
		$this->assertStringNotContainsString( 'my-dev.local', $local_url );
		$this->assertStringNotContainsString( 'autorun=1', $local_url );

		$summary = SlowResourceAudit::summarize();
		$this->assertStringStartsWith(
			'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource',
			(string) $summary['auditor_url']
		);
	}

	/**
	 * Email domain checker URL appends domain only for public hosts and keeps unified UTM parameters.
	 */
	public function test_email_domain_checker_url_autofills_only_public_hosts(): void {
		$public_url = OnlineToolLinks::email_domain_checker_url( 'https://mail.brand.cn' );
		$this->assertSame(
			'https://cravatar.com/email-domain-checker/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=smtp&domain=mail.brand.cn',
			$public_url
		);

		$ip_url = OnlineToolLinks::email_domain_checker_url( 'http://192.168.10.2/' );
		$this->assertSame(
			'https://cravatar.com/email-domain-checker/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=smtp',
			$ip_url
		);
		$this->assertStringNotContainsString( 'domain=', $ip_url );
	}

	/**
	 * Security tool URLs map all 4 SecurityIntel rows with security_audit UTM and fail closed on unknown IDs.
	 */
	public function test_security_tool_url_and_audit_footer_tools(): void {
		$this->assertSame(
			'https://data.wenpai.net/examples/eol?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=php_eol',
			OnlineToolLinks::security_tool_url( 'php_eol' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/eol?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=wp_eol',
			OnlineToolLinks::security_tool_url( 'wp_eol' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/wp-integrity?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=wp_integrity',
			OnlineToolLinks::security_tool_url( 'wp_integrity' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/pkg-vuln?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=pkg_vuln',
			OnlineToolLinks::security_tool_url( 'pkg_vuln' )
		);
		$this->assertSame( '', OnlineToolLinks::security_tool_url( 'unknown_check' ) );

		$tools = OnlineToolLinks::audit_footer_tools( 'https://wenpai.org' );
		$this->assertCount( 3, $tools );
		$this->assertSame( '外链体检', $tools[0]['label'] );
		$this->assertStringContainsString( 'url=wenpai.org&autorun=1', $tools[0]['href'] );
		$this->assertSame( '发信域名检测', $tools[1]['label'] );
		$this->assertStringContainsString( 'domain=wenpai.org', $tools[1]['href'] );
		$this->assertSame( '头像状态页', $tools[2]['label'] );
		$this->assertSame(
			'https://status.cravatar.com/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=cravatar_status',
			$tools[2]['href']
		);
	}

	/**
	 * Helper `with_utm()` preserves existing query parameters and fragments without clobbering existing UTM tags.
	 */
	public function test_with_utm_preserves_existing_query_and_fragment(): void {
		$this->assertSame(
			'https://account.weixiaoduo.com/sites?source=wpcy&site_url=https%3A%2F%2Fwenpai.org&utm_source=wpcy_plugin&utm_medium=services&utm_content=workspace#top',
			OnlineToolLinks::with_utm( 'https://account.weixiaoduo.com/sites?source=wpcy&site_url=https%3A%2F%2Fwenpai.org#top', 'services', 'workspace' )
		);
		$this->assertSame(
			'https://modiqi.com?utm_source=wpcy_plugin&utm_medium=services&utm_content=modiqi_seo',
			OnlineToolLinks::with_utm( 'https://modiqi.com', 'services', 'modiqi_seo' )
		);
		$this->assertSame( '', OnlineToolLinks::with_utm( '', 'services', 'workspace' ) );
	}

	/**
	 * SecurityIntel softens unindexed WP core version copy to calm baseline-sync phrasing.
	 */
	public function test_security_intel_softens_unindexed_wp_version_copy(): void {
		$transport = static function ( string $url ): array {
			$path = (string) parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- isolated unit test transport stub.
			if ( '/wp-integrity/v1/index.json' === $path ) {
				return array(
					'status' => 200,
					'body'   => '{"core_versions":["6.7.2","6.8.0","6.8.1"]}',
					'etag'   => '"idx"',
					'error'  => '',
				);
			}
			return array(
				'status' => 404,
				'body'   => '',
				'etag'   => '',
				'error'  => 'not_found',
			);
		};

		$intel = new SecurityIntel( new StaticApiClient( $transport ), '8.4.0', '7.0.1', '', '' );
		$snap  = $intel->run( true );
		$by_id = array();
		foreach ( $snap['items'] as $item ) {
			$by_id[ $item['id'] ] = $item;
		}

		$this->assertSame( 'WP 7.0.1 等待基线同步', $by_id['wp_integrity']['value'] );
		$this->assertSame( '同步中', $by_id['wp_integrity']['pill'] );
		$this->assertSame( 'mute', $by_id['wp_integrity']['state'] );
		$this->assertSame(
			'当前校验树已覆盖 6.7.2、6.8.0、6.8.1；新版本校验基线同步完成后将自动启用核验。',
			$by_id['wp_integrity']['tip']
		);
	}
}
