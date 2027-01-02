<?php
/**
 * Rewrite api.wordpress.org / downloads.wordpress.org to split origins.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\WordPressOrg;

use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Core\ConditionalModule;
use WenPai\ChinaYes\Core\Config;
use WenPai\ChinaYes\Core\Environment;

/**
 * Conditional WordPress.org connectivity module.
 */
final class WordPressOrgModule implements ConditionalModule {

	use WordPressOrgHttpTrait;

	/**
	 * Package-mirror probe.
	 *
	 * @var MirrorProbe
	 */
	private MirrorProbe $probe;

	/**
	 * HTTP request used after rewrite: function( string $url, array $args ): mixed
	 *
	 * Callable is not a valid PHP 7.4 property type.
	 *
	 * @var callable
	 */
	private $request;

	/**
	 * Whether package (install zip / language pack) rewrite is allowed.
	 *
	 * No entitlements client: default false (limited-free). Metadata still rewrites.
	 * Callable is not a valid PHP 7.4 property type.
	 *
	 * @var callable
	 */
	private $packages_allowed;

	/**
	 * Last URL passed to $request (tests).
	 *
	 * @var string
	 */
	private string $last_request_url = '';

	/**
	 * Last args passed to $request (tests).
	 *
	 * @var array<string, mixed>
	 */
	private array $last_request_args = array();

	/**
	 * Microtime when a direct (non-rewritten) version-check started.
	 *
	 * @var float
	 */
	private float $version_check_started = 0.0;

	/**
	 * Per-host down TTL used to count mirror_fallbacks once per outage.
	 *
	 * @var MirrorHealth
	 */
	private MirrorHealth $health;

	/**
	 * Wire probe, optional HTTP request, package-entitlement hook, and health cache.
	 *
	 * @param MirrorProbe       $probe            Usability probe.
	 * @param callable|null     $request          Defaults to wp_remote_request().
	 * @param callable|null     $packages_allowed Defaults to entitlement filter, false if absent.
	 * @param MirrorHealth|null $health           Defaults to a new MirrorHealth().
	 */
	public function __construct( MirrorProbe $probe, $request = null, $packages_allowed = null, $health = null ) {
		$this->probe   = $probe;
		$this->request = null !== $request ? $request : 'wp_remote_request';
		$this->health  = $health instanceof MirrorHealth ? $health : new MirrorHealth();

		if ( null !== $packages_allowed ) {
			$this->packages_allowed = $packages_allowed;
			return;
		}

		$this->packages_allowed = static function () {
			if ( function_exists( 'apply_filters' ) ) {
				return (bool) apply_filters( 'wpcy_entitlement_allows', false, 'connectivity.wordpress_org.packages' );
			}

			return false;
		};
	}

	/**
	 * Module id. Same path as the config key.
	 */
	public function id(): string {
		return 'connectivity.wordpress_org';
	}

	/**
	 * No module graph edges.
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * Same scenes as 3.x Super: admin and cron. Not frontend.
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return array(
			Environment::ADMIN,
			Environment::CRON,
		);
	}

	/**
	 * Off, recovery, or rewrite-disabled scenes skip register().
	 *
	 * @param Config      $config      Config read model.
	 * @param Environment $environment Current request scene.
	 */
	public function enabled( Config $config, Environment $environment ): bool {
		if ( $config->get( 'connectivity.wordpress_org', 'auto' ) === 'off' ) {
			return false;
		}

		if ( true === $config->get( 'recovery_mode', false ) ) {
			return false;
		}

		return $environment->allowsUrlRewrite();
	}

	/**
	 * Hook pre_http_request. Constructor does not register hooks.
	 */
	public function register(): void {
		add_filter( 'pre_http_request', array( $this, 'filter_wordpress_org' ), 100, 3 );
		add_filter( 'http_response', array( $this, 'observe_version_check' ), 10, 3 );
	}

	/**
	 * Rewrite WordPress.org API / download requests onto split origins.
	 *
	 * Signature matches the pre_http_request filter (3 args).
	 *
	 * @param mixed $preempt     Short-circuit value.
	 * @param mixed $parsed_args Request args from WordPress.
	 * @param mixed $url         Request URL from WordPress.
	 * @return mixed
	 */
	public function filter_wordpress_org( $preempt, $parsed_args, $url ) {
		$mirror_url = $this->rewritten_url( is_string( $url ) ? $url : '' );

		if ( null === $mirror_url ) {
			if ( is_string( $url ) && $this->is_core_version_check( $url ) ) {
				$this->version_check_started = microtime( true );
			}
			return $preempt;
		}

		$args = is_array( $parsed_args ) ? $parsed_args : array();

		$path        = $this->url_part( $mirror_url, PHP_URL_PATH );
		$is_download = ! empty( $args['stream'] ) || (bool) preg_match( '/\.(?:zip|tar\.gz)$/i', $path );
		$raw_timeout = isset( $args['timeout'] ) ? (float) $args['timeout'] : 0.0;

		if ( $is_download ) {
			$timeout = $raw_timeout <= 0.0
				? 60.0
				: min( 120.0, max( 30.0, $raw_timeout ) );
		} else {
			$timeout = ( $raw_timeout > 10.0 || $raw_timeout <= 0.0 )
				? 10.0
				: $raw_timeout;
		}

		$args['timeout']         = $timeout;
		$args['sslverify']       = true;
		$this->last_request_url  = $mirror_url;
		$this->last_request_args = $args;

		$started  = microtime( true );
		$response = ( $this->request )( $mirror_url, $args );
		$elapsed  = microtime( true ) - $started;

		if ( $this->mirror_request_failed( $response ) ) {
			$this->health->remember( MirrorHealth::host_of( $mirror_url ), 'down', Origins::DOWN_TTL );
			return $preempt;
		}

		$this->count_mirror_response( $response, $url, $elapsed );

		return $response;
	}

	/**
	 * Direct (non-rewritten) version-check: record update_check with tone neutral.
	 *
	 * Mirror responses are counted in count_mirror_response(); this only
	 * observes api.wordpress.org so the inner mirror request is skipped.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed                $response HTTP result.
	 * @param array<string, mixed> $args     Request args.
	 * @param mixed                $url      Request URL.
	 * @return mixed
	 */
	public function observe_version_check( $response, $args, $url ) {
		unset( $args );
		if ( ! is_string( $url ) || ! $this->is_core_version_check( $url ) ) {
			return $response;
		}
		if ( Origins::UPSTREAM_API_HOST !== $this->url_host( $url ) ) {
			return $response;
		}
		$code = $this->response_code( $response );
		if ( $code < 200 || $code >= 300 || ! function_exists( 'do_action' ) ) {
			return $response;
		}
		$elapsed                     = $this->version_check_started > 0.0
			? microtime( true ) - $this->version_check_started
			: 0.0;
		$this->version_check_started = 0.0;
		do_action(
			'wpcy_events_record',
			'update_check',
			array(
				'version'    => $this->latest_core_version( $response ),
				'seconds'    => number_format( $elapsed, 1, '.', '' ),
				'via_mirror' => false,
			)
		);
		return $response;
	}

	/**
	 * Count 2xx version-check / install-zip hits and record update_check.
	 *
	 * Other rewritten metadata (plugin info, update-check lists) is not counted:
	 * overview numbers must stay explainable (prefer undercount to inflation).
	 *
	 * @param mixed  $response HTTP result.
	 * @param string $original Original WordPress.org URL.
	 * @param float  $elapsed  Seconds.
	 */
	private function count_mirror_response( $response, string $original, float $elapsed ): void {
		if ( ! function_exists( 'do_action' ) ) {
			return;
		}

		$code = $this->response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return;
		}

		if ( $this->is_counted_mirror_download( $original ) ) {
			do_action( 'wpcy_stats_increment', 'mirror_downloads', 1 );
			$bytes = $this->response_bytes( $response );
			if ( $bytes > 0 ) {
				do_action( 'wpcy_stats_increment', 'mirror_bytes_saved', $bytes );
			}
		}

		if ( ! $this->is_core_version_check( $original ) ) {
			return;
		}

		do_action(
			'wpcy_events_record',
			'update_check',
			array(
				'version'    => $this->latest_core_version( $response ),
				'seconds'    => number_format( $elapsed, 1, '.', '' ),
				'via_mirror' => true,
			)
		);
	}
}
