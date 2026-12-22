<?php
/**
 * Dotted-path settings access. Business code must not call get_option().
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Config;

use WenPai\ChinaYes\Privacy\SiteBlocklist\Repository as BlocklistRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Merges Defaults ← network/site option ← (optional) site overrides.
 *
 * Unknown paths are discarded with a warning; they never throw.
 */
final class Repository implements \WenPai\ChinaYes\Core\Config {
	use RepositoryInternalsTrait;

	/**
	 * Optional logger: callable(string $level, string $message, array $context): void
	 * or an object with log().
	 *
	 * @var callable|null
	 */
	private $logger;

	/**
	 * Schema walker used on every read and write.
	 *
	 * @var Validator
	 */
	private Validator $validator;

	/**
	 * Validator warnings already logged in this PHP process, keyed by
	 * option|path|message. One request reads the same option many times;
	 * each distinct warning is logged once.
	 *
	 * @var array<string, true>
	 */
	private static array $emitted_warnings = array();

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param callable|object|null $logger Logger from Core when present; optional in M1-03.
	 */
	public function __construct( $logger = null ) {
		$this->validator = new Validator();
		if ( is_callable( $logger ) ) {
			$this->logger = $logger;
		} elseif ( is_object( $logger ) && method_exists( $logger, 'log' ) ) {
			$this->logger = array( $logger, 'log' );
		} else {
			$this->logger = null;
		}
	}

	/**
	 * Read a dotted path from the effective (merged) settings.
	 *
	 * @since 4.0.0
	 *
	 * @param string $path          Path such as connectivity.avatar.
	 * @param mixed  $fallback_value Returned for unknown paths.
	 * @return mixed
	 */
	public function get( string $path, $fallback_value = null ) {
		if ( '' === $path ) {
			return $this->all();
		}
		if ( ! $this->is_readable_path( $path ) ) {
			$this->warn( 'Unknown config path discarded.', array( 'path' => $path ) );
			return $fallback_value;
		}
		$all = $this->all();
		if ( ! self::path_exists( $all, $path ) ) {
			return $fallback_value;
		}
		return self::path_get( $all, $path );
	}

	/**
	 * Whether a dotted path exists on the effective settings (including a null leaf).
	 *
	 * Unknown schema paths are false. Does not log.
	 *
	 * @since 4.0.0
	 *
	 * @param string $path Dotted key.
	 */
	public function has( string $path ): bool {
		if ( '' === $path || ! $this->is_readable_path( $path ) ) {
			return false;
		}
		return self::path_exists( $this->all(), $path );
	}

	/**
	 * Write a dotted path. Unknown paths are discarded.
	 *
	 * On multisite, connectivity/modules go to site overrides (when allowed);
	 * recovery_mode always goes to site overrides. Other settings keys go to
	 * the network option.
	 *
	 * @since 4.0.0
	 *
	 * @param string $path  Path such as modules.windfonts.
	 * @param mixed  $value New value.
	 * @return bool False when the path was discarded.
	 */
	public function set( string $path, $value ): bool {
		if ( ! $this->is_writable_path( $path ) ) {
			$this->warn( 'Unknown config path discarded.', array( 'path' => $path ) );
			return false;
		}

		if ( 'modules.site_blocklist' === $path ) {
			$checked = ( new BlocklistRepository( $this ) )->validate( $value );
			if ( ! is_array( $checked ) ) {
				$this->warn( 'Site blocklist write rejected.', array( 'path' => $path ) );
				return false;
			}
			$value = $checked;
		}

		if ( $this->is_multisite() && $this->is_override_path( $path ) ) {
			return $this->set_override_path( $path, $value );
		}

		$option  = $this->is_multisite() ? Schema::NETWORK_SETTINGS : Schema::SETTINGS;
		$current = $this->load_option( $option );
		$updated = self::path_set( $current, $path, $value );
		return $this->save_option( $option, $updated );
	}

	/**
	 * Effective settings: defaults merged with stored option(s).
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function all(): array {
		if ( $this->is_multisite() ) {
			$base      = $this->load_option( Schema::NETWORK_SETTINGS );
			$allow     = ! empty( $base['allow_site_override'] );
			$overrides = $this->load_option( Schema::SITE_OVERRIDES );
			unset( $overrides['schema_version'] );
			if ( ! $allow ) {
				$overrides = array_key_exists( 'recovery_mode', $overrides )
					? array( 'recovery_mode' => $overrides['recovery_mode'] )
					: array();
			}
			$overrides = $this->strip_network_only_keys( $overrides );
			$merged    = $this->deep_merge( $base, $overrides );
			return MultisiteStore::apply_effective_locks( $merged, $base );
		}

		$stored = $this->load_option( Schema::SETTINGS );
		$merged = $this->deep_merge( Defaults::settings(), $stored );
		return MultisiteStore::apply_effective_locks( $merged, null );
	}

	/**
	 * Settings plus identity with binding.credential removed.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function export(): array {
		$identity = $this->get_identity();
		if ( isset( $identity['binding'] ) && is_array( $identity['binding'] ) ) {
			unset( $identity['binding']['credential'] );
		}
		return array(
			'settings' => $this->all(),
			'identity' => $identity,
		);
	}

	/**
	 * Site identity. Generates site_uuid on first read.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function get_identity(): array {
		$stored = get_option( Schema::SITE_IDENTITY, array() );
		$clean  = $this->validator->sanitize( is_array( $stored ) ? $stored : array(), Schema::SITE_IDENTITY );
		$this->emit_validator_warnings( Schema::SITE_IDENTITY );

		$uuid = isset( $clean['site_uuid'] ) ? (string) $clean['site_uuid'] : '';
		if ( '' === $uuid || ! $this->is_uuid( $uuid ) ) {
			$clean['site_uuid'] = $this->new_uuid();
			$this->save_option( Schema::SITE_IDENTITY, $clean );
		}

		return $clean;
	}

	/**
	 * Replace the identity document (credential must already be ciphertext).
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $identity Raw identity.
	 * @return bool
	 */
	public function set_identity( array $identity ): bool {
		return $this->save_option( Schema::SITE_IDENTITY, $identity );
	}

	/**
	 * Decrypt binding.credential. Never logs the plaintext.
	 *
	 * @since 4.0.0
	 *
	 * @return string|null
	 */
	public function get_credential() {
		$identity = $this->get_identity();
		$cipher   = $identity['binding']['credential'] ?? null;
		if ( ! is_string( $cipher ) || '' === $cipher ) {
			return null;
		}
		$plain = $this->decrypt( $cipher );
		return is_string( $plain ) ? $plain : null;
	}

	/**
	 * Encrypt and store binding.credential. Null clears it.
	 *
	 * @since 4.0.0
	 *
	 * @param string|null $plaintext Secret; never written in the clear.
	 * @return bool
	 */
	public function set_credential( $plaintext ): bool {
		$identity = $this->get_identity();
		if ( ! isset( $identity['binding'] ) || ! is_array( $identity['binding'] ) ) {
			$identity['binding'] = Defaults::site_identity()['binding'];
		}
		if ( null === $plaintext || '' === $plaintext ) {
			$identity['binding']['credential'] = null;
			return $this->save_option( Schema::SITE_IDENTITY, $identity );
		}
		$sealed = $this->encrypt( (string) $plaintext );
		if ( null === $sealed ) {
			$this->warn( 'Credential encrypt failed; value not stored.', array() );
			return false;
		}
		$identity['binding']['credential'] = $sealed;
		return $this->save_option( Schema::SITE_IDENTITY, $identity );
	}

	/**
	 * Persist a whole option after validation.
	 *
	 * @since 4.0.0
	 *
	 * @param string               $option Option name.
	 * @param array<string, mixed> $value  Raw document.
	 * @return bool
	 */
	public function save_option( string $option, array $value ): bool {
		if ( ! Schema::is_known_option( $option ) ) {
			$this->warn( 'Unknown option name discarded.', array( 'option' => $option ) );
			return false;
		}

		if ( Schema::SITE_OVERRIDES === $option && $this->is_multisite() && ! $this->allows_site_override() ) {
			$value = $this->preserve_disallowed_policy_segments( $value );
		}

		$clean = $this->validator->sanitize( $value, $option );
		$this->emit_validator_warnings( $option );

		if ( ! $this->blocklist_write_allowed( $option, $value, $clean ) ) {
			$this->warn( 'Site blocklist write rejected.', array( 'option' => $option ) );
			return false;
		}

		if ( Schema::NETWORK_SETTINGS === $option ) {
			return (bool) update_site_option( $option, $clean );
		}

		$autoload = Schema::SITE_IDENTITY === $option ? false : true;
		return (bool) update_option( $option, $clean, $autoload );
	}

	/**
	 * Refuse a changed modules.site_blocklist that contains an L0 host.
	 *
	 * Unchanged persisted rows (including already-stored L0 pollution) do not
	 * block writes of other keys. Runtime still skips those rows.
	 *
	 * @since 4.0.0
	 *
	 * @param string               $option   Option name.
	 * @param array<string, mixed> $incoming Raw document before sanitize.
	 * @param array<string, mixed> $clean    Sanitized document.
	 */
	private function blocklist_write_allowed( string $option, array $incoming, array $clean ): bool {
		if ( ! isset( $incoming['modules'] ) || ! is_array( $incoming['modules'] ) ) {
			return true;
		}
		if ( ! array_key_exists( 'site_blocklist', $incoming['modules'] ) ) {
			return true;
		}

		$segment = isset( $clean['modules']['site_blocklist'] ) && is_array( $clean['modules']['site_blocklist'] )
			? $clean['modules']['site_blocklist']
			: $incoming['modules']['site_blocklist'];

		$stored         = $this->load_option( $option );
		$stored_segment = ( isset( $stored['modules'] ) && is_array( $stored['modules'] ) && isset( $stored['modules']['site_blocklist'] ) )
			? $stored['modules']['site_blocklist']
			: null;

		if ( $this->blocklist_fingerprint( $stored_segment ) === $this->blocklist_fingerprint( $segment ) ) {
			return true;
		}

		$checked = ( new BlocklistRepository( $this ) )->validate( $segment );

		return is_array( $checked );
	}

	/**
	 * Enabled + host/match rows, ignoring note and key order.
	 *
	 * @param mixed $raw Stored or incoming segment.
	 * @return array{enabled: bool, hosts: list<string>}
	 */
	private function blocklist_fingerprint( $raw ): array {
		$enabled = true;
		$hosts   = array();
		if ( is_array( $raw ) ) {
			if ( array_key_exists( 'enabled', $raw ) ) {
				$enabled = (bool) $raw['enabled'];
			}
			if ( isset( $raw['hosts'] ) && is_array( $raw['hosts'] ) ) {
				foreach ( $raw['hosts'] as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$host = isset( $row['host'] ) && is_string( $row['host'] ) ? strtolower( $row['host'] ) : '';
					if ( '' === $host ) {
						continue;
					}
					$match   = isset( $row['match'] ) && is_string( $row['match'] ) && 'suffix' === $row['match']
						? 'suffix'
						: 'exact';
					$hosts[] = $host . "\t" . $match;
				}
			}
		}

		return array(
			'enabled' => $enabled,
			'hosts'   => $hosts,
		);
	}

	/**
	 * Walk a dotted path. Missing segments return null.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $data Tree.
	 * @param string               $path Dotted path.
	 * @return mixed|null
	 */
	public static function path_get( array $data, string $path ) {
		if ( '' === $path ) {
			return $data;
		}
		$current = $data;
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $current ) || ! array_key_exists( $segment, $current ) ) {
				return null;
			}
			$current = $current[ $segment ];
		}
		return $current;
	}

	/**
	 * Whether a dotted path is present. Distinguishes a missing key from a null value.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $data Tree.
	 * @param string               $path Dotted path.
	 */
	public static function path_exists( array $data, string $path ): bool {
		if ( '' === $path ) {
			return true;
		}
		$current = $data;
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $current ) || ! array_key_exists( $segment, $current ) ) {
				return false;
			}
			$current = $current[ $segment ];
		}
		return true;
	}

	/**
	 * Write a dotted path into a nested array.
	 *
	 * @param array<string, mixed> $data  Tree.
	 * @param string               $path  Dotted path.
	 * @param mixed                $value New leaf.
	 * @return array<string, mixed>
	 */
	private static function path_set( array $data, string $path, $value ): array {
		$segments = explode( '.', $path );
		$leaf     = array_pop( $segments );
		$cursor   = &$data;
		foreach ( $segments as $segment ) {
			if ( ! isset( $cursor[ $segment ] ) || ! is_array( $cursor[ $segment ] ) ) {
				$cursor[ $segment ] = array();
			}
			$cursor = &$cursor[ $segment ];
		}
		$cursor[ $leaf ] = $value;
		return $data;
	}
}
