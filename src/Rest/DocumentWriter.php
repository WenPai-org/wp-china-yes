<?php
/**
 * Merge + schema-check + persist for PUT /settings and /network-settings.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Config\MultisiteStore;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Admin\AgencyMode;
use WenPai\ChinaYes\Config\Validator;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Unknown keys are dropped (warning). Type/enum failures are 400.
 */
final class DocumentWriter {
	use DocumentWriterHelpersTrait;

	/**
	 * Roots that belong to the network document on multisite.
	 *
	 * @since 4.0.0
	 */
	private const NETWORK_ROOTS = array( 'data_residency', 'apps', 'diagnostics' );

	/**
	 * Subsite override roots refused while allow_site_override is false.
	 *
	 * @since 4.0.0
	 */
	private const LOCKABLE_ROOTS = array( 'profile', 'connectivity', 'modules', 'admin' );

	/**
	 * Settings access.
	 *
	 * @var Repository
	 */
	private Repository $repository;

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository $repository Settings access.
	 */
	public function __construct( Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Settings access used by SettingsController for read-only stamps.
	 *
	 * @since 4.0.0
	 */
	public function repository(): Repository {
		return $this->repository;
	}

	/**
	 * Merge $incoming into $current, validate, persist. True or WP_Error.
	 *
	 * @since 4.0.0
	 *
	 * @param string               $option   Option name.
	 * @param array<string, mixed> $current  Existing document.
	 * @param mixed                $incoming PUT body.
	 * @return true|WP_Error
	 */
	public function put( string $option, array $current, $incoming ) {
		if ( ! is_array( $incoming ) || $this->is_list( $incoming ) ) {
			return RestError::invalid_schema();
		}

		if ( $this->has_site_blocklist( $incoming ) && $this->site_blocklist_forbidden( $option ) ) {
			return RestError::make(
				'wpcy_settings_network_only_key',
				__( '暂时无法保存设置，请检查填写内容后重试。', 'wp-china-yes' ),
				400
			);
		}

		$incoming  = $this->normalize_incoming_avatar( $incoming );
		$incoming  = $this->normalize_incoming_admin( $incoming );
		$incoming  = $this->prepare_agency_key( $current, $incoming );
		$incoming  = $this->strip_manual_connectivity_if_auto( $current, $incoming );
		$current   = $this->apply_profile_switch( $current, $incoming );
		$merged    = $this->deep_merge( $current, $incoming );
		$validator = new Validator();
		$clean     = $validator->sanitize( $merged, $option );

		if ( $this->schema_failed( $validator->warnings() ) ) {
			return RestError::invalid_schema();
		}

		$blocked = $this->reject_protected_blocklist( $incoming, $clean );
		if ( is_wp_error( $blocked ) ) {
			return $blocked;
		}

		$this->repository->save_option( $option, $clean );
		$this->grant_agency_session_after_save( $clean );
		return true;
	}

	/**
	 * PUT /settings. Single-site writes wpcy_settings; multisite writes
	 * site overrides only, never the network option or an unread wpcy_settings.
	 *
	 * On multisite the whole request is refused (nothing saved) when it changes a
	 * network-scope root (403 wpcy_settings_network_scope) or, while the network
	 * has allow_site_override=false, a locked root (409 wpcy_settings_locked).
	 * data.fields lists the refused roots. Roots sent with their current value
	 * are ignored, so a full-document PUT that only edits other keys succeeds.
	 *
	 * These checks apply to every site of a multisite network, including the
	 * main site, and to every caller, including super admins. That is on
	 * purpose: network-scope roots may only be changed through PUT
	 * /network-settings (manage_network_options, NetworkSettingsController),
	 * so PUT /settings is never a network write path, whoever calls it and on
	 * whichever site. Super admins use /network-settings for those roots.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $incoming PUT body.
	 * @return true|WP_Error
	 */
	public function put_site( $incoming ) {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return $this->put( Schema::SETTINGS, $this->stored_site_document(), $incoming );
		}

		if ( ! is_array( $incoming ) || $this->is_list( $incoming ) ) {
			return RestError::invalid_schema();
		}

		$incoming  = $this->normalize_incoming_avatar( $incoming );
		$incoming  = $this->normalize_incoming_admin( $incoming );
		$before    = $this->stored_site_document();
		$incoming  = $this->prepare_agency_key( $before, $incoming );
		$incoming  = $this->strip_manual_connectivity_if_auto( $before, $incoming );
		$current   = $this->apply_profile_switch( $before, $incoming );
		$merged    = $this->deep_merge( $current, $incoming );
		$validator = new Validator();
		$clean     = $validator->sanitize( $merged, Schema::NETWORK_SETTINGS );
		if ( $this->schema_failed( $validator->warnings() ) ) {
			return RestError::invalid_schema();
		}

		// Only changed values count: a full-document PUT echoes untouched locked / network roots.
		$baseline = ( new Validator() )->sanitize( $before, Schema::NETWORK_SETTINGS );

		// modules.site_blocklist is network-only (决定 A2): subsites may not store it in overrides either.
		if ( $this->has_site_blocklist( $incoming ) ) {
			if ( ( $clean['modules']['site_blocklist'] ?? null ) !== ( $baseline['modules']['site_blocklist'] ?? null ) ) {
				return RestError::make(
					'wpcy_settings_network_only_key',
					__( '暂时无法保存设置，请检查填写内容后重试。', 'wp-china-yes' ),
					400
				);
			}
			unset( $incoming['modules']['site_blocklist'] );
		}

		$network_fields = $this->changed_roots( self::NETWORK_ROOTS, $incoming, $clean, $baseline );
		if ( array() !== $network_fields ) {
			return RestError::make(
				'wpcy_settings_network_scope',
				__( '这些设置只能在网络后台修改。', 'wp-china-yes' ),
				403,
				array( 'fields' => $network_fields )
			);
		}

		$locked        = false === $this->repository->get( 'allow_site_override', true );
		$locked_fields = $locked ? $this->changed_roots( self::LOCKABLE_ROOTS, $incoming, $clean, $baseline ) : array();
		if ( array() !== $locked_fields ) {
			return RestError::make(
				'wpcy_settings_locked',
				__( '网络管理员已锁定这些设置，子站点暂时无法修改。', 'wp-china-yes' ),
				409,
				array( 'fields' => $locked_fields )
			);
		}

		$locked_key_fields = MultisiteStore::changed_locked_keys( $clean, $baseline );
		if ( array() !== $locked_key_fields ) {
			return RestError::make(
				'wpcy_settings_locked',
				__( '网络管理员已锁定这些设置，子站点暂时无法修改。', 'wp-china-yes' ),
				409,
				array( 'fields' => $locked_key_fields )
			);
		}

		// Unchanged network / locked roots are ignored, never stored as overrides.
		foreach ( $locked ? array_merge( self::NETWORK_ROOTS, self::LOCKABLE_ROOTS ) : self::NETWORK_ROOTS as $key ) {
			unset( $incoming[ $key ] );
		}
		unset( $clean['modules']['site_blocklist'] );

		// Only $override_roots are copied into site overrides. allow_site_override is
		// neither a network root (no 403) nor an override root, so a subsite
		// body that carries it is silently dropped: the lock is changed only
		// through /network-settings. Intentional; keep it that way.
		$from            = isset( $before['profile'] ) && is_string( $before['profile'] ) ? $before['profile'] : 'domestic';
		$profile_switch  = isset( $incoming['profile'] ) && is_string( $incoming['profile'] )
			&& in_array( $incoming['profile'], Schema::PROFILES, true )
			&& $incoming['profile'] !== $from;
		$override_roots  = array( 'profile', 'profile_confirmed_at', 'connectivity', 'admin', 'modules', 'recovery_mode' );
		$overrides_touch = $profile_switch;
		$overrides       = array( 'schema_version' => Schema::VERSION );
		$stored_raw      = function_exists( 'get_option' ) ? get_option( Schema::SITE_OVERRIDES, array() ) : array();
		$stored          = is_array( $stored_raw ) ? $stored_raw : array();
		foreach ( $override_roots as $key ) {
			if ( array_key_exists( $key, $stored ) ) {
				$overrides[ $key ] = $stored[ $key ];
			}
		}
		foreach ( $override_roots as $key ) {
			$from_switch = $profile_switch && in_array( $key, array( 'profile', 'connectivity', 'modules' ), true );
			if ( array_key_exists( $key, $incoming ) || $from_switch ) {
				$overrides[ $key ] = $clean[ $key ];
				$overrides_touch   = true;
			}
		}
		if ( $overrides_touch ) {
			$this->repository->save_option( Schema::SITE_OVERRIDES, $overrides );
		}
		$this->grant_agency_session_after_save( $clean );

		return true;
	}

	/**
	 * Site settings document (effective, no identity/credential).
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function site_document(): array {
		return $this->stored_site_document();
	}

	/**
	 * Stored site settings (v2 objects, no REST presentation).
	 *
	 * PUT merge must start from this, not site_document().
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function stored_site_document(): array {
		return $this->repository->all();
	}

	/**
	 * Network settings document. Not merged with site overrides.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function network_document(): array {
		$raw = array();
		if ( function_exists( 'get_site_option' ) ) {
			$loaded = get_site_option( Schema::NETWORK_SETTINGS, array() );
			$raw    = is_array( $loaded ) ? $loaded : array();
		}

		$validator = new Validator();
		return $validator->sanitize( $raw, Schema::NETWORK_SETTINGS );
	}

	/**
	 * Whether Validator warnings include a real schema failure.
	 *
	 * Unknown keys and extra array items are dropped, not rejected.
	 *
	 * @since 4.0.0
	 *
	 * @param array<int, array{path: string, message: string}> $warnings Validator warnings.
	 */
	public function schema_failed( array $warnings ): bool {
		foreach ( $warnings as $warning ) {
			if ( $this->is_drop_warning( $warning['message'] ) ) {
				continue;
			}
			return true;
		}

		return false;
	}
}
