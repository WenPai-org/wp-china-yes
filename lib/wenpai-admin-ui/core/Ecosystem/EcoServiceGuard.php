<?php
/**
 * Four-tier built-in ecosystem service governance and offline hard-gate (ARCH-STD-2026-12 / §2.4).
 *
 * @package WenPai\PluginCore\Ecosystem
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Ecosystem;

use WenPai\PluginCore\Http\UrlValidator;
use WenPai\PluginCore\Registry\EcosystemCatalog;
use WenPai\PluginCore\Storage\MultisiteOptionStore;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Runtime service governance guard for a plugin's declared service subset.
 */
final class EcoServiceGuard {

	public const TIER_0_REQUIRED   = 'required';
	public const TIER_1_LINKED     = 'linked';
	public const TIER_2_CLOUD_MOAT = 'cloud_moat';
	public const TIER_2_CLOUD_BYO  = 'cloud_byo';
	public const TIER_3_EXPERIENCE = 'experience';

	public const PRESET_OFFLINE    = 'offline';
	public const PRESET_OPENSOURCE = 'opensource_default';
	public const PRESET_FULL       = 'full_ecosystem';

	/**
	 * Instance scalar config: slug, option_key, env_prefix.
	 *
	 * @var array{slug: string, option_key: string, env_prefix: string}
	 */
	private array $cfg;

	/**
	 * Canonical declared service IDs for this plugin.
	 *
	 * @var array<int, string>
	 */
	private array $declared_ids = array();

	/**
	 * Optional MultisiteOptionStore instance.
	 *
	 * @var MultisiteOptionStore|null
	 */
	private ?MultisiteOptionStore $option_store;

	/**
	 * Enterprise license verifier callback fn(): bool for unlocking cloud_moat mirrors.
	 *
	 * @var callable|null
	 */
	private $enterprise_license_cb;

	/**
	 * Tier 1 pre-disable guard callbacks: service_id => fn(): bool|\WP_Error.
	 *
	 * @var array<string, callable>
	 */
	private array $pre_disable_guards = array();

	/**
	 * Constructor.
	 *
	 * @param string               $plugin_slug       Plugin slug.
	 * @param array<int, string>   $declared_services Subset of canonical service IDs used by this plugin.
	 * @param array<string, mixed> $options           Optional option_store, option_key, env_prefix, enterprise_license_cb, pre_disable_guards.
	 */
	public function __construct( string $plugin_slug, array $declared_services, array $options = array() ) {
		$catalog = EcosystemCatalog::all();
		foreach ( $declared_services as $id ) {
			if ( is_string( $id ) && isset( $catalog[ $id ] ) && ! in_array( $id, $this->declared_ids, true ) ) {
				$this->declared_ids[] = $id;
			}
		}

		$opt_key                     = isset( $options['option_key'] ) && is_string( $options['option_key'] ) && '' !== trim( $options['option_key'] ) ? trim( $options['option_key'] ) : 'wenpai_eco_services';
		$env_pref                    = isset( $options['env_prefix'] ) && is_string( $options['env_prefix'] ) ? strtoupper( trim( $options['env_prefix'], '_ ' ) ) : '';
		$this->cfg                   = array(
			'slug'       => trim( $plugin_slug ),
			'option_key' => $opt_key,
			'env_prefix' => $env_pref,
		);
		$this->option_store          = isset( $options['option_store'] ) && $options['option_store'] instanceof MultisiteOptionStore ? $options['option_store'] : null;
		$this->enterprise_license_cb = isset( $options['enterprise_license_cb'] ) && is_callable( $options['enterprise_license_cb'] ) ? $options['enterprise_license_cb'] : null;

		if ( isset( $options['pre_disable_guards'] ) && is_array( $options['pre_disable_guards'] ) ) {
			foreach ( $options['pre_disable_guards'] as $sid => $cb ) {
				if ( is_string( $sid ) && is_callable( $cb ) ) {
					$this->pre_disable_guards[ $sid ] = $cb;
				}
			}
		}
	}

	/**
	 * Query whether a declared service is currently enabled.
	 *
	 * @param string $service_id Canonical service ID.
	 * @return bool
	 */
	public function is_service_enabled( string $service_id ): bool {
		return $this->resolve_service_state( $service_id )['enabled'];
	}

	/**
	 * Short alias for is_service_enabled().
	 *
	 * @param string $service_id Canonical service ID.
	 * @return bool
	 */
	public function is_enabled( string $service_id ): bool {
		return $this->is_service_enabled( $service_id );
	}

	/**
	 * Assert a service is enabled before making an outbound call or running Cron.
	 *
	 * @param string $service_id Canonical service ID.
	 * @return true|\WP_Error
	 */
	public function assert_service_enabled( string $service_id ) {
		if ( $this->is_service_enabled( $service_id ) ) {
			return true;
		}
		$err_data               = array();
		$err_data['status']     = 403;
		$err_data['service_id'] = $service_id;
		return new \WP_Error( 'wenpai_service_disabled', sprintf( '生态服务 %s 当前已停用，后端已短路拦截外呼。', $service_id ), $err_data );
	}

	/**
	 * Toggle a single service (lossless pause: preserves stored keys, endpoints, and snapshots).
	 *
	 * @param string $service_id Canonical service ID.
	 * @param bool   $enabled    Target enabled state.
	 * @return array{service_id: string, enabled: bool, cascaded_disabled: array<int, string>}|\WP_Error
	 */
	public function set_service_enabled( string $service_id, bool $enabled ) {
		$def = $this->get_declared_definition( $service_id );
		if ( null === $def ) {
			return new \WP_Error( 'wenpai_unknown_service', '未声明或未知的生态服务 ID。', array( 'status' => 400 ) );
		}
		if ( 0 === (int) $def['tier'] ) {
			if ( ! $enabled ) {
				return new \WP_Error( 'wenpai_tier0_locked', 'Tier 0 安全更新与授权主干服务不可禁用。', array( 'status' => 403 ) );
			}
			return array(
				'service_id'        => $service_id,
				'enabled'           => true,
				'cascaded_disabled' => array(),
			);
		}

		$lock = $this->detect_external_lock( $service_id );
		if ( $lock['locked'] ) {
			return new \WP_Error( 'wenpai_service_locked', $lock['reason'], array( 'status' => 403 ) );
		}

		if ( ! $enabled && isset( $this->pre_disable_guards[ $service_id ] ) ) {
			$guard_res = call_user_func( $this->pre_disable_guards[ $service_id ], $service_id );
			if ( is_wp_error( $guard_res ) ) {
				return $guard_res;
			}
			if ( false === $guard_res ) {
				return new \WP_Error( 'wenpai_pre_disable_blocked', '前置防自锁校验未通过，请先确保本地管理员通道可用。', array( 'status' => 409 ) );
			}
		}

		$payload               = $this->read_payload();
		$states                = isset( $payload['states'] ) && is_array( $payload['states'] ) ? $payload['states'] : array();
		$states[ $service_id ] = $enabled;
		$cascaded              = array();

		if ( 'wenpai_wallet' === $service_id && ! $enabled ) {
			foreach ( $this->declared_ids as $cid ) {
				$cdef = EcosystemCatalog::get( $cid );
				if ( null !== $cdef && ! empty( $cdef['requires_wallet'] ) && ! $this->detect_external_lock( $cid )['locked'] && $this->is_service_enabled( $cid ) ) {
					$states[ $cid ] = false;
					$cascaded[]     = $cid;
				}
			}
		}

		$payload['states'] = $states;
		$saved             = $this->write_payload( $payload );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return array(
			'service_id'        => $service_id,
			'enabled'           => $this->is_service_enabled( $service_id ),
			'cascaded_disabled' => $cascaded,
		);
	}

	/**
	 * Atomically apply one of the three lossless presets ('offline', 'opensource_default', 'full_ecosystem').
	 *
	 * @param string $preset Preset name.
	 * @return array{preset: string, states: array<string, bool>, skipped_locked: array<int, string>}|\WP_Error
	 */
	public function apply_preset( string $preset ) {
		if ( ! in_array( $preset, array( self::PRESET_OFFLINE, self::PRESET_OPENSOURCE, self::PRESET_FULL ), true ) ) {
			return new \WP_Error( 'wenpai_invalid_preset', '不支持的生态服务预设模式。', array( 'status' => 400 ) );
		}

		$payload = $this->read_payload();
		$states  = isset( $payload['states'] ) && is_array( $payload['states'] ) ? $payload['states'] : array();
		$skipped = array();

		foreach ( $this->declared_ids as $sid ) {
			$def = EcosystemCatalog::get( $sid );
			if ( null === $def ) {
				continue;
			}
			if ( 0 === (int) $def['tier'] ) {
				$states[ $sid ] = true;
				continue;
			}
			if ( $this->detect_external_lock( $sid )['locked'] ) {
				$skipped[] = $sid;
				continue;
			}

			if ( self::PRESET_OFFLINE === $preset ) {
				$target = false;
			} elseif ( self::PRESET_OPENSOURCE === $preset ) {
				$target = ( 'wenpai_wallet' !== $sid ) && empty( $def['requires_wallet'] ) && ! empty( $def['default_enabled'] );
			} else {
				$target = in_array( $sid, array( 'telemetry_bugsink', 'chatwoot_support' ), true ) ? ! empty( $states[ $sid ] ) : true;
			}

			if ( ! $target && isset( $this->pre_disable_guards[ $sid ] ) ) {
				$guard_res = call_user_func( $this->pre_disable_guards[ $sid ], $sid );
				if ( is_wp_error( $guard_res ) || false === $guard_res ) {
					$states[ $sid ] = true;
					$skipped[]      = $sid;
					continue;
				}
			}
			$states[ $sid ] = $target;
		}

		$payload['states'] = $states;
		$payload['preset'] = $preset;
		$saved             = $this->write_payload( $payload );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$effective = array();
		foreach ( $this->declared_ids as $sid ) {
			$effective[ $sid ] = $this->is_service_enabled( $sid );
		}

		return array(
			'preset'         => $preset,
			'states'         => $effective,
			'skipped_locked' => array_values( array_unique( $skipped ) ),
		);
	}

	/**
	 * Validate custom endpoint eligibility (blocks cloud_moat reverse-proxy bypass on non-enterprise editions).
	 *
	 * @param string $service_id   Canonical service ID.
	 * @param string $endpoint_url Candidate custom HTTPS endpoint URL.
	 * @return true|\WP_Error
	 */
	public function validate_custom_endpoint( string $service_id, string $endpoint_url ) {
		$def = $this->get_declared_definition( $service_id );
		if ( null === $def ) {
			return new \WP_Error( 'wenpai_unknown_service', '未声明或未知的生态服务 ID。', array( 'status' => 400 ) );
		}
		$syntax = UrlValidator::validate_url_syntax( $endpoint_url, false );
		if ( is_wp_error( $syntax ) ) {
			return $syntax;
		}

		$mode = (string) $def['mode'];
		if ( self::TIER_2_CLOUD_BYO === $mode ) {
			return true;
		}

		$is_ent = null !== $this->enterprise_license_cb && (bool) call_user_func( $this->enterprise_license_cb, $service_id, $endpoint_url );
		if ( 'wenpai_license' === $service_id || ! $is_ent || ! in_array( $mode, array( self::TIER_2_CLOUD_MOAT, self::TIER_0_REQUIRED ), true ) ) {
			return new \WP_Error( 'wenpai_custom_endpoint_forbidden', '该服务仅企业私有化授权版可配置签名私有镜像端点。', array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Build zero-HTTP view model for EcosystemServicesPanel rendering.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_manifest_view(): array {
		$is_ent = null !== $this->enterprise_license_cb && (bool) call_user_func( $this->enterprise_license_cb );
		$rows   = array();

		foreach ( $this->declared_ids as $sid ) {
			$def = EcosystemCatalog::get( $sid );
			if ( null !== $def ) {
				$rows[] = AllowlistExporter::format_manifest_row( $def, $this->resolve_service_state( $sid ), $is_ent );
			}
		}
		return $rows;
	}

	/**
	 * Dynamically remove domains belonging exclusively to disabled declared services from a CSP domain list.
	 *
	 * @param array<int, string> $domains Candidate CSP source tokens.
	 * @return array<int, string>
	 */
	public function filter_csp_domains( array $domains ): array {
		return AllowlistExporter::filter_csp( $domains, $this->get_manifest_view() );
	}

	/**
	 * Export `host:443` outbound firewall allowlist for currently enabled services.
	 *
	 * @param string $format 'json' or 'txt'.
	 * @return array<string, mixed>|string
	 */
	public function export_allowlist( string $format = 'json' ) {
		return AllowlistExporter::export( $this->cfg['slug'], $this->get_manifest_view(), self::is_offline_mode( $this->cfg['env_prefix'] ), $format );
	}

	/**
	 * Check whether global offline mode constant or environment variable is active.
	 *
	 * @param string $env_prefix Optional single-product prefix (e.g. 'WORDYEAH').
	 * @return bool
	 */
	public static function is_offline_mode( string $env_prefix = '' ): bool {
		return AllowlistExporter::is_offline_flag_set( $env_prefix );
	}

	/**
	 * Resolve effective enabled/locked/reason tuple for a service ID.
	 *
	 * @param string $service_id           Service ID.
	 * @param bool   $check_wallet_cascade Internal recursion guard.
	 * @return array{enabled: bool, locked: bool, lock_reason: string}
	 */
	private function resolve_service_state( string $service_id, bool $check_wallet_cascade = true ): array {
		$def = $this->get_declared_definition( $service_id );
		if ( null === $def ) {
			return self::state_tuple( false, true, '当前插件未声明此生态服务' );
		}
		if ( 0 === (int) $def['tier'] ) {
			return self::state_tuple( true, true, 'Tier 0 安全底线不可禁用' );
		}

		$lock = $this->detect_external_lock( $service_id );
		if ( $lock['locked'] ) {
			return self::state_tuple( $lock['forced_value'], true, $lock['reason'] );
		}

		if ( $check_wallet_cascade && ! empty( $def['requires_wallet'] ) && in_array( 'wenpai_wallet', $this->declared_ids, true ) ) {
			if ( ! $this->resolve_service_state( 'wenpai_wallet', false )['enabled'] ) {
				return self::state_tuple( false, false, '随共享积分钱包停用自动回退本地免费层' );
			}
		}

		$payload = $this->read_payload();
		$states  = isset( $payload['states'] ) && is_array( $payload['states'] ) ? $payload['states'] : array();
		$enabled = array_key_exists( $service_id, $states ) ? (bool) $states[ $service_id ] : ! empty( $def['default_enabled'] );
		return self::state_tuple( $enabled, false, '' );
	}

	/**
	 * Build state tuple array.
	 *
	 * @param bool   $enabled Enabled flag.
	 * @param bool   $locked  Locked flag.
	 * @param string $reason  Lock reason.
	 * @return array{enabled: bool, locked: bool, lock_reason: string}
	 */
	private static function state_tuple( bool $enabled, bool $locked, string $reason ): array {
		return array(
			'enabled'     => $enabled,
			'locked'      => $locked,
			'lock_reason' => $reason,
		);
	}

	/**
	 * Detect constant, environment variable, or Multisite network lock on a non-Tier-0 service.
	 *
	 * @param string $service_id Service ID.
	 * @return array{locked: bool, forced_value: bool, reason: string}
	 */
	private function detect_external_lock( string $service_id ): array {
		if ( self::is_offline_mode( $this->cfg['env_prefix'] ) ) {
			return self::lock_tuple( true, false, '由 WENPAI_OFFLINE_MODE 离线模式锁定' );
		}
		$disabled_map = AllowlistExporter::read_disabled_map( $this->cfg['env_prefix'] );
		if ( isset( $disabled_map[ $service_id ] ) ) {
			return self::lock_tuple( true, false, '由 WENPAI_DISABLE_SERVICES 常量或环境变量锁定' );
		}
		if ( null !== $this->option_store ) {
			$fields = $this->option_store->inspect_fields();
			if ( isset( $fields['states'] ) && ! empty( $fields['states']['readonly'] ) ) {
				$states = is_array( $fields['states']['value'] ) ? $fields['states']['value'] : array();
				$def    = EcosystemCatalog::get( $service_id );
				$val    = array_key_exists( $service_id, $states ) ? (bool) $states[ $service_id ] : ( null !== $def && ! empty( $def['default_enabled'] ) );
				return self::lock_tuple( true, $val, '由多站点网络超级管理员统一锁定' );
			}
		}
		return self::lock_tuple( false, false, '' );
	}

	/**
	 * Build external lock tuple array.
	 *
	 * @param bool   $locked Locked flag.
	 * @param bool   $forced Forced boolean value.
	 * @param string $reason Human-readable lock reason.
	 * @return array{locked: bool, forced_value: bool, reason: string}
	 */
	private static function lock_tuple( bool $locked, bool $forced, string $reason ): array {
		return array(
			'locked'       => $locked,
			'forced_value' => $forced,
			'reason'       => $reason,
		);
	}

	/**
	 * Return catalog definition only if $service_id was declared by this plugin.
	 *
	 * @param string $service_id Service ID.
	 * @return array<string, mixed>|null
	 */
	private function get_declared_definition( string $service_id ): ?array {
		return in_array( $service_id, $this->declared_ids, true ) ? EcosystemCatalog::get( $service_id ) : null;
	}

	/**
	 * Read full persisted payload array.
	 *
	 * @return array<string, mixed>
	 */
	private function read_payload(): array {
		if ( null !== $this->option_store ) {
			return $this->option_store->get_all();
		}
		$raw = function_exists( 'get_option' ) ? get_option( $this->cfg['option_key'], array() ) : array();
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Write full persisted payload array without touching unrelated keys/snapshots.
	 *
	 * @param array<string, mixed> $payload Full payload.
	 * @return bool|\WP_Error
	 */
	private function write_payload( array $payload ) {
		if ( null !== $this->option_store ) {
			return $this->option_store->save( $payload );
		}
		if ( function_exists( 'update_option' ) ) {
			update_option( $this->cfg['option_key'], $payload, false );
			return true;
		}
		return false;
	}
}
