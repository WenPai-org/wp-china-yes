<?php
/**
 * DocumentWriter normalization, merge, profile-switch, and blocklist helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Admin\AgencyMode;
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
	 * Normalize incoming `admin.promo_exempt_slugs` (lowercase, trimmed, deduplicated plugin slugs).
	 *
	 * @since 4.1.0
	 *
	 * @param array<string, mixed> $incoming PUT body.
	 * @return array<string, mixed>
	 */
	private function normalize_incoming_admin( array $incoming ): array {
		if ( ! isset( $incoming['admin'] ) || ! is_array( $incoming['admin'] ) ) {
			return $incoming;
		}
		if ( ! array_key_exists( 'promo_exempt_slugs', $incoming['admin'] ) ) {
			return $incoming;
		}
		$raw = $incoming['admin']['promo_exempt_slugs'];
		if ( ! is_array( $raw ) ) {
			return $incoming;
		}
		$clean = array();
		foreach ( $raw as $item ) {
			if ( ! is_string( $item ) ) {
				continue;
			}
			$slug = preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $item ) ) );
			if ( is_string( $slug ) && '' !== $slug ) {
				$clean[] = substr( $slug, 0, 128 );
			}
		}
		$incoming['admin']['promo_exempt_slugs'] = array_values( array_unique( $clean ) );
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
		$from           = isset( $current['profile'] ) && is_string( $current['profile'] )
			? $current['profile']
			: 'domestic';
		$target_profile = ( isset( $incoming['profile'] ) && is_string( $incoming['profile'] ) && in_array( $incoming['profile'], Schema::PROFILES, true ) )
			? $incoming['profile']
			: $from;
		$was_auto       = ! isset( $current['connectivity']['auto_recommend'] ) || (bool) $current['connectivity']['auto_recommend'];
		$turning_auto   = ! $was_auto && isset( $incoming['connectivity']['auto_recommend'] ) && true === $incoming['connectivity']['auto_recommend'];
		$force_defaults = ! empty( $incoming['apply_defaults'] ) || $turning_auto;

		if ( $target_profile === $from && ! $force_defaults ) {
			return $current;
		}

		return Profile::apply_to( $current, $target_profile );
	}

	/**
	 * When `apply_defaults` is true or `connectivity.auto_recommend` transitions from false to true,
	 * strip stale manual overrides so the active profile recommendation matrix wins cleanly.
	 *
	 * Full-document echoes that keep `auto_recommend=true` without `apply_defaults` are left intact.
	 *
	 * @param array<string, mixed> $current  Stored document before PUT.
	 * @param array<string, mixed> $incoming PUT body.
	 * @return array<string, mixed>
	 */
	private function strip_manual_connectivity_if_auto( array $current, array $incoming ): array {
		if ( ! isset( $incoming['connectivity'] ) || ! is_array( $incoming['connectivity'] ) ) {
			return $incoming;
		}
		$was_auto     = ! isset( $current['connectivity']['auto_recommend'] ) || (bool) $current['connectivity']['auto_recommend'];
		$turning_auto = ! $was_auto && true === ( $incoming['connectivity']['auto_recommend'] ?? null );
		$explicit_req = ! empty( $incoming['apply_defaults'] ) && true === ( $incoming['connectivity']['auto_recommend'] ?? null );
		if ( ! $turning_auto && ! $explicit_req ) {
			return $incoming;
		}
		unset(
			$incoming['connectivity']['wordpress_org'],
			$incoming['connectivity']['public_assets'],
			$incoming['connectivity']['avatar'],
			$incoming['connectivity']['heartbeat'],
			$incoming['connectivity']['dashboard_feeds'],
			$incoming['connectivity']['icon_photos'],
			$incoming['connectivity']['captcha'],
			$incoming['connectivity']['woocommerce']
		);
		return $incoming;
	}

	/**
	 * Auto-generate a 20-char URL-safe `agency_key` when enabling `agency_mode` without one.
	 *
	 * @param array<string, mixed> $current  Stored document.
	 * @param array<string, mixed> $incoming PUT body.
	 * @return array<string, mixed>
	 */
	private function prepare_agency_key( array $current, array $incoming ): array {
		if ( ! isset( $incoming['admin']['whitelabel'] ) || ! is_array( $incoming['admin']['whitelabel'] ) ) {
			return $incoming;
		}
		$wl_in     = $incoming['admin']['whitelabel'];
		$wl_cur    = isset( $current['admin']['whitelabel'] ) && is_array( $current['admin']['whitelabel'] )
			? $current['admin']['whitelabel']
			: array();
		$agency_on = array_key_exists( 'agency_mode', $wl_in ) ? ! empty( $wl_in['agency_mode'] ) : ! empty( $wl_cur['agency_mode'] );
		$key_in    = array_key_exists( 'agency_key', $wl_in ) && is_string( $wl_in['agency_key'] ) ? trim( $wl_in['agency_key'] ) : null;
		$key_cur   = isset( $wl_cur['agency_key'] ) && is_string( $wl_cur['agency_key'] ) ? trim( $wl_cur['agency_key'] ) : '';

		if ( '' === $key_in && '' !== $key_cur ) {
			$incoming['admin']['whitelabel']['agency_key'] = $key_cur;
			$effective                                     = $key_cur;
		} else {
			$effective = null !== $key_in ? $key_in : $key_cur;
		}

		if ( $agency_on && '' === $effective ) {
			$incoming['admin']['whitelabel']['agency_key'] = AgencyMode::generate_key( 20 );
		}

		return $incoming;
	}

	/**
	 * Issue a 12-hour agency unlock session to the admin who just enabled or rotated Agency Mode.
	 *
	 * Prevents self-lockout immediately after saving settings.
	 *
	 * @param array<string, mixed> $clean Persisted settings document.
	 */
	private function grant_agency_session_after_save( array $clean ): void {
		if ( ! AgencyMode::is_active( $clean ) ) {
			return;
		}
		$key = \WenPai\ChinaYes\Admin\WhiteLabel::resolve( $clean )['agency_key'];
		if ( AgencyMode::is_valid_key( $key ) ) {
			AgencyMode::grant_session( $key );
		}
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
