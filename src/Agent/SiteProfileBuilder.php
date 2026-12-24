<?php
/**
 * Builds the strict data-only `wpcy/site-profile` L0 read-only snapshot.
 *
 * Layer 1 Prompt Injection defense: outputs ONLY enums, versions, sanitized slugs,
 * booleans, and counts. Strictly zero comment text, post content, third-party README
 * text, PII, admin emails, API keys, or agency secrets.
 *
 * @package WenPai\ChinaYes\Agent
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Agent;

use WenPai\ChinaYes\Admin\NoticeControl\PromoRules;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Connectivity\WooCommerce\WooCommerceModule;
use WenPai\ChinaYes\Core\CloudCompliance;
use WenPai\ChinaYes\Core\EcoServices;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Diagnostics\SmtpAudit;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates strict structured site profile snapshots for WP Abilities and REST API.
 */
final class SiteProfileBuilder {

	/**
	 * Build the L0 read-only site profile snapshot.
	 *
	 * @param Repository|null   $repository   Optional settings repository.
	 * @param list<string>|null $active_files Optional explicit active plugin basenames (for tests).
	 * @return array<string, mixed>
	 */
	public static function build( ?Repository $repository = null, ?array $active_files = null ): array {
		$repo     = $repository instanceof Repository ? $repository : new Repository();
		$settings = $repo->all();
		$conn     = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$modules  = isset( $settings['modules'] ) && is_array( $settings['modules'] ) ? $settings['modules'] : array();
		$admin    = isset( $settings['admin'] ) && is_array( $settings['admin'] ) ? $settings['admin'] : array();

		$active_map   = ConflictDetector::get_active_plugin_slugs( $active_files );
		$active_slugs = array();
		foreach ( array_keys( $active_map ) as $slug ) {
			$clean = self::clean_slug( (string) $slug );
			if ( '' !== $clean ) {
				$active_slugs[] = $clean;
			}
		}
		sort( $active_slugs, SORT_STRING );

		$is_multisite = function_exists( 'is_multisite' ) && is_multisite();
		$is_main_site = ! $is_multisite || ( function_exists( 'is_main_site' ) && is_main_site() );
		$is_super     = $is_multisite && function_exists( 'current_user_can' ) && current_user_can( 'manage_network_options' );
		$ms_scope     = ! $is_multisite ? 'single' : ( $is_super ? 'network' : 'subsite' );
		$wc_active    = isset( $active_map['woocommerce'] ) || ( null === $active_files && WooCommerceModule::is_woocommerce_active() );
		$smtp         = SmtpAudit::evaluate( $settings, $active_files );
		$ad_detected  = PromoRules::detect_active_ad_plugins( $active_slugs );
		$ad_slugs     = array();
		foreach ( $ad_detected['plugins'] as $entry ) {
			$ad_slugs[] = self::clean_slug( (string) $entry['slug'] );
		}
		$scan           = ConflictDetector::scan();
		$conflict_slugs = array();
		foreach ( $scan['conflicts'] as $conf ) {
			$conflict_slugs[] = self::clean_slug( (string) $conf['slug'] );
		}

		$suite_slugs = array();
		foreach ( array_keys( ConflictDetector::COMPANIONS ) as $comp_slug ) {
			if ( isset( $active_map[ $comp_slug ] ) || ( null === $active_files && ConflictDetector::is_companion_active( $comp_slug ) ) ) {
				$suite_slugs[] = $comp_slug;
			}
		}
		sort( $suite_slugs, SORT_STRING );

		$mode_state = UiMode::resolve( $settings );
		$wl         = WhiteLabel::resolve( $settings );
		$compliance = CloudCompliance::current_state();

		$exempt_raw = isset( $admin['promo_exempt_slugs'] ) && is_array( $admin['promo_exempt_slugs'] )
			? $admin['promo_exempt_slugs']
			: array();

		return array(
			'schema_version'      => 1,
			'plugin_version'      => defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0',
			'wp_version'          => self::wp_version(),
			'php_version'         => PHP_VERSION,
			'db_version'          => self::db_version(),
			'is_multisite'        => $is_multisite,
			'is_main_site'        => $is_main_site,
			'multisite_scope'     => $ms_scope,
			'active_plugin_slugs' => $active_slugs,
			'active_plugin_count' => count( $active_slugs ),
			'symptoms'            => array(
				'woocommerce_active'    => $wc_active,
				'smtp_configured'       => (bool) $smtp['configured'],
				'smtp_plugin'           => self::clean_slug( (string) $smtp['plugin'] ),
				'ad_heavy_plugin_count' => (int) $ad_detected['plugin_count'],
				'ad_heavy_plugin_slugs' => $ad_slugs,
				'conflict_count'        => count( $conflict_slugs ),
				'conflict_slugs'        => $conflict_slugs,
			),
			'acceleration'        => array(
				'profile'             => isset( $settings['profile'] ) && is_string( $settings['profile'] ) ? $settings['profile'] : 'domestic',
				'recovery_mode'       => ! empty( $settings['recovery_mode'] ),
				'wordpress_org'       => isset( $conn['wordpress_org'] ) && is_string( $conn['wordpress_org'] ) ? $conn['wordpress_org'] : 'auto',
				'public_assets_scope' => isset( $conn['public_assets']['scope'] ) && is_string( $conn['public_assets']['scope'] ) ? $conn['public_assets']['scope'] : 'both',
				'avatar'              => isset( $conn['avatar'] ) && is_string( $conn['avatar'] ) ? $conn['avatar'] : 'cravatar_cn',
				'captcha'             => isset( $conn['captcha'] ) && is_string( $conn['captcha'] ) ? $conn['captcha'] : 'recaptcha_net',
				'hide_promo'          => ! isset( $admin['hide_promo'] ) || (bool) $admin['hide_promo'],
				'promo_exempt_count'  => count( $exempt_raw ),
				'notice_control'      => ! isset( $modules['notice_control'] ) || (bool) $modules['notice_control'],
			),
			'wenpai_suite'        => array(
				'installed_slugs' => $suite_slugs,
				'wpmind_active'   => in_array( 'wpmind', $suite_slugs, true ),
				'wpbee_active'    => in_array( 'wpbee', $suite_slugs, true ),
			),
			'ui_mode'             => $mode_state['mode'],
			'ui_mode_locked'      => $mode_state['constant_locked'],
			'oem'                 => array(
				'enabled'    => (bool) $wl['enabled'],
				'hide_links' => (bool) $mode_state['oem_hide_links'],
			),
			'offline_mode'        => EcoServices::is_offline_mode(),
			'compliance_status'   => null !== $compliance ? (string) $compliance['code'] : 'ok',
		);
	}

	/**
	 * Read WordPress core version string safely.
	 */
	private static function wp_version(): string {
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) && '' !== $GLOBALS['wp_version'] ) {
			return $GLOBALS['wp_version'];
		}
		if ( function_exists( 'get_bloginfo' ) ) {
			$ver = (string) get_bloginfo( 'version' );
			if ( '' !== $ver && 0 !== strpos( $ver, 'http' ) ) {
				return $ver;
			}
		}
		return '';
	}

	/**
	 * Read database server version safely without querying tables.
	 */
	private static function db_version(): string {
		if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) && method_exists( $GLOBALS['wpdb'], 'db_version' ) ) {
			try {
				$ver = (string) $GLOBALS['wpdb']->db_version();
				if ( 1 === preg_match( '/^[0-9][0-9A-Za-z.\-_]{0,31}$/', $ver ) ) {
					return $ver;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		return '';
	}

	/**
	 * Sanitize a slug cleanly with standalone fallback when WP formatting functions are absent.
	 *
	 * @param string $raw Raw slug.
	 */
	private static function clean_slug( string $raw ): string {
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $raw );
		}
		$clean = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $raw ) );
		return is_string( $clean ) ? $clean : '';
	}
}
