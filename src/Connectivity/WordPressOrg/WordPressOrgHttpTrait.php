<?php
/**
 * Extracted helper trait for WordPressOrgModule.php.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\WordPressOrg;

use WenPai\ChinaYes\Connectivity\MirrorHealth;

trait WordPressOrgHttpTrait {

	/**
	 * Whether a failed rewrite should fall back to the original upstream.
	 *
	 * WP_Error or a non-2xx HTTP code. Non-array canned responses used in
	 * older unit tests are not treated as failures.
	 *
	 * @param mixed $response HTTP result.
	 */
	private function mirror_request_failed( $response ): bool {
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return true;
		}
		if ( $response instanceof \WP_Error ) {
			return true;
		}
		$code = $this->response_code( $response );
		return $code >= 300 || ( $code > 0 && $code < 200 );
	}

	/**
	 * Core version-check, or a package zip on downloads.wordpress.org.
	 *
	 * @param string $original Original WordPress.org URL.
	 */
	private function is_counted_mirror_download( string $original ): bool {
		if ( $this->is_core_version_check( $original ) ) {
			return true;
		}
		if ( Origins::UPSTREAM_PACKAGE_HOST !== $this->url_host( $original ) ) {
			return false;
		}
		$path = $this->url_part( $original, PHP_URL_PATH );
		return (bool) preg_match( '/\.zip$/i', $path );
	}

	/**
	 * HTTP status from a canned array or WP HTTP response.
	 *
	 * @param mixed $response HTTP result.
	 */
	private function response_code( $response ): int {
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return 0;
		}
		if ( ! is_array( $response ) ) {
			return 0;
		}
		if ( isset( $response['code'] ) ) {
			return (int) $response['code'];
		}
		if ( function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return (int) wp_remote_retrieve_response_code( $response );
		}
		if ( isset( $response['response']['code'] ) ) {
			return (int) $response['response']['code'];
		}
		return 0;
	}

	/**
	 * Content-Length, else body length.
	 *
	 * @param mixed $response HTTP result.
	 */
	private function response_bytes( $response ): int {
		if ( ! is_array( $response ) ) {
			return 0;
		}
		$length = '';
		if ( function_exists( 'wp_remote_retrieve_header' ) ) {
			$header = wp_remote_retrieve_header( $response, 'content-length' );
			$length = is_string( $header ) ? $header : '';
		}
		if ( '' === $length && isset( $response['headers'] ) && is_array( $response['headers'] ) ) {
			foreach ( $response['headers'] as $key => $value ) {
				if ( is_string( $key ) && 0 === strcasecmp( $key, 'content-length' ) ) {
					$length = (string) $value;
					break;
				}
			}
		}
		if ( '' !== $length && is_numeric( $length ) ) {
			return max( 0, (int) $length );
		}
		$body = '';
		if ( function_exists( 'wp_remote_retrieve_body' ) ) {
			$body = (string) wp_remote_retrieve_body( $response );
		} elseif ( isset( $response['body'] ) && is_string( $response['body'] ) ) {
			$body = $response['body'];
		}
		return strlen( $body );
	}

	/**
	 * Whether `$url` is a core version-check request.
	 *
	 * @param string $url Original URL.
	 */
	private function is_core_version_check( string $url ): bool {
		$path = $this->url_part( $url, PHP_URL_PATH );
		return false !== strpos( $path, '/core/version-check/' );
	}

	/**
	 * Newest core version from a version-check body, else current WP version.
	 *
	 * @param mixed $response HTTP result.
	 */
	private function latest_core_version( $response ): string {
		$body = '';
		if ( is_array( $response ) ) {
			if ( function_exists( 'wp_remote_retrieve_body' ) ) {
				$body = (string) wp_remote_retrieve_body( $response );
			} elseif ( isset( $response['body'] ) && is_string( $response['body'] ) ) {
				$body = $response['body'];
			}
		}
		if ( '' !== $body ) {
			$decoded = json_decode( $body, true );
			if ( is_array( $decoded ) && isset( $decoded['offers'] ) && is_array( $decoded['offers'] ) ) {
				foreach ( $decoded['offers'] as $offer ) {
					if ( is_array( $offer ) && isset( $offer['version'] ) && is_string( $offer['version'] ) && '' !== $offer['version'] ) {
						return $offer['version'];
					}
				}
			}
		}
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) && '' !== $GLOBALS['wp_version'] ) {
			return $GLOBALS['wp_version'];
		}
		return '';
	}

	/**
	 * Mapped mirror URL, or null when the request must keep the upstream.
	 *
	 * @param string $url Original request URL.
	 */
	public function rewritten_url( string $url ): ?string {
		$host = $this->url_host( $url );

		if ( Origins::UPSTREAM_API_HOST !== $host && Origins::UPSTREAM_PACKAGE_HOST !== $host ) {
			return null;
		}

		$path = $this->url_part( $url, PHP_URL_PATH );
		if ( 0 === strpos( $path, '/core/icons/' ) ) {
			return null;
		}

		if ( ! $this->probe->is_usable() ) {
			return null;
		}

		if ( Origins::UPSTREAM_PACKAGE_HOST === $host && ! $this->packages_are_allowed() ) {
			return null;
		}

		$query = $this->url_part( $url, PHP_URL_QUERY );

		$origin = ( Origins::UPSTREAM_PACKAGE_HOST === $host )
			? Origins::PACKAGE_ORIGIN
			: Origins::API_ORIGIN;

		if ( ! $this->health->is_healthy( MirrorHealth::host_of( $origin ) ) ) {
			return null;
		}

		$mirror_url = $origin . $path;

		if ( '' !== $query ) {
			$mirror_url .= '?' . $query;
		}

		return $mirror_url;
	}

	/**
	 * Last rewritten request URL (empty if none).
	 */
	public function last_request_url(): string {
		return $this->last_request_url;
	}

	/**
	 * Last rewritten request args (empty if none).
	 *
	 * @return array<string, mixed>
	 */
	public function last_request_args(): array {
		return $this->last_request_args;
	}

	/**
	 * Limited-free package layer. No numeric quota in this module.
	 */
	private function packages_are_allowed(): bool {
		return (bool) ( $this->packages_allowed )();
	}

	/**
	 * Host of $url, or empty string.
	 *
	 * @param string $url Request URL.
	 */
	private function url_host( string $url ): string {
		$host = $this->parse( $url, PHP_URL_HOST );

		return is_string( $host ) ? $host : '';
	}

	/**
	 * Path or query component as string.
	 *
	 * @param string $url      Request URL.
	 * @param int    $component PHP_URL_* constant.
	 */
	private function url_part( string $url, int $component ): string {
		$part = $this->parse( $url, $component );

		return is_string( $part ) ? $part : '';
	}

	/**
	 * Parse a URL with wp_parse_url when present, else parse_url.
	 *
	 * @param string $url       Request URL.
	 * @param int    $component PHP_URL_* constant.
	 * @return mixed
	 */
	private function parse( string $url, int $component ) {
		if ( function_exists( 'wp_parse_url' ) ) {
			return wp_parse_url( $url, $component );
		}

		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap has no WordPress.
	}
}
