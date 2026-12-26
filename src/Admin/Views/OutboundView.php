<?php
/**
 * Dedicated Outbound Governance screen (`?page=wpcy-features&module=outbound`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Config\Repository as ConfigRepository;
use WenPai\ChinaYes\Diagnostics\OutboundLayers;
use WenPai\ChinaYes\Privacy\DataResidency\DataResidencyModule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Site Blocklist, URL routing tester, and outbound rules log.
 */
final class OutboundView {

	/**
	 * Render Outbound Governance screen.
	 *
	 * @param bool $locked Whether subsite settings are locked.
	 */
	public static function render( bool $locked = false ): void {
		$dis_attr = $locked ? ' disabled' : '';

		\Wenpai_Admin_Shell::subpage_head(
			array(
				'title'      => __( '外链治理', 'wp-china-yes' ),
				'back_url'   => KitUi::page_url( 'wpcy-features' ),
				'back_label' => __( '返回功能列表', 'wp-china-yes' ),
				'lede'       => __( '按域名屏蔽慢请求，并实时检测外部网址连接策略。', 'wp-china-yes' ),
			)
		);

		echo '<div class="wenpai-stack" data-wpcy-screen="outbound">';

		$fetch_btn = ! $locked
			? \Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '拉取推荐清单', 'wp-china-yes' ),
					'type'    => 'button',
					'variant' => 'secondary',
					'size'    => 'sm',
					'attrs'   => array( 'data-wpcy-bl-fetch' => '1' ),
				)
			)
			: '';

		\Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '自定义外链拦截表', 'wp-china-yes' ),
				'tile'              => false,
				'head_control_html' => $fetch_btn,
			)
		);
		echo '<div data-wpcy-blocklist="1">';
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'map',
				'title'        => __( '启用自定义外链拦截表', 'wp-china-yes' ),
				'tip'          => __( '阻断命中列表的外部慢速请求（最多 20 条）；系统必要更新与核心服务域名不受此影响。', 'wp-china-yes' ),
				'control_html' => KitUi::switch_control( 'bl_enabled', false, $locked, array( 'data-wpcy-bl-enabled' => '1' ) ),
			)
		);
		echo '<div class="wpcy-inline-bar wpcy-inline-bar--spaced">';
		echo '<input type="text" data-wpcy-bl-host="1" placeholder="' . esc_attr__( '输入域名，例如 stats.wp.com', 'wp-china-yes' ) . '"' . $dis_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute string.
		echo '<select data-wpcy-bl-match="1"' . $dis_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute string.
		echo '<option value="exact">' . esc_html__( '精确匹配', 'wp-china-yes' ) . '</option>';
		echo '<option value="suffix">' . esc_html__( '含子域名', 'wp-china-yes' ) . '</option>';
		echo '</select>';
		echo '<input type="text" data-wpcy-bl-note="1" aria-label="' . esc_attr__( '备注说明', 'wp-china-yes' ) . '" placeholder="' . esc_attr__( '备注说明（选填）', 'wp-china-yes' ) . '"' . $dis_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static attribute string.
		$add_btn = \Wenpai_Admin_UI::button_html(
			array(
				'label'    => __( '添加域名', 'wp-china-yes' ),
				'type'     => 'button',
				'variant'  => 'primary',
				'disabled' => $locked,
				'attrs'    => array( 'data-wpcy-bl-add' => '1' ),
			)
		);
		echo $add_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit button helper escapes output.
		echo '</div>';
		if ( ! $locked ) {
			echo '<div class="wpcy-chips">';
			echo '<span>' . esc_html__( '常见慢源快填：', 'wp-china-yes' ) . '</span>';
			echo '<button type="button" class="wpcy-chip" data-wpcy-bl-preset="stats.wp.com" data-wpcy-bl-preset-note="' . esc_attr__( 'WP.com 统计连接', 'wp-china-yes' ) . '">stats.wp.com</button>';
			echo '<button type="button" class="wpcy-chip" data-wpcy-bl-preset="pixel.wp.com" data-wpcy-bl-preset-note="' . esc_attr__( 'WP.com 像素连接', 'wp-china-yes' ) . '">pixel.wp.com</button>';
			echo '<button type="button" class="wpcy-chip" data-wpcy-bl-preset="jetpack.wordpress.com" data-wpcy-bl-preset-note="' . esc_attr__( 'Jetpack 远程连接', 'wp-china-yes' ) . '">jetpack.wordpress.com</button>';
			echo '</div>';
			echo '<div data-wpcy-bl-presets-panel="1" hidden></div>';
		}
		echo '<ul class="wpcy-host-list" data-wpcy-bl-list="1"></ul>';
		echo '</div>';
		\Wenpai_Admin_UI::card_close();

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '出站网址策略检测', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		echo '<div data-wpcy-url-tester="1">';
		echo '<div class="wpcy-inline-bar">';
		echo '<input type="url" data-wpcy-url-input="1" placeholder="https://api.wordpress.org/core/version-check/1.7/" aria-label="' . esc_attr__( '待检测网址', 'wp-china-yes' ) . '">';
		$test_btn = \Wenpai_Admin_UI::button_html(
			array(
				'label'   => __( '检测策略', 'wp-china-yes' ),
				'type'    => 'button',
				'variant' => 'secondary',
				'attrs'   => array( 'data-wpcy-url-submit' => '1' ),
			)
		);
		echo $test_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- kit button helper escapes output.
		echo '</div>';
		echo '<div class="wpcy-chips">';
		echo '<span>' . esc_html__( '示例网址：', 'wp-china-yes' ) . '</span>';
		echo '<button type="button" class="wpcy-chip" data-wpcy-url-sample="https://api.wordpress.org/core/version-check/1.7/">api.wordpress.org</button>';
		echo '<button type="button" class="wpcy-chip" data-wpcy-url-sample="https://fonts.googleapis.com/css2?family=Inter">fonts.googleapis.com</button>';
		echo '<button type="button" class="wpcy-chip" data-wpcy-url-sample="https://stats.wp.com/e-2026.js">stats.wp.com</button>';
		echo '</div>';
		echo '<div class="wpcy-test-result" data-wpcy-url-output="1" hidden></div>';
		echo '</div>';
		\Wenpai_Admin_UI::card_close();

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '保护规则', 'wp-china-yes' ),
				'tile'  => false,
			)
		);
		\Wenpai_Admin_UI::status_list(
			array(
				'compact' => true,
				'attrs'   => array( 'data-wpcy-outbound-layers' => '1' ),
				'items'   => self::layer_items(),
			)
		);
		\Wenpai_Admin_UI::card_close();

		\Wenpai_Admin_UI::disclosure(
			array(
				'icon'      => 'info',
				'title'     => __( '近期外部连接记录', 'wp-china-yes' ),
				'meta'      => __( '仅记录主机名与频次', 'wp-china-yes' ),
				'body_html' => '<div data-wpcy-outbound-log="1">' . self::initial_log_html() . '</div>',
			)
		);

		echo '</div>';
	}

	/**
	 * Build initial server-rendered rows for the Protection Rules card from local ruleset data.
	 *
	 * Avoids leaving the card stuck on a loading placeholder before REST hydration completes.
	 *
	 * @return list<array<string, string>>
	 */
	private static function layer_items(): array {
		$snap = array();
		if ( function_exists( 'get_option' ) ) {
			try {
				$layers = new OutboundLayers( new ConfigRepository() );
				$snap   = $layers->snapshot();
			} catch ( \Throwable $e ) {
				$snap = array();
			}
		}

		$l0_hosts    = isset( $snap['l0']['hosts'] ) && is_array( $snap['l0']['hosts'] ) ? $snap['l0']['hosts'] : array();
		$l0_count    = count( $l0_hosts );
		$l1_num      = isset( $snap['l1']['ruleset_version'] ) ? (int) $snap['l1']['ruleset_version'] : 0;
		$l1_ver      = $l1_num > 0
			? sprintf( /* translators: %d: ruleset version number */ __( '内置 v%d', 'wp-china-yes' ), $l1_num )
			: __( '内置默认版', 'wp-china-yes' );
		$noise_on    = ! empty( $snap['noise_block']['enabled'] );
		$noise_hosts = isset( $snap['noise_block']['hosts'] ) && is_array( $snap['noise_block']['hosts'] ) ? $snap['noise_block']['hosts'] : array();
		$noise_count = count( $noise_hosts );

		if ( $noise_count > 0 ) {
			$noise_item = array(
				'label'       => __( '已知后台慢源过滤', 'wp-china-yes' ),
				'value'       => sprintf( /* translators: %d: host count */ __( '%d 个常见慢源域名', 'wp-china-yes' ), $noise_count ),
				'state'       => $noise_on ? 'ok' : '',
				'state_label' => $noise_on ? __( '已开启', 'wp-china-yes' ) : __( '未开启', 'wp-china-yes' ),
			);
		} else {
			$noise_item = array(
				'label'       => __( '已知后台慢源过滤', 'wp-china-yes' ),
				'value'       => __( '待云端签名规则下发', 'wp-china-yes' ),
				'state'       => '',
				'state_label' => __( '未配置规则', 'wp-china-yes' ),
			);
		}

		return array(
			array(
				'label'       => __( '核心业务保护白名单', 'wp-china-yes' ),
				'value'       => sprintf( /* translators: %d: host count */ __( '%d 个核心业务域名', 'wp-china-yes' ), $l0_count ),
				'state'       => 'ok',
				'state_label' => __( '始终放行', 'wp-china-yes' ),
			),
			array(
				'label'       => __( '内置连接治理规则', 'wp-china-yes' ),
				'value'       => $l1_ver,
				'state'       => 'ok',
				'state_label' => __( '已生效', 'wp-china-yes' ),
			),
			$noise_item,
		);
	}

	/**
	 * Render initial local B-tier outbound log HTML so the disclosure never stalls on a placeholder.
	 */
	private static function initial_log_html(): string {
		$rows = array();
		if ( function_exists( 'get_option' ) ) {
			try {
				$module = new DataResidencyModule();
				$rows   = array_values( $module->log() );
			} catch ( \Throwable $e ) {
				$rows = array();
			}
		}

		if ( array() === $rows ) {
			return '<p class="meta">' . esc_html__( '近期没有触发记录的外部请求，产生外部连接时会自动汇总在此。', 'wp-china-yes' ) . '</p>';
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				$by_seen = strcmp( $b['last_seen'], $a['last_seen'] );
				if ( 0 !== $by_seen ) {
					return $by_seen;
				}
				return strcmp( $a['host'], $b['host'] );
			}
		);

		$rows = array_slice( $rows, 0, 10 );
		$html = '<ul class="wpcy-host-list">';
		foreach ( $rows as $row ) {
			$host       = $row['host'];
			$count      = $row['count'];
			$data_class = $row['data_class'];
			$last_seen  = $row['last_seen'];
			$note       = $data_class . ( '' !== $last_seen ? ' · ' . $last_seen : '' );
			$pill       = \Wenpai_Admin_UI::pill_html(
				array(
					'text'  => sprintf( /* translators: %d: hit count */ __( '%d 次', 'wp-china-yes' ), $count ),
					'state' => 'mute',
				)
			);
			$html      .= '<li class="wpcy-host-item">'
				. '<span class="wpcy-host-item__main"><code>' . esc_html( $host ) . '</code>'
				. $pill . '</span>'
				. '<span class="wpcy-host-item__note">' . esc_html( $note ) . '</span>'
				. '</li>';
		}
		$html .= '</ul>';

		return $html;
	}
}
