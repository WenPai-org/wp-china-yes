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
use WenPai\ChinaYes\Diagnostics\FleetDetector;
use WenPai\ChinaYes\Services\Catalog\PublicCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview tiles, quota summary, suggestions feed, quick tools, and WP Dashboard widget.
 */
final class OverviewWidgets {
	use OverviewWidgetsToolsTrait;


	/**
	 * Build 4 channel cells for `Wenpai_Admin_UI::stat_hub()`.
	 *
	 * @param string                    $mirror        WP.org mirror mode.
	 * @param string                    $scope         Public assets scope.
	 * @param string                    $avatar        Avatar mode.
	 * @param bool                      $locale_follow Locale separation enabled.
	 * @param bool                      $noise_on      Heartbeat/feed noise reduction enabled.
	 * @param array<string, mixed>|null $wporg_probe   Cached WP.org probe.
	 * @param array<string, mixed>|null $pub_probe     Cached adminCDN probe.
	 * @param array<string, mixed>|null $ava_probe     Cached Cravatar probe.
	 * @param array<string, mixed>      $wl            Optional resolved white-label state.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_channel_cells( string $mirror, string $scope, string $avatar, bool $locale_follow, bool $noise_on, ?array $wporg_probe, ?array $pub_probe, ?array $ava_probe, array $wl = array() ): array {
		$wporg_res  = is_array( $wporg_probe ) && isset( $wporg_probe['result'] ) ? (string) $wporg_probe['result'] : '';
		$pub_res    = is_array( $pub_probe ) && isset( $pub_probe['result'] ) ? (string) $pub_probe['result'] : '';
		$ava_res    = is_array( $ava_probe ) && isset( $ava_probe['result'] ) ? (string) $ava_probe['result'] : '';
		$wporg_warn = 'fallback' === $wporg_res || 'down' === $wporg_res;
		$pub_warn   = 'fallback' === $pub_res || 'down' === $pub_res;
		$ava_warn   = 'fallback' === $ava_res || 'down' === $ava_res;
		$wl_on      = ! empty( $wl['enabled'] );

		$wporg_ok_label = __( '国内自建加速源已接管', 'wp-china-yes' );
		$pub_ok_map     = $wl_on
			? array(
				'both'     => __( '静态资源前后台已加速', 'wp-china-yes' ),
				'admin'    => __( '静态资源仅后台已加速', 'wp-china-yes' ),
				'frontend' => __( '静态资源仅前台已加速', 'wp-china-yes' ),
			)
			: array(
				'both'     => __( '萌芽加速前后台已启用', 'wp-china-yes' ),
				'admin'    => __( '萌芽加速仅后台已启用', 'wp-china-yes' ),
				'frontend' => __( '萌芽加速仅前台已启用', 'wp-china-yes' ),
			);
		$pub_ok_label   = $pub_ok_map[ $scope ] ?? $pub_ok_map['both'];
		if ( $wl_on ) {
			$ava_ok_label = 'cravatar_global' === $avatar
				? __( '公共头像国际节点已启用', 'wp-china-yes' )
				: __( '公共头像中国节点已启用', 'wp-china-yes' );
		} else {
			$ava_ok_label = 'cravatar_global' === $avatar
				? __( '初认头像国际节点已启用', 'wp-china-yes' )
				: __( '初认头像中国节点已启用', 'wp-china-yes' );
		}
		$wpavatar_on = ConflictDetector::is_companion_active( 'wpavatar' );

		if ( $locale_follow && $noise_on ) {
			$locale_val = $wl_on ? __( '前后台语言已分离 · 已减噪', 'wp-china-yes' ) : __( '译笺前后台语言已分离 · 已减噪', 'wp-china-yes' );
		} elseif ( $locale_follow ) {
			$locale_val = $wl_on ? __( '前后台语言已分离', 'wp-china-yes' ) : __( '译笺前后台语言已分离', 'wp-china-yes' );
		} elseif ( $noise_on ) {
			$locale_val = __( '后台通知与心跳已减噪', 'wp-china-yes' );
		} else {
			$locale_val = __( '默认设置', 'wp-china-yes' );
		}

		return array(
			array(
				'label'       => __( 'WP.org 更新镜像', 'wp-china-yes' ),
				'value'       => 'off' === $mirror ? __( '直连官方源', 'wp-china-yes' ) : ( $wporg_warn ? __( '探测波动 · 已自动回退', 'wp-china-yes' ) : $wporg_ok_label ),
				'tone'        => $wporg_warn ? 'warn' : '',
				'attrs'       => array( 'data-wpcy-channel' => 'wporg' ),
				'value_attrs' => array(
					'data-wpcy-channel-val' => 'wporg',
					'data-wpcy-ok-label'    => 'off' === $mirror ? __( '直连官方源', 'wp-china-yes' ) : $wporg_ok_label,
				),
			),
			array(
				'label'       => __( '公共静态资源', 'wp-china-yes' ),
				'value'       => 'off' === $scope ? __( '未启用', 'wp-china-yes' ) : ( $pub_warn ? __( '探测波动 · 已自动回退', 'wp-china-yes' ) : $pub_ok_label ),
				'tone'        => $pub_warn ? 'warn' : '',
				'attrs'       => array( 'data-wpcy-channel' => 'admincdn' ),
				'value_attrs' => array(
					'data-wpcy-channel-val' => 'admincdn',
					'data-wpcy-ok-label'    => 'off' === $scope ? __( '未启用', 'wp-china-yes' ) : $pub_ok_label,
				),
			),
			array(
				'label'       => __( '系统内置头像', 'wp-china-yes' ),
				'value'       => $wpavatar_on
					? ( $wl_on ? __( '独立头像插件已接管', 'wp-china-yes' ) : __( '初认头像加速源已接管', 'wp-china-yes' ) )
					: ( 'off' === $avatar ? __( '原始 Gravatar', 'wp-china-yes' ) : ( $ava_warn ? __( '探测波动 · 已自动回退', 'wp-china-yes' ) : $ava_ok_label ) ),
				'tone'        => ( ! $wpavatar_on && $ava_warn ) ? 'warn' : '',
				'attrs'       => array( 'data-wpcy-channel' => 'cravatar' ),
				'value_attrs' => $wpavatar_on
					? array(
						'data-wpcy-channel-val' => 'cravatar',
						'data-wpcy-takeover'    => '1',
					)
					: array(
						'data-wpcy-channel-val' => 'cravatar',
						'data-wpcy-ok-label'    => 'off' === $avatar ? __( '原始 Gravatar', 'wp-china-yes' ) : $ava_ok_label,
					),
			),
			array(
				'label' => __( '后台减噪与语言', 'wp-china-yes' ),
				'value' => $locale_val,
			),
		);
	}

	/**
	 * Build one `Wenpai_Admin_UI::metric_tiles` item from a cached probe row.
	 *
	 * @param string                    $id      Tile key (`wporg`, `cravatar`, `admincdn`).
	 * @param string                    $label   Display label.
	 * @param string                    $badge   Optional free badge (`免费`).
	 * @param string                    $sub_ok  Healthy subtitle.
	 * @param array<string, mixed>|null $probe   Cached target row or null.
	 * @return array<string, mixed>
	 */
	public static function overview_metric_tile( string $id, string $label, string $badge, string $sub_ok, ?array $probe ): array {
		$ms   = is_array( $probe ) && isset( $probe['latency_ms'] ) && is_numeric( $probe['latency_ms'] ) ? (int) $probe['latency_ms'] : null;
		$res  = is_array( $probe ) && isset( $probe['result'] ) ? (string) $probe['result'] : '';
		$warn = 'fallback' === $res || 'down' === $res;
		$val  = null !== $ms ? (string) $ms : '—';
		$unit = null !== $ms ? 'ms' : '';
		$sub  = 'down' === $res
			? __( '探测超时 · 已自动回退', 'wp-china-yes' )
			: ( $warn ? __( '已自动回退', 'wp-china-yes' ) : $sub_ok );

		return array(
			'label'       => $label,
			'badge'       => $badge,
			'value'       => $val,
			'unit'        => $unit,
			'sub'         => $sub,
			'tone'        => $warn ? 'warn' : '',
			'attrs'       => array( 'data-wpcy-tile' => $id ),
			'value_attrs' => array( 'data-wpcy-tile-val' => $id ),
			'sub_attrs'   => array( 'data-wpcy-tile-sub' => $id ),
		);
	}

	/**
	 * Build model-agnostic scrollable service quota items (cloud-overridable via `wpcy_catalog` transient
	 * and extensible by companion plugins via the `wpcy_quota_items` filter).
	 *
	 * @param string               $svc_url  Services directory URL.
	 * @param array<string, mixed> $settings Current settings snapshot.
	 * @param bool                 $is_bound Whether the site is currently bound to WenPai Cloud.
	 * @param array<string, mixed> $wl       Optional resolved white-label state.
	 * @return array<int, array<string, mixed>>
	 */
	public static function overview_quota_items( string $svc_url, array $settings = array(), bool $is_bound = false, array $wl = array() ): array {
		$wl_on = ! empty( $wl['enabled'] );
		$items = null;
		if ( ! $wl_on && function_exists( 'get_transient' ) ) {
			$catalog = get_transient( 'wpcy_catalog' );
			if ( is_array( $catalog ) && isset( $catalog['quotas'] ) && is_array( $catalog['quotas'] ) && array() !== $catalog['quotas'] ) {
				$items = $catalog['quotas'];
			}
		}
		if ( ! $wl_on && null === $items ) {
			$pub = PublicCatalog::cached();
			if ( isset( $pub['quotas'] ) && is_array( $pub['quotas'] ) && array() !== $pub['quotas'] ) {
				$items = $pub['quotas'];
			}
		}

		if ( null === $items ) {
			$items = array(
				array(
					'id'           => 'admincdn',
					'name'         => $wl_on ? __( '公共静态资源加速', 'wp-china-yes' ) : __( 'adminCDN 静态资源加速', 'wp-china-yes' ),
					'usage'        => $is_bound ? __( '等待同步用量', 'wp-china-yes' ) : __( '未同步实时额度', 'wp-china-yes' ),
					'note'         => __( '公共节点免费可用，绑定站点后可同步实时用量', 'wp-china-yes' ),
					'action_label' => __( '查看说明', 'wp-china-yes' ),
					'action_url'   => $svc_url,
				),
				array(
					'id'           => 'wpfonts',
					'name'         => $wl_on ? __( '网页字体分片服务', 'wp-china-yes' ) : __( 'Windfonts 字体分片服务', 'wp-china-yes' ),
					'usage'        => __( '按扩展插件同步', 'wp-china-yes' ),
					'note'         => $wl_on ? __( '启用字体扩展后在此汇总消耗', 'wp-china-yes' ) : __( '启用文风字体后在此汇总消耗', 'wp-china-yes' ),
					'action_label' => __( '浏览目录', 'wp-china-yes' ),
					'action_url'   => $svc_url,
				),
				array(
					'id'           => 'wpmind',
					'name'         => $wl_on ? __( 'AI 接口服务', 'wp-china-yes' ) : __( '文派心思 AI 接口服务', 'wp-china-yes' ),
					'usage'        => $is_bound ? __( '按调用额度计量', 'wp-china-yes' ) : __( '未连接计量账户', 'wp-china-yes' ),
					'note'         => __( '支持自有密钥或站点绑定额度', 'wp-china-yes' ),
					'action_label' => __( '服务目录', 'wp-china-yes' ),
					'action_url'   => $svc_url,
				),
				array(
					'id'    => 'motucloud',
					'name'  => $wl_on ? __( '媒体与对象存储同步', 'wp-china-yes' ) : __( '墨图图库与智储同步', 'wp-china-yes' ),
					'usage' => __( '当前不限额', 'wp-china-yes' ),
				),
				array(
					'id'    => 'cravatar',
					'name'  => $wl_on ? __( '公共头像与更新镜像', 'wp-china-yes' ) : __( 'Cravatar 头像与 WP.org 镜像', 'wp-china-yes' ),
					'usage' => __( '免费提供', 'wp-china-yes' ),
				),
			);
		}

		if ( function_exists( 'apply_filters' ) ) {
			$context  = array(
				'services_url' => $svc_url,
				'settings'     => $settings,
				'bound'        => $is_bound,
			);
			$filtered = apply_filters( 'wpcy_quota_items', $items, $context );
			if ( is_array( $filtered ) ) {
				$items = $filtered;
			}
		}

		return self::sanitize_quota_items( $items );
	}

	/**
	 * Render Overview quota list HTML with deterministic `data-wpcy-quota-id` attributes on each row
	 * so client-side quota sync matches reliably regardless of localized or white-label service labels.
	 *
	 * @param string               $svc_url  Services directory URL.
	 * @param array<string, mixed> $settings Current settings snapshot.
	 * @param bool                 $is_bound Whether the site is currently bound to WenPai Cloud.
	 * @param array<string, mixed> $wl       Optional resolved white-label state.
	 * @return string
	 */
	public static function overview_quota_list_html( string $svc_url, array $settings = array(), bool $is_bound = false, array $wl = array() ): string {
		$items = self::overview_quota_items( $svc_url, $settings, $is_bound, $wl );
		if ( count( $items ) > 1 ) {
			$indexed = array();
			foreach ( $items as $i => $row ) {
				$row['_idx'] = $i;
				$indexed[]   = $row;
			}
			usort(
				$indexed,
				static function ( array $a, array $b ): int {
					$pa = isset( $a['percent'] ) ? (int) $a['percent'] : -1;
					$pb = isset( $b['percent'] ) ? (int) $b['percent'] : -1;
					if ( $pa !== $pb ) {
						return $pb <=> $pa;
					}
					return (int) $a['_idx'] <=> (int) $b['_idx'];
				}
			);
			$items = $indexed;
		}

		$html = \Wenpai_Admin_UI::quota_list_html(
			array(
				'attrs'     => array( 'data-wpcy-quotas' => '1' ),
				'auto_sort' => false,
				'items'     => $items,
			)
		);

		$idx = 0;
		return (string) preg_replace_callback(
			'/<li\b([^>]*class="[^"]*wenpai-quota-item[^"]*"[^>]*)>/',
			static function ( array $m ) use ( $items, &$idx ): string {
				$row = $items[ $idx ] ?? null;
				++$idx;
				if ( ! is_array( $row ) || empty( $row['id'] ) || ! is_string( $row['id'] ) ) {
					return $m[0];
				}
				return '<li' . $m[1] . ' data-wpcy-quota-id="' . esc_attr( $row['id'] ) . '">';
			},
			$html
		);
	}

	/**
	 * Normalize and sanitize quota items returned by `wpcy_quota_items` filters.
	 *
	 * @param array<int|string, mixed> $raw Raw quota rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sanitize_quota_items( array $raw ): array {
		$legacy_names  = array(
			'文风中文字体分片服务' => __( 'Windfonts 字体分片服务', 'wp-china-yes' ),
			'心思 AI 接口服务' => __( '文派心思 AI 接口服务', 'wp-china-yes' ),
		);
		$legacy_usages = array(
			'基础免费额度生效中' => __( '免费额度生效中', 'wp-china-yes' ),
		);
		$clean         = array();
		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$name = isset( $entry['name'] ) ? sanitize_text_field( (string) $entry['name'] ) : '';
			if ( '' === $name ) {
				continue;
			}
			if ( isset( $legacy_names[ $name ] ) ) {
				$name = $legacy_names[ $name ];
			}
			$usage = isset( $entry['usage'] ) ? sanitize_text_field( (string) $entry['usage'] ) : '';
			if ( isset( $legacy_usages[ $usage ] ) ) {
				$usage = $legacy_usages[ $usage ];
			}
			$row = array(
				'name'  => $name,
				'usage' => $usage,
			);
			if ( isset( $entry['id'] ) && is_string( $entry['id'] ) && '' !== $entry['id'] ) {
				$row['id'] = sanitize_key( $entry['id'] );
			}
			if ( array_key_exists( 'percent', $entry ) && null !== $entry['percent'] && '' !== (string) $entry['percent'] && is_numeric( $entry['percent'] ) ) {
				$row['percent'] = max( 0, min( 100, (int) round( (float) $entry['percent'] ) ) );
			}
			if ( isset( $entry['tone'] ) && is_string( $entry['tone'] ) && '' !== $entry['tone'] ) {
				$row['tone'] = sanitize_key( $entry['tone'] );
			}
			if ( isset( $entry['note'] ) && is_string( $entry['note'] ) && '' !== $entry['note'] ) {
				$row['note'] = sanitize_text_field( $entry['note'] );
			}
			if ( isset( $entry['action_label'] ) && is_string( $entry['action_label'] ) && '' !== $entry['action_label'] ) {
				$row['action_label'] = sanitize_text_field( $entry['action_label'] );
			}
			if ( isset( $entry['action_url'] ) && is_string( $entry['action_url'] ) && '' !== $entry['action_url'] ) {
				$row['action_url'] = esc_url_raw( $entry['action_url'] );
			}
			$clean[] = $row;
		}
		return $clean;
	}

	/**
	 * Build `Wenpai_Admin_UI::ad_slot` args.
	 *
	 * Overview never renders a close button (`dismissible => false`):
	 * - Default (White-Label off): WenPai cloud-configurable spotlight carousel.
	 * - White-Label on: agencies either customize this card for their own client service/renewal/hosting
	 *   promotion, or explicitly turn on `promo_hidden` inside White-Label settings (`null` -> right card expands).
	 *
	 * @param array<string, mixed> $wl      Resolved WhiteLabel state.
	 * @param string               $svc_url Services URL.
	 * @return array<string, mixed>|null
	 */
	public static function overview_ad_slot_args( array $wl, string $svc_url ): ?array {
		if ( ! empty( $wl['enabled'] ) ) {
			if ( ! empty( $wl['promo_hidden'] ) ) {
				return null;
			}
			$agency_name = ! empty( $wl['brand_name'] ) ? (string) $wl['brand_name'] : __( '站点运维团队', 'wp-china-yes' );
			$support_url = ! empty( $wl['feedback_url'] ) ? (string) $wl['feedback_url'] : ( ! empty( $wl['help_url'] ) ? (string) $wl['help_url'] : '' );
			$cta_url     = ! empty( $wl['promo_cta_url'] ) ? (string) $wl['promo_cta_url'] : $support_url;
			$cta_label   = '' !== $cta_url
				? ( ! empty( $wl['promo_cta_label'] ) ? (string) $wl['promo_cta_label'] : __( '联系运维支持 ↗', 'wp-china-yes' ) )
				: '';
			$card_title  = ! empty( $wl['brand_name'] )
				? sprintf( /* translators: %s: agency brand name */ __( '%s · 专属服务', 'wp-china-yes' ), $agency_name )
				: __( '技术支持与维护', 'wp-china-yes' );
			$badge       = ! empty( $wl['promo_badge'] ) ? (string) $wl['promo_badge'] : __( '专属服务', 'wp-china-yes' );
			$headline    = ! empty( $wl['promo_title'] )
				? (string) $wl['promo_title']
				: sprintf( /* translators: %s: agency brand name */ __( '本站加速与日常维护由 %s 提供支持', 'wp-china-yes' ), $agency_name );
			$desc        = ! empty( $wl['promo_desc'] )
				? (string) $wl['promo_desc']
				: __( '日常核心更新、国内镜像加速与连通巡检均已配置就绪，如需续费、定制或运维协助可直接联系我们。', 'wp-china-yes' );

			return array(
				'dismissible' => false,
				'title'       => $card_title,
				'slides'      => array(
					array(
						'badge'      => $badge,
						'sub'        => $agency_name,
						'title'      => $headline,
						'desc'       => $desc,
						'pills'      => array( __( '工作时间响应', 'wp-china-yes' ), __( '专属支持', 'wp-china-yes' ) ),
						'foot_meta'  => $agency_name,
						'cta_label'  => $cta_label,
						'cta_url'    => $cta_url,
						'cta_target' => '_blank',
					),
				),
			);
		}

		if ( empty( $wl['hide_links'] ) && empty( $wl['promo_hidden'] ) && ! FleetDetector::is_promo_dismissed() ) {
			$fleet_args = self::fleet_ad_slot_args( FleetDetector::detect() );
			if ( null !== $fleet_args ) {
				return $fleet_args;
			}
		}

		if ( function_exists( 'get_transient' ) ) {
			$catalog = get_transient( 'wpcy_catalog' );
			if ( is_array( $catalog ) && isset( $catalog['promos'] ) && is_array( $catalog['promos'] ) && array() !== $catalog['promos'] ) {
				return array(
					'dismissible' => false,
					'title'       => __( '精选推荐', 'wp-china-yes' ),
					'slides'      => $catalog['promos'],
				);
			}
		}

		$pub = PublicCatalog::cached();
		if ( isset( $pub['promos'] ) && is_array( $pub['promos'] ) && array() !== $pub['promos'] ) {
			return array(
				'dismissible' => false,
				'title'       => __( '精选推荐', 'wp-china-yes' ),
				'slides'      => $pub['promos'],
			);
		}

		$wl_detail_url = KitUi::page_url( 'wpcy-features', false, array( 'module' => 'whitelabel' ) );
		$licenses_url  = KitUi::page_url( 'wpcy-licenses' );
		return array(
			'dismissible' => false,
			'title'       => __( '精选推荐', 'wp-china-yes' ),
			'slides'      => array(
				array(
					'badge'     => __( '商业授权', 'wp-china-yes' ),
					'sub'       => __( '建站代理商方案', 'wp-china-yes' ),
					'title'     => __( '客户交付站点？启用全套白标', 'wp-china-yes' ),
					'desc'      => __( '替换为你的团队名称与工单入口；本推荐位可改为你的主机续费或运维服务入口，也可在白标设置中关闭。', 'wp-china-yes' ),
					'pills'     => array( __( '自有品牌交付', 'wp-china-yes' ), __( '代理商自用推荐位', 'wp-china-yes' ) ),
					'foot_meta' => __( '官方推荐 · 白标可自用', 'wp-china-yes' ),
					'cta_label' => __( '了解白标方案 →', 'wp-china-yes' ),
					'cta_url'   => $wl_detail_url,
				),
				array(
					'badge'     => __( '生态加速', 'wp-china-yes' ),
					'sub'       => __( '前端体验升级', 'wp-china-yes' ),
					'title'     => __( '文风商用中文字体 · 边缘动态分片加速', 'wp-china-yes' ),
					'desc'      => __( '精选免版权顾虑中文网页字库，国内多线按需切片，首屏不阻塞。', 'wp-china-yes' ),
					'pills'     => array( __( '免费商用字库', 'wp-china-yes' ), __( '边缘动态分片', 'wp-china-yes' ) ),
					'foot_meta' => __( '生态精选', 'wp-china-yes' ),
					'cta_label' => __( '浏览生态目录 →', 'wp-china-yes' ),
					'cta_url'   => $svc_url,
				),
				array(
					'badge'     => __( '站点通行证', 'wp-china-yes' ),
					'sub'       => __( '免费跨站协同', 'wp-china-yes' ),
					'title'     => __( '关联文派通行证，免费同步多插件初始额度', 'wp-china-yes' ),
					'desc'      => __( '一站式同步静态资源加速、中文字体与 AI 扩展额度，并开启节点异常回退通知。', 'wp-china-yes' ),
					'pills'     => array( __( '免费绑定', 'wp-china-yes' ), __( '跨站额度同步', 'wp-china-yes' ) ),
					'foot_meta' => __( '官方服务 · 免费开通', 'wp-china-yes' ),
					'cta_label' => __( '绑定站点', 'wp-china-yes' ),
					'cta_url'   => $licenses_url,
				),
			),
		);
	}

	/**
	 * Build a tailored Overview promo card when multi-site or cluster ownership signals are detected.
	 *
	 * @param array<string, mixed> $fleet Fleet detection snapshot.
	 * @return array<string, mixed>|null
	 */
	public static function fleet_ad_slot_args( array $fleet ): ?array {
		$tier  = (string) ( $fleet['recommend_tier'] ?? '' );
		$count = max( 1, (int) ( $fleet['effective_site_count'] ?? 1 ) );

		if ( 'multisite_dashboard' === $tier ) {
			return array(
				'dismissible'       => false,
				'fleet_dismissible' => true,
				'title'             => __( '多站点配套', 'wp-china-yes' ),
				'attrs'             => array( 'data-wpcy-fleet-promo' => 'multisite_dashboard' ),
				'slides'            => array(
					array(
						'badge'      => __( '多站点配套', 'wp-china-yes' ),
						'sub'        => __( '文派多站点', 'wp-china-yes' ),
						'title'      => __( '升级现代化多站点统一仪表盘', 'wp-china-yes' ),
						'desc'       => __( '安装文派多站点仪表盘（WPMultisite Dashboard），在网络后台集中查看站点状态、批量管理插件与主题。', 'wp-china-yes' ),
						'pills'      => array( __( '网络总览', 'wp-china-yes' ), __( '批量管理', 'wp-china-yes' ) ),
						'foot_meta'  => __( '多站点网络配套', 'wp-china-yes' ),
						'cta_label'  => __( '了解多站点仪表盘 ↗', 'wp-china-yes' ),
						'cta_url'    => 'https://wpmultisite.com',
						'cta_target' => '_blank',
					),
				),
			);
		}

		if ( 'multisite' === $tier ) {
			return array(
				'dismissible'       => false,
				'fleet_dismissible' => true,
				'title'             => __( '多站管理', 'wp-china-yes' ),
				'attrs'             => array( 'data-wpcy-fleet-promo' => 'multisite' ),
				'slides'            => array(
					array(
						'badge'      => __( '多站管理', 'wp-china-yes' ),
						'sub'        => __( '文派多站点', 'wp-china-yes' ),
						'title'      => sprintf(
							/* translators: %d: detected site count */
							__( '检测到名下已有 %d 个独立站点', 'wp-china-yes' ),
							$count
						),
						'desc'       => __( '可通过文派多站点合并管理，或搭配文派小蜜蜂实现跨站集中巡检与批量维护。', 'wp-china-yes' ),
						'pills'      => array( __( '合并管理', 'wp-china-yes' ), __( '跨站运维', 'wp-china-yes' ) ),
						'foot_meta'  => __( '多站运维建议', 'wp-china-yes' ),
						'cta_label'  => __( '了解文派多站点 ↗', 'wp-china-yes' ),
						'cta_url'    => 'https://wpmultisite.com',
						'cta_target' => '_blank',
					),
				),
			);
		}

		if ( 'cluster' === $tier ) {
			return array(
				'dismissible'       => false,
				'fleet_dismissible' => true,
				'title'             => __( '多站点方案', 'wp-china-yes' ),
				'attrs'             => array( 'data-wpcy-fleet-promo' => 'cluster' ),
				'slides'            => array(
					array(
						'badge'      => __( '多站点方案', 'wp-china-yes' ),
						'sub'        => __( '文派多站点', 'wp-china-yes' ),
						'title'      => sprintf(
							/* translators: %d: detected site count */
							__( '检测到名下已有 %d 个站点，可升级多站点托管', 'wp-china-yes' ),
							$count
						),
						'desc'       => __( '了解文派多站点托管方案与建站机构 OEM 白标，面向多站托管与批量交付。', 'wp-china-yes' ),
						'pills'      => array( __( '多站点托管', 'wp-china-yes' ), __( 'OEM 白标', 'wp-china-yes' ) ),
						'foot_meta'  => __( '多站点托管建议', 'wp-china-yes' ),
						'cta_label'  => __( '了解多站点方案 ↗', 'wp-china-yes' ),
						'cta_url'    => 'https://www.weixiaoduo.com/multisite-services',
						'cta_target' => '_blank',
					),
				),
			);
		}

		return null;
	}

	/**
	 * Render the Overview ad slot card, attaching a subtle `不再提示` button for dynamic fleet suggestions.
	 *
	 * @param array<string, mixed> $ad_args Args returned by `overview_ad_slot_args()`.
	 * @return string
	 */
	public static function overview_ad_slot_html( array $ad_args ): string {
		$fleet_dismissible = ! empty( $ad_args['fleet_dismissible'] );
		unset( $ad_args['fleet_dismissible'] );

		$html = \Wenpai_Admin_UI::ad_slot_html( $ad_args );
		if ( ! $fleet_dismissible || '' === $html ) {
			return $html;
		}

		$dismiss_btn = '<div class="head-actions">'
			. '<button type="button" class="btn btn-ghost btn-sm" data-wpcy-dismiss-fleet="1">'
			. esc_html__( '不再提示', 'wp-china-yes' )
			. '</button></div>';

		$replaced = preg_replace(
			'/(<h2 class="card-title">.*?<\/h2><\/div>)(<\/div>)/s',
			'$1' . $dismiss_btn . '$2',
			$html,
			1
		);
		return is_string( $replaced ) ? $replaced : $html;
	}

	/**
	 * Echo the Overview ad slot card cleanly.
	 *
	 * @param array<string, mixed> $ad_args Args returned by `overview_ad_slot_args()`.
	 */
	public static function render_overview_ad_slot( array $ad_args ): void {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_UI::ad_slot_html() and overview_ad_slot_html().
		echo self::overview_ad_slot_html( $ad_args );
	}
}
