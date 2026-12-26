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
	 * Settings and multisite policy repository.
	 *
	 * @var Repository
	 */
	private Repository $repository;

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
		$this->repository   = $repository instanceof Repository ? $repository : new Repository( $logger );
		$this->provisioning = $provisioning instanceof ServiceProvisioningModule
			? $provisioning
			: new ServiceProvisioningModule( $this->repository, $logger );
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
	 * Enforces `manage_options` + `X-WP-Nonce` AND multisite `allow_site_override=false` lock server-side.
	 *
	 * @since 4.1.0
	 *
	 * @param WP_REST_Request $request Request.
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 * @return WP_REST_Response|WP_Error
	 */
	public function redeem( WP_REST_Request $request ) {
		$perm = Permissions::manage_options_write( $request );
		if ( is_wp_error( $perm ) ) {
			return $perm;
		}

		if (
			function_exists( 'is_multisite' )
			&& is_multisite()
			&& false === $this->repository->get( 'allow_site_override', true )
			&& ! current_user_can( 'manage_network_options' )
		) {
			return RestError::make(
				'wpcy_network_locked',
				__( '网络管理员已锁定子站点配置，子站管理员无法执行充值卡核销。', 'wp-china-yes' ),
				403
			);
		}

		$json   = $request->get_json_params();
		$params = array() !== $json ? $json : $request->get_params();

		$code           = isset( $params['code'] ) && is_string( $params['code'] ) ? $params['code'] : '';
		$source_service = isset( $params['source_service'] ) && is_string( $params['source_service'] ) && '' !== trim( $params['source_service'] )
			? $params['source_service']
			: 'wp-china-yes';

		$idempotency_key = '';
		if ( isset( $params['idempotency_key'] ) && is_string( $params['idempotency_key'] ) ) {
			$idempotency_key = trim( $params['idempotency_key'] );
		}
		if ( '' === $idempotency_key ) {
			$header_idem = $request->get_header( 'Idempotency-Key' );
			if ( is_string( $header_idem ) ) {
				$idempotency_key = trim( $header_idem );
			}
		}

		$nonce   = $request->get_header( 'X-WP-Nonce' );
		$context = array(
			'method'       => 'POST',
			'nonce'        => is_string( $nonce ) ? $nonce : '',
			'nonce_action' => 'wp_rest',
		);
		if ( '' !== $idempotency_key ) {
			$context['idempotency_key'] = $idempotency_key;
		}

		$result = $this->provisioning->redeem_card(
			$code,
			$source_service,
			$context
		);
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return RestError::make(
				(string) $result->get_error_code(),
				RestError::safe_message( (string) $result->get_error_message(), __( '账户额度查询未完成，请稍后重试。', 'wp-china-yes' ) ),
				$status
			);
		}

		return RestError::ok( $result );
	}
}
