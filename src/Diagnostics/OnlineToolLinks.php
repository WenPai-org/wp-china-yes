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
	 * @param string      $content  UTM content slug (e.g. `slow_resource` or `public_assets`).
	 * @return string
	 */
	public static function link_auditor_url( ?string $home_url = null, string $content = 'slow_resource' ): string {
		$slug = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $content ) ) );
		$url  = self::with_utm( 'https://admincdn.com/lab/link-auditor/', 'diagnostics', '' !== $slug ? $slug : 'slow_resource' );
		$host = self::public_site_host( $home_url );
		if ( '' !== $host ) {
			$url .= '&url=' . rawurlencode( $host ) . '&autorun=1';
		}
		return $url;
	}

	/**
	 * Build the WPCY online mirror/node checker URL with unified UTM parameters and optional public-host auto-fill.
	 *
	 * @param string      $content  UTM content slug (e.g. `wporg` or `probes`).
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return string
	 */
	public static function wpcy_checker_url( string $content = 'probes', ?string $home_url = null ): string {
		$slug = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $content ) ) );
		$url  = self::with_utm( 'https://wpcy.com/checker', 'diagnostics', '' !== $slug ? $slug : 'probes' );
		$host = self::public_site_host( $home_url );
		if ( '' !== $host ) {
			$url .= '&site=' . rawurlencode( $host );
		}
		return $url;
	}

	/**
	 * Build the adminCDN Lab toolbox URL with unified UTM parameters.
	 *
	 * @param string $content UTM content slug (e.g. `conflicts`).
	 * @return string
	 */
	public static function admincdn_lab_url( string $content = 'conflicts' ): string {
		$slug = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $content ) ) );
		return self::with_utm( 'https://admincdn.com/lab/', 'diagnostics', '' !== $slug ? $slug : 'conflicts' );
	}

	/**
	 * Build the Cravatar site avatar audit URL with optional public-host auto-fill.
	 *
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return string
	 */
	public static function cravatar_site_audit_url( ?string $home_url = null ): string {
		$url  = self::with_utm( 'https://cravatar.com/site-audit/', 'diagnostics', 'avatar' );
		$host = self::public_site_host( $home_url );
		if ( '' !== $host ) {
			$url .= '&url=' . rawurlencode( $host ) . '&autorun=1';
		}
		return $url;
	}

	/**
	 * Build the feiMail online DNS (SPF/DKIM/DMARC/MX) diagnostic URL with optional public-host auto-fill.
	 *
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return string
	 */
	public static function feimail_dns_url( ?string $home_url = null ): string {
		$url  = self::with_utm( 'https://feimail.com/dns/', 'diagnostics', 'smtp' );
		$host = self::public_site_host( $home_url );
		if ( '' !== $host ) {
			$url .= '&domain=' . rawurlencode( $host ) . '&autorun=1';
		}
		return $url;
	}

	/**
	 * Build the feiMail online SMTP diagnostic tool URL with optional public-host auto-fill.
	 *
	 * @param string|null $smtp_host Optional explicit SMTP host or URL override (for tests).
	 * @return string
	 */
	public static function feimail_smtp_url( ?string $smtp_host = null ): string {
		$url  = self::with_utm( 'https://feimail.com/smtp/', 'diagnostics', 'smtp' );
		$host = self::public_site_host( $smtp_host );
		if ( '' !== $host ) {
			$url .= '&host=' . rawurlencode( $host ) . '&autorun=1';
		}
		return $url;
	}

	/**
	 * Build the canonical email domain checker URL (`feimail.com/dns/`) with optional public-host auto-fill.
	 *
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return string
	 */
	public static function email_domain_checker_url( ?string $home_url = null ): string {
		return self::feimail_dns_url( $home_url );
	}

	/**
	 * Build a `tools.modiqi.com/tools/<slug>` detector URL with unified UTM and optional public-host auto-fill.
	 *
	 * @param string      $tool_slug Detector slug (e.g. `http-security`, `sitemap`, `ai-crawlers`, `wp-speed-fonts`).
	 * @param string      $content   Optional UTM content slug (defaults to underscored tool slug).
	 * @param string|null $home_url  Optional explicit URL override (for tests).
	 * @return string
	 */
	public static function modiqi_tool_url( string $tool_slug, string $content = '', ?string $home_url = null ): string {
		$slug = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $tool_slug ) ) );
		if ( '' === $slug ) {
			return self::with_utm( 'https://tools.modiqi.com/', 'diagnostics', 'modiqi_tools' );
		}

		$utm_content = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $content ) ) );
		if ( '' === $utm_content ) {
			$utm_content = str_replace( '-', '_', $slug );
		}

		$url  = self::with_utm( 'https://tools.modiqi.com/tools/' . $slug, 'diagnostics', $utm_content );
		$host = self::public_site_host( $home_url );
		if ( '' !== $host ) {
			$url .= '&q=' . rawurlencode( $host ) . '&autorun=1';
		}
		return $url;
	}

	/**
	 * Return curated WordPress-focused open diagnostic tools on `tools.modiqi.com`.
	 *
	 * @param string|null $home_url Optional explicit URL override (for tests).
	 * @return list<array{id: string, icon: string, brand: string, title: string, tip: string, btn_label: string, href: string}>
	 */
	public static function modiqi_tools_catalog( ?string $home_url = null ): array {
		$t = static function ( string $text ): string {
			return function_exists( '__' ) ? __( $text, 'wp-china-yes' ) : $text; // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- standalone fallback wrapper.
		};

		return array(
			array(
				'id'        => 'wp_speed_fonts',
				'icon'      => 'flash',
				'brand'     => '',
				'title'     => $t( 'WordPress 速度与字体体检' ),
				'tip'       => $t( '分析站点加载性能、网页字体阻塞与前端静态资源优化项。' ),
				'btn_label' => $t( '开始体检' ),
				'href'      => self::modiqi_tool_url( 'wp-speed-fonts', 'modiqi_wp_speed_fonts', $home_url ),
			),
			array(
				'id'        => 'http_security',
				'icon'      => 'shield-check',
				'brand'     => '',
				'title'     => $t( 'DNS 与安全响应头检测' ),
				'tip'       => $t( '检查 HTTPS、HSTS、CSP 等 HTTP 安全响应头与 DNS 解析配置。' ),
				'btn_label' => $t( '检测响应头' ),
				'href'      => self::modiqi_tool_url( 'http-security', 'modiqi_http_security', $home_url ),
			),
			array(
				'id'        => 'ai_crawlers',
				'icon'      => 'search',
				'brand'     => '',
				'title'     => $t( 'AI 爬虫与 llms.txt 检测' ),
				'tip'       => $t( '核查站点 robots.txt、llms.txt 与主流 AI 检索爬虫抓取策略。' ),
				'btn_label' => $t( '检测抓取' ),
				'href'      => self::modiqi_tool_url( 'ai-crawlers', 'modiqi_ai_crawlers', $home_url ),
			),
			array(
				'id'        => 'modiqi_hub',
				'icon'      => 'tools',
				'brand'     => 'modiqi',
				'title'     => $t( '莫蒂奇开放工具（70+ 站长与开发工具）' ),
				'tip'       => $t( '提供建站体检、DNS 与安全核验、AI 抓取检测及常用开发在线小工具，免费直用。' ),
				'btn_label' => $t( '打开工具箱' ),
				'href'      => self::with_utm( 'https://tools.modiqi.com/', 'diagnostics', 'modiqi_tools' ),
			),
		);
	}

	/**
	 * Build the WenPai Data online verification URL for a given SecurityIntel row ID.
	 *
	 * Appends `?q=<filter>` (current PHP/WP branch, core file path, or package slug) so
	 * `data.wenpai.net/examples/*` auto-filters on arrival.
	 *
	 * @param string      $item_id Security check row ID (`php_eol`, `wp_eol`, `wp_integrity`, `pkg_vuln`).
	 * @param string|null $query   Optional explicit filter override (e.g. modified file path or package slug).
	 * @return string External URL or empty string if `$item_id` is unrecognized.
	 */
	public static function security_tool_url( string $item_id, ?string $query = null ): string {
		$map = array(
			'php_eol'      => 'https://data.wenpai.net/examples/eol.html',
			'wp_eol'       => 'https://data.wenpai.net/examples/eol.html',
			'wp_integrity' => 'https://data.wenpai.net/examples/wp-integrity.html',
			'pkg_vuln'     => 'https://data.wenpai.net/examples/pkg-vuln.html',
		);
		if ( ! isset( $map[ $item_id ] ) ) {
			return '';
		}
		$filter = null !== $query ? trim( $query ) : '';
		if ( '' === $filter ) {
			$filter = self::default_security_tool_query( $item_id );
		}
		$url = $map[ $item_id ]
			. '?utm_source=' . self::UTM_SOURCE
			. '&utm_medium=security_audit'
			. '&utm_content=' . rawurlencode( $item_id );
		if ( '' !== $filter ) {
			$url .= '&q=' . rawurlencode( $filter );
		}
		return $url;
	}

	/**
	 * Derive the default `?q=` filter string for WenPai Data security tools from runtime versions.
	 *
	 * @param string $item_id Security check row ID.
	 * @return string
	 */
	private static function default_security_tool_query( string $item_id ): string {
		if ( 'php_eol' === $item_id ) {
			return 'php ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
		}
		if ( 'wp_eol' === $item_id ) {
			$wp_ver = isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) ? $GLOBALS['wp_version'] : '';
			if ( 1 === preg_match( '/^(\d+\.\d+)/', $wp_ver, $m ) ) {
				return 'WordPress ' . $m[1];
			}
			return 'WordPress';
		}
		if ( 'wp_integrity' === $item_id ) {
			return 'index.php';
		}
		if ( 'pkg_vuln' === $item_id ) {
			return 'WordPress';
		}
		return '';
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
