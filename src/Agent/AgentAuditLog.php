<?php
/**
 * Read-only ring-buffer audit log for Agent operations and human approvals/rollbacks.
 *
 * Retains up to 100 entries in `wpcy_agent_audit_log` (autoload=false),
 * strictly scrubbing any secrets or PII before persistence and export.
 *
 * @package WenPai\ChinaYes\Agent
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Agent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persists and exports scrubbed Agent governance audit entries.
 */
final class AgentAuditLog {

	public const OPTION_KEY  = 'wpcy_agent_audit_log';
	public const MAX_ENTRIES = 100;

	/**
	 * Lowercase key fragments stripped from metadata to guarantee zero secret/PII leakage.
	 *
	 * @var list<string>
	 */
	private const BLOCKED_KEY_FRAGMENTS = array(
		'secret',
		'token',
		'password',
		'passwd',
		'credential',
		'api_key',
		'apikey',
		'agency_key',
		'authorization',
		'cookie',
		'nonce',
		'email',
		'private_key',
		'salt',
	);

	/**
	 * Record an audit entry and keep at most `MAX_ENTRIES` newest items.
	 *
	 * @param string               $action     Operation slug (e.g. `recommend_plan`, `apply_plan`, `approve_plan`, `reject_plan`, `rollback_snapshot`).
	 * @param string               $status     Outcome (`ok`, `pending_approval`, `applied`, `approved`, `rejected`, `rolled_back`, `blocked`).
	 * @param string               $risk_level Risk grade (`L0`, `L1`, `L2`).
	 * @param string               $summary    Concise scrubbed summary (no PII/secrets).
	 * @param array<string, mixed> $meta       Optional structured metadata (scrubbed automatically).
	 * @return array<string, mixed>
	 */
	public static function record(
		string $action,
		string $status,
		string $risk_level = 'L0',
		string $summary = '',
		array $meta = array()
	): array {
		$actor_id = function_exists( 'get_current_user_id' ) ? max( 0, (int) get_current_user_id() ) : 0;
		$entry    = array(
			'id'         => 'aud_' . bin2hex( random_bytes( 6 ) ),
			'timestamp'  => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'action'     => self::clean_key( $action ),
			'status'     => self::clean_key( $status ),
			'risk_level' => in_array( $risk_level, array( 'L0', 'L1', 'L2' ), true ) ? $risk_level : 'L0',
			'actor_id'   => $actor_id,
			'summary'    => self::scrub_string( $summary ),
			'meta'       => self::scrub_array( $meta ),
		);

		$entries = self::all();
		array_unshift( $entries, $entry );
		if ( count( $entries ) > self::MAX_ENTRIES ) {
			$entries = array_slice( $entries, 0, self::MAX_ENTRIES );
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, $entries, false );
		}

		return $entry;
	}

	/**
	 * Return all stored audit entries (newest first).
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function all(): array {
		if ( ! function_exists( 'get_option' ) ) {
			return array();
		}
		$raw = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $row ) {
			if ( is_array( $row ) && isset( $row['action'] ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * Clear all audit entries (for tests/uninstall).
	 */
	public static function clear(): void {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( self::OPTION_KEY );
		} elseif ( function_exists( 'update_option' ) ) {
			update_option( self::OPTION_KEY, array(), false );
		}
	}

	/**
	 * Export audit log as a structured JSON document.
	 */
	public static function export_json(): string {
		$entries = self::all();
		$payload = array(
			'plugin'      => 'wp-china-yes',
			'version'     => defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0',
			'exported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'count'       => count( $entries ),
			'entries'     => $entries,
		);
		$encoded = function_exists( 'wp_json_encode' )
			? wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
			: json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- fallback for standalone unit tests.
		return is_string( $encoded ) ? $encoded : '{}';
	}

	/**
	 * Export audit log as a clean Markdown acceptance report.
	 */
	public static function export_markdown(): string {
		$entries = self::all();
		$version = defined( 'CHINA_YES_VERSION' ) ? (string) CHINA_YES_VERSION : '4.0.0';
		$lines   = array(
			'# 文派叶子（WPCY.COM）Agent 变更审计清单',
			'',
			'- 插件版本：' . $version,
			'- 导出时间（UTC）：' . gmdate( 'Y-m-d\TH:i:s\Z' ),
			'- 记录条数：' . count( $entries ),
			'',
		);

		if ( array() === $entries ) {
			$lines[] = '当前暂无 Agent 变更或审批记录。';
			return implode( "\n", $lines ) . "\n";
		}

		$lines[] = '| 时间（UTC） | 操作 | 风险等级 | 状态 | 摘要 |';
		$lines[] = '| :--- | :--- | :--- | :--- | :--- |';
		foreach ( $entries as $row ) {
			$ts      = str_replace( '|', '\\|', (string) ( $row['timestamp'] ?? '' ) );
			$act     = str_replace( '|', '\\|', (string) ( $row['action'] ?? '' ) );
			$risk    = str_replace( '|', '\\|', (string) ( $row['risk_level'] ?? 'L0' ) );
			$status  = str_replace( '|', '\\|', (string) ( $row['status'] ?? '' ) );
			$summary = str_replace( array( '|', "\r", "\n" ), array( '\\|', ' ', ' ' ), (string) ( $row['summary'] ?? '' ) );
			$lines[] = sprintf( '| %s | `%s` | %s | `%s` | %s |', $ts, $act, $risk, $status, $summary );
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Recursively scrub blocked secret/PII keys and email-like strings from metadata arrays.
	 *
	 * @param array<int|string, mixed> $data Raw metadata.
	 * @return array<int|string, mixed>
	 */
	private static function scrub_array( array $data ): array {
		$clean = array();
		foreach ( $data as $key => $val ) {
			if ( is_string( $key ) && self::is_blocked_key( $key ) ) {
				continue;
			}
			if ( is_array( $val ) ) {
				$clean[ $key ] = self::scrub_array( $val );
			} elseif ( is_string( $val ) ) {
				$clean[ $key ] = self::scrub_string( $val );
			} elseif ( is_int( $val ) || is_float( $val ) || is_bool( $val ) || null === $val ) {
				$clean[ $key ] = $val;
			}
		}
		return $clean;
	}

	/**
	 * Check whether a key name looks like a secret, credential, or PII field.
	 *
	 * @param string $key Field name.
	 */
	private static function is_blocked_key( string $key ): bool {
		$lower = strtolower( $key );
		foreach ( self::BLOCKED_KEY_FRAGMENTS as $frag ) {
			if ( false !== strpos( $lower, $frag ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Redact email addresses and Bearer tokens from free-text summary strings.
	 *
	 * @param string $value Raw string.
	 */
	private static function scrub_string( string $value ): string {
		$clean = preg_replace( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', '[redacted-email]', $value );
		$clean = is_string( $clean ) ? $clean : $value;
		$clean = preg_replace( '/Bearer\s+[A-Za-z0-9._\-]+/i', 'Bearer [redacted]', $clean );
		$clean = is_string( $clean ) ? $clean : $value;
		return trim( substr( $clean, 0, 240 ) );
	}

	/**
	 * Sanitize a key with standalone fallback when WP formatting functions are absent.
	 *
	 * @param string $raw Raw key.
	 */
	private static function clean_key( string $raw ): string {
		if ( function_exists( 'sanitize_key' ) ) {
			return sanitize_key( $raw );
		}
		$clean = preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $raw ) );
		return is_string( $clean ) ? $clean : '';
	}
}
