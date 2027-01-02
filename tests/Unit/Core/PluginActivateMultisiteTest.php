<?php
/**
 * Plugin::activate() respects $network_wide on multisite and restores blog on failure.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Core;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Core\Plugin;

/**
 * Separate-process tests verifying multisite single-site vs network-wide activation.
 */
class PluginActivateMultisiteTest extends TestCase {

	/**
	 * Load stubs and configure a multisite network.
	 *
	 * @param bool  $multisite Multisite flag.
	 * @param int[] $sites     Site ids.
	 * @return void
	 */
	private function network( bool $multisite, array $sites ): void {
		require_once __DIR__ . '/wp-deactivate-stubs.php';
		DeactivateStore::$multisite            = $multisite;
		DeactivateStore::$sites                = $sites;
		DeactivateStore::$blog                 = 1;
		DeactivateStore::$stack                = array();
		DeactivateStore::$cleared              = array();
		DeactivateStore::$get_sites_calls      = array();
		DeactivateStore::$throw_on_blog        = 0;
		DeactivateStore::$blog_options         = array();
		DeactivateStore::$throw_option_on_blog = 0;
	}

	/**
	 * Single-site activation inside a multisite network writes installed_at on current blog only.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_multisite_single_site_activation_writes_current_site_only(): void {
		$this->network( true, array( 1, 2, 3 ) );
		DeactivateStore::$blog = 2;

		Plugin::activate( false );

		$this->assertSame( array(), DeactivateStore::$get_sites_calls );
		$this->assertSame( 2, DeactivateStore::$blog );
		$this->assertArrayNotHasKey( 1, DeactivateStore::$blog_options );
		$this->assertArrayHasKey( 'wpcy_installed_at', DeactivateStore::$blog_options[2] );
		$this->assertArrayNotHasKey( 3, DeactivateStore::$blog_options );
	}

	/**
	 * Network-wide activation queries all sites (number => 0) and writes installed_at on every site.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_multisite_network_wide_activation_walks_all_sites(): void {
		$this->network( true, array( 1, 2, 3 ) );

		Plugin::activate( true );

		$this->assertSame(
			array(
				array(
					'fields' => 'ids',
					'number' => 0,
				),
			),
			DeactivateStore::$get_sites_calls
		);
		$this->assertSame( 1, DeactivateStore::$blog );
		$this->assertSame( array(), DeactivateStore::$stack );
		foreach ( array( 1, 2, 3 ) as $blog_id ) {
			$this->assertArrayHasKey( 'wpcy_installed_at', DeactivateStore::$blog_options[ $blog_id ] ?? array(), 'blog ' . $blog_id );
		}
	}

	/**
	 * Exception during network-wide activation still runs restore_current_blog().
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_multisite_network_wide_activation_restores_blog_when_write_throws(): void {
		$this->network( true, array( 1, 2, 3 ) );
		DeactivateStore::$throw_option_on_blog = 2;

		$thrown = null;
		try {
			Plugin::activate( true );
		} catch ( \RuntimeException $e ) {
			$thrown = $e;
		}

		$this->assertInstanceOf( \RuntimeException::class, $thrown );
		$this->assertSame( 1, DeactivateStore::$blog );
		$this->assertSame( array(), DeactivateStore::$stack );
		$this->assertArrayHasKey( 'wpcy_installed_at', DeactivateStore::$blog_options[1] ?? array() );
	}
}
