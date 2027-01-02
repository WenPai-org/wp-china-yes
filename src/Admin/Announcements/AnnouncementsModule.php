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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module id admin.announcements. Empty source disables production fetch.
 */
final class AnnouncementsModule implements Module {
	use AnnouncementsStorageTrait;


	/**
	 * Canonical Read Hub static JSON URL (OSS + CyberCDN).
	 *
	 * @since 4.0.0
	 */
	public const READ_URL = 'https://read.wptea.com/announcements.json';

	/**
	 * Production REST fallback URL on wpcy.com.
	 *
	 * @since 4.0.0
	 */
	public const PRODUCTION_URL = 'https://wpcy.com/wp-json/wpcy/v1/announcements';

	/**
	 * Base name of the transient holding the last successful document.
	 *
	 * The live name is cache_key(): this base plus CacheKey::VERSION and the
	 * verifier's trust fingerprint. A transient under the bare base name is a
	 * cache from an older release; it is never read and is deleted on the
	 * next successful store and on uninstall.
	 *
	 * @since 4.0.0
	 */
	public const TRANSIENT_KEY = 'wpcy_announcements';

	/**
	 * Cache TTL in seconds (24h).
	 *
	 * @since 4.0.0
	 */
	public const TTL = 86400;

	/**
	 * Visible list size.
	 *
	 * @since 4.0.0
	 */
	public const VISIBLE_LIMIT = 5;

	/**
	 * Dismissed id cap (schema maxItems).
	 *
	 * @since 4.0.0
	 */
	public const DISMISSED_CAP = 100;

	/**
	 * Cron hook for the daily pull.
	 *
	 * @since 4.0.0
	 */
	public const CRON_HOOK = 'wpcy_announcements_refresh';

	/**
	 * Allowed source field values.
	 *
	 * @since 4.0.0
	 * @var list<string>
	 */
	public const SOURCES = array( 'wptea', 'one' );

	/**
	 * Per-site option holding dismissed announcement ids.
	 *
	 * A plain site option (get_option / update_option), never the network
	 * settings document: on multisite a subsite admin dismissing an
	 * announcement must not change the network settings document.
	 * uninstall.php deletes it on every site.
	 *
	 * @since 4.0.0
	 */
	public const DISMISSED_OPTION = 'wpcy_announcements_dismissed';

	/**
	 * Settings repository (controls `admin.news_enabled` and white-label `news_feed_url`).
	 *
	 * @var Repository
	 */
	private Repository $config;

	/**
	 * Local path or https://wpcy.com/… URL. Empty means do not fetch.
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
	 * Ed25519 verifier.
	 *
	 * @var ManifestVerifier
	 */
	private ManifestVerifier $verifier;

	/**
	 * Whether an explicit verifier was injected (strict detached signature mode).
	 *
	 * @var bool
	 */
	private bool $require_signature;

	/**
	 * Constructor. Does not register hooks or fetch.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository            $config   Settings access (`admin.news_enabled` & white-label feed URL).
	 * @param string                $source   Fixture path or official HTTPS URL. Empty disables fetch.
	 * @param callable|null         $fetcher  Optional `fn(string $source): string`.
	 * @param ManifestVerifier|null $verifier Ed25519 verifier.
	 */
	public function __construct( Repository $config, string $source = '', $fetcher = null, $verifier = null ) {
		$this->config            = $config;
		$this->source            = $source;
		$this->fetcher           = is_callable( $fetcher ) ? $fetcher : null;
		$this->require_signature = $verifier instanceof ManifestVerifier;
		$this->verifier          = $verifier instanceof ManifestVerifier ? $verifier : new ManifestVerifier();
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'admin.announcements';
	}

	/**
	 * REST, admin, and cron. rest_api_init runs before REST_REQUEST.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return Environment::CONTEXTS;
	}

	/**
	 * No module graph edges.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * Hook REST and the daily refresh. Constructor does not register hooks.
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( self::CRON_HOOK, array( $this, 'cron_refresh' ) );

		if ( ! $this->is_enabled() || '' === $this->effective_source() ) {
			return;
		}
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			if ( function_exists( 'wp_schedule_event' ) ) {
				wp_schedule_event( time(), 'daily', self::CRON_HOOK );
			}
		}
	}

	/**
	 * Register GET /announcements and POST /announcements/{id}/dismiss.
	 *
	 * @since 4.0.0
	 */
	public function register_routes(): void {
		( new AnnouncementsController( $this ) )->register_routes();
	}

	/**
	 * Cron callback. refresh() returns the document and cannot be the hook.
	 *
	 * @since 4.0.0
	 */
	public function cron_refresh(): void {
		$this->refresh();
	}

	/**
	 * Configured source (or active white-label HTTPS override). Empty when fetch is disabled.
	 *
	 * @since 4.0.0
	 */
	public function source(): string {
		$custom = $this->whitelabel_feed_url();
		return '' !== $custom ? $custom : $this->source;
	}

	/**
	 * Whether announcements push is enabled in `admin.news_enabled`.
	 */
	public function is_enabled(): bool {
		$settings = $this->config->all();
		if ( isset( $settings['admin'] ) && is_array( $settings['admin'] ) && array_key_exists( 'news_enabled', $settings['admin'] ) ) {
			return (bool) $settings['admin']['news_enabled'];
		}
		return true;
	}

	/**
	 * Active entitled white-label custom HTTPS feed URL, or empty string.
	 */
	private function whitelabel_feed_url(): string {
		$wl  = WhiteLabel::resolve( $this->config->all() );
		$url = $wl['enabled'] ? trim( $wl['news_feed_url'] ) : '';
		if ( '' !== $url && 0 === strpos( $url, 'https://' ) && UrlGuard::allows( $url ) ) {
			return $url;
		}
		return '';
	}

	/**
	 * Effective source URL/path for fetching.
	 */
	private function effective_source(): string {
		return $this->source();
	}

	/**
	 * REST payload: cached undismissed items, at most $limit (default 5, max 20).
	 *
	 * No cache or disabled → generated_at null and items []. Does not error.
	 *
	 * @since 4.0.0
	 *
	 * @param int $limit Max items to return (1..20, default VISIBLE_LIMIT).
	 * @return array{generated_at: string|null, items: list<array<string, string>>}
	 */
	public function payload( int $limit = self::VISIBLE_LIMIT ): array {
		if ( ! $this->is_enabled() ) {
			return array(
				'generated_at' => null,
				'items'        => array(),
			);
		}

		$cached = $this->cached_document();
		if ( ! is_array( $cached ) && '' !== $this->effective_source() ) {
			$this->refresh();
			$cached = $this->cached_document();
		}

		if ( ! is_array( $cached ) ) {
			return array(
				'generated_at' => null,
				'items'        => array(),
			);
		}

		$generated = $cached['generated_at'];
		if ( '' === $generated ) {
			$generated = null;
		}

		$cap = max( 1, min( 20, $limit ) );

		return array(
			'generated_at' => $generated,
			'items'        => $this->visible_items( $cached, $cap ),
		);
	}

	/**
	 * Append $id to this site's dismissed ids (max 100, drop oldest). Unknown ids accepted.
	 *
	 * Stored in the DISMISSED_OPTION site option, not in settings, so a
	 * subsite never writes the network settings document.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Announcement id.
	 */
	public function dismiss( string $id ): void {
		$id = trim( $id );
		if ( '' === $id || strlen( $id ) > 128 ) {
			return;
		}

		$dismissed = $this->dismissed_ids();
		if ( in_array( $id, $dismissed, true ) ) {
			return;
		}

		$dismissed[] = $id;
		if ( count( $dismissed ) > self::DISMISSED_CAP ) {
			$dismissed = array_slice( $dismissed, -1 * self::DISMISSED_CAP );
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::DISMISSED_OPTION, $dismissed, false );
		}
	}

	/**
	 * Fetch, sanitize, replace the cache. Failure keeps the previous cache.
	 *
	 * @since 4.0.0
	 *
	 * @return array{generated_at: string, items: list<array<string, string>>}|null
	 */
	public function refresh() {
		$previous = $this->cached_document();
		if ( ! $this->is_enabled() ) {
			return $previous;
		}

		$custom_url = $this->whitelabel_feed_url();
		$is_custom  = '' !== $custom_url;
		$target     = $is_custom ? $custom_url : $this->source;
		if ( '' === $target ) {
			return $previous;
		}

		$raw = $this->read_source( $target, $is_custom );
		if ( '' === $raw ) {
			return $previous;
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return $previous;
		}

		if ( ! $is_custom ) {
			if ( array_key_exists( 'signature', $decoded ) || $this->require_signature || ! $this->is_official_hub_url( $target ) ) {
				if ( ! $this->verifier->verify( $decoded ) ) {
					return $previous;
				}
				unset( $decoded['signature'] );
			}
		} elseif ( ! isset( $decoded['items'] ) && array_values( $decoded ) === $decoded ) {
			$decoded = array(
				'generated_at' => gmdate( 'Y-m-d\\TH:i:s\\Z' ),
				'items'        => $decoded,
			);
		}

		$clean = $this->sanitize_document( $decoded, $is_custom );
		if ( ! is_array( $clean ) ) {
			return $previous;
		}

		$this->store( $clean );
		return $clean;
	}
}
