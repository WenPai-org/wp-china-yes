<?php
/**
 * WordPress 7.0+ Abilities registration for WPCY Agent governance:
 * - `wpcy/site-profile`   (L0 read-only)
 * - `wpcy/recommend-plan` (L0 read-only)
 * - `wpcy/apply-plan`     (L1/L2 guarded write)
 *
 * Guarded with `function_exists( 'wp_register_ability' )` so WordPress < 7.0 never errors.
 *
 * @package WenPai\ChinaYes\Agent
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Agent;

use WenPai\ChinaYes\Core\Abilities;
use WenPai\ChinaYes\Core\CloudCompliance;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and executes the three WPCY Agent WordPress Abilities.
 */
final class AgentAbilities {

	public const ABILITY_SITE_PROFILE   = 'wpcy/site-profile';
	public const ABILITY_RECOMMEND_PLAN = 'wpcy/recommend-plan';
	public const ABILITY_APPLY_PLAN     = 'wpcy/apply-plan';

	/**
	 * Canonical list of all WPCY Abilities (including Core status ability).
	 *
	 * @var list<string>
	 */
	public const ALL_ABILITIES = array(
		Abilities::ABILITY_STATUS,
		self::ABILITY_SITE_PROFILE,
		self::ABILITY_RECOMMEND_PLAN,
		self::ABILITY_APPLY_PLAN,
	);

	/**
	 * Whether hooks have been registered.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Hook into `wp_abilities_api_init` idempotently.
	 */
	public static function register_hooks(): void {
		if ( self::$registered || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$registered = true;
		add_action( 'wp_abilities_api_init', array( self::class, 'register_abilities' ), 25 );
	}

	/**
	 * Reset hook registration guard (for unit tests).
	 */
	public static function reset(): void {
		self::$registered = false;
	}

	/**
	 * Count registered WPCY Abilities (live check when WP Abilities API exists, else catalog count).
	 */
	public static function registered_count(): int {
		if ( function_exists( 'wp_has_ability' ) ) {
			$count = 0;
			foreach ( self::ALL_ABILITIES as $name ) {
				if ( wp_has_ability( $name ) ) {
					++$count;
				}
			}
			if ( $count > 0 ) {
				return $count;
			}
		}
		return count( self::ALL_ABILITIES );
	}

	/**
	 * Register the 3 Agent abilities on `wp_abilities_api_init`.
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		self::register_one(
			self::ABILITY_SITE_PROFILE,
			array(
				'label'               => function_exists( '__' ) ? __( '站点结构化画像', 'wp-china-yes' ) : '站点结构化画像',
				'description'         => '只读返回站点版本、活跃插件 slug、WooCommerce/SMTP/广告插件症状、核心加速状态与运行模式。严禁输出评论正文、文章内容、密钥或个人隐私信息。',
				'category'            => Abilities::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'permission_callback' => array( self::class, 'check_read_permission' ),
				'execute_callback'    => array( self::class, 'execute_site_profile' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'          => array( 'public' => true ),
				),
			)
		);

		self::register_one(
			self::ABILITY_RECOMMEND_PLAN,
			array(
				'label'               => function_exists( '__' ) ? __( '生成加速与装配建议方案', 'wp-china-yes' ) : '生成加速与装配建议方案',
				'description'         => '只读工具：根据站点画像与目标（auto/domestic_corp/crossborder_shop/minimal_blog/multisite_network）生成配置差异与按需插件建议；OEM 白标隐藏链接时自动过滤商业推荐。',
				'category'            => Abilities::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'goal' => array(
							'type'    => 'string',
							'enum'    => PlanRecommender::GOALS,
							'default' => 'auto',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'permission_callback' => array( self::class, 'check_read_permission' ),
				'execute_callback'    => array( self::class, 'execute_recommend_plan' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'mcp'          => array( 'public' => true ),
				),
			)
		);

		self::register_one(
			self::ABILITY_APPLY_PLAN,
			array(
				'label'               => function_exists( '__' ) ? __( '执行受保护的配置变更计划', 'wp-china-yes' ) : '执行受保护的配置变更计划',
				'description'         => '执行配置变更并自动保留 5 次变更前快照。高风险变更（安装/停用插件、关闭支付保护、开启代理商模式、修改自定义 URL、解绑授权）强制生成 5 分钟待确认单，必须由站长带外人工批准。严禁篡改白标授权或绕过云端合规校验。',
				'category'            => Abilities::CATEGORY,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'summary'            => array( 'type' => 'string' ),
						'settings'           => array( 'type' => 'object' ),
						'install_plugins'    => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'deactivate_plugins' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'unbind_license'     => array( 'type' => 'boolean' ),
						'actions'            => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
					'additionalProperties' => true,
				),
				'output_schema'       => array(
					'type'                 => 'object',
					'additionalProperties' => true,
				),
				'permission_callback' => array( self::class, 'check_write_permission' ),
				'execute_callback'    => array( self::class, 'execute_apply_plan' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'mcp'          => array( 'public' => true ),
				),
			)
		);
	}

	/**
	 * Read capability check (`manage_options`).
	 */
	public static function check_read_permission(): bool {
		return function_exists( 'current_user_can' ) && (bool) current_user_can( 'manage_options' );
	}

	/**
	 * Write capability check (`manage_options`, plus `manage_network_options` on multisite).
	 */
	public static function check_write_permission(): bool {
		if ( ! self::check_read_permission() ) {
			return false;
		}
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			return (bool) current_user_can( 'manage_network_options' );
		}
		return true;
	}

	/**
	 * Execute `wpcy/site-profile`.
	 *
	 * @param mixed $input Unused input.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_site_profile( $input = array() ) {
		unset( $input );
		if ( ! self::check_read_permission() ) {
			return new WP_Error( 'wpcy_forbidden', '当前用户缺少 manage_options 权限。', array( 'status' => 403 ) );
		}
		$profile    = SiteProfileBuilder::build();
		$compliance = CloudCompliance::current_state();
		if ( null !== $compliance ) {
			$profile['cloud_compliance'] = $compliance;
		}
		return $profile;
	}

	/**
	 * Execute `wpcy/recommend-plan`.
	 *
	 * @param mixed $input Optional input with `goal`.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_recommend_plan( $input = array() ) {
		if ( ! self::check_read_permission() ) {
			return new WP_Error( 'wpcy_forbidden', '当前用户缺少 manage_options 权限。', array( 'status' => 403 ) );
		}
		$goal       = is_array( $input ) && isset( $input['goal'] ) && is_string( $input['goal'] ) ? $input['goal'] : 'auto';
		$plan       = PlanRecommender::recommend( $goal );
		$compliance = CloudCompliance::current_state();
		if ( null !== $compliance ) {
			$plan['cloud_compliance'] = $compliance;
		}
		return $plan;
	}

	/**
	 * Execute `wpcy/apply-plan`.
	 *
	 * @param mixed $input Plan payload.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_apply_plan( $input = array() ) {
		if ( ! self::check_read_permission() ) {
			return new WP_Error( 'wpcy_forbidden', '当前用户缺少 manage_options 权限。', array( 'status' => 403 ) );
		}
		$plan = is_array( $input ) ? $input : array();
		return ( new PlanApplier() )->apply( $plan );
	}

	/**
	 * Register one ability idempotently.
	 *
	 * @param string               $name Ability name.
	 * @param array<string, mixed> $args Registration arguments.
	 */
	private static function register_one( string $name, array $args ): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
			return;
		}
		wp_register_ability( $name, $args );
	}
}
