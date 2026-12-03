<?php
/**
 * Shared envelope helper trait for BridgeContract tests.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Apps;

/**
 * Envelope builder shared by BridgeContractTest and BridgeContractSecurityTest.
 */
trait BridgeContractEventTrait {

	/**
	 * Envelope helper.
	 *
	 * @param string               $type        Type.
	 * @param array<string, mixed> $payload     Payload.
	 * @param string               $request_id  Request id.
	 * @param bool                 $ready       Host has seen ready.
	 * @return array<string, mixed>
	 */
	private function event( string $type, array $payload = array(), string $request_id = '', bool $ready = false ): array {
		$data = array(
			'wpcy'    => 1,
			'type'    => $type,
			'payload' => $payload,
		);
		if ( '' !== $request_id ) {
			$data['request_id'] = $request_id;
		}
		if ( 'ready' !== $type ) {
			$data['session_token'] = 'test-session-token';
		}
		return array(
			'data'                   => $data,
			'origin'                 => 'https://apps.wpcy.com',
			'entry_origin'           => 'https://apps.wpcy.com',
			'source_is_iframe'       => true,
			'source_is_parent'       => false,
			'ready'                  => $ready,
			'permissions'            => array(
				'site:read',
				'data:read',
				'data:write',
				'data:delete',
				'entitlement:read',
				'go:open',
			),
			'app_id'                 => 'mock-app',
			'expected_session_token' => 'test-session-token',
		);
	}
}
