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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pulls a signed index. Does not fetch production apps.wpcy.com unless the source is set.
 */
final class Index {
	use IndexStorageTrait;


	/**
	 * Production index URL. Not the default source.
	 *
	 * @since 4.0.0
	 */
	public const PRODUCTION_URL = 'https://apps.wpcy.com/index.json';

	/**
	 * Base name of the transient that holds the last verified apps list.
	 *
	 * The live name is cache_key(): this base plus CacheKey::VERSION and the
	 * verifier's trust fingerprint. A transient under the bare base name is a
	 * cache from an older release; it is never read and is deleted on the
	 * next successful store and on uninstall.
	 *
	 * @since 4.0.0
	 */
	public const TRANSIENT_KEY = 'wpcy_apps_index';

	/**
	 * Transient that remembers the last refresh failure (unreachable / invalid).
	 *
	 * Holds only a status string, never apps. Lets index_status() report a
	 * failure on later requests that are served from the unexpired cache,
	 * because a failed refresh does not write the cache. Deleted on success.
	 *
	 * @since 4.0.0
	 */
	public const STATUS_TRANSIENT_KEY = 'wpcy_apps_index_status';

	/**
	 * Cache TTL in seconds (24h).
	 *
	 * @since 4.0.0
	 */
	public const TTL = 86400;

	/**
	 * Transient that remembers an upstream failure (unreachable / invalid JSON).
	 *
	 * While it is set, refresh() does not contact the source and answers with
	 * the same previous cache and index_status. Cleared on a successful fetch.
	 *
	 * @since 4.0.0
	 */
	public const NEGATIVE_TRANSIENT_KEY = 'wpcy_apps_index_negative';

	/**
	 * Negative cache TTL in seconds.
	 *
	 * @since 4.0.0
	 */
	public const NEGATIVE_TTL = 60;

	/**
	 * Verifier.
	 *
	 * @var ManifestVerifier
	 */
	private ManifestVerifier $verifier;

	/**
	 * Local path or HTTPS URL. Empty means do not fetch.
	 *
	 * @var string
	 */
	private string $source;

	/**
	 * Optional HTTP/file fetcher. Callable is not a PHP 7.4 property type.
	 *
	 * @var callable|null
	 */
	private $fetcher;

	/**
	 * Logger for index-level signature failures.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Plugin version used against min_plugin_version.
	 *
	 * @var string
	 */
	private string $plugin_version;

	/**
	 * Last index fetch outcome: ok, unreachable, invalid, or unconfigured.
	 *
	 * @var string
	 */
	private string $index_status = 'ok';

	/**
	 * Constructor. Does not fetch.
	 *
	 * @since 4.0.0
	 *
	 * @param ManifestVerifier $verifier        Ed25519 verifier.
	 * @param string           $source          Fixture path or HTTPS URL. Empty disables fetch.
	 * @param callable|null    $fetcher         Optional `fn(string $source): string`.
	 * @param Logger|null      $logger          Logger. Null constructs the default.
	 * @param string|null      $plugin_version  Plugin version. Null uses CHINA_YES_VERSION.
	 */
	public function __construct(
		ManifestVerifier $verifier,
		string $source = '',
		$fetcher = null,
		$logger = null,
		$plugin_version = null
	) {
		$this->verifier = $verifier;
		$this->source   = $source;
		$this->fetcher  = is_callable( $fetcher ) ? $fetcher : null;
		$this->logger   = $logger instanceof Logger ? $logger : new Logger();
		if ( is_string( $plugin_version ) && '' !== $plugin_version ) {
			$this->plugin_version = $plugin_version;
		} else {
			$this->plugin_version = '4.0.0';
		}
		if ( '' === $this->source ) {
			$this->index_status = 'unconfigured';
		}
	}

	/**
	 * Last verified apps list from the transient, or empty.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array<string, mixed>>
	 */
	public function cached(): array {
		if ( ! function_exists( 'get_transient' ) ) {
			return array();
		}
		$stored = get_transient( $this->cache_key() );
		$apps   = $this->sanitize_cached( $stored );
		$failed = get_transient( self::STATUS_TRANSIENT_KEY );
		if ( array() !== $apps && in_array( $failed, array( 'unreachable', 'invalid' ), true ) ) {
			$this->index_status = (string) $failed;
		}
		return $apps;
	}

	/**
	 * Transient name of the verified apps cache for this verifier's keys.
	 *
	 * @since 4.0.0
	 */
	public function cache_key(): string {
		return CacheKey::for( self::TRANSIENT_KEY, $this->verifier );
	}

	/**
	 * Fetch, verify, replace the cache. Index-level failure keeps the previous cache.
	 *
	 * A failure never writes the cache: the previous apps are returned while
	 * their transient is unexpired and then expire on the original TTL. The
	 * failure status is kept in STATUS_TRANSIENT_KEY for later requests.
	 *
	 * Unreachable source (WP_Error, non-2xx, empty) or invalid JSON also sets a
	 * NEGATIVE_TTL negative cache; until it expires the source is not contacted.
	 * An invalid index signature reports `invalid` but is not negative-cached
	 * (see the comment at the verify() call).
	 *
	 * @since 4.0.0
	 *
	 * @return list<array<string, mixed>>
	 */
	public function refresh(): array {
		$apps = $this->fetch_index();
		$this->remember_status();
		return $apps;
	}

	/**
	 * One refresh attempt; sets index_status.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function fetch_index(): array {
		$previous = $this->cached();
		if ( '' === $this->source ) {
			$this->index_status = 'unconfigured';
			return $previous;
		}

		$negative = $this->negative_status();
		if ( '' !== $negative ) {
			$this->index_status = $negative;
			return $previous;
		}

		$raw = $this->read_source();
		if ( '' === $raw ) {
			$this->index_status = 'unreachable';
			$this->remember_failure();
			return $previous;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || $this->is_list( $decoded ) ) {
			$this->index_status = 'invalid';
			$this->remember_failure();
			return $previous;
		}

		// A bad index signature is deliberately NOT negative-cached
		// (NEGATIVE_TRANSIENT_KEY). The negative cache only covers transport
		// and parse failures (unreachable / invalid JSON) above. A signature
		// failure is a security signal, so it is logged on every attempt
		// rather than hidden behind the cache for NEGATIVE_TTL, and a source
		// that is re-signed (for example after a key rotation) is picked up
		// on the next request. Cost: a source serving a badly signed index
		// is fetched on every refresh().
		//
		// The previous cache is returned but not re-stored: a failed
		// signature must not extend the lifetime of content verified
		// earlier, so it expires on its original TTL unless a correctly
		// signed index replaces it.
		if ( ! $this->verifier->verify( $decoded ) ) {
			$this->logger->log(
				'warning',
				'Apps index signature invalid; keeping previous cache until it expires.',
				array(
					'code' => 'wpcy_apps_signature_invalid',
				)
			);
			$this->index_status = 'invalid';
			return $previous;
		}

		$apps = isset( $decoded['apps'] ) && is_array( $decoded['apps'] ) ? $decoded['apps'] : array();
		$keep = array();
		foreach ( $apps as $manifest ) {
			$verified = $this->accept_manifest( $manifest );
			if ( is_array( $verified ) ) {
				$keep[] = $verified;
			}
		}

		$this->index_status = 'ok';
		$this->store( $keep );
		$this->forget_failure();
		return $keep;
	}

	/**
	 * Last fetch outcome: ok (including empty catalog), unreachable, invalid, or unconfigured (empty source).
	 *
	 * @since 4.0.0
	 */
	public function index_status(): string {
		if ( '' === $this->source ) {
			return 'unconfigured';
		}
		return $this->index_status;
	}

	/**
	 * Verified list: refresh when the cache is empty, otherwise the cache.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array<string, mixed>>
	 */
	public function apps(): array {
		if ( '' === $this->source ) {
			$this->index_status = 'unconfigured';
			return $this->cached();
		}
		$cached = $this->cached();
		if ( array() !== $cached ) {
			return $cached;
		}
		return $this->refresh();
	}

	/**
	 * Configured source. Empty when production fetch is disabled.
	 *
	 * @since 4.0.0
	 */
	public function source(): string {
		return $this->source;
	}
}
