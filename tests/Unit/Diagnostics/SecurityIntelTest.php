<?php
/**
 * Unit tests for StaticApiClient dual-origin failover and SecurityIntel P0 checks.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

// phpcs:disable WordPress.WP.AlternativeFunctions -- isolated unit test fixtures under sys_get_temp_dir().
// phpcs:disable WordPress.PHP.NoSilencedErrors

namespace WenPai\ChinaYes\Tests\Unit\Diagnostics;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Diagnostics\SecurityIntel;
use WenPai\ChinaYes\Diagnostics\StaticApiClient;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

require_once __DIR__ . '/wp-diagnostics-stubs.php';

/**
 * Covers api.wpcy.com -> api.wpcy.net failover, EOL states, wp-integrity dual-hash, and k-Anonymity OSV.
 */
class SecurityIntelTest extends TestCase {

	/**
	 * Temporary directories created by tests.
	 *
	 * @var list<string>
	 */
	private array $temp_dirs = array();

	/**
	 * Reset transient/option store before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		OptionStore::reset();
		DiagnosticsStore::reset();
	}

	/**
	 * Clean up temporary test fixture files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ( array_reverse( $this->temp_dirs ) as $dir ) {
			$this->remove_temp_tree( $dir );
		}
		$this->temp_dirs = array();
		parent::tearDown();
	}

	/**
	 * StaticApiClient fails over from api.wpcy.com to api.wpcy.net and caches decoded shard.
	 */
	public function test_static_api_client_fails_over_to_fallback_origin(): void {
		$seen_urls = array();
		$transport = static function ( string $url ) use ( &$seen_urls ): array {
			$seen_urls[] = $url;
			if ( 0 === strpos( $url, 'https://api.wpcy.com/' ) ) {
				return array(
					'status' => 0,
					'body'   => '',
					'etag'   => '',
					'error'  => 'timeout',
				);
			}
			return array(
				'status' => 200,
				'body'   => '{"product":"php","cisa_kev_count":10,"wenpai_policy":{"minimum_supported_cycle":"8.1","recommended_cycle":"8.3"}}',
				'etag'   => '"v1-php"',
				'error'  => '',
			);
		};

		$client = new StaticApiClient( $transport );
		$first  = $client->get_shard( 'eol', 'products/php.json', false );
		$this->assertIsArray( $first );
		$this->assertSame( 'php', $first['product'] );
		$this->assertCount( 2, $seen_urls );
		$this->assertSame( 'https://api.wpcy.com/eol/v1/products/php.json', $seen_urls[0] );
		$this->assertSame( 'https://api.wpcy.net/eol/v1/products/php.json', $seen_urls[1] );

		// Second call hits local transient cache without outbound requests.
		$second = $client->get_shard( 'eol', 'products/php.json', false );
		$this->assertSame( $first, $second );
		$this->assertCount( 2, $seen_urls );
	}

	/**
	 * Full SecurityIntel run verifies EOL ok, wp-integrity CRLF squash match, and zero-privacy OSV hit.
	 */
	public function test_security_intel_evaluates_eol_integrity_and_k_anonymity_osv(): void {
		$root        = $this->make_temp_dir( 'wpcy-sec-root-' );
		$plugins_dir = $root . '/wp-content/plugins';
		$vendor_dir  = $plugins_dir . '/demo-plugin/vendor/composer';
		mkdir( $vendor_dir, 0777, true );

		// Create two WP core files: one exact LF match, one CRLF match via sha256_squash, one tampered.
		$exact_body  = "<?php\n// exact\n";
		$crlf_body   = "<?php\r\n// crlf\r\n";
		$tamper_body = "<?php\n// tampered\n";
		file_put_contents( $root . '/wp-load.php', $exact_body );
		file_put_contents( $root . '/wp-blog-header.php', $crlf_body );
		file_put_contents( $root . '/wp-login.php', $tamper_body );

		// Create a Composer installed.json containing a vulnerable package.
		$pkg_name = 'acme/vulnerable-lib';
		$pkg_hash = hash( 'sha256', $pkg_name );
		$pkg_pfx  = substr( $pkg_hash, 0, 2 );
		file_put_contents(
			$vendor_dir . '/installed.json',
			(string) json_encode(
				array(
					'packages'          => array(
						array(
							'name'    => $pkg_name,
							'version' => 'v3.2.8',
						),
						array(
							'name'    => 'squizlabs/php_codesniffer',
							'version' => '3.13.5',
						),
					),
					'dev-package-names' => array(
						'squizlabs/php_codesniffer',
					),
				)
			)
		);

		$routes = array(
			'/eol/v1/products/php.json'                   => array(
				'product'        => 'php',
				'cisa_kev_count' => 10,
				'wenpai_policy'  => array(
					'minimum_supported_cycle' => '8.1',
					'recommended_cycle'       => '8.3',
				),
			),
			'/eol/v1/products/wordpress.json'             => array(
				'product'        => 'wordpress',
				'cisa_kev_count' => 8,
				'wenpai_policy'  => array(
					'minimum_supported_cycle' => '6.4',
					'recommended_cycle'       => '6.7',
				),
			),
			'/wp-integrity/v1/index.json'                 => array(
				'core_versions' => array( '6.7.2' ),
			),
			'/wp-integrity/v1/core/6.7.2.json'            => array(
				'files' => array(
					'wp-load.php'        => array(
						'sha256'        => hash( 'sha256', $exact_body ),
						'sha256_squash' => hash( 'sha256', $exact_body ),
					),
					'wp-blog-header.php' => array(
						'sha256'        => hash( 'sha256', "<?php\n// crlf\n" ),
						'sha256_squash' => hash( 'sha256', "<?php\n// crlf\n" ),
					),
					'wp-login.php'       => array(
						'sha256'        => hash( 'sha256', "<?php\n// official\n" ),
						'sha256_squash' => hash( 'sha256', "<?php\n// official\n" ),
					),
				),
			),
			'/pkg-vuln/v1/index.json'                     => array(
				'active_prefixes' => array( $pkg_pfx ),
			),
			'/pkg-vuln/v1/prefixes/' . $pkg_pfx . '.json' => array(
				'packages' => array(
					$pkg_hash => array(
						'advisories' => array(
							array(
								'id'       => 'GHSA-demo-1234',
								'cve'      => 'CVE-2026-9999',
								'title'    => 'Remote code execution in acme/vulnerable-lib',
								'branches' => array(
									'3.2.x' => array(
										'versions' => array( '>=3.2.0', '<=3.2.10' ),
									),
								),
							),
						),
					),
				),
			),
		);

		$requested_urls = array();
		$transport      = static function ( string $url ) use ( $routes, &$requested_urls ): array {
			$requested_urls[] = $url;
			$path             = (string) parse_url( $url, PHP_URL_PATH );
			if ( isset( $routes[ $path ] ) ) {
				return array(
					'status' => 200,
					'body'   => (string) json_encode( $routes[ $path ] ),
					'etag'   => '"ok"',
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

		$intel = new SecurityIntel(
			new StaticApiClient( $transport ),
			'8.4.27',
			'6.7.2',
			$root,
			$plugins_dir
		);
		$snap  = $intel->run( true );

		$this->assertSame( 'wenpai_shuju', $snap['source'] );
		$this->assertCount( 4, $snap['items'] );

		$by_id = array();
		foreach ( $snap['items'] as $it ) {
			$by_id[ $it['id'] ] = $it;
		}
		$this->assertSame( 'ok', $by_id['php_eol']['state'] );
		$this->assertSame( 'ok', $by_id['wp_eol']['state'] );
		$this->assertSame( 'bad', $by_id['wp_integrity']['state'] );
		$this->assertStringContainsString( '1 处差异', $by_id['wp_integrity']['value'] );
		$this->assertSame( 'bad', $by_id['pkg_vuln']['state'] );
		$this->assertStringContainsString( '1 条安全通告', $by_id['pkg_vuln']['value'] );

		// Exactly 2 findings: tampered wp-login.php + CVE-2026-9999.
		$this->assertCount( 2, $snap['findings'] );
		$this->assertSame( 'wp_integrity', $snap['findings'][0]['category'] );
		$this->assertSame( 'wp-login.php', $snap['findings'][0]['target'] );
		$this->assertSame( 'pkg_vuln', $snap['findings'][1]['category'] );
		$this->assertStringContainsString( 'CVE-2026-9999', $snap['findings'][1]['summary'] );

		// Zero-privacy check: package name never appears in any outbound URL.
		foreach ( $requested_urls as $u ) {
			$this->assertStringNotContainsString( 'acme', $u );
			$this->assertStringNotContainsString( 'vulnerable-lib', $u );
		}
	}

	/**
	 * EOL warning and unsupported states trigger accurately against policy thresholds.
	 */
	public function test_eol_detects_warn_and_unsupported_versions(): void {
		$transport = static function ( string $url ): array {
			$path = (string) parse_url( $url, PHP_URL_PATH );
			if ( '/eol/v1/products/php.json' === $path ) {
				return array(
					'status' => 200,
					'body'   => '{"wenpai_policy":{"minimum_supported_cycle":"8.1","recommended_cycle":"8.3"}}',
					'etag'   => '',
					'error'  => '',
				);
			}
			if ( '/eol/v1/products/wordpress.json' === $path ) {
				return array(
					'status' => 200,
					'body'   => '{"wenpai_policy":{"minimum_supported_cycle":"6.4","recommended_cycle":"6.7"}}',
					'etag'   => '',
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

		$intel = new SecurityIntel( new StaticApiClient( $transport ), '7.4.33', '6.5.5', '', '' );
		$snap  = $intel->run( true );
		$by_id = array();
		foreach ( $snap['items'] as $it ) {
			$by_id[ $it['id'] ] = $it;
		}
		$this->assertSame( 'bad', $by_id['php_eol']['state'] );
		$this->assertSame( 'warn', $by_id['wp_eol']['state'] );
	}

	/**
	 * Semver advisory matcher handles compound constraints and rejects patched releases.
	 */
	public function test_advisory_version_matcher(): void {
		$adv = array(
			'branches' => array(
				'2.x' => array(
					'versions' => array( '>=2.0.0', '<2.4.3' ),
				),
			),
		);
		$this->assertTrue( SecurityIntel::advisory_affects_version( $adv, '2.4.2' ) );
		$this->assertFalse( SecurityIntel::advisory_affects_version( $adv, '2.4.3' ) );
		$this->assertFalse( SecurityIntel::advisory_affects_version( $adv, '1.9.9' ) );
	}

	/**
	 * Create an isolated temporary directory tracked for tearDown cleanup.
	 *
	 * @param string $prefix Directory name prefix.
	 */
	private function make_temp_dir( string $prefix ): string {
		$dir = sys_get_temp_dir() . '/' . $prefix . bin2hex( random_bytes( 6 ) );
		mkdir( $dir, 0777, true );
		$this->temp_dirs[] = $dir;
		return $dir;
	}

	/**
	 * Recursively remove a temporary directory under sys_get_temp_dir().
	 *
	 * @param string $dir Directory path.
	 */
	private function remove_temp_tree( string $dir ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$full = $dir . '/' . $item;
				if ( is_dir( $full ) ) {
					$this->remove_temp_tree( $full );
				} else {
					unlink( $full );
				}
			}
		}
		rmdir( $dir );
	}
}
