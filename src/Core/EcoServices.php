<?php
/**
 * Canonical EcoServiceGuard bridge for WPCY.COM (wp-china-yes).
 *
 * Declares only canonical EcosystemCatalog service IDs consumed by wp-china-yes
 * and provides zero-HTTP runtime governance state queries.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runtime EcoServiceGuard accessor for wp-china-yes canonical ecosystem services.
 */
final class EcoServices {

	public const OPTION_KEY = 'wpcy_eco_services';
	public const ENV_PREFIX = 'WPCY';

	/**
	 * Canonical WenPai EcosystemCatalog service IDs consumed by wp-china-yes.
	 *
	 * @var array<int, string>
	 */
	public const DECLARED_SERVICES = array(
		'wpbridge_updates',
		'wenpai_license',
		'wenpai_wallet',
		'admincdn_assets',
		'cravatar_media',
		'windfonts_cloud',
		'motucloud_media',
		'telemetry_bugsink',
	);

	/**
	 * Cached EcoServiceGuard singleton.
	 *
	 * @var \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
	 */
	private static ?\WenPai\PluginCore\Ecosystem\EcoServiceGuard $guard = null;

	/**
	 * Ensure bundled WenPai Plugin Core is registered and booted when available.
	 *
	 * @return void
	 */
	public static function ensure_core_loaded(): void {
		if ( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
			return;
		}
		$base        = defined( 'CHINA_YES_PLUGIN_PATH' ) ? (string) CHINA_YES_PLUGIN_PATH : dirname( __DIR__, 2 ) . '/';
		$core_loader = rtrim( $base, '/\\' ) . '/lib/wenpai-admin-ui/core/load.php';
		if ( is_readable( $core_loader ) ) {
			require_once $core_loader;
		}
		if ( ! ( defined( 'WPINC' ) && function_exists( 'did_action' ) && ! did_action( 'plugins_loaded' ) ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}
	}

	/**
	 * Return shared EcoServiceGuard instance for wp-china-yes declared canonical services.
	 *
	 * @param bool $fresh Force re-instantiation (for unit tests).
	 * @return \WenPai\PluginCore\Ecosystem\EcoServiceGuard|null
	 */
	public static function guard( bool $fresh = false ): ?\WenPai\PluginCore\Ecosystem\EcoServiceGuard {
		self::ensure_core_loaded();
		if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
			return null;
		}
		if ( $fresh || null === self::$guard ) {
			self::$guard = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard(
				'wp-china-yes',
				self::DECLARED_SERVICES,
				array(
					'option_key' => self::OPTION_KEY,
					'env_prefix' => self::ENV_PREFIX,
				)
			);
		}
		return self::$guard;
	}

	/**
	 * Check whether a declared canonical ecosystem service is currently enabled.
	 *
	 * @param string $service_id Canonical EcosystemCatalog service ID.
	 * @return bool
	 */
	public static function is_enabled( string $service_id ): bool {
		$guard = self::guard();
		if ( null === $guard ) {
			return in_array( $service_id, self::DECLARED_SERVICES, true ) && 'telemetry_bugsink' !== $service_id;
		}
		return $guard->is_service_enabled( $service_id );
	}

	/**
	 * Whether global or WPCY-scoped offline mode is active.
	 *
	 * @return bool
	 */
	public static function is_offline_mode(): bool {
		self::ensure_core_loaded();
		if ( ! class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ) ) {
			return false;
		}
		return \WenPai\PluginCore\Ecosystem\EcoServiceGuard::is_offline_mode( self::ENV_PREFIX );
	}

	/**
	 * Return boolean enabled map keyed by canonical service ID.
	 *
	 * @return array<string, bool>
	 */
	public static function states(): array {
		$out = array();
		foreach ( self::DECLARED_SERVICES as $sid ) {
			$out[ $sid ] = self::is_enabled( $sid );
		}
		return $out;
	}

	/**
	 * Reset cached guard singleton (for unit tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$guard = null;
	}
}
