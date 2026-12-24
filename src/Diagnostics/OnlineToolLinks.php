<?php
/**
 * Public-domain-safe online diagnostic tool URL builders with unified UTM attribution.
 *
 * Strictly zero outbound HTTP: computes deterministic external links for admin UI views,
 * filtering out private, local, IP-literal, and reserved-TLD hostnames so internal
 * development domains are never leaked to public diagnostic tools.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds public-domain-safe online tool links with unified `wpcy_plugin` UTM parameters.
 */
final class OnlineToolLinks {

	public const UTM_SOURCE = 'wpcy_plugin';

	/**
	 * Reserved or private domain suffixes that must never be passed to public diagnostic tools.
	 *
	 * @var list<string>
	 */
	private const PRIVATE_SUFFIXES = array(
		'.local',
		'.test',
		'.localhost',
		'.invalid',
		'.internal',
		'.lan',
		'.home',
		'.example',
	);

	/**
	 * Extract a sanitized public hostname from `$home_url` (or `home_url()`), or return `''`
	 * when empty, an IP literal, `localhost`, single-label intranet host, or reserved/local TLD.
	 *
	 * @param string|null $home_url Optional explicit URL or hostname override (for tests).
	 * @return string Lowercased public hostname or empty string.
	 */
	public static function public_site_host( ?string $home_url = null ): string {
		$raw = null !== $home_url
			? $home_url
			: ( function_exists( 'home_url' ) ? (string) home_url( '/' ) : '' );
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}

		$candidate = false === strpos( $raw, '://' ) ? 'https://' . ltrim( $raw, '/' ) : $raw;
		$parts     = function_exists( 'wp_parse_url' )
			? wp_parse_url( $candidate )
			: parse_url( $candidate ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback for standalone unit tests.

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$host = rtrim( strtolower( trim( $parts['host'], " \t\n\r\0\x0B[]" ) ), '.' );
		if ( '' === $host || 'localhost' === $host ) {
			return '';
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		if ( false === strpos( $host, '.' ) ) {
			return '';
		}

		foreach ( self::PRIVATE_SUFFIXES as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $host ) >= $len && substr( $host, -$len ) === $suffix ) {
				return '';
			}
		}

		if ( 1 !== preg_match( '/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $host ) ) {
			return '';
		}

		return $host;
	}

	/**
	 * Build the adminCDN external link auditor URL with optional public-host auto-fill.
	 *
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return string
	 */
	public static function link_auditor_url( ?string $home_url = null ): string {
		$url  = 'https://admincdn.com/lab/link-auditor/?utm_source=' . self::UTM_SOURCE . '&utm_medium=diagnostics&utm_content=slow_resource';
		$host = self::public_site_host( $home_url );
		if ( '' !== $host ) {
			$url .= '&url=' . rawurlencode( $host ) . '&autorun=1';
		}
		return $url;
	}

	/**
	 * Build the Cravatar email domain checker (SPF/DKIM/DMARC) URL with optional public-host auto-fill.
	 *
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return string
	 */
	public static function email_domain_checker_url( ?string $home_url = null ): string {
		$url  = 'https://cravatar.com/email-domain-checker/?utm_source=' . self::UTM_SOURCE . '&utm_medium=diagnostics&utm_content=smtp';
		$host = self::public_site_host( $home_url );
		if ( '' !== $host ) {
			$url .= '&domain=' . rawurlencode( $host );
		}
		return $url;
	}

	/**
	 * Build the WenPai Data online verification URL for a given SecurityIntel row ID.
	 *
	 * @param string $item_id Security check row ID (`php_eol`, `wp_eol`, `wp_integrity`, `pkg_vuln`).
	 * @return string External URL or empty string if `$item_id` is unrecognized.
	 */
	public static function security_tool_url( string $item_id ): string {
		$map = array(
			'php_eol'      => 'https://data.wenpai.net/examples/eol',
			'wp_eol'       => 'https://data.wenpai.net/examples/eol',
			'wp_integrity' => 'https://data.wenpai.net/examples/wp-integrity',
			'pkg_vuln'     => 'https://data.wenpai.net/examples/pkg-vuln',
		);
		if ( ! isset( $map[ $item_id ] ) ) {
			return '';
		}
		return $map[ $item_id ]
			. '?utm_source=' . self::UTM_SOURCE
			. '&utm_medium=security_audit'
			. '&utm_content=' . rawurlencode( $item_id );
	}

	/**
	 * Return concise metadata for the 3 public ecosystem status & diagnostic tools.
	 *
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return list<array{id: string, label: string, href: string}>
	 */
	public static function audit_footer_tools( ?string $home_url = null ): array {
		return array(
			array(
				'id'    => 'link_auditor',
				'label' => function_exists( '__' ) ? __( '外链体检', 'wp-china-yes' ) : '外链体检',
				'href'  => self::link_auditor_url( $home_url ),
			),
			array(
				'id'    => 'email_domain_checker',
				'label' => function_exists( '__' ) ? __( '发信域名检测', 'wp-china-yes' ) : '发信域名检测',
				'href'  => self::email_domain_checker_url( $home_url ),
			),
			array(
				'id'    => 'cravatar_status',
				'label' => function_exists( '__' ) ? __( '头像状态页', 'wp-china-yes' ) : '头像状态页',
				'href'  => 'https://status.cravatar.com/?utm_source=' . self::UTM_SOURCE . '&utm_medium=diagnostics&utm_content=cravatar_status',
			),
		);
	}

	/**
	 * Append unified `utm_source` / `utm_medium` / `utm_content` parameters cleanly without
	 * clobbering existing query parameters or URL fragments.
	 *
	 * @param string $url     Destination HTTP(S) URL.
	 * @param string $medium  UTM medium (e.g. `services`, `diagnostics`).
	 * @param string $content UTM content slug (e.g. `workspace`, `modiqi_seo`, `xunlu_geo`).
	 * @return string
	 */
	public static function with_utm( string $url, string $medium, string $content ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		$fragment = '';
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}

		$base  = $url;
		$query = array();
		$q_pos = strpos( $url, '?' );
		if ( false !== $q_pos ) {
			$base = substr( $url, 0, $q_pos );
			parse_str( substr( $url, $q_pos + 1 ), $query );
		}

		if ( empty( $query['utm_source'] ) ) {
			$query['utm_source'] = self::UTM_SOURCE;
		}
		if ( '' !== $medium && empty( $query['utm_medium'] ) ) {
			$query['utm_medium'] = $medium;
		}
		if ( '' !== $content && empty( $query['utm_content'] ) ) {
			$query['utm_content'] = $content;
		}

		return $base . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) . $fragment;
	}
}
