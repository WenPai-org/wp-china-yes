<?php
/**
 * Admin status card for signed mirror manifest health and manual refresh (W7).
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin;

use WenPai\ChinaYes\Admin\Views\KitUi;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Connectivity\PublicAssets\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the signed mirror manifest diagnostics card via Wenpai_Admin_UI.
 */
final class ManifestStatusCard {

	/**
	 * Build normalized card items from a Manifest status snapshot.
	 *
	 * @since 4.1.0
	 *
	 * @param array<string, mixed> $snap       Manifest status snapshot.
	 * @param bool                 $wl_enabled Whether active white-label mode hides internal channel domains.
	 * @return list<array<string, mixed>>
	 */
	public static function items_from_snapshot( array $snap, bool $wl_enabled = false ): array {
		$has      = ! empty( $snap['has_manifest'] );
		$source   = (string) ( $snap['active_source'] ?? 'static_fallback' );
		$version  = (int) ( $snap['version'] ?? 0 );
		$issued   = (string) ( $snap['issued_at'] ?? '' );
		$key_id   = (string) ( $snap['key_id'] ?? '' );
		$age      = isset( $snap['age_seconds'] ) ? (int) $snap['age_seconds'] : null;
		$stale    = ! empty( $snap['stale_lkg'] );
		$ks       = ! empty( $snap['kill_switch'] );
		$reason   = (string) ( $snap['switch_reason'] ?? '' );
		$last_err = (string) ( $snap['last_error'] ?? '' );

		$source_label = self::source_label( $source, $has, $wl_enabled );
		$age_label    = self::format_age( $age, $stale );

		$items = array(
			array(
				'label' => __( '当前调度来源', 'wp-china-yes' ),
				'value' => $source_label,
				'attrs' => array( 'data-wpcy-manifest-field' => 'active_source' ),
			),
			array(
				'label' => __( '最近同步版本', 'wp-china-yes' ),
				'value' => $has ? ( '#' . $version . ' · ' . self::format_issued_at( $issued ) ) : __( '尚未同步（使用内置默认映射）', 'wp-china-yes' ),
				'attrs' => array( 'data-wpcy-manifest-field' => 'version' ),
			),
			array(
				'label' => __( '缓存更新时间', 'wp-china-yes' ),
				'value' => $age_label,
				'attrs' => array( 'data-wpcy-manifest-field' => 'age' ),
			),
			array(
				'label' => __( '安全校验密钥', 'wp-china-yes' ),
				'value' => '' !== $key_id ? $key_id : '-',
				'attrs' => array( 'data-wpcy-manifest-field' => 'key_id' ),
			),
			array(
				'label' => __( '紧急回源状态', 'wp-china-yes' ),
				'value' => $ks ? __( '已暂停加速（直连官方源）', 'wp-china-yes' ) : __( '正常加速调度', 'wp-china-yes' ),
				'attrs' => array( 'data-wpcy-manifest-field' => 'kill_switch' ),
			),
		);

		if ( '' !== $reason || '' !== $last_err ) {
			$items[] = array(
				'label' => __( '最近切换或校验原因', 'wp-china-yes' ),
				'value' => '' !== $last_err ? ( $last_err . ( '' !== $reason ? ' · ' . $reason : '' ) ) : $reason,
				'attrs' => array( 'data-wpcy-manifest-field' => 'switch_reason' ),
			);
		}

		return $items;
	}

	/**
	 * Render the signed manifest card using Wenpai_Admin_UI.
	 *
	 * @since 4.1.0
	 *
	 * @param Manifest|null             $manifest             Optional manifest client override.
	 * @param bool|null                 $client_probe_enabled Optional diagnostics.client_probe_enabled override.
	 * @param array<string, mixed>|null $settings             Optional settings snapshot for white-label resolution.
	 */
	public static function render( ?Manifest $manifest = null, ?bool $client_probe_enabled = null, ?array $settings = null ): void {
		if ( ! class_exists( '\Wenpai_Admin_UI', false ) ) {
			return;
		}

		$repo         = new Repository();
		$effective    = null !== $settings ? $settings : $repo->all();
		$wl           = WhiteLabel::resolve( $effective );
		$wl_on        = ! empty( $wl['enabled'] );
		$client       = null !== $manifest ? $manifest : new Manifest();
		$snap         = $client->status_snapshot();
		$items        = self::items_from_snapshot( $snap, $wl_on );
		$probe_on     = null !== $client_probe_enabled
			? $client_probe_enabled
			: (bool) $repo->get( 'diagnostics.client_probe_enabled', true );
		$disabled     = function_exists( 'is_multisite' ) && is_multisite() && ! ( function_exists( 'is_network_admin' ) && is_network_admin() );
		$toggle_html  = KitUi::switch_control(
			'diagnostics_client_probe_enabled',
			$probe_on,
			$disabled,
			array( 'data-wpcy-action' => 'client-probe-toggle' )
		);
		$has          = ! empty( $snap['has_manifest'] );
		$source       = (string) ( $snap['active_source'] ?? 'static_fallback' );
		$ks           = ! empty( $snap['kill_switch'] );
		$source_label = self::source_label( $source, $has, $wl_on );
		$ks_summary   = $ks ? __( '已暂停加速（直连官方源）', 'wp-china-yes' ) : __( '正常加速调度', 'wp-china-yes' );
		$fold_summary = $source_label . ' · ' . $ks_summary;

		ob_start();
		\Wenpai_Admin_UI::status_list(
			array(
				'attrs' => array( 'data-wpcy-manifest-list' => '1' ),
				'items' => $items,
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'refresh',
				'state'        => $ks ? 'bad' : '',
				'title'        => __( '同步安全清单', 'wp-china-yes' ),
				'tip'          => __( '优先从主渠道获取并校验数字签名，异常时自动切换备用源或保留 7 天内本地缓存。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '刷新清单', 'wp-china-yes' ),
						'variant' => 'secondary',
						'size'    => 'sm',
						'attrs'   => array( 'data-wpcy-action' => 'manifest-refresh' ),
					)
				),
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'eye',
				'title'        => __( '浏览器连通性监测', 'wp-china-yes' ),
				'tip'          => $wl_on
					? __( '帮助判断镜像可用性，仅记录页面资源加载耗时与地区运营商摘要，可随时一键关闭。', 'wp-china-yes' )
					: __( '帮助文派判断镜像可用性，仅记录页面资源加载耗时与地区运营商摘要，可随时一键关闭。', 'wp-china-yes' ),
				'control_html' => $toggle_html,
			)
		);
		$body_html = (string) ob_get_clean();

		$fold_item = array(
			'icon'      => 'shield-check',
			'state'     => $ks ? 'bad' : '',
			'title'     => __( '镜像调度与安全清单', 'wp-china-yes' ),
			'desc'      => $fold_summary,
			'open'      => false,
			'body_html' => $body_html,
		);
		if ( $ks ) {
			$fold_item['pill'] = array(
				'label' => __( '已暂停加速', 'wp-china-yes' ),
				'tone'  => 'bad',
			);
		}

		\Wenpai_Admin_UI::card_open(
			array(
				'tile'  => false,
				'attrs' => array( 'data-wpcy-manifest-card' => '1' ),
			)
		);
		$fold_html = \Wenpai_Admin_UI::fold_list_html(
			array(
				'items' => array( $fold_item ),
			)
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped kit fold_list_html output.
		echo $fold_html;
		\Wenpai_Admin_UI::card_close();
	}

	/**
	 * Render status card HTML to a string (useful in unit tests).
	 *
	 * @param Manifest|null $manifest             Optional manifest override.
	 * @param bool|null     $client_probe_enabled Optional diagnostics.client_probe_enabled override.
	 */
	public static function render_html( ?Manifest $manifest = null, ?bool $client_probe_enabled = null ): string {
		ob_start();
		self::render( $manifest, $client_probe_enabled );
		return (string) ob_get_clean();
	}

	/**
	 * Format source label without forbidden terminology.
	 *
	 * @param string $source     Source key.
	 * @param bool   $has        Whether manifest cache exists.
	 * @param bool   $wl_enabled Whether active white-label mode hides internal channel domains.
	 */
	private static function source_label( string $source, bool $has, bool $wl_enabled = false ): string {
		if ( ! $has ) {
			return __( '内置默认映射', 'wp-china-yes' );
		}
		if ( 'primary' === $source ) {
			return $wl_enabled ? __( '主调度渠道', 'wp-china-yes' ) : __( '主渠道（updates.wenpai.net）', 'wp-china-yes' );
		}
		if ( 'secondary' === $source ) {
			return $wl_enabled ? __( '备用调度渠道', 'wp-china-yes' ) : __( '备用渠道（status.admincdn.com）', 'wp-china-yes' );
		}
		if ( 'backup_wenpai' === $source ) {
			return $wl_enabled ? __( '容灾备用渠道 A', 'wp-china-yes' ) : __( '容灾备用渠道（status.wenpai.com.cn）', 'wp-china-yes' );
		}
		if ( 'backup_feibisi' === $source ) {
			return $wl_enabled ? __( '容灾备用渠道 B', 'wp-china-yes' ) : __( '容灾备用渠道（status.feibisi.com.cn）', 'wp-china-yes' );
		}
		return __( '本地最近有效缓存', 'wp-china-yes' );
	}

	/**
	 * Format ISO-8601 UTC timestamp to site-local readable datetime.
	 *
	 * @param string $issued Raw ISO-8601 timestamp.
	 */
	private static function format_issued_at( string $issued ): string {
		if ( '' === $issued ) {
			return '-';
		}
		$ts = strtotime( $issued );
		if ( false === $ts ) {
			return $issued;
		}
		if ( function_exists( 'wp_date' ) ) {
			return (string) wp_date( 'Y-m-d H:i', $ts );
		}
		return gmdate( 'Y-m-d H:i', $ts );
	}

	/**
	 * Format cache age cleanly.
	 *
	 * @param int|null $age   Age in seconds, or null.
	 * @param bool     $stale Whether age exceeds 7 days.
	 */
	private static function format_age( ?int $age, bool $stale ): string {
		if ( null === $age ) {
			return '-';
		}
		if ( $stale ) {
			return sprintf(
				/* translators: %d: hours elapsed since cache storage */
				__( '已超过 7 天安全期（%d 小时前），已回退默认映射', 'wp-china-yes' ),
				(int) floor( $age / 3600 )
			);
		}
		if ( $age < 60 ) {
			return __( '刚刚更新', 'wp-china-yes' );
		}
		if ( $age < 3600 ) {
			return sprintf(
				/* translators: %d: minutes elapsed */
				__( '%d 分钟前', 'wp-china-yes' ),
				(int) floor( $age / 60 )
			);
		}
		return sprintf(
			/* translators: %d: hours elapsed */
			__( '%d 小时前', 'wp-china-yes' ),
			(int) floor( $age / 3600 )
		);
	}
}
