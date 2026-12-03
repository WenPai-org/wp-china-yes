<?php
/**
 * DocumentWriter normalization, merge, profile-switch, and blocklist helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Config\Profile;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Config\Validator;
use WenPai\ChinaYes\Privacy\SiteBlocklist\Repository as BlocklistRepository;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * DocumentWriter normalization, merge, profile-switch, and blocklist helpers.
 */
trait DocumentWriterHelpersTrait {

	/**
	 * Drop-not-reject warning text from Validator.
	 *
	 * @param string $message Warning text.
	 */
	private function is_drop_warning( string $message ): bool {
		if ( false !== strpos( $message, 'Unknown key discarded' ) ) {
			return true;
		}
		if ( false !== strpos( $message, 'extra entries discarded' ) ) {
			return true;
		}
		if ( false !== strpos( $message, 'Array item missing required keys' ) ) {
			return true;
		}

		return false;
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
	 * Accept a leftover {admin,frontend} PUT body and collapse it to one enum.
	 *
	 * Invalid strings stay for Validator so they remain wpcy_invalid_schema.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $incoming PUT body.
	 * @return array<string, mixed>
	 */
	private function normalize_incoming_avatar( array $incoming ): array {
		if ( ! isset( $incoming['connectivity'] ) || ! is_array( $incoming['connectivity'] ) ) {
			return $incoming;
		}
		if ( ! array_key_exists( 'avatar', $incoming['connectivity'] ) ) {
			return $incoming;
		}

		$avatar = $incoming['connectivity']['avatar'];
		if ( is_string( $avatar ) ) {
			return $incoming;
		}
		if ( ! is_array( $avatar ) ) {
			return $incoming;
		}

		$incoming['connectivity']['avatar'] = self::collapse_avatar_value( $avatar );

		return $incoming;
	}

	/**
	 * Collapse a leftover split avatar object into one enum.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $avatar Split avatar.
	 */
	public static function collapse_avatar_value( array $avatar ): string {
		$admin    = isset( $avatar['admin'] ) && is_string( $avatar['admin'] ) ? $avatar['admin'] : '';
		$frontend = isset( $avatar['frontend'] ) && is_string( $avatar['frontend'] ) ? $avatar['frontend'] : '';
		foreach ( array( $admin, $frontend ) as $mode ) {
			if ( in_array( $mode, Schema::AVATAR, true ) && 'off' !== $mode ) {
				return $mode;
			}
		}
		if ( in_array( $admin, Schema::AVATAR, true ) ) {
			return $admin;
		}
		if ( in_array( $frontend, Schema::AVATAR, true ) ) {
			return $frontend;
		}

		return 'cravatar_cn';
	}

	/**
	 * When PUT profile differs from current, reset D2 connectivity keys first.
	 *
	 * Remaining incoming fields overlay those defaults (per-item override).
	 *
	 * @param array<string, mixed> $current  Stored document.
	 * @param array<string, mixed> $incoming PUT body.
	 * @return array<string, mixed>
	 */
	private function apply_profile_switch( array $current, array $incoming ): array {
		if ( ! isset( $incoming['profile'] ) || ! is_string( $incoming['profile'] ) ) {
			return $current;
		}
		if ( ! in_array( $incoming['profile'], Schema::PROFILES, true ) ) {
			return $current;
		}

		$from = isset( $current['profile'] ) && is_string( $current['profile'] )
			? $current['profile']
			: 'domestic';
		if ( $incoming['profile'] === $from ) {
			return $current;
		}

		return Profile::apply_to( $current, $incoming['profile'] );
	}

	/**
	 * Roots from $roots that the PUT body names with a value different from the effective one.
	 *
	 * @since 4.0.0
	 *
	 * @param array<int, string>   $roots    Candidate roots.
	 * @param array<string, mixed> $incoming PUT body.
	 * @param array<string, mixed> $clean    Sanitized merge.
	 * @param array<string, mixed> $baseline Sanitized effective document before the PUT.
	 * @return array<int, string>
	 */
	private function changed_roots( array $roots, array $incoming, array $clean, array $baseline ): array {
		$changed = array();
		foreach ( $roots as $key ) {
			if ( ! array_key_exists( $key, $incoming ) ) {
				continue;
			}
			if ( ( $clean[ $key ] ?? null ) !== ( $baseline[ $key ] ?? null ) ) {
				$changed[] = $key;
			}
		}

		return $changed;
	}

	/**
	 * Whether PUT body includes the network-only site_blocklist segment.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $incoming PUT body.
	 */
	private function has_site_blocklist( array $incoming ): bool {
		return isset( $incoming['modules'] ) && is_array( $incoming['modules'] ) && array_key_exists( 'site_blocklist', $incoming['modules'] );
	}

	/**
	 * L0 hosts in modules.site_blocklist reject the whole PUT. Does not persist.
	 *
	 * Runs after sanitize so schema failures stay wpcy_invalid_schema.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $incoming PUT body.
	 * @param array<string, mixed> $clean    Sanitized merge.
	 * @return WP_Error|null
	 */
	private function reject_protected_blocklist( array $incoming, array $clean ) {
		if ( ! $this->has_site_blocklist( $incoming ) ) {
			return null;
		}

		if ( ! isset( $clean['modules']['site_blocklist'] ) || ! is_array( $clean['modules']['site_blocklist'] ) ) {
			return null;
		}

		$list    = new BlocklistRepository( $this->repository );
		$checked = $list->validate( $clean['modules']['site_blocklist'] );
		if ( ! is_wp_error( $checked ) ) {
			return null;
		}

		if ( 'wpcy_blocklist_protected_host' === $checked->get_error_code() ) {
			return RestError::make(
				'wpcy_blocklist_protected_host',
				$checked->get_error_message(),
				400
			);
		}

		return $checked;
	}

	/**
	 * Site blocklist may not be written via site overrides or a subsite /settings PUT.
	 *
	 * @since 4.0.0
	 *
	 * @param string $option Option name.
	 */
	private function site_blocklist_forbidden( string $option ): bool {
		if ( Schema::SITE_OVERRIDES === $option ) {
			return true;
		}

		return Schema::SETTINGS === $option && function_exists( 'is_multisite' ) && is_multisite();
	}

	/**
	 * Whether $value is a JSON array (0-based list).
	 *
	 * @param array<int|string, mixed> $value Candidate.
	 */
	private function is_list( array $value ): bool {
		if ( array() === $value ) {
			return false;
		}

		return array_keys( $value ) === range( 0, count( $value ) - 1 );
	}
}
