<?php
/**
 * Allowlisted WenPai plugin package resolver and in-place WordPress installer.
 *
 * Queries `updates.wenpai.net/api/v1/catalog?slugs=...` (with clean fallback to
 * per-slug `updates.wenpai.net/api/v1/plugins/{slug}`) strictly on demand, with
 * transient caching and offline-mode guard, and installs verified HTTPS ZIP
 * packages through WordPress core `Plugin_Upgrader`.
 *
 * @package WenPai\PluginCore\Ecosystem
 * @since   0.4.0
 */

namespace WenPai\PluginCore\Ecosystem;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Resolves allowlisted package URLs from `updates.wenpai.net` and installs plugins safely.
 */
final class PackageInstaller {

	const BRIDGE_CATALOG_URL = 'https://updates.wenpai.net/api/v1/catalog';
	const BRIDGE_API_PREFIX  = 'https://updates.wenpai.net/api/v1/plugins/';
	const CATALOG_TRANSIENT  = 'wenpai_wpb_catalog_v1';
	const HTTP_USER_AGENT    = 'WenPai-Plugin-Core/0.4.5';

	/**
	 * Allowed HTTPS hosts for one-click package downloads.
	 *
	 * @var string[]
	 */
	private static $allowed_hosts = array(
		'updates.wenpai.net',
		'downloads.feicode.com',
		'downloads.wordpress.org',
		'releases.wenpai.net',
	);

	/**
	 * Sanitizes a plugin slug without requiring WordPress to be bootstrapped.
	 *
	 * @param string $slug Raw slug.
	 * @return string
	 */
	public static function clean_slug( string $slug ): string {
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $slug );
		}
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $slug ) );
	}

	/**
	 * Checks whether offline mode is forced via constant or environment variable.
	 *
	 * @return bool
	 */
	public static function is_offline_mode(): bool {
		if ( defined( 'WENPAI_OFFLINE_MODE' ) && WENPAI_OFFLINE_MODE ) {
			return true;
		}
		if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) {
			return true;
		}
		$env = getenv( 'WENPAI_OFFLINE_MODE' );
		return is_string( $env ) && in_array( strtolower( trim( $env ) ), array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Verifies that a remote ZIP URL uses HTTPS and an allowlisted WenPai/WordPress host.
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_allowed_package_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline unit test fallback.
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) ) {
			return false;
		}
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		return in_array( $host, self::$allowed_hosts, true );
	}

	/**
	 * Normalizes legacy WenPai author aliases to `文派开源` while preserving partner authors.
	 *
	 * @param string $raw      Raw author string from plugin header or remote API.
	 * @param string $fallback Default author fallback.
	 * @return string
	 */
	public static function normalize_author( string $raw, string $fallback = '文派开源' ): string {
		$stripped = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $raw ) : strip_tags( $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Offline unit test fallback.
		$clean    = trim( (string) $stripped );
		if ( '' === $clean ) {
			return $fallback;
		}
		$lower   = strtolower( $clean );
		$aliases = array(
			'wenpai',
			'wenpai.org',
			'wpcy',
			'wpcy.com',
			'wpmultisite',
			'wpmultisite.com',
			'wpslug.com',
			'文派',
			'文派生态',
			'文派开源',
			'文派开源社区',
		);
		if ( in_array( $lower, $aliases, true ) || in_array( $clean, $aliases, true ) ) {
			return '文派开源';
		}
		return $clean;
	}

	/**
	 * Normalizes author profile URL for WenPai open-source authors.
	 *
	 * @param string $author  Normalized author display name.
	 * @param string $raw_url Raw author profile URL.
	 * @return string
	 */
	public static function normalize_author_profile( string $author, string $raw_url ): string {
		if ( '文派开源' === $author ) {
			return 'https://wenpai.org';
		}
		$url = trim( $raw_url );
		return '' !== $url ? $url : 'https://wenpai.org';
	}

	/**
	 * Queries `updates.wenpai.net/api/v1/plugins/{slug}` with 15-minute transient caching.
	 *
	 * @param string $slug Plugin slug.
	 * @return array<string, mixed>
	 */
	public static function fetch_bridge_metadata( string $slug ): array {
		$clean = self::clean_slug( $slug );
		if ( '' === $clean || self::is_offline_mode() || ! function_exists( 'wp_remote_get' ) ) {
			return array();
		}
		$cache_key = 'wenpai_wpb_meta_' . md5( $clean );
		if ( function_exists( 'get_site_transient' ) ) {
			$cached = get_site_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$resp = wp_remote_get(
			self::BRIDGE_API_PREFIX . rawurlencode( $clean ),
			array(
				'timeout'    => 5,
				'sslverify'  => true,
				'user-agent' => self::HTTP_USER_AGENT,
				'headers'    => array(
					'Accept'     => 'application/json',
					'User-Agent' => self::HTTP_USER_AGENT,
				),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			if ( function_exists( 'set_site_transient' ) ) {
				set_site_transient( $cache_key, array(), 300 );
			}
			return array();
		}
		$decoded = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$data    = is_array( $decoded ) ? $decoded : array();
		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient( $cache_key, $data, 900 );
		}
		return $data;
	}

	/**
	 * Fetches compact release metadata for catalog slugs via single batch request (cached 30 minutes),
	 * with clean fallback to per-slug `/api/v1/plugins/{slug}` queries.
	 *
	 * Only invoked when an administrator explicitly opens `plugin-install.php?tab=wenpai`.
	 *
	 * @param string[] $slugs         Catalog slugs.
	 * @param bool     $force_refresh Bypass site transient cache when true.
	 * @return array<string, array<string, mixed>>
	 */
	public static function fetch_catalog_metadata( array $slugs, bool $force_refresh = false ): array {
		if ( self::is_offline_mode() || empty( $slugs ) ) {
			return array();
		}

		$clean_slugs = array();
		foreach ( $slugs as $slug ) {
			$clean = self::clean_slug( (string) $slug );
			if ( '' !== $clean && ! in_array( $clean, $clean_slugs, true ) ) {
				$clean_slugs[] = $clean;
			}
		}
		if ( empty( $clean_slugs ) ) {
			return array();
		}

		if ( ! $force_refresh && function_exists( 'get_site_transient' ) ) {
			$cached = get_site_transient( self::CATALOG_TRANSIENT );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$result = self::fetch_catalog_batch( $clean_slugs );
		if ( null === $result ) {
			$result = self::fetch_catalog_per_slug( $clean_slugs );
		}

		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient( self::CATALOG_TRANSIENT, $result, ! empty( $result ) ? 1800 : 300 );
		}
		return $result;
	}

	/**
	 * Queries the single-request batch catalog endpoint `/api/v1/catalog?slugs=...`.
	 *
	 * Returns null on transport/HTTP/schema failure so callers can fall back to per-slug lookups.
	 *
	 * @param string[] $clean_slugs Pre-sanitized non-empty unique plugin slugs.
	 * @return array<string, array<string, mixed>>|null
	 */
	private static function fetch_catalog_batch( array $clean_slugs ): ?array {
		if ( ! function_exists( 'wp_remote_get' ) ) {
			return null;
		}
		$url  = self::BRIDGE_CATALOG_URL . '?slugs=' . rawurlencode( implode( ',', $clean_slugs ) );
		$resp = wp_remote_get(
			$url,
			array(
				'timeout'    => 5,
				'sslverify'  => true,
				'user-agent' => self::HTTP_USER_AGENT,
				'headers'    => array(
					'Accept'     => 'application/json',
					'User-Agent' => self::HTTP_USER_AGENT,
				),
			)
		);
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return null;
		}
		$decoded = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( ! is_array( $decoded ) || ! isset( $decoded['plugins'] ) || ! is_array( $decoded['plugins'] ) ) {
			return null;
		}
		$map = array();
		foreach ( $decoded['plugins'] as $item ) {
			if ( ! is_array( $item ) || empty( $item['slug'] ) ) {
				continue;
			}
			$item_slug = self::clean_slug( (string) $item['slug'] );
			if ( '' === $item_slug ) {
				continue;
			}
			$map[ $item_slug ] = self::compact_release_entry( $item );
		}
		return $map;
	}

	/**
	 * Fallback per-slug fetcher querying `/api/v1/plugins/{slug}` in parallel when available.
	 *
	 * @param string[] $clean_slugs Pre-sanitized non-empty unique plugin slugs.
	 * @return array<string, array<string, mixed>>
	 */
	private static function fetch_catalog_per_slug( array $clean_slugs ): array {
		$result = array();
		if ( class_exists( '\WpOrg\Requests\Requests' ) ) {
			$requests = array();
			foreach ( $clean_slugs as $clean ) {
				$requests[ $clean ] = array(
					'url'     => self::BRIDGE_API_PREFIX . rawurlencode( $clean ),
					'type'    => 'GET',
					'headers' => array(
						'Accept'     => 'application/json',
						'User-Agent' => self::HTTP_USER_AGENT,
					),
				);
			}
			try {
				$responses = \WpOrg\Requests\Requests::request_multiple(
					$requests,
					array(
						'timeout'         => 3.5,
						'connect_timeout' => 2.5,
						'verify'          => true,
					)
				);
				foreach ( $responses as $slug => $resp ) {
					if ( is_object( $resp ) && isset( $resp->status_code ) && 200 === (int) $resp->status_code && ! empty( $resp->body ) ) {
						$decoded = json_decode( (string) $resp->body, true );
						if ( is_array( $decoded ) ) {
							$result[ (string) $slug ] = self::compact_release_entry( $decoded );
						}
					}
				}
			} catch ( \Throwable $e ) {
				$result = array();
			}
			return $result;
		}

		if ( function_exists( 'wp_remote_get' ) ) {
			foreach ( $clean_slugs as $clean ) {
				$resp = wp_remote_get(
					self::BRIDGE_API_PREFIX . rawurlencode( $clean ),
					array(
						'timeout'    => 3.5,
						'sslverify'  => true,
						'user-agent' => self::HTTP_USER_AGENT,
						'headers'    => array(
							'Accept'     => 'application/json',
							'User-Agent' => self::HTTP_USER_AGENT,
						),
					)
				);
				if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
					continue;
				}
				$decoded = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
				if ( is_array( $decoded ) ) {
					$result[ $clean ] = self::compact_release_entry( $decoded );
				}
			}
		}

		return $result;
	}

	/**
	 * Safely installs an allowlisted WenPai plugin package via WordPress Plugin_Upgrader.
	 *
	 * @param string $slug         Plugin directory slug.
	 * @param bool   $activate     Whether to activate immediately after installation.
	 * @param bool   $network_wide Whether to activate network-wide on multisite.
	 * @return array<string, mixed>
	 */
	public static function install_plugin( string $slug, bool $activate = false, bool $network_wide = false ): array {
		$clean = self::clean_slug( $slug );
		if ( '' === $clean ) {
			return array(
				'ok'      => false,
				'message' => '插件标识无效。',
			);
		}
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'install_plugins' ) ) {
			return array(
				'ok'      => false,
				'message' => '当前账号缺少安装插件权限。',
			);
		}
		$meta     = self::fetch_bridge_metadata( $clean );
		$download = isset( $meta['download_link'] ) ? (string) $meta['download_link'] : '';
		if ( ! self::is_allowed_package_url( $download ) ) {
			return array(
				'ok'           => false,
				'needs_manual' => true,
				'message'      => '该组件暂未提供公开安装包，已为你定位到文派插件目录。',
			);
		}

		if ( ! class_exists( '\Plugin_Upgrader', false ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! class_exists( '\Plugin_Upgrader', false ) || ! class_exists( '\Automatic_Upgrader_Skin', false ) ) {
			return array(
				'ok'      => false,
				'message' => 'WordPress 安装器当前不可用。',
			);
		}

		$skin     = new \Automatic_Upgrader_Skin();
		$upgrader = new \Plugin_Upgrader( $skin );
		$res      = $upgrader->install( $download );
		if ( true !== $res ) {
			$err_msg = is_wp_error( $res ) ? $res->get_error_message() : '安装包写入失败，请检查文件权限。';
			return array(
				'ok'      => false,
				'message' => $err_msg,
			);
		}

		$plugin_file = $upgrader->plugin_info();
		if ( $activate && is_string( $plugin_file ) && '' !== $plugin_file && function_exists( 'activate_plugin' ) ) {
			activate_plugin( $plugin_file, '', $network_wide );
		}

		return array(
			'ok'          => true,
			'plugin_file' => is_string( $plugin_file ) ? $plugin_file : '',
			'message'     => $activate ? '已安装并启用插件。' : '插件安装完成。',
		);
	}

	/**
	 * Sanitizes remote plugin banners, preserving only valid HTTPS `low` and `high` URLs.
	 *
	 * @param mixed $raw Raw banners value from remote bridge payload.
	 * @return array<string, string>
	 */
	public static function sanitize_banners( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$banners = array();
		foreach ( array( 'low', 'high' ) as $k ) {
			if ( empty( $raw[ $k ] ) || ! is_string( $raw[ $k ] ) ) {
				continue;
			}
			$url   = trim( $raw[ $k ] );
			$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline unit test fallback.
			if ( is_array( $parts ) && 'https' === strtolower( (string) ( $parts['scheme'] ?? '' ) ) && ! empty( $parts['host'] ) ) {
				$banners[ $k ] = $url;
			}
		}
		return $banners;
	}

	/**
	 * Extracts only the fields needed for native WordPress plugin cards.
	 *
	 * @param array<string, mixed> $decoded Decoded remote bridge payload.
	 * @return array<string, mixed>
	 */
	private static function compact_release_entry( array $decoded ): array {
		$dl    = isset( $decoded['download_link'] ) ? (string) $decoded['download_link'] : '';
		$icons = array();
		if ( isset( $decoded['icons'] ) && is_array( $decoded['icons'] ) ) {
			foreach ( array( 'svg', '2x', '1x', 'default' ) as $k ) {
				if ( ! empty( $decoded['icons'][ $k ] ) && is_string( $decoded['icons'][ $k ] ) ) {
					$icons[ $k ] = $decoded['icons'][ $k ];
				}
			}
		}
		$author_profile = ! empty( $decoded['author_profile'] )
			? (string) $decoded['author_profile']
			: ( ! empty( $decoded['author_uri'] ) ? (string) $decoded['author_uri'] : '' );

		return array(
			'version'        => isset( $decoded['version'] ) ? (string) $decoded['version'] : '',
			'download_link'  => self::is_allowed_package_url( $dl ) ? $dl : '',
			'last_updated'   => isset( $decoded['last_updated'] ) ? (string) $decoded['last_updated'] : '',
			'requires'       => isset( $decoded['requires'] ) ? (string) $decoded['requires'] : '',
			'tested'         => isset( $decoded['tested'] ) ? (string) $decoded['tested'] : '',
			'requires_php'   => isset( $decoded['requires_php'] ) ? (string) $decoded['requires_php'] : '',
			'author'         => isset( $decoded['author'] ) ? (string) $decoded['author'] : '',
			'author_profile' => $author_profile,
			'icons'          => $icons,
			'banners'        => self::sanitize_banners( $decoded['banners'] ?? array() ),
		);
	}
}
