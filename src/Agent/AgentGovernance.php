<?php
/**
 * 5-layer Prompt Injection defense, Multisite hard isolation, allowlist & SSRF guard,
 * rate-limit circuit breaker, L2 pending plan store, and 5-snapshot rollback ring buffer.
 *
 * @package WenPai\ChinaYes\Agent
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Agent;

use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core governance primitives enforced by `wpcy/apply-plan` and `/wpcy/v1/agent/*`.
 */
final class AgentGovernance {
	use AgentGovernanceStoreTrait;

	public const PENDING_PLANS_OPTION       = 'wpcy_pending_plans';
	public const SNAPSHOTS_OPTION           = 'wpcy_agent_snapshots';
	public const RATE_TRANSIENT             = 'wpcy_agent_write_rate';
	public const PENDING_TTL                = 300;
	public const MAX_SNAPSHOTS              = 5;
	public const DEFAULT_HOURLY_WRITE_LIMIT = 20;

	public const ERR_MULTISITE_CAP    = 'WPCY_MULTISITE_NETWORK_CAP_REQUIRED';
	public const ERR_RATE_LIMITED     = 'WPCY_AGENT_RATE_LIMITED';
	public const ERR_SLUG_NOT_ALLOWED = 'WPCY_AGENT_SLUG_NOT_ALLOWED';
	public const ERR_URL_BLOCKED      = 'WPCY_AGENT_URL_BLOCKED';

	/**
	 * High-risk L2 actions that ALWAYS require out-of-band human confirmation.
	 *
	 * @var list<string>
	 */
	public const L2_ACTIONS = array(
		'install_plugin',
		'deactivate_plugin',
		'disable_payment_bypass',
		'enable_agency_mode',
		'set_custom_url',
		'unbind_license',
	);

	/**
	 * Dotted settings paths that accept URLs and trigger both SSRF validation and L2 confirmation.
	 *
	 * @var list<string>
	 */
	private const CUSTOM_URL_PATHS = array(
		'admin.whitelabel.help_url',
		'admin.whitelabel.feedback_url',
		'admin.whitelabel.docs_url',
		'admin.whitelabel.news_feed_url',
		'admin.whitelabel.logo_url',
		'admin.whitelabel.promo_cta_url',
		'admin.whitelabel.workspace_url',
		'admin.whitelabel.status_page_url',
		'admin.whitelabel.ticket_url',
		'admin.whitelabel.author_uri',
		'connectivity.icon_photos.mirrored_base',
		'connectivity.icon_photos.native_api_base',
		'diagnostics.client_probe_url',
	);

	/**
	 * Enforce multisite network-level write isolation.
	 *
	 * When `is_multisite()` is true and caller lacks `manage_network_options`,
	 * rejects network-level writes (`settings`, OEM, `ui_mode`, `promo_rules`,
	 * plugin installs/deactivations, license unbind) with 403 `WPCY_MULTISITE_NETWORK_CAP_REQUIRED`.
	 *
	 * @param array<string, mixed> $plan Candidate write plan.
	 * @return true|WP_Error
	 */
	public static function check_multisite_write_permission( array $plan = array() ) {
		unset( $plan );
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return true;
		}
		if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_network_options' ) ) {
			return true;
		}
		return new WP_Error(
			self::ERR_MULTISITE_CAP,
			function_exists( '__' )
				? __( '多站点环境下仅超级管理员可执行网络级配置变更、模式切换或插件安装。', 'wp-china-yes' )
				: '多站点环境下仅超级管理员可执行网络级配置变更、模式切换或插件安装。',
			array( 'status' => 403 )
		);
	}

	/**
	 * Whether a plugin slug belongs to the official `updates.wenpai.net` catalog allowlist.
	 *
	 * Rejects arbitrary external ZIP URLs, path traversal, and unknown third-party slugs.
	 *
	 * @param string $slug Candidate plugin slug.
	 */
	public static function is_allowed_plugin_slug( string $slug ): bool {
		$raw = trim( $slug );
		if ( '' === $raw || false !== strpos( $raw, '://' ) || false !== strpos( $raw, '/' ) || false !== strpos( $raw, '..' ) || false !== strpos( $raw, '.zip' ) ) {
			return false;
		}
		$norm    = strtolower( $raw );
		$allowed = array_keys( ConflictDetector::COMPANIONS );
		$allowed = array_values( array_unique( array_merge( $allowed, array( 'feimail-smtp' ) ) ) );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_agent_allowed_plugin_slugs', $allowed );
			if ( is_array( $filtered ) ) {
				$allowed = array_values( array_filter( $filtered, 'is_string' ) );
			}
		}

		return in_array( $norm, $allowed, true );
	}

	/**
	 * Validate a URL argument: MUST use HTTPS and MUST NOT target private/loopback/link-local SSRF ranges.
	 *
	 * Blocks `127.0.0.0/8`, `10.0.0.0/8`, `169.254.0.0/16`, `192.168.0.0/16`, `172.16.0.0/12`,
	 * `::1`, `localhost`, and `.local`/`.internal` hostnames.
	 *
	 * @param string $url Candidate URL.
	 * @return true|WP_Error
	 */
	public static function validate_safe_https_url( string $url ) {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return true;
		}

		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $trimmed ) : parse_url( $trimmed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback for standalone unit tests.
		if ( ! is_array( $parts ) ) {
			return self::url_error( 'URL 格式无效。' );
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( 'https' !== $scheme ) {
			return self::url_error( '仅允许使用 HTTPS 协议地址。' );
		}

		$host = strtolower( trim( (string) ( $parts['host'] ?? '' ), '[]' ) );
		if ( '' === $host || self::is_private_or_loopback_host( $host ) ) {
			return self::url_error( '禁止访问本地环回或内网私网地址。' );
		}

		return true;
	}

	/**
	 * Check whether a hostname or IP literal falls within loopback, private, link-local, or reserved ranges.
	 *
	 * @param string $host Lowercase host without brackets.
	 */
	public static function is_private_or_loopback_host( string $host ): bool {
		if ( in_array( $host, array( 'localhost', 'ip6-localhost', 'ip6-loopback', '::1', '0.0.0.0', '::' ), true ) ) {
			return true;
		}
		if ( 1 === preg_match( '/\.(?:localhost|local|internal|lan|home|arpa)$/i', $host ) ) {
			return true;
		}
		if ( 0 === strpos( $host, '::ffff:' ) ) {
			$mapped = substr( $host, 7 );
			if ( false !== filter_var( $mapped, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				return self::is_private_or_loopback_host( $mapped );
			}
		}
		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$is_public = false !== filter_var(
				$host,
				FILTER_VALIDATE_IP,
				FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
			);
			return ! $is_public;
		}
		if ( false === strpos( $host, '.' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Hourly Agent write limit (default 20, filterable via `wpcy_agent_hourly_write_limit`).
	 */
	public static function hourly_write_limit(): int {
		$limit = self::DEFAULT_HOURLY_WRITE_LIMIT;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_agent_hourly_write_limit', $limit );
			if ( is_numeric( $filtered ) ) {
				$limit = max( 1, (int) $filtered );
			}
		}
		return $limit;
	}

	/**
	 * Check hourly Agent write quota and increment counter when allowed.
	 *
	 * @return true|WP_Error 429 `WPCY_AGENT_RATE_LIMITED` when threshold is reached.
	 */
	public static function check_and_increment_rate() {
		$limit = self::hourly_write_limit();
		$now   = time();
		$state = function_exists( 'get_transient' ) ? get_transient( self::RATE_TRANSIENT ) : false;

		$window_start = $now;
		$count        = 0;
		if ( is_array( $state ) && isset( $state['window_start'], $state['count'] ) ) {
			$age = $now - (int) $state['window_start'];
			if ( $age >= 0 && $age < 3600 ) {
				$window_start = (int) $state['window_start'];
				$count        = max( 0, (int) $state['count'] );
			}
		}

		if ( $count >= $limit ) {
			$retry_after = max( 1, 3600 - ( $now - $window_start ) );
			return new WP_Error(
				self::ERR_RATE_LIMITED,
				function_exists( '__' )
					? __( '已触发 Agent 写操作小时频控熔断，请稍后再试或由人工核查后继续。', 'wp-china-yes' )
					: '已触发 Agent 写操作小时频控熔断，请稍后再试或由人工核查后继续。',
				array(
					'status'      => 429,
					'limit'       => $limit,
					'retry_after' => $retry_after,
				)
			);
		}

		if ( function_exists( 'set_transient' ) ) {
			$ttl = max( 60, 3600 - ( $now - $window_start ) );
			set_transient(
				self::RATE_TRANSIENT,
				array(
					'window_start' => $window_start,
					'count'        => $count + 1,
				),
				$ttl
			);
		}

		return true;
	}

	/**
	 * Detect all L2 high-risk action types present in a candidate plan.
	 *
	 * @param array<string, mixed> $plan Candidate plan payload.
	 * @return list<string>
	 */
	public static function detect_l2_actions( array $plan ): array {
		$hits = array();

		$actions = isset( $plan['actions'] ) && is_array( $plan['actions'] ) ? $plan['actions'] : array();
		foreach ( $actions as $act ) {
			if ( is_string( $act ) && in_array( $act, self::L2_ACTIONS, true ) ) {
				$hits[] = $act;
			}
		}

		if ( ! empty( $plan['install_plugins'] ) && is_array( $plan['install_plugins'] ) ) {
			$hits[] = 'install_plugin';
		}
		if ( ! empty( $plan['deactivate_plugins'] ) && is_array( $plan['deactivate_plugins'] ) ) {
			$hits[] = 'deactivate_plugin';
		}
		if ( ! empty( $plan['unbind_license'] ) ) {
			$hits[] = 'unbind_license';
		}

		$settings = isset( $plan['settings'] ) && is_array( $plan['settings'] ) ? $plan['settings'] : array();
		if ( isset( $settings['connectivity']['woocommerce']['payment_bypass'] ) && false === $settings['connectivity']['woocommerce']['payment_bypass'] ) {
			$hits[] = 'disable_payment_bypass';
		}
		if ( isset( $settings['admin']['whitelabel']['agency_mode'] ) && true === $settings['admin']['whitelabel']['agency_mode'] ) {
			$hits[] = 'enable_agency_mode';
		}

		foreach ( self::extract_plan_urls( $plan ) as $url_val ) {
			if ( '' !== trim( $url_val ) ) {
				$hits[] = 'set_custom_url';
				break;
			}
		}

		return array_values( array_unique( $hits ) );
	}

	/**
	 * Extract all custom URL strings referenced inside a plan for SSRF validation and L2 detection.
	 *
	 * @param array<string, mixed> $plan Candidate plan.
	 * @return list<string>
	 */
	public static function extract_plan_urls( array $plan ): array {
		$urls     = array();
		$settings = isset( $plan['settings'] ) && is_array( $plan['settings'] ) ? $plan['settings'] : array();
		foreach ( self::CUSTOM_URL_PATHS as $dotted ) {
			$val = self::nested_get( $settings, $dotted );
			if ( is_string( $val ) && '' !== trim( $val ) ) {
				$urls[] = trim( $val );
			}
		}
		if ( isset( $plan['custom_urls'] ) && is_array( $plan['custom_urls'] ) ) {
			foreach ( $plan['custom_urls'] as $u ) {
				if ( is_string( $u ) && '' !== trim( $u ) ) {
					$urls[] = trim( $u );
				}
			}
		}
		return $urls;
	}

	/**
	 * Read a dotted key from a nested array.
	 *
	 * @param array<string, mixed> $data Nested array.
	 * @param string               $path Dotted path.
	 * @return mixed
	 */
	private static function nested_get( array $data, string $path ) {
		$cursor = $data;
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $cursor ) || ! array_key_exists( $segment, $cursor ) ) {
				return null;
			}
			$cursor = $cursor[ $segment ];
		}
		return $cursor;
	}

	/**
	 * Build a standard 400 SSRF/URL rejection WP_Error.
	 *
	 * @param string $reason Localized reason.
	 */
	private static function url_error( string $reason ): WP_Error {
		return new WP_Error(
			self::ERR_URL_BLOCKED,
			$reason,
			array( 'status' => 400 )
		);
	}
}
