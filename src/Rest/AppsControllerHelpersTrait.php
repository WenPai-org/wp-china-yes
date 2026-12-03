<?php
/**
 * AppsController gating, entitlement, context, and request-parsing helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Apps\DataStore;
use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AppsController gating, entitlement, context, and request-parsing helpers.
 */
trait AppsControllerHelpersTrait {

	/**
	 * App exists and lists $permission.
	 *
	 * @param WP_REST_Request $request    Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @param string          $permission Manifest permission.
	 * @return true|WP_Error
	 */
	private function gate( WP_REST_Request $request, string $permission ) {
		$id = $this->app_id( $request );
		if ( ! $this->registry->has( $id ) ) {
			return RestError::make(
				'wpcy_apps_unknown_app',
				__( '暂时无法打开该小工具，请刷新目录后重试。', 'wp-china-yes' ),
				404
			);
		}
		if ( ! $this->registry->allows( $id, $permission ) ) {
			return RestError::make(
				'wpcy_apps_forbidden_permission',
				__( '暂时无法完成该操作，该小工具没有相应权限。', 'wp-china-yes' ),
				403
			);
		}

		$manifest = $this->registry->get( $id );
		$needs    = in_array( $permission, array( 'data:write', 'data:delete' ), true );
		$denied   = $this->entitlement_denied( is_array( $manifest ) ? $manifest : array(), $needs );
		if ( is_wp_error( $denied ) ) {
			return $denied;
		}

		return true;
	}

	/**
	 * Paid without a row, or exhausted when the request spends quota.
	 *
	 * @param array<string, mixed> $manifest Manifest.
	 * @param bool                 $needs_quota Whether this request spends quota.
	 * @return WP_Error|null
	 */
	private function entitlement_denied( array $manifest, bool $needs_quota ) {
		$tier = isset( $manifest['tier'] ) && is_string( $manifest['tier'] ) ? $manifest['tier'] : 'free';
		$eid  = isset( $manifest['entitlement'] ) && is_string( $manifest['entitlement'] ) ? $manifest['entitlement'] : '';

		if ( 'free' === $tier ) {
			return null;
		}

		$row = '' !== $eid ? $this->entitlements->get( $eid ) : null;
		if ( ! is_array( $row ) ) {
			if ( 'paid' === $tier ) {
				return RestError::make(
					'wpcy_apps_entitlement_required',
					__( '暂时无法使用该小工具，请先获取权益。', 'wp-china-yes' ),
					403
				);
			}
			return null;
		}

		$status = isset( $row['status'] ) && is_string( $row['status'] ) ? $row['status'] : '';
		if ( $needs_quota && 'exhausted' === $status ) {
			return RestError::make(
				'wpcy_apps_quota_exceeded',
				__( '暂时无法使用该小工具，本期额度已用尽。', 'wp-china-yes' ),
				403
			);
		}
		if ( $needs_quota && 'expired' === $status ) {
			return RestError::make(
				'wpcy_apps_entitlement_required',
				__( '暂时无法使用该小工具，请先获取权益。', 'wp-china-yes' ),
				403
			);
		}

		return null;
	}

	/**
	 * Entitlement summary for list and GET /entitlement.
	 *
	 * @param array<string, mixed> $manifest Manifest.
	 * @return array<string, mixed>
	 */
	private function entitlement_summary( array $manifest ): array {
		$tier = isset( $manifest['tier'] ) && is_string( $manifest['tier'] ) ? $manifest['tier'] : 'free';
		$eid  = isset( $manifest['entitlement'] ) && is_string( $manifest['entitlement'] ) ? $manifest['entitlement'] : '';
		if ( 'free' === $tier || '' === $eid ) {
			return array(
				'status' => 'active',
				'quota'  => array(
					'limit'     => null,
					'used'      => null,
					'period'    => null,
					'resets_at' => null,
				),
			);
		}

		$row = $this->entitlements->get( $eid );
		if ( ! is_array( $row ) ) {
			return array(
				'status' => 'expired',
				'quota'  => array(
					'limit'     => null,
					'used'      => null,
					'period'    => null,
					'resets_at' => null,
				),
			);
		}

		$status = isset( $row['status'] ) && is_string( $row['status'] ) ? $row['status'] : 'exhausted';
		$quota  = isset( $row['quota'] ) && is_array( $row['quota'] ) ? $row['quota'] : array();
		return array(
			'status' => $status,
			'quota'  => array(
				'limit'     => $quota['limit'] ?? null,
				'used'      => $quota['used'] ?? null,
				'period'    => $quota['period'] ?? null,
				'resets_at' => $quota['resets_at'] ?? null,
			),
		);
	}

	/**
	 * Site context. No roles, no email.
	 *
	 * @return array<string, mixed>
	 */
	private function site_context(): array {
		if ( is_callable( $this->context ) ) {
			$provided = call_user_func( $this->context );
			return is_array( $provided ) ? $provided : array();
		}
		if ( is_array( $this->context ) ) {
			return $this->context;
		}

		$plugins = array();
		if ( function_exists( 'get_option' ) ) {
			$stored = get_option( 'active_plugins', array() );
			if ( is_array( $stored ) ) {
				foreach ( $stored as $slug ) {
					if ( is_string( $slug ) && '' !== $slug ) {
						$plugins[] = $slug;
					}
				}
			}
		}

		return array(
			'site_url'       => function_exists( 'site_url' ) ? site_url() : '',
			'wp_version'     => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '',
			'locale'         => function_exists( 'get_locale' ) ? get_locale() : 'en_US',
			'is_multisite'   => function_exists( 'is_multisite' ) ? is_multisite() : false,
			'user_can'       => array(
				'manage_options' => function_exists( 'current_user_can' ) ? current_user_can( 'manage_options' ) : false,
			),
			'active_plugins' => $plugins,
		);
	}

	/**
	 * App id from the route.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	private function app_id( WP_REST_Request $request ): string {
		$id = $request->get_param( 'id' );
		return is_string( $id ) ? $id : '';
	}

	/**
	 * Validated data key, or wpcy_apps_key_invalid.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return string|WP_Error
	 */
	private function data_key( WP_REST_Request $request ) {
		$key = $request->get_param( 'key' );
		$key = is_string( $key ) ? $key : '';
		if ( ! DataStore::key_valid( $key ) ) {
			return RestError::make(
				'wpcy_apps_key_invalid',
				__( '暂时无法保存该数据，请检查键名后重试。', 'wp-china-yes' ),
				400
			);
		}
		return $key;
	}

	/**
	 * Raw HTTP body when the request exposes it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	private function raw_body( WP_REST_Request $request ): string {
		$body = $request->get_body();
		if ( '' !== $body ) {
			return $body;
		}
		$json = $request->get_json_params();
		if ( array() === $json ) {
			return '';
		}
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $json ) : json_encode( $json ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- unit bootstrap has no wp_json_encode.
		return is_string( $encoded ) ? $encoded : '';
	}

	/**
	 * PUT JSON value. Route params are not stored.
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return mixed
	 */
	private function put_value( WP_REST_Request $request ) {
		$json = $request->get_json_params();
		if ( array() !== $json ) {
			if ( array_key_exists( 'value', $json ) ) {
				return $json['value'];
			}
			return $json;
		}
		if ( null !== $request->get_param( 'value' ) ) {
			return $request->get_param( 'value' );
		}
		return null;
	}
}
