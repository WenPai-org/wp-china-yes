<?php
/**
 * GET / PUT wpcy/v1/network-settings
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Config\MultisiteStore;
use WenPai\ChinaYes\Config\Schema;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Network option. Permission is manage_network_options.
 */
final class NetworkSettingsController {

	/**
	 * Merge / persist helper.
	 *
	 * @var DocumentWriter
	 */
	private DocumentWriter $writer;

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param DocumentWriter $writer Merge / persist helper.
	 */
	public function __construct( DocumentWriter $writer ) {
		$this->writer = $writer;
	}

	/**
	 * Full wpcy_network_settings object.
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_item( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		return RestError::ok( $this->writer->network_document() );
	}

	/**
	 * Validate, persist, return the full network object.
	 *
	 * @since 4.0.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$body        = SettingsController::body( $request );
		$locked_keys = null;
		$hide_menu   = null;
		if ( is_array( $body ) ) {
			if ( array_key_exists( '_wenpai_locked_keys', $body ) && is_array( $body['_wenpai_locked_keys'] ) ) {
				$locked_keys = array_values( array_map( 'strval', $body['_wenpai_locked_keys'] ) );
			}
			unset( $body['_wenpai_locked_keys'] );
			if ( array_key_exists( '_wenpai_hide_subsite_menu', $body ) ) {
				$hide_menu = ! empty( $body['_wenpai_hide_subsite_menu'] );
			}
			unset( $body['_wenpai_hide_subsite_menu'] );
			unset( $body['profile_confirmed_at'] );
			if ( array_key_exists( 'profile', $body ) ) {
				$body['profile_confirmed_at'] = RestError::now();
			}
		}

		$result = $this->writer->put(
			Schema::NETWORK_SETTINGS,
			$this->writer->network_document(),
			$body
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$doc = $this->writer->network_document();
		MultisiteStore::sync_from_network_document( $doc );
		if ( null !== $locked_keys ) {
			MultisiteStore::set_locked_keys( $locked_keys );
		}
		if ( null !== $hide_menu ) {
			MultisiteStore::set_subsite_menu_hidden( $hide_menu );
		}

		return RestError::ok( $doc );
	}
}
