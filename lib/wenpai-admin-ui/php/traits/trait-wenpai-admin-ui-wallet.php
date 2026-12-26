<?php
/**
 * WalletAndCreditsPanel, gentle balance banner, and UTF-8 BOM CSV export helpers (Unified Credits v2.0 / DESIGN-KIT-2026-16).
 *
 * Zero outbound HTTP during render. Strictly hidden (0 DOM) when offline, BYOK-only, wallet disabled, or whitelabeled.
 *
 * @package Wenpai_Admin_UI
 * @since   0.16.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-wallet-helpers.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Wallet', false ) ) {
	/**
	 * Unified credits & gentle balance guard UI components.
	 */
	trait Wenpai_Admin_UI_Wallet {
		use Wenpai_Admin_UI_Wallet_Helpers;

		/**
		 * Determine whether the Wallet & Credits tab/panel should be visible.
		 *
		 * Strictly returns false when offline, wallet disabled, pure BYOK, or whitelabeled.
		 *
		 * @param array $config Shared visibility/status config.
		 * @return bool
		 */
		public static function wallet_tab_visible( array $config = array() ) {
			$config          = self::args( $config, 'Wenpai_Admin_UI::wallet_tab_visible' );
			$slug            = isset( $config['plugin_slug'] ) && is_scalar( $config['plugin_slug'] ) ? sanitize_key( (string) $config['plugin_slug'] ) : '';
			$has_active_byok = ! empty( $config['has_active_byok'] );
			$cloud_enabled   = ! empty( $config['cloud_enabled'] );

			if ( isset( $config['wallet_client'] ) && is_object( $config['wallet_client'] ) && method_exists( $config['wallet_client'], 'should_hide_billing_ui' ) ) {
				if ( $config['wallet_client']->should_hide_billing_ui( $has_active_byok, $cloud_enabled ) ) {
					return false;
				}
			}

			if ( isset( $config['eco_guard'] ) && is_object( $config['eco_guard'] ) && method_exists( $config['eco_guard'], 'is_service_enabled' ) ) {
				if ( ! $config['eco_guard']->is_service_enabled( 'wenpai_wallet' ) ) {
					return false;
				}
			}

			if ( ! empty( $config['offline_mode'] )
				|| ( class_exists( 'WenPai\\PluginCore\\Ecosystem\\EcoServiceGuard', false ) && \WenPai\PluginCore\Ecosystem\EcoServiceGuard::is_offline_mode() )
				|| ( defined( 'WENPAI_OFFLINE_MODE' ) && (bool) constant( 'WENPAI_OFFLINE_MODE' ) )
			) {
				return false;
			}

			if ( ! empty( $config['whitelabel'] )
				|| ( class_exists( 'WenPai\\PluginCore\\Passport\\PassportClient', false ) && \WenPai\PluginCore\Passport\PassportClient::is_whitelabel_hidden( $slug ) )
				|| self::whitelabel_hide_links( array( 'slug' => $slug ) )
			) {
				return false;
			}

			if ( $has_active_byok && ! $cloud_enabled ) {
				return false;
			}

			$status       = self::wallet_resolve_status( $config );
			$billing_mode = isset( $config['billing_mode'] ) && is_scalar( $config['billing_mode'] )
				? sanitize_key( (string) $config['billing_mode'] )
				: (string) $status['billing_mode'];
			if ( in_array( $billing_mode, array( 'off', 'byok', 'opensource_local' ), true ) ) {
				return false;
			}

			if ( empty( $status['configured'] ) && empty( $config['show_setup_entry'] ) ) {
				return false;
			}

			return true;
		}

		/**
		 * Echo the Wallet & Credits panel (0 DOM when hidden).
		 *
		 * @param array $config Panel configuration.
		 * @return void
		 */
		public static function wallet_credits_panel( array $config = array() ) {
			self::emit( self::wallet_credits_panel_html( $config ) );
		}

		/**
		 * Return the Wallet & Credits panel HTML (empty string when hidden).
		 *
		 * @param array $config Panel configuration (see DESIGN-KIT-2026-16 §2.4).
		 * @return string
		 */
		public static function wallet_credits_panel_html( array $config = array() ) {
			$config = self::args( $config, 'Wenpai_Admin_UI::wallet_credits_panel' );
			if ( ! self::wallet_tab_visible( $config ) ) {
				return '';
			}

			$status         = self::wallet_resolve_status( $config );
			$bd             = $status['breakdown'];
			$nonce          = isset( $config['nonce'] ) ? (string) $config['nonce'] : '';
			$refresh_action = isset( $config['refresh_action'] ) ? sanitize_key( (string) $config['refresh_action'] ) : '';
			$redeem_action  = isset( $config['redeem_action'] ) ? sanitize_key( (string) $config['redeem_action'] ) : '';
			$csv_url        = isset( $config['csv_export_url'] ) && is_string( $config['csv_export_url'] ) ? trim( $config['csv_export_url'] ) : '';
			$ledger_rows    = isset( $config['ledger_rows'] ) && is_array( $config['ledger_rows'] ) ? $config['ledger_rows'] : array();
			$ajax_url       = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
			$wrap_cls       = self::classes( array( 'wenpai-stack', 'wenpai-wallet', self::extra_class( $config ) ) );

			$html  = '<div class="' . esc_attr( $wrap_cls ) . '" data-wenpai-wallet data-ajax="' . esc_attr( $ajax_url ) . '" data-nonce="' . esc_attr( $nonce ) . '"' . self::extra_attrs( $config, array( 'data-wenpai-wallet' ) ) . '>';
			$html .= '<section class="card wenpai-wallet-summary">';

			$banner = self::wallet_balance_banner_html( $config );
			if ( '' !== $banner ) {
				$html .= '<div class="wenpai-wallet-banner-slot">' . $banner . '</div>';
			}

			$html .= '<div class="card-head"><div><h2 class="card-title">共享积分余额</h2><p class="card-sub">全生态通用积分，按先到期优先自动扣减。</p></div></div>';
			$html .= '<div class="wenpai-wallet-hero">';
			$html .= '<div class="wenpai-wallet-hero__main"><span class="wenpai-wallet-hero__label">可用总积分</span>';
			$html .= '<span class="wenpai-wallet-balance" data-wenpai-wallet-balance>' . esc_html( number_format( (int) $status['available_for_service'] ) ) . '</span></div>';
			$html .= '<span class="wenpai-wallet-rate">1 元 = ' . esc_html( number_format( (int) $status['currency_rate'] ) ) . ' 积分</span>';
			$html .= '</div>';

			$exp_date = '';
			if ( ! empty( $bd['next_expiring_at'] ) && is_string( $bd['next_expiring_at'] ) ) {
				$cand = substr( trim( $bd['next_expiring_at'] ), 0, 10 );
				if ( 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $cand ) ) {
					$exp_date = $cand;
				}
			}

			$html .= '<dl class="wenpai-wallet-buckets">';
			$html .= '<div class="wenpai-wallet-bucket"><dt>定向体验</dt><dd><span class="wenpai-wallet-num">' . esc_html( number_format( (int) $bd['scoped_promo'] ) ) . ' 积分</span><span class="meta">仅限当前服务' . ( '' !== $exp_date && (int) $bd['scoped_promo'] > 0 ? ' · 到期 ' . esc_html( $exp_date ) : '' ) . '</span></dd></div>';
			$html .= '<div class="wenpai-wallet-bucket"><dt>通用赠送</dt><dd><span class="wenpai-wallet-num">' . esc_html( number_format( (int) $bd['gift'] ) ) . ' 积分</span><span class="meta">全生态通用' . ( '' !== $exp_date && 0 === (int) $bd['scoped_promo'] && (int) $bd['gift'] > 0 ? ' · 到期 ' . esc_html( $exp_date ) : '' ) . '</span></dd></div>';
			$html .= '<div class="wenpai-wallet-bucket"><dt>通用实付</dt><dd><span class="wenpai-wallet-num">' . esc_html( number_format( (int) $bd['cash'] ) ) . ' 积分</span><span class="meta">全生态通用 · 永不过期</span></dd></div>';
			$html .= '</dl>';
			$html .= '<p class="meta wenpai-wallet-fefo">消费时自动按 先到期定向体验 → 先到期通用赠送 → 通用实付 顺序扣减，调用失败精确退回原分桶。</p>';

			if ( ! empty( $status['redeem_supported'] ) ) {
				$html .= '<div class="wenpai-wallet-redeem" data-wenpai-wallet-redeem-wrap hidden>';
				$html .= '<form method="post" class="wenpai-wallet-redeem__form" data-wenpai-wallet-redeem-form data-action="' . esc_attr( $redeem_action ) . '" data-nonce="' . esc_attr( $nonce ) . '">';
				$html .= '<label class="screen-reader-text" for="wenpai-wallet-card-code">充值卡密</label>';
				$html .= '<input type="text" id="wenpai-wallet-card-code" name="card_code" autocomplete="off" spellcheck="false" placeholder="输入充值卡密（如 WP-CASH-...）" />';
				$html .= '<button type="submit" class="btn btn-primary btn-sm" data-wenpai-human-write="1">确认核销</button>';
				$html .= '</form>';
				$html .= '<p class="wenpai-wallet-redeem__status meta" role="status" aria-live="polite" hidden></p>';
				$html .= '</div>';
			}

			$html .= '<div class="card-foot start">';
			$html .= '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-wallet-refresh data-action="' . esc_attr( $refresh_action ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . self::icon_svg( 'refresh' ) . '刷新余额</button>';
			$html .= '<span class="wenpai-wallet-foot-actions">';
			if ( ! empty( $status['redeem_supported'] ) ) {
				$html .= '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-wallet-open-redeem aria-expanded="false">核销充值卡</button>';
			}
			$html .= '<a class="btn btn-secondary btn-sm" href="' . esc_url( (string) $status['topup_url'] ) . '" target="_blank" rel="noopener noreferrer">快捷充值<span class="screen-reader-text">（在新标签页打开）</span></a>';
			$html .= '</span></div></section>';

			if ( ! array_key_exists( 'show_budget', $config ) || ! empty( $config['show_budget'] ) ) {
				$html .= self::wallet_budget_card_html( $config, $status );
			}

			$head_act = '' !== $csv_url
				? '<a class="btn btn-secondary btn-sm" href="' . esc_url( $csv_url ) . '">' . self::icon_svg( 'download' ) . '导出 CSV 对账单</a>'
				: '';

			$html .= '<section class="card wenpai-wallet-ledger">';
			$html .= '<div class="card-head"><div><h2 class="card-title">积分流水</h2><p class="card-sub">展示近期核销与扣减明细。</p></div>';
			if ( '' !== $head_act ) {
				$html .= '<span class="head-actions">' . $head_act . '</span>';
			}
			$html .= '</div>';
			$html .= self::table_html(
				array(
					'columns' => array(
						'created_at'    => '时间',
						'summary'       => '说明',
						'bucket'        => '分桶',
						'delta'         => array( '变动积分', true ),
						'balance_after' => array( '变动后余额', true ),
					),
					'rows'    => $ledger_rows,
					'empty'   => array(
						'text' => '还没有积分变动记录。',
					),
				)
			);
			$html .= '</section></div>';

			return $html;
		}

		/**
		 * Echo the gentle inline balance banner (0 DOM when healthy or hidden).
		 *
		 * @param array $config Banner configuration.
		 * @return void
		 */
		public static function wallet_balance_banner( array $config = array() ) {
			self::emit( self::wallet_balance_banner_html( $config ) );
		}

		/**
		 * Return gentle inline balance banner HTML (empty string when healthy or hidden).
		 *
		 * @param array $config Banner configuration.
		 * @return string
		 */
		public static function wallet_balance_banner_html( array $config = array() ) {
			$config = self::args( $config, 'Wenpai_Admin_UI::wallet_balance_banner' );
			if ( ! self::wallet_tab_visible( $config ) ) {
				return '';
			}

			$status      = self::wallet_resolve_status( $config );
			$level_state = self::wallet_resolve_level_state( $config, $status );
			$level       = isset( $level_state['level'] ) ? (string) $level_state['level'] : 'healthy';
			$nonce       = isset( $config['nonce'] ) ? (string) $config['nonce'] : '';
			$dismiss_act = isset( $config['dismiss_low_action'] ) ? sanitize_key( (string) $config['dismiss_low_action'] ) : '';
			$ajax_url    = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
			$topup_url   = (string) $status['topup_url'];

			if ( 'healthy' === $level || 'unconfigured' === $level ) {
				return '';
			}

			if ( 'low' === $level ) {
				if ( ! empty( $level_state['dismissed_low'] ) || ( array_key_exists( 'should_show_inline_notice', $level_state ) && ! $level_state['should_show_inline_notice'] ) ) {
					return '';
				}
				$days = $status['estimated_days_left'];
				$msg  = is_int( $days )
					? sprintf( '当前可用积分偏低，按近期用量预计仍可使用 %d 天。', max( 0, $days ) )
					: '当前可用积分偏低，建议留意近期用量。';
				return '<div class="notice wenpai-wallet-notice wenpai-wallet-notice--low" role="status" data-wenpai-wallet-banner="low" data-ajax="' . esc_attr( $ajax_url ) . '">'
					. self::icon_svg( 'info' )
					. '<span class="wenpai-wallet-notice__text">' . esc_html( $msg ) . '</span>'
					. '<span class="wenpai-wallet-notice__actions">'
					. '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-wallet-dismiss-low data-action="' . esc_attr( $dismiss_act ) . '" data-nonce="' . esc_attr( $nonce ) . '">7 天内不再提示</button>'
					. '</span></div>';
			}

			if ( 'critical' === $level ) {
				$msg = '当前可用积分低于下周期预估用量。到期未补充时将自动暂停付费扩展，基础功能不受影响。';
				return '<div class="notice warn wenpai-wallet-notice wenpai-wallet-notice--critical" role="status" data-wenpai-wallet-banner="critical">'
					. self::icon_svg( 'warn' )
					. '<span class="wenpai-wallet-notice__text">' . esc_html( $msg ) . '</span>'
					. '<span class="wenpai-wallet-notice__actions">'
					. '<a class="btn btn-secondary btn-sm" href="' . esc_url( $topup_url ) . '" target="_blank" rel="noopener noreferrer">快捷充值<span class="screen-reader-text">（在新标签页打开）</span></a>'
					. '</span></div>';
			}

			if ( 'insufficient' === $level ) {
				$in_grace    = ! empty( $level_state['in_grace'] );
				$grace_until = isset( $level_state['grace_until'] ) && is_string( $level_state['grace_until'] ) ? trim( $level_state['grace_until'] ) : '';
				$msg         = ( $in_grace && '' !== $grace_until )
					? sprintf( '订阅续费暂未扣款，已进入宽限期（至 %s），期间服务照常运行。', $grace_until )
					: '付费扩展已暂停扣费，当前运行在免费基础层，历史配置与已购快照均已完整保留。';

				$actions = '<a class="btn btn-secondary btn-sm" href="' . esc_url( $topup_url ) . '" target="_blank" rel="noopener noreferrer">快捷充值<span class="screen-reader-text">（在新标签页打开）</span></a>';
				if ( ! empty( $status['redeem_supported'] ) ) {
					$actions .= '<button type="button" class="btn btn-ghost btn-sm" data-wenpai-wallet-open-redeem>核销充值卡</button>';
				}
				return '<div class="notice warn wenpai-wallet-notice wenpai-wallet-notice--insufficient" role="status" data-wenpai-wallet-banner="insufficient">'
					. self::icon_svg( 'warn' )
					. '<span class="wenpai-wallet-notice__text">' . esc_html( $msg ) . '</span>'
					. '<span class="wenpai-wallet-notice__actions">' . $actions . '</span></div>';
			}

			return '';
		}

		/**
		 * Format ledger rows as UTF-8 BOM RFC 4180 CSV with formula-injection protection.
		 *
		 * @param array $rows    Ledger row maps.
		 * @param array $columns Optional column key => label map.
		 * @return string
		 */
		public static function wallet_format_csv_bom( array $rows, array $columns = array() ) {
			if ( array() === $columns ) {
				$columns = array(
					'created_at'    => '时间',
					'summary'       => '说明',
					'bucket'        => '分桶',
					'delta'         => '变动积分',
					'balance_after' => '变动后余额',
				);
			}

			$lines  = array();
			$header = array();
			foreach ( $columns as $label ) {
				$header[] = self::wallet_csv_escape_cell( $label );
			}
			$lines[] = implode( ',', $header );

			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$cells = array();
				foreach ( array_keys( $columns ) as $key ) {
					$cells[] = self::wallet_csv_escape_cell( array_key_exists( $key, $row ) ? $row[ $key ] : '' );
				}
				$lines[] = implode( ',', $cells );
			}

			return "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n";
		}
	}
}
