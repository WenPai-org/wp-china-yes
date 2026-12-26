<?php
/**
 * Extracted helper trait for Manifest.php.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\PublicAssets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ManifestStorageTrait {

	/**
	 * Active manifest array if present and within 7-day LKG window.
	 *
	 * @param int|null $now Optional epoch override.
	 * @return array<string, mixed>|null
	 */
	private function active_manifest( ?int $now = null ): ?array {
		$ts    = null !== $now ? $now : time();
		$state = $this->read_state();
		if ( empty( $state['manifest'] ) || ! is_array( $state['manifest'] ) || empty( $state['stored_at'] ) ) {
			return null;
		}
		if ( ( $ts - (int) $state['stored_at'] ) > self::LKG_MAX_AGE_SECONDS ) {
			return null;
		}
		return $state['manifest'];
	}

	/**
	 * Detect failover / kill-switch transitions between old and new manifests.
	 *
	 * @param array<string, mixed>|null $prev Previous manifest.
	 * @param array<string, mixed>      $next New manifest.
	 */
	private function detect_transition( ?array $prev, array $next ): string {
		$prev_ks = null !== $prev && ! empty( $prev['killSwitch'] );
		$next_ks = ! empty( $next['killSwitch'] );
		if ( $prev_ks !== $next_ks ) {
			return $next_ks ? 'kill_switch_enabled' : 'kill_switch_disabled';
		}
		if ( null === $prev || empty( $prev['classes'] ) || empty( $next['classes'] ) ) {
			return '';
		}
		foreach ( $next['classes'] as $cls => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$new_state = (string) ( $entry['state'] ?? 'ok' );
			$old_state = (string) ( $prev['classes'][ $cls ]['state'] ?? 'ok' );
			if ( 'down' === $new_state && 'down' !== $old_state ) {
				return 'class_down:' . (string) $cls;
			}
		}
		return '';
	}

	/**
	 * Whether cache purge is enabled on failover transitions.
	 */
	private function should_purge_on_transition(): bool {
		if ( null === $this->config ) {
			return true;
		}
		return (bool) $this->config->get( 'connectivity.purge_cache_on_failover', true );
	}

	/**
	 * Resolve active keyring.
	 *
	 * @return mixed
	 */
	private function keyring() {
		if ( null !== $this->keyring_override ) {
			return $this->keyring_override;
		}
		$default = ManifestVerifier::default_keyring();
		return function_exists( 'apply_filters' ) ? apply_filters( 'wpcy_mirror_manifest_keyring', $default ) : $default;
	}

	/**
	 * Build ordered failover endpoint map while preserving legacy primary/secondary filters.
	 *
	 * @since 4.1.0
	 *
	 * @return array<string, string>
	 */
	public function resolve_endpoints(): array {
		$primary_url   = function_exists( 'apply_filters' ) ? (string) apply_filters( 'wpcy_mirror_manifest_primary_url', self::PRIMARY_URL ) : self::PRIMARY_URL;
		$secondary_url = function_exists( 'apply_filters' ) ? (string) apply_filters( 'wpcy_mirror_manifest_secondary_url', self::SECONDARY_URL ) : self::SECONDARY_URL;

		$endpoints = array(
			'primary'        => $primary_url,
			'secondary'      => $secondary_url,
			'backup_wenpai'  => self::BACKUP_WENPAI_URL,
			'backup_feibisi' => self::BACKUP_FEIBISI_URL,
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_mirror_manifest_endpoints', $endpoints );
			if ( is_array( $filtered ) ) {
				$endpoints = $filtered;
			}
		}

		$ordered = array();
		$seen    = array();
		foreach ( $endpoints as $name => $url ) {
			if ( ! is_string( $url ) ) {
				continue;
			}
			$clean = trim( $url );
			if ( '' === $clean || isset( $seen[ $clean ] ) ) {
				continue;
			}
			$seen[ $clean ]            = true;
			$ordered[ (string) $name ] = $clean;
		}

		return $ordered;
	}

	/**
	 * Fetch manifest URL via WP HTTP API or test callback.
	 *
	 * @param string                $url     Target URL.
	 * @param array<string, string> $headers Request headers.
	 * @return array{status: int, body: string, etag: string}
	 */
	private function fetch_url( string $url, array $headers ): array {
		if ( null !== $this->http_get ) {
			$res = call_user_func( $this->http_get, $url, $headers );
			return is_array( $res ) ? array(
				'status' => (int) ( $res['status'] ?? 0 ),
				'body'   => (string) ( $res['body'] ?? '' ),
				'etag'   => (string) ( $res['etag'] ?? '' ),
			) : array(
				'status' => 0,
				'body'   => '',
				'etag'   => '',
			);
		}
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
			return array(
				'status' => 0,
				'body'   => '',
				'etag'   => '',
			);
		}
		$timeout = self::ENDPOINT_TIMEOUT_SECS;
		if ( function_exists( 'apply_filters' ) ) {
			$timeout = max( 1, min( 15, (int) apply_filters( 'wpcy_mirror_manifest_timeout', self::ENDPOINT_TIMEOUT_SECS ) ) );
		}
		$resp = wp_remote_get( // wenpai-lint-disable-line no-sync-http-on-render -- cron/REST manifest refresh only.
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $headers,
			)
		);
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $resp ) ) {
			return array(
				'status' => 0,
				'body'   => '',
				'etag'   => '',
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$body = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $resp ) : '';
		$etag = function_exists( 'wp_remote_retrieve_header' ) ? (string) wp_remote_retrieve_header( $resp, 'etag' ) : '';

		return array(
			'status' => $code,
			'body'   => $body,
			'etag'   => $etag,
		);
	}

	/**
	 * Read persisted LKG state from wp_option or test override.
	 *
	 * @return array<string, mixed>
	 */
	private function read_state(): array {
		if ( null !== $this->state_getter ) {
			$val = call_user_func( $this->state_getter );
			return is_array( $val ) ? $val : array();
		}
		if ( ! function_exists( 'get_option' ) ) {
			return array();
		}
		$val = get_option( self::OPTION_KEY, array() );
		return is_array( $val ) ? $val : array();
	}

	/**
	 * Persist LKG state with autoload=false.
	 *
	 * @param array<string, mixed> $state State payload.
	 */
	private function write_state( array $state ): void {
		if ( null !== $this->state_setter ) {
			call_user_func( $this->state_setter, $state );
			return;
		}
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, $state, false );
		}
	}

	/**
	 * Recursively convert stdClass structures into associative arrays for wp_option storage.
	 *
	 * @param mixed $value Node.
	 * @return mixed
	 */
	private function object_to_array( $value ) {
		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ $k ] = $this->object_to_array( $v );
			}
			return $out;
		}
		return $value;
	}

	/**
	 * Reconstruct cached manifest stdClass object for signature/keyring verification on 304.
	 *
	 * @param array<string, mixed> $state Persisted state payload.
	 */
	private function decode_cached_manifest_object( array $state ): ?\stdClass {
		if ( ! empty( $state['raw_json'] ) && is_string( $state['raw_json'] ) ) {
			$decoded = json_decode( $state['raw_json'], false );
			if ( is_object( $decoded ) ) {
				return $decoded;
			}
			return null;
		}
		if ( empty( $state['manifest'] ) || ! is_array( $state['manifest'] ) ) {
			return null;
		}
		$obj = $this->assoc_to_object( $state['manifest'] );
		if ( isset( $obj->classes ) && is_array( $obj->classes ) && array() === $obj->classes ) {
			$obj->classes = new \stdClass();
		}
		if ( isset( $obj->classes ) && is_object( $obj->classes ) ) {
			foreach ( get_object_vars( $obj->classes ) as $cls_entry ) {
				if ( ! is_object( $cls_entry ) ) {
					continue;
				}
				foreach ( array( 'regions', 'hashes' ) as $map_field ) {
					if ( isset( $cls_entry->$map_field ) && is_array( $cls_entry->$map_field ) && array() === $cls_entry->$map_field ) {
						$cls_entry->$map_field = new \stdClass();
					}
				}
			}
		}
		return $obj;
	}

	/**
	 * Convert associative array recursively into stdClass while preserving list arrays.
	 *
	 * @param array<mixed> $arr Input array.
	 */
	private function assoc_to_object( array $arr ): \stdClass {
		$obj = new \stdClass();
		foreach ( $arr as $k => $v ) {
			$key = (string) $k;
			if ( is_array( $v ) && array() !== $v && array_keys( $v ) !== range( 0, count( $v ) - 1 ) ) {
				$obj->$key = $this->assoc_to_object( $v );
			} elseif ( is_array( $v ) ) {
				$obj->$key = array_map(
					function ( $item ) {
						if ( is_array( $item ) && array() !== $item && array_keys( $item ) !== range( 0, count( $item ) - 1 ) ) {
							return $this->assoc_to_object( $item );
						}
						return $item;
					},
					$v
				);
			} else {
				$obj->$key = $v;
			}
		}
		return $obj;
	}

	/**
	 * Convert optional UTC ISO string or wall-clock time to epoch seconds.
	 *
	 * @param string|null $eval_now Optional UTC string.
	 */
	private function now_epoch( ?string $eval_now ): int {
		if ( null !== $eval_now ) {
			$ts = ManifestVerifier::parse_utc_timestamp( $eval_now );
			if ( null !== $ts ) {
				return $ts[0];
			}
		}
		return time();
	}
}
