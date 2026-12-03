<?php
/**
 * Ring-buffer event log. Memory in the request; one option write on shutdown.
 *
 * Title and detail are generated here from rest-api.md §/events templates
 * and stored already translated (Chinese source text).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Stats;

use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Diagnostics\RouteGroups;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 50-entry `wpcy_events` log (autoload=false). ULID ids, UTC timestamps.
 */
final class Events {
	use EventsRenderTrait;

	/**
	 * Option key. Not a settings field.
	 *
	 * @since 4.0.0
	 */
	public const OPTION = 'wpcy_events';

	/**
	 * Ring size.
	 *
	 * @since 4.0.0
	 */
	public const CAPACITY = 50;

	/**
	 * Crockford Base32 alphabet (ULID).
	 *
	 * @since 4.0.0
	 */
	private const CROCKFORD = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

	/**
	 * Known types from rest-api.md §/events.
	 *
	 * @since 4.0.0
	 *
	 * @var list<string>
	 */
	public const TYPES = array(
		'first_check',
		'route_recovered',
		'mirror_fallback',
		'route_fallback',
		'route_down',
		'update_check',
		'migrated',
		'profile_set',
		'recovery_entered',
		'recovery_exited',
	);

	/**
	 * Optional config with get(). Used for recovery_mode.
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
	 * ULID factory: function(): string.
	 *
	 * @var callable
	 */
	private $ulid;

	/**
	 * In-memory entries, newest first.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $entries = array();

	/**
	 * Whether option contents have been loaded.
	 *
	 * @var bool
	 */
	private bool $loaded = false;

	/**
	 * Whether record() changed memory since load / last flush.
	 *
	 * @var bool
	 */
	private bool $dirty = false;

	/**
	 * Whether shutdown already flushed this request.
	 *
	 * @var bool
	 */
	private bool $flushed = false;

	/**
	 * Constructor. Does not read or write options.
	 *
	 * @since 4.0.0
	 *
	 * @param object|null   $config Config with get(), or null.
	 * @param callable|null $now    Clock returning UTC ISO 8601.
	 * @param callable|null $ulid   ULID generator.
	 */
	public function __construct( $config = null, $now = null, $ulid = null ) {
		$this->config = ( is_object( $config ) && method_exists( $config, 'get' ) ) ? $config : null;
		$this->now    = null !== $now ? $now : static function () {
			return gmdate( 'Y-m-d\TH:i:s\Z' );
		};
		$this->ulid   = null !== $ulid ? $ulid : array( self::class, 'generate_ulid' );
	}

	/**
	 * Append one event. No I/O. Unknown types are ignored.
	 *
	 * Recovery mode records only recovery_* types.
	 *
	 * @since 4.0.0
	 *
	 * @param string               $type Event type.
	 * @param array<string, mixed> $vars Template variables.
	 */
	public function record( string $type, array $vars = array() ): void {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return;
		}
		if ( $this->recovery_mode() && 0 !== strpos( $type, 'recovery_' ) ) {
			return;
		}

		$rendered = $this->render( $type, $vars );
		if ( null === $rendered ) {
			return;
		}

		$this->hydrate();
		$entry = array(
			'id'     => (string) ( $this->ulid )(),
			'at'     => (string) ( $this->now )(),
			'type'   => $type,
			'tone'   => $rendered['tone'],
			'title'  => $rendered['title'],
			'detail' => $rendered['detail'],
		);
		if ( isset( $vars['group'] ) && is_string( $vars['group'] ) && '' !== $vars['group'] ) {
			$entry['group'] = $vars['group'];
		}

		array_unshift( $this->entries, $entry );
		if ( count( $this->entries ) > self::CAPACITY ) {
			$this->entries = array_slice( $this->entries, 0, self::CAPACITY );
		}
		$this->dirty = true;
	}

	/**
	 * Newest-first slice. Does not write.
	 *
	 * @since 4.0.0
	 *
	 * @param int         $per_page Max rows (1–50).
	 * @param string|null $type     Optional type filter.
	 * @return list<array{id: string, at: string, type: string, tone: string, title: string, detail: string}>
	 */
	public function latest( int $per_page, $type = null ): array {
		$this->hydrate();
		$out = array();
		foreach ( $this->entries as $row ) {
			if ( is_string( $type ) && '' !== $type && ( ! isset( $row['type'] ) || $row['type'] !== $type ) ) {
				continue;
			}
			$out[] = array(
				'id'     => isset( $row['id'] ) ? (string) $row['id'] : '',
				'at'     => isset( $row['at'] ) ? (string) $row['at'] : '',
				'type'   => isset( $row['type'] ) ? (string) $row['type'] : '',
				'tone'   => isset( $row['tone'] ) ? (string) $row['tone'] : 'neutral',
				'title'  => isset( $row['title'] ) ? (string) $row['title'] : '',
				'detail' => isset( $row['detail'] ) ? (string) $row['detail'] : '',
			);
			if ( count( $out ) >= $per_page ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * Compare Checker snapshots and record route / first_check events.
	 *
	 * First run (empty `$before`) records `first_check` only.
	 *
	 * @since 4.0.0
	 *
	 * @param list<array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}> $before Previous Checker rows.
	 * @param list<array{target: string, result: string, latency_ms: int|null, checked_at: string, suggestion: string|null}> $after  New Checker rows.
	 */
	public function record_checker_transition( array $before, array $after ): void {
		$after_groups = RouteGroups::worst( $after );
		if ( array() === $before ) {
			$ok = 0;
			foreach ( $after_groups as $group ) {
				if ( Checker::RESULT_OK === $group['result'] ) {
					++$ok;
				}
			}
			$this->record(
				'first_check',
				array(
					'ok'    => $ok,
					'total' => count( $after_groups ),
				)
			);
			return;
		}

		$before_groups = array();
		foreach ( RouteGroups::worst( $before ) as $group ) {
			$before_groups[ $group['id'] ] = $group;
		}

		foreach ( $after_groups as $group ) {
			$prev = $before_groups[ $group['id'] ] ?? null;
			if ( ! is_array( $prev ) ) {
				continue;
			}
			$from = (string) $prev['result'];
			$to   = (string) $group['result'];
			if ( $from === $to ) {
				continue;
			}

			$vars = array(
				'route'    => $group['label'],
				'provider' => $group['provider'],
				'host'     => $group['host'],
				'group'    => $group['id'],
			);

			if ( Checker::RESULT_OK === $from && Checker::RESULT_FALLBACK === $to ) {
				$type = 'wordpress_org' === $group['id'] ? 'mirror_fallback' : 'route_fallback';
				$this->record( $type, $vars );
				continue;
			}

			if ( in_array( $from, array( Checker::RESULT_OK, Checker::RESULT_FALLBACK ), true )
				&& Checker::RESULT_DOWN === $to
			) {
				$this->record( 'route_down', $vars );
				continue;
			}

			if ( in_array( $from, array( Checker::RESULT_FALLBACK, Checker::RESULT_DOWN ), true )
				&& Checker::RESULT_OK === $to
			) {
				$vars['minutes'] = $this->minutes_since_non_ok( $group['id'] );
				$this->record( 'route_recovered', $vars );
			}
		}
	}

	/**
	 * Persist the ring once. No-op when nothing changed.
	 *
	 * @since 4.0.0
	 */
	public function flush(): void {
		if ( $this->flushed || ! $this->dirty ) {
			return;
		}
		$this->flushed = true;
		$this->hydrate();
		if ( ! function_exists( 'update_option' ) ) {
			$this->dirty = false;
			return;
		}
		update_option( self::OPTION, array( 'events' => $this->entries ), false );
		$this->dirty = false;
	}

	/**
	 * In-memory entries (tests). Newest first.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array<string, mixed>>
	 */
	public function entries(): array {
		$this->hydrate();
		return $this->entries;
	}

	/**
	 * 26-character Crockford ULID.
	 *
	 * Failures of random_bytes() fall back to wp_generate_password( 16, false )
	 * (or microtime) hashed to 10 bytes; the result is still 26 characters.
	 *
	 * @since 4.0.0
	 */
	public static function generate_ulid(): string {
		$time = (int) floor( microtime( true ) * 1000 );
		if ( $time < 0 ) {
			$time = 0;
		}

		$chars = array();
		for ( $i = 9; $i >= 0; $i-- ) {
			$chars[ $i ] = self::CROCKFORD[ $time & 31 ];
			$time        = intdiv( $time, 32 );
		}

		try {
			$bytes = random_bytes( 10 );
		} catch ( \Exception $e ) {
			unset( $e );
			$seed  = function_exists( 'wp_generate_password' )
				? wp_generate_password( 16, false )
				: (string) microtime( true );
			$bytes = substr( hash( 'sha256', $seed, true ), 0, 10 );
		}
		$acc  = 0;
		$bits = 0;
		for ( $i = 0; $i < 10; $i++ ) {
			$acc   = ( $acc << 8 ) | ord( $bytes[ $i ] );
			$bits += 8;
			while ( $bits >= 5 ) {
				$bits   -= 5;
				$chars[] = self::CROCKFORD[ ( $acc >> $bits ) & 31 ];
			}
		}
		if ( $bits > 0 ) {
			$chars[] = self::CROCKFORD[ ( $acc << ( 5 - $bits ) ) & 31 ];
		}

		return substr( implode( '', $chars ), 0, 26 );
	}
}
