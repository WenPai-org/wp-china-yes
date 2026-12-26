<?php
/**
 * Extracted mode selector, Diagnose tools, and companion readiness helpers for AgentViewHelpers.
 *
 * @package WenPai\ChinaYes\Admin\Views
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Agent\AgentAuditLog;
use WenPai\ChinaYes\Agent\AgentGovernance;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AgentViewHelpersToolsTrait {

	/**
	 * Render the single-choice Operating Mode selector row (`标准模式` / `极简模式` / `Agent 模式`).
	 *
	 * Used in `设置 -> 后台界面与菜单` and `配置向导` Step 1.
	 *
	 * @param array<string, mixed> $settings   Settings snapshot.
	 * @param bool                 $locked     Whether controls are locked.
	 * @param bool                 $for_wizard True when rendered inside the onboarding wizard form.
	 */
	public static function render_mode_selector_row( array $settings, bool $locked, bool $for_wizard = false ): void {
		$state    = UiMode::resolve( $settings );
		$disabled = $locked || $state['constant_locked'];
		$attrs    = $for_wizard
			? array( 'data-wpcy-wizard-ui-mode' => '1' )
			: array( 'data-wpcy-ui-mode' => '1' );

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'settings',
				'title'        => __( '界面运行模式', 'wp-china-yes' ),
				'tip'          => __( '标准模式显示完整 6 个页面；极简模式仅保留概览、设置与诊断；Agent 模式开启托管状态台并对人工配置启用软锁定。', 'wp-china-yes' ),
				'control_html' => \Wenpai_Admin_UI::seg_radio_html(
					array(
						'name'     => 'admin_ui_mode',
						'value'    => $state['mode'],
						'label'    => __( '界面运行模式', 'wp-china-yes' ),
						'disabled' => $disabled,
						'items'    => array(
							UiMode::MODE_STANDARD => __( '标准模式', 'wp-china-yes' ),
							UiMode::MODE_MINIMAL  => __( '极简模式', 'wp-china-yes' ),
							UiMode::MODE_AGENT    => __( 'Agent 模式', 'wp-china-yes' ),
						),
						'attrs'    => $attrs,
					)
				),
			)
		);
	}

	/**
	 * Render Snapshot Rollback & Audit Log Export card inside Diagnose -> Tools.
	 *
	 * Shown only when Agent mode is active or at least one snapshot / audit log entry exists.
	 *
	 * @param bool                 $locked   Whether write controls are locked.
	 * @param array<string, mixed> $settings Optional settings snapshot.
	 */
	public static function render_diagnose_agent_tools( bool $locked, array $settings = array() ): void {
		$snapshots   = AgentGovernance::list_snapshots();
		$audit_count = count( AgentAuditLog::all() );
		if ( ! UiMode::is_agent( $settings ) && array() === $snapshots && 0 === $audit_count ) {
			return;
		}

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( 'Agent 快照回滚与审计导出', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array( 'data-wpcy-agent-tools-card' => '1' ),
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'download',
				'title'        => __( '导出 Agent 审计日志', 'wp-china-yes' ),
				'tip'          => __( '导出最近最多 100 条 Agent 建议、变更、审批与回滚记录，自动排除所有密钥与敏感凭据，可用于排错或客户交付凭证。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => sprintf(
						/* translators: %d: audit log count */
						__( '共 %d 条记录', 'wp-china-yes' ),
						$audit_count
					),
					'state' => $audit_count > 0 ? 'ok' : 'mute',
				),
				'control_html' => '<div class="wenpai-row wenpai-row--tight">'
					. \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '导出 Markdown', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'secondary',
							'size'    => 'sm',
							'attrs'   => array( 'data-wpcy-export-audit' => 'markdown' ),
						)
					)
					. \Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '导出 JSON', 'wp-china-yes' ),
							'type'    => 'button',
							'variant' => 'ghost',
							'size'    => 'sm',
							'attrs'   => array( 'data-wpcy-export-audit' => 'json' ),
						)
					)
					. '</div>',
			)
		);

		if ( array() === $snapshots ) {
			\Wenpai_Admin_UI::row(
				array(
					'icon'  => 'refresh',
					'title' => __( '变更前配置快照（最多保留 5 次）', 'wp-china-yes' ),
					'tip'   => __( '每次通过智能体变更配置前都会自动留存一份完整快照，便于随时回滚。', 'wp-china-yes' ),
					'pill'  => array(
						'text'  => __( '尚无快照', 'wp-china-yes' ),
						'state' => 'mute',
					),
				)
			);
		} else {
			foreach ( $snapshots as $snap ) {
				$snap_id    = (string) ( $snap['id'] ?? '' );
				$created_at = (string) ( $snap['created_at'] ?? '' );
				$reason     = (string) ( $snap['reason'] ?? __( '配置变更前快照', 'wp-china-yes' ) );

				\Wenpai_Admin_UI::row(
					array(
						'icon'         => 'refresh',
						'title'        => $reason,
						'desc'         => sprintf(
							/* translators: 1: snapshot id, 2: timestamp */
							__( '快照编号：%1$s · 创建时间：%2$s', 'wp-china-yes' ),
							$snap_id,
							$created_at
						),
						'control_html' => \Wenpai_Admin_UI::button_html(
							array(
								'label'    => __( '恢复此快照', 'wp-china-yes' ),
								'type'     => 'button',
								'variant'  => 'secondary',
								'size'     => 'sm',
								'disabled' => $locked,
								'attrs'    => array(
									'data-wpcy-rollback-snapshot' => $snap_id,
									'data-wenpai-confirm' => __( '恢复此快照将覆盖当前的加速与后台配置。确定回滚到该快照吗？', 'wp-china-yes' ),
									'data-wenpai-confirm-title' => __( '恢复配置快照', 'wp-china-yes' ),
									'data-wenpai-confirm-ok' => __( '确认恢复', 'wp-china-yes' ),
									'data-wenpai-confirm-danger' => '1',
								),
							)
						),
						'attrs'        => array( 'data-wpcy-snapshot-row' => $snap_id ),
					)
				);
			}
		}

		\Wenpai_Admin_UI::card_close();
	}

	/**
	 * Render one companion readiness row (WPMind / WPBee) inside the Agent Hub card.
	 *
	 * @param string $slug        Companion directory slug.
	 * @param string $plugin_file Relative plugin basename.
	 * @param string $title       Row title.
	 * @param string $desc        Row description.
	 * @param bool   $installable Whether one-click install is supported.
	 * @param string $url         Official homepage fallback URL.
	 */
	private static function render_agent_companion_row(
		string $slug,
		string $plugin_file,
		string $title,
		string $desc,
		bool $installable,
		string $url
	): void {
		$active    = ConflictDetector::is_companion_active( $slug );
		$pstate    = ServiceCatalog::detect_companion_plugin( $plugin_file, $slug );
		$brand_svg = BrandIcons::ui_svg( $slug, 'wpcy-brand-svg wpcy-brand-svg--row' );

		if ( $active ) {
			$ctl  = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '打开设置', 'wp-china-yes' ),
					'href'    => ConflictDetector::resolve_companion_admin_url( $slug, $plugin_file ),
					'variant' => 'ghost',
					'size'    => 'sm',
				)
			);
			$pill = array(
				'text'  => __( '已就绪', 'wp-china-yes' ),
				'state' => 'ok',
			);
		} elseif ( $pstate['installed'] || $installable ) {
			$ctl  = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => $pstate['installed'] ? __( '启用插件', 'wp-china-yes' ) : __( '安装插件', 'wp-china-yes' ),
					'type'    => 'button',
					'variant' => 'secondary',
					'size'    => 'sm',
					'attrs'   => array(
						'data-wpcy-provision-slug' => $slug,
						'data-wpcy-provision-name' => $title,
						'data-wpcy-suite-state'    => $pstate['installed'] ? 'installed' : 'missing',
					),
				)
			);
			$pill = array(
				'text'  => $pstate['installed'] ? __( '已安装待启用', 'wp-china-yes' ) : __( '未安装', 'wp-china-yes' ),
				'state' => 'mute',
			);
		} else {
			$ctl  = \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '获取插件 ↗', 'wp-china-yes' ),
					'href'    => $url,
					'target'  => '_blank',
					'variant' => 'secondary',
					'size'    => 'sm',
				)
			);
			$pill = array(
				'text'  => __( '未安装', 'wp-china-yes' ),
				'state' => 'mute',
			);
		}

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'plug',
				'icon_html'    => $brand_svg,
				'state'        => $active ? 'ok' : '',
				'title'        => $title,
				'desc'         => $desc,
				'pill'         => $pill,
				'control_html' => $ctl,
				'attrs'        => array( 'data-wpcy-agent-base' => $slug ),
			)
		);
	}
}
