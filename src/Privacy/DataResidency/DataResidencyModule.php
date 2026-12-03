<?php
/**
 * Outbound host table: record and ignore now; reroute when ingest is ready.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Privacy\DataResidency;

use WenPai\ChinaYes\Core\Config;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Core\Module;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Matches pre_http_request against the signed ruleset.
 *
 * Users cannot add hosts. B-tier stores host / data_class / count / last_seen only.
 */
final class DataResidencyModule implements Module {
	use DataResidencyModuleHelpersTrait;

	/**
	 * Option that holds the B-tier host log. Not a user setting.
	 *
	 * @since 4.0.0
	 */
	public const LOG_OPTION = 'wpcy_residency_log';

	/**
	 * Signed host table.
	 *
	 * @var Ruleset
	 */
	private Ruleset $ruleset;

	/**
	 * Whether the cloud-bridge ingest health probe currently succeeds.
	 *
	 * M1-09: always false. Health URL and interval are 待定（M0）.
	 * PHP 7.4 has no union property types.
	 *
	 * @var bool|callable
	 */
	private $ingest_ready;

	/**
	 * Optional config for profile gate (scheme A + insurance). Null → domestic.
	 *
	 * @var Config|null
	 */
	private $config;

	/**
	 * In-memory B-tier log keyed by host.
	 *
	 * @var array<string, array{host: string, data_class: string, count: int, last_seen: string}>
	 */
	private array $log = array();

	/**
	 * Noise rows skipped this request (L0 / .org / CDN). Not persisted.
	 *
	 * @var list<array{host: string, match: string, reason: string}>
	 */
	private array $noise_skipped = array();

	/**
	 * Create the module. Constructor does not register hooks.
	 *
	 * @since 4.0.0
	 *
	 * @param Ruleset|null  $ruleset      Host table. Null loads the shipped baseline.
	 * @param bool|callable $ingest_ready Probe. False in this task.
	 * @param Config|null   $config       Effective settings. Null treats profile as domestic.
	 */
	public function __construct( $ruleset = null, $ingest_ready = false, $config = null ) {
		$this->ruleset      = $ruleset instanceof Ruleset ? $ruleset : new Ruleset();
		$this->ingest_ready = $ingest_ready;
		$this->config       = $config instanceof Config ? $config : null;
		$this->log          = $this->load_log();
	}

	/**
	 * Module id.
	 *
	 * @since 4.0.0
	 */
	public function id(): string {
		return 'privacy.data_residency';
	}

	/**
	 * HTTP leaves from every scene.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return Environment::CONTEXTS;
	}

	/**
	 * Hook pre_http_request: L0 at 5, L1 at 10, noise at 12.
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_filter( 'pre_http_request', array( $this, 'filter_l0' ), 5, 3 );
		add_filter( 'pre_http_request', array( $this, 'filter_pre_http_request' ), 10, 3 );
		add_filter( 'pre_http_request', array( $this, 'filter_noise_block' ), 12, 3 );
	}

	/**
	 * L0: protected hosts always leave. No reroute, no record.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed                $preempt Short-circuit value from earlier filters.
	 * @param array<string, mixed> $args    Request arguments.
	 * @param string               $url     Request URL.
	 * @return mixed
	 */
	public function filter_l0( $preempt, $args, $url ) {
		unset( $args );
		if ( '' === $url ) {
			return $preempt;
		}
		if ( $this->ruleset->is_protected( $this->request_host( $url ) ) ) {
			return $preempt;
		}

		return $preempt;
	}

	/**
	 * Match $url and apply record / ignore / reroute.
	 *
	 * Reroute with enabled_when=ingest_ready does not rewrite when the probe is false.
	 * That miss does not fall back to record and does not copy-then-forward.
	 * L0 hosts skip A/B entirely.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed                $preempt Short-circuit value from earlier filters.
	 * @param array<string, mixed> $args    Request arguments.
	 * @param string               $url     Request URL.
	 * @return mixed
	 */
	public function filter_pre_http_request( $preempt, $args, $url ) {
		unset( $args );
		if ( '' === $url ) {
			return $preempt;
		}

		if ( $this->ruleset->is_protected( $this->request_host( $url ) ) ) {
			return $preempt;
		}

		$rule = $this->ruleset->match( $url );
		if ( ! is_array( $rule ) ) {
			return $preempt;
		}

		$action = isset( $rule['action'] ) && is_string( $rule['action'] ) ? $rule['action'] : '';

		if ( 'record' === $action ) {
			$this->record( $url, $rule );
			return $preempt;
		}

		if ( 'ignore' === $action ) {
			return $preempt;
		}

		if ( 'reroute' === $action ) {
			if ( $this->reroute_enabled( $rule ) ) {
				return $this->reroute( $preempt, $url, $rule );
			}
			return $preempt;
		}

		return $preempt;
	}

	/**
	 * Noise pack between L1 (10) and L2 (15). Does not override L0 or L1 A/B.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed                $preempt Short-circuit value from earlier filters.
	 * @param array<string, mixed> $args    Request arguments.
	 * @param string               $url     Request URL.
	 * @return mixed
	 */
	public function filter_noise_block( $preempt, $args, $url ) {
		unset( $args );
		if ( false !== $preempt ) {
			return $preempt;
		}
		if ( '' === $url || ! $this->noise_enabled() ) {
			return $preempt;
		}

		$host = $this->request_host( $url );
		if ( '' === $host || $this->ruleset->is_protected( $host ) ) {
			return $preempt;
		}

		if ( $this->l1_claimed( $url ) ) {
			return $preempt;
		}

		$hit = $this->ruleset->noise_match( $host );
		if ( ! is_array( $hit ) ) {
			return $preempt;
		}

		$skipped = isset( $hit['skipped'] ) && is_string( $hit['skipped'] ) ? $hit['skipped'] : '';
		if ( '' !== $skipped ) {
			$hit_host              = isset( $hit['host'] ) && is_string( $hit['host'] ) ? $hit['host'] : $host;
			$hit_match             = isset( $hit['match'] ) && is_string( $hit['match'] ) ? $hit['match'] : 'exact';
			$this->noise_skipped[] = array(
				'host'   => $hit_host,
				'match'  => $hit_match,
				'reason' => $skipped,
			);
			return $preempt;
		}

		if ( function_exists( 'do_action' ) ) {
			do_action( 'wpcy_stats_increment', 'outbound_blocked', 1 );
		}
		return new WP_Error( 'wpcy_noise_block_blocked', 'wpcy_noise_block_blocked' );
	}

	/**
	 * Noise rows ignored at runtime (not persisted).
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{host: string, match: string, reason: string}>
	 */
	public function noise_skipped(): array {
		return $this->noise_skipped;
	}

	/**
	 * B-tier log: host / data_class / count / last_seen only.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, array{host: string, data_class: string, count: int, last_seen: string}>
	 */
	public function log(): array {
		return $this->log;
	}

	/**
	 * Loaded ruleset.
	 *
	 * @since 4.0.0
	 */
	public function ruleset(): Ruleset {
		return $this->ruleset;
	}

	/**
	 * Whether a reroute rule may rewrite the URL.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $rule Matched rule.
	 */
	public function reroute_enabled( array $rule ): bool {
		if ( 'domestic' !== $this->current_profile() ) {
			return false;
		}

		$when = isset( $rule['enabled_when'] ) && is_string( $rule['enabled_when'] )
			? $rule['enabled_when']
			: 'ingest_ready';

		if ( 'always' === $when ) {
			return $this->target_is_usable( $rule );
		}

		if ( 'ingest_ready' === $when ) {
			return $this->is_ingest_ready() && $this->target_is_usable( $rule );
		}

		return false;
	}
}
