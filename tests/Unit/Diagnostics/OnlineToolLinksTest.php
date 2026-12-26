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
		$public_url = OnlineToolLinks::link_auditor_url( 'https://weixiaoduo.com/' );
		$this->assertSame(
			'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource&url=weixiaoduo.com&autorun=1',
			$public_url
		);

		$assets_url = OnlineToolLinks::link_auditor_url( 'https://weixiaoduo.com/', 'public_assets' );
		$this->assertSame(
			'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=public_assets&url=weixiaoduo.com&autorun=1',
			$assets_url
		);

		$local_url = OnlineToolLinks::link_auditor_url( 'http://localhost:8910/' );
		$this->assertSame(
			'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource',
			$local_url
		);
		$this->assertStringNotContainsString( 'localhost', $local_url );
		$this->assertStringNotContainsString( 'url=', $local_url );
		$this->assertStringNotContainsString( 'autorun=1', $local_url );

		$summary = SlowResourceAudit::summarize();
		$this->assertStringStartsWith(
			'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource',
			(string) $summary['auditor_url']
		);
	}

	/**
	 * Email domain checker URL targets feimail.com/dns/ with domain+autorun=1; SMTP helper targets feimail.com/smtp/ with host+autorun=1.
	 */
	public function test_email_domain_checker_url_autofills_only_public_hosts(): void {
		$public_url = OnlineToolLinks::email_domain_checker_url( 'https://weixiaoduo.com/' );
		$this->assertSame(
			'https://feimail.com/dns/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=smtp&domain=weixiaoduo.com&autorun=1',
			$public_url
		);
		$this->assertSame( $public_url, OnlineToolLinks::feimail_dns_url( 'https://weixiaoduo.com/' ) );

		$smtp_url = OnlineToolLinks::feimail_smtp_url( 'https://smtp.weixiaoduo.com/' );
		$this->assertSame(
			'https://feimail.com/smtp/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=smtp&host=smtp.weixiaoduo.com&autorun=1',
			$smtp_url
		);

		$local_dns_url = OnlineToolLinks::email_domain_checker_url( 'http://localhost:8910/' );
		$this->assertSame(
			'https://feimail.com/dns/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=smtp',
			$local_dns_url
		);
		$this->assertStringNotContainsString( 'domain=', $local_dns_url );
		$this->assertStringNotContainsString( 'autorun=1', $local_dns_url );

		$ip_smtp_url = OnlineToolLinks::feimail_smtp_url( 'http://192.168.10.2/' );
		$this->assertSame(
			'https://feimail.com/smtp/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=smtp',
			$ip_smtp_url
		);
		$this->assertStringNotContainsString( 'host=', $ip_smtp_url );
		$this->assertStringNotContainsString( 'autorun=1', $ip_smtp_url );
	}

	/**
	 * WPCY checker, adminCDN lab, Cravatar site audit, and Modiqi curated tools build valid UTM + autofill links safely.
	 */
	public function test_ecosystem_checker_lab_avatar_and_modiqi_tools_urls(): void {
		$this->assertSame(
			'https://wpcy.com/checker?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=wporg&site=weixiaoduo.com',
			OnlineToolLinks::wpcy_checker_url( 'wporg', 'https://weixiaoduo.com/' )
		);
		$this->assertSame(
			'https://wpcy.com/checker?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=probes&site=weixiaoduo.com',
			OnlineToolLinks::wpcy_checker_url( 'probes', 'https://weixiaoduo.com/' )
		);
		$local_checker = OnlineToolLinks::wpcy_checker_url( 'probes', 'http://localhost:8910/' );
		$this->assertSame(
			'https://wpcy.com/checker?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=probes',
			$local_checker
		);
		$this->assertStringNotContainsString( 'site=', $local_checker );
		$this->assertStringNotContainsString( 'autorun=', $local_checker );

		$this->assertSame(
			'https://admincdn.com/lab/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=conflicts',
			OnlineToolLinks::admincdn_lab_url( 'conflicts' )
		);
		$this->assertSame(
			'https://cravatar.com/site-audit/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=avatar&url=weixiaoduo.com&autorun=1',
			OnlineToolLinks::cravatar_site_audit_url( 'https://weixiaoduo.com/' )
		);
		$local_cravatar = OnlineToolLinks::cravatar_site_audit_url( 'http://localhost:8910/' );
		$this->assertSame(
			'https://cravatar.com/site-audit/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=avatar',
			$local_cravatar
		);
		$this->assertStringNotContainsString( 'url=', $local_cravatar );
		$this->assertStringNotContainsString( 'autorun=', $local_cravatar );

		$this->assertSame(
			'https://tools.modiqi.com/tools/http-security?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=http_security&q=weixiaoduo.com&autorun=1',
			OnlineToolLinks::modiqi_tool_url( 'http-security', 'http_security', 'https://weixiaoduo.com/' )
		);
		$this->assertSame(
			'https://tools.modiqi.com/tools/sitemap?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=sitemap&q=weixiaoduo.com&autorun=1',
			OnlineToolLinks::modiqi_tool_url( 'sitemap', 'sitemap', 'https://weixiaoduo.com/' )
		);
		$this->assertSame(
			'https://tools.modiqi.com/tools/ai-crawlers?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=ai_crawlers&q=weixiaoduo.com&autorun=1',
			OnlineToolLinks::modiqi_tool_url( 'ai-crawlers', 'ai_crawlers', 'https://weixiaoduo.com/' )
		);
		$this->assertSame(
			'https://tools.modiqi.com/tools/wp-speed-fonts?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=conflicts&q=weixiaoduo.com&autorun=1',
			OnlineToolLinks::modiqi_tool_url( 'wp-speed-fonts', 'conflicts', 'https://weixiaoduo.com/' )
		);
		$local_modiqi = OnlineToolLinks::modiqi_tool_url( 'http-security', 'http_security', 'http://localhost:8910/' );
		$this->assertSame(
			'https://tools.modiqi.com/tools/http-security?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=http_security',
			$local_modiqi
		);
		$this->assertStringNotContainsString( 'q=', $local_modiqi );
		$this->assertStringNotContainsString( 'autorun=', $local_modiqi );

		$catalog = OnlineToolLinks::modiqi_tools_catalog( 'https://weixiaoduo.com/' );
		$this->assertCount( 4, $catalog );
		$this->assertSame( 'WordPress 速度与字体体检', $catalog[0]['title'] );
		$this->assertSame(
			'https://tools.modiqi.com/tools/wp-speed-fonts?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=modiqi_wp_speed_fonts&q=weixiaoduo.com&autorun=1',
			$catalog[0]['href']
		);
		$this->assertSame( 'DNS 与安全响应头检测', $catalog[1]['title'] );
		$this->assertSame(
			'https://tools.modiqi.com/tools/http-security?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=modiqi_http_security&q=weixiaoduo.com&autorun=1',
			$catalog[1]['href']
		);
		$this->assertSame( 'AI 爬虫与 llms.txt 检测', $catalog[2]['title'] );
		$this->assertSame(
			'https://tools.modiqi.com/tools/ai-crawlers?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=modiqi_ai_crawlers&q=weixiaoduo.com&autorun=1',
			$catalog[2]['href']
		);
		$this->assertSame( '莫蒂奇开放工具（70+ 站长与开发工具）', $catalog[3]['title'] );
		$this->assertSame(
			'https://tools.modiqi.com/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=modiqi_tools',
			$catalog[3]['href']
		);

		$local_catalog = OnlineToolLinks::modiqi_tools_catalog( 'http://localhost:8910/' );
		foreach ( $local_catalog as $entry ) {
			$this->assertStringNotContainsString( 'localhost', $entry['href'] );
			$this->assertStringNotContainsString( 'q=', $entry['href'] );
			$this->assertStringNotContainsString( 'url=', $entry['href'] );
			$this->assertStringNotContainsString( 'autorun=', $entry['href'] );
			$this->assertStringContainsString( 'utm_source=wpcy_plugin', $entry['href'] );
		}
	}

	/**
	 * Security tool URLs map all 4 SecurityIntel rows with security_audit UTM and fail closed on unknown IDs.
	 */
	public function test_security_tool_url_and_audit_footer_tools(): void {
		$php_branch = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		$this->assertSame(
			'https://data.wenpai.net/examples/eol.html?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=php_eol&q=' . rawurlencode( 'php ' . $php_branch ),
			OnlineToolLinks::security_tool_url( 'php_eol' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/eol.html?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=wp_eol&q=WordPress%207.2',
			OnlineToolLinks::security_tool_url( 'wp_eol', 'WordPress 7.2' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/wp-integrity.html?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=wp_integrity&q=index.php',
			OnlineToolLinks::security_tool_url( 'wp_integrity' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/wp-integrity.html?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=wp_integrity&q=wp-login.php',
			OnlineToolLinks::security_tool_url( 'wp_integrity', 'wp-login.php' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/pkg-vuln.html?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=pkg_vuln&q=WordPress',
			OnlineToolLinks::security_tool_url( 'pkg_vuln' )
		);
		$this->assertSame(
			'https://data.wenpai.net/examples/pkg-vuln.html?utm_source=wpcy_plugin&utm_medium=security_audit&utm_content=pkg_vuln&q=jwt-framework',
			OnlineToolLinks::security_tool_url( 'pkg_vuln', 'jwt-framework' )
		);
		$this->assertSame( '', OnlineToolLinks::security_tool_url( 'unknown_check' ) );

		$tools = OnlineToolLinks::audit_footer_tools( 'https://wenpai.org' );
		$this->assertCount( 3, $tools );
		$this->assertSame( '外链体检', $tools[0]['label'] );
		$this->assertStringContainsString( 'url=wenpai.org&autorun=1', $tools[0]['href'] );
		$this->assertSame( '发信域名检测', $tools[1]['label'] );
		$this->assertSame(
			'https://feimail.com/dns/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=smtp&domain=wenpai.org&autorun=1',
			$tools[1]['href']
		);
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
