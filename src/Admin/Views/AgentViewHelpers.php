<?php
/**
 * Shared UI helpers for Operating Modes (Minimal/Agent), Agent Hub card,
 * Pending L2 Approvals, Snapshot Rollback / Audit Export, and Cloud Compliance banners.
 *
 * Strictly uses valid `Wenpai_Admin_Icons` keys and clean user-facing Chinese copy.
 *
 * @package WenPai\ChinaYes\Admin\Views
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Agent\AgentAbilities;
use WenPai\ChinaYes\Agent\AgentGovernance;
use WenPai\ChinaYes\Core\CloudCompliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders Phase 2 mode banners, Agent Hub card, mode selector, compliance notice, and rollback/audit tools.
 */
final class AgentViewHelpers {
	use AgentViewHelpersToolsTrait;

	/**
	 * Render neutral Cloud Compliance banner on Overview & Diagnose when upstream state is active.
	 *
	 * Never locks wp-admin or damages frontend; clearly presents official resolution paths.
	 */
	public static function render_compliance_banner(): void {
		$state = CloudCompliance::current_state();
		if ( null === $state ) {
			return;
		}

		$code    = (string) ( $state['code'] ?? '' );
		$sev     = (string) ( $state['severity'] ?? 'warn' );
		$tone    = 'info' === $sev ? 'info' : 'warn';
		$title   = (string) ( $state['title'] ?? '' );
		$message = (string) ( $state['message'] ?? '' );
		$options = isset( $state['resolution_options'] ) && is_array( $state['resolution_options'] )
			? $state['resolution_options']
			: array();

		$actions = array();
		foreach ( $options as $idx => $opt ) {
			if ( ! is_array( $opt ) ) {
				continue;
			}
			$label = isset( $opt['label'] ) && is_string( $opt['label'] ) ? trim( $opt['label'] ) : '';
			$url   = isset( $opt['url'] ) && is_string( $opt['url'] ) ? trim( $opt['url'] ) : '';
			if ( '' === $label || '' === $url ) {
				continue;
			}
			$actions[] = array(
				'label'   => $label,
				'href'    => $url,
				'target'  => '_blank',
				'variant' => 0 === $idx ? 'primary' : 'secondary',
				'size'    => 'sm',
			);
		}

		\Wenpai_Admin_UI::next(
			array(
				'state'   => $tone,
				'icon'    => 'shield-check',
				'title'   => $title,
				'desc'    => $message,
				'attrs'   => array(
					'data-wpcy-compliance-banner' => $code,
				),
				'actions' => $actions,
			)
		);
	}

	/**
	 * Render a calm one-click switch-back bar when Minimal Mode is active.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function render_minimal_mode_bar( array $settings ): void {
		$state = UiMode::resolve( $settings );
		if ( UiMode::MODE_MINIMAL !== $state['mode'] ) {
			return;
		}

		$actions = array();
		if ( ! $state['constant_locked'] ) {
			$actions[] = array(
				'label'   => __( '切换回标准模式', 'wp-china-yes' ),
				'type'    => 'button',
				'variant' => 'secondary',
				'size'    => 'sm',
				'attrs'   => array( 'data-wpcy-switch-mode' => UiMode::MODE_STANDARD ),
			);
		}

		\Wenpai_Admin_UI::next(
			array(
				'state'   => 'info',
				'icon'    => 'layout',
				'title'   => __( '极简模式已启用', 'wp-china-yes' ),
				'desc'    => $state['constant_locked']
					? __( '当前由 wp-config.php 常量 WPCY_UI_MODE 锁定为极简模式，仅保留概览、设置与诊断页面。', 'wp-china-yes' )
					: __( '当前仅保留概览、设置与诊断三项常用页面，随时可切回标准模式。', 'wp-china-yes' ),
				'attrs'   => array( 'data-wpcy-minimal-bar' => '1' ),
				'actions' => $actions,
			)
		);
	}

	/**
	 * Render the calm Agent Mode soft-lock / hard-lock / temporary-unlock status bar.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function render_agent_lock_banner( array $settings ): void {
		$state = UiMode::resolve( $settings );
		if ( UiMode::MODE_AGENT !== $state['mode'] ) {
			return;
		}

		if ( $state['hard_locked'] ) {
			\Wenpai_Admin_UI::next(
				array(
					'state' => 'info',
					'icon'  => 'shield-check',
					'title' => __( 'Agent 模式已由常量硬锁定', 'wp-china-yes' ),
					'desc'  => __( '站点在 wp-config.php 中启用了 WPCY_AGENT_LOCK 常量，人工配置表单保持只读锁定，请通过受控代理或移除该常量后调整。', 'wp-china-yes' ),
					'attrs' => array( 'data-wpcy-agent-lock-bar' => 'hard' ),
				)
			);
			return;
		}

		if ( $state['soft_locked'] ) {
			$actions = array(
				array(
					'label'   => __( '临时解锁 30 分钟', 'wp-china-yes' ),
					'type'    => 'button',
					'variant' => 'primary',
					'size'    => 'sm',
					'attrs'   => array( 'data-wpcy-agent-unlock' => '1' ),
				),
			);
			if ( ! $state['constant_locked'] ) {
				$actions[] = array(
					'label'   => __( '退出 Agent 模式', 'wp-china-yes' ),
					'type'    => 'button',
					'variant' => 'secondary',
					'size'    => 'sm',
					'attrs'   => array( 'data-wpcy-switch-mode' => UiMode::MODE_STANDARD ),
				);
			}
			\Wenpai_Admin_UI::next(
				array(
					'state'   => 'info',
					'icon'    => 'shield-check',
					'title'   => __( 'Agent 托管模式生效中，人工配置已软锁定', 'wp-china-yes' ),
					'desc'    => __( '当前由 AI 代理按受控能力执行站点配置，避免人工误改覆盖；如需临时手调，可解锁 30 分钟。', 'wp-china-yes' ),
					'attrs'   => array( 'data-wpcy-agent-lock-bar' => 'soft' ),
					'actions' => $actions,
				)
			);
			return;
		}

		$mins    = max( 1, (int) $state['remaining_unlock_minutes'] );
		$actions = array(
			array(
				'label'   => __( '恢复锁定', 'wp-china-yes' ),
				'type'    => 'button',
				'variant' => 'secondary',
				'size'    => 'sm',
				'attrs'   => array( 'data-wpcy-agent-relock' => '1' ),
			),
		);
		if ( ! $state['constant_locked'] ) {
			$actions[] = array(
				'label'   => __( '退出 Agent 模式', 'wp-china-yes' ),
				'type'    => 'button',
				'variant' => 'ghost',
				'size'    => 'sm',
				'attrs'   => array( 'data-wpcy-switch-mode' => UiMode::MODE_STANDARD ),
			);
		}
		\Wenpai_Admin_UI::next(
			array(
				'state'   => 'warn',
				'icon'    => 'tools',
				'title'   => sprintf(
					/* translators: %d: remaining unlock minutes */
					__( 'Agent 模式临时人工解锁生效中（剩余约 %d 分钟）', 'wp-china-yes' ),
					$mins
				),
				'desc'    => __( '解锁窗口到期后将自动恢复软锁定状态，所有手动修改均即时生效。', 'wp-china-yes' ),
				'attrs'   => array( 'data-wpcy-agent-lock-bar' => 'unlocked' ),
				'actions' => $actions,
			)
		);
	}

	/**
	 * Render the Overview `Agent 托管状态台` card when in Agent Mode.
	 *
	 * Detects WPMind & WPBee readiness (respecting OEM `hide_links`), shows registered
	 * WPCY Abilities count, and lists pending high-risk plans with approve/reject buttons.
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 */
	public static function render_agent_hub_card( array $settings ): void {
		$state = UiMode::resolve( $settings );
		if ( UiMode::MODE_AGENT !== $state['mode'] ) {
			return;
		}

		$hide_links    = $state['oem_hide_links'];
		$ability_count = AgentAbilities::registered_count();
		$pending_plans = AgentGovernance::list_pending_plans();

		$ability_ready = $ability_count > 0;

		\Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( 'Agent 托管状态台', 'wp-china-yes' ),
				'tile'              => false,
				'head_control_html' => \Wenpai_Admin_UI::pill_html(
					array(
						'text'  => $ability_ready
							? sprintf(
								/* translators: %d: registered abilities count */
								__( '已开放 %d 项能力', 'wp-china-yes' ),
								$ability_count
							)
							: __( '需 WP 7.0+', 'wp-china-yes' ),
						'state' => $ability_ready ? 'ok' : 'mute',
					)
				),
				'attrs'             => array(
					'id'                  => 'wpcy-pending-plans',
					'data-wpcy-agent-hub' => '1',
				),
			)
		);

		if ( ! $hide_links ) {
			self::render_agent_companion_row(
				'wpmind',
				'wpmind/wpmind.php',
				__( '文派心思 · 站内 AI 协同底座', 'wp-china-yes' ),
				__( '负责站内对话式配置、内容与 SEO 协同执行。', 'wp-china-yes' ),
				true,
				'https://wpcy.com/mind'
			);
			self::render_agent_companion_row(
				'wpbee',
				'wpbee/wpbee.php',
				__( '文派小蜜蜂（WPBee）· 站外 MCP 桥梁', 'wp-china-yes' ),
				__( '直连文派蜂巢并调度跨站集中巡检与技能编排。', 'wp-china-yes' ),
				false,
				'https://wpbee.com'
			);
		}

		\Wenpai_Admin_UI::row(
			array(
				'icon'  => 'sparkle',
				'state' => $ability_ready ? 'ok' : 'mute',
				'title' => __( 'WordPress 标准化能力接口', 'wp-china-yes' ),
				'desc'  => $ability_ready
					? __( '已向兼容 WordPress 7.0+ Abilities 的客户端开放只读画像、建议方案与受控变更接口，离线环境下只读诊断保持可用。', 'wp-china-yes' )
					: __( '当前 WordPress 环境尚未提供 Abilities 注册接口，升级至 WordPress 7.0+ 后自动开放标准化只读画像与受控变更能力。', 'wp-china-yes' ),
				'pill'  => array(
					'text'  => $ability_ready
						? sprintf(
							/* translators: %d: registered abilities count */
							__( '%d 项就绪', 'wp-china-yes' ),
							$ability_count
						)
						: __( '需 WP 7.0+', 'wp-china-yes' ),
					'state' => $ability_ready ? 'ok' : 'mute',
				),
			)
		);

		if ( array() === $pending_plans ) {
			\Wenpai_Admin_UI::row(
				array(
					'icon'  => 'check',
					'title' => __( '高风险变更待审批队列', 'wp-china-yes' ),
					'desc'  => __( '当前没有等待人工确认的高风险变更计划。', 'wp-china-yes' ),
					'pill'  => array(
						'text'  => __( '无待审项', 'wp-china-yes' ),
						'state' => 'mute',
					),
				)
			);
		} else {
			foreach ( $pending_plans as $plan ) {
				$plan_id = (string) ( $plan['plan_id'] ?? '' );
				$summary = (string) ( $plan['summary'] ?? __( '高风险变更计划', 'wp-china-yes' ) );
				$expires = (string) ( $plan['expires_at'] ?? '' );
				$ctl     = '<div class="wenpai-row wenpai-row--tight">'
					. \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '批准执行', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'primary',
							'size'    => 'sm',
							'attrs'   => array( 'data-wpcy-approve-plan' => $plan_id ),
						)
					)
					. \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '拒绝', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'ghost',
							'size'    => 'sm',
							'attrs'   => array( 'data-wpcy-reject-plan' => $plan_id ),
						)
					)
					. '</div>';

				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'warn',
						'state'        => 'warn',
						'title'        => $summary,
						'desc'         => sprintf(
							/* translators: 1: plan id, 2: expiry timestamp */
							__( '计划编号：%1$s · 截止确认时间：%2$s（5 分钟内有效）', 'wp-china-yes' ),
							$plan_id,
							$expires
						),
						'pill'         => array(
							'text'  => __( '待人工确认', 'wp-china-yes' ),
							'state' => 'warn',
						),
						'control_html' => $ctl,
						'attrs'        => array( 'data-wpcy-pending-plan' => $plan_id ),
					)
				);
			}
		}

		\Wenpai_Admin_UI::card_close();
	}
}
