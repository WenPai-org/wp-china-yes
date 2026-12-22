<?php
/**
 * 4-Verb AI Agent Ability contract helper with native Multisite provenance.
 *
 * @package WenPai\PluginCore\Abilities
 * @since   0.2.0
 */

namespace WenPai\PluginCore\Abilities;

use WenPai\PluginCore\Storage\MultisiteOptionStore;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Stateless helper for 4-Verb Ability schemas, provenance, and remediation errors.
 */
final class AbilityContract {

	public const VERB_STATUS   = 'status';
	public const VERB_SCHEMA   = 'schema';
	public const VERB_PLAN     = 'plan-change';
	public const VERB_APPLY    = 'apply-change';
	public const VERB_ROLLBACK = 'rollback';

	public const SCOPE_SITE    = 'site';
	public const SCOPE_NETWORK = 'network';

	public const PROVENANCE_CONSTANT        = 'constant';
	public const PROVENANCE_NETWORK_LOCKED  = 'network_locked';
	public const PROVENANCE_NETWORK_DEFAULT = 'network_default';
	public const PROVENANCE_SITE_OVERRIDE   = 'site_override';
	public const PROVENANCE_DEFAULT         = 'default';

	public const SECRET_KEY_PATTERN = '/(?:secret|password|passwd|token|api_key|apikey|private_key|access_key|auth_key)/i';

	/**
	 * Build a structured WP_Error with machine-actionable remediation hint.
	 *
	 * @param string               $code        Stable error code.
	 * @param string               $message     Human-readable message.
	 * @param string               $remediation Remediation hint for agents/admins.
	 * @param array<string, mixed> $extra       Optional extra metadata.
	 * @return \WP_Error
	 */
	public static function error( string $code, string $message, string $remediation, array $extra = array() ): \WP_Error {
		$data = array_merge( array( 'status' => 400 ), $extra, array( 'remediation' => trim( $remediation ) ) );
		return new \WP_Error( trim( $code ), trim( $message ), $data );
	}

	/**
	 * Build schema payload attaching multisite provenance and editability to every field.
	 *
	 * @param string                    $slug       Plugin slug.
	 * @param array<string, mixed>      $field_defs Field definitions keyed by name.
	 * @param MultisiteOptionStore|null $store      Optional MultisiteOptionStore.
	 * @param string                    $scope      Target scope ('site' or 'network').
	 * @param int|null                  $blog_id    Optional blog ID for site scope.
	 * @return array<string, mixed>
	 */
	public static function build_schema_response(
		string $slug,
		array $field_defs,
		?MultisiteOptionStore $store = null,
		string $scope = self::SCOPE_SITE,
		?int $blog_id = null
	): array {
		$clean_slug = (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( trim( $slug ) ) );
		$norm_scope = self::normalize_scope( $scope );
		$resolved   = self::SCOPE_NETWORK === $norm_scope ? 0 : self::resolve_blog_id( $blog_id );
		$inspected  = null !== $store ? $store->inspect_fields() : array();
		$store_mode = null !== $store ? $store->get_mode() : null;
		$fields     = array();

		foreach ( $field_defs as $key => $def ) {
			$key_str = trim( (string) $key );
			if ( '' === $key_str ) {
				continue;
			}
			$meta       = is_array( $def ) ? $def : array();
			$live       = isset( $inspected[ $key_str ] ) && is_array( $inspected[ $key_str ] ) ? $inspected[ $key_str ] : null;
			$provenance = null !== $live && isset( $live['source'] ) ? self::map_provenance( (string) $live['source'] ) : self::PROVENANCE_DEFAULT;
			$is_secret  = ! empty( $meta['secret'] ) || 1 === preg_match( self::SECRET_KEY_PATTERN, $key_str );
			$entry      = array_merge(
				$meta,
				array(
					'provenance'                => $provenance,
					'editable_in_current_scope' => self::is_editable_in_scope( $provenance, $norm_scope, $store_mode, ! empty( $meta['readonly'] ) ),
				)
			);
			if ( null !== $live ) {
				if ( $is_secret ) {
					$entry['configured'] = ! empty( $live['value'] );
					unset( $entry['current_value'] );
				} else {
					$entry['current_value'] = $live['value'];
				}
			}
			$fields[ $key_str ] = $entry;
		}

		return array(
			'plugin'  => '' !== $clean_slug ? $clean_slug : 'wenpai',
			'scope'   => $norm_scope,
			'blog_id' => $resolved,
			'verbs'   => array( self::VERB_STATUS, self::VERB_SCHEMA, self::VERB_PLAN, self::VERB_APPLY, self::VERB_ROLLBACK ),
			'fields'  => $fields,
		);
	}

	/**
	 * Normalize scope string to 'site' or 'network'.
	 *
	 * @param string $scope Raw scope.
	 * @return string
	 */
	public static function normalize_scope( string $scope ): string {
		return self::SCOPE_NETWORK === strtolower( trim( $scope ) ) ? self::SCOPE_NETWORK : self::SCOPE_SITE;
	}

	/**
	 * Resolve effective blog ID for site scope.
	 *
	 * @param int|null $blog_id Optional explicit blog ID.
	 * @return int
	 */
	public static function resolve_blog_id( ?int $blog_id = null ): int {
		if ( null !== $blog_id && $blog_id > 0 ) {
			return $blog_id;
		}
		return function_exists( 'get_current_blog_id' ) ? max( 1, (int) get_current_blog_id() ) : 1;
	}

	/**
	 * Map OptionMergeHelper source to canonical 4-Verb provenance value.
	 *
	 * @param string $source Raw source string.
	 * @return string
	 */
	public static function map_provenance( string $source ): string {
		$clean = strtolower( trim( $source ) );
		if ( 'site' === $clean || self::PROVENANCE_SITE_OVERRIDE === $clean ) {
			return self::PROVENANCE_SITE_OVERRIDE;
		}
		$valid = array( self::PROVENANCE_CONSTANT, self::PROVENANCE_NETWORK_LOCKED, self::PROVENANCE_NETWORK_DEFAULT, self::PROVENANCE_DEFAULT );
		return in_array( $clean, $valid, true ) ? $clean : self::PROVENANCE_DEFAULT;
	}

	/**
	 * Determine whether a field is editable in the requested scope.
	 *
	 * @param string      $provenance     Canonical provenance value.
	 * @param string      $scope          Target scope ('site' or 'network').
	 * @param string|null $store_mode     Optional store mode.
	 * @param bool        $field_readonly Explicit schema readonly flag.
	 * @return bool
	 */
	public static function is_editable_in_scope( string $provenance, string $scope, ?string $store_mode = null, bool $field_readonly = false ): bool {
		if ( $field_readonly || self::PROVENANCE_CONSTANT === $provenance ) {
			return false;
		}
		if ( self::SCOPE_NETWORK === $scope ) {
			return MultisiteOptionStore::MODE_SITE_ONLY !== $store_mode;
		}
		return MultisiteOptionStore::MODE_NETWORK_ONLY !== $store_mode && self::PROVENANCE_NETWORK_LOCKED !== $provenance;
	}
}
