<?php
/**
 * Read-only workspace and three-company ecosystem services bridge.
 *
 * Implements the three lightweight PHP filter contracts defined in
 * `docs/architecture/wpcy-workspace-and-three-company-services-spec.md`:
 * - `wenpai_workspace_provider`
 * - `wenpai_workspace_status`
 * - `wenpai_growth_summary`
 *
 * Strictly zero blocking outbound HTTP requests; degrades silently when offline
 * or when no connector plugin (such as WPBee) is active.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Services\Workspace;

use WenPai\ChinaYes\Admin\WhiteLabel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves workspace provider metadata, live read-only status, and growth summaries.
 */
final class WorkspaceBridge {

	/**
	 * Resolve the active site workspace provider (default: Weixiaoduo Workspace;
	 * directly replaceable via White-Label Studio Workspace Mode or PHP filter).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return array{
	 *   slug: string,
	 *   name: string,
	 *   tagline: string,
	 *   workspace_url: string,
	 *   status_page_url: string,
	 *   ticket_url: string,
	 *   is_whitelabel: bool,
	 *   hidden: bool
	 * }
	 */
	public static function provider( array $settings ): array {
		$wl = WhiteLabel::resolve( $settings );

		$studio_active = $wl['enabled'] && (
			$wl['studio_mode']
			|| '' !== $wl['workspace_url']
			|| '' !== $wl['status_page_url']
			|| '' !== $wl['ticket_url']
		);

		if ( $studio_active ) {
			$brand = '' !== $wl['brand_name']
				? $wl['brand_name']
				: __( '站点工作空间', 'wp-china-yes' );
			$name  = '' !== $wl['workspace_name']
				? $wl['workspace_name']
				: sprintf(
					/* translators: %s: white-label brand name */
					__( '%s 工作空间', 'wp-china-yes' ),
					$brand
				);

			$workspace_url = self::clean_http_url( $wl['workspace_url'] );
			if ( '' === $workspace_url ) {
				$workspace_url = self::clean_http_url( $wl['help_url'] );
			}
			$ticket_url = self::clean_http_url( $wl['ticket_url'] );
			if ( '' === $ticket_url ) {
				$ticket_url = self::clean_http_url( $wl['feedback_url'] );
			}
			$status_page_url = self::clean_http_url( $wl['status_page_url'] );

			$default = array(
				'slug'            => 'whitelabel',
				'name'            => $name,
				'tagline'         => __( '工作室专属托管维护、状态页与工单支持入口', 'wp-china-yes' ),
				'workspace_url'   => $workspace_url,
				'status_page_url' => $status_page_url,
				'ticket_url'      => $ticket_url,
				'is_whitelabel'   => true,
				'hidden'          => '' === $workspace_url
					&& '' === $status_page_url
					&& '' === $ticket_url,
			);
		} elseif ( ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] ) ) {
			$default = array(
				'slug'            => 'whitelabel',
				'name'            => '',
				'tagline'         => '',
				'workspace_url'   => '',
				'status_page_url' => '',
				'ticket_url'      => '',
				'is_whitelabel'   => true,
				'hidden'          => true,
			);
		} else {
			$default = array(
				'slug'            => 'weixiaoduo',
				'name'            => __( '薇晓朵站点工作空间', 'wp-china-yes' ),
				'tagline'         => __( '免费接入 2 站，提供站外巡检、状态页与长期托管入口', 'wp-china-yes' ),
				'workspace_url'   => self::build_default_workspace_url(),
				'status_page_url' => 'https://status.weixiaoduo.com',
				'ticket_url'      => 'https://account.weixiaoduo.com/tickets',
				'is_whitelabel'   => false,
				'hidden'          => false,
			);
		}

		$filtered = function_exists( 'apply_filters' )
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai workspace protocol.
			? apply_filters( 'wenpai_workspace_provider', $default, $settings )
			: $default;
		if ( ! is_array( $filtered ) ) {
			$filtered = $default;
		}
		$merged = array_merge( $default, $filtered );

		return array(
			'slug'            => is_scalar( $merged['slug'] ) ? sanitize_key( (string) $merged['slug'] ) : $default['slug'],
			'name'            => is_scalar( $merged['name'] ) ? trim( (string) $merged['name'] ) : $default['name'],
			'tagline'         => is_scalar( $merged['tagline'] ) ? trim( (string) $merged['tagline'] ) : $default['tagline'],
			'workspace_url'   => self::clean_http_url( is_scalar( $merged['workspace_url'] ) ? (string) $merged['workspace_url'] : '' ),
			'status_page_url' => self::clean_http_url( is_scalar( $merged['status_page_url'] ) ? (string) $merged['status_page_url'] : '' ),
			'ticket_url'      => self::clean_http_url( is_scalar( $merged['ticket_url'] ) ? (string) $merged['ticket_url'] : '' ),
			'is_whitelabel'   => ! empty( $merged['is_whitelabel'] ),
			'hidden'          => ! empty( $merged['hidden'] ),
		);
	}

	/**
	 * Read live read-only workspace connection status contributed by WPBee or another connector.
	 *
	 * @return array{
	 *   connected: bool,
	 *   source: string,
	 *   state: string,
	 *   state_label: string,
	 *   summary: string,
	 *   workspace_url: string,
	 *   status_page_url: string,
	 *   last_sync_at: string,
	 *   manage_url: string
	 * }|null
	 */
	public static function status(): ?array {
		$raw = function_exists( 'apply_filters' )
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai workspace protocol.
			? apply_filters( 'wenpai_workspace_status', null )
			: null;
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$allowed_states = array( 'healthy', 'degraded', 'disconnected', 'pending' );
		$raw_state      = is_scalar( $raw['state'] ?? null ) ? strtolower( trim( (string) $raw['state'] ) ) : '';
		$connected      = ! empty( $raw['connected'] );
		$state          = in_array( $raw_state, $allowed_states, true )
			? $raw_state
			: ( $connected ? 'healthy' : 'disconnected' );

		$default_label = $connected ? __( '已接入托管', 'wp-china-yes' ) : __( '待接入', 'wp-china-yes' );
		$state_label   = is_scalar( $raw['state_label'] ?? null ) && '' !== trim( (string) $raw['state_label'] )
			? trim( (string) $raw['state_label'] )
			: $default_label;

		return array(
			'connected'       => $connected,
			'source'          => is_scalar( $raw['source'] ?? null ) ? sanitize_key( (string) $raw['source'] ) : '',
			'state'           => $state,
			'state_label'     => $state_label,
			'summary'         => is_scalar( $raw['summary'] ?? null ) ? trim( (string) $raw['summary'] ) : '',
			'workspace_url'   => self::clean_http_url( is_scalar( $raw['workspace_url'] ?? null ) ? (string) $raw['workspace_url'] : '' ),
			'status_page_url' => self::clean_http_url( is_scalar( $raw['status_page_url'] ?? null ) ? (string) $raw['status_page_url'] : '' ),
			'last_sync_at'    => is_scalar( $raw['last_sync_at'] ?? null ) ? trim( (string) $raw['last_sync_at'] ) : '',
			'manage_url'      => self::clean_http_url( is_scalar( $raw['manage_url'] ?? null ) ? (string) $raw['manage_url'] : '' ),
		);
	}

	/**
	 * Read optional growth summaries (Modiqi SEO/SEM and Xunlu GEO).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @return array{
	 *   seo_connected: bool,
	 *   seo_score: int|null,
	 *   seo_summary: string,
	 *   seo_url: string,
	 *   geo_connected: bool,
	 *   geo_summary: string,
	 *   geo_url: string
	 * }
	 */
	public static function growth_summary( array $settings ): array {
		$default = array(
			'seo_connected' => false,
			'seo_score'     => null,
			'seo_summary'   => '',
			'seo_url'       => 'https://modiqi.com',
			'geo_connected' => false,
			'geo_summary'   => '',
			'geo_url'       => 'https://xunlu.cn/geo',
		);

		$filtered = function_exists( 'apply_filters' )
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai growth summary protocol.
			? apply_filters( 'wenpai_growth_summary', $default, $settings )
			: $default;
		if ( ! is_array( $filtered ) ) {
			$filtered = $default;
		}
		$merged = array_merge( $default, $filtered );

		$seo_score = null;
		if ( is_numeric( $merged['seo_score'] ?? null ) ) {
			$seo_score = max( 0, min( 100, (int) $merged['seo_score'] ) );
		}

		return array(
			'seo_connected' => ! empty( $merged['seo_connected'] ),
			'seo_score'     => $seo_score,
			'seo_summary'   => is_scalar( $merged['seo_summary'] ?? null ) ? trim( (string) $merged['seo_summary'] ) : '',
			'seo_url'       => self::clean_http_url( is_scalar( $merged['seo_url'] ?? null ) ? (string) $merged['seo_url'] : '' ),
			'geo_connected' => ! empty( $merged['geo_connected'] ),
			'geo_summary'   => is_scalar( $merged['geo_summary'] ?? null ) ? trim( (string) $merged['geo_summary'] ) : '',
			'geo_url'       => self::clean_http_url( is_scalar( $merged['geo_url'] ?? null ) ? (string) $merged['geo_url'] : '' ),
		);
	}

	/**
	 * Append WPCY handoff query parameters when targeting the default Weixiaoduo /sites hub.
	 *
	 * @param string $url Candidate destination URL.
	 */
	public static function with_default_handoff_params( string $url ): string {
		$clean = self::clean_http_url( $url );
		if ( '' === $clean ) {
			return '';
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $clean ) : parse_url( $clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( ! is_array( $parts ) ) {
			return $clean;
		}
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path = rtrim( (string) ( $parts['path'] ?? '' ), '/' );
		if ( 'account.weixiaoduo.com' !== $host || '/sites' !== $path ) {
			return $clean;
		}
		$query = array();
		if ( ! empty( $parts['query'] ) ) {
			parse_str( (string) $parts['query'], $query );
		}
		if ( empty( $query['source'] ) ) {
			$query['source'] = 'wpcy';
		}
		if ( empty( $query['site_url'] ) && function_exists( 'home_url' ) ) {
			$site_url = self::clean_http_url( (string) home_url( '/' ) );
			if ( '' !== $site_url ) {
				$query['site_url'] = rtrim( $site_url, '/' );
			}
		}
		$scheme = (string) ( $parts['scheme'] ?? 'https' );
		return $scheme . '://' . $host . '/sites?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Build the default Weixiaoduo Workspace URL with WPCY handoff query parameters.
	 */
	private static function build_default_workspace_url(): string {
		return self::with_default_handoff_params( 'https://account.weixiaoduo.com/sites' );
	}

	/**
	 * Sanitize an external/admin HTTP(S) URL strictly; rejects javascript: or unknown schemes.
	 *
	 * @param string $url Raw URL string.
	 */
	private static function clean_http_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}
		$clean = function_exists( 'esc_url_raw' ) ? (string) esc_url_raw( $url, array( 'http', 'https' ) ) : $url;
		if ( '' === $clean ) {
			return '';
		}
		if ( 0 !== stripos( $clean, 'https://' ) && 0 !== stripos( $clean, 'http://' ) ) {
			return '';
		}
		return $clean;
	}
}
