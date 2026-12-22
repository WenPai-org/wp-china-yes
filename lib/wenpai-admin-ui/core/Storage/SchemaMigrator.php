<?php
/**
 * Lightweight idempotent schema migration runner (site and network scopes).
 *
 * @package WenPai\PluginCore\Storage
 * @since   0.2.0
 */

namespace WenPai\PluginCore\Storage;

use WenPai\PluginCore\Jobs\BatchLock;
use WenPai\PluginCore\Security\LogScrubber;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Idempotent versioned schema migrator with mutex lock and error containment.
 */
final class SchemaMigrator {

	public const SCOPE_SITE    = 'site';
	public const SCOPE_NETWORK = 'network';

	/**
	 * Normalized scope and option keys.
	 *
	 * @var array{scope: string, ver: string, status: string}
	 */
	private array $cfg;

	/**
	 * Scoped migration mutex lock.
	 *
	 * @var BatchLock
	 */
	private BatchLock $lock;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_slug    Owning plugin slug.
	 * @param string $version_option Optional custom schema version option key.
	 * @param string $scope          SCOPE_SITE or SCOPE_NETWORK.
	 */
	public function __construct( string $plugin_slug, string $version_option = '', string $scope = self::SCOPE_SITE ) {
		$slug       = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $plugin_slug ) ) );
		$slug       = '' !== $slug ? $slug : 'wenpai';
		$norm_scope = self::SCOPE_NETWORK === $scope ? self::SCOPE_NETWORK : self::SCOPE_SITE;
		$opt        = '' !== trim( $version_option ) ? trim( $version_option ) : 'wenpai_core_schema_' . str_replace( '-', '_', $slug );
		$this->cfg  = array(
			'scope'  => $norm_scope,
			'ver'    => $opt,
			'status' => $opt . '_status',
		);
		$this->lock = new BatchLock( 'mig_' . $slug . '_' . $norm_scope, self::SCOPE_NETWORK === $norm_scope );
	}

	/**
	 * Return stored schema version ('0.0.0' when unset).
	 *
	 * @return string
	 */
	public function current_version(): string {
		$val = $this->opt_io( 'r', $this->cfg['ver'], '0.0.0' );
		return is_string( $val ) && '' !== trim( $val ) ? trim( $val ) : '0.0.0';
	}

	/**
	 * Return structured status from the latest migration run.
	 *
	 * @return array<string, mixed>
	 */
	public function last_status(): array {
		$raw = $this->opt_io( 'r', $this->cfg['status'], array() );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Run ordered version => callable steps when current < target.
	 *
	 * @param array<string, callable> $steps    Map of target version => callback.
	 * @param int                     $lock_ttl Lock TTL in seconds.
	 * @param int|null                $now      Optional Unix timestamp override.
	 * @return array<string, mixed>
	 */
	public function migrate( array $steps, int $lock_ttl = 60, ?int $now = null ): array {
		$ts      = null !== $now ? $now : time();
		$ordered = array();
		foreach ( $steps as $ver => $cb ) {
			$target = trim( (string) $ver );
			if ( '' !== $target && is_callable( $cb ) ) {
				$ordered[ $target ] = $cb;
			}
		}
		uksort( $ordered, 'version_compare' );

		$from    = $this->current_version();
		$pending = array_filter(
			array_keys( $ordered ),
			static function ( string $t ) use ( $from ): bool {
				return version_compare( $from, $t, '<' );
			}
		);
		if ( array() === $pending ) {
			return $this->report( 'up_to_date', $from, $from, array(), null, $ts );
		}
		if ( ! $this->lock->acquire( $lock_ttl, $ts ) ) {
			return $this->report( 'locked', $from, $from, array(), null, $ts );
		}

		$executed = array();
		$current  = $this->current_version();
		$from     = $current;
		try {
			foreach ( $ordered as $target => $cb ) {
				if ( ! version_compare( $current, $target, '<' ) ) {
					continue;
				}
				try {
					call_user_func( $cb, $current, $target, $this->cfg['scope'] );
				} catch ( \Throwable $e ) {
					$rep                   = $this->report( 'error', $from, $current, $executed, ( new LogScrubber() )->redact_exception( $e ), $ts );
					$rep['failed_version'] = $target;
					$this->opt_io( 'w', $this->cfg['status'], $rep );
					return $rep;
				}
				$this->opt_io( 'w', $this->cfg['ver'], $target );
				$current    = $target;
				$executed[] = $target;
			}
		} finally {
			$this->lock->release();
		}

		$rep = $this->report( array() === $executed ? 'up_to_date' : 'migrated', $from, $current, $executed, null, $ts );
		$this->opt_io( 'w', $this->cfg['status'], $rep );
		return $rep;
	}

	/**
	 * Build normalized migration result array.
	 *
	 * @param string                    $status   Status token.
	 * @param string                    $from     Start version.
	 * @param string                    $to       End version.
	 * @param array<int, string>        $executed Executed versions.
	 * @param array<string, mixed>|null $error    Scrubbed exception payload.
	 * @param int                       $ts       Unix timestamp.
	 * @return array<string, mixed>
	 */
	private function report( string $status, string $from, string $to, array $executed, ?array $error, int $ts ): array {
		return array(
			'status'   => $status,
			'scope'    => $this->cfg['scope'],
			'from'     => $from,
			'to'       => $to,
			'executed' => $executed,
			'error'    => $error,
			'ran_at'   => $ts,
		);
	}

	/**
	 * Read or write scoped option with autoload=false.
	 *
	 * @param string $op       Operation ('r' or 'w').
	 * @param string $name     Option key.
	 * @param mixed  $fallback Fallback value on read, or value to persist on write.
	 * @return mixed
	 */
	private function opt_io( string $op, string $name, $fallback ) {
		$net = self::SCOPE_NETWORK === $this->cfg['scope'];
		if ( 'r' === $op ) {
			return $net ? ( function_exists( 'get_site_option' ) ? get_site_option( $name, $fallback ) : $fallback ) : ( function_exists( 'get_option' ) ? get_option( $name, $fallback ) : $fallback );
		}
		return $net ? ( function_exists( 'update_site_option' ) && ( get_site_option( $name, null ) === $fallback || (bool) update_site_option( $name, $fallback ) ) ) : ( function_exists( 'update_option' ) && ( get_option( $name, null ) === $fallback || (bool) update_option( $name, $fallback, false ) ) );
	}
}
