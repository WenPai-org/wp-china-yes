<?php
/**
 * In-memory stub state for Abilities and EcoServices unit tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Abilities;

/**
 * Mutable state container for isolated Abilities testsuite runs.
 */
final class AbilityStore {

	/**
	 * Registered WordPress actions.
	 *
	 * @var array<string, array<int, array<int, mixed>>>
	 */
	public static array $actions = array();

	/**
	 * Registered ability categories keyed by slug.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public static array $categories = array();

	/**
	 * Registered abilities keyed by ability name.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public static array $abilities = array();

	/**
	 * Whether the simulated user has manage_options.
	 *
	 * @var bool
	 */
	public static bool $is_admin = true;

	/**
	 * Reset all recorded hook and capability state.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$actions    = array();
		self::$categories = array();
		self::$abilities  = array();
		self::$is_admin   = true;
	}
}
