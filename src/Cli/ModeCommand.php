<?php
/**
 * WP-CLI: `wp wpcy mode status|set|reset`
 *
 * Safe Mode escape hatch for inspecting or resetting `admin.ui_mode` from the shell.
 *
 * @package WenPai\ChinaYes\Cli
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Cli;

use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Config\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspect, set, or reset the WPCY operating mode (`standard` | `minimal` | `agent`).
 */
final class ModeCommand {

	/**
	 * Settings repository.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Constructor.
	 *
	 * @param Repository|null $repository Optional settings repository.
	 */
	public function __construct( ?Repository $repository = null ) {
		$this->repository = $repository instanceof Repository ? $repository : new Repository();
	}

	/**
	 * Show current effective operating mode and lock status.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return void
	 */
	public function status( $args, $assoc_args ): void {
		unset( $args, $assoc_args );
		StatusCommand::emit( $this->status_data() );
	}

	/**
	 * Switch operating mode (`standard`, `minimal`, or `agent`).
	 *
	 * ## OPTIONS
	 *
	 * <mode>
	 * : Target operating mode (`standard`, `minimal`, or `agent`).
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return int
	 */
	public function set( $args, $assoc_args ): int {
		unset( $assoc_args );
		$target = isset( $args[0] ) ? strtolower( trim( (string) $args[0] ) ) : '';
		$result = $this->set_mode( $target );
		StatusCommand::emit( $result );
		return ! empty( $result['ok'] ) ? 0 : 1;
	}

	/**
	 * Reset operating mode back to `standard` and clear any temporary Agent unlock.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Associative args.
	 * @return int
	 */
	public function reset( $args, $assoc_args ): int {
		unset( $args, $assoc_args );
		$result = $this->reset_mode();
		StatusCommand::emit( $result );
		return ! empty( $result['ok'] ) ? 0 : 1;
	}

	/**
	 * Structured mode status snapshot (used by CLI and unit tests).
	 *
	 * @return array<string, mixed>
	 */
	public function status_data(): array {
		$state = UiMode::resolve( $this->repository->all() );
		return array(
			'mode'                     => $state['mode'],
			'stored_mode'              => $state['stored_mode'],
			'source'                   => $state['source'],
			'hard_locked'              => $state['hard_locked'],
			'constant_locked'          => $state['constant_locked'],
			'soft_locked'              => $state['soft_locked'],
			'remaining_unlock_minutes' => $state['remaining_unlock_minutes'],
		);
	}

	/**
	 * Persist a new operating mode.
	 *
	 * @param string $mode Target mode slug.
	 * @return array<string, mixed>
	 */
	public function set_mode( string $mode ): array {
		if ( ! UiMode::is_valid_mode( $mode ) ) {
			return array(
				'ok'      => false,
				'code'    => 'WPCY_INVALID_MODE',
				'message' => '模式参数无效，仅支持 standard、minimal 或 agent。',
			);
		}
		if ( UiMode::is_constant_locked() ) {
			return array(
				'ok'      => false,
				'code'    => 'WPCY_MODE_CONSTANT_LOCKED',
				'message' => '当前站点已通过 wp-config.php 常量锁定运行模式，请先移除 WPCY_AGENT_LOCK 或 WPCY_UI_MODE 常量。',
			);
		}
		$this->repository->set( 'admin.ui_mode', $mode );
		if ( UiMode::MODE_AGENT !== $mode ) {
			UiMode::clear_temp_unlock();
		}
		return array(
			'ok'   => true,
			'mode' => $mode,
		);
	}

	/**
	 * Reset operating mode to `standard`.
	 *
	 * @return array<string, mixed>
	 */
	public function reset_mode(): array {
		if ( ! UiMode::reset_to_standard( $this->repository ) ) {
			return array(
				'ok'      => false,
				'code'    => 'WPCY_MODE_CONSTANT_LOCKED',
				'message' => '当前站点已通过 wp-config.php 常量锁定运行模式，无法通过选项重置。',
			);
		}
		return array(
			'ok'   => true,
			'mode' => UiMode::MODE_STANDARD,
		);
	}
}
