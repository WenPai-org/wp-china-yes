<?php
/**
 * Built-in Help & Privacy screen (`?page=wpcy&view=help`) with D-54 usage statistics card.
 *
 * Extracted as a dedicated view module to keep every view file strictly <= 500 lines.
 *
 * @package WenPai\ChinaYes\Admin\Views
 * @since   3.9.3
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;


if ( ! defined( ABSPATH ) ) {
	exit;
}

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Core\SuiteTelemetry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the D-54 Help screen with diagnostics summary and voluntary UsageBeacon toggle.
 */
final class HelpView {

	/**
	 * Built-in Help screen (`?page=wpcy&view=help`).
	 *
	 * @param array<string, mixed> $links    External links.
	 * @param array<string, mixed> $settings Optional settings snapshot.
	 * @param string               $version  Optional plugin version string.
	 * @return void
	 */
	public static function render( array $links, array $settings = array(), string $version = '4.0.0' ): void {
		$support_url   = ! empty( $links['help'] ) ? (string) $links['help'] : 'https://wpcy.com/go/support';
		$doc_url       = ! empty( $links['docs'] ) ? (string) $links['docs'] : 'https://wpcy.com/document';
		$wl            = WhiteLabel::resolve( $settings );
		$conn          = isset( $settings['connectivity'] ) && is_array( $settings['connectivity'] ) ? $settings['connectivity'] : array();
		$mirror        = KitUi::conn_mirror( $conn );
		$scope         = KitUi::conn_scope( $settings, $conn );
		$avatar        = (string) ( $conn['avatar'] ?? 'cravatar_cn' );
		$profile_label = KitUi::profile_label( (string) ( $settings['profile'] ?? 'domestic' ) );

		$wp_ver = '未知';
		if ( isset( $GLOBALS['wp_version'] ) && is_string( $GLOBALS['wp_version'] ) && '' !== $GLOBALS['wp_version'] ) {
			$wp_ver = $GLOBALS['wp_version'];
		} elseif ( function_exists( 'get_bloginfo' ) ) {
			$candidate_ver = (string) get_bloginfo( 'version' );
			if ( '' !== $candidate_ver && 0 !== strpos( $candidate_ver, 'http' ) ) {
				$wp_ver = $candidate_ver;
			}
		}

		$channel_parts = array(
			'off' === $mirror ? __( 'WP.org 直连', 'wp-china-yes' ) : __( 'WP.org 镜像', 'wp-china-yes' ),
			'off' === $scope ? __( 'adminCDN 未开启', 'wp-china-yes' ) : 'adminCDN',
			'off' === $avatar ? __( 'Cravatar 未开启', 'wp-china-yes' ) : 'Cravatar',
		);
		$channels_text = implode( ' · ', $channel_parts );
		$env_runtime   = sprintf( 'WP %s / PHP %s', $wp_ver, PHP_VERSION );
		$diag_items    = array(
			array(
				'label' => __( '当前版本', 'wp-china-yes' ),
				'value' => $version,
			),
			array(
				'label' => 'WordPress / PHP',
				'value' => $env_runtime,
			),
			array(
				'label' => __( '站点场景', 'wp-china-yes' ),
				'value' => $profile_label,
			),
			array(
				'label' => __( '核心通道', 'wp-china-yes' ),
				'value' => $channels_text,
			),
		);
		$copy_lines    = array(
			'Plugin: WPCY ' . $version,
			'Runtime: ' . $env_runtime,
			'Profile: ' . $profile_label,
			'Channels: ' . $channels_text,
		);
		$raw_entries   = class_exists( '\Wenpai_Admin_UI', false )
			? \Wenpai_Admin_UI::site_diagnostics_collect()
			: array();
		$companions    = array();
		foreach ( $raw_entries as $entry ) {
			if ( 'wp-china-yes' === $entry['slug'] || 'wpcy' === $entry['slug'] ) {
				continue;
			}
			$companions[] = $entry;
			$diag_items[] = array(
				'label' => $entry['label'],
				'value' => '' !== $entry['summary']
					? ( '' !== $entry['version'] ? sprintf( '%s · %s', $entry['version'], $entry['summary'] ) : $entry['summary'] )
					: $entry['version'],
			);
			$copy_lines[] = sprintf(
				'%s: %s%s',
				$entry['plugin_name'],
				$entry['version'],
				'' !== $entry['summary'] ? ' (' . $entry['summary'] . ')' : ''
			);
		}
		$copy_text = implode( "\n", $copy_lines );
		$diag_meta = count( $companions ) > 0
			? sprintf(
				/* translators: 1: WPCY version, 2: PHP version, 3: companion WenPai plugin count */
				__( 'WPCY %1$s · PHP %2$s · 含 %3$d 款文派插件', 'wp-china-yes' ),
				$version,
				PHP_VERSION,
				count( $companions )
			)
			: sprintf( 'WPCY %s · PHP %s', $version, PHP_VERSION );

		\Wenpai_Admin_Shell::page_head(
			__( '帮助与支持', 'wp-china-yes' ),
			'',
			\Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '打开诊断', 'wp-china-yes' ),
					'href'    => KitUi::page_url( 'wpcy-diagnose' ),
					'variant' => 'secondary',
				)
			)
		);

		\Wenpai_Admin_UI::help_page(
			array(
				'slug'             => 'wp-china-yes',
				'whitelabel'       => ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] ),
				'quick_links'      => array(
					array(
						'icon'  => 'settings',
						'title' => __( '基础设置', 'wp-china-yes' ),
						'desc'  => __( '站点场景与核心加速通道配置', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-connect' ),
					),
					array(
						'icon'  => 'tools',
						'title' => __( '诊断与体检', 'wp-china-yes' ),
						'desc'  => __( '国内化评分与双向连通性测速', 'wp-china-yes' ),
						'href'  => KitUi::page_url( 'wpcy-diagnose' ),
					),
					array(
						'icon'     => 'external',
						'title'    => __( '使用文档', 'wp-china-yes' ),
						'desc'     => __( '查阅配置说明与常见问题解答', 'wp-china-yes' ),
						'href'     => $doc_url,
						'target'   => '_blank',
						'official' => true,
					),
				),
				'groups'           => array(
					array(
						'title' => __( '站点场景与自动回退', 'wp-china-yes' ),
						'icon'  => 'cloud',
						'desc'  => __( '如何按服务器与访客位置选择场景，以及镜像异常时的保护机制。', 'wp-china-yes' ),
						'open'  => true,
						'steps' => array(
							array(
								'title' => __( '国内站、跨境站与混合站该如何选择？', 'wp-china-yes' ),
								'body'  => __( '服务器和主要访客都在中国大陆时选「国内站」，前后台均走国内高速节点；面向海外买家的外贸或出海站点选「跨境站」，前台保持原始海外连接以确保支付与物流顺畅，仅加速国内运营团队使用的后台；国内外访客兼顾的站点选「混合站」，可按需在高级线路里分别设定。', 'wp-china-yes' ),
							),
							array(
								'title' => __( '国内镜像临时波动时会阻碍插件或系统更新吗？', 'wp-china-yes' ),
								'body'  => __( '不会。文派叶子内置连通性健康巡检，一旦检测到镜像响应超时或异常，会自动将下载请求回退至 WordPress.org 官方源，并在概览页运行记录中留存说明。', 'wp-china-yes' ),
							),
						),
					),
					array(
						'title' => __( '「功能」与「服务」的分工', 'wp-china-yes' ),
						'icon'  => 'sparkle',
						'desc'  => __( '文派叶子内置能力与文派生态独立插件如何协同工作。', 'wp-china-yes' ),
						'open'  => false,
						'steps' => array(
							array(
								'title' => __( '「功能」与「服务」两个页面有什么区别？', 'wp-china-yes' ),
								'body'  => __( '「功能」汇聚文派叶子自身携带的本地治理模块（前后台语言分离、后台减噪、资讯与公告源、外链治理与全套白标）；「服务」负责管理云端加速通道，并与文派智储、文派心思、文派别名、文派头像、文派字库等独立插件联动。', 'wp-china-yes' ),
							),
							array(
								'title' => __( '安装独立插件后会与文派叶子的基础加速冲突吗？', 'wp-china-yes' ),
								'body'  => __( '不会。文派叶子提供底层网络通道与连通性检测，启用对应独立插件后，「服务」页会自动将其置顶显示为「已接管」，由独立插件接手细粒度业务配置。', 'wp-china-yes' ),
							),
						),
					),
					array(
						'title' => __( '全套白标与交付锁定', 'wp-china-yes' ),
						'icon'  => 'settings',
						'desc'  => __( '如何为客户站点统一替换品牌名称并锁定后台配置。', 'wp-china-yes' ),
						'open'  => false,
						'steps' => array(
							array(
								'title' => __( '全套白标会修改插件源码或影响后续升级吗？', 'wp-china-yes' ),
								'body'  => __( '不会。全套白标通过统一的显示接口替换全站文派系列插件的品牌名、帮助链接、文档链接与插件列表署名，插件目录名与在线更新通道保持完好；交付客户站时还可在 wp-config.php 中定义 WPCY_WHITELABEL 常量固定配置。', 'wp-china-yes' ),
							),
						),
					),
				),
				'links'            => array(
					array(
						'label'    => __( '技术支持与问题反馈', 'wp-china-yes' ),
						'href'     => $support_url,
						'official' => true,
					),
				),
				'diagnostics'      => array(
					'title'     => __( '环境与支持信息', 'wp-china-yes' ),
					'meta'      => $diag_meta,
					'items'     => $diag_items,
					'copy_text' => $copy_text,
					'note'      => __( '提交支持工单时可复制附带，不含站点密钥。', 'wp-china-yes' ),
				),
				'telemetry_opt_in' => SuiteTelemetry::help_page_config( $settings ),
			)
		);
	}
}
