<?php
/**
 * Read-only slow-resource ruleset diagnostics summary.
 *
 * Strictly zero outbound HTTP: reads cached ruleset state and exposes an
 * optional external link auditor entry for site owners.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

use WenPai\ChinaYes\Connectivity\PublicAssets\SlowResourceRuleset;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds deterministic read-only slow-resource ruleset diagnostics.
 */
final class SlowResourceAudit {

	public const AUDITOR_URL = 'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource';

	/**
	 * Summarize current slow-resource ruleset state without triggering network I/O.
	 *
	 * @param SlowResourceRuleset|null $ruleset Optional ruleset instance for testing.
	 * @param int|null                 $now     Optional epoch override.
	 * @return array<string, mixed>
	 */
	public static function summarize( ?SlowResourceRuleset $ruleset = null, ?int $now = null ): array {
		$instance = null !== $ruleset ? $ruleset : new SlowResourceRuleset();
		$st       = $instance->get_status( $now );
		$is_cloud = 'cloud_signed' === $st['source'];
		$version  = (int) $st['version'];
		$count    = (int) $st['rule_count'];

		$pill = $is_cloud
			? sprintf(
				/* translators: %d: ruleset version */
				function_exists( '__' ) ? __( '云端签名 v%d', 'wp-china-yes' ) : '云端签名 v%d',
				$version
			)
			: ( function_exists( '__' ) ? __( '内置静态基线', 'wp-china-yes' ) : '内置静态基线' );

		$detail = $is_cloud
			? sprintf(
				/* translators: 1: ruleset version, 2: rule count */
				function_exists( '__' ) ? __( '已启用云端签名慢资源规则 v%1$d（共 %2$d 条域名规则），可按需前往外链体检工具查看详细分析。', 'wp-china-yes' ) : '已启用云端签名慢资源规则 v%1$d（共 %2$d 条域名规则），可按需前往外链体检工具查看详细分析。',
				$version,
				$count
			)
			: sprintf(
				/* translators: %d: rule count */
				function_exists( '__' ) ? __( '当前使用内置静态基线（共 %d 条公共域名规则），无需授权即可运行，可按需使用外链体检工具排查慢资源。', 'wp-china-yes' ) : '当前使用内置静态基线（共 %d 条公共域名规则），无需授权即可运行，可按需使用外链体检工具排查慢资源。',
				$count
			);

		return array(
			'id'          => 'slow_resource_ruleset',
			'label'       => function_exists( '__' ) ? __( 'adminCDN 智能慢资源识别', 'wp-china-yes' ) : 'adminCDN 智能慢资源识别',
			'icon'        => 'link',
			'status'      => $is_cloud ? 'ok' : 'mute',
			'pill'        => $pill,
			'detail'      => $detail,
			'source'      => (string) $st['source'],
			'version'     => $version,
			'rule_count'  => $count,
			'auditor_url' => OnlineToolLinks::link_auditor_url(),
			'fixable'     => false,
			'weight'      => 0,
		);
	}
}
