<?php
/**
 * Provider connect / disconnect / test / products. Uses Store, never raw secure options.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Providers;

use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Rest\RestError;
use WenPai\ChinaYes\Services\SiteBinding\SiteBindingModule;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site-level provider operations. Binding gate: status must be bound to connect.
 */
final class ProviderService {

	use ProviderServiceHelpersTrait;

	/**
	 * Public + secret store.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Binding snapshot source.
	 *
	 * @var SiteBindingModule
	 */
	private SiteBindingModule $binding;

	/**
	 * HTTP factory: function( string $api_url ): WcAmClient.
	 *
	 * @var callable
	 */
	private $client_factory;

	/**
	 * Plugin-list stand-in.
	 *
	 * @var callable
	 */
	private $get_plugins;

	/**
	 * Constructor. Does not register hooks.
	 *
	 * @since 4.0.0
	 *
	 * @param Store|null             $store          Option store.
	 * @param SiteBindingModule|null $binding        Binding snapshot.
	 * @param callable|null          $client_factory `fn(string $api_url): WcAmClient`.
	 * @param callable|null          $get_plugins    Defaults to get_plugins().
	 * @param Logger|null            $logger         Failure sink.
	 * @param Repository|null        $repository     Identity access when $binding is omitted.
	 */
	public function __construct( $store = null, $binding = null, $client_factory = null, $get_plugins = null, $logger = null, $repository = null ) {
		$this->store          = $store instanceof Store ? $store : new Store();
		$this->binding        = $binding instanceof SiteBindingModule
			? $binding
			: new SiteBindingModule( $repository instanceof Repository ? $repository : new Repository( $logger ), $logger );
		$log                  = $logger instanceof Logger ? $logger : null;
		$this->client_factory = null !== $client_factory
			? $client_factory
			: static function ( string $api_url ) use ( $log ) {
				return new WcAmClient( $api_url, null, $log );
			};
		$this->get_plugins    = null !== $get_plugins ? $get_plugins : static function () {
			return function_exists( 'get_plugins' ) ? get_plugins() : array();
		};
	}

	/**
	 * GET /providers envelope.
	 *
	 * @since 4.0.0
	 *
	 * @return array{binding_status: string, providers: list<array<string, mixed>>}
	 */
	public function list(): array {
		$out = array();
		foreach ( Presets::ids() as $id ) {
			$out[] = $this->public_item( $id );
		}

		return array(
			'binding_status' => $this->binding_status(),
			'providers'      => $out,
		);
	}

	/**
	 * Connect with email + license key.
	 *
	 * Key check is product_list (providers.md §4, 2026-09-07): activate and
	 * status need product_id and would mark a valid key invalid.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id          Provider id.
	 * @param string $email       Purchase email. Not stored in plaintext.
	 * @param string $license_key License key.
	 * @return array<string, mixed>|WP_Error
	 */
	public function connect( string $id, string $email, string $license_key ) {
		$preset = Presets::get( $id );
		if ( null === $preset ) {
			return $this->unknown();
		}
		if ( 'bound' !== $this->binding_status() ) {
			return RestError::make(
				'wpcy_provider_binding_required',
				__( '暂时无法连接供应商，请先绑定本站。', 'wp-china-yes' ),
				403
			);
		}
		if ( 'coming_soon' === $preset['status'] ) {
			return RestError::make(
				'wpcy_provider_coming_soon',
				sprintf(
					/* translators: %s: provider display name. */
					__( '%s即将开放，现在还不能连接。', 'wp-china-yes' ),
					$preset['name']
				),
				400
			);
		}
		$email       = trim( $email );
		$license_key = trim( $license_key );
		if ( '' === $license_key || ! $this->email_ok( $email ) ) {
			return RestError::invalid_schema();
		}

		$now      = gmdate( 'Y-m-d\TH:i:s\Z' );
		$instance = $this->store->peek_instance( $id );
		$client   = $this->client( $preset['api_url'] );
		$result   = $client->product_list( $license_key, $instance );

		if ( 'unreachable' === $result['kind'] ) {
			$this->store->put_item(
				$id,
				array(
					'last_checked_at' => $now,
				)
			);
			return RestError::make(
				'wpcy_provider_unreachable',
				sprintf(
					/* translators: %s: provider display name. */
					__( '暂时无法连接%s，请稍后重试。', 'wp-china-yes' ),
					$preset['name']
				),
				503
			);
		}

		if ( 'invalid' === $result['kind'] ) {
			$this->store->put_item(
				$id,
				array(
					'connection'      => 'invalid',
					'last_checked_at' => $now,
				)
			);
			return $this->public_item( $id );
		}

		if ( ! $this->store->put_license_key( $id, $license_key ) ) {
			return RestError::make(
				'wpcy_provider_unreachable',
				sprintf(
					/* translators: %s: provider display name. */
					__( '暂时无法连接%s，请稍后重试。', 'wp-china-yes' ),
					$preset['name']
				),
				503
			);
		}
		$this->store->put_instance( $id, $instance );

		$rows   = $this->extract_products( $result['data'] );
		$fields = $this->store->email_fields( $email );
		$this->store->put_products( $id, $rows );
		$this->store->put_item(
			$id,
			array(
				'connection'      => 'connected',
				'email_masked'    => $fields['email_masked'],
				'email_hash'      => $fields['email_hash'],
				'connected_at'    => $now,
				'last_checked_at' => $now,
				'product_count'   => count( $rows ),
			)
		);

		return $this->public_item( $id );
	}

	/**
	 * Disconnect. Remote deactivate is best-effort; local keys always go.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function disconnect( string $id ) {
		$preset = Presets::get( $id );
		if ( null === $preset ) {
			return $this->unknown();
		}

		$key      = $this->store->license_key( $id );
		$instance = $this->store->read_instance( $id );
		if ( is_string( $key ) && '' !== $key && '' !== $preset['api_url'] && '' !== $instance ) {
			$this->client( $preset['api_url'] )->deactivate( $key, $instance );
		}

		$this->store->disconnect( $id );
		return $this->public_item( $id );
	}

	/**
	 * Live key check via product_list. Same three states as connect.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function test( string $id ) {
		$preset = Presets::get( $id );
		if ( null === $preset ) {
			return $this->unknown();
		}

		$key = $this->store->license_key( $id );
		if ( ! is_string( $key ) || '' === $key ) {
			return RestError::make(
				'wpcy_provider_not_connected',
				__( '暂时无法测试连接，请先连接该供应商。', 'wp-china-yes' ),
				400
			);
		}

		$now      = gmdate( 'Y-m-d\TH:i:s\Z' );
		$instance = $this->store->instance( $id );
		$client   = $this->client( $preset['api_url'] );
		$result   = $client->product_list( $key, $instance );
		$kind     = $result['kind'];
		if ( 'ok' === $kind ) {
			$connection = 'connected';
			$rows       = $this->extract_products( $result['data'] );
			$this->store->put_products( $id, $rows );
			$this->store->put_item(
				$id,
				array(
					'connection'      => $connection,
					'last_checked_at' => $now,
					'product_count'   => count( $rows ),
				)
			);
		} elseif ( 'invalid' === $kind ) {
			$this->store->put_item(
				$id,
				array(
					'connection'      => 'invalid',
					'last_checked_at' => $now,
				)
			);
		} else {
			$this->store->put_item(
				$id,
				array(
					'connection'      => 'unreachable',
					'last_checked_at' => $now,
				)
			);
			return RestError::make(
				'wpcy_provider_unreachable',
				sprintf(
					/* translators: %s: provider display name. */
					__( '暂时无法连接%s，请稍后重试。', 'wp-china-yes' ),
					$preset['name']
				),
				503
			);
		}

		return $this->public_item( $id );
	}

	/**
	 * Purchased products with installed / update_managed flags.
	 *
	 * Empty list (200) when there is no key or connection is disconnected.
	 * connected / invalid / unreachable: fresh cache is returned; expired
	 * cache is refreshed. Pull failure: invalid still returns cache
	 * (read-only); unreachable returns cache within 72h. Failure must not
	 * clear the list by flipping connection then re-applying the gate.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 * @return array{products: list<array<string, mixed>>}|WP_Error
	 */
	public function products( string $id ) {
		$preset = Presets::get( $id );
		if ( null === $preset ) {
			return $this->unknown();
		}

		$item = $this->store->item( $id );
		$key  = $this->store->license_key( $id );
		if ( 'disconnected' === $item['connection'] || ! is_string( $key ) || '' === $key ) {
			return array(
				'products' => array(),
			);
		}

		$cache = $this->store->products_cache( $id );
		if ( is_array( $cache ) && $this->store->products_fresh( $cache ) ) {
			return array(
				'products' => $this->annotate( $cache['products'] ),
			);
		}

		$instance = $this->store->instance( $id );
		$client   = $this->client( $preset['api_url'] );
		$result   = $client->product_list( $key, $instance );

		if ( 'ok' === $result['kind'] ) {
			$rows = $this->extract_products( $result['data'] );
			$this->store->put_products( $id, $rows );
			$this->store->put_item(
				$id,
				array(
					'connection'      => 'connected',
					'last_checked_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'product_count'   => count( $rows ),
				)
			);
			return array(
				'products' => $this->annotate( $rows ),
			);
		}

		if ( 'invalid' === $result['kind'] ) {
			$this->store->put_item(
				$id,
				array(
					'connection'      => 'invalid',
					'last_checked_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				)
			);
			if ( is_array( $cache ) ) {
				return array(
					'products' => $this->annotate( $cache['products'] ),
				);
			}
			return array(
				'products' => array(),
			);
		}

		$this->store->put_item(
			$id,
			array(
				'connection'      => 'unreachable',
				'last_checked_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			)
		);
		if ( is_array( $cache ) && $this->store->products_stale_ok( $cache ) ) {
			return array(
				'products' => $this->annotate( $cache['products'] ),
			);
		}

		return array(
			'products' => array(),
		);
	}
}
