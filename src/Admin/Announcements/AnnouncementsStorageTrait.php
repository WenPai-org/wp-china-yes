<?php
/**
 * Fixed-source announcements: 24h cache, dismiss, no RSS parsing.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Announcements;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Apps\CacheKey;
use WenPai\ChinaYes\Apps\ManifestVerifier;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Module;
use WenPai\ChinaYes\Providers\UrlGuard;
use WenPai\ChinaYes\Rest\AnnouncementsController;

trait AnnouncementsStorageTrait {
	/**
	 * Transient name of the cached document (isolated per custom white-label URL).
	 *
	 * @since 4.0.0
	 */
	public function cache_key(): string {
		$custom = $this->whitelabel_feed_url();
		if ( '' !== $custom ) {
			return self::TRANSIENT_KEY . '_wl_' . substr( hash( 'sha256', $custom ), 0, 16 );
		}
		return CacheKey::for( self::TRANSIENT_KEY, $this->verifier );
	}

	/**
	 * Last stored document, or null.
	 *
	 * @since 4.0.0
	 *
	 * @return array{generated_at: string, items: list<array<string, string>>}|null
	 */
	public function cached_document() {
		if ( ! function_exists( 'get_transient' ) ) {
			return null;
		}
		$is_custom = '' !== $this->whitelabel_feed_url();
		$stored    = get_transient( $this->cache_key() );
		$clean     = $this->sanitize_document( $stored, $is_custom );
		return is_array( $clean ) ? $clean : null;
	}

	/**
	 * Dismissed ids of the current site (DISMISSED_OPTION).
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function dismissed_ids(): array {
		$raw = function_exists( 'get_option' ) ? get_option( self::DISMISSED_OPTION, array() ) : array();
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $id ) {
			if ( is_string( $id ) && '' !== $id ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * Undismissed items, newest first, at most $limit.
	 *
	 * @param array{generated_at: string, items: list<array<string, string>>} $document Cached document.
	 * @param int                                                             $limit    Max items.
	 * @return list<array<string, string>>
	 */
	private function visible_items( array $document, int $limit = self::VISIBLE_LIMIT ): array {
		$skip    = array_fill_keys( $this->dismissed_ids(), true );
		$visible = array();
		foreach ( $document['items'] as $item ) {
			if ( isset( $skip[ $item['id'] ] ) ) {
				continue;
			}
			$visible[] = $item;
		}

		usort(
			$visible,
			static function ( $left, $right ) {
				return strcmp( $right['published_at'], $left['published_at'] );
			}
		);

		return array_slice( $visible, 0, $limit );
	}

	/**
	 * Keep a spec-shaped document or reject.
	 *
	 * @param mixed $decoded   Candidate.
	 * @param bool  $is_custom Whether sanitizing an entitled white-label custom feed.
	 * @return array{generated_at: string, items: list<array<string, string>>}|null
	 */
	private function sanitize_document( $decoded, bool $is_custom = false ) {
		if ( ! is_array( $decoded ) || ! isset( $decoded['items'] ) || ! is_array( $decoded['items'] ) ) {
			return null;
		}

		$items = array();
		foreach ( $decoded['items'] as $row ) {
			$item = $this->sanitize_item( $row, $is_custom );
			if ( is_array( $item ) ) {
				$items[] = $item;
			}
			if ( count( $items ) >= 20 ) {
				break;
			}
		}

		$generated = isset( $decoded['generated_at'] ) && is_string( $decoded['generated_at'] )
			? $decoded['generated_at']
			: '';

		return array(
			'generated_at' => '' !== $generated ? $generated : gmdate( 'Y-m-d\\TH:i:s\\Z' ),
			'items'        => $items,
		);
	}

	/**
	 * One item: id, source, title, https url, summary ≤ 200, published_at.
	 *
	 * @param mixed $row       Candidate.
	 * @param bool  $is_custom Whether sanitizing an entitled white-label custom feed.
	 * @return array<string, string>|null
	 */
	private function sanitize_item( $row, bool $is_custom = false ) {
		if ( ! is_array( $row ) ) {
			return null;
		}

		$id = isset( $row['id'] ) && is_string( $row['id'] ) ? trim( $row['id'] ) : '';
		if ( '' === $id || strlen( $id ) > 128 ) {
			return null;
		}

		$source = isset( $row['source'] ) && is_string( $row['source'] ) ? trim( $row['source'] ) : '';
		if ( $is_custom ) {
			$source = '' !== $source ? substr( $this->plain_text( $source ), 0, 32 ) : 'whitelabel';
		} elseif ( ! in_array( $source, self::SOURCES, true ) ) {
			return null;
		}

		$title = isset( $row['title'] ) && is_string( $row['title'] ) ? trim( $this->plain_text( $row['title'] ) ) : '';
		if ( '' === $title ) {
			return null;
		}

		$url = isset( $row['url'] ) && is_string( $row['url'] ) ? $row['url'] : '';
		if ( 0 !== strpos( $url, 'https://' ) ) {
			return null;
		}

		$summary = isset( $row['summary'] ) && is_string( $row['summary'] ) ? $this->plain_text( $row['summary'] ) : '';
		$cleaned = preg_replace( '/\s*(?:\[\.\.\.\]|\[…\])(?:\s*Source)?\s*$/iu', '', $summary );
		$summary = $this->clip( is_string( $cleaned ) ? trim( $cleaned ) : $summary, 200 );

		$published = isset( $row['published_at'] ) && is_string( $row['published_at'] ) ? $row['published_at'] : '';
		if ( '' === $published ) {
			if ( ! $is_custom ) {
				return null;
			}
			$published = gmdate( 'Y-m-d\\TH:i:s\\Z' );
		}

		return array(
			'id'           => $id,
			'source'       => $source,
			'title'        => $title,
			'url'          => $url,
			'summary'      => $summary,
			'published_at' => $published,
		);
	}

	/**
	 * Read the source. Local files do not use HTTP. Official remote only https://wpcy.com/;
	 * entitled white-label custom source allows any https:// URL.
	 *
	 * @param string $target    Target source URL or local path.
	 * @param bool   $is_custom Whether $target is an entitled white-label custom HTTPS URL.
	 * @return string
	 */
	private function read_source( string $target, bool $is_custom = false ): string {
		if ( is_callable( $this->fetcher ) ) {
			$result = call_user_func( $this->fetcher, $target );
			return is_string( $result ) ? $result : '';
		}

		if ( ! $is_custom && $this->is_local_path( $target ) ) {
			if ( ! is_readable( $target ) ) {
				return '';
			}
			$raw = file_get_contents( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture, not a remote URL.
			return is_string( $raw ) ? $raw : '';
		}

		if ( $is_custom ) {
			if ( 0 !== strpos( $target, 'https://' ) || ! UrlGuard::allows( $target ) ) {
				return '';
			}
			return $this->http_get_body( $target, 10 );
		}

		if ( ! $this->is_official_hub_url( $target ) ) {
			return '';
		}

		$body = $this->http_get_body( $target, self::READ_URL === $target ? 6 : 10 );
		if ( '' === $body && self::READ_URL === $target ) {
			$body = $this->http_get_body( self::PRODUCTION_URL, 8 );
		}
		return $body;
	}

	/**
	 * Whether $url points to the official Read Hub (`read.wptea.com`) or `wpcy.com` HTTPS origin.
	 *
	 * @param string $url Candidate URL.
	 */
	private function is_official_hub_url( string $url ): bool {
		return 0 === strpos( $url, 'https://read.wptea.com/' ) || 0 === strpos( $url, 'https://wpcy.com/' );
	}

	/**
	 * Perform one verified HTTPS GET and return body on HTTP 200, else empty string.
	 *
	 * @param string $url     HTTPS URL.
	 * @param int    $timeout Timeout seconds.
	 */
	private function http_get_body( string $url, int $timeout ): string {
		$args = array(
			'timeout'            => $timeout,
			'sslverify'          => true,
			'reject_unsafe_urls' => true,
			'redirection'        => 0,
		);

		if ( function_exists( 'wp_safe_remote_get' ) ) {
			$response = wp_safe_remote_get( $url, $args ); // wenpai-lint-disable-line no-sync-http-on-render -- cron/background fetch only.
		} elseif ( function_exists( 'wp_remote_get' ) ) {
			$response = wp_remote_get( $url, $args ); // wenpai-lint-disable-line no-sync-http-on-render -- cron/background fetch only.
		} else {
			return '';
		}
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			return '';
		}

		$code = function_exists( 'wp_remote_retrieve_response_code' )
			? (int) wp_remote_retrieve_response_code( $response )
			: 0;
		if ( 200 !== $code ) {
			return '';
		}

		if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
			return '';
		}
		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Persist a sanitized document.
	 *
	 * @param array{generated_at: string, items: list<array<string, string>>} $document Document.
	 */
	private function store( array $document ): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::TRANSIENT_KEY );
		}
		if ( function_exists( 'set_transient' ) ) {
			$ttl = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : self::TTL;
			set_transient( $this->cache_key(), $document, $ttl );
		}
	}

	/**
	 * Whether $source is a local filesystem path, not an HTTP URL.
	 *
	 * @param string $source Source.
	 */
	private function is_local_path( string $source ): bool {
		return 0 !== strpos( $source, 'http://' ) && 0 !== strpos( $source, 'https://' );
	}

	/**
	 * Strip tags from remote text.
	 *
	 * @param string $text Raw text.
	 */
	private function plain_text( string $text ): string {
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return wp_strip_all_tags( $text );
		}
		$stripped = preg_replace( '/<[^>]*>/', '', $text );
		return is_string( $stripped ) ? trim( $stripped ) : trim( $text );
	}

	/**
	 * Clip a UTF-8 string to $max characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max characters.
	 */
	private function clip( string $text, int $max ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return (string) mb_substr( $text, 0, $max );
		}
		if ( function_exists( 'wp_html_excerpt' ) ) {
			return wp_html_excerpt( $text, $max, '' );
		}
		return substr( $text, 0, $max );
	}
}
