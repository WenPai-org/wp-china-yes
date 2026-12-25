<?php
/**
 * SuiteRegistrar registration and D-54 Help Page opt-in zero-PII UsageBeacon controller.
 *
 * Default ON (user can opt out in Help -> Environment & Support), zero plaintext PII, suppressed in white-label mode,
 * and targets https://updates.wenpai.net/api/v1/telemetry via WP-Cron only.
 *
 * @package WenPai\ChinaYes\Core
 * @since   3.9.3
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

use WenPai\ChinaYes\Admin\Views\KitUi;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\MultisiteStore;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Services\Entitlements\EntitlementsModule;
use WenPai\PluginCore\Ecosystem\SuiteRegistrar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers WPCY with SuiteRegistrar (M1 + UsageBeacon) and handles opt-in toggle saves.
 */
final class SuiteTelemetry {

	/**
	 * Non-autoload opt-in option key (default ON; user can opt out in Help -> Environment & Support).
	 *
	 * @var string
	 */
	public const OPT_IN_OPTION = 'wpcy_telemetry_opt_in';

	/**
	 * Dedicated WP-Cron hook owned by UsageBeacon.
	 *
	 * @var string
	 */
	public const CRON_HOOK = 'wpcy_usage_beacon';

	/**
	 * Admin-post action name for Help page opt-in toggle.
	 *
	 * @var string
	 */
	public const POST_ACTION = 'wpcy_save_telemetry';

	/**
	 * Nonce action for Help page opt-in toggle.
	 *
	 * @var string
	 */
	public const NONCE_ACTION = 'wpcy_telemetry_opt_in';

	/**
	 * Telemetry receiver endpoint.
	 *
	 * @var string
	 */
	public const ENDPOINT_URL = 'https://updates.wenpai.net/api/v1/telemetry';

	/**
	 * Whether admin_post handler has been registered.
	 *
	 * @var bool
	 */
	private static bool $initialized = false;

	/**
	 * Register admin_post handler idempotently.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$initialized || ! function_exists( 'add_action' ) ) {
			return;
		}
		add_action( 'admin_post_' . self::POST_ACTION, array( self::class, 'handle_post_save' ) );
		add_action( 'admin_post_wpcy_usage_beacon_save', array( self::class, 'handle_post_save' ) );
		self::$initialized = true;
	}

	/**
	 * Reset static initialization flag for isolated unit tests.
	 *
	 * @return void
	 */
	public static function reset_for_tests(): void {
		self::$initialized = false;
	}

	/**
	 * Alias for `is_opted_in()` used by registration & telemetry consumers.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return self::is_opted_in();
	}

	/**
	 * Whether anonymous ecosystem experience & service telemetry is enabled (default ON, zero PII).
	 *
	 * Always returns false when `WENPAI_OFFLINE_MODE` is true. When the option has never been
	 * explicitly saved, defaults to true so free sites receive priority mirror routing & diagnostics.
	 *
	 * @return bool
	 */
	public static function is_opted_in(): bool {
		if ( defined( 'WENPAI_OFFLINE_MODE' ) && (bool) constant( 'WENPAI_OFFLINE_MODE' ) ) {
			return false;
		}
		$sentinel = '__wpcy_unset__';
		$val      = function_exists( 'get_option' ) ? get_option( self::OPT_IN_OPTION, $sentinel ) : $sentinel;
		if ( $sentinel === $val || null === $val ) {
			return true;
		}
		if ( is_bool( $val ) ) {
			return $val;
		}
		if ( is_int( $val ) ) {
			return 1 === $val;
		}
		if ( is_string( $val ) ) {
			$norm = strtolower( trim( $val ) );
			if ( '' === $norm ) {
				return true;
			}
			return in_array( $norm, array( '1', 'true', 'yes', 'on' ), true );
		}
		return true;
	}

	/**
	 * Resolve the site's cloud benefit tier (`priority` or `basic`).
	 *
	 * Sites with telemetry enabled OR holding any active commercial/white-label entitlement
	 * receive `priority` (smart mirror selection, free cloud trial quota, auto-diagnostics).
	 * Free sites that explicitly opt out keep local features & basic mirrors at `basic` tier.
	 *
	 * @param array<string, mixed> $settings Optional settings snapshot.
	 * @return string `'priority'` or `'basic'`.
	 */
	public static function cloud_benefit_tier( array $settings = array() ): string {
		if ( self::is_opted_in() ) {
			return 'priority';
		}
		if ( self::has_commercial_entitlement( $settings ) ) {
			return 'priority';
		}
		return 'basic';
	}

	/**
	 * Check whether the site holds white-label or any active commercial entitlement.
	 *
	 * @param array<string, mixed> $settings Optional settings snapshot.
	 * @return bool
	 */
	private static function has_commercial_entitlement( array $settings ): bool {
		if ( WhiteLabel::is_entitled() ) {
			return true;
		}
		$wl = WhiteLabel::resolve( $settings );
		if ( ! empty( $wl['enabled'] ) ) {
			return true;
		}
		if ( function_exists( 'apply_filters' ) && (bool) apply_filters( 'wpcy_has_commercial_license', false ) ) {
			return true;
		}
		if ( ! function_exists( 'get_transient' ) ) {
			return false;
		}
		$stored = get_transient( EntitlementsModule::TRANSIENT_FRESH );
		if ( ! is_array( $stored ) ) {
			$stored = get_transient( EntitlementsModule::TRANSIENT_STALE );
		}
		if ( ! is_array( $stored ) ) {
			return false;
		}
		$items = isset( $stored['entitlements'] ) && is_array( $stored['entitlements'] ) ? $stored['entitlements'] : $stored;
		foreach ( $items as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$status = isset( $row['status'] ) && is_string( $row['status'] ) ? strtolower( trim( $row['status'] ) ) : '';
			if ( in_array( $status, array( 'active', 'ok', 'granted' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Persist opt-in preference (autoload=false) and reconcile UsageBeacon weekly cron.
	 *
	 * @param bool $enabled Desired opt-in state.
	 * @return bool
	 */
	public static function set_opt_in( bool $enabled ): bool {
		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPT_IN_OPTION, $enabled ? 1 : 0, false );
		}
		if ( class_exists( SuiteRegistrar::class ) ) {
			$beacon = SuiteRegistrar::beacon( 'wp-china-yes' );
			if ( null !== $beacon ) {
				$beacon->register_cron();
			}
		}
		return true;
	}

	/**
	 * Register wp-china-yes with WenPai\PluginCore\Ecosystem\SuiteRegistrar (M1 + UsageBeacon).
	 *
	 * Preserves all existing L0 hooks and wpcy_is_available() compatibility.
	 *
	 * @return bool True when SuiteRegistrar was available and registered.
	 */
	public static function register_suite(): bool {
		if ( ! class_exists( SuiteRegistrar::class ) ) {
			$core_loader = dirname( __DIR__, 2 ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $core_loader ) ) {
				require_once $core_loader;
			}
			if ( ! ( defined( 'WPINC' ) && function_exists( 'did_action' ) && ! did_action( 'plugins_loaded' ) ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
				wenpai_plugin_core_boot();
			}
		}
		if ( ! class_exists( SuiteRegistrar::class ) ) {
			return false;
		}

		$version = defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0';
		SuiteRegistrar::register(
			array(
				'slug'              => 'wp-china-yes',
				'name'              => ( function_exists( 'did_action' ) && did_action( 'init' ) ) ? __( '文派叶子', 'wp-china-yes' ) : '文派叶子',
				'plugin_name'       => 'WPCY',
				'version'           => $version,
				'homepage_url'      => 'https://wpcy.com',
				'docs_url'          => 'https://wpcy.com/document',
				'support_url'       => 'https://wpcy.com/go/support',
				'multisite_profile' => 'M1',
				'store'             => MultisiteStore::store(),
				'diagnostics'       => array( self::class, 'diagnostics_payload' ),
				'status'            => array( self::class, 'suite_status_payload' ),
				'telemetry'         => self::beacon_spec(),
			)
		);
		return true;
	}

	/**
	 * Build secret-free diagnostic payload consumed by SuiteRegistrar.
	 *
	 * @return array<string, mixed>
	 */
	public static function diagnostics_payload(): array {
		$settings = self::current_settings();
		$conn     = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror   = KitUi::conn_mirror( $conn );
		$scope    = KitUi::conn_scope( $settings, $conn );
		$avatar   = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
		$profile  = (string) ( $settings['profile'] ?? 'domestic' );
		$recovery = ! empty( $settings['recovery_mode'] );

		$channels = array(
			'off' === $mirror ? __( 'WP.org 直连', 'wp-china-yes' ) : __( 'WP.org 镜像', 'wp-china-yes' ),
			'off' === $scope ? __( 'adminCDN 未开启', 'wp-china-yes' ) : 'adminCDN',
			'off' === $avatar ? __( 'Cravatar 未开启', 'wp-china-yes' ) : 'Cravatar',
		);

		return array(
			'version' => defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0',
			'health'  => $recovery ? 'warn' : 'ok',
			'summary' => implode( ' · ', $channels ),
			'details' => array(
				'profile'            => $profile,
				'wporg_mirror'       => $mirror,
				'public_assets'      => $scope,
				'avatar'             => $avatar,
				'recovery_mode'      => $recovery,
				'multisite'          => function_exists( 'is_multisite' ) && is_multisite(),
				'cloud_benefit_tier' => self::cloud_benefit_tier( $settings ),
			),
		);
	}

	/**
	 * Build SuiteRegistrar service status payload.
	 *
	 * @return array<string, string>
	 */
	public static function suite_status_payload(): array {
		$settings = self::current_settings();
		$conn     = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror   = KitUi::conn_mirror( $conn );
		$recovery = ! empty( $settings['recovery_mode'] );

		if ( $recovery ) {
			$status  = 'warn';
			$summary = __( '安全恢复模式生效中，加速改写已暂停', 'wp-china-yes' );
		} elseif ( 'off' === $mirror ) {
			$status  = 'inactive';
			$summary = __( 'WordPress.org 镜像已关闭，当前直连官方源', 'wp-china-yes' );
		} else {
			$status  = 'ok';
			$summary = __( '文派开源国内镜像与基础加速通道运行正常', 'wp-china-yes' );
		}

		return array(
			'status'       => $status,
			'summary'      => $summary,
			'action_label' => __( '进入设置', 'wp-china-yes' ),
			'action_url'   => KitUi::page_url( 'wpcy-connect' ),
		);
	}

	/**
	 * Build UsageBeacon configuration array for SuiteRegistrar.
	 *
	 * @return array<string, mixed>
	 */
	public static function beacon_spec(): array {
		return array(
			'endpoint'          => self::ENDPOINT_URL,
			'opt_in_option'     => self::OPT_IN_OPTION,
			'opt_in_callback'   => array( self::class, 'is_opted_in' ),
			'cron_hook'         => self::CRON_HOOK,
			'features_callback' => array( self::class, 'enabled_features' ),
		);
	}

	/**
	 * Return strictly zero-PII list of active feature slugs for UsageBeacon payload.
	 *
	 * @return list<string>
	 */
	public static function enabled_features(): array {
		$settings = self::current_settings();
		$conn     = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$modules  = isset( $settings['modules'] ) && is_array( $settings['modules'] ) ? $settings['modules'] : array();
		$features = array();

		$profile = isset( $settings['profile'] ) && is_string( $settings['profile'] ) ? $settings['profile'] : 'domestic';
		if ( in_array( $profile, array( 'domestic', 'crossborder', 'inbound', 'mixed' ), true ) ) {
			$features[] = 'profile_' . $profile;
		}
		if ( 'off' !== KitUi::conn_mirror( $conn ) ) {
			$features[] = 'wporg_mirror';
		}
		if ( 'off' !== KitUi::conn_scope( $settings, $conn ) ) {
			$features[] = 'public_assets';
		}
		if ( 'off' !== (string) ( $conn['avatar'] ?? 'cravatar_cn' ) ) {
			$features[] = 'cravatar';
		}
		if ( isset( $conn['icon_photos']['enabled'] ) && 'off' !== (string) $conn['icon_photos']['enabled'] ) {
			$features[] = 'icon_photos';
		}
		if ( ! empty( $modules['notice_control'] ) ) {
			$features[] = 'notice_control';
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			$features[] = 'multisite_m1';
		}

		return $features;
	}

	/**
	 * Build D-54 help_page() telemetry_opt_in configuration array.
	 *
	 * @param array<string, mixed> $settings   Current settings snapshot.
	 * @param bool                 $is_network Whether rendering in Network Admin.
	 * @return array<string, mixed>
	 */
	public static function help_page_config( array $settings = array(), bool $is_network = false ): array {
		unset( $is_network );
		$wl         = WhiteLabel::resolve( $settings );
		$action_url = function_exists( 'admin_url' ) ? (string) admin_url( 'admin-post.php' ) : 'admin-post.php';
		$nonce      = function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( self::NONCE_ACTION ) : '';

		return array(
			'enabled'        => self::is_opted_in(),
			'option_name'    => self::OPT_IN_OPTION,
			'action_url'     => $action_url,
			'ajax_action'    => self::POST_ACTION,
			'nonce'          => $nonce,
			'nonce_name'     => '_wpnonce',
			'endpoint_label' => 'updates.wenpai.net',
			'whitelabel'     => ! empty( $wl['enabled'] ),
			'hide_links'     => ! empty( $wl['hide_links'] ),
		);
	}

	/**
	 * Handle POST submission from the Help page telemetry opt-in card.
	 *
	 * @return void
	 */
	public static function handle_post_save(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			if ( function_exists( 'wp_die' ) ) {
				wp_die( esc_html__( '您没有足够权限修改此设置。', 'wp-china-yes' ) );
			}
			return;
		}

		if ( function_exists( 'check_admin_referer' ) ) {
			check_admin_referer( self::NONCE_ACTION );
		}

		$raw_val = isset( $_POST[ self::OPT_IN_OPTION ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above via check_admin_referer().
			? sanitize_text_field( wp_unslash( (string) $_POST[ self::OPT_IN_OPTION ] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
			: '0';
		$enabled = in_array( strtolower( trim( $raw_val ) ), array( '1', 'true', 'yes', 'on' ), true );
		self::set_opt_in( $enabled );

		$target = KitUi::page_url(
			'wpcy',
			false,
			array(
				'view'             => 'help',
				'settings-updated' => 'true',
			)
		);

		if ( function_exists( 'wp_safe_redirect' ) ) {
			wp_safe_redirect( $target );
			exit;
		}
	}

	/**
	 * Safely read current effective settings snapshot.
	 *
	 * @return array<string, mixed>
	 */
	private static function current_settings(): array {
		if ( class_exists( Repository::class ) && function_exists( 'get_option' ) ) {
			return ( new Repository() )->all();
		}
		return array();
	}
}
