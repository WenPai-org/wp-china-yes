<?php
/**
 * Signed data-residency host table (baseline + verified increments).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Privacy\DataResidency;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the built-in ruleset JSON, verifies Ed25519, and matches hosts.
 *
 * Fail closed: the document is used only when it verifies against a public
 * key configured for its kid (or passed to the constructor for a document
 * without a kid). Otherwise only the built-in L0 hosts apply. No private key
 * is part of this repository.
 */
final class Ruleset {

	use RulesetVerifyTrait;

	/**
	 * Production Ed25519 public keys (Base64) by kid.
	 *
	 * Production signing keys are managed offline in WenPai release infrastructure;
	 * private halves never leave the offline signing environment.
	 * Only public keys belong in this map.
	 *
	 * @since 4.0.0
	 * @var array<string, string>
	 */
	public const PRODUCTION_KEYS_BY_KID = array(
		'wpcy-ruleset-2026' => 'mrSvbfa+Xf9Qk5iVn2NHdCIj/502zg+Xv3QyVhDni9E=',
		'wpcy-apps-2026'    => 'RtcAc1WqnsMWmhnRx+aBAa89nFqaNytT1bBJkzN6w5U=',
	);

	/**
	 * Built-in L0 hosts. Always in effect; signed increments may only append.
	 *
	 * Cravatar both domains are suffix (统筹定案 2026-09-06).
	 *
	 * @since 4.0.0
	 * @var list<array{host: string, match: string}>
	 */
	public const BUILTIN_PROTECTED_HOSTS = array(
		array(
			'host'  => 'wenpai.net',
			'match' => 'suffix',
		),
		array(
			'host'  => 'wenpai.org',
			'match' => 'suffix',
		),
		array(
			'host'  => 'wpcy.com',
			'match' => 'suffix',
		),
		array(
			'host'  => 'wpcy.net',
			'match' => 'suffix',
		),
		array(
			'host'  => 'weixiaoduo.com',
			'match' => 'suffix',
		),
		// 历史过渡域：仅作 cravatar.cn -> cravatar.com 历史 301 重定向兼容保护，勿用于新资产生成.
		array(
			'host'  => 'cravatar.cn',
			'match' => 'suffix',
		),
		array(
			'host'  => 'cravatar.com',
			'match' => 'suffix',
		),
		array(
			'host'  => 'admincdn.com',
			'match' => 'suffix',
		),
	);

	/**
	 * Cloud-bridge ingest hosts. FQDN 待定（M0 / M3-S2 devops）.
	 *
	 * Do not invent a hostname. Empty until devops supplies the FQDN.
	 *
	 * @since 4.0.0
	 * @var list<array{host: string, match: string}>
	 */
	public const CLOUD_BRIDGE_INGEST_HOSTS = array(); // TODO: ingest hostname unset (M0 / M3-S2). Do not invent an FQDN.

	/**
	 * Known CDN hosts that noise_block must never intercept.
	 *
	 * @since 4.0.0
	 * @var list<string>
	 */
	private const NOISE_SKIP_CDNS = array(
		'cdnjs.cloudflare.com',
		'cdn.jsdelivr.net',
	);

	/**
	 * Absolute path of the loaded JSON file.
	 *
	 * @var string
	 */
	private string $path;

	/**
	 * Base64 Ed25519 public key used to verify the payload.
	 *
	 * @var string
	 */
	private string $public_key;

	/**
	 * Base64 public keys by kid for this instance.
	 *
	 * @var array<string, string>
	 */
	private array $keys_by_kid;

	/**
	 * Decoded document without the signature field.
	 *
	 * @var array<string, mixed>
	 */
	private array $document = array();

	/**
	 * Whether the last load verified.
	 *
	 * @var bool
	 */
	private bool $verified = false;

	/**
	 * Whether load() should verify Ed25519. Tests may skip when the private key is absent.
	 *
	 * @var bool
	 */
	private bool $require_signature;

	/**
	 * Create a ruleset from a JSON file.
	 *
	 * @since 4.0.0
	 *
	 * @param string|null                $path        JSON path. Null uses the shipped baseline.
	 * @param string|null                $public_key  Base64 public key for a document without a kid.
	 *                                                Null: none, so such a document is rejected.
	 * @param bool                       $verify      When false, load JSON without Ed25519 (test-only).
	 * @param array<string, string>|null $keys_by_kid Kid to Base64 public key map. Null uses PRODUCTION_KEYS_BY_KID.
	 */
	public function __construct( $path = null, $public_key = null, bool $verify = true, ?array $keys_by_kid = null ) {
		$this->path              = is_string( $path ) && '' !== $path
			? $path
			: dirname( __DIR__ ) . '/rulesets/baseline.json';
		$this->public_key        = is_string( $public_key ) ? $public_key : '';
		$this->keys_by_kid       = is_array( $keys_by_kid ) ? $keys_by_kid : self::PRODUCTION_KEYS_BY_KID;
		$this->require_signature = $verify;
		$this->load();
	}

	/**
	 * Whether the loaded document passed Ed25519 verification.
	 *
	 * @since 4.0.0
	 */
	public function verified(): bool {
		return $this->verified;
	}

	/**
	 * Ruleset version from the loaded document, or 0 when empty.
	 *
	 * @since 4.0.0
	 */
	public function version(): int {
		return isset( $this->document['ruleset_version'] ) ? (int) $this->document['ruleset_version'] : 0;
	}

	/**
	 * REST payload: version, issued_at, A/B/C entries. No signature, no request body.
	 *
	 * @since 4.0.0
	 *
	 * @return array{ruleset_version: int, issued_at: string, tiers: array<string, mixed>}
	 */
	public function to_rest(): array {
		$tiers = isset( $this->document['tiers'] ) && is_array( $this->document['tiers'] )
			? $this->document['tiers']
			: array();

		$issued = isset( $this->document['issued_at'] ) && is_string( $this->document['issued_at'] )
			? $this->document['issued_at']
			: '';

		return array(
			'ruleset_version' => $this->version(),
			'issued_at'       => $issued,
			'tiers'           => $tiers,
		);
	}

	/**
	 * First matching rule for $url, A then B then C, document order.
	 *
	 * @since 4.0.0
	 *
	 * @param string $url Request URL.
	 * @return array<string, mixed>|null Rule array, or null when none match.
	 */
	public function match( string $url ) {
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- unit bootstrap has no WordPress.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $this->first_wildcard();
		}

		$host = strtolower( (string) $parts['host'] );

		foreach ( array( 'A', 'B', 'C' ) as $tier ) {
			$rules = isset( $this->document['tiers'][ $tier ] ) && is_array( $this->document['tiers'][ $tier ] )
				? $this->document['tiers'][ $tier ]
				: array();
			foreach ( $rules as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				if ( ! $this->host_matches( $host, $rule ) ) {
					continue;
				}
				return $rule;
			}
		}

		return $this->first_wildcard();
	}

	/**
	 * Whether $host is on the L0 protected list (builtin ∪ verified increment).
	 *
	 * Failed verify uses builtin only. Increments cannot remove builtin rows.
	 *
	 * @since 4.0.0
	 *
	 * @param string $host Request host.
	 */
	public function is_protected( string $host ): bool {
		$host = strtolower( $host );
		if ( '' === $host ) {
			return false;
		}

		foreach ( $this->protected_hosts() as $rule ) {
			if ( $this->host_matches( $host, $rule ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Effective L0 list: hardcoded ∪ signed increment, de-duplicated.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{host: string, match: string}>
	 */
	public function protected_hosts(): array {
		$merged = array();
		foreach ( array_merge( self::BUILTIN_PROTECTED_HOSTS, self::CLOUD_BRIDGE_INGEST_HOSTS ) as $rule ) {
			$merged[ $this->host_key( $rule ) ] = $this->normalize_host_rule( $rule );
		}

		if ( $this->verified || ! $this->require_signature ) {
			$extra = isset( $this->document['protected_hosts'] ) && is_array( $this->document['protected_hosts'] )
				? $this->document['protected_hosts']
				: array();
			foreach ( $extra as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				$normalized = $this->normalize_host_rule( $rule );
				if ( '' === $normalized['host'] ) {
					continue;
				}
				$key = $this->host_key( $normalized );
				if ( ! isset( $merged[ $key ] ) ) {
					$merged[ $key ] = $normalized;
				}
			}
		}

		return array_values( $merged );
	}

	/**
	 * L0 source label for REST / diagnostics.
	 *
	 * @since 4.0.0
	 *
	 * @return 'builtin'|'builtin+signed'
	 */
	public function protected_source(): string {
		return $this->verified ? 'builtin+signed' : 'builtin';
	}

	/**
	 * First matching noise_block row for $host, or null.
	 *
	 * Rows on L0, `.org`, or known CDNs are ignored (caller may record diagnostics).
	 *
	 * @since 4.0.0
	 *
	 * @param string $host Request host.
	 * @return array<string, mixed>|null
	 */
	public function noise_match( string $host ) {
		$host = strtolower( $host );
		if ( '' === $host ) {
			return null;
		}

		foreach ( $this->noise_hosts() as $rule ) {
			if ( ! $this->host_matches( $host, $rule ) ) {
				continue;
			}
			$skip = $this->noise_skip_reason( $rule );
			if ( '' !== $skip ) {
				$rule['skipped'] = $skip;
			}
			return $rule;
		}

		return null;
	}

	/**
	 * Signed noise_block rows (empty when verify failed).
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{host: string, match: string, note: string}>
	 */
	public function noise_hosts(): array {
		if ( $this->require_signature && ! $this->verified ) {
			return array();
		}

		$raw = isset( $this->document['noise_block'] ) && is_array( $this->document['noise_block'] )
			? $this->document['noise_block']
			: array();

		$out = array();
		foreach ( $raw as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$normalized = $this->normalize_host_rule( $rule );
			if ( '' === $normalized['host'] ) {
				continue;
			}
			$note  = isset( $rule['note'] ) && is_string( $rule['note'] ) ? $rule['note'] : '';
			$out[] = array(
				'host'  => $normalized['host'],
				'match' => $normalized['match'],
				'note'  => $note,
			);
		}

		return $out;
	}

	/**
	 * Why a noise row must be ignored at runtime, or empty when it may block.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $rule Noise row.
	 */
	public function noise_skip_reason( array $rule ): string {
		$host = isset( $rule['host'] ) && is_string( $rule['host'] ) ? strtolower( $rule['host'] ) : '';
		if ( '' === $host ) {
			return 'empty';
		}
		if ( $this->is_protected( $host ) ) {
			return 'l0';
		}
		if ( substr( $host, -4 ) === '.org' ) {
			return 'org';
		}
		if ( in_array( $host, self::NOISE_SKIP_CDNS, true ) ) {
			return 'cdn';
		}

		return '';
	}
}
