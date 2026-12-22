<?php
/**
 * Plugin update modal formatter, broken SVG icon stripper, local header/readme
 * overlay, and safe Markdown-to-HTML converter (ARCH-STD-2026-15 §2.1).
 *
 * @package WenPai\PluginCore\Updater
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Updater;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Formats `plugins_api` modal metadata and normalizes update assets.
 */
final class UpdaterInfoFormatter {

	/**
	 * Strip broken remote `svg` icon keys and ensure HTTPS product homepage fallback.
	 *
	 * @param array<string, string> $icons        Icon map from update server.
	 * @param string                $url          Candidate product URL.
	 * @param string                $fallback_url Fallback homepage URL.
	 * @return array{icons: array<string, string>, url: string}
	 */
	public static function normalize_assets( array $icons, string $url = '', string $fallback_url = '' ): array {
		unset( $icons['svg'] );

		$clean_icons = array();
		foreach ( $icons as $key => $icon_url ) {
			if ( is_string( $key ) && is_string( $icon_url ) && 0 === strpos( trim( $icon_url ), 'https://' ) ) {
				$clean_icons[ $key ] = trim( $icon_url );
			}
		}

		$candidate = trim( $url );
		$clean_url = ( '' !== $candidate && 0 === strpos( $candidate, 'https://' ) ) ? $candidate : trim( $fallback_url );

		return array(
			'icons' => $clean_icons,
			'url'   => $clean_url,
		);
	}

	/**
	 * Build `stdClass` plugin information modal payload and overlay local shipped headers/readme.txt.
	 *
	 * @param array<string, mixed> $remote         Remote `/plugins/<slug>/info` payload (may be empty on offline fallback).
	 * @param string               $plugin_file    Plugin basename (e.g. 'wpslug/wpslug.php').
	 * @param string               $slug           Plugin slug.
	 * @param string               $version        Current installed version.
	 * @param string               $home_url       Fallback product homepage URL.
	 * @param callable|null        $brand_callback Optional whitelabel brand name callback fn(): string.
	 * @param string               $plugins_root   Optional custom WP_PLUGIN_DIR override for offline unit tests.
	 * @return \stdClass|null
	 */
	public static function build_plugin_info(
		array $remote,
		string $plugin_file,
		string $slug,
		string $version,
		string $home_url = '',
		$brand_callback = null,
		string $plugins_root = ''
	): ?\stdClass {
		$root        = '' !== $plugins_root
			? rtrim( $plugins_root, '/\\' )
			: ( defined( 'WP_PLUGIN_DIR' ) ? rtrim( (string) WP_PLUGIN_DIR, '/\\' ) : '' );
		$plugin_path = '' !== $root ? ( $root . '/' . ltrim( $plugin_file, '/\\' ) ) : '';
		$local_hdr   = self::read_local_plugin_headers( $plugin_path );

		if ( array() === $remote && array() === $local_hdr ) {
			return null;
		}

		$assets = self::normalize_assets(
			isset( $remote['icons'] ) && is_array( $remote['icons'] ) ? $remote['icons'] : array(),
			isset( $remote['homepage'] ) && is_string( $remote['homepage'] ) ? $remote['homepage'] : '',
			$home_url
		);

		$sections = array();
		if ( isset( $remote['sections'] ) && is_array( $remote['sections'] ) ) {
			foreach ( $remote['sections'] as $sec_key => $sec_val ) {
				if ( is_string( $sec_key ) && is_string( $sec_val ) ) {
					$sections[ $sec_key ] = self::markdown_to_html( $sec_val );
				}
			}
		}

		$info                = new \stdClass();
		$info->name          = isset( $remote['name'] ) && is_string( $remote['name'] ) ? $remote['name'] : $slug;
		$info->slug          = $slug;
		$info->version       = isset( $remote['version'] ) && is_string( $remote['version'] ) && '' !== trim( $remote['version'] )
			? trim( $remote['version'] )
			: $version;
		$info->author        = isset( $remote['author'] ) && is_string( $remote['author'] ) ? $remote['author'] : '文派开源';
		$info->homepage      = $assets['url'];
		$info->download_link = isset( $remote['download_link'] ) && is_string( $remote['download_link'] ) && 0 === strpos( $remote['download_link'], 'https://' )
			? $remote['download_link']
			: '';
		$info->requires      = isset( $remote['requires'] ) && is_string( $remote['requires'] ) ? $remote['requires'] : '';
		$info->tested        = isset( $remote['tested'] ) && is_string( $remote['tested'] ) ? $remote['tested'] : '';
		$info->requires_php  = isset( $remote['requires_php'] ) && is_string( $remote['requires_php'] ) ? $remote['requires_php'] : '';
		$info->last_updated  = isset( $remote['last_updated'] ) && is_string( $remote['last_updated'] ) ? $remote['last_updated'] : '';
		$info->icons         = $assets['icons'];
		$info->banners       = isset( $remote['banners'] ) && is_array( $remote['banners'] ) ? $remote['banners'] : array();
		$info->sections      = $sections;
		$info->external      = true;

		return self::overlay_local_metadata( $info, $plugin_path, $local_hdr, $brand_callback, $home_url );
	}

	/**
	 * Convert a safe subset of release Markdown to escaped HTML (stripping feicode-ai notes & Checksums tables).
	 *
	 * @param string $text Raw Markdown or HTML section string.
	 * @return string
	 */
	public static function markdown_to_html( string $text ): string {
		$trimmed_all = trim( $text );
		if ( '' === $trimmed_all ) {
			return '';
		}
		if ( 0 === strpos( $trimmed_all, '<' ) && 0 !== strpos( $trimmed_all, '<!--' ) ) {
			if ( function_exists( 'wp_kses_post' ) ) {
				return (string) wp_kses_post( $text );
			}
			$stripped = (string) preg_replace( '#<(script|style|iframe|object|embed)\\b[^>]*>.*?</\\1>#is', '', $text );
			return (string) preg_replace( "#\\son[a-z]+\\s*=\\s*(?:\"[^\"]*\"|'[^']*'|[^\\s>]+)#i", '', $stripped );
		}

		$clean = (string) preg_replace( '/---\s*\n\s*<!--\s*feicode-ai.*$/s', '', $text );
		$clean = (string) preg_replace( '/<!--\s*feicode-ai.*?-->/s', '', $clean );
		$clean = (string) preg_replace( '/^###?\s+Checksums\s*\n+(?:\|.*\n?)+/mi', '', $clean );
		$clean = (string) preg_replace( '/^##\s+\S+\s+v[\d.]+\S*\s*\n+/m', '', $clean );
		$clean = (string) preg_replace( '/^###?\s+What\'s Changed\s*\n+/mi', '', $clean );

		$lines = explode( "\n", str_replace( "\r\n", "\n", $clean ) );
		$html  = '';
		$in_ul = false;

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );
			if ( '' === $trimmed ) {
				if ( $in_ul ) {
					$html .= "</ul>\n";
					$in_ul = false;
				}
				continue;
			}

			if ( 1 === preg_match( '/^(#{2,4})\s+(.+)$/', $trimmed, $m ) ) {
				if ( $in_ul ) {
					$html .= "</ul>\n";
					$in_ul = false;
				}
				$lvl   = strlen( $m[1] );
				$html .= sprintf( "<h%d>%s</h%d>\n", $lvl, self::esc( $m[2] ), $lvl );
				continue;
			}

			if ( 1 === preg_match( '/^[-*]\s+(.+)$/', $trimmed, $m ) ) {
				if ( ! $in_ul ) {
					$html .= "<ul>\n";
					$in_ul = true;
				}
				$html .= '<li>' . self::inline_markdown( $m[1] ) . "</li>\n";
				continue;
			}

			if ( $in_ul ) {
				$html .= "</ul>\n";
				$in_ul = false;
			}
			$html .= '<p>' . self::inline_markdown( $trimmed ) . "</p>\n";
		}

		if ( $in_ul ) {
			$html .= "</ul>\n";
		}

		return trim( $html );
	}

	/**
	 * Overlay local installed plugin headers, brand callback, and readme.txt compatibility tags.
	 *
	 * @param \stdClass             $info           Target info object.
	 * @param string                $plugin_path    Absolute plugin main file path.
	 * @param array<string, string> $headers        Parsed local headers.
	 * @param callable|null         $brand_callback Optional brand name callback.
	 * @param string                $home_url       Fallback homepage.
	 * @return \stdClass
	 */
	private static function overlay_local_metadata(
		\stdClass $info,
		string $plugin_path,
		array $headers,
		$brand_callback,
		string $home_url
	): \stdClass {
		if ( is_callable( $brand_callback ) ) {
			$brand = call_user_func( $brand_callback );
			if ( is_string( $brand ) && '' !== trim( $brand ) ) {
				$info->name = trim( $brand );
			}
		} elseif ( ! empty( $headers['Name'] ) ) {
			$info->name = $headers['Name'];
		}

		if ( ! empty( $headers['Author'] ) ) {
			$info->author = $headers['Author'];
		}
		if ( ! empty( $headers['PluginURI'] ) && 0 === strpos( $headers['PluginURI'], 'https://' ) ) {
			$info->homepage = $headers['PluginURI'];
		} elseif ( '' === $info->homepage && '' !== $home_url ) {
			$info->homepage = $home_url;
		}
		if ( ! empty( $headers['Description'] ) ) {
			$info->sections['description'] = self::esc( $headers['Description'] );
		}
		if ( ! empty( $headers['RequiresWP'] ) ) {
			$info->requires = $headers['RequiresWP'];
		}
		if ( ! empty( $headers['RequiresPHP'] ) ) {
			$info->requires_php = $headers['RequiresPHP'];
		}

		if ( '' !== $plugin_path ) {
			$readme = dirname( $plugin_path ) . '/readme.txt';
			if ( is_readable( $readme ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local shipped readme.txt metadata read.
				$raw = (string) file_get_contents( $readme, false, null, 0, 8192 );
				if ( 1 === preg_match( '/^Tested up to:\s*(\S+)\s*$/mi', $raw, $m ) ) {
					$info->tested = trim( $m[1] );
				}
				if ( 1 === preg_match( '/^Requires at least:\s*(\S+)\s*$/mi', $raw, $m ) ) {
					$info->requires = trim( $m[1] );
				}
				if ( 1 === preg_match( '/^Requires PHP:\s*(\S+)\s*$/mi', $raw, $m ) ) {
					$info->requires_php = trim( $m[1] );
				}
			}
		}

		return $info;
	}

	/**
	 * Read local plugin file header metadata (uses get_plugin_data when loaded, else lightweight parser).
	 *
	 * @param string $plugin_path Absolute path to main plugin PHP file.
	 * @return array<string, string>
	 */
	private static function read_local_plugin_headers( string $plugin_path ): array {
		if ( '' === $plugin_path || ! is_readable( $plugin_path ) ) {
			return array();
		}
		if ( function_exists( 'get_plugin_data' ) ) {
			$data = get_plugin_data( $plugin_path, false, false );
			if ( is_array( $data ) ) {
				return $data;
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file header read (first 8 KB).
		$head = (string) file_get_contents( $plugin_path, false, null, 0, 8192 );
		$map  = array(
			'Name'        => 'Plugin Name',
			'PluginURI'   => 'Plugin URI',
			'Version'     => 'Version',
			'Description' => 'Description',
			'Author'      => 'Author',
			'RequiresWP'  => 'Requires at least',
			'RequiresPHP' => 'Requires PHP',
		);
		$out  = array();
		foreach ( $map as $key => $header ) {
			if ( 1 === preg_match( '/^[ \t\/*#@]*' . preg_quote( $header, '/' ) . ':(.*)$/mi', $head, $m ) ) {
				$out[ $key ] = trim( $m[1] );
			}
		}
		return $out;
	}

	/**
	 * Render inline Markdown formatting safely after HTML-escaping raw text.
	 *
	 * @param string $text Raw line text.
	 * @return string
	 */
	private static function inline_markdown( string $text ): string {
		$safe = self::esc( $text );
		$safe = (string) preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $safe );
		$safe = (string) preg_replace( '/\*(.+?)\*/', '<em>$1</em>', $safe );
		$safe = (string) preg_replace( '/`(.+?)`/', '<code>$1</code>', $safe );
		$safe = (string) preg_replace_callback(
			'/\[([^\]]+)\]\(([^)]+)\)/',
			static function ( array $m ): string {
				$href = trim( $m[2] );
				if ( 0 !== strpos( $href, 'https://' ) && 0 !== strpos( $href, 'http://' ) ) {
					return $m[1];
				}
				return '<a href="' . $href . '">' . $m[1] . '</a>';
			},
			$safe
		);
		return $safe;
	}

	/**
	 * HTML-escape plain text safely.
	 *
	 * @param string $text Raw string.
	 * @return string
	 */
	private static function esc( string $text ): string {
		if ( function_exists( 'esc_html' ) ) {
			return (string) esc_html( $text );
		}
		return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * Check ZIP archive for Zip Slip path traversal (`..` / absolute paths) when magic is `PK`.
	 *
	 * @param string $file Local package file.
	 * @return true|\WP_Error
	 */
	public static function verify_zip_safety( string $file ) {
		if ( ! is_readable( $file ) ) {
			return new \WP_Error( 'wenpai_updater_unreadable_file', '更新包文件不可读。' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local 2-byte ZIP magic check.
		$magic = file_get_contents( $file, false, null, 0, 2 );
		if ( 'PK' !== $magic || ! class_exists( 'ZipArchive' ) ) {
			return true;
		}
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $file ) ) {
			return new \WP_Error( 'wenpai_updater_corrupt_zip', '更新包不是有效的 ZIP 归档。' );
		}
		$total_entries = (int) $zip->numFiles; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Built-in PHP ZipArchive property.
		for ( $i = 0; $i < $total_entries; $i++ ) {
			$name = $zip->getNameIndex( $i );
			if ( ! is_string( $name ) || '' === $name || false !== strpos( $name, "\0" ) ) {
				$zip->close();
				return new \WP_Error( 'wenpai_updater_invalid_zip_entry', '更新包包含非法文件名条目。' );
			}
			$norm = str_replace( '\\', '/', $name );
			if ( 0 === strpos( $norm, '/' ) || 1 === preg_match( '/^[A-Za-z]:/', $norm ) || in_array( '..', explode( '/', trim( $norm, '/' ) ), true ) ) {
				$zip->close();
				return new \WP_Error( 'wenpai_updater_zip_slip', '更新包检测到路径穿越条目，已中止安装。' );
			}
		}
		$zip->close();
		return true;
	}

	/**
	 * Decode standard Base64 or Base64URL string.
	 *
	 * @param string $encoded Base64 / Base64URL input.
	 * @return string|false
	 */
	public static function decode_base64_flexible( string $encoded ) {
		$clean = trim( $encoded );
		if ( '' === $clean ) {
			return false;
		}
		$std = strtr( $clean, '-_', '+/' );
		$pad = strlen( $std ) % 4;
		if ( 0 !== $pad ) {
			$std .= str_repeat( '=', 4 - $pad );
		}
		return base64_decode( $std, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Ed25519 key/signature decoding.
	}
}
