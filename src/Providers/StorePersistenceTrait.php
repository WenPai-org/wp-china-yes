<?php
/**
 * Extracted helper trait for Store.php.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Providers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait StorePersistenceTrait {

	/**
	 * Whether the cache is within the 15-minute fresh window.
	 *
	 * @since 4.0.0
	 *
	 * @param array{fetched_at: string, products: list<array<string, mixed>>} $cache Cache.
	 */
	public function products_fresh( array $cache ): bool {
		return $this->age_seconds( $cache['fetched_at'] ) <= self::PRODUCTS_FRESH;
	}

	/**
	 * Whether the cache is within the 72-hour stale window.
	 *
	 * @since 4.0.0
	 *
	 * @param array{fetched_at: string, products: list<array<string, mixed>>} $cache Cache.
	 */
	public function products_stale_ok( array $cache ): bool {
		return $this->age_seconds( $cache['fetched_at'] ) <= self::PRODUCTS_STALE;
	}

	/**
	 * Write product cache. Transient TTL is 72h; freshness is fetched_at.
	 *
	 * @since 4.0.0
	 *
	 * @param string                     $id       Provider id.
	 * @param list<array<string, mixed>> $products Rows.
	 */
	public function put_products( string $id, array $products ): void {
		if ( ! function_exists( 'set_transient' ) ) {
			return;
		}
		set_transient(
			$this->products_transient( $id ),
			array(
				'fetched_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'products'   => $products,
			),
			self::PRODUCTS_STALE
		);
	}

	/**
	 * Delete license, instance, and product cache. Public item becomes disconnected.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 */
	public function disconnect( string $id ): void {
		$this->delete_option( $this->license_option( $id ) );
		$this->delete_option( $this->instance_option( $id ) );
		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( $this->products_transient( $id ) );
		}
		$this->put_item(
			$id,
			array(
				'connection'         => 'disconnected',
				'email_masked'       => null,
				'email_hash'         => null,
				'connected_at'       => null,
				'last_checked_at'    => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'product_count'      => null,
				'activated_products' => array(),
			)
		);
	}

	/**
	 * License option name.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 */
	public function license_option( string $id ): string {
		return 'wpcy_secure_provider_' . $id . '_license_key';
	}

	/**
	 * Instance option name.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 */
	public function instance_option( string $id ): string {
		return 'wpcy_secure_provider_' . $id . '_instance';
	}

	/**
	 * Products transient name.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id Provider id.
	 */
	public function products_transient( string $id ): string {
		return 'wpcy_provider_' . $id . '_products';
	}

	/**
	 * Purpose-scoped sealer.
	 *
	 * @param string $id Provider id.
	 */
	private function box( string $id ): SecretBox {
		return new SecretBox( 'provider:' . $id );
	}

	/**
	 * Fill missing public fields.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	private function normalize_item( array $row ): array {
		$connection = isset( $row['connection'] ) && is_string( $row['connection'] ) ? $row['connection'] : 'disconnected';
		if ( ! in_array( $connection, array( 'disconnected', 'connected', 'invalid', 'unreachable' ), true ) ) {
			$connection = 'disconnected';
		}

		$count = null;
		if ( array_key_exists( 'product_count', $row ) && is_int( $row['product_count'] ) ) {
			$count = $row['product_count'];
		} elseif ( array_key_exists( 'product_count', $row ) && is_numeric( $row['product_count'] ) ) {
			$count = (int) $row['product_count'];
		}

		$activated = array();
		if ( isset( $row['activated_products'] ) && is_array( $row['activated_products'] ) ) {
			foreach ( $row['activated_products'] as $pid ) {
				if ( is_string( $pid ) && '' !== $pid ) {
					$activated[] = $pid;
				} elseif ( is_int( $pid ) || is_float( $pid ) ) {
					$activated[] = (string) $pid;
				}
			}
			$activated = array_values( array_unique( $activated ) );
		}

		return array(
			'connection'         => $connection,
			'email_masked'       => isset( $row['email_masked'] ) && is_string( $row['email_masked'] ) ? $row['email_masked'] : null,
			'email_hash'         => isset( $row['email_hash'] ) && is_string( $row['email_hash'] ) ? $row['email_hash'] : null,
			'connected_at'       => isset( $row['connected_at'] ) && is_string( $row['connected_at'] ) ? $row['connected_at'] : null,
			'last_checked_at'    => isset( $row['last_checked_at'] ) && is_string( $row['last_checked_at'] ) ? $row['last_checked_at'] : null,
			'product_count'      => $count,
			'activated_products' => $activated,
		);
	}

	/**
	 * Persist the public document.
	 *
	 * @param array{schema_version: int, items: array<string, array<string, mixed>>} $doc Document.
	 */
	private function write_document( array $doc ): void {
		$this->write_option( self::OPTION, $doc );
	}

	/**
	 * Site option write, autoload=false.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Value.
	 */
	private function write_option( string $key, $value ): bool {
		if ( ! function_exists( 'update_option' ) ) {
			return false;
		}
		return (bool) update_option( $key, $value, false );
	}

	/**
	 * Site option read.
	 *
	 * @param string $key Option name.
	 * @return mixed
	 */
	private function read_option( string $key ) {
		if ( ! function_exists( 'get_option' ) ) {
			return false;
		}
		return get_option( $key, false );
	}

	/**
	 * Site option delete.
	 *
	 * @param string $key Option name.
	 */
	private function delete_option( string $key ): void {
		if ( function_exists( 'delete_option' ) ) {
			delete_option( $key );
		}
	}

	/**
	 * Age of an ISO timestamp in seconds. Huge when unparseable.
	 *
	 * @param string $iso UTC ISO 8601.
	 */
	private function age_seconds( string $iso ): int {
		$ts = strtotime( $iso );
		if ( false === $ts ) {
			return PHP_INT_MAX;
		}
		$age = time() - $ts;
		return $age > 0 ? $age : 0;
	}

	/**
	 * Whether $stored looks like secretbox output rather than a UUID.
	 *
	 * Plain UUIDs are 36 chars with dashes; seal() is Base64(nonce||box)
	 * and is much longer. Used so decrypt failure on garbage ciphertext
	 * does not get rewritten as "plaintext".
	 *
	 * @param string $stored Option value.
	 */
	private function looks_like_ciphertext( string $stored ): bool {
		if ( strlen( $stored ) < 48 ) {
			return false;
		}
		$raw        = base64_decode( $stored, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- inverse of SecretBox::seal().
		$nonce_size = defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ? SODIUM_CRYPTO_SECRETBOX_NONCEBYTES : 24;
		return is_string( $raw ) && strlen( $raw ) >= $nonce_size;
	}

	/**
	 * UUID v4.
	 */
	private function new_uuid(): string {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}
		$data    = random_bytes( 16 );
		$data[6] = chr( ( ord( $data[6] ) & 0x0f ) | 0x40 );
		$data[8] = chr( ( ord( $data[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $data ), 4 ) );
	}
}
