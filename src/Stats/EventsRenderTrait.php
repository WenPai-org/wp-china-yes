<?php
/**
 * Events template rendering, hydration, and recovery-mode helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Stats;

use WenPai\ChinaYes\Diagnostics\RouteGroups;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Events template rendering, hydration, and recovery-mode helpers.
 */
trait EventsRenderTrait {

	/**
	 * Title, detail, tone for `$type`, or null when the type is unknown.
	 *
	 * @param string               $type Event type.
	 * @param array<string, mixed> $vars Template variables.
	 * @return array{tone: string, title: string, detail: string}|null
	 */
	private function render( string $type, array $vars ) {
		$route    = $this->str( $vars, 'route' );
		$provider = $this->str( $vars, 'provider' );
		$minutes  = isset( $vars['minutes'] ) ? (string) (int) $vars['minutes'] : '0';
		$version  = $this->str( $vars, 'version' );
		$seconds  = $this->str( $vars, 'seconds' );
		$source   = $this->str( $vars, 'source_version' );
		$kept     = isset( $vars['kept'] ) ? (string) (int) $vars['kept'] : '0';
		$label    = $this->str( $vars, 'profile_label' );
		$profile  = $this->str( $vars, 'profile' );

		switch ( $type ) {
			case 'first_check':
				$ok    = isset( $vars['ok'] ) ? (int) $vars['ok'] : 0;
				$total = isset( $vars['total'] ) ? (int) $vars['total'] : 0;
				if ( $total > 0 && $ok === $total ) {
					$detail = sprintf(
						/* translators: %d: number of routes that passed. */
						__( '%d 条线路全部正常', 'wp-china-yes' ),
						$ok
					);
				} else {
					$detail = sprintf(
						/* translators: 1: ok count, 2: total routes. */
						__( '%1$d/%2$d 条线路正常', 'wp-china-yes' ),
						$ok,
						$total
					);
				}
				return array(
					'tone'   => 'ok',
					'title'  => __( '首次线路检查完成', 'wp-china-yes' ),
					'detail' => $detail,
				);

			case 'route_recovered':
				return array(
					'tone'   => 'ok',
					'title'  => sprintf(
						/* translators: %s: route group label. */
						__( '%s 恢复，已切回', 'wp-china-yes' ),
						$route
					),
					'detail' => sprintf(
						/* translators: 1: provider brand, 2: minutes offline. */
						__( '%1$s 中断 %2$s 分钟，期间走原始上游，访客不受影响', 'wp-china-yes' ),
						$provider,
						$minutes
					),
				);

			case 'mirror_fallback':
				return array(
					'tone'   => 'warn',
					'title'  => __( 'WordPress.org 镜像不可达，已回原始上游', 'wp-china-yes' ),
					'detail' => __( 'WenPai.org 镜像暂时不可达，每 1 分钟重试，恢复后自动切回', 'wp-china-yes' ),
				);

			case 'route_fallback':
				return array(
					'tone'   => 'warn',
					'title'  => sprintf(
						/* translators: %s: route group label. */
						__( '%s 不可达，已回原始上游', 'wp-china-yes' ),
						$route
					),
					'detail' => sprintf(
						/* translators: %s: provider brand. */
						__( '%s 暂时不可达，恢复后自动切回', 'wp-china-yes' ),
						$provider
					),
				);

			case 'route_down':
				return array(
					'tone'   => 'warn',
					'title'  => sprintf(
						/* translators: %s: route group label. */
						__( '%s 不可达', 'wp-china-yes' ),
						$route
					),
					'detail' => sprintf(
						/* translators: %s: provider brand. */
						__( '%s 暂时不可达，该项已暂停改写，恢复后自动继续', 'wp-china-yes' ),
						$provider
					),
				);

			case 'update_check':
				$via_mirror = ! empty( $vars['via_mirror'] );
				return array(
					'tone'   => $via_mirror ? 'ok' : 'neutral',
					'title'  => sprintf(
						/* translators: %s: WordPress version. */
						__( '完成 WordPress %s 更新检查', 'wp-china-yes' ),
						$version
					),
					'detail' => $via_mirror
						? sprintf(
							/* translators: %s: seconds with one decimal. */
							__( '经国内镜像，耗时 %s 秒', 'wp-china-yes' ),
							$seconds
						)
						: sprintf(
							/* translators: %s: seconds with one decimal. */
							__( '直连 WordPress.org，耗时 %s 秒', 'wp-china-yes' ),
							$seconds
						),
				);

			case 'migrated':
				return array(
					'tone'   => 'neutral',
					'title'  => sprintf(
						/* translators: %s: plugin version. */
						__( '插件更新到 %s', 'wp-china-yes' ),
						$version
					),
					'detail' => sprintf(
						/* translators: 1: source version, 2: kept setting count. */
						__( '从 %1$s 迁移 %2$s 项设置', 'wp-china-yes' ),
						$source,
						$kept
					),
				);

			case 'profile_set':
				$domestic = 'domestic' === $profile;
				return array(
					'tone'   => 'neutral',
					'title'  => sprintf(
						/* translators: %s: profile label. */
						__( '已按「%s」配置', 'wp-china-yes' ),
						$label
					),
					'detail' => $domestic
						? __( '更新走国内镜像，前端资源与头像走国内节点', 'wp-china-yes' )
						: __( '后台资源走国内可达源，更新直连 WordPress.org', 'wp-china-yes' ),
				);

			case 'recovery_entered':
				return array(
					'tone'   => 'warn',
					'title'  => __( '已进入恢复模式', 'wp-china-yes' ),
					'detail' => __( '全部 URL 改写与模块已停用', 'wp-china-yes' ),
				);

			case 'recovery_exited':
				return array(
					'tone'   => 'ok',
					'title'  => __( '已退出恢复模式', 'wp-china-yes' ),
					'detail' => __( '设置已恢复', 'wp-china-yes' ),
				);
		}

		return null;
	}

	/**
	 * Minutes from now back to the last non-ok event for `$group_id`.
	 *
	 * @param string $group_id RouteGroups id.
	 */
	private function minutes_since_non_ok( string $group_id ): int {
		$this->hydrate();
		$now = strtotime( (string) ( $this->now )() );
		if ( ! is_int( $now ) ) {
			return 0;
		}
		foreach ( $this->entries as $row ) {
			$type = isset( $row['type'] ) ? (string) $row['type'] : '';
			if ( ! in_array( $type, array( 'route_fallback', 'mirror_fallback', 'route_down' ), true ) ) {
				continue;
			}
			if ( isset( $row['group'] ) && $row['group'] !== $group_id ) {
				continue;
			}
			$at = isset( $row['at'] ) ? strtotime( (string) $row['at'] ) : false;
			if ( ! is_int( $at ) ) {
				return 0;
			}
			return max( 0, (int) floor( ( $now - $at ) / 60 ) );
		}

		return 0;
	}

	/**
	 * Load option into memory once.
	 */
	private function hydrate(): void {
		if ( $this->loaded ) {
			return;
		}
		$this->loaded = true;
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}
		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			return;
		}
		$list = isset( $raw['events'] ) && is_array( $raw['events'] ) ? $raw['events'] : $raw;
		$out  = array();
		foreach ( $list as $row ) {
			if ( is_array( $row ) && isset( $row['id'], $row['type'] ) ) {
				$out[] = $row;
			}
		}
		$this->entries = $out;
	}

	/**
	 * String var or empty.
	 *
	 * @param array<string, mixed> $vars Vars.
	 * @param string               $key  Key.
	 */
	private function str( array $vars, string $key ): string {
		return isset( $vars[ $key ] ) && is_scalar( $vars[ $key ] ) ? (string) $vars[ $key ] : '';
	}

	/**
	 * Whether recovery_mode is on.
	 */
	private function recovery_mode(): bool {
		if ( ! is_object( $this->config ) || ! method_exists( $this->config, 'get' ) ) {
			return false;
		}
		return (bool) $this->config->get( 'recovery_mode', false );
	}
}
