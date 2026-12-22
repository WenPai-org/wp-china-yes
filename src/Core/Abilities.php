<?php
/**
 * WordPress 6.9+ Core Abilities registration for WPCY.COM (wp-china-yes).
 *
 * Exposes a single read-only diagnostic ability (`wp-china-yes/status`) gated
 * on `wp_register_ability()` and `current_user_can( 'manage_options' )`,
 * reporting non-secret plugin version, mirror/asset/avatar/Windfonts switches,
 * and canonical EcoServiceGuard state.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Core;

use WenPai\ChinaYes\Config\Repository;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Read-only WP 6.9+ Core Ability registration and executor for wp-china-yes.
 */
final class Abilities {

	public const CATEGORY       = 'wp-china-yes';
	public const ABILITY_STATUS = 'wp-china-yes/status';

	/**
	 * Whether WordPress hook registration has already run.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Register WordPress 6.9+ Abilities API hooks idempotently.
	 *
	 * @return void
	 */
	public static function register_hooks(): void {
		if ( self::$registered || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$registered = true;
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ), 20 );
	}

	/**
	 * Reset hook registration guard (for unit tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$registered = false;
	}

	/**
	 * Register `wp-china-yes` ability category on `wp_abilities_api_categories_init`.
	 *
	 * @return void
	 */
	public static function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => function_exists( '__' ) ? __( '文派叶子', 'wp-china-yes' ) : '文派叶子',
				'description' => function_exists( '__' ) ? __( '文派叶子运行状态、镜像与静态加速开关及生态服务状态只读诊断工具。', 'wp-china-yes' ) : '文派叶子运行状态、镜像与静态加速开关及生态服务状态只读诊断工具。',
			)
		);
	}

	/**
	 * Register read-only `wp-china-yes/status` ability on `wp_abilities_api_init`.
	 *
	 * @return void
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability' ) && wp_has_ability( self::ABILITY_STATUS ) ) {
			return;
		}
		wp_register_ability(
			self::ABILITY_STATUS,
			array(
				'label'               => function_exists( '__' ) ? __( '文派叶子状态诊断', 'wp-china-yes' ) : '文派叶子状态诊断',
				'description'         => '返回文派叶子版本号、镜像与商店加速开关、Cravatar 与文风云开关及生态服务状态摘要。只读，不返回任何密钥或令牌。',
				'category'            => self::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'permission_callback' => array( self::class, 'check_permission' ),
				'execute_callback'    => array( self::class, 'execute_status' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'          => array(
						'public' => true,
					),
				),
			)
		);
	}

	/**
	 * Require `manage_options` capability for diagnostic ability access.
	 *
	 * @return bool
	 */
	public static function check_permission(): bool {
		return function_exists( 'current_user_can' ) && true === (bool) current_user_can( 'manage_options' );
	}

	/**
	 * Execute `wp-china-yes/status` returning non-secret switches and EcoServiceGuard state only.
	 *
	 * @param mixed $input Optional input payload (unused).
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function execute_status( $input = array() ) {
		unset( $input );

		if ( ! self::check_permission() ) {
			return new \WP_Error(
				'wpcy_forbidden',
				function_exists( '__' ) ? __( '当前用户缺少 manage_options 权限。', 'wp-china-yes' ) : '当前用户缺少 manage_options 权限。',
				array( 'status' => 403 )
			);
		}

		$settings = self::read_effective_settings();

		$connectivity = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$public_asset = isset( $connectivity['public_assets'] ) && is_array( $connectivity['public_assets'] ) ? $connectivity['public_assets'] : array();
		$icon_photos  = isset( $connectivity['icon_photos'] ) && is_array( $connectivity['icon_photos'] ) ? $connectivity['icon_photos'] : array();
		$modules      = isset( $settings['modules'] ) && is_array( $settings['modules'] ) ? $settings['modules'] : array();
		$noise_block  = isset( $modules['noise_block'] ) && is_array( $modules['noise_block'] ) ? $modules['noise_block'] : array();
		$integrations = isset( $settings['integrations'] ) && is_array( $settings['integrations'] ) ? $settings['integrations'] : array();
		$windfonts    = isset( $integrations['windfonts'] ) && is_array( $integrations['windfonts'] ) ? $integrations['windfonts'] : array();
		$wf_fonts     = isset( $windfonts['fonts'] ) && is_array( $windfonts['fonts'] ) ? $windfonts['fonts'] : array();

		$asset_items = array();
		if ( isset( $public_asset['items'] ) && is_array( $public_asset['items'] ) ) {
			foreach ( $public_asset['items'] as $item ) {
				if ( is_string( $item ) && '' !== $item ) {
					$asset_items[] = $item;
				}
			}
		}

		$kit_info  = function_exists( 'wenpai_admin_ui_info' ) ? wenpai_admin_ui_info() : array();
		$core_info = function_exists( 'wenpai_plugin_core_info' ) ? wenpai_plugin_core_info() : array();

		return array(
			'plugin'        => 'wp-china-yes',
			'version'       => defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '',
			'active'        => true,
			'kit_version'   => isset( $kit_info['version'] ) ? (string) $kit_info['version'] : '',
			'core_version'  => isset( $core_info['version'] ) ? (string) $core_info['version'] : '',
			'is_multisite'  => function_exists( 'is_multisite' ) && (bool) is_multisite(),
			'profile'       => isset( $settings['profile'] ) && is_string( $settings['profile'] ) ? $settings['profile'] : 'domestic',
			'recovery_mode' => ! empty( $settings['recovery_mode'] ),
			'mirrors'       => array(
				'wordpress_org'           => isset( $connectivity['wordpress_org'] ) && is_string( $connectivity['wordpress_org'] ) ? $connectivity['wordpress_org'] : 'auto',
				'public_assets_scope'     => isset( $public_asset['scope'] ) && is_string( $public_asset['scope'] ) ? $public_asset['scope'] : 'both',
				'public_assets_items'     => $asset_items,
				'icon_photos'             => isset( $icon_photos['enabled'] ) && is_string( $icon_photos['enabled'] ) ? $icon_photos['enabled'] : 'off',
				'browser_fallback_loader' => ! isset( $connectivity['browser_fallback_loader'] ) || (bool) $connectivity['browser_fallback_loader'],
			),
			'integrations'  => array(
				'cravatar'               => isset( $connectivity['avatar'] ) && is_string( $connectivity['avatar'] ) ? $connectivity['avatar'] : 'cravatar_cn',
				'windfonts_enabled'      => ! empty( $modules['windfonts'] ),
				'windfonts_count'        => count( $wf_fonts ),
				'notice_control_enabled' => ! isset( $modules['notice_control'] ) || (bool) $modules['notice_control'],
				'noise_block_enabled'    => ! isset( $noise_block['enabled'] ) || (bool) $noise_block['enabled'],
			),
			'eco_services'  => EcoServices::states(),
			'offline_mode'  => EcoServices::is_offline_mode(),
		);
	}

	/**
	 * Read effective settings through Config\Repository without mutating options.
	 *
	 * @return array<string, mixed>
	 */
	private static function read_effective_settings(): array {
		if ( ! class_exists( Repository::class ) ) {
			return array();
		}
		try {
			$repo = new Repository( new Logger() );
			return $repo->all();
		} catch ( \Throwable $e ) {
			unset( $e );
			return array();
		}
	}
}
