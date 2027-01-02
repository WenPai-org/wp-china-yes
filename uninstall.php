<?php
/**
 * Uninstall: drop provider options and transients, first-run wizard state,
 * dismissed announcements, the apps index negative cache and status, caches of
 * signature-verified documents (apps index, element hide, notice control,
 * announcements), sealed per-service credentials, and all 7 scheduled plugin
 * cron hooks.
 *
 * Retention policy (consistent with core settings protection):
 * - Preserves `wp_china_yes` (and 4.x `wpcy_settings` / `wpcy_network_settings`
 *   / `wpcy_site_identity`) so accidental uninstall, reinstallation, or ZIP
 *   rollback never wipes site acceleration settings or binding identity.
 * - Preserves `{prefix}wpcy_app_data` and `wpcy_app_data_schema_version`:
 *   that table stores only user-saved micro-app key/value records (no transient
 *   or cache rows; apps index caches live in WordPress transients deleted below),
 *   preventing irreversible loss of user-authored micro-app data.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The plugin is not loaded during uninstall. Its autoloader is only needed to
// compute the versioned cache names in wpcy_uninstall_signed_caches().
$wpcy_autoload = __DIR__ . '/vendor/autoload.php';
if ( is_readable( $wpcy_autoload ) ) {
	require_once $wpcy_autoload;
}

/**
 * Delete provider options for the current blog.
 *
 * @since 4.0.0
 *
 * @return void
 */
function wpcy_uninstall_providers(): void {
	$wpcy_ids = array(
		'weixiaoduo-mall',
		'wenpai-marketplace',
	);

	delete_option( 'wpcy_providers' );
	foreach ( $wpcy_ids as $wpcy_id ) {
		delete_option( 'wpcy_secure_provider_' . $wpcy_id . '_license_key' );
		delete_option( 'wpcy_secure_provider_' . $wpcy_id . '_instance' );
		delete_transient( 'wpcy_provider_' . $wpcy_id . '_products' );
		delete_transient( 'wpcy_prov_fail_' . $wpcy_id );
	}
}

/**
 * Delete the one-time wizard redirect flag for the current blog.
 *
 * @since 4.0.0
 *
 * @return void
 */
function wpcy_uninstall_onboarding(): void {
	delete_option( 'wpcy_onboarding_redirected' );
}

/**
 * Delete the dismissed announcements option for the current blog.
 *
 * Same name as WenPai\ChinaYes\Admin\Announcements\AnnouncementsModule::DISMISSED_OPTION
 * (autoload is not loaded here).
 *
 * @since 4.0.0
 *
 * @return void
 */
function wpcy_uninstall_announcements_dismissed(): void {
	delete_option( 'wpcy_announcements_dismissed' );
}

/**
 * Delete the apps index negative cache for the current blog.
 *
 * Same name as WenPai\ChinaYes\Apps\Index::NEGATIVE_TRANSIENT_KEY (autoload is not loaded here).
 *
 * @since 4.0.0
 *
 * @return void
 */
function wpcy_uninstall_apps_index_negative(): void {
	delete_transient( 'wpcy_apps_index_negative' );
}

/**
 * Delete caches of signature-verified documents for the current blog.
 *
 * Base names are the TRANSIENT_KEY constants of Index, ElementHideModule,
 * NoticeControlModule and AnnouncementsModule. A transient under a bare base
 * name is a cache from an older release. The live names
 * (`<base>_<CacheKey::VERSION>_<trust fingerprint>`) are computed with the
 * plugin's classes when the autoloader is present; caches under any other
 * fingerprint are never read and expire on their TTL.
 *
 * @since 4.0.0
 *
 * @return void
 */
function wpcy_uninstall_signed_caches(): void {
	$bases = array(
		'wpcy_apps_index',
		'wpcy_element_hide_rules',
		'wpcy_notice_rules',
		'wpcy_announcements',
	);
	foreach ( $bases as $base ) {
		delete_transient( $base );
	}
	delete_transient( 'wpcy_apps_index_status' );

	if ( ! class_exists( 'WenPai\\ChinaYes\\Apps\\CacheKey' ) || ! class_exists( 'WenPai\\ChinaYes\\Apps\\ManifestVerifier' ) ) {
		return;
	}
	$verifier = new \WenPai\ChinaYes\Apps\ManifestVerifier();
	foreach ( $bases as $base ) {
		delete_transient( \WenPai\ChinaYes\Apps\CacheKey::for( $base, $verifier ) );
	}
}

/**
 * Delete signed mirror manifest LKG cache for the current blog.
 *
 * Its scheduled cron hook (`wpcy_mirror_manifest_sync`) is cleared together
 * with all other plugin cron hooks in wpcy_uninstall_cron_hooks().
 *
 * @since 4.1.0
 *
 * @return void
 */
function wpcy_uninstall_mirror_manifest(): void {
	delete_option( 'wpcy_mirror_manifest' );
}

/**
 * Delete sealed per-service provisioning credentials and cached wallet status.
 *
 * @since 4.1.0
 *
 * @return void
 */
function wpcy_uninstall_service_provisioning(): void {
	delete_option( 'wpcy_service_credentials' );
	delete_option( 'wpcy_wallet_status' );
}

/**
 * Clear all 7 scheduled plugin cron hooks for the current blog.
 *
 * Uses WenPai\ChinaYes\Core\Plugin::CRON_HOOKS when autoloaded, falling back
 * to the identical literal list when vendor/autoload.php is absent.
 *
 * @since 3.9.3
 *
 * @return void
 */
function wpcy_uninstall_cron_hooks(): void {
	if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
		return;
	}

	$hooks = class_exists( 'WenPai\\ChinaYes\\Core\\Plugin' )
		? \WenPai\ChinaYes\Core\Plugin::CRON_HOOKS
		: array(
			'wpcy_daily_telemetry',
			'wpcy_announcements_refresh',
			'wpcy_slow_resource_ruleset_sync',
			'wpcy_diagnostics_check',
			'wpcy_mirror_manifest_sync',
			'wpcy_sync_public_catalog',
			'wpcy_binding_confirm',
			'wpcy_usage_beacon',
			'wpcy_install_register_sync',
			'wpcy_entitlements_maybe_refresh',
			'puc_cron_check_updates-wp-china-yes',
		);

	foreach ( $hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

/**
 * Execute all per-blog uninstall cleanup steps on the active blog.
 *
 * Note: `{prefix}wpcy_app_data` and `wpcy_app_data_schema_version` are
 * intentionally retained (like `wp_china_yes`) because `{prefix}wpcy_app_data`
 * holds user-saved micro-app data only, while temporary apps index caches are
 * stored in transients and removed above.
 *
 * @since 3.9.3
 *
 * @return void
 */
/**
 * Delete opt-in telemetry flag, MultisiteOptionStore bridge, and demo fixture keys.
 *
 * @since 3.9.3
 *
 * @return void
 */
function wpcy_uninstall_golden_extras(): void {
	delete_option( 'wpcy_telemetry_opt_in' );
	delete_option( 'wpcy_dismiss_fleet_promo' );
	delete_option( 'wpcy_maintenance_mode' );
	delete_option( 'wpcy_ms_store' );
	delete_option( '_wpcy_demo_backup' );
	delete_option( '_wpcy_demo_state' );
	delete_option( '_wpcy_demo_stats' );
	delete_option( 'wpcy_pending_plans' );
	delete_option( 'wpcy_agent_snapshots' );
	delete_option( 'wpcy_agent_audit_log' );
	delete_option( 'wpcy_cloud_compliance_state' );
	delete_transient( 'wpcy_fleet_db_wp_count' );
	delete_transient( 'wpcy_agent_write_rate' );
}

function wpcy_uninstall_blog(): void {
	wpcy_uninstall_providers();
	wpcy_uninstall_onboarding();
	wpcy_uninstall_announcements_dismissed();
	wpcy_uninstall_apps_index_negative();
	wpcy_uninstall_signed_caches();
	wpcy_uninstall_mirror_manifest();
	wpcy_uninstall_service_provisioning();
	wpcy_uninstall_golden_extras();
	wpcy_uninstall_cron_hooks();
}

wpcy_uninstall_blog();

if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
	$wpcy_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wpcy_sites as $wpcy_site_id ) {
		switch_to_blog( (int) $wpcy_site_id );
		wpcy_uninstall_blog();
		restore_current_blog();
	}
	if ( function_exists( 'delete_site_option' ) ) {
		delete_site_option( 'wpcy_maintenance_mode' );
		delete_site_option( 'wpcy_ms_store' );
		delete_site_option( 'wenpai_core_hide_subsite_menu_wp-china-yes' );
	}
}
