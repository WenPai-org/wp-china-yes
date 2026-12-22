<?php
/**
 * Deterministic zero-PII demo fixture catalog for WPCY (DEMO-STD-2026-21).
 *
 * Generates realistic Chinese-station acceleration statistics, probe snapshots,
 * mirror/adminCDN/Cravatar settings, and multisite network policy states.
 *
 * @package WenPai\ChinaYes\Demo
 * @since   3.9.3
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Demo;


if ( ! defined( ABSPATH ) ) {
	exit;
}

use WenPai\ChinaYes\Config\Defaults;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Pure data catalog for empty, demo, error, and multisite states.
 */
final class DemoCatalog {

	/**
	 * Return complete deterministic fixture bundle for one target state.
	 *
	 * @param string $state One of empty|demo|error|multisite.
	 * @return array<string, mixed>
	 */
	public static function fixture_for_state( string $state ): array {
		switch ( $state ) {
			case 'empty':
				return self::empty_fixture();
			case 'error':
				return self::error_fixture();
			case 'multisite':
				return self::multisite_fixture();
			case 'demo':
			default:
				return self::demo_fixture();
		}
	}

	/**
	 * Build a summary map for _wpcy_demo_stats.
	 *
	 * @param string $state    State slug.
	 * @param int    $active   Active channel count.
	 * @param int    $latency  Average probe latency in ms.
	 * @param int    $rewrites Synthetic total rewrites.
	 * @return array<string, int|string>
	 */
	private static function summary( string $state, int $active, int $latency, int $rewrites ): array {
		return array(
			'state'          => $state,
			'active_count'   => $active,
			'avg_latency_ms' => $latency,
			'total_rewrites' => $rewrites,
		);
	}

	/**
	 * Empty state: all optional acceleration channels off, zero stats/events/probes.
	 *
	 * @return array<string, mixed>
	 */
	private static function empty_fixture(): array {
		$settings                                    = Defaults::settings();
		$settings['profile']                         = 'domestic';
		$settings['recovery_mode']                   = false;
		$settings['connectivity']['wordpress_org']   = 'off';
		$settings['connectivity']['public_assets']   = array(
			'items' => array(),
			'scope' => 'off',
		);
		$settings['connectivity']['avatar']          = 'off';
		$settings['connectivity']['heartbeat']       = 'off';
		$settings['connectivity']['dashboard_feeds'] = 'allow';
		$settings['connectivity']['icon_photos']['enabled'] = 'off';

		return array(
			'settings'    => $settings,
			'stats'       => array(),
			'events'      => array(),
			'diagnostics' => array(),
			'summary'     => self::summary( 'empty', 0, 0, 0 ),
		);
	}

	/**
	 * Demo state: healthy Chinese-station domestic acceleration with 7-day synthetic stats.
	 *
	 * @return array<string, mixed>
	 */
	private static function demo_fixture(): array {
		$settings                                    = Defaults::settings();
		$settings['profile']                         = 'domestic';
		$settings['profile_confirmed_at']            = '2026-12-20T08:00:00Z';
		$settings['recovery_mode']                   = false;
		$settings['connectivity']['wordpress_org']   = 'auto';
		$settings['connectivity']['public_assets']   = array(
			'items' => array( 'google_fonts', 'google_ajax', 'cdnjs', 'jsdelivr', 'emoji' ),
			'scope' => 'both',
		);
		$settings['connectivity']['avatar']          = 'cravatar_cn';
		$settings['connectivity']['heartbeat']       = 'on';
		$settings['connectivity']['dashboard_feeds'] = 'block';
		$settings['connectivity']['icon_photos']['enabled'] = 'on';

		return array(
			'settings'    => $settings,
			'stats'       => self::synthetic_stats( false ),
			'events'      => self::synthetic_events( false ),
			'diagnostics' => self::synthetic_probes( false ),
			'summary'     => self::summary( 'demo', 4, 34, 6420 ),
		);
	}

	/**
	 * Error state: recovery mode active with simulated mirror fallback and degraded probes.
	 *
	 * @return array<string, mixed>
	 */
	private static function error_fixture(): array {
		$bundle                              = self::demo_fixture();
		$bundle['settings']['recovery_mode'] = true;
		$bundle['stats']                     = self::synthetic_stats( true );
		$bundle['events']                    = self::synthetic_events( true );
		$bundle['diagnostics']               = self::synthetic_probes( true );
		$bundle['summary']                   = self::summary( 'error', 1, 1850, 1120 );
		return $bundle;
	}

	/**
	 * Multisite state: network policy defaults, 2 locked core keys, and optional subsite override.
	 *
	 * @return array<string, mixed>
	 */
	private static function multisite_fixture(): array {
		$bundle                         = self::demo_fixture();
		$network                        = $bundle['settings'];
		$network['allow_site_override'] = true;

		$bundle['network_settings'] = $network;
		$bundle['locked_keys']      = array( 'connectivity.wordpress_org', 'connectivity.public_assets.scope' );
		$bundle['hide_menu']        = false;
		$bundle['blog_2_overrides'] = array(
			'schema_version' => 2,
			'connectivity'   => array( 'avatar' => 'cravatar_global' ),
		);
		$summary                    = self::summary( 'multisite', 4, 34, 6420 );
		$summary['locked_keys']     = 2;
		$bundle['summary']          = $summary;
		return $bundle;
	}

	/**
	 * Build 7 days of deterministic UTC-day counter buckets matching Stats\Counters::NAMES.
	 *
	 * @param bool $degraded True to include mirror_fallbacks counts.
	 * @return array<string, array<string, int>>
	 */
	private static function synthetic_stats( bool $degraded ): array {
		$buckets = array();
		$series  = array( 610, 740, 825, 910, 1020, 1105, 1210 );
		$now     = time();
		$factor  = $degraded ? 0.25 : 1.0;

		foreach ( $series as $idx => $base ) {
			$day             = gmdate( 'Y-m-d', $now - ( ( 6 - $idx ) * 86400 ) );
			$buckets[ $day ] = array(
				'mirror_downloads'         => (int) round( ( 8 + $idx ) * $factor ),
				'mirror_bytes_saved'       => (int) round( ( 14500000 + ( $idx * 2200000 ) ) * $factor ),
				'assets_rewrites_admin'    => (int) round( $base * 0.45 * $factor ),
				'assets_rewrites_frontend' => (int) round( $base * 0.55 * $factor ),
				'avatar_rewrites_admin'    => (int) round( ( 42 + ( $idx * 5 ) ) * $factor ),
				'avatar_rewrites_frontend' => (int) round( ( 135 + ( $idx * 12 ) ) * $factor ),
				'heartbeat_saved'          => (int) round( ( 180 + ( $idx * 15 ) ) * $factor ),
				'dashboard_feeds_blocked'  => (int) round( ( 6 + $idx ) * $factor ),
				'outbound_blocked'         => 0,
				'mirror_fallbacks'         => $degraded ? ( 3 + $idx ) : 0,
			);
		}
		return $buckets;
	}

	/**
	 * Build deterministic Chinese-station event entries matching Stats\Events schema.
	 *
	 * @param bool $degraded True to emit fallback and recovery events.
	 * @return list<array<string, mixed>>
	 */
	private static function synthetic_events( bool $degraded ): array {
		$now   = gmdate( 'Y-m-d\TH:i:s\Z' );
		$prev  = gmdate( 'Y-m-d\TH:i:s\Z', time() - 3600 );
		$specs = $degraded
			? array(
				array( '01JDEMOERROR00000000000001', 'recovery_entered', $now, '已进入安全恢复模式', '镜像下载连续超时，已自动暂停改写并回退 WordPress.org 官方源。' ),
				array( '01JDEMOERROR00000000000002', 'mirror_fallback', $prev, 'WordPress.org 镜像自动回退', '节点 api.wenpai.net 响应超时（1850ms），已自动切换官方源完成更新检查。' ),
			)
			: array(
				array( '01JDEMOHEALTHY000000000001', 'update_check', $now, '国内镜像通道巡检正常', 'WordPress.org 镜像、adminCDN 与 Cravatar 节点延迟均低于 45ms。' ),
				array( '01JDEMOHEALTHY000000000002', 'profile_set', $prev, '已应用「国内站」推荐场景', '已开启核心镜像、前后台公共库加速与 Cravatar 中国节点。' ),
			);

		$rows = array();
		foreach ( $specs as $s ) {
			$rows[] = array(
				'id'     => $s[0],
				'type'   => $s[1],
				'at'     => $s[2],
				'title'  => $s[3],
				'detail' => $s[4],
			);
		}
		return $rows;
	}

	/**
	 * Build deterministic diagnostics probe snapshot matching Diagnostics\Checker::STORE_KEY.
	 *
	 * @param bool $degraded True to simulate slow/fallback mirror responses.
	 * @return list<array<string, mixed>>
	 */
	private static function synthetic_probes( bool $degraded ): array {
		$checked = gmdate( 'Y-m-d\TH:i:s\Z' );
		$specs   = $degraded
			? array(
				array( 'api.wenpai.net', 'fallback', 1850 ),
				array( 'downloads.wenpai.net', 'down', 0 ),
				array( 'cdnjs.admincdn.com', 'ok', 42 ),
				array( 'cravatar.com', 'ok', 36 ),
			)
			: array(
				array( 'api.wenpai.net', 'ok', 38 ),
				array( 'downloads.wenpai.net', 'ok', 41 ),
				array( 'cdnjs.admincdn.com', 'ok', 26 ),
				array( 'cravatar.com', 'ok', 31 ),
			);

		$rows = array();
		foreach ( $specs as $spec ) {
			$rows[] = array(
				'target'     => $spec[0],
				'result'     => $spec[1],
				'latency_ms' => $spec[2],
				'checked_at' => $checked,
			);
		}
		return $rows;
	}
}
