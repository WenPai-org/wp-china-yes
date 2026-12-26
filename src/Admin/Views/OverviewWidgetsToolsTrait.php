<?php
/**
 * Overview tiles, quota summary, suggestions feed, quick tools, and WP Dashboard widget.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Services\Catalog\PublicCatalog;

trait OverviewWidgetsToolsTrait {
	/**
	 * Build 5x2 icon-box items for Overview quick apps & WenPai Shuju shortcuts.
	 *
	 * Low-level site maintenance actions live in Diagnose -> `section=tools`.
	 *
	 * @param array<string, mixed> $wl      Resolved WhiteLabel state.
	 * @param string               $svc_url Services URL.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_quick_tools( array $wl, string $svc_url ): array {
		$hide_eco = ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] );
		$apps_url = KitUi::page_url( 'wpcy-services', false, array( 'section' => 'apps' ) );
		$diag_url = static function ( string $section ): string {
			return KitUi::page_url( 'wpcy-diagnose', false, array( 'section' => $section ) );
		};
		$items    = array(
			array(
				'label' => __( '安全自检', 'wp-china-yes' ),
				'icon'  => 'shield-check',
				'title' => __( '运行时 PHP 周期、核心完整性与依赖漏洞离线自检', 'wp-china-yes' ),
				'href'  => $diag_url( 'security' ),
			),
			array(
				'label' => __( '国内化体检', 'wp-china-yes' ),
				'icon'  => 'check',
				'title' => __( '查看国内化体检评分并自动修复优化项', 'wp-china-yes' ),
				'href'  => $diag_url( 'audit' ) . '#wpcy-audit',
			),
			array(
				'label' => __( '连通测速', 'wp-china-yes' ),
				'icon'  => 'flash',
				'title' => __( '服务器出站与浏览器双端节点测速', 'wp-china-yes' ),
				'href'  => $diag_url( 'network' ),
			),
			array(
				'label' => __( '冲突检测', 'wp-china-yes' ),
				'icon'  => 'plug',
				'title' => __( '排查同类加速插件冲突与生态组件协同状态', 'wp-china-yes' ),
				'href'  => $diag_url( 'env' ),
			),
			array(
				'label' => __( '常用工具', 'wp-china-yes' ),
				'icon'  => 'tools',
				'title' => __( '刷新缓存、清理瞬态、前台维护模式与脱敏环境快照', 'wp-china-yes' ),
				'href'  => $diag_url( 'tools' ),
			),
		);

		$extra     = array();
		$raw_tools = array();
		if ( ! $hide_eco && empty( $wl['enabled'] ) ) {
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

		$shuju_apps = array();
		if ( ! $hide_eco && empty( $wl['enabled'] ) ) {
			$shuju_apps = array(
				array(
					'label'     => __( '外链体检', 'wp-china-yes' ),
					'icon'      => 'link',
					'icon_html' => BrandIcons::ui_svg( 'admincdn', 'wpcy-brand-svg wpcy-brand-svg--grid' ),
					'title'     => __( 'adminCDN 外部慢资源与阻断排查工具', 'wp-china-yes' ),
					'href'      => 'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=overview',
					'target'    => '_blank',
				),
				array(
					'label'     => __( '数聚 API', 'wp-china-yes' ),
					'icon'      => 'server',
					'icon_html' => BrandIcons::ui_svg( 'wenpai', 'wpcy-brand-svg wpcy-brand-svg--grid' ),
					'title'     => __( '文派数聚开源静态镜像与 WordPress 开放数据接口', 'wp-china-yes' ),
					'href'      => 'https://data.wenpai.net/?utm_source=wpcy_plugin&utm_medium=overview',
					'target'    => '_blank',
				),
				array(
					'label'  => __( '中文沙箱', 'wp-china-yes' ),
					'icon'   => 'layout',
					'title'  => __( '浏览器内在线体验 WordPress 中文沙箱', 'wp-china-yes' ),
					'href'   => 'https://play.wenpai.net/?utm_source=wpcy_plugin&utm_medium=overview',
					'target' => '_blank',
				),
				array(
					'label'     => __( '矢量图标', 'wp-china-yes' ),
					'icon'      => 'sparkle',
					'icon_html' => BrandIcons::ui_svg( 'motucloud', 'wpcy-brand-svg wpcy-brand-svg--grid' ),
					'title'     => __( '墨图爱可免费开源矢量图标检索与 SVG 复制', 'wp-china-yes' ),
					'href'      => 'https://icons.motucloud.com/?utm_source=wpcy_plugin&utm_medium=overview',
					'target'    => '_blank',
				),
			);
		}

		$pad_cap    = $hide_eco ? 10 : 9;
		$candidates = array_merge( $extra, $shuju_apps );
		$max_extra  = max( 0, $pad_cap - count( $items ) );
		foreach ( array_slice( $candidates, 0, $max_extra ) as $slot ) {
			if ( is_array( $slot ) && ! empty( $slot['label'] ) ) {
				$items[] = $slot;
			}
		}

		if ( count( $items ) < 10 && ! $hide_eco ) {
			$items[] = array(
				'label'  => __( '全部应用', 'wp-china-yes' ),
				'icon'   => 'add',
				'dashed' => true,
				'title'  => ! empty( $wl['enabled'] ) ? __( '查看全部站点扩展应用与工具', 'wp-china-yes' ) : __( '查看全部文派数聚轻便应用与云端小工具', 'wp-china-yes' ),
				'href'   => '' !== $apps_url ? $apps_url : $svc_url,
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
		$wl          = \WenPai\ChinaYes\Admin\WhiteLabel::resolve( $settings );
		$wl_on       = ! empty( $wl['enabled'] );
		$catalog     = ServiceCatalog::catalog( $wl_on );
		$reports     = ServiceCatalog::status_reports( $settings );
		$can_install = ! function_exists( 'current_user_can' ) || current_user_can( 'install_plugins' );
		$can_act     = ! function_exists( 'current_user_can' ) || current_user_can( 'activate_plugins' );
		$defs        = array(
			array(
				'svc'   => 'wporg',
				'label' => $wl_on ? __( '更新通道', 'wp-china-yes' ) : __( '文派云桥', 'wp-china-yes' ), // wenpai-lint-disable-line copy-hard-bans.
				'icon'  => 'cloud',
			),
			array(
				'svc'   => 'ai',
				'label' => $wl_on ? __( '智能助手', 'wp-china-yes' ) : __( '文派心思', 'wp-china-yes' ),
				'icon'  => 'wpmind',
			),
			array(
				'svc'   => 'storage',
				'label' => $wl_on ? __( '对象存储', 'wp-china-yes' ) : __( '文派智储', 'wp-china-yes' ),
				'icon'  => 'server',
			),
			array(
				'svc'   => 'windfonts',
				'label' => $wl_on ? __( '中文字库', 'wp-china-yes' ) : __( '文派字库', 'wp-china-yes' ),
				'icon'  => 'feather',
			),
			array(
				'svc'   => 'bisheng',
				'label' => $wl_on ? __( '页面编辑', 'wp-china-yes' ) : __( '笔笙编辑器', 'wp-china-yes' ),
				'icon'  => 'bisheng',
			),
			array(
				'svc'   => 'wpbee',
				'label' => $wl_on ? __( '运维连接', 'wp-china-yes' ) : __( '文派小蜜蜂', 'wp-china-yes' ),
				'icon'  => 'wpbee',
			),
			array(
				'svc'   => 'wpcaptcha',
				'label' => $wl_on ? __( '人机验证', 'wp-china-yes' ) : __( '文派验证', 'wp-china-yes' ),
				'icon'  => 'shield-check',
			),
			array(
				'svc'   => 'wpmultisite',
				'label' => $wl_on ? __( '多站点管理', 'wp-china-yes' ) : __( '文派多站点', 'wp-china-yes' ),
				'icon'  => 'layout',
			),
			array(
				'svc'   => 'cravatar',
				'label' => $wl_on ? __( '头像管理', 'wp-china-yes' ) : __( '文派头像', 'wp-china-yes' ),
				'icon'  => 'user',
			),
			array(
				'svc'   => 'motucloud',
				'label' => $wl_on ? __( '图库素材', 'wp-china-yes' ) : __( '文派图库', 'wp-china-yes' ),
				'icon'  => 'image',
			),
		);

		$items = array();
		foreach ( $defs as $def ) {
			$svc_id = $def['svc'];
			if ( ! isset( $catalog[ $svc_id ] ) ) {
				continue;
			}
			$spec      = $catalog[ $svc_id ];
			$brand_key = (string) ( $spec['brand_icon'] ?? $spec['plugin_slug'] ?? $svc_id );
			$brand_svg = BrandIcons::ui_svg( $brand_key, 'wpcy-brand-svg wpcy-brand-svg--grid' );
			$report    = isset( $reports[ $svc_id ] ) ? $reports[ $svc_id ] : array();
			$pstate    = ServiceCatalog::detect_companion_plugin( $spec['plugin_file'], $spec['plugin_slug'] );

			if ( $pstate['active'] ) {
				$settings_href = ! empty( $report['action_url'] )
					? $report['action_url']
					: ConflictDetector::resolve_companion_admin_url( $spec['plugin_slug'], $spec['plugin_file'] );
				$items[]       = array(
					'label'     => $def['label'],
					'icon'      => $def['icon'],
					'icon_html' => $brand_svg,
					'href'      => $settings_href,
					'title'     => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 已启用，点击进入设置', 'wp-china-yes' ), $spec['plugin_name'] ),
					'attrs'     => array(
						'data-wpcy-suite-slug'  => $spec['plugin_slug'],
						'data-wpcy-suite-state' => 'active',
					),
				);
			} elseif ( $pstate['installed'] ) {
				if ( $can_act ) {
					$items[] = array(
						'label'     => $def['label'],
						'icon'      => $def['icon'],
						'icon_html' => $brand_svg,
						'state'     => 'warn',
						'title'     => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 已安装未启用，点击启用', 'wp-china-yes' ), $spec['plugin_name'] ),
						'attrs'     => array(
							'data-wpcy-suite-slug'         => $spec['plugin_slug'],
							'data-wpcy-suite-state'        => 'installed',
							'data-wpcy-provision-slug'     => $spec['plugin_slug'],
							'data-wpcy-provision-name'     => $spec['plugin_name'],
							'data-wenpai-confirm-title'    => sprintf( /* translators: %s: companion plugin full name */ __( '启用%s', 'wp-china-yes' ), $spec['plugin_name'] ),
							'data-wenpai-confirm'          => $spec['plugin_pitch'],
							'data-wenpai-confirm-ok'       => __( '启用', 'wp-china-yes' ),
							'data-wenpai-confirm-cancel'   => __( '取消', 'wp-china-yes' ),
							'data-wenpai-confirm-primary'  => '1',
							'data-wenpai-confirm-more-label' => __( '组件主页', 'wp-china-yes' ),
							'data-wenpai-confirm-more-url' => $spec['plugin_url'],
						),
					);
				} else {
					$items[] = array(
						'label'     => $def['label'],
						'icon'      => $def['icon'],
						'icon_html' => $brand_svg,
						'state'     => 'warn',
						'href'      => KitUi::page_url( 'wpcy-services', false, array( 'service' => $svc_id ) ),
						'title'     => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 已安装未启用', 'wp-china-yes' ), $spec['plugin_name'] ),
						'attrs'     => array(
							'data-wpcy-suite-slug'  => $spec['plugin_slug'],
							'data-wpcy-suite-state' => 'installed',
						),
					);
				}
			} elseif ( $can_install && $can_act && ConflictDetector::is_companion_installable( $spec['plugin_slug'] ) ) {
				$items[] = array(
					'label'     => $def['label'],
					'icon'      => $def['icon'],
					'icon_html' => $brand_svg,
					'title'     => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 未安装，点击安装并启用', 'wp-china-yes' ), $spec['plugin_name'] ),
					'attrs'     => array(
						'data-wpcy-suite-slug'           => $spec['plugin_slug'],
						'data-wpcy-suite-state'          => 'missing',
						'data-wpcy-provision-slug'       => $spec['plugin_slug'],
						'data-wpcy-provision-name'       => $spec['plugin_name'],
						'data-wenpai-confirm-title'      => sprintf( /* translators: %s: companion plugin full name */ __( '安装%s', 'wp-china-yes' ), $spec['plugin_name'] ),
						'data-wenpai-confirm'            => $spec['plugin_pitch'],
						'data-wenpai-confirm-ok'         => __( '安装并启用', 'wp-china-yes' ),
						'data-wenpai-confirm-cancel'     => __( '取消', 'wp-china-yes' ),
						'data-wenpai-confirm-primary'    => '1',
						'data-wenpai-confirm-more-label' => __( '组件主页', 'wp-china-yes' ),
						'data-wenpai-confirm-more-url'   => $spec['plugin_url'],
					),
				);
			} else {
				$detail_href = KitUi::page_url( 'wpcy-services', false, array( 'service' => $svc_id ) );
				$items[]     = array(
					'label'     => $def['label'],
					'icon'      => $def['icon'],
					'icon_html' => $brand_svg,
					'href'      => $detail_href,
					'title'     => sprintf( /* translators: %s: companion plugin full name */ __( '%s · 查看组件详情与获取方式', 'wp-china-yes' ), $spec['plugin_name'] ),
					'attrs'     => array(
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
