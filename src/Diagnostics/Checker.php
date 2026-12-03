<?php
/**
 * Connection probes for WordPress.org mirrors, public-library nodes, and avatar lines.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Connectivity\WordPressOrg\Origins;
use WenPai\ChinaYes\Stats\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the frozen diagnostics result objects consumed by REST, CLI, and Site Health.
 */
final class Checker {
	use CheckerProbeTrait;

	/**
	 * Transient that holds the last run.
	 *
	 * @since 4.0.0
	 */
	public const STORE_KEY = 'wpcy_diagnostics_results';

	/**
	 * Result: domestic target reached.
	 *
	 * @since 4.0.0
	 */
	public const RESULT_OK = 'ok';

	/**
	 * Result: domestic failed, original upstream reached.
	 *
	 * @since 4.0.0
	 */
	public const RESULT_FALLBACK = 'fallback';

	/**
	 * Result: neither domestic nor upstream reached.
	 *
	 * @since 4.0.0
	 */
	public const RESULT_DOWN = 'down';

	/**
	 * HTTP GET: function( string $url, array $args ): mixed
	 *
	 * @var callable
	 */
	private $http_get;

	/**
	 * Store reader: function( string $key ): mixed
	 *
	 * @var callable
	 */
	private $get_store;

	/**
	 * Store writer: function( string $key, mixed $value, int $ttl ): bool
	 *
	 * @var callable
	 */
	private $set_store;

	/**
	 * Optional config. Null uses built-in probe defaults.
	 *
	 * Accepts Core\Config or Repository (M1-05b implements Config).
	 *
	 * @var object|null
	 */
	private $config;

	/**
	 * Clock: function(): string UTC ISO 8601.
	 *
	 * @var callable
	 */
	private $now;

	/**
	 * Optional event log. Null uses do_action( 'wpcy_events_record' ) path via Events instance.
	 *
	 * @var Events|null
	 */
	private $events;

	/**
	 * Optional mirror health cache updated on each target probe.
	 *
	 * @var MirrorHealth|null
	 */
	private $health;

	/**
	 * Wire HTTP, store, config, and clock. Constructor does not probe.
	 *
	 * @since 4.0.0
	 *
	 * @param callable|null     $http_get  Defaults to wp_remote_get().
	 * @param callable|null     $get_store Defaults to get_transient().
	 * @param callable|null     $set_store Defaults to set_transient().
	 * @param object|null       $config    Optional dotted-path config (Config or Repository).
	 * @param callable|null     $now       Defaults to gmdate UTC Z.
	 * @param Events|null       $events    Optional event log for group transitions.
	 * @param MirrorHealth|null $health    Optional mirror health cache. Defaults to a MirrorHealth bound to the store callbacks.
	 */
	public function __construct( $http_get = null, $get_store = null, $set_store = null, $config = null, $now = null, $events = null, $health = null ) {
		$this->http_get  = null !== $http_get ? $http_get : 'wp_remote_get';
		$this->get_store = null !== $get_store ? $get_store : 'get_transient';
		$this->set_store = null !== $set_store ? $set_store : 'set_transient';
		$this->config    = ( is_object( $config ) && method_exists( $config, 'get' ) ) ? $config : null;
		$this->now       = null !== $now ? $now : static function () {
			return gmdate( 'Y-m-d\TH:i:s\Z' );
		};
		$this->events    = $events instanceof Events ? $events : null;
		$this->health    = $health instanceof MirrorHealth ? $health : null;
	}

	/**
	 * Probe every target, persist, and return the result objects.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}>
	 */
	public function run(): array {
		$before     = $this->latest();
		$checked_at = (string) ( $this->now )();
		$results    = array();

		foreach ( $this->targets() as $spec ) {
			$results[] = $this->probe_target( $spec, $checked_at );
		}

		( $this->set_store )( self::STORE_KEY, $results, DAY_IN_SECONDS );
		$this->events()->record_checker_transition( $before, $results );

		return $results;
	}

	/**
	 * Event log used for group-status transitions.
	 *
	 * @since 4.0.0
	 */
	private function events(): Events {
		if ( ! $this->events instanceof Events ) {
			$this->events = new Events( $this->config, $this->now );
		}

		return $this->events;
	}

	/**
	 * Mirror health cache written after each probe target.
	 *
	 * @since 4.0.0
	 */
	private function health(): MirrorHealth {
		if ( ! $this->health instanceof MirrorHealth ) {
			$this->health = new MirrorHealth( $this->get_store, $this->set_store );
		}

		return $this->health;
	}

	/**
	 * Last stored results. Empty when no run has succeeded in writing.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}>
	 */
	public function latest(): array {
		$stored = ( $this->get_store )( self::STORE_KEY );
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$out = array();
		foreach ( $stored as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$normalized = $this->normalize( $row );
			if ( null !== $normalized ) {
				$out[] = $normalized;
			}
		}

		return $out;
	}

	/**
	 * Envelope used by REST GET /diagnostics (targets only).
	 *
	 * @since 4.0.0
	 *
	 * @return array{targets: list<array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}>}
	 */
	public function snapshot(): array {
		return array(
			'targets' => $this->latest(),
		);
	}

	/**
	 * Probe plan: WordPress.org mirrors, public-library nodes, avatar line.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{target: string, url: string, upstream_url: string}>
	 */
	public function targets(): array {
		$plan = array(
			array(
				'target'       => 'api.wenpai.net',
				'url'          => Origins::API_ORIGIN . '/core/version-check/1.7/',
				'upstream_url' => 'https://api.wordpress.org/core/version-check/1.7/',
			),
			array(
				'target'       => 'downloads.wenpai.net',
				'url'          => Origins::PACKAGE_ORIGIN . Origins::PROBE_PATH,
				'upstream_url' => 'https://downloads.wordpress.org' . Origins::PROBE_PATH,
			),
		);

		$probes = MirrorHealth::probe_targets();
		$public = array(
			'cdnjs.admincdn.com'       => 'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js',
			'jsd.admincdn.com'         => 'https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js',
			'googleajax.admincdn.com'  => 'https://ajax.googleapis.com/ajax/libs/jquery/3.7.1/jquery.min.js',
			'googlefonts.admincdn.com' => 'https://fonts.googleapis.com/css2?family=Roboto:wght@400',
		);

		foreach ( $public as $host => $upstream ) {
			$path   = isset( $probes[ $host ] ) ? $probes[ $host ] : '/';
			$plan[] = array(
				'target'       => $host,
				'url'          => 'https://' . $host . $path,
				'upstream_url' => $upstream,
			);
		}

		$avatar = $this->avatar_target();
		if ( null !== $avatar ) {
			$plan[] = $avatar;
		}

		$icons = $this->icon_photos_target();
		if ( null !== $icons ) {
			$plan[] = $icons;
		}

		return $plan;
	}
}
