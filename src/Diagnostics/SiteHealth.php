<?php
/**
 * Site Health debug section for connection checks. No credentials.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the 文派叶子 debug_information section.
 */
final class SiteHealth {

	/**
	 * Section key in Site Health info.
	 *
	 * @since 4.0.0
	 */
	public const SECTION = 'wp-china-yes';

	/**
	 * Result source.
	 *
	 * @var Checker
	 */
	private $checker;

	/**
	 * Constructor. Does not register hooks.
	 *
	 * @since 4.0.0
	 *
	 * @param Checker $checker Result source.
	 */
	public function __construct( Checker $checker ) {
		$this->checker = $checker;
	}

	/**
	 * Hook debug_information.
	 *
	 * @since 4.0.0
	 */
	public function register(): void {
		add_filter( 'debug_information', array( $this, 'add_debug_info' ) );
	}

	/**
	 * Append the 文派叶子 connection-status section.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $info Site Health info tree.
	 * @return mixed
	 */
	public function add_debug_info( $info ) {
		if ( ! is_array( $info ) ) {
			$info = array();
		}

		$fields = array();
		foreach ( $this->checker->latest() as $row ) {
			$label = (string) $row['target'];
			$parts = array( (string) $row['result'] );
			if ( null !== $row['latency_ms'] ) {
				$parts[] = (string) (int) $row['latency_ms'] . ' ms';
			}
			$parts[] = (string) $row['checked_at'];
			if ( null !== $row['suggestion'] && '' !== $row['suggestion'] ) {
				$parts[] = (string) $row['suggestion'];
			}

			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => implode( ' · ', $parts ),
				'debug' => $row,
			);
		}

		$scan                 = ConflictDetector::scan();
		$fields['suite_scan'] = array(
			'label' => __( '组件互联与冲突检测', 'wp-china-yes' ),
			'value' => sprintf(
				/* translators: 1: active WenPai companion count, 2: detected third-party conflict count */
				__( '已协同组件 %1$d 项 · 同类冲突 %2$d 项', 'wp-china-yes' ),
				count( $scan['synergies'] ),
				count( $scan['conflicts'] )
			),
			'debug' => $scan,
		);

		$settings              = function_exists( 'get_option' ) ? ( new Repository() )->all() : array();
		$info[ self::SECTION ] = array(
			'label'       => WhiteLabel::brand_name( $settings ),
			'description' => __( '连接检查：目标、结果、延迟、最近检查时间。', 'wp-china-yes' ),
			'fields'      => $fields,
		);

		return $info;
	}
}
