<?php
/**
 * Shared test harness for ValidatorTest suites.
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Config;

use WenPai\ChinaYes\Config\Validator;

trait ValidatorTestTrait {

	/**
	 * Subject under test.
	 *
	 * @var Validator
	 */
	private $validator;

	/**
	 * Create a fresh Validator.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		$this->validator = new Validator();
	}

	/**
	 * Whether a warning was recorded for $path or a child of it.
	 *
	 * @param string $path Warning path.
	 * @return bool
	 */
	private function has_warning_path( string $path ): bool {
		foreach ( $this->validator->warnings() as $warning ) {
			if ( $warning['path'] === $path || 0 === strpos( $warning['path'], $path ) ) {
				return true;
			}
		}
		return false;
	}
}
