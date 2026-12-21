<?php
/**
 * Public URL, DNS resolution, cURL DNS-pin helper, and SSRF / private-address validator.
 *
 * @package WenPai\PluginCore\Http
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Http;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Validates outbound URLs, resolves public DNS records, and builds cURL DNS-pin hooks.
 */
final class UrlValidator {

	private const BLOCKED_SUFFIXES = array( '.localhost', '.local', '.internal', '.arpa', '.home.arpa' );

	/**
	 * Statically validate a public URL syntax, scheme, host, port, and literal IP safety.
	 *
	 * @param string $url        Candidate URL.
	 * @param bool   $allow_http Whether http:// is permitted (default false: HTTPS only).
	 * @return array{scheme: string, host: string, port: int, path: string}|\WP_Error
	 */
	public static function validate_url_syntax( string $url, bool $allow_http = false ) {
		$trimmed = trim( $url );
		if ( '' === $trimmed || 1 === preg_match( '/[\x00-\x20\x7F]/', $trimmed ) ) {
			return new \WP_Error( 'wenpai_invalid_url', '远程 URL 为空或包含非法控制字符。' );
		}

		$parts = self::parse_url_parts( $trimmed );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new \WP_Error( 'wenpai_invalid_url', '远程 URL 格式无效或缺少主机名。' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return new \WP_Error( 'wenpai_invalid_url', '禁止在远程 URL 中携带账号或密码凭据。' );
		}

		$scheme  = strtolower( (string) $parts['scheme'] );
		$allowed = $allow_http ? array( 'https', 'http' ) : array( 'https' );
		if ( ! in_array( $scheme, $allowed, true ) ) {
			return new \WP_Error( 'wenpai_invalid_url', '远程 URL 必须使用安全的 HTTPS 协议。' );
		}

		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		if ( $port < 1 || $port > 65535 ) {
			return new \WP_Error( 'wenpai_invalid_url', '远程 URL 端口超出有效范围。' );
		}

		$ip_cand = trim( strtolower( rtrim( (string) $parts['host'], '.' ) ), '[]' );
		if ( '' === $ip_cand || 'localhost' === $ip_cand ) {
			return new \WP_Error( 'wenpai_private_address', '禁止访问本地回环主机。' );
		}
		foreach ( self::BLOCKED_SUFFIXES as $suffix ) {
			$len = strlen( $suffix );
			if ( strlen( $ip_cand ) > $len && substr( $ip_cand, -$len ) === $suffix ) {
				return new \WP_Error( 'wenpai_private_address', '禁止访问内网或保留域名后缀。' );
			}
		}

		if ( false !== filter_var( $ip_cand, FILTER_VALIDATE_IP ) ) {
			if ( ! self::is_public_ip( $ip_cand ) ) {
				return new \WP_Error( 'wenpai_private_address', '远程 URL 指向私有、回环或保留地址。' );
			}
		} elseif ( 1 === preg_match( '/^(?:0x[0-9a-f]+|\d+)(?:\.(?:0x[0-9a-f]+|\d+)){0,3}$/i', $ip_cand ) ) {
			return new \WP_Error( 'wenpai_private_address', '禁止使用非标准编码的 IP 字面量。' );
		}

		return array(
			'scheme' => $scheme,
			'host'   => $ip_cand,
			'port'   => $port,
			'path'   => isset( $parts['path'] ) && '' !== (string) $parts['path'] ? (string) $parts['path'] : '/',
		);
	}

	/**
	 * Validate URL and resolve all A/AAAA DNS records to verified public IPs at request time.
	 *
	 * @param string $url        Target URL.
	 * @param bool   $allow_http Whether http:// is permitted (default false).
	 * @return array{scheme: string, host: string, port: int, ips: array<int, string>}|\WP_Error
	 */
	public static function resolve_public_url( string $url, bool $allow_http = false ) {
		$meta = self::validate_url_syntax( $url, $allow_http );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}
		$ips = self::resolve_host( $meta['host'] );
		if ( array() === $ips ) {
			return new \WP_Error( 'wenpai_dns_failed', '远程主机 DNS 解析失败。' );
		}
		foreach ( $ips as $ip ) {
			if ( ! self::is_public_ip( $ip ) ) {
				return new \WP_Error( 'wenpai_private_address', '远程主机解析到了私有、回环或云元数据保留地址。' );
			}
		}
		return array(
			'scheme' => $meta['scheme'],
			'host'   => $meta['host'],
			'port'   => $meta['port'],
			'ips'    => array_values( array_unique( $ips ) ),
		);
	}

	/**
	 * Determine whether an IPv4 or IPv6 address is globally routable on the public Internet.
	 *
	 * @param string $ip Raw IPv4 or IPv6 literal (without brackets).
	 * @return bool
	 */
	public static function is_public_ip( string $ip ): bool {
		$clean = trim( $ip, '[]' );
		if ( false === filter_var( $clean, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		if ( false !== filter_var( $clean, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return self::is_public_ipv4( $clean );
		}

		$packed = function_exists( 'inet_pton' ) ? inet_pton( $clean ) : false;
		if ( ! is_string( $packed ) || 16 !== strlen( $packed ) ) {
			return false;
		}

		if (
			0 === strncmp( $packed, str_repeat( "\x00", 10 ) . "\xff\xff", 12 )
			|| 0 === strncmp( $packed, str_repeat( "\x00", 12 ), 12 )
			|| 0 === strncmp( $packed, "\x00\x64\xff\x9b" . str_repeat( "\x00", 8 ), 12 )
		) {
			$v4 = inet_ntop( (string) substr( $packed, 12, 4 ) );
			return is_string( $v4 ) && self::is_public_ipv4( $v4 );
		}

		if ( "\x20" === $packed[0] && "\x02" === $packed[1] ) {
			$v4 = inet_ntop( (string) substr( $packed, 2, 4 ) );
			if ( ! is_string( $v4 ) || ! self::is_public_ipv4( $v4 ) ) {
				return false;
			}
		}

		$b0 = ord( $packed[0] );
		$b1 = ord( $packed[1] );
		if ( ( $b0 & 0xFE ) === 0xFC || ( 0xFE === $b0 && ( $b1 & 0xC0 ) === 0x80 ) || 0xFF === $b0 || 0 === strncmp( $packed, "\x20\x01\x0d\xb8", 4 ) ) {
			return false;
		}

		return false !== filter_var( $clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}

	/**
	 * Resolve hostname to candidate IP literals (supports offline unit test filters).
	 *
	 * @param string $host Normalized hostname or IP literal.
	 * @return array<int, string>
	 */
	public static function resolve_host( string $host ): array {
		$pre = null;
		if ( function_exists( 'apply_filters' ) ) {
			$pre = apply_filters( 'wenpai_core_pre_resolve_host', null, $host );
			if ( null === $pre ) {
				$pre = apply_filters( 'wpbridge_pre_resolve_host', null, $host ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Backward compatibility with WPBridge DNS test hook.
			}
		}

		if ( is_array( $pre ) ) {
			$resolved = $pre;
		} elseif ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$resolved = array( $host );
		} else {
			$resolved = array();
			if ( function_exists( 'dns_get_record' ) && defined( 'DNS_A' ) && defined( 'DNS_AAAA' ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record emits E_WARNING on NXDOMAIN / offline sandbox.
				$records = @dns_get_record( $host, DNS_A | DNS_AAAA );
				if ( is_array( $records ) ) {
					foreach ( $records as $record ) {
						$ip = isset( $record['ip'] ) ? $record['ip'] : ( isset( $record['ipv6'] ) ? $record['ipv6'] : '' );
						if ( is_string( $ip ) && '' !== $ip ) {
							$resolved[] = $ip;
						}
					}
				}
			}
			if ( array() === $resolved && function_exists( 'gethostbynamel' ) ) {
				$v4       = gethostbynamel( $host );
				$resolved = is_array( $v4 ) ? $v4 : array();
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$resolved = apply_filters( 'wenpai_core_resolve_host', $resolved, $host );
		}
		if ( ! is_array( $resolved ) ) {
			return array();
		}

		return array_values(
			array_filter(
				$resolved,
				static function ( $ip ): bool {
					return is_string( $ip ) && false !== filter_var( trim( $ip, '[]' ), FILTER_VALIDATE_IP );
				}
			)
		);
	}

	/**
	 * Build `http_api_curl` callback pinning DNS resolution and observing CURLINFO_PRIMARY_IP.
	 *
	 * @param string               $url         Request URL.
	 * @param array<string, mixed> $target      Resolved target from resolve_public_url().
	 * @param bool                 $pin_applied Reference flag set to true when cURL pin executes.
	 * @param string               $peer_ip     Reference populated with connected peer IP.
	 * @return callable
	 */
	public static function build_curl_pin_callback( string $url, array $target, bool &$pin_applied, string &$peer_ip ): callable {
		$ip   = (string) $target['ips'][0];
		$port = (int) $target['port'];
		$host = (string) $target['host'];

		return static function ( $handle, $parsed_args, $request_url ) use ( $url, $host, $ip, $port, &$pin_applied, &$peer_ip ): void {
			if ( $request_url !== $url || ( $parsed_args['_wenpai_pin_ip'] ?? '' ) !== $ip ) {
				return;
			}
			$pinned = false !== strpos( $ip, ':' ) ? ( '[' . $ip . ']' ) : $ip;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Required for request-time DNS pinning.
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':' . $port . ':' . $pinned ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Prevent ambient proxy bypass.
			curl_setopt( $handle, CURLOPT_PROXY, '' );
			if ( defined( 'CURLOPT_NOPROXY' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Prevent ambient proxy bypass.
				curl_setopt( $handle, CURLOPT_NOPROXY, '*' );
			}
			$progress_opt = defined( 'CURLOPT_XFERINFOFUNCTION' )
				? (int) constant( 'CURLOPT_XFERINFOFUNCTION' )
				: ( defined( 'CURLOPT_PROGRESSFUNCTION' ) ? CURLOPT_PROGRESSFUNCTION : 0 );
			if ( 0 !== $progress_opt && defined( 'CURLINFO_PRIMARY_IP' ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Observe connected peer IP.
				curl_setopt( $handle, CURLOPT_NOPROGRESS, false );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Observe connected peer IP.
				curl_setopt(
					$handle,
					$progress_opt,
					static function ( $curl ) use ( &$peer_ip ): int {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo -- Verify connected peer IP.
						$cur = curl_getinfo( $curl, CURLINFO_PRIMARY_IP );
						if ( is_string( $cur ) && '' !== $cur ) {
							$peer_ip = $cur;
						}
						return 0;
					}
				);
			}
			$pin_applied = true;
		};
	}

	/**
	 * Resolve a redirect Location header against current URL.
	 *
	 * @param string $location Location header value.
	 * @param string $base     Current absolute URL.
	 * @return string|\WP_Error
	 */
	public static function resolve_redirect_url( string $location, string $base ) {
		if ( 1 === preg_match( '#^https?://#i', $location ) ) {
			return $location;
		}
		$parts = self::parse_url_parts( $base );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new \WP_Error( 'wenpai_invalid_redirect', '无法解析重定向基准地址。' );
		}
		if ( 0 === strpos( $location, '//' ) ) {
			return $parts['scheme'] . ':' . $location;
		}
		$auth = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
		if ( 0 === strpos( $location, '/' ) ) {
			return $auth . $location;
		}
		$dir = isset( $parts['path'] ) ? rtrim( str_replace( '\\', '/', dirname( (string) $parts['path'] ) ), '/' ) : '';
		return $auth . $dir . '/' . $location;
	}

	/**
	 * Compute normalized `scheme://host:port` origin key.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	public static function origin( string $url ): string {
		$parts = self::parse_url_parts( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = isset( $parts['host'] ) ? strtolower( trim( (string) $parts['host'], '[]' ) ) : '';
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
		return $scheme . '://' . $host . ':' . $port;
	}

	/**
	 * Check whether an IPv4 address is globally routable (including RFC 6598 CGNAT & benchmark exclusions).
	 *
	 * @param string $ipv4 Valid IPv4 literal.
	 * @return bool
	 */
	private static function is_public_ipv4( string $ipv4 ): bool {
		if ( false === filter_var( $ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return false;
		}
		$long = ip2long( $ipv4 );
		return false !== $long
			&& ( $long & ip2long( '255.192.0.0' ) ) !== ip2long( '100.64.0.0' )
			&& ( $long & ip2long( '255.254.0.0' ) ) !== ip2long( '198.18.0.0' );
	}

	/**
	 * Parse URL components via wp_parse_url() with PHP parse_url() fallback.
	 *
	 * @param string $url URL string.
	 * @return array<string, mixed>|false
	 */
	private static function parse_url_parts( string $url ) {
		$parsed = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline CLI bootstrap fallback.
		return is_array( $parsed ) ? $parsed : false;
	}
}
