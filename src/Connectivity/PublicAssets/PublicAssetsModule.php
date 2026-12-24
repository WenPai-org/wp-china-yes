<?php
/**
 * Whitelist rewrite of public asset URLs; keep origin URL on node failure.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\PublicAssets;

use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Connectivity\Scope;
use WenPai\ChinaYes\Connectivity\WooCommerce\PaymentBypass;
use WenPai\ChinaYes\Core\ConditionalModule;
use WenPai\ChinaYes\Core\Config;
use WenPai\ChinaYes\Core\Environment;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module id connectivity.public_assets.
 */
final class PublicAssetsModule implements ConditionalModule {

	/**
	 * Config read model.
	 *
	 * @var Config
	 */
	private Config $config;

	/**
	 * Whitelist table.
	 *
	 * @var AssetMap
	 */
	private AssetMap $map;

	/**
	 * Node health.
	 *
	 * @var MirrorHealth
	 */
	private MirrorHealth $health;

	/**
	 * Optional signed mirror manifest client.
	 *
	 * @var Manifest|null
	 */
	private ?Manifest $manifest;

	/**
	 * Optional frontend <2KB fallback SDK injector.
	 *
	 * @var BrowserFallbackLoader|null
	 */
	private ?BrowserFallbackLoader $browser_loader;

	/**
	 * Optional signed slow-resource ruleset client for low-frequency WP-Cron sync.
	 *
	 * @var SlowResourceRuleset|null
	 */
	private ?SlowResourceRuleset $slow_ruleset;

	/**
	 * Whether this request already counted one rewrite.
	 *
	 * @var bool
	 */
	private bool $counted = false;

	/**
	 * Constructor. Does not register hooks.
	 *
	 * @since 4.0.0
	 *
	 * @param Config                     $config         Config read model.
	 * @param AssetMap                   $map            Whitelist table.
	 * @param MirrorHealth               $health         Node health.
	 * @param Manifest|null              $manifest       Optional signed manifest manager.
	 * @param BrowserFallbackLoader|null $browser_loader Optional browser SDK injector.
	 * @param SlowResourceRuleset|null   $slow_ruleset   Optional signed slow-resource ruleset client.
	 */
	public function __construct(
		Config $config,
		AssetMap $map,
		MirrorHealth $health,
		?Manifest $manifest = null,
		?BrowserFallbackLoader $browser_loader = null,
		?SlowResourceRuleset $slow_ruleset = null
	) {
		$this->config         = $config;
		$this->map            = $map;
		$this->health         = $health;
		$this->manifest       = $manifest;
		$this->browser_loader = $browser_loader;
		$this->slow_ruleset   = $slow_ruleset;
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'connectivity.public_assets';
	}

	/**
	 * No module dependencies.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * Loader src runs on admin and frontend.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return array( Environment::ADMIN, Environment::FRONTEND );
	}

	/**
	 * Empty items, scope off/mismatch, recovery_mode, or rewrite-disallowed → off.
	 *
	 * @since 4.0.0
	 *
	 * @param Config      $config      Config read model.
	 * @param Environment $environment Current request scene.
	 */
	public function enabled( Config $config, Environment $environment ): bool {
		if ( $config->get( 'recovery_mode' ) ) {
			return false;
		}

		if ( ! $environment->allowsUrlRewrite() ) {
			return false;
		}

		if ( Scope::FRONTEND === Scope::current() && PaymentBypass::is_wc_api_or_ajax_request() ) {
			return false;
		}

		$items = $this->items_from( $config );
		$scope = $this->scope_from( $config );

		if ( array() === $items || 'off' === $scope ) {
			return false;
		}

		return $this->scope_matches( $scope );
	}

	/**
	 * Register loader-src filters. Emoji settings only when emoji is enabled
	 * and jsd.admincdn.com is healthy.
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_filter( 'style_loader_src', array( $this, 'rewrite' ), 999 );
		add_filter( 'script_loader_src', array( $this, 'rewrite' ), 999 );
		$this->register_slow_ruleset_cron();

		if ( null !== $this->browser_loader && Environment::FRONTEND === Scope::current() ) {
			$this->browser_loader->register( new Environment( Environment::FRONTEND, true ) );
		}

		if ( ! $this->emoji_enabled()
			|| ! $this->health->is_healthy( 'jsd.admincdn.com' )
			|| ( null !== $this->manifest && $this->manifest->is_kill_switch() )
		) {
			return;
		}

		add_filter( 'emoji_url', array( $this, 'rewrite' ), 999 );
		add_filter( 'emoji_svg_url', array( $this, 'rewrite' ), 999 );
		$this->register_emoji_settings();
	}

	/**
	 * Rewrite a single URL. Off-whitelist or down node → origin.
	 *
	 * Connectivity rewrites are free; this module does not consult entitlements.
	 *
	 * @since 4.0.0
	 *
	 * @param string $src Original URL.
	 */
	public function rewrite( string $src ): string {
		if ( PaymentBypass::is_payment_url( $src ) ) {
			return $src;
		}

		if ( Scope::FRONTEND === Scope::current() && PaymentBypass::should_bypass_frontend_rewrite( $this->config ) ) {
			return $src;
		}

		$enabled = $this->items_from( $this->config );
		$scope   = $this->scope_from( $this->config );
		if ( array() === $enabled || 'off' === $scope || ! $this->scope_matches( $scope ) ) {
			return $src;
		}

		$key = $this->map->match_key( $src, $enabled );
		if ( null !== $this->manifest && '' !== $key ) {
			$canonical = $this->map->replace_if_whitelisted( $src, array( $key ) );
			$resolved  = $this->manifest->resolve_url( $src, $key, $this->health, null, $canonical );
			if ( null !== $resolved ) {
				if ( $resolved !== $src ) {
					$this->count_once();
				}
				return $resolved;
			}
		}

		$mapped = $this->map->replace_if_whitelisted( $src, $enabled );
		if ( $mapped === $src ) {
			return $src;
		}

		$primary_healthy = $this->health->is_healthy( MirrorHealth::host_of( $mapped ) );
		if ( $primary_healthy && null !== $this->manifest ) {
			$manifest_cls = Manifest::ASSET_KEY_TO_CLASS[ $key ] ?? '';
			$cls_state    = '' !== $manifest_cls ? $this->manifest->class_state( $manifest_cls, $this->health ) : null;
			if ( null === $cls_state && 'emoji' === $key ) {
				$cls_state = $this->manifest->class_state( 'npm', $this->health );
			}
			if ( 'down' === $cls_state ) {
				$primary_healthy = false;
			}
		}

		if ( $primary_healthy ) {
			$this->count_once();
			return $mapped;
		}

		$fallback = $this->map->replace_with_fallback( $src, $enabled );
		if ( $fallback !== $src && $this->health->is_healthy( MirrorHealth::host_of( $fallback ) ) ) {
			$this->count_once();
			return $fallback;
		}

		return $src;
	}

	/**
	 * Count one rewrite per output (admin or frontend). Not per URL.
	 *
	 * @since 4.0.0
	 */
	private function count_once(): void {
		if ( $this->counted || ! function_exists( 'do_action' ) ) {
			return;
		}
		$this->counted = true;
		$counter       = Scope::ADMIN === Scope::current()
			? 'assets_rewrites_admin'
			: 'assets_rewrites_frontend';
		do_action( 'wpcy_stats_increment', $counter, 1 );
	}

	/**
	 * Whether emoji is in the enabled set.
	 *
	 * @since 4.0.0
	 */
	private function emoji_enabled(): bool {
		return in_array( 'emoji', $this->items_from( $this->config ), true );
	}

	/**
	 * Whitelist tokens from connectivity.public_assets.items.
	 *
	 * @param Config $config Config read model.
	 * @return list<string>
	 */
	private function items_from( Config $config ): array {
		$assets = $config->get( 'connectivity.public_assets', array() );
		if ( is_array( $assets ) && isset( $assets['items'] ) && is_array( $assets['items'] ) ) {
			return $assets['items'];
		}

		return array();
	}

	/**
	 * Scope enum from connectivity.public_assets.scope.
	 *
	 * @param Config $config Config read model.
	 */
	private function scope_from( Config $config ): string {
		$assets = $config->get( 'connectivity.public_assets', array() );
		if ( is_array( $assets ) && isset( $assets['scope'] ) && is_string( $assets['scope'] ) ) {
			return $assets['scope'];
		}

		$dotted = $config->get( 'connectivity.public_assets.scope', null );
		return is_string( $dotted ) ? $dotted : 'both';
	}

	/**
	 * Whether $scope applies to Scope::current().
	 *
	 * @param string $scope both|admin|frontend|off.
	 */
	private function scope_matches( string $scope ): bool {
		if ( 'both' === $scope ) {
			return true;
		}

		return $scope === Scope::current();
	}

	/**
	 * Port of Acceleration::prepare_emoji_replacements settings injection.
	 *
	 * @since 4.0.0
	 */
	private function register_emoji_settings(): void {
		if ( function_exists( 'remove_action' ) ) {
			remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
			remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
			remove_action( 'wp_print_styles', 'print_emoji_styles' );
			remove_action( 'admin_print_styles', 'print_emoji_styles' );
		}

		if ( function_exists( 'remove_filter' ) ) {
			remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
			remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
			remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		}

		if ( function_exists( 'add_action' ) ) {
			add_action( 'wp_head', array( $this, 'print_emoji_settings' ), 1 );
		}
	}

	/**
	 * Print versioned Twemoji contract used by 3.x.
	 *
	 * Falls back to domestic s4.zstatic.net when the signed manifest marks npm as down.
	 *
	 * @since 4.0.0
	 */
	public function print_emoji_settings(): void {
		if ( Scope::FRONTEND === Scope::current() && PaymentBypass::should_bypass_frontend_rewrite( $this->config ) ) {
			return;
		}

		$concat = function_exists( 'includes_url' )
			? includes_url( 'js/wp-emoji-release.min.js' )
			: '';
		$concat = function_exists( 'esc_url' ) ? esc_url( $concat ) : $concat;

		$emoji_state = null !== $this->manifest ? $this->manifest->class_state( 'emoji', $this->health ) : null;
		if ( null === $emoji_state && null !== $this->manifest ) {
			$emoji_state = $this->manifest->class_state( 'npm', $this->health );
		}
		$npm_down = 'down' === $emoji_state;
		$base_dir = $npm_down
			? 'https://s4.zstatic.net/npm/@twemoji/api@15.0.3/dist/'
			: 'https://jsd.admincdn.com/npm/@twemoji/api@15.0.3/dist/';

		echo '<script>window._wpemojiSettings={"baseUrl":"' . $base_dir . '72x72/","ext":".png","svgUrl":"' . $base_dir . 'svg/","svgExt":".svg","source":{"concatemoji":"' . $concat . '"}};'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- base_dir is a static literal and concat already passed through esc_url when available.
		echo '</script>' . "\n";
	}

	/**
	 * Register low-frequency WP-Cron hook for signed slow-resource ruleset sync.
	 *
	 * Never executes outbound HTTP during frontend or admin page rendering.
	 *
	 * @since 4.1.0
	 */
	private function register_slow_ruleset_cron(): void {
		if ( function_exists( 'add_action' ) ) {
			add_action( SlowResourceRuleset::CRON_HOOK, array( $this, 'sync_slow_resource_ruleset' ) );
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( SlowResourceRuleset::CRON_HOOK ) ) {
			wp_schedule_event( time() + 3600, SlowResourceRuleset::CRON_SCHEDULE, SlowResourceRuleset::CRON_HOOK );
		}
	}

	/**
	 * WP-Cron callback: sync signed slow-resource ruleset silently in background.
	 *
	 * @since 4.1.0
	 */
	public function sync_slow_resource_ruleset(): void {
		$client = null !== $this->slow_ruleset ? $this->slow_ruleset : new SlowResourceRuleset();
		$client->run_cron_sync();
	}
}
