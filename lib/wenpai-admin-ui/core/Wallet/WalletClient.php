<?php
/**
 * Unified Credits v2.0 shared wallet client, L0–L3 balance state machine,
 * and Crockford Base32 recharge card redeemer (ARCH-STD-2026-15 §2.3).
 *
 * @package WenPai\PluginCore\Wallet
 * @since   0.1.0
 */

namespace WenPai\PluginCore\Wallet;

use WenPai\PluginCore\Ecosystem\EcoServiceGuard;
use WenPai\PluginCore\Http\SafeHttpClient;
use WenPai\PluginCore\Http\SignedRequestBuilder;
use WenPai\PluginCore\Passport\IdentitySanitizer;
use WenPai\PluginCore\Passport\PassportClient;
use WenPai\PluginCore\Security\LogScrubber;
use WenPai\PluginCore\Security\SecretBox;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Zero-UI runtime wallet client bound to `https://license.wenpai.net/api/v1/wallet/*`.
 */
final class WalletClient {

	public const DEFAULT_API_ROOT     = 'https://license.wenpai.net/api/v1';
	public const DEFAULT_TOPUP_URL    = 'https://wenpai.net/checkout/credits';
	public const CURRENCY_RATE        = 1000;
	public const DEFAULT_LOW_LINE     = 2000;
	public const NOTIFY_DEDUPE_TTL    = 259200;
	public const GRACE_PERIOD_SECONDS = 259200;

	/**
	 * Scalar config: slug, api_root, cache_option, notify_option.
	 *
	 * @var array{slug: string, api_root: string, cache_option: string, notify_option: string}
	 */
	private array $cfg;

	/**
	 * Bound PassportClient instance.
	 *
	 * @var PassportClient|null
	 */
	private ?PassportClient $passport;

	/**
	 * Optional EcoServiceGuard instance.
	 *
	 * @var EcoServiceGuard|null
	 */
	private ?EcoServiceGuard $eco_guard;

	/**
	 * Safe outbound HTTP client.
	 *
	 * @var SafeHttpClient
	 */
	private SafeHttpClient $http_client;

	/**
	 * Credential scrubber.
	 *
	 * @var LogScrubber
	 */
	private LogScrubber $scrubber;

	/**
	 * Optional clock callback fn(): int.
	 *
	 * @var callable|null
	 */
	private $clock;

	/**
	 * Constructor.
	 *
	 * @param string               $service_slug Canonical service slug.
	 * @param PassportClient|null  $passport     Optional PassportClient instance.
	 * @param array<string, mixed> $options      Optional api_root, cache_option, notify_option, eco_guard, http_client, scrubber, clock.
	 * @throws \InvalidArgumentException When $service_slug is invalid.
	 */
	public function __construct( string $service_slug, $passport = null, array $options = array() ) {
		$validated = IdentitySanitizer::validate_strict_slug( $service_slug );
		if ( '' === $validated ) {
			throw new \InvalidArgumentException( 'Invalid WalletClient service_slug.' );
		}

		$prefix     = str_replace( '-', '_', $validated );
		$raw_root   = isset( $options['api_root'] ) && is_string( $options['api_root'] ) ? rtrim( trim( $options['api_root'] ), '/' ) : self::DEFAULT_API_ROOT;
		$cache_opt  = isset( $options['cache_option'] ) && is_string( $options['cache_option'] ) && '' !== trim( $options['cache_option'] ) ? trim( $options['cache_option'] ) : ( $prefix . '_wallet_status' );
		$notify_opt = isset( $options['notify_option'] ) && is_string( $options['notify_option'] ) && '' !== trim( $options['notify_option'] ) ? trim( $options['notify_option'] ) : ( $prefix . '_wallet_notify_state' );

		$this->cfg         = array(
			'slug'          => $validated,
			'api_root'      => 0 === strpos( $raw_root, 'https://' ) ? $raw_root : self::DEFAULT_API_ROOT,
			'cache_option'  => $cache_opt,
			'notify_option' => $notify_opt,
		);
		$this->passport    = $passport instanceof PassportClient ? $passport : null;
		$this->eco_guard   = isset( $options['eco_guard'] ) && $options['eco_guard'] instanceof EcoServiceGuard ? $options['eco_guard'] : null;
		$this->scrubber    = isset( $options['scrubber'] ) && $options['scrubber'] instanceof LogScrubber ? $options['scrubber'] : new LogScrubber();
		$this->http_client = isset( $options['http_client'] ) && $options['http_client'] instanceof SafeHttpClient ? $options['http_client'] : new SafeHttpClient( array( 'scrubber' => $this->scrubber ) );
		$this->clock       = isset( $options['clock'] ) && is_callable( $options['clock'] ) ? $options['clock'] : null;
	}

	/**
	 * Render-safe read of local wallet cache or WPCY identity snapshot (zero HTTP).
	 *
	 * @return array<string, mixed>
	 */
	public function get_cached_status(): array {
		$slug = $this->cfg['slug'];
		if ( function_exists( 'get_option' ) ) {
			$cached = get_option( $this->cfg['cache_option'], null );
			if ( is_array( $cached ) ) {
				return WalletStatusParser::sanitize_status( $cached, $slug );
			}
		}
		if ( null !== $this->passport ) {
			$identity = $this->passport->get_site_identity();
			if ( ! empty( $identity['bound'] ) && is_array( $identity['wallet_status'] ) ) {
				return WalletStatusParser::sanitize_status( $identity['wallet_status'], $slug );
			}
		}
		return WalletStatusParser::default_status( $slug );
	}

	/**
	 * Actively refresh wallet balance from `GET /api/v1/wallet/status?service=<slug>`.
	 *
	 * @param string|null $override_token Optional temporary token for test connection (does not overwrite cache).
	 * @return array<string, mixed>|\WP_Error
	 */
	public function refresh_status( ?string $override_token = null ) {
		if ( null !== $this->eco_guard ) {
			$gate = $this->eco_guard->assert_service_enabled( 'wenpai_wallet' );
			if ( is_wp_error( $gate ) ) {
				return $gate;
			}
		}

		$is_override = null !== $override_token && '' !== trim( $override_token );
		$token       = $is_override ? trim( (string) $override_token ) : $this->resolve_bearer_token();
		if ( '' === $token ) {
			return new \WP_Error( 'wenpai_wallet_unauthenticated', '尚未配置有效的文派服务令牌，无法查询钱包余额。', array( 'status' => 401 ) );
		}

		$req_args            = array();
		$req_args['timeout'] = SafeHttpClient::DEFAULT_TIMEOUT;
		$req_args['headers'] = array( 'Authorization' => 'Bearer ' . $token );

		$response = $this->http_client->get_json( $this->cfg['api_root'] . '/wallet/status?service=' . rawurlencode( $this->cfg['slug'] ), $req_args );
		if ( is_wp_error( $response ) ) {
			return $this->scrub_error( $response, array( $token ) );
		}

		if ( ! array_key_exists( 'configured', $response ) ) {
			$response['configured'] = true;
		}
		$clean = WalletStatusParser::sanitize_status( $response, $this->cfg['slug'] );
		if ( ! $is_override ) {
			$this->persist_cache( $clean );
		}
		return $clean;
	}

	/**
	 * Redeem a `WP-CASH` / `WP-GIFT` / `WP-PROMO` recharge card (delegation first, direct Bearer fallback).
	 *
	 * @param string $raw_code User-submitted card code.
	 * @return array<string, mixed>|\WP_Error
	 */
	public function redeem_card( string $raw_code ) {
		$canonical = CardCodeNormalizer::normalize( $raw_code );
		if ( '' === $canonical ) {
			return new \WP_Error( 'wenpai_invalid_card_code', '充值卡格式无效，请检查卡密后重试。', array( 'status' => 400 ) );
		}
		if ( null !== $this->eco_guard ) {
			$gate = $this->eco_guard->assert_service_enabled( 'wenpai_wallet' );
			if ( is_wp_error( $gate ) ) {
				return $gate;
			}
		}

		$slug      = $this->cfg['slug'];
		$site_uuid = null !== $this->passport ? $this->passport->resolve_site_uuid( false ) : '';
		$idem_salt = (string) ( SecretBox::resolve_auth_salt() ?? 'wenpai-redeem-idem' );
		$idem_key  = SignedRequestBuilder::deterministic_idempotency_key( 'wallet_redeem', array( $slug, $site_uuid, $canonical ), $idem_salt );

		$delegated_err = null;
		if ( function_exists( 'apply_filters' ) ) {
			$context   = array(
				'service_slug'    => $slug,
				'source_service'  => $slug,
				'site_uuid'       => $site_uuid,
				'idempotency_key' => $idem_key,
			);
			$delegated = apply_filters( 'wenpai_wallet_redeem_card', null, $canonical, $context );
			if ( is_array( $delegated ) ) {
				return $this->finalize_redeem_payload( $delegated, $canonical );
			}
			if ( is_wp_error( $delegated ) ) {
				$err_data   = $delegated->get_error_data();
				$err_status = is_array( $err_data ) && isset( $err_data['status'] ) ? (int) $err_data['status'] : 0;
				if ( in_array( $err_status, array( 400, 404, 409, 422, 429 ), true ) ) {
					return $this->scrub_error( $delegated, array( $raw_code, $canonical ) );
				}
				$delegated_err = $delegated;
			}
		}

		$token = $this->resolve_bearer_token();
		if ( '' === $token ) {
			return is_wp_error( $delegated_err )
				? $this->scrub_error( $delegated_err, array( $raw_code, $canonical ) )
				: new \WP_Error( 'wenpai_wallet_unauthenticated', '请先绑定文派通行证或配置服务令牌后再核销充值卡。', array( 'status' => 401 ) );
		}

		$post_body = array(
			'card_code'      => $canonical,
			'service_slug'   => $slug,
			'source_service' => $slug,
			'site_uuid'      => $site_uuid,
		);
		$post_args = array(
			'timeout' => SafeHttpClient::DEFAULT_TIMEOUT,
			'headers' => SignedRequestBuilder::build_bearer_headers( $token, $idem_key ),
		);
		$response  = $this->http_client->post_json( $this->cfg['api_root'] . '/wallet/redeem', $post_body, $post_args );
		if ( is_wp_error( $response ) ) {
			return $this->scrub_error( $response, array( $raw_code, $canonical, $token ) );
		}

		return $this->finalize_redeem_payload( $response, $canonical );
	}

	/**
	 * Passively update cached wallet snapshot from business cloud gateway HTTP response headers.
	 *
	 * @param mixed $headers Response headers array or dictionary object.
	 * @return bool
	 */
	public function sync_from_response_headers( $headers ): bool {
		$parsed = WalletStatusParser::extract_header_credits( $headers );
		if ( null === $parsed ) {
			return false;
		}
		$current               = $this->get_cached_status();
		$current['configured'] = true;
		if ( null !== $parsed['remaining'] ) {
			$current['available_for_service'] = $parsed['remaining'];
			$current['balance']               = max( $parsed['remaining'], (int) $current['balance'] );
		}
		if ( null !== $parsed['limit'] ) {
			$current['monthly_cap'] = $parsed['limit'];
		}
		$current['status'] = $this->evaluate_balance_level( $current )['level'];
		return $this->persist_cache( WalletStatusParser::sanitize_status( $current, $this->cfg['slug'] ) );
	}

	/**
	 * Evaluate L0–L3 balance level state machine (`healthy` | `low` | `critical` | `insufficient` | `unconfigured`).
	 *
	 * @param array<string, mixed> $wallet_status   Sanitized or raw wallet_status snapshot.
	 * @param int                  $required_points Points required by an active user action (0 for periodic check).
	 * @return array<string, mixed>
	 */
	public function evaluate_balance_level( array $wallet_status, int $required_points = 0 ): array {
		$clean = WalletStatusParser::sanitize_status( $wallet_status, $this->cfg['slug'] );
		return WalletStatusParser::evaluate_level(
			$clean,
			max( 0, $required_points ),
			$this->now(),
			$this->is_low_notice_dismissed(),
			$this->should_emit_critical_alert()
		);
	}

	/**
	 * Snooze L1 low-balance inline notice for $days (default 7 days).
	 *
	 * @param int $days Snooze days.
	 * @return void
	 */
	public function dismiss_low_notice( int $days = 7 ): void {
		$state                        = $this->read_notify_state();
		$state['low_dismissed_until'] = $this->now() + ( max( 1, $days ) * 86400 );
		$this->write_notify_state( $state );
	}

	/**
	 * Whether L1 low-balance inline notice is currently snoozed.
	 *
	 * @return bool
	 */
	public function is_low_notice_dismissed(): bool {
		$state = $this->read_notify_state();
		return isset( $state['low_dismissed_until'] ) && (int) $state['low_dismissed_until'] > $this->now();
	}

	/**
	 * Check whether an L2 critical alert may be emitted under strict 72-hour deduplication.
	 *
	 * @return bool
	 */
	public function should_emit_critical_alert(): bool {
		$state = $this->read_notify_state();
		$last  = isset( $state['critical_emitted_at'] ) ? (int) $state['critical_emitted_at'] : 0;
		return 0 === $last || ( $this->now() - $last ) >= self::NOTIFY_DEDUPE_TTL;
	}

	/**
	 * Record timestamp of an emitted L2 critical alert for 72-hour deduplication.
	 *
	 * @return void
	 */
	public function mark_critical_alert_emitted(): void {
		$state                        = $this->read_notify_state();
		$state['critical_emitted_at'] = $this->now();
		$this->write_notify_state( $state );
	}

	/**
	 * Build standard HTTP 402 shortfall comparison modal payload.
	 *
	 * @param int                              $required_points  Points required by attempted action.
	 * @param array<string, mixed>|null        $wallet_status    Optional snapshot (reads cached when null).
	 * @param array<int, array<string, mixed>> $fallback_options Equal-footing fallback choices.
	 * @return array<string, mixed>
	 */
	public function build_402_payload( int $required_points, ?array $wallet_status = null, array $fallback_options = array() ): array {
		$clean     = WalletStatusParser::sanitize_status( null !== $wallet_status ? $wallet_status : $this->get_cached_status(), $this->cfg['slug'] );
		$shortfall = max( 0, max( 0, $required_points ) - (int) $clean['available_for_service'] );
		$pack      = is_array( $clean['recommended_pack'] ) && (int) $clean['recommended_pack']['points'] >= $shortfall
			? $clean['recommended_pack']
			: WalletStatusParser::recommend_pack( $shortfall );
		$topup_url = $this->build_topup_url( isset( $pack['sku'] ) ? (string) $pack['sku'] : null );

		return WalletStatusParser::build_402( $this->cfg['slug'], $required_points, $clean, $topup_url, $fallback_options );
	}

	/**
	 * Build source-attributed checkout URL strictly anchored to `https://wenpai.net/`.
	 *
	 * @param string|null $pack_sku Optional recommended pack SKU.
	 * @return string
	 */
	public function build_topup_url( ?string $pack_sku = null ): string {
		$query = array( 'source' => $this->cfg['slug'] );
		if ( null !== $pack_sku && '' !== trim( $pack_sku ) ) {
			$clean_sku = (string) preg_replace( '/[^A-Za-z0-9_-]/', '', trim( $pack_sku ) );
			if ( '' !== $clean_sku ) {
				$query['pack'] = $clean_sku;
			}
		}
		return self::DEFAULT_TOPUP_URL . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Determine whether all billing/credits UI must stay hidden (offline, disabled wallet, whitelabel, or pure BYOK).
	 *
	 * @param bool $has_active_byok Whether user configured their own BYOK API key.
	 * @param bool $cloud_enabled   Whether official WenPai cloud channel is actively enabled.
	 * @return bool
	 */
	public function should_hide_billing_ui( bool $has_active_byok = false, bool $cloud_enabled = false ): bool {
		if ( EcoServiceGuard::is_offline_mode() || PassportClient::is_whitelabel_hidden( $this->cfg['slug'] ) ) {
			return true;
		}
		if ( null !== $this->eco_guard && ! $this->eco_guard->is_service_enabled( 'wenpai_wallet' ) ) {
			return true;
		}
		return $has_active_byok && ! $cloud_enabled;
	}

	/**
	 * Normalize nested or flat A/B1/B2 bucket array.
	 *
	 * @param mixed $raw Raw breakdown data.
	 * @return array<string, mixed>|null
	 */
	public static function normalize_breakdown( $raw ): ?array {
		return WalletStatusParser::normalize_breakdown( $raw );
	}

	/**
	 * Format FEFO breakdown summary string.
	 *
	 * @param array<string, mixed> $breakdown Breakdown array.
	 * @return string
	 */
	public static function format_breakdown_text( array $breakdown ): string {
		return WalletStatusParser::format_breakdown_text( $breakdown );
	}

	/**
	 * Normalize and cache a successful redeem response.
	 *
	 * @param array<string, mixed> $raw       Raw redeem response.
	 * @param string               $canonical Canonical card code.
	 * @return array<string, mixed>
	 */
	private function finalize_redeem_payload( array $raw, string $canonical ): array {
		$raw_wallet = isset( $raw['wallet_status'] ) && is_array( $raw['wallet_status'] ) ? $raw['wallet_status'] : $raw;
		if ( ! array_key_exists( 'configured', $raw_wallet ) ) {
			$raw_wallet['configured'] = true;
		}
		$wallet = WalletStatusParser::sanitize_status( $raw_wallet, $this->cfg['slug'] );
		$this->persist_cache( $wallet );
		return CardCodeNormalizer::format_redeem_result( $raw, $canonical, $wallet );
	}

	/**
	 * Resolve Bearer token from bound PassportClient.
	 *
	 * @return string
	 */
	private function resolve_bearer_token(): string {
		return null !== $this->passport ? trim( $this->passport->resolve_token()['token'] ) : '';
	}

	/**
	 * Persist wallet snapshot to non-autoload option.
	 *
	 * @param array<string, mixed> $status Sanitized status.
	 * @return bool
	 */
	private function persist_cache( array $status ): bool {
		return function_exists( 'update_option' ) && (bool) update_option( $this->cfg['cache_option'], $status, false );
	}

	/**
	 * Read notification dedupe/snooze state.
	 *
	 * @return array<string, int>
	 */
	private function read_notify_state(): array {
		$raw = function_exists( 'get_option' ) ? get_option( $this->cfg['notify_option'], array() ) : array();
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Write notification dedupe/snooze state (`autoload = false`).
	 *
	 * @param array<string, int> $state State map.
	 * @return void
	 */
	private function write_notify_state( array $state ): void {
		if ( function_exists( 'update_option' ) ) {
			update_option( $this->cfg['notify_option'], $state, false );
		}
	}

	/**
	 * Scrub any known card codes or tokens from a WP_Error before returning.
	 *
	 * @param \WP_Error          $error   Original error.
	 * @param array<int, string> $secrets Known secret literals.
	 * @return \WP_Error
	 */
	private function scrub_error( \WP_Error $error, array $secrets ): \WP_Error {
		return new \WP_Error( $error->get_error_code(), $this->scrubber->redact( (string) $error->get_error_message(), $secrets ), $error->get_error_data() );
	}

	/**
	 * Return current Unix timestamp.
	 *
	 * @return int
	 */
	private function now(): int {
		return null !== $this->clock ? (int) call_user_func( $this->clock ) : time();
	}
}
