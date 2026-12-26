<?php
/**
 * Signed apps index: mock/fixture source, 24h transient, 60s negative cache, fail closed.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Apps;

use WenPai\ChinaYes\Core\Logger;

trait IndexStorageTrait {
	/**
	 * One manifest: signature, origin, schema, min_plugin_version.
	 *
	 * Failed verify: that tool is omitted.
	 *
	 * @param mixed $manifest Candidate.
	 * @return array<string, mixed>|null
	 */
	private function accept_manifest( $manifest ) {
		if ( ! is_array( $manifest ) || $this->is_list( $manifest ) ) {
			return null;
		}
		if ( ! $this->verifier->verify( $manifest ) ) {
			return null;
		}

		$id = isset( $manifest['id'] ) && is_string( $manifest['id'] ) ? $manifest['id'] : '';
		if ( '' === $id ) {
			return null;
		}

		$entry = isset( $manifest['entry_url'] ) && is_string( $manifest['entry_url'] ) ? $manifest['entry_url'] : '';
		$icon  = isset( $manifest['icon'] ) && is_string( $manifest['icon'] ) ? $manifest['icon'] : '';
		if ( ! ManifestVerifier::origin_allowed( $entry ) ) {
			return null;
		}
		if ( '' !== $icon && ! ManifestVerifier::origin_allowed( $icon ) ) {
			return null;
		}

		$min = isset( $manifest['min_plugin_version'] ) && is_string( $manifest['min_plugin_version'] )
			? $manifest['min_plugin_version']
			: '';
		if ( '' !== $min && version_compare( $this->plugin_version, $min, '<' ) ) {
			return null;
		}

		$schema = isset( $manifest['schema_version'] ) ? (int) $manifest['schema_version'] : 0;
		if ( 1 !== $schema ) {
			return null;
		}

		unset( $manifest['signature'] );
		return $manifest;
	}

	/**
	 * Read the source. Local files do not use HTTP.
	 *
	 * @return string
	 */
	private function read_source(): string {
		if ( is_callable( $this->fetcher ) ) {
			$result = call_user_func( $this->fetcher, $this->source );
			return is_string( $result ) ? $result : '';
		}

		if ( $this->is_local_path( $this->source ) ) {
			if ( ! is_readable( $this->source ) ) {
				return '';
			}
			$raw = file_get_contents( $this->source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture, not a remote URL.
			return is_string( $raw ) ? $raw : '';
		}

		if ( 0 !== strpos( $this->source, 'https://' ) || ! ManifestVerifier::origin_allowed( $this->source ) ) {
			return '';
		}

		if ( ! function_exists( 'wp_remote_get' ) ) {
			return '';
		}

		$response = wp_remote_get( // wenpai-lint-disable-line no-sync-http-on-render -- background index refresh only.
			$this->source,
			array(
				'timeout'   => 10,
				'sslverify' => true,
			)
		);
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
	 * Persist verified apps.
	 *
	 * @param list<array<string, mixed>> $apps Apps.
	 */
	private function store( array $apps ): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::TRANSIENT_KEY );
		}
		if ( function_exists( 'set_transient' ) ) {
			$ttl = defined( 'DAY_IN_SECONDS' ) ? (int) DAY_IN_SECONDS : self::TTL;
			set_transient(
				$this->cache_key(),
				array(
					'apps'         => $apps,
					'index_status' => $this->index_status,
				),
				$ttl
			);
		}
	}

	/**
	 * Keep a failure status for later requests, or drop it after a success.
	 */
	private function remember_status(): void {
		if ( in_array( $this->index_status, array( 'unreachable', 'invalid' ), true ) ) {
			if ( function_exists( 'set_transient' ) ) {
				set_transient( self::STATUS_TRANSIENT_KEY, $this->index_status, self::TTL );
			}
			return;
		}
		if ( 'ok' === $this->index_status && function_exists( 'delete_transient' ) ) {
			delete_transient( self::STATUS_TRANSIENT_KEY );
		}
	}

	/**
	 * Remember the current failure status for NEGATIVE_TTL seconds.
	 */
	private function remember_failure(): void {
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::NEGATIVE_TRANSIENT_KEY, $this->index_status, self::NEGATIVE_TTL );
		}
	}

	/**
	 * Drop the negative cache after a successful fetch.
	 */
	private function forget_failure(): void {
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( self::NEGATIVE_TRANSIENT_KEY );
		}
	}

	/**
	 * Status held by the negative cache, or empty when there is none.
	 */
	private function negative_status(): string {
		if ( ! function_exists( 'get_transient' ) ) {
			return '';
		}
		$stored = get_transient( self::NEGATIVE_TRANSIENT_KEY );
		if ( is_string( $stored ) && in_array( $stored, array( 'unreachable', 'invalid' ), true ) ) {
			return $stored;
		}
		return '';
	}

	/**
	 * Keep only list-shaped cached rows.
	 *
	 * @param mixed $stored Transient value.
	 * @return list<array<string, mixed>>
	 */
	private function sanitize_cached( $stored ): array {
		if ( ! is_array( $stored ) ) {
			return array();
		}
		if ( isset( $stored['apps'] ) && is_array( $stored['apps'] ) && ! $this->is_list( $stored ) ) {
			$status = isset( $stored['index_status'] ) && is_string( $stored['index_status'] )
				? $stored['index_status']
				: 'ok';
			if ( in_array( $status, array( 'ok', 'unreachable', 'invalid', 'unconfigured' ), true ) ) {
				$this->index_status = $status;
			}
			$stored = $stored['apps'];
		}
		$out = array();
		foreach ( $stored as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) && is_string( $row['id'] ) && '' !== $row['id'] ) {
				$out[] = $row;
			}
		}
		return $out;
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
	 * PHP 7.4 stand-in for array_is_list().
	 *
	 * @param array<mixed> $value Array.
	 */
	private function is_list( array $value ): bool {
		if ( array() === $value ) {
			return true;
		}
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
