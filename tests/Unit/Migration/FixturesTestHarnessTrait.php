<?php
/**
 * Shared fixture loading and assertion harness for Migration fixture tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Migration;

use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Migration\Backup;
use WenPai\ChinaYes\Migration\LegacyReader;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;

/**
 * Fixture helpers shared by FixturesTest and FixturesMappingEdgeCasesTest.
 */
trait FixturesTestHarnessTrait {

	/**
	 * Fixture directory.
	 *
	 * @var string
	 */
	private $fixtures;

	/**
	 * Reset bags.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		OptionStore::reset();
		$this->fixtures = dirname( __DIR__, 2 ) . '/fixtures/legacy-options';
	}

	/**
	 * Decode one fixture file. Data portion is not modified.
	 *
	 * @param string $file Basename.
	 * @return array{wp_china_yes: array<string, mixed>, _fixture: array<string, mixed>}
	 */
	private function load_fixture( string $file ): array {
		$path = $this->fixtures . '/' . $file;
		$raw  = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$this->assertNotFalse( $raw, $file );
		$decoded = json_decode( $raw, true );
		$this->assertIsArray( $decoded );
		$this->assertArrayHasKey( 'wp_china_yes', $decoded );
		return $decoded;
	}

	/**
	 * Put the 3.x option into the matching bag.
	 *
	 * @param array<string, mixed> $loaded Fixture document.
	 */
	private function install_legacy( array $loaded ): void {
		$legacy = $loaded['wp_china_yes'];
		if ( $this->is_network( $loaded ) ) {
			OptionStore::$multisite                            = true;
			OptionStore::$site_options[ LegacyReader::OPTION ] = $legacy;
			return;
		}
		OptionStore::$options[ LegacyReader::OPTION ] = $legacy;
	}

	/**
	 * Network fixture?
	 *
	 * @param array<string, mixed> $loaded Fixture document.
	 */
	private function is_network( array $loaded ): bool {
		return isset( $loaded['_fixture']['scope'] ) && 'network' === $loaded['_fixture']['scope'];
	}

	/**
	 * Assert wp_china_yes is byte-identical to the fixture payload.
	 *
	 * @param array<string, mixed> $loaded Fixture document.
	 */
	private function assert_legacy_untouched( array $loaded ): void {
		$expected = $loaded['wp_china_yes'];
		if ( $this->is_network( $loaded ) ) {
			$this->assertSame( $expected, OptionStore::$site_options[ LegacyReader::OPTION ] );
			$this->assertArrayNotHasKey( LegacyReader::OPTION, OptionStore::$options );
			return;
		}
		$this->assertSame( $expected, OptionStore::$options[ LegacyReader::OPTION ] );
	}

	/**
	 * Stored 4.0 settings for this fixture's scope.
	 *
	 * @param array<string, mixed> $loaded Fixture document.
	 * @return array<string, mixed>|null
	 */
	private function stored_settings( array $loaded ) {
		if ( $this->is_network( $loaded ) ) {
			return OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] ?? null;
		}
		return OptionStore::$options[ Schema::SETTINGS ] ?? null;
	}

	/**
	 * Stored backup for this fixture's scope.
	 *
	 * @param array<string, mixed> $loaded Fixture document.
	 * @return array<string, mixed>
	 */
	private function stored_backup( array $loaded ): array {
		if ( $this->is_network( $loaded ) ) {
			$raw = OptionStore::$site_options[ Schema::MIGRATION_BACKUP ] ?? array();
		} else {
			$raw = OptionStore::$options[ Schema::MIGRATION_BACKUP ] ?? array();
		}
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Expected kept keys (spec §7.2).
	 *
	 * @param string $file Fixture basename.
	 * @return array<int, string>
	 */
	private function expected_kept( string $file ): array {
		switch ( $file ) {
			case 'single-3.6.2-01.json':
				return array( 'store', 'cravatar', 'windfonts', 'adblock' );
			case 'single-3.8-02.json':
				return array( 'store', 'cravatar', 'windfonts', 'adblock' );
			case 'single-3.9.3-03.json':
			case 'single-3.9-07-store-proxy.json':
			case 'single-3.9-08-admincdn-files-admin.json':
				return array( 'store', 'admincdn_public', 'admincdn_files', 'admincdn_dev', 'cravatar', 'windfonts', 'windfonts_list', 'adblock' );
			case 'multisite-3.7.1-04.json':
			case 'multisite-3.8-05.json':
			case 'multisite-3.8-06.json':
				return array( 'store', 'cravatar', 'windfonts', 'adblock' );
			default:
				return array();
		}
	}

	/**
	 * Expected ignored: unkept fixture keys plus explicit unknown tokens.
	 *
	 * @param string $file Fixture basename.
	 * @return array<int, string>
	 */
	private function expected_ignored( string $file ): array {
		$loaded = $this->load_fixture( $file );
		$keys   = array_keys( $loaded['wp_china_yes'] );
		$kept   = $this->expected_kept( $file );
		$out    = array();
		foreach ( $keys as $key ) {
			if ( ! in_array( $key, $kept, true ) ) {
				$out[] = $key;
			}
		}
		foreach ( $this->expected_ignored_tokens( $file ) as $token ) {
			if ( ! in_array( $token, $out, true ) ) {
				$out[] = $token;
			}
		}
		return $out;
	}

	/**
	 * Unknown admincdn tokens that must appear in ignored alongside the key.
	 *
	 * @param string $file Fixture basename.
	 * @return array<int, string>
	 */
	private function expected_ignored_tokens( string $file ): array {
		unset( $file );
		return array();
	}

	/**
	 * Modules and connectivity key sets equal the schema.
	 *
	 * @param array<string, mixed> $settings Sanitized 4.0 document.
	 */
	private function assert_modules_connectivity_keys_match_schema( array $settings ): void {
		$schema = Schema::definition( Schema::SETTINGS );
		$this->assertEqualsCanonicalizing(
			array_keys( $schema['properties']['modules']['properties'] ),
			array_keys( $settings['modules'] )
		);
		$this->assertEqualsCanonicalizing(
			array_keys( $schema['properties']['connectivity']['properties'] ),
			array_keys( $settings['connectivity'] )
		);
	}

	/**
	 * Mapped 4.0 values for each fixture (spec / closed M0).
	 *
	 * @param string               $file     Fixture basename.
	 * @param array<string, mixed> $settings Sanitized 4.0 document.
	 */
	private function assert_mapped_values( string $file, array $settings ): void {
		$connectivity = $settings['connectivity'];
		$modules      = $settings['modules'];

		switch ( $file ) {
			case 'single-3.6.2-01.json':
				$this->assertSame( 'off', $connectivity['wordpress_org'] );
				$this->assertSame( array(), $connectivity['public_assets']['items'] );
				$this->assertSame( 'both', $connectivity['public_assets']['scope'] );
				$this->assertSame( 'cravatar_cn', $connectivity['avatar'] );
				$this->assertSame( 'domestic', $settings['profile'] );
				$this->assertArrayNotHasKey( 'admin_assets', $settings );
				$this->assertFalse( $modules['windfonts'] );
				$this->assertFalse( $modules['notice_control'] );
				$this->assertArrayNotHasKey( 'allow_site_override', $settings );
				break;

			case 'single-3.8-02.json':
				$this->assertSame( 'off', $connectivity['wordpress_org'] );
				$this->assertSame( array(), $connectivity['public_assets']['items'] );
				$this->assertSame( 'both', $connectivity['public_assets']['scope'] );
				$this->assertSame( 'cravatar_cn', $connectivity['avatar'] );
				$this->assertSame( 'domestic', $settings['profile'] );
				$this->assertArrayNotHasKey( 'admin_assets', $settings );
				$this->assertTrue( $modules['windfonts'] );
				$this->assertFalse( $modules['notice_control'] );
				break;

			case 'single-3.9.3-03.json':
			case 'single-3.9-07-store-proxy.json':
				$this->assertSame( 'auto', $connectivity['wordpress_org'] );
				$this->assertSame( array(), $connectivity['public_assets']['items'] );
				$this->assertSame( 'both', $connectivity['public_assets']['scope'] );
				$this->assertSame( 'cravatar_cn', $connectivity['avatar'] );
				$this->assertSame( 'domestic', $settings['profile'] );
				$this->assertArrayNotHasKey( 'admin_assets', $settings );
				$this->assertTrue( $modules['windfonts'] );
				$this->assertTrue( $modules['notice_control'] );
				$fonts = $settings['integrations']['windfonts']['fonts'];
				$this->assertCount( 3, $fonts );
				$this->assertSame( 'wenfeng-albbpht', $fonts[0]['family'] );
				$this->assertSame( 'full', $fonts[0]['subset'] );
				$this->assertTrue( $fonts[0]['enable'] );
				$this->assertSame( 'wenfeng-syhtcjk', $fonts[1]['family'] );
				$this->assertFalse( $fonts[1]['enable'] );
				$this->assertSame( 'wenfeng-ibmps', $fonts[2]['family'] );
				$this->assertFalse( $fonts[2]['enable'] );
				break;

			case 'single-3.9-08-admincdn-files-admin.json':
				$this->assertSame( 'auto', $connectivity['wordpress_org'] );
				$this->assertSame( array(), $connectivity['public_assets']['items'] );
				$this->assertArrayNotHasKey( 'admin_assets', $settings );
				$this->assertSame( 'domestic', $settings['profile'] );
				break;

			case 'multisite-3.7.1-04.json':
			case 'multisite-3.8-05.json':
			case 'multisite-3.8-06.json':
				$this->assertSame( 'off', $connectivity['wordpress_org'] );
				$this->assertSame( array(), $connectivity['public_assets']['items'] );
				$this->assertSame( 'cravatar_cn', $connectivity['avatar'] );
				$this->assertFalse( $modules['windfonts'] );
				$this->assertFalse( $modules['notice_control'] );
				$this->assertTrue( $settings['allow_site_override'] );
				break;
		}
	}
}
