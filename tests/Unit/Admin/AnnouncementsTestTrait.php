<?php
/**
 * Shared setup and fixture helpers for Announcements PHPUnit tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Admin;

use WenPai\ChinaYes\Admin\Announcements\AnnouncementsModule;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Rest\RestError;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WenPai\ChinaYes\Tests\Unit\Support\LegacyFixtureKey;

/**
 * Shared setup and fixture helpers for Announcements PHPUnit tests.
 */
trait AnnouncementsTestTrait {

	/**
	 * Reset bags.
	 *
	 * @return void
	 */
	protected function setUp(): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- PHPUnit TestCase lifecycle hook.
		parent::setUp();
		AdminStore::reset();
		OptionStore::reset();
		RestError::reset();
	}

	/**
	 * Ids in the visible payload.
	 *
	 * @param AnnouncementsModule $module Module.
	 * @return list<string>
	 */
	private function visible_ids( AnnouncementsModule $module ): array {
		$ids = array();
		foreach ( $module->payload()['items'] as $item ) {
			$ids[] = $item['id'];
		}
		return $ids;
	}

	/**
	 * Unsigned sample used by existing tests.
	 *
	 * @param string $generated Generated-at stamp.
	 * @return array<string, mixed>
	 */
	private function unsigned_document( string $generated = '2026-09-11T12:00:00Z' ): array {
		return array(
			'generated_at' => $generated,
			'items'        => array(
				array(
					'id'           => 'ok-https',
					'source'       => 'wptea',
					'title'        => 'HTTPS',
					'url'          => 'https://wptea.com/ok',
					'summary'      => 'yes',
					'published_at' => '2026-09-03T08:00:00Z',
				),
			),
		);
	}

	/**
	 * Fixture path.
	 */
	private function fixture(): string {
		return dirname( __DIR__, 2 ) . '/fixtures/announcements/sample.json';
	}

	/**
	 * Module pointed at the sample fixture.
	 */
	private function module_from_fixture(): AnnouncementsModule {
		return new AnnouncementsModule( new Repository(), $this->fixture(), null, LegacyFixtureKey::verifier() );
	}
}
