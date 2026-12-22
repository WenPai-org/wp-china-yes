<?php
/**
 * 4-Verb AI Agent write guard: control mode, multisite locks, confirm tokens, snapshots, and rollback.
 *
 * @package WenPai\PluginCore\Abilities
 * @since   0.2.0
 */

namespace WenPai\PluginCore\Abilities;

use WenPai\PluginCore\ControlPlane\AgentControlState;
use WenPai\PluginCore\Storage\MultisiteOptionStore;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Enforces AgentControlMode, capabilities, multisite locks, audit logging, and rollback.
 */
final class WriteGuard {

	public const MODE_READONLY     = 'readonly';
	public const MODE_CONFIRM      = 'confirm';
	public const MODE_AUTO         = 'auto';
	public const DEFAULT_TOKEN_TTL = 300;
	public const MAX_AUDIT_ENTRIES = 50;
	public const MAX_SNAPSHOTS     = 20;

	/**
	 * Normalized plugin slug.
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * Underlying MultisiteOptionStore.
	 *
	 * @var MultisiteOptionStore
	 */
	private MultisiteOptionStore $store;

	/**
	 * Guard configuration options.
	 *
	 * @var array<string, mixed>
	 */
	private array $opts;

	/**
	 * Constructor.
	 *
	 * @param string               $plugin_slug Owning plugin slug.
	 * @param MultisiteOptionStore $store       Multisite option store.
	 * @param array<string, mixed> $options     Optional control_mode, token_ttl, secret_keys, affected_scope_callback, salt.
	 */
	public function __construct( string $plugin_slug, MultisiteOptionStore $store, array $options = array() ) {
		$clean       = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $plugin_slug ) ) );
		$this->slug  = '' !== $clean ? $clean : 'wenpai';
		$this->store = $store;
		$this->opts  = $options;
	}

	/**
	 * Resolve effective AgentControlMode ('readonly', 'confirm', or 'auto').
	 *
	 * @param int|null $now Optional Unix timestamp override.
	 * @return string
	 */
	public function get_control_mode( ?int $now = null ): string {
		if ( is_wp_error( AgentControlState::assert_agent_write_allowed( $this->slug, $now ) ) ) {
			return self::MODE_READONLY;
		}
		$base = self::MODE_CONFIRM;
		if ( isset( $this->opts['control_mode_callback'] ) && is_callable( $this->opts['control_mode_callback'] ) ) {
			$base = (string) call_user_func( $this->opts['control_mode_callback'], $this->slug );
		} elseif ( isset( $this->opts['control_mode'] ) && is_string( $this->opts['control_mode'] ) ) {
			$base = $this->opts['control_mode'];
		} elseif ( defined( 'WENPAI_AGENT_CONTROL_MODE' ) && is_string( constant( 'WENPAI_AGENT_CONTROL_MODE' ) ) ) {
			$base = (string) constant( 'WENPAI_AGENT_CONTROL_MODE' );
		} elseif ( function_exists( 'get_option' ) ) {
			$opt  = get_option( 'wenpai_agent_control_mode', self::MODE_CONFIRM );
			$base = is_string( $opt ) ? $opt : self::MODE_CONFIRM;
		}
		if ( function_exists( 'apply_filters' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared control-plane contract.
			$filtered = apply_filters( 'wenpai_agent_control_mode', $base, $this->slug );
			if ( is_string( $filtered ) ) {
				$base = $filtered;
			}
		}
		$cand = strtolower( trim( $base ) );
		return in_array( $cand, array( self::MODE_READONLY, self::MODE_CONFIRM, self::MODE_AUTO ), true ) ? $cand : self::MODE_CONFIRM;
	}

	/**
	 * Compute deterministic before/after diff, blocked keys, and scope summary without writing.
	 *
	 * @param array<string, mixed> $proposed Proposed field values.
	 * @param array<string, mixed> $context  Optional scope, blog_id, secret_keys.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function plan_change( array $proposed, array $context = array() ) {
		$scope = AbilityContract::normalize_scope( isset( $context['scope'] ) ? (string) $context['scope'] : AbilityContract::SCOPE_SITE );
		$cap   = WriteGuardStore::assert_capability( $scope );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		$as_net   = AbilityContract::SCOPE_NETWORK === $scope;
		$blog_id  = $as_net ? 0 : AbilityContract::resolve_blog_id( isset( $context['blog_id'] ) ? (int) $context['blog_id'] : null );
		$extra_sk = isset( $context['secret_keys'] ) && is_array( $context['secret_keys'] ) ? $context['secret_keys'] : array();
		return WriteGuardStore::in_blog(
			$as_net ? 0 : $blog_id,
			function () use ( $proposed, $scope, $blog_id, $extra_sk ): array {
				return WriteGuardStore::build_plan( $this->slug, $this->store, $proposed, $scope, $blog_id, $this->opts, $extra_sk );
			}
		);
	}

	/**
	 * Apply proposed configuration under AgentControlMode, capability, lock, snapshot, and audit guardrails.
	 *
	 * @param array<string, mixed> $proposed Proposed field values.
	 * @param array<string, mixed> $context  Optional scope, blog_id, confirm_token, actor, now, secret_keys.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function apply_change( array $proposed, array $context = array() ) {
		$ts    = isset( $context['now'] ) && is_int( $context['now'] ) ? $context['now'] : time();
		$scope = AbilityContract::normalize_scope( isset( $context['scope'] ) ? (string) $context['scope'] : AbilityContract::SCOPE_SITE );
		$cap   = WriteGuardStore::assert_capability( $scope );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		$mode = $this->get_control_mode( $ts );
		if ( self::MODE_READONLY === $mode ) {
			return AbilityContract::error(
				'wenpai_agent_readonly',
				'当前处于只读控制模式，已阻止配置写入。',
				'请切换为 confirm/auto 模式或解除 Kill-Switch 冻结后重试。',
				array(
					'status' => 403,
					'mode'   => self::MODE_READONLY,
				)
			);
		}
		$plan = $this->plan_change( $proposed, $context );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( ! empty( $plan['blocked_keys'] ) ) {
			$locked = in_array( 'constant', $plan['blocked_keys'], true ) || in_array( 'network_locked', $plan['blocked_keys'], true );
			return AbilityContract::error(
				$locked ? 'wenpai_field_network_locked' : 'wenpai_scope_not_supported',
				$locked ? '包含常量或网络锁定字段，禁止在当前作用域修改。' : '当前存储模式不支持目标作用域写入。',
				$locked ? '请移除锁定字段，或由网络超管在 network 作用域调整策略。' : '请改用 site 作用域执行变更。',
				array(
					'status'       => 403,
					'blocked_keys' => $plan['blocked_keys'],
				)
			);
		}
		$as_net  = AbilityContract::SCOPE_NETWORK === $scope;
		$blog_id = (int) $plan['blog_id'];
		$digest  = WriteGuardStore::digest( $this->slug, $scope, $blog_id, $proposed );
		if ( self::MODE_CONFIRM === $mode ) {
			$tok = isset( $context['confirm_token'] ) && is_string( $context['confirm_token'] ) ? trim( $context['confirm_token'] ) : '';
			if ( '' === $tok ) {
				$exp = $ts + ( isset( $this->opts['token_ttl'] ) && is_int( $this->opts['token_ttl'] ) ? max( 30, $this->opts['token_ttl'] ) : self::DEFAULT_TOKEN_TTL );
				return array(
					'applied'       => false,
					'status'        => 'confirmation_required',
					'mode'          => self::MODE_CONFIRM,
					'confirm_token' => WriteGuardStore::sign_confirm( $this->slug, $digest, $exp, $this->hmac_key() ),
					'expires_at'    => $exp,
					'plan'          => $plan,
				);
			}
			if ( ! WriteGuardStore::verify_confirm( $tok, $this->slug, $digest, $ts, $this->hmac_key() ) ) {
				return AbilityContract::error( 'wenpai_invalid_confirm_token', '确认令牌无效、已过期或与变更不匹配。', '请重新调用不带 confirm_token 的 apply-change 获取新令牌。', array( 'status' => 403 ) );
			}
		}

		return WriteGuardStore::in_blog(
			$as_net ? 0 : $blog_id,
			function () use ( $proposed, $as_net, $scope, $blog_id, $mode, $plan, $context, $ts ) {
				$pre   = $this->store->read_raw( $as_net );
				$saved = $this->store->save( $proposed, $as_net );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
				$rb  = WriteGuardStore::save_snapshot( $this->slug, $pre, $scope, $blog_id, $as_net, $ts, $this->hmac_key(), self::MAX_SNAPSHOTS );
				$aud = WriteGuardStore::append_audit( $this->slug, 'apply', $scope, $blog_id, $as_net, $plan['changed_keys'], $plan['before'], $plan['after'], $context, $ts, self::MAX_AUDIT_ENTRIES );
				return array(
					'applied'        => true,
					'status'         => 'applied',
					'mode'           => $mode,
					'scope'          => $scope,
					'blog_id'        => $blog_id,
					'changed_keys'   => $plan['changed_keys'],
					'before'         => $plan['before'],
					'after'          => $plan['after'],
					'affected_scope' => $plan['affected_scope'],
					'rollback_token' => $rb,
					'audit_id'       => $aud,
				);
			}
		);
	}

	/**
	 * Restore exact pre-change snapshot identified by a rollback token.
	 *
	 * @param string               $rollback_token Issued rollback token.
	 * @param array<string, mixed> $context        Optional actor, now.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function rollback( string $rollback_token, array $context = array() ) {
		$ts = isset( $context['now'] ) && is_int( $context['now'] ) ? $context['now'] : time();
		if ( self::MODE_READONLY === $this->get_control_mode( $ts ) ) {
			return AbilityContract::error( 'wenpai_agent_readonly', '当前处于只读控制模式，已阻止回滚写入。', '请解除只读模式或 Kill-Switch 冻结后重试。', array( 'status' => 403 ) );
		}
		$p = explode( '.', trim( $rollback_token ) );
		if ( 4 !== count( $p ) || 'r' !== $p[0] || ! in_array( $p[1], array( 's', 'n' ), true ) ) {
			return AbilityContract::error( 'wenpai_invalid_rollback_token', '回滚令牌格式无效。', '请传入 apply-change 返回的完整 rollback_token。', array( 'status' => 400 ) );
		}
		$as_net = 'n' === $p[1];
		$scope  = $as_net ? AbilityContract::SCOPE_NETWORK : AbilityContract::SCOPE_SITE;
		$cap    = WriteGuardStore::assert_capability( $scope );
		if ( is_wp_error( $cap ) ) {
			return $cap;
		}
		if ( ! hash_equals( hash_hmac( 'sha256', 'r.' . $p[1] . '.' . $p[2] . '.' . $this->slug, $this->hmac_key() ), $p[3] ) ) {
			return AbilityContract::error( 'wenpai_invalid_rollback_token', '回滚令牌签名校验失败。', '请确认令牌未被篡改且属于当前插件。', array( 'status' => 403 ) );
		}
		$opt   = 'wenpai_core_wg_snaps_' . str_replace( '-', '_', $this->slug );
		$snaps = WriteGuardStore::meta( 'r', $opt, $as_net );
		if ( ! isset( $snaps[ $rollback_token ] ) || ! is_array( $snaps[ $rollback_token ] ) ) {
			return AbilityContract::error( 'wenpai_rollback_not_found', '未找到对应快照或该快照已回滚。', '请确认 rollback_token 尚未消费且未被队列淘汰。', array( 'status' => 404 ) );
		}
		$snap    = $snaps[ $rollback_token ];
		$blog_id = isset( $snap['blog_id'] ) ? (int) $snap['blog_id'] : 0;
		$raw     = isset( $snap['raw'] ) && is_array( $snap['raw'] ) ? $snap['raw'] : array();
		return WriteGuardStore::in_blog(
			$as_net ? 0 : $blog_id,
			function () use ( $snaps, $rollback_token, $opt, $raw, $scope, $blog_id, $as_net, $context, $ts ) {
				$res = $this->store->replace_raw( $raw, $as_net );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				unset( $snaps[ $rollback_token ] );
				WriteGuardStore::meta( 'w', $opt, $as_net, $snaps );
				$keys = array_keys( $raw );
				$aud  = WriteGuardStore::append_audit( $this->slug, 'rollback', $scope, $blog_id, $as_net, $keys, array(), array(), $context, $ts, self::MAX_AUDIT_ENTRIES );
				return array(
					'rolled_back'   => true,
					'scope'         => $scope,
					'blog_id'       => $blog_id,
					'restored_keys' => $keys,
					'audit_id'      => $aud,
				);
			}
		);
	}

	/**
	 * Read bounded scrubbed audit log entries (max 50).
	 *
	 * @param bool $as_network True for network-scoped audit log.
	 * @return array<int, array<string, mixed>>
	 */
	public function get_audit_log( bool $as_network = false ): array {
		return array_values( WriteGuardStore::meta( 'r', 'wenpai_core_wg_audit_' . str_replace( '-', '_', $this->slug ), $as_network ) );
	}

	/**
	 * Derive HMAC secret key.
	 *
	 * @return string
	 */
	private function hmac_key(): string {
		if ( isset( $this->opts['salt'] ) && is_string( $this->opts['salt'] ) && '' !== $this->opts['salt'] ) {
			return $this->opts['salt'];
		}
		return function_exists( 'wp_salt' ) && '' !== (string) wp_salt( 'auth' ) ? (string) wp_salt( 'auth' ) : 'wenpai-core-writeguard-fallback';
	}
}
