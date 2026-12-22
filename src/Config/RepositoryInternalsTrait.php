<?php
/**
 * Extracted internal helpers for Repository.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait RepositoryInternalsTrait {

	/**
	 * Load, sanitize, and merge one option with its defaults.
	 *
	 * @param string $option Option name.
	 * @return array<string, mixed>
	 */
	private function load_option( string $option ): array {
		$defaults = $this->defaults_for( $option );
		$raw      = Schema::NETWORK_SETTINGS === $option
			? get_site_option( $option, array() )
			: get_option( $option, array() );

		if ( ! is_array( $raw ) || array() === $raw ) {
			return $defaults;
		}

		$version       = isset( $raw['schema_version'] ) ? (int) $raw['schema_version'] : 0;
		$needs_upgrade = in_array( $option, array( Schema::SETTINGS, Schema::NETWORK_SETTINGS, Schema::SITE_OVERRIDES ), true )
			&& ( $version < 2 || self::needs_avatar_collapse( $raw ) );

		if ( $needs_upgrade ) {
			$raw = SchemaMigrator::upgrade_1_to_2( $raw, Schema::SITE_OVERRIDES !== $option );
		}

		$clean = $this->validator->sanitize( $raw, $option );
		$this->emit_validator_warnings( $option );

		if ( $needs_upgrade ) {
			$this->persist_upgraded( $option, $clean );
		}

		if ( Schema::SITE_OVERRIDES === $option ) {
			return $clean;
		}

		return $this->deep_merge( $defaults, $clean );
	}

	/**
	 * Whether a stored v2 document still has a split avatar object.
	 *
	 * @param array<string, mixed> $raw Stored document.
	 */
	private static function needs_avatar_collapse( array $raw ): bool {
		if ( array_key_exists( 'admin_assets', $raw ) ) {
			return true;
		}
		$avatar = $raw['connectivity']['avatar'] ?? null;

		return is_array( $avatar );
	}

	/**
	 * Write an upgraded document back. save_option sanitizes again (idempotent).
	 *
	 * @param string               $option Option name.
	 * @param array<string, mixed> $clean  Already-sanitized v2 document.
	 */
	private function persist_upgraded( string $option, array $clean ): void {
		if ( Schema::NETWORK_SETTINGS === $option ) {
			if ( function_exists( 'update_site_option' ) ) {
				update_site_option( $option, $clean );
			}
			return;
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( $option, $clean, true );
		}
	}

	/**
	 * Defaults table for one option name.
	 *
	 * @param string $option Option name.
	 * @return array<string, mixed>
	 */
	private function defaults_for( string $option ): array {
		switch ( $option ) {
			case Schema::NETWORK_SETTINGS:
				return Defaults::network_settings();
			case Schema::SITE_OVERRIDES:
				return Defaults::site_overrides();
			case Schema::SITE_IDENTITY:
				return Defaults::site_identity();
			default:
				return Defaults::settings();
		}
	}

	/**
	 * Object keys merge recursively; lists and scalars are replaced.
	 *
	 * @param array<string, mixed> $base    Left.
	 * @param array<string, mixed> $overlay Right.
	 * @return array<string, mixed>
	 */
	private function deep_merge( array $base, array $overlay ): array {
		foreach ( $overlay as $key => $value ) {
			if ( is_array( $value )
				&& isset( $base[ $key ] )
				&& is_array( $base[ $key ] )
				&& ! $this->is_list( $value )
				&& ! $this->is_list( $base[ $key ] )
			) {
				$base[ $key ] = $this->deep_merge( $base[ $key ], $value );
			} else {
				$base[ $key ] = $value;
			}
		}
		return $base;
	}

	/**
	 * Whether $value is a JSON array (0-based list).
	 *
	 * @param array<int|string, mixed> $value Candidate.
	 * @return bool
	 */
	private function is_list( array $value ): bool {
		if ( array() === $value ) {
			return true;
		}
		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}

	/**
	 * Write a connectivity/modules/recovery_mode path into wpcy_site_overrides.
	 *
	 * Recovery_mode is always site-scoped, including when allow_site_override is false.
	 *
	 * @param string $path  Dotted path.
	 * @param mixed  $value New value.
	 * @return bool
	 */
	private function set_override_path( string $path, $value ): bool {
		if ( $this->is_locked_path( $path ) ) {
			$this->warn( 'Site overrides ignored because allow_site_override is false.', array( 'path' => $path ) );
			return false;
		}
		$current = $this->load_option( Schema::SITE_OVERRIDES );
		$updated = self::path_set( $current, $path, $value );
		return $this->save_option( Schema::SITE_OVERRIDES, $updated );
	}

	/**
	 * Whether set() refuses this path because the network locks site overrides.
	 *
	 * True on multisite for a site-override path other than recovery_mode while
	 * the network has allow_site_override=false (every site, the main site
	 * included, as DocumentWriter::put_site() does). set() then writes nothing.
	 * Use this, not set()'s return value, to tell whether a write is allowed:
	 * set() also returns false when the value is unchanged (update_option()).
	 *
	 * @since 4.0.0
	 *
	 * @param string $path Dotted path.
	 * @return bool
	 */
	public function is_locked_path( string $path ): bool {
		if ( ! $this->is_multisite() || ! $this->is_override_path( $path ) ) {
			return false;
		}

		if ( 'recovery_mode' === explode( '.', $path )[0] ) {
			return false;
		}
		return ! $this->allows_site_override() || MultisiteStore::is_key_locked( $path );
	}

	/**
	 * Whether the network option currently allows site overlays.
	 *
	 * @return bool
	 */
	private function allows_site_override(): bool {
		$network = $this->load_option( Schema::NETWORK_SETTINGS );
		return ! empty( $network['allow_site_override'] );
	}

	/**
	 * Keep stored connectivity/modules when allow_site_override is false.
	 *
	 * Recovery_mode stays writable: it is site-scoped, not a network policy overlay.
	 *
	 * @param array<string, mixed> $value Incoming site-overrides document.
	 * @return array<string, mixed>
	 */
	private function preserve_disallowed_policy_segments( array $value ): array {
		$stored_raw = get_option( Schema::SITE_OVERRIDES, array() );
		$stored     = is_array( $stored_raw ) ? $stored_raw : array();

		if ( array_key_exists( 'connectivity', $value ) || array_key_exists( 'modules', $value ) || array_key_exists( 'profile', $value ) ) {
			$this->warn( 'Site overrides ignored because allow_site_override is false.', array() );
		}

		foreach ( array( 'connectivity', 'modules', 'profile' ) as $key ) {
			if ( array_key_exists( $key, $stored ) ) {
				$value[ $key ] = $stored[ $key ];
			} else {
				unset( $value[ $key ] );
			}
		}

		return $value;
	}

	/**
	 * Whether this path belongs in wpcy_site_overrides on multisite.
	 *
	 * @param string $path Dotted path.
	 * @return bool
	 */
	private function is_override_path( string $path ): bool {
		if ( $this->is_network_only_path( $path ) ) {
			return false;
		}
		$root = explode( '.', $path )[0];
		return in_array( $root, array( 'profile', 'profile_confirmed_at', 'connectivity', 'admin', 'modules', 'recovery_mode' ), true );
	}

	/**
	 * Network-only path: modules.site_blocklist must not enter site overrides.
	 *
	 * @since 4.0.0
	 *
	 * @param string $path Dotted path.
	 */
	private function is_network_only_path( string $path ): bool {
		return 'modules.site_blocklist' === $path || 0 === strpos( $path, 'modules.site_blocklist.' );
	}

	/**
	 * Drop network-only keys from a merged overlay. Does not persist.
	 *
	 * @param array<string, mixed> $overrides Overlay.
	 * @return array<string, mixed>
	 */
	private function strip_network_only_keys( array $overrides ): array {
		if ( isset( $overrides['modules'] ) && is_array( $overrides['modules'] ) ) {
			unset( $overrides['modules']['site_blocklist'] );
		}

		return $overrides;
	}

	/**
	 * Whether the path exists on the effective settings schema.
	 *
	 * @param string $path Dotted path.
	 * @return bool
	 */
	private function is_readable_path( string $path ): bool {
		$schema = $this->is_multisite() ? Schema::network_settings() : Schema::settings();
		return $this->path_in_schema( $path, $schema );
	}

	/**
	 * Whether the path may be written via set().
	 *
	 * @param string $path Dotted path.
	 * @return bool
	 */
	private function is_writable_path( string $path ): bool {
		return $this->is_readable_path( $path );
	}

	/**
	 * Walk schema properties along a dotted path.
	 *
	 * @param string               $path   Dotted path.
	 * @param array<string, mixed> $schema Node.
	 * @return bool
	 */
	private function path_in_schema( string $path, array $schema ): bool {
		$node = $schema;
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! isset( $node['properties'] ) || ! is_array( $node['properties'] ) || ! isset( $node['properties'][ $segment ] ) ) {
				return false;
			}
			$node = $node['properties'][ $segment ];
		}
		return true;
	}

	/**
	 * WordPress multisite flag. False in unit tests unless stubbed.
	 *
	 * @return bool
	 */
	private function is_multisite(): bool {
		return function_exists( 'is_multisite' ) && is_multisite();
	}

	/**
	 * RFC 4122 UUID check used by site_uuid.
	 *
	 * @param string $value Candidate uuid.
	 * @return bool
	 */
	private function is_uuid( string $value ): bool {
		return (bool) preg_match(
			'/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
			$value
		);
	}

	/**
	 * Generate a v4 UUID for first-run identity.
	 *
	 * @return string
	 */
	private function new_uuid(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}
		$data    = random_bytes( 16 );
		$data[6] = chr( ( ord( $data[6] ) & 0x0f ) | 0x40 );
		$data[8] = chr( ( ord( $data[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $data ), 4 ) );
	}

	/**
	 * Seal a credential with sodium secretbox. Ciphertext is Base64.
	 *
	 * @param string $plaintext Secret.
	 * @return string|null Base64 ciphertext.
	 */
	private function encrypt( string $plaintext ) {
		if ( ! function_exists( 'sodium_crypto_secretbox' ) ) {
			return null;
		}
		$key = $this->credential_key();
		if ( null === $key ) {
			return null;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$box   = sodium_crypto_secretbox( $plaintext, $nonce, $key );
		return base64_encode( $nonce . $box ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- sodium ciphertext encoding required by spec §4.
	}

	/**
	 * Open a stored credential. Returns null on failure.
	 *
	 * @param string $stored Base64 ciphertext.
	 * @return string|null
	 */
	private function decrypt( string $stored ) {
		if ( ! function_exists( 'sodium_crypto_secretbox_open' ) ) {
			return null;
		}
		$key = $this->credential_key();
		if ( null === $key ) {
			return null;
		}
		$raw = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- inverse of encrypt().
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$nonce_size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
		if ( strlen( $raw ) < $nonce_size ) {
			return null;
		}
		$nonce = substr( $raw, 0, $nonce_size );
		$box   = substr( $raw, $nonce_size );
		$plain = sodium_crypto_secretbox_open( $box, $nonce, $key );
		return is_string( $plain ) ? $plain : null;
	}

	/**
	 * Key from resolved WordPress auth salt (fail-closed without hardcoded production fallback).
	 *
	 * @return string|null
	 */
	private function credential_key(): ?string {
		$salt = \WenPai\ChinaYes\Providers\SecretBox::resolve_auth_salt();
		if ( null === $salt ) {
			return null;
		}
		return hash( 'sha256', $salt, true );
	}

	/**
	 * Forget which Validator warnings were logged. For tests and long-running
	 * processes that want warnings again.
	 *
	 * @since 4.0.0
	 */
	public static function reset_warning_dedupe(): void {
		self::$emitted_warnings = array();
	}

	/**
	 * Forward Validator warnings to the optional logger, once per
	 * option|path|message in this process.
	 *
	 * @param string $option Option the warnings came from.
	 * @return void
	 */
	private function emit_validator_warnings( string $option ): void {
		foreach ( $this->validator->warnings() as $warning ) {
			$key = $option . '|' . $warning['path'] . '|' . $warning['message'];
			if ( isset( self::$emitted_warnings[ $key ] ) ) {
				continue;
			}
			self::$emitted_warnings[ $key ] = true;
			$this->warn(
				'Unknown or invalid config key discarded.',
				array(
					'path'   => $warning['path'],
					'reason' => $warning['message'],
				)
			);
		}
	}

	/**
	 * Log at warning. Context must not contain credentials.
	 *
	 * @param string               $message English log line. No secrets.
	 * @param array<string, mixed> $context Path / reason only.
	 * @return void
	 */
	private function warn( string $message, array $context ): void {
		if ( null === $this->logger ) {
			return;
		}
		call_user_func( $this->logger, 'warning', $message, $context );
	}
}
