<?php
/**
 * Licenses & commercial update providers screen (`?page=wpcy-licenses`).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\ProvidersView;
use WenPai\ChinaYes\Admin\UiMode;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Core\InstallRegistration;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningModule;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningSanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders Site Passport, White-Label authorization, and commercial update providers.
 */
final class LicensesView {

	/**
	 * Render dedicated Licenses screen (`?page=wpcy-licenses`).
	 *
	 * @param array<string, mixed> $settings Settings snapshot.
	 * @param bool                 $locked   Whether subsite settings are network-locked.
	 */
	public static function render( array $settings, bool $locked = false ): void {
		$locked        = $locked || UiMode::is_soft_locked( $settings );
		$wl            = WhiteLabel::resolve( $settings );
		$binding_state = KitUi::binding_state();
		$bind_status   = $binding_state['status'];
		$bind_error    = $binding_state['last_error_message'];
		$is_bound      = 'bound' === $bind_status;
		$wl_const      = defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' );
		$wl_on         = ! empty( $wl['enabled'] );
		$hide_links    = ( $wl_on && ! empty( $wl['hide_links'] ) )
			|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
		if ( $wl_on && $hide_links ) {
			\Wenpai_Admin_Shell::page_head(
				__( '授权与账号', 'wp-china-yes' ),
				'',
				\Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '返回概览', 'wp-china-yes' ),
						'href'    => KitUi::page_url( 'wpcy' ),
						'variant' => 'secondary',
					)
				)
			);
			echo '<div class="wenpai-stack" data-wpcy-screen="licenses">';
			\Wenpai_Admin_UI::notice(
				array(
					'tone' => 'info',
					'text' => __( '当前站点已启用白标精简模式，通行证管理入口已隐藏。', 'wp-china-yes' ),
				)
			);
			echo '</div>';
			return;
		}
		$suppress_bind_ui = ! $is_bound && ( $wl_const || $hide_links );
		$scan             = ConflictDetector::scan();
		$comp_count       = count( $scan['synergies'] );
		$wl_url           = KitUi::page_url( 'wpcy-features', false, array( 'module' => 'whitelabel' ) );
		$svc_url          = KitUi::page_url( 'wpcy-services' );
		$bind_attrs       = array(
			'data-wpcy-action' => 'bind',
			'data-wpcy-bound'  => $is_bound ? '1' : '0',
		);
		if ( $is_bound ) {
			$bind_attrs = array_merge( $bind_attrs, KitUi::unbind_confirm_attrs() );
		}
		$head_action_button = $suppress_bind_ui
			? ''
			: \Wenpai_Admin_UI::button_html(
				array(
					'label'    => $is_bound ? __( '解除绑定', 'wp-china-yes' ) : __( '绑定本站', 'wp-china-yes' ),
					'variant'  => $is_bound ? 'secondary' : 'primary',
					'disabled' => $locked,
					'attrs'    => $bind_attrs,
				)
			);

		\Wenpai_Admin_Shell::page_head(
			__( '通行证', 'wp-china-yes' ),
			'',
			$head_action_button
		);

		echo '<div class="wenpai-stack" data-wpcy-screen="licenses">';
		AgentViewHelpers::render_agent_lock_banner( $settings );

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '站点通行证与服务权益', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array( 'data-wpcy-licenses-passport' => '1' ),
			)
		);
		if ( ! $suppress_bind_ui ) {
			$default_passport_desc = $wl_on
				? __( '绑定一次即可同步全站额度与授权状态，已装配套组件自动复用。', 'wp-china-yes' )
				: __( '绑定一次即可同步全站额度与授权状态，已装文派组件自动复用。', 'wp-china-yes' );
			$passport_desc         = $default_passport_desc;
			$failed_fallback_desc  = self::failed_binding_fallback_hint();
			if ( $is_bound ) {
				$passport_pill_text  = __( '已绑定', 'wp-china-yes' );
				$passport_pill_state = 'ok';
			} elseif ( 'pending' === $bind_status ) {
				$passport_pill_text  = __( '验证中…', 'wp-china-yes' );
				$passport_pill_state = 'warn';
			} elseif ( 'failed' === $bind_status ) {
				$passport_pill_text  = __( '绑定失败', 'wp-china-yes' );
				$passport_pill_state = 'bad';
				$passport_desc       = '' !== $bind_error ? $bind_error : $failed_fallback_desc;
			} else {
				$passport_pill_text  = __( '未绑定', 'wp-china-yes' );
				$passport_pill_state = 'mute';
			}
			\Wenpai_Admin_UI::row(
				array(
					'icon'         => 'user',
					'title'        => $wl_on ? __( '云端服务账号', 'wp-china-yes' ) : __( '文派通行证', 'wp-china-yes' ),
					'desc'         => $passport_desc,
					'pill'         => array(
						'text'  => $passport_pill_text,
						'state' => $passport_pill_state,
					),
					'control_html' => ! $hide_links && ! $wl_const
						? \Wenpai_Admin_UI::button_html(
							array(
								'label'   => __( '控制台', 'wp-china-yes' ),
								'href'    => 'https://wenpai.net/my-account/my-sites/',
								'target'  => '_blank',
								'variant' => 'ghost',
								'size'    => 'sm',
							)
						)
						: '',
					'attrs'        => array(
						'data-wpcy-passport-row'    => '1',
						'data-wpcy-default-desc'    => $default_passport_desc,
						'data-wpcy-failed-fallback' => $failed_fallback_desc,
					),
				)
			);
		}
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'shield-check',
				'title'        => __( '全套品牌白标', 'wp-china-yes' ),
				'desc'         => $wl_on
					? __( '满足商业和个性品牌需求，一次授权覆盖全站配套组件品牌与推荐位。', 'wp-china-yes' )
					: __( '满足商业和个性品牌需求，一次授权覆盖全站文派组件品牌与推荐位。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => ! empty( $wl['entitled'] ) ? __( '已授权', 'wp-china-yes' ) : __( '未开通', 'wp-china-yes' ),
					'state' => ! empty( $wl['entitled'] ) ? 'ok' : 'mute',
				),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '配置', 'wp-china-yes' ),
						'href'    => $wl_url,
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				),
			)
		);
		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'link',
				'title'        => __( '组件联动', 'wp-china-yes' ),
				'desc'         => $wl_on
					? __( '向已启用的配套扩展插件共享站点身份与云端额度。', 'wp-china-yes' )
					: __( '向文派心思、文派智储、文派头像等已启用插件共享站点身份与云额度。', 'wp-china-yes' ),
				'pill'         => array(
					'text'  => $comp_count > 0
						? sprintf( /* translators: %d: active WenPai companion plugin count */ __( '%d 款已联动', 'wp-china-yes' ), $comp_count )
						: __( '暂未启用伴生插件', 'wp-china-yes' ),
					'state' => $comp_count > 0 ? 'ok' : 'mute',
				),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '查看组件', 'wp-china-yes' ),
						'href'    => $svc_url,
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				),
			)
		);
		\Wenpai_Admin_UI::card_close();

		if ( $is_bound && ! $hide_links && ! $wl_const ) {
			self::render_wallet_card( $locked );
		}

		ProvidersView::render_card( $wl, $locked );

		echo '</div>';
	}

	/**
	 * Render calm passport balance summary and recharge card redemption disclosure.
	 *
	 * Rendered only on bound sites when White-Label does not suppress official links.
	 * Reads cached wallet state only (zero blocking HTTP).
	 *
	 * @since 4.1.0
	 *
	 * @param bool $locked Whether subsite settings are network-locked.
	 */
	private static function render_wallet_card( bool $locked ): void {
		$snapshot  = self::read_cached_wallet_and_uuid();
		$wallet    = $snapshot['wallet_status'];
		$site_uuid = $snapshot['site_uuid'];
		$topup_url = self::build_topup_url( $wallet, $site_uuid );
		$avail     = (int) ( $wallet['available_for_service'] ?? ( $wallet['balance'] ?? 0 ) );
		$status    = (string) ( $wallet['status'] ?? 'unconfigured' );
		$bd        = isset( $wallet['breakdown'] ) && is_array( $wallet['breakdown'] ) ? $wallet['breakdown'] : array();
		$cash      = (int) ( $bd['cash'] ?? 0 );
		$gift      = (int) ( $bd['gift'] ?? 0 );
		$promo     = (int) ( $bd['scoped_promo'] ?? 0 );
		$fmt       = static function ( int $n ): string {
			return function_exists( 'number_format_i18n' ) ? number_format_i18n( $n ) : number_format( $n );
		};

		if ( ! empty( $wallet['configured'] ) ) {
			$parts = array();
			if ( $promo > 0 ) {
				/* translators: %s: formatted scoped promo points */
				$parts[] = sprintf( __( '定向体验 %s', 'wp-china-yes' ), $fmt( $promo ) );
			}
			if ( $gift > 0 ) {
				/* translators: %s: formatted gift points */
				$parts[] = sprintf( __( '通用赠送 %s', 'wp-china-yes' ), $fmt( $gift ) );
			}
			if ( $cash > 0 ) {
				/* translators: %s: formatted cash points */
				$parts[] = sprintf( __( '通用实付 %s', 'wp-china-yes' ), $fmt( $cash ) );
			}
			if ( array() !== $parts ) {
				$desc = sprintf(
					/* translators: 1: formatted total available points, 2: bucket breakdown joined by plus */
					__( '可用总积分：%1$s（含%2$s）', 'wp-china-yes' ),
					$fmt( $avail ),
					implode( ' + ', $parts )
				);
			} else {
				/* translators: %s: formatted total available points */
				$desc = sprintf( __( '可用总积分：%s', 'wp-china-yes' ), $fmt( $avail ) );
			}

			$pill_text = sprintf(
				/* translators: %s: formatted total available points */
				__( '%s 积分', 'wp-china-yes' ),
				$fmt( $avail )
			);
			$pill_state = 'ok';
			if ( 'low' === $status || 'critical' === $status ) {
				$pill_state = 'warn';
			} elseif ( 'insufficient' === $status ) {
				$pill_state = 'bad';
			}
		} else {
			$desc       = __( '暂未同步余额，可核销充值卡或在控制台查看。', 'wp-china-yes' );
			$pill_text  = __( '待同步', 'wp-china-yes' );
			$pill_state = 'mute';
		}

		$dis_attr = $locked ? ' disabled="disabled"' : '';

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '通行证余额与充值卡核销', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array( 'data-wpcy-wallet-card' => '1' ),
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'cloud',
				'title'        => __( '可用总积分', 'wp-china-yes' ),
				'desc'         => $desc,
				'pill'         => array(
					'text'  => $pill_text,
					'state' => $pill_state,
				),
				'control_html' => \Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '快捷充值', 'wp-china-yes' ),
						'href'    => $topup_url,
						'target'  => '_blank',
						'variant' => 'ghost',
						'size'    => 'sm',
					)
				),
				'attrs'        => array( 'data-wpcy-wallet-row' => '1' ),
			)
		);

		$redeem_btn = \Wenpai_Admin_UI::button_html(
			array(
				'label'    => __( '确认核销', 'wp-china-yes' ),
				'type'     => 'submit',
				'variant'  => 'secondary',
				'size'     => 'sm',
				'disabled' => $locked,
				'attrs'    => array( 'data-wpcy-wallet-redeem-btn' => '1' ),
			)
		);

		$form_html  = '<form class="wpcy-inline-bar" data-wpcy-wallet-redeem-form="1">';
		$form_html .= '<label class="screen-reader-text" for="wpcy-wallet-card-code">' . esc_html__( '充值卡密', 'wp-china-yes' ) . '</label>';
		$form_html .= '<input id="wpcy-wallet-card-code" type="text" name="code" autocomplete="off" spellcheck="false" maxlength="40" placeholder="WP-CASH-XXXX-XXXX-XXXX" data-wpcy-wallet-code="1"' . $dis_attr . '>';
		$form_html .= $redeem_btn;
		$form_html .= '</form>';
		$form_html .= '<p class="meta" data-wpcy-wallet-redeem-msg="1" role="status" aria-live="polite"></p>';

		\Wenpai_Admin_UI::fold_list(
			array(
				'items' => array(
					array(
						'icon'      => 'add',
						'title'     => __( '核销充值卡', 'wp-china-yes' ),
						'desc'      => __( '支持 WP-CASH、WP-GIFT 与 WP-PROMO 卡密，核销后自动并入共享积分。', 'wp-china-yes' ),
						'body_html' => $form_html,
					),
				),
			)
		);

		\Wenpai_Admin_UI::card_close();
	}

	/**
	 * Build validated checkout `topup_url` forwarding `wallet_status['topup_url']` and `site_uuid`.
	 *
	 * @param array<string, mixed> $wallet    Sanitized wallet status payload.
	 * @param string               $site_uuid Bound site UUID.
	 * @return string
	 */
	private static function build_topup_url( array $wallet, string $site_uuid ): string {
		$url = ServiceProvisioningSanitizer::sanitize_topup_url(
			$wallet['topup_url'] ?? null,
			ServiceProvisioningModule::DEFAULT_TOPUP_URL
		);

		$uuid = trim( $site_uuid );
		if ( '' !== $uuid && false === strpos( $url, 'site_uuid=' ) ) {
			$sep  = false === strpos( $url, '?' ) ? '?' : '&';
			$url .= $sep . 'site_uuid=' . rawurlencode( $uuid );
		}

		return $url;
	}

	/**
	 * Read cached sanitized `wallet_status` and `site_uuid` via `wenpai_site_identity` or option fallback.
	 *
	 * @return array{site_uuid: string, wallet_status: array<string, mixed>}
	 */
	private static function read_cached_wallet_and_uuid(): array {
		$site_uuid = '';
		if ( function_exists( 'get_option' ) ) {
			$doc = get_option( 'wpcy_site_identity', array() );
			if ( is_array( $doc ) && isset( $doc['site_uuid'] ) && is_string( $doc['site_uuid'] ) ) {
				$site_uuid = trim( $doc['site_uuid'] );
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$identity = apply_filters( 'wenpai_site_identity', null );
			if ( is_array( $identity ) ) {
				if ( '' === $site_uuid && isset( $identity['site_uuid'] ) && is_string( $identity['site_uuid'] ) ) {
					$site_uuid = trim( $identity['site_uuid'] );
				}
				if ( isset( $identity['wallet_status'] ) && is_array( $identity['wallet_status'] ) ) {
					return array(
						'site_uuid'     => $site_uuid,
						'wallet_status' => ServiceProvisioningModule::sanitize_wallet_status( $identity['wallet_status'] ),
					);
				}
			}
		}

		if ( function_exists( 'get_option' ) ) {
			$cached = get_option( ServiceProvisioningModule::WALLET_CACHE_OPTION, array() );
			if ( is_array( $cached ) && isset( $cached['wallet_status'] ) && is_array( $cached['wallet_status'] ) ) {
				return array(
					'site_uuid'     => $site_uuid,
					'wallet_status' => ServiceProvisioningModule::sanitize_wallet_status( $cached['wallet_status'] ),
				);
			}
		}

		return array(
			'site_uuid'     => $site_uuid,
			'wallet_status' => ServiceProvisioningModule::default_wallet_status(),
		);
	}

	/**
	 * Build concise inline guidance when binding status is `failed` without a stored `last_error_message`.
	 *
	 * @param string|null $site_url Optional site URL override for deterministic unit tests.
	 * @return string
	 */
	public static function failed_binding_fallback_hint( ?string $site_url = null ): string {
		$url = null !== $site_url
			? $site_url
			: ( function_exists( 'home_url' ) ? (string) home_url() : '' );

		$host = '';
		if ( '' !== $url ) {
			$parts = function_exists( 'wp_parse_url' )
				? wp_parse_url( $url )
				: parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- fallback for standalone prototype harness.
			if ( is_array( $parts ) && ! empty( $parts['host'] ) ) {
				$host = (string) $parts['host'];
			}
		}

		if ( '' !== $host && InstallRegistration::is_local_or_private_host( $host ) ) {
			return __( '上次站点连接未完成，当前为本地或内网环境，暂不支持公网回调绑定，请部署至公网可访问站点后重试。', 'wp-china-yes' );
		}

		return __( '上次站点连接未完成，请确认本站公网可访问后点击「绑定本站」重试。', 'wp-china-yes' );
	}
}
