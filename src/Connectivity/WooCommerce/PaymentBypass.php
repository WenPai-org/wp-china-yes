<?php
/**
 * Hard-bypass allowlist for global payment gateways, 3DS scripts, and WooCommerce checkout/API endpoints.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\WooCommerce;

use WenPai\ChinaYes\Core\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ensures payment scripts, checkout/cart pages, and WooCommerce API/webhook endpoints are never rewritten.
 */
final class PaymentBypass {

	/**
	 * Global payment gateway and 3DS domains that must never be rewritten, proxied, or touched.
	 *
	 * @since 4.1.0
	 *
	 * @var list<string>
	 */
	public const PAYMENT_DOMAINS = array(
		'js.stripe.com',
		'api.stripe.com',
		'm.stripe.network',
		'hooks.stripe.com',
		'www.paypal.com',
		'www.paypalobjects.com',
		'c.paypal.com',
		'checkout.razorpay.com',
		'js.braintreegateway.com',
		'assets.braintreegateway.com',
		'applepay.cdn-apple.com',
		'pay.google.com',
		'cdn.klarna.com',
		'js.squareup.com',
		'js.adyen.com',
		'checkoutshopper-live.adyen.com',
	);

	/**
	 * Return the complete protected payment domain list (core 16 domains cannot be removed).
	 *
	 * @since 4.1.0
	 *
	 * @return list<string>
	 */
	public static function payment_domains(): array {
		$domains = self::PAYMENT_DOMAINS;
		if ( function_exists( 'apply_filters' ) ) {
			$extra = apply_filters( 'wpcy_payment_bypass_domains', $domains );
			if ( is_array( $extra ) ) {
				foreach ( $extra as $host ) {
					if ( ! is_string( $host ) ) {
						continue;
					}
					$normalized = strtolower( trim( $host ) );
					if ( '' !== $normalized && ! in_array( $normalized, $domains, true ) ) {
						$domains[] = $normalized;
					}
				}
			}
		}

		return $domains;
	}

	/**
	 * Whether a hostname belongs to the payment / 3DS hard-bypass allowlist.
	 *
	 * @since 4.1.0
	 *
	 * @param string $host Candidate hostname.
	 * @return bool
	 */
	public static function is_payment_host( string $host ): bool {
		$normalized = strtolower( trim( $host ) );
		if ( '' === $normalized ) {
			return false;
		}

		return in_array( $normalized, self::payment_domains(), true );
	}

	/**
	 * Whether a URL points to a protected payment / 3DS domain.
	 *
	 * @since 4.1.0
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_payment_url( string $url ): bool {
		$trimmed = trim( $url );
		if ( '' === $trimmed ) {
			return false;
		}
		if ( 0 === strpos( $trimmed, '//' ) ) {
			$trimmed = 'https:' . $trimmed;
		}

		$host = function_exists( 'wp_parse_url' )
			? wp_parse_url( $trimmed, PHP_URL_HOST )
			: parse_url( $trimmed, PHP_URL_HOST ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback for standalone unit tests.

		return is_string( $host ) && self::is_payment_host( $host );
	}

	/**
	 * Whether the current request targets WooCommerce webhook, AJAX, or Store/REST endpoints.
	 *
	 * @since 4.1.0
	 *
	 * @param string|null $request_uri Optional request URI override for tests.
	 * @return bool
	 */
	public static function is_wc_api_or_ajax_request( ?string $request_uri = null ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only endpoint routing inspection.
		if ( isset( $_GET['wc-api'] ) || isset( $_GET['wc-ajax'] ) ) {
			return true;
		}

		if ( null === $request_uri ) {
			if ( isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ) {
				if ( function_exists( 'sanitize_text_field' ) && function_exists( 'wp_unslash' ) ) {
					$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
				} else {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- standalone unit-test fallback without WP loaded.
					$request_uri = $_SERVER['REQUEST_URI'];
				}
			} else {
				$request_uri = '';
			}
		}

		if ( '' === $request_uri ) {
			return false;
		}

		$lower = strtolower( $request_uri );
		if ( false !== strpos( $lower, '/wp-json/wc/' ) || false !== strpos( $lower, '/wc-api/' ) ) {
			return true;
		}

		return false !== strpos( $lower, 'rest_route=/wc/' ) || false !== strpos( $lower, 'rest_route=%2fwc%2f' );
	}

	/**
	 * Whether the current frontend view is WooCommerce cart, checkout, or order-pay.
	 *
	 * @since 4.1.0
	 *
	 * @return bool
	 */
	public static function is_wc_checkout_context(): bool {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether `connectivity.woocommerce.payment_bypass` is enabled (defaults to true).
	 *
	 * @since 4.1.0
	 *
	 * @param Config $config Config read model.
	 * @return bool
	 */
	public static function is_payment_bypass_enabled( Config $config ): bool {
		$wc = $config->get( 'connectivity.woocommerce', array() );
		if ( ! is_array( $wc ) ) {
			return true;
		}

		return ! array_key_exists( 'payment_bypass', $wc ) || (bool) $wc['payment_bypass'];
	}

	/**
	 * Whether frontend URL/HTML rewriting should be skipped for the current request.
	 *
	 * Always skips WooCommerce webhook (`wc-api`), AJAX (`wc-ajax`), and `/wp-json/wc/` endpoints.
	 * When `payment_bypass` is enabled, also skips cart, checkout, and order-pay pages.
	 *
	 * @since 4.1.0
	 *
	 * @param Config      $config      Config read model.
	 * @param string|null $request_uri Optional request URI override for tests.
	 * @return bool
	 */
	public static function should_bypass_frontend_rewrite( Config $config, ?string $request_uri = null ): bool {
		if ( self::is_wc_api_or_ajax_request( $request_uri ) ) {
			return true;
		}

		if ( self::is_payment_bypass_enabled( $config ) && self::is_wc_checkout_context() ) {
			return true;
		}

		return false;
	}
}
