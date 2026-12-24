<?php
/**
 * Official recaptcha.net direct routing for Google reCAPTCHA with WPCaptcha companion handover.
 *
 * Hard rule: never proxy reCAPTCHA or Cloudflare Turnstile through any third-party relay.
 * Only rewrites Google's official `www.google.com/recaptcha/` (and `google.com/recaptcha/`)
 * to Google's official CN-accessible domain `www.recaptcha.net/recaptcha/`.
 *
 * @package WenPai\ChinaYes
 * @since   4.1.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Connectivity\Captcha;

use WenPai\ChinaYes\Connectivity\WooCommerce\PaymentBypass;
use WenPai\ChinaYes\Core\ConditionalModule;
use WenPai\ChinaYes\Core\Config;
use WenPai\ChinaYes\Core\EcoServices;
use WenPai\ChinaYes\Core\Environment;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module id connectivity.captcha.
 */
final class CaptchaModule implements ConditionalModule {

	/**
	 * Google's official CN-accessible reCAPTCHA base URL.
	 *
	 * @since 4.1.0
	 */
	public const RECAPTCHA_NET_BASE = 'https://www.recaptcha.net/recaptcha/';

	/**
	 * Google's official CN-accessible reCAPTCHA origin for resource hints.
	 *
	 * @since 4.1.0
	 */
	public const RECAPTCHA_NET_ORIGIN = 'https://www.recaptcha.net';

	/**
	 * Google's official CN-accessible reCAPTCHA server-side verification endpoint.
	 *
	 * @since 4.1.0
	 */
	public const RECAPTCHA_NET_SITEVERIFY = 'https://www.recaptcha.net/recaptcha/api/siteverify';

	/**
	 * Config read model.
	 *
	 * @var Config
	 */
	private Config $config;

	/**
	 * HTTP dispatcher used for server-side siteverify routing: function( string $url, array $args ): mixed.
	 *
	 * @var callable
	 */
	private $request;

	/**
	 * Last rewritten siteverify URL dispatched (tests).
	 *
	 * @var string
	 */
	private string $last_request_url = '';

	/**
	 * Constructor. Does not register hooks.
	 *
	 * @since 4.1.0
	 *
	 * @param Config        $config  Config read model.
	 * @param callable|null $request Optional HTTP transport callable (defaults to `wp_remote_request`).
	 */
	public function __construct( Config $config, $request = null ) {
		$this->config  = $config;
		$this->request = null !== $request ? $request : 'wp_remote_request';
	}

	/**
	 * Module id.
	 *
	 * @since 4.1.0
	 */
	public function id(): string {
		return 'connectivity.captcha';
	}

	/**
	 * No module dependencies.
	 *
	 * @since 4.1.0
	 *
	 * @return list<string>
	 */
	public function dependencies(): array {
		return array();
	}

	/**
	 * Runs on frontend, admin (login/AJAX forms), and REST (form submission siteverify).
	 *
	 * @since 4.1.0
	 *
	 * @return list<string>
	 */
	public function contexts(): array {
		return array( Environment::FRONTEND, Environment::ADMIN, Environment::REST );
	}

	/**
	 * Disabled under recovery mode, offline mode, rewrite-disallowed scenes, WPCaptcha companion, or `off`.
	 *
	 * @since 4.1.0
	 *
	 * @param Config      $config      Config read model.
	 * @param Environment $environment Current request scene.
	 */
	public function enabled( Config $config, Environment $environment ): bool {
		if ( (bool) $config->get( 'recovery_mode', false ) ) {
			return false;
		}

		if ( self::is_offline_mode() ) {
			return false;
		}

		if ( ! $environment->allowsUrlRewrite() ) {
			return false;
		}

		if ( ConflictDetector::is_companion_active( 'wpcaptcha' ) ) {
			return false;
		}

		return 'recaptcha_net' === (string) $config->get( 'connectivity.captcha', 'recaptcha_net' );
	}

	/**
	 * Register script src, resource hints, safe HTML script rewrite, and siteverify HTTP routing hooks.
	 *
	 * @since 4.1.0
	 */
	public function register(): void {
		add_filter( 'script_loader_src', array( $this, 'filter_script_src' ), 999 );
		add_filter( 'wp_resource_hints', array( $this, 'filter_resource_hints' ), 999, 2 );
		add_filter( 'pre_http_request', array( $this, 'filter_siteverify_request' ), 100, 3 );
		add_action( 'template_redirect', array( $this, 'maybe_start_output_buffer' ), 1 );
		add_action( 'login_init', array( $this, 'maybe_start_output_buffer' ), 1 );
	}

	/**
	 * Rewrite enqueued Google reCAPTCHA script URLs to `www.recaptcha.net/recaptcha/`.
	 *
	 * Preserves path and query parameters. Never touches non-recaptcha `google.com` URLs,
	 * `gstatic.com/recaptcha/`, or protected payment gateway domains.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $src Enqueued script source URL.
	 * @return mixed
	 */
	public function filter_script_src( $src ) {
		if ( ! is_string( $src ) || '' === $src || ! $this->is_runtime_active() ) {
			return $src;
		}

		if ( PaymentBypass::is_payment_url( $src ) ) {
			return $src;
		}

		return self::rewrite_recaptcha_url( $src );
	}

	/**
	 * Rewrite `google.com/recaptcha` resource hints to `www.recaptcha.net`.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $urls          List of resource hint URLs or attribute arrays.
	 * @param mixed $relation_type Resource hint relation type (`preconnect`, `dns-prefetch`, etc.).
	 * @return mixed
	 */
	public function filter_resource_hints( $urls, $relation_type = '' ) {
		if ( ! is_array( $urls ) || ! $this->is_runtime_active() ) {
			return $urls;
		}

		$rel        = is_string( $relation_type ) ? strtolower( trim( $relation_type ) ) : '';
		$origin_rel = in_array( $rel, array( 'preconnect', 'dns-prefetch', '' ), true );

		foreach ( $urls as $idx => $entry ) {
			if ( is_string( $entry ) ) {
				if ( self::is_google_recaptcha_url( $entry ) ) {
					$urls[ $idx ] = $origin_rel
						? self::RECAPTCHA_NET_ORIGIN
						: self::rewrite_recaptcha_url( $entry );
				}
			} elseif ( is_array( $entry ) && isset( $entry['href'] ) && is_string( $entry['href'] ) ) {
				if ( self::is_google_recaptcha_url( $entry['href'] ) ) {
					$entry['href'] = $origin_rel
						? self::RECAPTCHA_NET_ORIGIN
						: self::rewrite_recaptcha_url( $entry['href'] );
					$urls[ $idx ]  = $entry;
				}
			}
		}

		return $urls;
	}

	/**
	 * Start a scoped output buffer on frontend and login HTML responses to rewrite hardcoded reCAPTCHA `<script>` tags.
	 *
	 * Skips admin, AJAX, REST, CRON, CLI, feeds, and WooCommerce API/AJAX/checkout payment contexts.
	 *
	 * @since 4.1.0
	 */
	public function maybe_start_output_buffer(): void {
		if ( ! $this->is_runtime_active() || $this->should_skip_html_buffer() ) {
			return;
		}

		ob_start( array( $this, 'rewrite_html' ) );
	}

	/**
	 * Rewrite hardcoded `<script ... src="https://www.google.com/recaptcha/...">` tags inside HTML output.
	 *
	 * Skips JSON, XML, and non-script occurrences. Never touches non-recaptcha `google.com` URLs
	 * or `gstatic.com/recaptcha/`.
	 *
	 * @since 4.1.0
	 *
	 * @param string $html Response body buffer.
	 * @return string
	 */
	public function rewrite_html( string $html ): string {
		if ( '' === $html || ! $this->is_runtime_active() ) {
			return $html;
		}

		if ( false === stripos( $html, 'google.com/recaptcha' ) ) {
			return $html;
		}

		$trimmed = ltrim( $html );
		if ( '' === $trimmed || '{' === $trimmed[0] || '[' === $trimmed[0] || 0 === stripos( $trimmed, '<?xml' ) ) {
			return $html;
		}

		$rewritten = preg_replace_callback(
			'/<script\b[^>]*>/i',
			static function ( array $matches ): string {
				$tag = $matches[0];
				$out = preg_replace(
					'/(\bsrc\s*=\s*["\'])(?:https?:)?\/\/(?:www\.)?google\.com\/recaptcha(\/[^"\']*)?(["\'])/i',
					'$1https://www.recaptcha.net/recaptcha$2$3',
					$tag
				);
				return is_string( $out ) ? $out : $tag;
			},
			$html
		);

		return is_string( $rewritten ) ? $rewritten : $html;
	}

	/**
	 * Route outbound server-side Google reCAPTCHA `siteverify` calls to `www.recaptcha.net/recaptcha/api/siteverify`.
	 *
	 * Prevents mainland China form, login, and checkout backend verification timeouts while preserving
	 * all POST body parameters, headers, and TLS verification.
	 *
	 * @since 4.1.0
	 *
	 * @param mixed $preempt     Short-circuit value from earlier filters.
	 * @param mixed $parsed_args WordPress HTTP request arguments.
	 * @param mixed $url         Outbound request URL.
	 * @return mixed
	 */
	public function filter_siteverify_request( $preempt, $parsed_args, $url ) {
		if ( false !== $preempt || ! is_string( $url ) || ! $this->is_runtime_active() ) {
			return $preempt;
		}

		$target = self::rewrite_siteverify_url( $url );
		if ( null === $target ) {
			return $preempt;
		}

		$args = is_array( $parsed_args ) ? $parsed_args : array();
		if ( ! array_key_exists( 'sslverify', $args ) ) {
			$args['sslverify'] = true;
		}

		$this->last_request_url = $target;

		return ( $this->request )( $target, $args );
	}

	/**
	 * Last rewritten siteverify URL dispatched by `filter_siteverify_request` (for tests).
	 *
	 * @since 4.1.0
	 */
	public function last_request_url(): string {
		return $this->last_request_url;
	}

	/**
	 * Rewrite `https?://(www.)?google.com/recaptcha/...` (or protocol-relative) to `https://www.recaptcha.net/recaptcha/...`.
	 *
	 * @since 4.1.0
	 *
	 * @param string $url Candidate URL.
	 * @return string
	 */
	public static function rewrite_recaptcha_url( string $url ): string {
		if ( ! self::is_google_recaptcha_url( $url ) ) {
			return $url;
		}

		$rewritten = preg_replace(
			'/^(?:https?:)?\/\/(?:www\.)?google\.com\/recaptcha(\/|$)/i',
			self::RECAPTCHA_NET_BASE,
			$url,
			1
		);

		return is_string( $rewritten ) ? $rewritten : $url;
	}

	/**
	 * Rewrite outbound Google `siteverify` URL to `www.recaptcha.net`, or return null if unrelated.
	 *
	 * @since 4.1.0
	 *
	 * @param string $url Outbound HTTP request URL.
	 * @return string|null
	 */
	public static function rewrite_siteverify_url( string $url ): ?string {
		if ( 1 !== preg_match( '/^https?:\/\/(?:www\.)?google\.com\/recaptcha\/api\/siteverify(\?.*)?$/i', $url, $matches ) ) {
			return null;
		}

		$query = isset( $matches[1] ) ? $matches[1] : '';

		return self::RECAPTCHA_NET_SITEVERIFY . $query;
	}

	/**
	 * Whether a URL targets `google.com/recaptcha` (and NOT `gstatic.com/recaptcha` or other `google.com` paths).
	 *
	 * @since 4.1.0
	 *
	 * @param string $url Candidate URL.
	 * @return bool
	 */
	public static function is_google_recaptcha_url( string $url ): bool {
		return 1 === preg_match( '/^(?:https?:)?\/\/(?:www\.)?google\.com\/recaptcha(?:\/|$|\?)/i', $url );
	}

	/**
	 * Runtime guard re-checked inside callbacks (mode, offline mode, recovery mode, WPCaptcha yield).
	 *
	 * @return bool
	 */
	private function is_runtime_active(): bool {
		if ( (bool) $this->config->get( 'recovery_mode', false ) ) {
			return false;
		}

		if ( self::is_offline_mode() ) {
			return false;
		}

		if ( ConflictDetector::is_companion_active( 'wpcaptcha' ) ) {
			return false;
		}

		return 'recaptcha_net' === (string) $this->config->get( 'connectivity.captcha', 'recaptcha_net' );
	}

	/**
	 * Whether the current request must skip HTML output buffering.
	 *
	 * @return bool
	 */
	private function should_skip_html_buffer(): bool {
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return true;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_doing_rest' ) && wp_doing_rest() ) ) {
			return true;
		}
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			return true;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		if ( ( function_exists( 'is_feed' ) && is_feed() ) || ( function_exists( 'is_robots' ) && is_robots() ) || ( function_exists( 'is_trackback' ) && is_trackback() ) ) {
			return true;
		}

		return PaymentBypass::should_bypass_frontend_rewrite( $this->config );
	}

	/**
	 * Whether global or plugin-scoped offline mode is active.
	 *
	 * @return bool
	 */
	private static function is_offline_mode(): bool {
		if ( defined( 'WENPAI_OFFLINE_MODE' ) && (bool) constant( 'WENPAI_OFFLINE_MODE' ) ) {
			return true;
		}

		return EcoServices::is_offline_mode();
	}
}
