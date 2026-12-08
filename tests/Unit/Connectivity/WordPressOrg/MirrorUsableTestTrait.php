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

trait MirrorUsableTestTrait {

	/**
	 * Transient bag for the current test.
	 *
	 * @var array<string, mixed>
	 */
	private $transients = array();

	/**
	 * Canned wp_remote_get body.
	 *
	 * @var mixed
	 */
	private $canned;

	/**
	 * HTTP GET count.
	 *
	 * @var int
	 */
	private $http_calls = 0;

	/**
	 * Last GET URL.
	 *
	 * @var string
	 */
	private $last_url = '';

	/**
	 * Last GET args.
	 *
	 * @var array<string, mixed>
	 */
	private $last_args = array();

	/**
	 * Reset canned HTTP and transients.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		$this->transients = array();
		$this->canned     = array();
		$this->http_calls = 0;
		$this->last_url   = '';
		$this->last_args  = array();
	}

	/**
	 * Run one probe with a canned HTTP result.
	 *
	 * @param mixed $canned Response array or WP_Error.
	 */
	private function probe_with( $canned ): bool {
		$this->transients = array();
		$this->http_calls = 0;
		$this->canned     = $canned;

		return $this->new_probe()->is_usable();
	}

	/**
	 * Rewrite helper matching 3.x rewritten_url() (packages entitled).
	 *
	 * @param string $url Upstream URL.
	 */
	private function rewritten_url( string $url ): string {
		$this->transients[ Origins::STATE_KEY ] = 'up';
		$module                                 = $this->new_module( true );
		$module->filter_wordpress_org( false, array(), $url );

		return $module->last_request_url();
	}

	/**
	 * Fresh probe bound to this test's HTTP and transient bags.
	 */
	private function new_probe(): MirrorProbe {
		return new MirrorProbe(
			function ( $url, $args ) {
				++$this->http_calls;
				$this->last_url  = (string) $url;
				$this->last_args = is_array( $args ) ? $args : array();
				return $this->canned;
			},
			function ( $key ) {
				return $this->transients[ $key ] ?? false;
			},
			function ( $key, $value, $ttl = 0 ) {
				unset( $ttl );
				$this->transients[ $key ] = $value;
				return true;
			}
		);
	}

	/**
	 * Module with an injectable package-entitlement flag.
	 *
	 * @param bool $packages_allowed Whether install/language packages may rewrite.
	 */
	private function new_module( bool $packages_allowed ): WordPressOrgModule {
		return new WordPressOrgModule(
			$this->new_probe(),
			static function ( $url, $args ) {
				unset( $args );
				return $url;
			},
			static function () use ( $packages_allowed ) {
				return $packages_allowed;
			}
		);
	}
}
