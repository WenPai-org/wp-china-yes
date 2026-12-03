<?php
/**
 * Overview tiles, quota summary, suggestions feed, quick tools, and WP Dashboard widget.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\MaintenanceModule;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Services\Catalog\PublicCatalog;

trait OverviewWidgetsToolsTrait {
	/**
	 * Build 5x2 icon-box items for Overview quick actions & reserved WenPai Toolbox slots.
	 *
	 * @param array<string, mixed> $wl      Resolved WhiteLabel state.
	 * @param string               $svc_url Services URL.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_quick_tools( array $wl, string $svc_url ): array {
		$maint_on    = MaintenanceModule::is_enabled();
		$maint_attrs = array(
			'data-wpcy-quick'       => 'toggle-maintenance',
			'data-wpcy-maint-state' => $maint_on ? '1' : '0',
		);
		if ( ! $maint_on ) {
			$maint_attrs['data-wenpai-confirm']         = __( '开启后，未登录的前台访客将看到 HTTP 503 维护提示；管理员登录、后台、REST API 与计划任务不受影响。确定现在开启？', 'wp-china-yes' );
			$maint_attrs['data-wenpai-confirm-title']   = __( '开启前台维护模式', 'wp-china-yes' );
			$maint_attrs['data-wenpai-confirm-ok']      = __( '立即开启', 'wp-china-yes' );
			$maint_attrs['data-wenpai-confirm-primary'] = '1';
		}

		$items = array(
			array(
				'label' => __( '刷新缓存', 'wp-china-yes' ),
				'icon'  => 'refresh',
				'attrs' => array( 'data-wpcy-quick' => 'flush-updates' ),
			),
			array(
				'label' => __( '重置回退', 'wp-china-yes' ),
				'icon'  => 'shield-check',
				'attrs' => array( 'data-wpcy-quick' => 'reset-fallback' ),
			),
			array(
				'label' => __( '可达自检', 'wp-china-yes' ),
				'icon'  => 'search',
				'attrs' => array( 'data-wpcy-quick' => 'scan-outbound' ),
			),
			array(
				'label' => __( '复制诊断', 'wp-china-yes' ),
				'icon'  => 'copy',
				'attrs' => array( 'data-wpcy-quick' => 'copy-report' ),
			),
			array(
				'label' => __( '清瞬态缓存', 'wp-china-yes' ),
				'icon'  => 'flash',
				'title' => __( '清理已过期的瞬态缓存并刷新对象缓存', 'wp-china-yes' ),
				'attrs' => array( 'data-wpcy-quick' => 'clear-transients' ),
			),
			array(
				'label' => $maint_on ? __( '维护中', 'wp-china-yes' ) : __( '维护模式', 'wp-china-yes' ),
				'icon'  => 'tools',
				'state' => $maint_on ? 'warn' : '',
				'title' => $maint_on
					? __( '前台维护模式已开启，点击关闭并恢复正常访问', 'wp-china-yes' )
					: __( '临时向前台访客展示维护提示，管理员后台不受影响', 'wp-china-yes' ),
				'attrs' => $maint_attrs,
			),
			array(
				'label' => __( '环境快照', 'wp-china-yes' ),
				'icon'  => 'server',
				'title' => __( '复制脱敏的 WordPress / PHP / 节点探测环境快照', 'wp-china-yes' ),
				'attrs' => array( 'data-wpcy-quick' => 'site-snapshot' ),
			),
			array(
				'label' => __( '国内化体检', 'wp-china-yes' ),
				'icon'  => 'shield-check',
				'title' => __( '查看国内化体检评分并一键修复优化项', 'wp-china-yes' ),
				'href'  => KitUi::page_url( 'wpcy-diagnose' ) . '#wpcy-audit',
			),
		);

		$extra     = array();
		$raw_tools = array();
		if ( function_exists( 'get_transient' ) ) {
			$catalog = get_transient( 'wpcy_catalog' );
			if ( is_array( $catalog ) && isset( $catalog['toolbox'] ) && is_array( $catalog['toolbox'] ) && array() !== $catalog['toolbox'] ) {
				$raw_tools = $catalog['toolbox'];
			}
		}
		if ( array() === $raw_tools ) {
			$pub = PublicCatalog::cached();
			if ( isset( $pub['toolbox'] ) && is_array( $pub['toolbox'] ) ) {
				$raw_tools = $pub['toolbox'];
			}
		}
		foreach ( $raw_tools as $tool ) {
			if ( is_array( $tool ) && ! empty( $tool['label'] ) ) {
				$extra[] = array(
					'label' => sanitize_text_field( (string) $tool['label'] ),
					'icon'  => ! empty( $tool['icon'] ) ? sanitize_key( (string) $tool['icon'] ) : 'sparkle',
					'href'  => ! empty( $tool['href'] ) ? esc_url_raw( (string) $tool['href'] ) : '',
				);
			}
		}
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_overview_toolbox_items', $extra );
			if ( is_array( $filtered ) ) {
				$extra = $filtered;
			}
		}

		$hide_eco  = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );
		$pad_cap   = $hide_eco ? 10 : 9;
		$max_extra = max( 0, $pad_cap - count( $items ) );
		foreach ( array_slice( $extra, 0, $max_extra ) as $slot ) {
			if ( is_array( $slot ) && ! empty( $slot['label'] ) ) {
				$items[] = $slot;
			}
		}

		for ( $cur = count( $items ); $cur < $pad_cap; ++$cur ) {
			$items[] = array(
				'label'  => __( '工具预留', 'wp-china-yes' ),
				'icon'   => 'add',
				'dashed' => true,
				'attrs'  => array( 'data-wpcy-quick' => 'reserved-slot' ),
			);
		}
		if ( count( $items ) < 10 && ! $hide_eco ) {
			$items[] = array(
				'label'  => __( '生态目录', 'wp-china-yes' ),
				'icon'   => 'link',
				'dashed' => true,
				'href'   => $svc_url,
			);
		}

		return array_slice( $items, 0, 10 );
	}

	/**
	 * Build the 5x2 (10-item) WenPai companion plugin launcher grid (`文派组件`).
	 *
	 * Installed & active plugins navigate straight to their settings screen;
	 * inactive or uninstalled plugins prompt via the native kit dialog with one-click
	 * navigation to activate/install plus an optional product page link.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_suite_components( array $settings ): array {
		$catalog     = ServiceCatalog::catalog();
		$reports     = ServiceCatalog::status_reports( $settings );
		$can_install = ! function_exists( 'current_user_can' ) || current_user_can( 'install_plugins' );
		$can_act     = ! function_exists( 'current_user_can' ) || current_user_can( 'activate_plugins' );
		$defs        = array(
			array(
				'svc'   => 'cravatar',
				'label' => __( '文派头像', 'wp-china-yes' ),
				'icon'  => 'user',
			),
			array(
				'svc'   => 'windfonts',
				'label' => __( '文派字库', 'wp-china-yes' ),
				'icon'  => 'feather',
			),
			array(
				'svc'   => 'storage',
				'label' => __( '文派智储', 'wp-china-yes' ),
				'icon'  => 'server',
			),
			array(
				'svc'   => 'slug',
				'label' => __( '文派素格', 'wp-china-yes' ),
				'icon'  => 'equalizer',
			),
			array(
				'svc'   => 'ai',
				'label' => __( '文派心思', 'wp-china-yes' ),
				'icon'  => 'sparkle',
			),
			array(
				'svc'   => 'wporg',
				'label' => __( '文派云桥', 'wp-china-yes' ),
				'icon'  => 'cloud',
			),
			array(
				'svc'   => 'noise',
				'label' => __( '文派评论', 'wp-china-yes' ),
				'icon'  => 'feedback',
			),
			array(
				'svc'   => 'converter',
				'label' => __( '文派译词', 'wp-china-yes' ),
				'icon'  => 'map',
			),
			array(
				'svc'   => 'motucloud',
				'label' => __( '墨图图库', 'wp-china-yes' ),
				'icon'  => 'image',
			),
			array(
				'svc'   => 'compliance',
				'label' => __( '文派备案', 'wp-china-yes' ),
				'icon'  => 'shield-check',
			),
		);

		$items = array();
		foreach ( $defs as $def ) {
			$svc_id = $def['svc'];
			if ( ! isset( $catalog[ $svc_id ] ) ) {
				continue;
			}
			$spec   = $catalog[ $svc_id ];
			$report = isset( $reports[ $svc_id ] ) ? $reports[ $svc_id ] : array();
			$pstate = ServiceCatalog::detect_companion_plugin( $spec['plugin_file'], $spec['plugin_slug'] );

			if ( $pstate['active'] ) {
				$settings_href = ! empty( $report['action_url'] )
					? $report['action_url']
					: ConflictDetector::resolve_companion_admin_url( $spec['plugin_slug'], $spec['plugin_file'] );
				$items[]       = array(
					'label' => $def['label'],
					'icon'  => $def['icon'],
					'state' => 'ok',
					'href'  => $settings_href,
					'title' => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 已启用，点击进入设置', 'wp-china-yes' ), $spec['plugin_name'] ),
					'attrs' => array(
						'data-wpcy-suite-slug'  => $spec['plugin_slug'],
						'data-wpcy-suite-state' => 'active',
					),
				);
			} elseif ( $pstate['installed'] ) {
				if ( $can_act ) {
					$items[] = array(
						'label' => $def['label'],
						'icon'  => $def['icon'],
						'state' => 'warn',
						'title' => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 已安装未启用，点击一键启用', 'wp-china-yes' ), $spec['plugin_name'] ),
						'attrs' => array(
							'data-wpcy-suite-slug'         => $spec['plugin_slug'],
							'data-wpcy-suite-state'        => 'installed',
							'data-wpcy-provision-slug'     => $spec['plugin_slug'],
							'data-wpcy-provision-name'     => $spec['plugin_name'],
							'data-wenpai-confirm-title'    => sprintf( /* translators: %s: companion plugin full name */ __( '启用%s', 'wp-china-yes' ), $spec['plugin_name'] ),
							'data-wenpai-confirm'          => $spec['plugin_pitch'],
							'data-wenpai-confirm-ok'       => __( '立即启用', 'wp-china-yes' ),
							'data-wenpai-confirm-cancel'   => __( '取消', 'wp-china-yes' ),
							'data-wenpai-confirm-primary'  => '1',
							'data-wenpai-confirm-more-label' => __( '组件主页', 'wp-china-yes' ),
							'data-wenpai-confirm-more-url' => $spec['plugin_url'],
						),
					);
				} else {
					$items[] = array(
						'label' => $def['label'],
						'icon'  => $def['icon'],
						'state' => 'warn',
						'href'  => KitUi::page_url( 'wpcy-services', false, array( 'service' => $svc_id ) ),
						'title' => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 已安装未启用', 'wp-china-yes' ), $spec['plugin_name'] ),
						'attrs' => array(
							'data-wpcy-suite-slug'  => $spec['plugin_slug'],
							'data-wpcy-suite-state' => 'installed',
						),
					);
				}
			} elseif ( $can_install && $can_act && ConflictDetector::is_companion_installable( $spec['plugin_slug'] ) ) {
				$items[] = array(
					'label' => $def['label'],
					'icon'  => $def['icon'],
					'title' => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 未安装，点击一键安装并启用', 'wp-china-yes' ), $spec['plugin_name'] ),
					'attrs' => array(
						'data-wpcy-suite-slug'           => $spec['plugin_slug'],
						'data-wpcy-suite-state'          => 'missing',
						'data-wpcy-provision-slug'       => $spec['plugin_slug'],
						'data-wpcy-provision-name'       => $spec['plugin_name'],
						'data-wenpai-confirm-title'      => sprintf( /* translators: %s: companion plugin full name */ __( '安装%s', 'wp-china-yes' ), $spec['plugin_name'] ),
						'data-wenpai-confirm'            => $spec['plugin_pitch'],
						'data-wenpai-confirm-ok'         => __( '一键安装并启用', 'wp-china-yes' ),
						'data-wenpai-confirm-cancel'     => __( '取消', 'wp-china-yes' ),
						'data-wenpai-confirm-primary'    => '1',
						'data-wenpai-confirm-more-label' => __( '组件主页', 'wp-china-yes' ),
						'data-wenpai-confirm-more-url'   => $spec['plugin_url'],
					),
				);
			} else {
				$detail_href = KitUi::page_url( 'wpcy-services', false, array( 'service' => $svc_id ) );
				$items[]     = array(
					'label' => $def['label'],
					'icon'  => $def['icon'],
					'href'  => $detail_href,
					'title' => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 查看组件详情与获取方式', 'wp-china-yes' ), $spec['plugin_name'] ),
					'attrs' => array(
						'data-wpcy-suite-slug'           => $spec['plugin_slug'],
						'data-wpcy-suite-state'          => 'missing',
						'data-wenpai-confirm-title'      => $spec['plugin_name'],
						'data-wenpai-confirm'            => $spec['plugin_pitch'],
						'data-wenpai-confirm-ok'         => __( '查看详情', 'wp-china-yes' ),
						'data-wenpai-confirm-cancel'     => __( '取消', 'wp-china-yes' ),
						'data-wenpai-confirm-primary'    => '1',
						'data-wenpai-confirm-more-label' => __( '组件主页', 'wp-china-yes' ),
						'data-wenpai-confirm-more-url'   => $spec['plugin_url'],
					),
				);
			}
		}

		return $items;
	}
}
