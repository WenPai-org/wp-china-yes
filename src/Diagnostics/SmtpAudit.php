<?php
/**
 * Read-only transactional mail (SMTP) readiness audit for the Diagnose screen.
 *
 * Strictly zero outbound HTTP: checks active SMTP plugins, known constants,
 * custom `phpmailer_init` hooks, and the `wpcy_smtp_configured` filter.
 * Respects OEM white-label mode by suppressing third-party brand guidance.
 *
 * @package WenPai\ChinaYes\Diagnostics
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

use WenPai\ChinaYes\Admin\Views\KitUi;
use WenPai\ChinaYes\Admin\WhiteLabel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates whether the site has a dedicated transactional SMTP delivery channel configured.
 */
final class SmtpAudit {

	/**
	 * Recognized SMTP / transactional mail plugin directory slugs.
	 *
	 * @var list<string>
	 */
	public const SMTP_PLUGINS = array(
		'feimail-smtp',
		'wp-mail-smtp',
		'fluent-smtp',
		'post-smtp',
		'easy-wp-smtp',
		'wp-smtp',
		'smtp-mailer',
		'suremails',
		'mailgun',
		'sendgrid-email-delivery-simplified',
		'amazon-ses',
	);

	/**
	 * Evaluate SMTP readiness without any network I/O.
	 *
	 * @param array<string, mixed> $settings     Effective settings snapshot.
	 * @param list<string>|null    $active_files Optional explicit active plugin basenames (for tests).
	 * @return array{
	 *     id: string,
	 *     label: string,
	 *     icon: string,
	 *     configured: bool,
	 *     feimail_active: bool,
	 *     plugin: string,
	 *     severity: string,
	 *     status: string,
	 *     pill: string,
	 *     detail: string,
	 *     action_label: string,
	 *     action_url: string,
	 *     fixable: bool,
	 *     weight: int
	 * }
	 */
	public static function evaluate( array $settings = array(), ?array $active_files = null ): array {
		$active_slugs   = ConflictDetector::get_active_plugin_slugs( $active_files );
		$feimail_active = isset( $active_slugs['feimail-smtp'] )
			|| ( null === $active_files && defined( 'FEIMAIL_VERSION' ) );

		$matched_plugin = $feimail_active ? 'feimail-smtp' : '';
		if ( '' === $matched_plugin ) {
			foreach ( self::SMTP_PLUGINS as $slug ) {
				if ( isset( $active_slugs[ $slug ] ) ) {
					$matched_plugin = $slug;
					break;
				}
			}
		}

		$const_configured = null === $active_files && (
			defined( 'FEIMAIL_VERSION' )
			|| ( defined( 'WPCY_SMTP_CONFIGURED' ) && (bool) constant( 'WPCY_SMTP_CONFIGURED' ) )
		);
		$hook_configured  = function_exists( 'has_action' ) && false !== has_action( 'phpmailer_init' );
		$configured       = $feimail_active || '' !== $matched_plugin || $const_configured || $hook_configured;

		if ( function_exists( 'apply_filters' ) ) {
			$configured = (bool) apply_filters( 'wpcy_smtp_configured', $configured, $matched_plugin );
		}

		$wl         = WhiteLabel::resolve( $settings );
		$is_oem     = ! empty( $wl['enabled'] );
		$hide_brand = $is_oem || ! empty( $wl['hide_links'] );
		$label      = function_exists( '__' ) ? __( '事务邮件发信通道', 'wp-china-yes' ) : '事务邮件发信通道';

		if ( $configured ) {
			if ( $is_oem ) {
				$pill   = function_exists( '__' ) ? __( '已配置', 'wp-china-yes' ) : '已配置';
				$detail = function_exists( '__' )
					? __( '已配置独立 SMTP 发信通道，注册、找回密码与订单通知到达率更有保障。', 'wp-china-yes' )
					: '已配置独立 SMTP 发信通道，注册、找回密码与订单通知到达率更有保障。';
			} elseif ( $feimail_active ) {
				$pill   = function_exists( '__' ) ? __( '已由菲邮接管', 'wp-china-yes' ) : '已由菲邮接管';
				$detail = function_exists( '__' )
					? __( '事务邮件已由菲邮 SMTP 接管发送，可保障注册、找回密码与订单通知送达率。', 'wp-china-yes' )
					: '事务邮件已由菲邮 SMTP 接管发送，可保障注册、找回密码与订单通知送达率。';
			} else {
				$pill   = function_exists( '__' ) ? __( '已配置 SMTP', 'wp-china-yes' ) : '已配置 SMTP';
				$detail = function_exists( '__' )
					? __( '已检测到独立 SMTP 发信配置，注册、找回密码与订单通知将通过 SMTP 发送。', 'wp-china-yes' )
					: '已检测到独立 SMTP 发信配置，注册、找回密码与订单通知将通过 SMTP 发送。';
			}

			return array(
				'id'             => 'smtp',
				'label'          => $label,
				'icon'           => 'inbox',
				'configured'     => true,
				'feimail_active' => $feimail_active,
				'plugin'         => $matched_plugin,
				'severity'       => 'ok',
				'status'         => 'ok',
				'pill'           => $pill,
				'detail'         => $detail,
				'action_label'   => '',
				'action_url'     => '',
				'fixable'        => false,
				'weight'         => 0,
			);
		}

		$wc_active = isset( $active_slugs['woocommerce'] )
			|| ( null === $active_files && ( class_exists( 'WooCommerce', false ) || defined( 'WC_VERSION' ) ) );
		$reg_open  = function_exists( 'get_option' ) && (bool) get_option( 'users_can_register', false );
		$severity  = ( $wc_active || $reg_open ) ? 'warn' : 'info';
		$status    = 'warn' === $severity ? 'warn' : 'mute';

		$detail = $hide_brand
			? ( function_exists( '__' )
				? __( '当前仍使用默认 PHP mail()，注册、找回密码与订单通知易进垃圾箱或丢信。建议配置独立 SMTP 发信通道以提升到达率。', 'wp-china-yes' )
				: '当前仍使用默认 PHP mail()，注册、找回密码与订单通知易进垃圾箱或丢信。建议配置独立 SMTP 发信通道以提升到达率。' )
			: ( function_exists( '__' )
				? __( '当前仍使用默认 PHP mail()，注册、找回密码与订单通知易进垃圾箱或丢信。', 'wp-china-yes' )
				: '当前仍使用默认 PHP mail()，注册、找回密码与订单通知易进垃圾箱或丢信。' );

		$action_label = ! $hide_brand
			? ( function_exists( '__' ) ? __( '了解菲邮 SMTP', 'wp-china-yes' ) : '了解菲邮 SMTP' )
			: '';
		$action_url   = ! $hide_brand
			? KitUi::page_url( 'wpcy-services', false, array( 'section' => 'partners' ) )
			: '';

		return array(
			'id'             => 'smtp',
			'label'          => $label,
			'icon'           => 'inbox',
			'configured'     => false,
			'feimail_active' => false,
			'plugin'         => '',
			'severity'       => $severity,
			'status'         => $status,
			'pill'           => function_exists( '__' ) ? __( '未配置 SMTP', 'wp-china-yes' ) : '未配置 SMTP',
			'detail'         => $detail,
			'action_label'   => $action_label,
			'action_url'     => $action_url,
			'fixable'        => false,
			'weight'         => 0,
		);
	}
}
