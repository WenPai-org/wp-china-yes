<?php
/**
 * Services and Diagnose view helpers for the Site Workspace & Three-Company Cloud Services card.
 *
 * Strictly adheres to Plan B visual de-densification (dotless pills, concise single-line rows,
 * `?` tooltips for explanation, zero intrusive banners, full white-label Studio Mode override).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Diagnostics\OnlineToolLinks;
use WenPai\ChinaYes\Services\Workspace\WorkspaceBridge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the lightweight Workspace & Growth Cloud Services section on Services and Diagnose pages.
 */
final class WorkspaceSection {

	/**
	 * Render the Site Workspace & Growth Cloud Services card on `?page=wpcy-services`.
	 *
	 * @param array<string, mixed> $settings             Settings snapshot.
	 * @param array<int, string>   $rendered_service_ids Active companion service IDs already rendered in the grid.
	 */
	public static function render_services_card( array $settings, array $rendered_service_ids = array() ): void {
		$provider = WorkspaceBridge::provider( $settings );
		if ( $provider['hidden'] ) {
			return;
		}

		$status        = WorkspaceBridge::status();
		$wl            = WhiteLabel::resolve( $settings );
		$is_whitelabel = $provider['is_whitelabel'];
		$hide_official = $is_whitelabel || ( ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] ) );

		$card_title = $is_whitelabel
			? __( '托管工作空间与服务支持', 'wp-china-yes' )
			: __( '站点工作空间与增长服务', 'wp-china-yes' );

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => $card_title,
				'tile'  => false,
				'attrs' => array(
					'data-wpcy-workspace-card' => $provider['slug'],
				),
			)
		);

		self::render_workspace_row( $provider, $status, $rendered_service_ids );

		if ( $is_whitelabel ) {
			if ( '' !== $provider['status_page_url'] ) {
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'pulse',
						'title'        => __( '站点运行状态页', 'wp-china-yes' ),
						'tip'          => __( '查看当前站点的站外可用性监控与计划维护公告。', 'wp-china-yes' ),
						'control_html' => \Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '查看状态页', 'wp-china-yes' ),
								'href'    => $provider['status_page_url'],
								'target'  => '_blank',
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						),
						'attrs'        => array( 'data-wpcy-workspace-row' => 'status-page' ),
					)
				);
			}
			if ( '' !== $provider['ticket_url'] ) {
				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'mail',
						'title'        => __( '维护支持与工单', 'wp-china-yes' ),
						'tip'          => __( '向当前站点维护工作室提交维护需求或异常反馈。', 'wp-china-yes' ),
						'control_html' => \Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '提交工单', 'wp-china-yes' ),
								'href'    => $provider['ticket_url'],
								'target'  => '_blank',
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						),
						'attrs'        => array( 'data-wpcy-workspace-row' => 'ticket' ),
					)
				);
			}
		} elseif ( ! $hide_official ) {
			self::render_growth_rows( $settings );
		}

		\Wenpai_Admin_UI::card_close();
	}

	/**
	 * Render a single understated off-site workspace row inside `?page=wpcy-diagnose` (`#wpcy-audit`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function render_diagnose_row( array $settings ): void {
		$provider = WorkspaceBridge::provider( $settings );
		if ( $provider['hidden'] ) {
			return;
		}

		$status     = WorkspaceBridge::status();
		$connected  = is_array( $status ) && ! empty( $status['connected'] );
		$state      = is_array( $status ) ? (string) $status['state'] : '';
		$needs_conn = ! $connected && is_array( $status ) && in_array( $state, array( 'pending', 'degraded' ), true );
		$manage_url = is_array( $status ) ? (string) $status['manage_url'] : '';
		$target     = self::resolve_workspace_url( $provider, $status, 'diagnostics' );

		if ( $connected ) {
			$pill_text  = (string) $status['state_label'];
			$pill_state = self::map_pill_state( $state );
			$tip_text   = '' !== (string) $status['summary']
				? (string) $status['summary']
				: __( '本地体检仅覆盖当前 WordPress 实例；接入站外工作空间可获得宕机监测、状态页与维护留档。', 'wp-china-yes' );
		} elseif ( $needs_conn ) {
			$pill_text  = '' !== (string) $status['state_label']
				? (string) $status['state_label']
				: ( 'degraded' === $state ? __( '需重连', 'wp-china-yes' ) : __( '待接入', 'wp-china-yes' ) );
			$pill_state = 'warn';
			$tip_text   = '' !== (string) $status['summary']
				? (string) $status['summary']
				: __( '站外托管连接尚未就绪或需要重新验证，请前往连接设置完成配对。', 'wp-china-yes' );
		} else {
			$pill_text  = __( '站外可选', 'wp-china-yes' );
			$pill_state = 'mute';
			$tip_text   = __( '本地体检仅覆盖当前 WordPress 实例；接入站外工作空间可获得宕机监测、状态页与维护留档。', 'wp-china-yes' );
		}

		if ( $needs_conn && '' !== $manage_url ) {
			$btn_html = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => 'degraded' === $state ? __( '重新连接', 'wp-china-yes' ) : __( '去连接', 'wp-china-yes' ),
					'href'    => $manage_url,
					'variant' => 'secondary',
					'size'    => 'sm',
				)
			);
		} elseif ( '' !== $target ) {
			$btn_label = $connected ? __( '进入工作空间', 'wp-china-yes' ) : __( '了解工作空间', 'wp-china-yes' );
			$btn_html  = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => $btn_label,
					'href'    => $target,
					'target'  => '_blank',
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
		} else {
			$btn_html = '';
		}

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'cloud',
				'title'        => $provider['is_whitelabel'] ? $provider['name'] : __( '站外巡检与托管工作空间', 'wp-china-yes' ),
				'tip'          => $tip_text,
				'pill'         => array(
					'text'  => $pill_text,
					'state' => $pill_state,
				),
				'control_html' => $btn_html,
				'attrs'        => array( 'data-wpcy-audit-item' => 'offsite_workspace' ),
			)
		);
	}

	/**
	 * Render the primary workspace row inside the Services card.
	 *
	 * @param array<string, mixed>      $provider             Resolved provider metadata.
	 * @param array<string, mixed>|null $status               Optional live read-only status.
	 * @param array<int, string>        $rendered_service_ids Active companion service IDs already rendered in the grid.
	 */
	private static function render_workspace_row( array $provider, ?array $status, array $rendered_service_ids = array() ): void {
		$connected  = is_array( $status ) && ! empty( $status['connected'] );
		$state      = is_array( $status ) ? (string) ( $status['state'] ?? '' ) : '';
		$source     = is_array( $status ) ? sanitize_key( (string) ( $status['source'] ?? '' ) ) : '';
		$target_url = self::resolve_workspace_url( $provider, $status, 'services' );
		$manage_url = is_array( $status ) ? (string) ( $status['manage_url'] ?? '' ) : '';
		if ( '' !== $source && in_array( $source, $rendered_service_ids, true ) ) {
			$manage_url = '';
		}

		if ( $connected ) {
			$pill_text  = (string) $status['state_label'];
			$pill_state = self::map_pill_state( $state );
			$tip        = '' !== (string) ( $status['summary'] ?? '' ) ? (string) $status['summary'] : (string) $provider['tagline'];
		} elseif ( is_array( $status ) && in_array( $state, array( 'pending', 'degraded' ), true ) ) {
			$pill_text  = '' !== (string) ( $status['state_label'] ?? '' )
				? (string) $status['state_label']
				: ( 'degraded' === $state ? __( '需重连', 'wp-china-yes' ) : __( '待接入', 'wp-china-yes' ) );
			$pill_state = 'warn';
			$tip        = '' !== (string) ( $status['summary'] ?? '' ) ? (string) $status['summary'] : (string) $provider['tagline'];
		} else {
			$pill_text  = ! empty( $provider['is_whitelabel'] ) ? __( '工作室托管', 'wp-china-yes' ) : __( '免费 2 站', 'wp-china-yes' );
			$pill_state = 'mute';
			$tip        = (string) $provider['tagline'];
		}

		$controls = '';
		if ( '' !== $manage_url ) {
			$manage_label = $connected
				? __( '管理连接', 'wp-china-yes' )
				: ( 'degraded' === $state ? __( '重新连接', 'wp-china-yes' ) : __( '去连接', 'wp-china-yes' ) );
			$controls    .= \Wenpai_Admin_UI::button_html(
				array(
					'label'   => $manage_label,
					'href'    => $manage_url,
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
		}
		if ( '' !== $target_url ) {
			if ( '' !== $controls ) {
				$controls .= ' ';
			}
			$controls .= \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '进入工作空间', 'wp-china-yes' ),
					'href'    => $target_url,
					'target'  => '_blank',
					'variant' => $connected ? 'secondary' : 'ghost',
					'size'    => 'sm',
				)
			);
		}

		$workspace_brand_svg = empty( $provider['is_whitelabel'] )
			? BrandIcons::ui_svg( 'weixiaoduo', 'wpcy-brand-svg wpcy-brand-svg--row' )
			: '';

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'cloud',
				'icon_html'    => $workspace_brand_svg,
				'title'        => (string) $provider['name'],
				'tip'          => $tip,
				'pill'         => array(
					'text'  => $pill_text,
					'state' => $pill_state,
				),
				'control_html' => $controls,
				'attrs'        => array( 'data-wpcy-workspace-row' => 'workspace' ),
			)
		);
	}

	/**
	 * Render first-party Modiqi SEO and Xunlu GEO rows for direct (non-white-label) users.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	private static function render_growth_rows( array $settings ): void {
		$growth = WorkspaceBridge::growth_summary( $settings );

		$seo_pill_text = $growth['seo_connected']
			? ( null !== $growth['seo_score']
				/* translators: %d: numeric technical SEO score */
				? sprintf( __( 'SEO %d 分', 'wp-china-yes' ), $growth['seo_score'] )
				: __( '已接入', 'wp-china-yes' ) )
			: __( '莫蒂奇提供', 'wp-china-yes' );
		$seo_pill_state = $growth['seo_connected'] ? 'ok' : 'mute';
		$seo_tip        = '' !== $growth['seo_summary']
			? $growth['seo_summary']
			: __( '由莫蒂奇提供站外技术 SEO 巡检、主动收录推送与投放归因能力。', 'wp-china-yes' );

		$seo_url = '' !== $growth['seo_url']
			? OnlineToolLinks::with_utm( $growth['seo_url'], 'services', 'modiqi_seo' )
			: '';

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'search',
				'icon_html'    => BrandIcons::ui_svg( 'modiqi', 'wpcy-brand-svg wpcy-brand-svg--row' ),
				'title'        => __( '搜索优化与收录增长', 'wp-china-yes' ),
				'tip'          => $seo_tip,
				'pill'         => array(
					'text'  => $seo_pill_text,
					'state' => $seo_pill_state,
				),
				'control_html' => '' !== $seo_url
					? \Wenpai_Admin_UI::button_html(
						array(
							'label'   => $growth['seo_connected'] ? __( '查看报告', 'wp-china-yes' ) : __( '了解服务', 'wp-china-yes' ),
							'href'    => $seo_url,
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					)
					: '',
				'attrs'        => array( 'data-wpcy-workspace-row' => 'modiqi-seo' ),
			)
		);

		$geo_pill_text  = $growth['geo_connected'] ? __( '已接入', 'wp-china-yes' ) : __( '寻鹿提供', 'wp-china-yes' );
		$geo_pill_state = $growth['geo_connected'] ? 'ok' : 'mute';
		$geo_tip        = '' !== $growth['geo_summary']
			? $growth['geo_summary']
			: __( '由寻鹿 GEO 提供生成式 AI 搜索引用监测与品牌实体优化服务。', 'wp-china-yes' );
		$geo_url        = '' !== $growth['geo_url']
			? OnlineToolLinks::with_utm( $growth['geo_url'], 'services', 'xunlu_geo' )
			: '';

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'sparkle',
				'icon_html'    => BrandIcons::ui_svg( 'xunlu', 'wpcy-brand-svg wpcy-brand-svg--row' ),
				'title'        => __( 'AI 搜索可见度（GEO）', 'wp-china-yes' ),
				'tip'          => $geo_tip,
				'pill'         => array(
					'text'  => $geo_pill_text,
					'state' => $geo_pill_state,
				),
				'control_html' => '' !== $geo_url
					? \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '了解服务', 'wp-china-yes' ),
							'href'    => $geo_url,
							'target'  => '_blank',
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					)
					: '',
				'attrs'        => array( 'data-wpcy-workspace-row' => 'xunlu-geo' ),
			)
		);
	}

	/**
	 * Resolve effective workspace destination URL (status override takes precedence when valid).
	 *
	 * @param array<string, mixed>      $provider Provider metadata.
	 * @param array<string, mixed>|null $status   Optional live status.
	 * @param string                    $medium   UTM medium (`services` or `diagnostics`).
	 */
	private static function resolve_workspace_url( array $provider, ?array $status, string $medium = 'services' ): string {
		if ( ! empty( $provider['is_whitelabel'] ) ) {
			return (string) ( $provider['workspace_url'] ?? '' );
		}
		$raw = ( is_array( $status ) && '' !== (string) ( $status['workspace_url'] ?? '' ) )
			? (string) $status['workspace_url']
			: (string) ( $provider['workspace_url'] ?? '' );
		$url = WorkspaceBridge::with_default_handoff_params( $raw );
		return '' !== $url ? OnlineToolLinks::with_utm( $url, $medium, 'workspace' ) : '';
	}

	/**
	 * Map workspace health state to WenPai Admin UI pill state.
	 *
	 * @param string $state Workspace state.
	 */
	private static function map_pill_state( string $state ): string {
		if ( 'healthy' === $state ) {
			return 'ok';
		}
		if ( 'degraded' === $state || 'pending' === $state ) {
			return 'warn';
		}
		return 'mute';
	}
}
