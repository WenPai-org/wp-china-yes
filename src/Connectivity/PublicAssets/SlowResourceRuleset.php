<?php
/**
 * Signed slow-resource ruleset fetcher, Ed25519 verifier, and 7-day LKG cache.
 *
 * Syncs `admincdn.wp-slow-resources-ruleset/v1` without requiring any license key,
 * failing closed to a minimal static baseline on signature, network, or redline errors.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\PublicAssets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches, verifies, and caches signed slow-resource acceleration rules.
 */
final class SlowResourceRuleset {

	public const OPTION_KEY               = 'wpcy_slow_resource_ruleset';
	public const CRON_HOOK                = 'wpcy_slow_resource_ruleset_sync';
	public const CRON_SCHEDULE            = 'daily';
	public const SCHEMA                   = 'admincdn.wp-slow-resources-ruleset/v1';
	public const PRIMARY_URL              = 'https://updates.wenpai.net/wpcy/wp-slow-resources-ruleset.json';
	public const SECONDARY_URL            = 'https://status.admincdn.com/wpcy/wp-slow-resources-ruleset.json';
	public const LKG_MAX_AGE_SECONDS      = 604800;
	public const ENDPOINT_TIMEOUT_SECS    = 4;
	public const BACKOFF_BASE_SECONDS     = 120;
	public const BACKOFF_MAX_SECONDS      = 3600;
	public const FORBIDDEN_INTERNAL_HOSTS = array( 'cdn.admincdn.com', 'unpkg.admincdn.com', 'emoji.admincdn.com' );

	/**
	 * Optional test keyring override.
	 *
	 * @var array<string, array<string, string>>|null
	 */
	private ?array $keyring_override;

	/**
	 * Optional HTTP GET callback for testing.
	 *
	 * @var callable|null
	 */
	private $http_get;

	/**
	 * Optional state reader callback for testing.
	 *
	 * @var callable|null
	 */
	private $state_getter;

	/**
	 * Optional state writer callback for testing.
	 *
	 * @var callable|null
	 */
	private $state_setter;

	/**
	 * Construct a slow-resource ruleset client.
	 *
	 * @param array<string, array<string, string>>|null $keyring_override Optional Ed25519 keyring override.
	 * @param callable|null                             $http_get         Optional HTTP GET callback.
	 * @param callable|null                             $state_getter     Optional option reader callback.
	 * @param callable|null                             $state_setter     Optional option writer callback.
	 */
	public function __construct( ?array $keyring_override = null, $http_get = null, $state_getter = null, $state_setter = null ) {
		$this->keyring_override = $keyring_override;
		$this->http_get         = is_callable( $http_get ) ? $http_get : null;
		$this->state_getter     = is_callable( $state_getter ) ? $state_getter : null;
		$this->state_setter     = is_callable( $state_setter ) ? $state_setter : null;
	}

	/**
	 * Return the built-in fail-closed static baseline ruleset.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function static_baseline(): array {
		return array(
			'fonts.googleapis.com' => array(
				'target'   => 'googlefonts.admincdn.com',
				'category' => 'fonts',
				'action'   => 'rewrite',
			),
			'fonts.gstatic.com'    => array(
				'target'   => 'gstatic.admincdn.com',
				'category' => 'fonts',
				'action'   => 'rewrite',
			),
			'ajax.googleapis.com'  => array(
				'target'   => 'googleajax.admincdn.com',
				'category' => 'libraries',
				'action'   => 'rewrite',
			),
			'cdnjs.cloudflare.com' => array(
				'target'   => 'cdnjs.admincdn.com',
				'category' => 'libraries',
				'action'   => 'rewrite',
			),
			'cdn.jsdelivr.net'     => array(
				'target'   => 'jsd.admincdn.com',
				'category' => 'libraries',
				'action'   => 'rewrite',
			),
		);
	}

	/**
	 * Run low-frequency background sync; swallow errors to keep LKG/baseline intact.
	 */
	public function run_cron_sync(): void {
		try {
			$this->sync( false );
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Check whether any rule key or value references a forbidden internal admincdn host.
	 *
	 * @param array<mixed> $rules Rules map to inspect.
	 */
	public static function contains_forbidden_internal_host( array $rules ): bool {
		foreach ( $rules as $k => $v ) {
			if ( ( is_string( $k ) && self::is_forbidden_host( $k ) ) || ( is_string( $v ) && self::is_forbidden_host( $v ) ) || ( is_array( $v ) && self::contains_forbidden_internal_host( $v ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Verify schema, timestamp, redline hosts, and Ed25519 signature of a decoded ruleset payload.
	 *
	 * @param array<string, mixed> $payload Decoded ruleset payload.
	 * @param int|null             $now     Optional epoch override.
	 * @return array{ok: bool, code: string, reason: string}
	 */
	public function verify_detailed( array $payload, ?int $now = null ): array {
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return self::fail( 'no_sodium', 'PHP sodium extension unavailable' );
		}
		if ( ( $payload['schema'] ?? '' ) !== self::SCHEMA ) {
			return self::fail( 'bad_schema', 'Unexpected ruleset schema' );
		}
		if ( ! isset( $payload['version'] ) || ! is_int( $payload['version'] ) || $payload['version'] < 1 ) {
			return self::fail( 'bad_version', 'Version must be a positive integer' );
		}
		$now_ts = null !== $now ? $now : time();
		$ts     = self::parse_epoch( (string) ( $payload['generatedAt'] ?? '' ) );
		if ( null === $ts || $ts > $now_ts + ManifestVerifier::MAX_FUTURE_SKEW_SECONDS ) {
			return self::fail( 'bad_timestamp', 'Invalid or future generatedAt' );
		}
		if ( empty( $payload['rules'] ) || ! is_array( $payload['rules'] ) ) {
			return self::fail( 'bad_rules', 'Rules map must be non-empty' );
		}
		if ( self::contains_forbidden_internal_host( $payload['rules'] ) ) {
			return self::fail( 'forbidden_internal_host', 'Forbidden internal admincdn host detected' );
		}
		$key_id  = is_string( $payload['keyId'] ?? null ) ? $payload['keyId'] : '';
		$sig_raw = is_string( $payload['signature'] ?? null ) ? $payload['signature'] : '';
		$keyring = null !== $this->keyring_override ? $this->keyring_override : ManifestVerifier::DEFAULT_KEYRING;
		if ( '' === $key_id || ! isset( $keyring[ $key_id ] ) || ( $keyring[ $key_id ]['status'] ?? '' ) !== 'active' ) {
			return self::fail( 'unknown_key', 'Signing keyId missing or inactive' );
		}
		$key_entry  = $keyring[ $key_id ];
		$not_before = self::parse_epoch( (string) ( $key_entry['notBefore'] ?? '' ) );
		$exp        = ! empty( $key_entry['expiresAt'] ) ? self::parse_epoch( (string) $key_entry['expiresAt'] ) : null;
		if ( ( null !== $not_before && $now_ts < $not_before ) || ( null !== $exp && $now_ts > $exp ) ) {
			return self::fail( 'key_window_invalid', 'Signing key outside validity window' );
		}
		$plen = strlen( ManifestVerifier::SIG_PREFIX );
		if ( strncmp( $sig_raw, ManifestVerifier::SIG_PREFIX, $plen ) !== 0 ) {
			return self::fail( 'bad_signature_format', 'Missing ed25519 prefix' ); // wenpai-lint-disable-line copy-hard-bans.
		}
		$sig_bin = base64_decode( substr( $sig_raw, $plen ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Ed25519 signature bytes.
		$pub_bin = base64_decode( (string) ( $key_entry['publicKeyB64'] ?? '' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Ed25519 public key bytes.
		if ( false === $sig_bin || strlen( $sig_bin ) !== SODIUM_CRYPTO_SIGN_BYTES || false === $pub_bin || strlen( $pub_bin ) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ) {
			return self::fail( 'bad_signature_bytes', 'Invalid Ed25519 key or signature length' ); // wenpai-lint-disable-line copy-hard-bans.
		}
		$unsigned = $payload;
		unset( $unsigned['signature'] );
		$canonical = ManifestVerifier::canonical_json( $unsigned );
		if ( '' === $canonical || ! sodium_crypto_sign_verify_detached( $sig_bin, $canonical, $pub_bin ) ) {
			return self::fail( 'invalid_signature', 'Ed25519 signature verification failed' ); // wenpai-lint-disable-line copy-hard-bans.
		}
		return array(
			'ok'     => true,
			'code'   => 'ok',
			'reason' => '',
		);
	}

	/**
	 * Fetch and persist the latest signed ruleset from primary/secondary endpoints.
	 *
	 * @param bool     $force Whether to bypass failure backoff.
	 * @param int|null $now   Optional epoch override.
	 * @return array{ok: bool, status: string, code: string, version: int}
	 */
	public function sync( bool $force = false, ?int $now = null ): array {
		$ts    = null !== $now ? $now : time();
		$state = $this->read_state();
		if ( ! $force && ! empty( $state['next_retry_at'] ) && $ts < (int) $state['next_retry_at'] ) {
			return array(
				'ok'      => false,
				'status'  => 'backoff',
				'code'    => 'backoff',
				'version' => (int) ( $state['version'] ?? 0 ),
			);
		}
		$etag      = is_string( $state['etag'] ?? null ) ? $state['etag'] : '';
		$last_code = 'network_error';
		foreach ( array( self::PRIMARY_URL, self::SECONDARY_URL ) as $url ) {
			$headers = '' !== $etag
				? array(
					'Accept'        => 'application/json',
					'If-None-Match' => $etag,
				)
				: array( 'Accept' => 'application/json' );
			$resp    = $this->http_get( $url, $headers );
			$status  = $resp['status'];
			if ( 304 === $status && ! empty( $state['ruleset'] ) && is_array( $state['ruleset'] ) ) {
				$state['stored_at']       = $ts;
				$state['last_checked_at'] = $ts;
				$state['failures']        = 0;
				$state['next_retry_at']   = 0;
				$state['last_error']      = '';
				$this->write_state( $state );
				return array(
					'ok'      => true,
					'status'  => 'not_modified',
					'code'    => 'ok',
					'version' => (int) ( $state['version'] ?? 0 ),
				);
			}
			if ( ! $resp['ok'] || 200 !== $status ) {
				$last_code = $status > 0 ? 'http_' . $status : 'network_error';
				continue;
			}
			$decoded = json_decode( $resp['body'], true );
			$check   = is_array( $decoded ) ? $this->verify_detailed( $decoded, $ts ) : self::fail( 'invalid_json', 'Malformed JSON' );
			if ( ! $check['ok'] ) {
				$last_code = $check['code'];
				continue;
			}
			if ( (int) ( $state['version'] ?? 0 ) > 0 && (int) $decoded['version'] < (int) $state['version'] ) {
				$last_code = 'version_downgrade';
				continue;
			}
			$this->write_state(
				array(
					'ruleset'         => $decoded,
					'version'         => (int) $decoded['version'],
					'etag'            => $resp['etag'],
					'stored_at'       => $ts,
					'last_checked_at' => $ts,
					'failures'        => 0,
					'next_retry_at'   => 0,
					'last_error'      => '',
				)
			);
			return array(
				'ok'      => true,
				'status'  => 'updated',
				'code'    => 'ok',
				'version' => (int) $decoded['version'],
			);
		}
		$failures                 = (int) ( $state['failures'] ?? 0 ) + 1;
		$state['last_checked_at'] = $ts;
		$state['failures']        = $failures;
		$state['next_retry_at']   = $ts + min( self::BACKOFF_MAX_SECONDS, self::BACKOFF_BASE_SECONDS * ( 1 << min( 5, $failures - 1 ) ) );
		$state['last_error']      = $last_code;
		$this->write_state( $state );
		return array(
			'ok'      => false,
			'status'  => 'failed',
			'code'    => $last_code,
			'version' => (int) ( $state['version'] ?? 0 ),
		);
	}

	/**
	 * Return active domain rules from LKG cache or the built-in static baseline.
	 *
	 * @param int|null $now Optional epoch override.
	 * @return array<string, array<string, mixed>>
	 */
	public function get_domain_rules( ?int $now = null ): array {
		$active = $this->active_ruleset( $now );
		return ( null !== $active && ! empty( $active['rules'] ) && is_array( $active['rules'] ) ) ? $active['rules'] : self::static_baseline();
	}

	/**
	 * Match a list of candidate hosts/URLs against active slow-resource rules.
	 *
	 * @param array<int, string> $hosts Candidate hostnames or URLs.
	 * @param int|null           $now   Optional epoch override.
	 * @return array<string, array<string, mixed>>
	 */
	public function match_hosts( array $hosts, ?int $now = null ): array {
		$rules   = $this->get_domain_rules( $now );
		$matched = array();
		foreach ( $hosts as $raw ) {
			$host = self::normalize_host( (string) $raw );
			if ( '' !== $host && isset( $rules[ $host ] ) ) {
				$matched[ $host ] = $rules[ $host ];
			}
		}
		return $matched;
	}

	/**
	 * Return read-only status metadata for diagnostics without network I/O.
	 *
	 * @param int|null $now Optional epoch override.
	 * @return array<string, mixed>
	 */
	public function get_status( ?int $now = null ): array {
		$ts     = null !== $now ? $now : time();
		$state  = $this->read_state();
		$active = $this->active_ruleset( $ts );
		$rules  = null !== $active ? $active['rules'] : self::static_baseline();
		$stored = (int) ( $state['stored_at'] ?? 0 );
		$age    = $stored > 0 ? max( 0, $ts - $stored ) : null;
		return array(
			'source'          => null !== $active ? 'cloud_signed' : 'static_baseline',
			'schema'          => self::SCHEMA,
			'version'         => null !== $active ? (int) ( $active['version'] ?? 0 ) : 0,
			'rule_count'      => count( $rules ),
			'stored_at'       => $stored,
			'last_checked_at' => (int) ( $state['last_checked_at'] ?? 0 ),
			'lkg_age_seconds' => $age,
			'is_stale'        => null !== $age && $age > self::LKG_MAX_AGE_SECONDS,
			'last_error'      => (string) ( $state['last_error'] ?? '' ),
			'etag'            => (string) ( $state['etag'] ?? '' ),
		);
	}

	/**
	 * Return cached ruleset payload if present, valid, and within the 7-day LKG window.
	 *
	 * @param int|null $now Optional epoch override.
	 * @return array<string, mixed>|null
	 */
	private function active_ruleset( ?int $now = null ): ?array {
		$ts    = null !== $now ? $now : time();
		$state = $this->read_state();
		if ( empty( $state['ruleset'] ) || ! is_array( $state['ruleset'] ) || empty( $state['stored_at'] ) || ( $ts - (int) $state['stored_at'] ) > self::LKG_MAX_AGE_SECONDS ) {
			return null;
		}
		$rules = $state['ruleset']['rules'] ?? null;
		return ( is_array( $rules ) && array() !== $rules && ! self::contains_forbidden_internal_host( $rules ) ) ? $state['ruleset'] : null;
	}

	/**
	 * Build a structured verification failure result.
	 *
	 * @param string $code   Machine-readable error code.
	 * @param string $reason Human-readable explanation.
	 * @return array{ok: bool, code: string, reason: string}
	 */
	private static function fail( string $code, string $reason ): array {
		return array(
			'ok'     => false,
			'code'   => $code,
			'reason' => $reason,
		);
	}

	/**
	 * Parse an ISO-8601 UTC timestamp string into Unix epoch seconds.
	 *
	 * @param string $raw UTC timestamp string.
	 */
	private static function parse_epoch( string $raw ): ?int {
		$p = '' !== $raw ? ManifestVerifier::parse_utc_timestamp( $raw ) : null;
		return is_array( $p ) ? $p[0] : null;
	}

	/**
	 * Check whether a string matches or references a forbidden internal admincdn host.
	 *
	 * @param string $value Hostname or URL string.
	 */
	private static function is_forbidden_host( string $value ): bool {
		$host = self::normalize_host( $value );
		$low  = strtolower( $value );
		foreach ( self::FORBIDDEN_INTERNAL_HOSTS as $f ) {
			if ( $host === $f || substr( $host, -strlen( '.' . $f ) ) === '.' . $f || false !== strpos( $low, $f ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalize a hostname or URL to a lowercase bare hostname.
	 *
	 * @param string $raw Raw hostname or URL.
	 */
	private static function normalize_host( string $raw ): string {
		$val = strtolower( trim( $raw ) );
		if ( '' === $val ) {
			return '';
		}
		if ( false !== strpos( $val, '://' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- CLI fallback when wp_parse_url is unavailable.
			$host = function_exists( 'wp_parse_url' ) ? wp_parse_url( $val, PHP_URL_HOST ) : parse_url( $val, PHP_URL_HOST );
			return is_string( $host ) ? strtolower( trim( $host ) ) : '';
		}
		return rtrim( explode( '/', $val, 2 )[0], '.' );
	}

	/**
	 * Read persisted ruleset state from option storage or test callback.
	 *
	 * @return array<string, mixed>
	 */
	private function read_state(): array {
		$res = null !== $this->state_getter ? ( $this->state_getter )() : ( function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, array() ) : array() );
		return is_array( $res ) ? $res : array();
	}

	/**
	 * Persist ruleset state to option storage or test callback.
	 *
	 * @param array<string, mixed> $state State payload to store.
	 */
	private function write_state( array $state ): void {
		if ( null !== $this->state_setter ) {
			( $this->state_setter )( $state );
		} elseif ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, $state, false );
		}
	}

	/**
	 * Perform an HTTP GET request via WP HTTP API or test callback.
	 *
	 * @param string                $url     Target URL.
	 * @param array<string, string> $headers Request headers.
	 * @return array{ok: bool, status: int, body: string, etag: string}
	 */
	private function http_get( string $url, array $headers ): array {
		$empty = array(
			'ok'     => false,
			'status' => 0,
			'body'   => '',
			'etag'   => '',
		);
		if ( null !== $this->http_get ) {
			$res = ( $this->http_get )( $url, $headers );
			if ( ! is_array( $res ) ) {
				return $empty;
			}
			return array(
				'ok'     => ! empty( $res['ok'] ),
				'status' => (int) ( $res['status'] ?? 0 ),
				'body'   => (string) ( $res['body'] ?? '' ),
				'etag'   => (string) ( $res['etag'] ?? '' ),
			);
		}
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'is_wp_error' ) ) {
			return $empty;
		}
		$resp = wp_remote_get( // wenpai-lint-disable-line no-sync-http-on-render -- cron/REST ruleset refresh only.
			$url,
			array(
				'timeout' => self::ENDPOINT_TIMEOUT_SECS,
				'headers' => $headers,
			)
		);
		if ( is_wp_error( $resp ) ) {
			return $empty;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		return array(
			'ok'     => 200 === $code,
			'status' => $code,
			'body'   => (string) wp_remote_retrieve_body( $resp ),
			'etag'   => (string) wp_remote_retrieve_header( $resp, 'etag' ),
		);
	}
}
