<?php
/**
 * REST endpoints for cached wallet status and recharge card redemption.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Rest;

use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningModule;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves GET /wallet/status and POST /wallet/redeem on wpcy/v1.
 */
final class WalletController {

	/**
	 * Service provisioning and wallet module.
	 *
	 * @var ServiceProvisioningModule
	 */
	private ServiceProvisioningModule $provisioning;

	/**
	 * Constructor.
	 *
	 * @since 4.1.0
	 *
	 * @param Repository|null                $repository   Identity repository.
	 * @param ServiceProvisioningModule|null $provisioning Provisioning module. Null builds default.
	 * @param Logger|null                    $logger       Failure sink.
	 */
	public function __construct( $repository = null, $provisioning = null, $logger = null ) {
		if ( $provisioning instanceof ServiceProvisioningModule ) {
			$this->provisioning = $provisioning;
			return;
		}

		$repo               = $repository instanceof Repository ? $repository : new Repository( $logger );
		$this->provisioning = new ServiceProvisioningModule( $repo, $logger );
	}

	/**
	 * GET /wallet/status: read-only cached identity wallet snapshot (zero blocking HTTP).
	 *
	 * @since 4.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response
	 */
	public function get_status( WP_REST_Request $request ): WP_REST_Response {
		unset( $request );
		$identity = $this->provisioning->filter_site_identity();

		return RestError::ok(
			array(
				'bound'         => $identity['bound'],
				'wallet_status' => $identity['wallet_status'],
			)
		);
	}

	/**
	 * POST /wallet/redeem: redeem a WP-CASH / WP-GIFT / WP-PROMO card code.
	 *
	 * @since 4.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function redeem( WP_REST_Request $request ) {
		$json   = $request->get_json_params();
		$params = array() !== $json ? $json : $request->get_params();

		$code           = isset( $params['code'] ) && is_string( $params['code'] ) ? $params['code'] : '';
		$source_service = isset( $params['source_service'] ) && is_string( $params['source_service'] ) && '' !== trim( $params['source_service'] )
			? $params['source_service']
			: 'wp-china-yes';

		$result = $this->provisioning->redeem_card( $code, $source_service );
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return RestError::make(
				(string) $result->get_error_code(),
				(string) $result->get_error_message(),
				$status
			);
		}

		return RestError::ok( $result );
	}
}
