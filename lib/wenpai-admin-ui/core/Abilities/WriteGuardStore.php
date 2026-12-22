<?php
/**
 * Snapshot ring buffer, scrubbed audit log, diff planner, and HMAC token store for WriteGuard.
 *
 * @package WenPai\PluginCore\Abilities
 * @since   0.2.0
 */

namespace WenPai\PluginCore\Abilities;

use WenPai\PluginCore\Security\LogScrubber;
use WenPai\PluginCore\Storage\MultisiteOptionStore;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Internal persistence, diff planning, and cryptographic token helper for WriteGuard.
 */
final class WriteGuardStore {

	/**
	 * Assert WordPress capability for the target scope.
	 *
	 * @param string $scope Target scope ('site' or 'network').
	 * @return true|\WP_Error
	 */
	public static function assert_capability( string $scope ) {
		$cap = AbilityContract::SCOPE_NETWORK === $scope ? 'manage_network_options' : 'manage_options';
		if ( function_exists( 'current_user_can' ) && current_user_can( $cap ) ) {
			return true;
		}
		return AbilityContract::error(
			'wenpai_ability_forbidden',
			'当前用户缺少执行该作用域变更所需权限。',
			'请使用具备 ' . $cap . ' 权限的管理员重试。',
			array(
				'status'              => 403,
				'required_capability' => $cap,
			)
		);
	}

	/**
	 * Compute deterministic plan diff and blocked keys without writing.
	 *
	 * @param string               $slug     Plugin slug.
	 * @param MultisiteOptionStore $store    Option store.
	 * @param array<string, mixed> $proposed Proposed field values.
	 * @param string               $scope    Normalized scope.
	 * @param int                  $blog_id  Resolved blog ID.
	 * @param array<string, mixed> $opts     Guard options.
	 * @param array<int, string>   $extra_sk Extra secret keys.
	 * @return array<string, mixed>
	 */
	public static function build_plan(
		string $slug,
		MultisiteOptionStore $store,
		array $proposed,
		string $scope,
		int $blog_id,
		array $opts,
		array $extra_sk
	): array {
		$as_net = AbilityContract::SCOPE_NETWORK === $scope;
		$base_s = isset( $opts['secret_keys'] ) && is_array( $opts['secret_keys'] ) ? $opts['secret_keys'] : array();
		$s_map  = array();
		foreach ( array_merge( $base_s, $extra_sk ) as $sk ) {
			if ( is_string( $sk ) && '' !== trim( $sk ) ) {
				$s_map[ trim( $sk ) ] = true;
			}
		}
		$insp = $store->inspect_fields();
		$mode = $store->get_mode();
		$keys = array_keys( $proposed );
		sort( $keys );
		$before  = array();
		$after   = array();
		$changed = array();
		$blocked = array();
		foreach ( $keys as $k ) {
			$ks   = (string) $k;
			$live = isset( $insp[ $ks ] ) ? $insp[ $ks ] : null;
			$prov = null !== $live && isset( $live['source'] ) ? AbilityContract::map_provenance( (string) $live['source'] ) : AbilityContract::PROVENANCE_DEFAULT;
			if ( ! AbilityContract::is_editable_in_scope( $prov, $scope, $mode ) ) {
				$blocked[ $ks ] = ( $as_net && MultisiteOptionStore::MODE_SITE_ONLY === $mode )
					? 'site_only'
					: ( AbilityContract::PROVENANCE_CONSTANT === $prov ? 'constant' : 'network_locked' );
				continue;
			}
			$old = null !== $live ? $live['value'] : null;
			$new = $proposed[ $k ];
			if ( $old !== $new ) {
				$is_sec        = isset( $s_map[ $ks ] ) || 1 === preg_match( AbilityContract::SECRET_KEY_PATTERN, $ks );
				$changed[]     = $ks;
				$before[ $ks ] = $is_sec ? ( empty( $old ) ? '' : LogScrubber::MASK ) : $old;
				$after[ $ks ]  = $is_sec ? ( empty( $new ) ? '' : LogScrubber::MASK ) : $new;
			}
		}
		if ( ! $as_net ) {
			$affected = array(
				'scope'   => 'site',
				'blog_id' => $blog_id,
				'summary' => sprintf( '仅影响当前子站（blog_id=%d）。', $blog_id ),
			);
		} else {
			$affected = array(
				'scope'   => 'network',
				'mode'    => $mode,
				'summary' => '将影响全网默认策略（未覆盖子站自动继承，已锁字段全网生效）。',
			);
			if ( isset( $opts['affected_scope_callback'] ) && is_callable( $opts['affected_scope_callback'] ) ) {
				$extra = call_user_func( $opts['affected_scope_callback'], $slug );
				if ( is_array( $extra ) ) {
					$affected = array_merge( $affected, $extra );
				}
			}
		}
		return array(
			'plugin'         => $slug,
			'scope'          => $scope,
			'blog_id'        => $blog_id,
			'before'         => $before,
			'after'          => $after,
			'changed_keys'   => $changed,
			'blocked_keys'   => $blocked,
			'affected_scope' => $affected,
		);
	}

	/**
	 * Execute callback within optional blog_id context.
	 *
	 * @param int      $blog_id  Target blog ID (0 for current/network).
	 * @param callable $callback Callback to invoke.
	 * @return mixed
	 */
	public static function in_blog( int $blog_id, callable $callback ) {
		$sw = $blog_id > 0 && function_exists( 'get_current_blog_id' ) && (int) get_current_blog_id() !== $blog_id && function_exists( 'switch_to_blog' ) && function_exists( 'restore_current_blog' );
		if ( $sw ) {
			switch_to_blog( $blog_id );
		}
		try {
			return $callback();
		} finally {
			if ( $sw ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Compute canonical SHA-256 digest of a proposed change payload.
	 *
	 * @param string               $slug     Plugin slug.
	 * @param string               $scope    Target scope.
	 * @param int                  $blog_id  Target blog ID.
	 * @param array<string, mixed> $proposed Proposed fields.
	 * @return string
	 */
	public static function digest( string $slug, string $scope, int $blog_id, array $proposed ): string {
		ksort( $proposed );
		$json = function_exists( 'wp_json_encode' )
			? (string) wp_json_encode( $proposed )
			: (string) json_encode( $proposed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
		return hash( 'sha256', $slug . '|' . $scope . '|' . $blog_id . '|' . $json );
	}

	/**
	 * Sign a short-lived confirm token bound to plugin, scope, blog, payload digest, and expiry.
	 *
	 * @param string $slug   Plugin slug.
	 * @param string $digest Canonical payload digest.
	 * @param int    $exp    Expiration Unix timestamp.
	 * @param string $key    HMAC secret key.
	 * @return string
	 */
	public static function sign_confirm( string $slug, string $digest, int $exp, string $key ): string {
		$body = 'c.' . $exp . '.' . substr( $digest, 0, 24 );
		return $body . '.' . hash_hmac( 'sha256', $body . '.' . $digest . '.' . $slug, $key );
	}

	/**
	 * Verify a confirm token signature, expiry, and exact payload binding.
	 *
	 * @param string $token  Candidate confirm token.
	 * @param string $slug   Plugin slug.
	 * @param string $digest Canonical payload digest.
	 * @param int    $now    Current Unix timestamp.
	 * @param string $key    HMAC secret key.
	 * @return bool
	 */
	public static function verify_confirm( string $token, string $slug, string $digest, int $now, string $key ): bool {
		$parts = explode( '.', $token );
		if ( 4 !== count( $parts ) || 'c' !== $parts[0] || ! ctype_digit( $parts[1] ) ) {
			return false;
		}
		$exp = (int) $parts[1];
		return $exp >= $now && hash_equals( self::sign_confirm( $slug, $digest, $exp, $key ), $token );
	}

	/**
	 * Persist a bounded pre-change snapshot and return its signed rollback token.
	 *
	 * @param string               $slug          Plugin slug.
	 * @param array<string, mixed> $raw           Raw pre-change option array.
	 * @param string               $scope         Target scope.
	 * @param int                  $blog_id       Target blog ID.
	 * @param bool                 $as_network    True for network option storage.
	 * @param int                  $ts            Unix timestamp.
	 * @param string               $key           HMAC secret key.
	 * @param int                  $max_snapshots Max snapshots retained.
	 * @return string
	 */
	public static function save_snapshot( string $slug, array $raw, string $scope, int $blog_id, bool $as_network, int $ts, string $key, int $max_snapshots ): string {
		$id              = bin2hex( random_bytes( 8 ) );
		$sc              = $as_network ? 'n' : 's';
		$token           = 'r.' . $sc . '.' . $id . '.' . hash_hmac( 'sha256', 'r.' . $sc . '.' . $id . '.' . $slug, $key );
		$opt             = 'wenpai_core_wg_snaps_' . str_replace( '-', '_', $slug );
		$snaps           = self::meta( 'r', $opt, $as_network );
		$snaps[ $token ] = array(
			'scope'      => $scope,
			'blog_id'    => $blog_id,
			'created_at' => $ts,
			'raw'        => $raw,
		);
		if ( count( $snaps ) > $max_snapshots ) {
			$snaps = array_slice( $snaps, -$max_snapshots, null, true );
		}
		self::meta( 'w', $opt, $as_network, $snaps );
		return $token;
	}

	/**
	 * Append a bounded scrubbed audit entry (autoload=false).
	 *
	 * @param string               $slug        Plugin slug.
	 * @param string               $action      Action name ('apply' or 'rollback').
	 * @param string               $scope       Target scope.
	 * @param int                  $blog_id     Target blog ID.
	 * @param bool                 $as_network  True for network audit option.
	 * @param array<int, string>   $keys        Changed or restored keys.
	 * @param array<string, mixed> $before      Before values.
	 * @param array<string, mixed> $after       After values.
	 * @param array<string, mixed> $context     Execution context.
	 * @param int                  $ts          Unix timestamp.
	 * @param int                  $max_entries Max audit entries retained.
	 * @return string
	 */
	public static function append_audit( string $slug, string $action, string $scope, int $blog_id, bool $as_network, array $keys, array $before, array $after, array $context, int $ts, int $max_entries ): string {
		$scrubber = new LogScrubber();
		$id       = 'aud_' . bin2hex( random_bytes( 6 ) );
		$actor    = isset( $context['actor'] ) && is_string( $context['actor'] ) ? $scrubber->scrub( $context['actor'], array(), 80 ) : 'agent';
		$opt      = 'wenpai_core_wg_audit_' . str_replace( '-', '_', $slug );
		$rows     = array_values( self::meta( 'r', $opt, $as_network ) );
		$rows[]   = array(
			'id'           => $id,
			'action'       => $action,
			'scope'        => $scope,
			'blog_id'      => $blog_id,
			'actor'        => $actor,
			'changed_keys' => array_values( $keys ),
			'before'       => self::scrub_deep( $before, $scrubber ),
			'after'        => self::scrub_deep( $after, $scrubber ),
			'timestamp'    => $ts,
		);
		if ( count( $rows ) > $max_entries ) {
			$rows = array_slice( $rows, -$max_entries );
		}
		self::meta( 'w', $opt, $as_network, $rows );
		return $id;
	}

	/**
	 * Read or write non-autoloaded metadata option (site or network scoped).
	 *
	 * @param string       $op         Operation ('r' or 'w').
	 * @param string       $opt        Option name.
	 * @param bool         $as_network True for network site_option.
	 * @param array<mixed> $data       Data for write operation.
	 * @return array<mixed>
	 */
	public static function meta( string $op, string $opt, bool $as_network, array $data = array() ): array {
		if ( 'r' === $op ) {
			$raw = $as_network
				? ( function_exists( 'get_site_option' ) ? get_site_option( $opt, array() ) : array() )
				: ( function_exists( 'get_option' ) ? get_option( $opt, array() ) : array() );
			return is_array( $raw ) ? $raw : array();
		}
		if ( $as_network && function_exists( 'update_site_option' ) ) {
			update_site_option( $opt, $data );
		} elseif ( ! $as_network && function_exists( 'update_option' ) ) {
			update_option( $opt, $data, false );
		}
		return $data;
	}

	/**
	 * Recursively scrub strings with LogScrubber.
	 *
	 * @param array<mixed> $arr      Input array.
	 * @param LogScrubber  $scrubber Scrubber instance.
	 * @return array<mixed>
	 */
	public static function scrub_deep( array $arr, LogScrubber $scrubber ): array {
		$out = array();
		foreach ( $arr as $k => $v ) {
			$out[ (string) $k ] = is_string( $v ) ? $scrubber->scrub( $v ) : ( is_array( $v ) ? self::scrub_deep( $v, $scrubber ) : $v );
		}
		return $out;
	}
}
