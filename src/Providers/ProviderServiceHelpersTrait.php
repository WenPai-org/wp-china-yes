<?php
/**
 * Extracted helper trait for ProviderService.php.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Providers;

use WenPai\ChinaYes\Rest\RestError;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ProviderServiceHelpersTrait {

	/**
	 * Public REST item. No license_key, full email, or instance.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 * @return array<string, mixed>
	 */
	public function public_item( string $id ): array {
		$preset = Presets::get( $id );
		$item   = $this->store->item( $id );
		$name   = is_array( $preset ) ? $preset['name'] : $id;
		$status = is_array( $preset ) ? $preset['status'] : 'coming_soon';

		return array(
			'id'              => $id,
			'name'            => $name,
			'status'          => $status,
			'connection'      => $item['connection'],
			'bridge_managed'  => UpdateBridge::wpbridge_manages_provider( $id ),
			'email_masked'    => $item['email_masked'],
			'connected_at'    => $item['connected_at'],
			'last_checked_at' => $item['last_checked_at'],
			'product_count'   => $item['product_count'],
		);
	}

	/**
	 * Option store (UpdateBridge / tests).
	 *
	 * @since 4.0.0
	 */
	public function store(): Store {
		return $this->store;
	}

	/**
	 * Binding status string.
	 *
	 * @since 4.0.0
	 */
	public function binding_status(): string {
		$snap = $this->binding->snapshot();
		return $snap['status'];
	}

	/**
	 * Whether this provider is connected (UpdateBridge).
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 */
	public function is_connected( string $id ): bool {
		return 'connected' === $this->store->item( $id )['connection']
			&& is_string( $this->store->license_key( $id ) );
	}

	/**
	 * WC AM update payload for one managed plugin, with 6h success cache and
	 * 15-minute provider-level failure backoff so an unreachable mall never
	 * stalls repeated admin update checks.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id          Provider id.
	 * @param string $product_id  Mall product id.
	 * @param string $slug        Directory slug.
	 * @param string $plugin_file Plugin basename.
	 * @param string $version     Installed version.
	 * @return array<string, mixed>
	 */
	public function fetch_update( string $id, string $product_id, string $slug, string $plugin_file, string $version ): array {
		$preset = Presets::get( $id );
		$key    = $this->store->license_key( $id );
		if ( null === $preset || ! is_string( $key ) || '' === $key ) {
			return array();
		}

		$cache_key   = 'wpcy_prov_upd_' . md5( $id . '|' . $product_id . '|' . $version );
		$backoff_key = 'wpcy_prov_fail_' . preg_replace( '/[^a-z0-9_-]/', '', strtolower( $id ) );

		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
			if ( false !== get_transient( $backoff_key ) ) {
				return array();
			}
		}

		$instance = $this->store->instance( $id );
		$client   = $this->client( $preset['api_url'] );
		if ( ! $this->ensure_activated( $id, $product_id, $key, $instance, $client, $backoff_key ) ) {
			return array();
		}
		$result = $client->update(
			$key,
			$instance,
			array(
				'product_id'  => $product_id,
				'slug'        => $slug,
				'plugin_name' => $plugin_file,
				'version'     => $version,
			)
		);
		if ( 'unreachable' === $result['kind'] ) {
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $backoff_key, 1, 900 );
			}
			return array();
		}
		if ( 'ok' !== $result['kind'] ) {
			return array();
		}
		$nested  = $result['data']['data'] ?? null;
		$payload = is_array( $nested ) ? $nested : $result['data'];
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $cache_key, $payload, 21600 );
		}

		return $payload;
	}

	/**
	 * 404 unknown id.
	 *
	 * @return WP_Error
	 */
	private function unknown(): WP_Error {
		return RestError::make(
			'wpcy_provider_unknown',
			__( '暂时无法找到该供应商。', 'wp-china-yes' ),
			404
		);
	}

	/**
	 * Loose email check. WordPress is_email() when present.
	 *
	 * @param string $email Raw email.
	 */
	private function email_ok( string $email ): bool {
		if ( function_exists( 'is_email' ) ) {
			return false !== is_email( $email );
		}

		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
	}

	/**
	 * Client for an origin.
	 *
	 * @param string $api_url Origin.
	 */
	private function client( string $api_url ): WcAmClient {
		$client = call_user_func( $this->client_factory, $api_url );
		return $client instanceof WcAmClient ? $client : new WcAmClient( $api_url );
	}

	/**
	 * Activate one product_id before update. Success is recorded on the
	 * public item; failure does not flip connection or block other products.
	 *
	 * @param string     $id          Provider id.
	 * @param string     $product_id  Mall product id.
	 * @param string     $key         License key.
	 * @param string     $instance    UUID.
	 * @param WcAmClient $client      Client.
	 * @param string     $backoff_key Optional provider circuit-breaker transient key.
	 * @return bool Whether update may proceed for this product.
	 */
	private function ensure_activated( string $id, string $product_id, string $key, string $instance, WcAmClient $client, string $backoff_key = '' ): bool {
		if ( '' === $product_id ) {
			return false;
		}
		if ( in_array( $product_id, $this->store->activated_products( $id ), true ) ) {
			return true;
		}
		$result = $client->activate(
			$key,
			$instance,
			array(
				'product_id' => $product_id,
			)
		);
		if ( 'unreachable' === $result['kind'] && '' !== $backoff_key && function_exists( 'set_transient' ) ) {
			set_transient( $backoff_key, 1, 900 );
		}
		if ( 'ok' !== $result['kind'] ) {
			return false;
		}
		$this->store->mark_activated( $id, $product_id );
		return true;
	}

	/**
	 * Flatten WC AM / Kestrel product_list without guessing slugs from titles.
	 *
	 * @param array<string, mixed> $data Response JSON.
	 * @return list<array{product_id: string, title: string, slug: string}>
	 */
	private function extract_products( array $data ): array {
		$list = array();
		if ( isset( $data['data']['product_list'] ) && is_array( $data['data']['product_list'] ) ) {
			$list = $data['data']['product_list'];
		} elseif ( isset( $data['product_list'] ) && is_array( $data['product_list'] ) ) {
			$list = $data['product_list'];
		}

		$products = array();
		if ( isset( $list['non_wc_subs_resources'] ) && is_array( $list['non_wc_subs_resources'] ) ) {
			$products = $list['non_wc_subs_resources'];
		} elseif ( isset( $list[0] ) ) {
			$products = $list;
		}

		$out = array();
		foreach ( $products as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$pid = '';
			if ( isset( $row['product_id'] ) ) {
				$pid = (string) $row['product_id'];
			}
			if ( '' === $pid ) {
				continue;
			}
			$title = '';
			if ( isset( $row['title'] ) && is_string( $row['title'] ) ) {
				$title = $row['title'];
			} elseif ( isset( $row['product_title'] ) && is_string( $row['product_title'] ) ) {
				$title = $row['product_title'];
			}
			$slug = '';
			if ( isset( $row['slug'] ) && is_string( $row['slug'] ) ) {
				$slug = $row['slug'];
			} elseif ( isset( $row['wp_slug'] ) && is_string( $row['wp_slug'] ) ) {
				$slug = $row['wp_slug'];
			}

			$out[] = array(
				'product_id' => $pid,
				'title'      => $title,
				'slug'       => $slug,
			);
		}

		return $out;
	}

	/**
	 * Mark installed / update_managed by exact plugin-directory match.
	 *
	 * @param list<array<string, mixed>> $rows Cached rows.
	 * @return list<array{product_id: string, title: string, slug: string, installed: bool|null, update_managed: bool}>
	 */
	private function annotate( array $rows ): array {
		$dirs = $this->installed_directories();
		$out  = array();
		foreach ( $rows as $row ) {
			$slug = isset( $row['slug'] ) && is_string( $row['slug'] ) ? $row['slug'] : '';
			$pid  = isset( $row['product_id'] ) ? (string) $row['product_id'] : '';
			if ( '' === $pid ) {
				continue;
			}
			$installed = '' === $slug ? null : isset( $dirs[ $slug ] );
			$out[]     = array(
				'product_id'     => $pid,
				'title'          => isset( $row['title'] ) && is_string( $row['title'] ) ? $row['title'] : '',
				'slug'           => $slug,
				'installed'      => $installed,
				'update_managed' => true === $installed,
			);
		}

		return $out;
	}

	/**
	 * Plugin directory names currently installed.
	 *
	 * @return array<string, string> directory => plugin file.
	 */
	private function installed_directories(): array {
		$plugins = call_user_func( $this->get_plugins );
		if ( ! is_array( $plugins ) ) {
			return array();
		}
		$dirs = array();
		foreach ( $plugins as $file => $data ) {
			unset( $data );
			$file = (string) $file;
			$dir  = dirname( $file );
			if ( '.' === $dir || '' === $dir ) {
				$dir = $file;
			}
			$dirs[ $dir ] = $file;
		}

		return $dirs;
	}
}
