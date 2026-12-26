<?php
/**
 * Normalization, balance-level evaluation, budget card, and CSV helpers for WalletAndCreditsPanel.
 *
 * @package Wenpai_Admin_UI
 * @since   0.16.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Wallet_Helpers', false ) ) {
	/**
	 * Internal helpers for Wenpai_Admin_UI_Wallet.
	 */
	trait Wenpai_Admin_UI_Wallet_Helpers {

		/**
		 * Normalize a wallet_status v2 snapshot from WalletClient or static config.
		 *
		 * @param array $config Panel/banner configuration.
		 * @return array<string, mixed>
		 */
		protected static function wallet_resolve_status( array $config ) {
			$slug = isset( $config['plugin_slug'] ) && is_scalar( $config['plugin_slug'] ) ? sanitize_key( (string) $config['plugin_slug'] ) : '';
			$raw  = array();
			if ( isset( $config['wallet_client'] ) && is_object( $config['wallet_client'] ) && method_exists( $config['wallet_client'], 'get_cached_status' ) ) {
				$cached = $config['wallet_client']->get_cached_status();
				if ( is_array( $cached ) ) {
					$raw = $cached;
				}
			} elseif ( isset( $config['wallet_status'] ) && is_array( $config['wallet_status'] ) ) {
				$raw = $config['wallet_status'];
			}

			$bd_raw = isset( $raw['breakdown'] ) && is_array( $raw['breakdown'] ) ? $raw['breakdown'] : array();
			$cash   = isset( $bd_raw['cash'] ) && is_numeric( $bd_raw['cash'] ) ? max( 0, (int) $bd_raw['cash'] ) : 0;
			$gift   = isset( $bd_raw['gift'] ) && is_numeric( $bd_raw['gift'] ) ? max( 0, (int) $bd_raw['gift'] ) : 0;
			$promo  = isset( $bd_raw['scoped_promo'] ) && is_numeric( $bd_raw['scoped_promo'] ) ? max( 0, (int) $bd_raw['scoped_promo'] ) : 0;
			$sum    = $cash + $gift + $promo;

			$configured = array_key_exists( 'configured', $raw ) ? ! empty( $raw['configured'] ) : isset( $raw['balance'] );
			$balance    = isset( $raw['balance'] ) && is_numeric( $raw['balance'] ) ? max( 0, (int) $raw['balance'] ) : $sum;
			$available  = isset( $raw['available_for_service'] ) && is_numeric( $raw['available_for_service'] ) ? max( 0, (int) $raw['available_for_service'] ) : $balance;
			$rate       = isset( $raw['currency_rate'] ) && is_numeric( $raw['currency_rate'] ) ? max( 1, (int) $raw['currency_rate'] ) : 1000;
			$exp_at     = isset( $bd_raw['next_expiring_at'] ) && is_string( $bd_raw['next_expiring_at'] ) && '' !== trim( $bd_raw['next_expiring_at'] )
				? trim( $bd_raw['next_expiring_at'] )
				: null;
			$service    = isset( $raw['service_slug'] ) && is_string( $raw['service_slug'] ) && '' !== trim( $raw['service_slug'] )
				? sanitize_key( $raw['service_slug'] )
				: $slug;
			$wl_hide    = self::whitelabel_hide_links(
				array(
					'slug'       => $service,
					'whitelabel' => ! empty( $config['whitelabel'] ),
				)
			);
			$fallback   = 'https://wenpai.net/checkout/credits' . ( '' !== $service ? '?source=' . rawurlencode( $service ) : '' );
			$topup_url  = $wl_hide ? '' : self::wallet_sanitize_topup_url( isset( $raw['topup_url'] ) ? $raw['topup_url'] : '', $fallback );
			if ( '' !== $topup_url ) {
				$topup_url = self::outbound_url( $topup_url, $service, 'wallet', array( 'whitelabel' => false ) );
			}

			$allowed_status = array( 'healthy', 'low', 'critical', 'insufficient', 'unconfigured' );
			$status         = isset( $raw['status'] ) && is_string( $raw['status'] ) && in_array( $raw['status'], $allowed_status, true )
				? $raw['status']
				: ( $configured ? 'healthy' : 'unconfigured' );

			return array(
				'configured'            => $configured,
				'billing_mode'          => isset( $raw['billing_mode'] ) && is_string( $raw['billing_mode'] ) ? sanitize_key( $raw['billing_mode'] ) : 'wallet',
				'service_slug'          => $service,
				'balance'               => $balance,
				'available_for_service' => $available,
				'breakdown'             => array(
					'cash'                 => $cash,
					'gift'                 => $gift,
					'scoped_promo'         => $promo,
					'next_expiring_amount' => isset( $bd_raw['next_expiring_amount'] ) && is_numeric( $bd_raw['next_expiring_amount'] ) ? max( 0, (int) $bd_raw['next_expiring_amount'] ) : 0,
					'next_expiring_at'     => $exp_at,
				),
				'currency_rate'         => $rate,
				'monthly_commitment'    => isset( $raw['monthly_commitment'] ) && is_numeric( $raw['monthly_commitment'] ) ? max( 0, (int) $raw['monthly_commitment'] ) : 0,
				'estimated_days_left'   => isset( $raw['estimated_days_left'] ) && is_numeric( $raw['estimated_days_left'] ) ? max( 0, (int) $raw['estimated_days_left'] ) : null,
				'low_balance_threshold' => isset( $raw['low_balance_threshold'] ) && is_numeric( $raw['low_balance_threshold'] ) ? max( 0, (int) $raw['low_balance_threshold'] ) : 2000,
				'monthly_cap'           => isset( $raw['monthly_cap'] ) && is_numeric( $raw['monthly_cap'] ) ? max( 0, (int) $raw['monthly_cap'] ) : null,
				'overage_enabled'       => ! empty( $raw['overage_enabled'] ),
				'auto_pause_on_empty'   => ! array_key_exists( 'auto_pause_on_empty', $raw ) || ! empty( $raw['auto_pause_on_empty'] ),
				'status'                => $status,
				'grace_until'           => isset( $raw['grace_until'] ) && is_string( $raw['grace_until'] ) && '' !== trim( $raw['grace_until'] ) ? trim( $raw['grace_until'] ) : null,
				'shortfall_for_monthly' => isset( $raw['shortfall_for_monthly'] ) && is_numeric( $raw['shortfall_for_monthly'] ) ? max( 0, (int) $raw['shortfall_for_monthly'] ) : 0,
				'topup_url'             => $topup_url,
				'redeem_supported'      => ! array_key_exists( 'redeem_supported', $raw ) || ! empty( $raw['redeem_supported'] ),
			);
		}

		/**
		 * Resolve L0-L3 balance level state from WalletClient, explicit level_state, or local rules.
		 *
		 * @param array $config Panel/banner config.
		 * @param array $status Normalized wallet_status.
		 * @return array<string, mixed>
		 */
		protected static function wallet_resolve_level_state( array $config, array $status ) {
			if ( isset( $config['level_state'] ) && is_array( $config['level_state'] ) ) {
				$ls = $config['level_state'];
				return array(
					'level'                     => isset( $ls['level'] ) && is_string( $ls['level'] ) ? sanitize_key( $ls['level'] ) : $status['status'],
					'in_grace'                  => ! empty( $ls['in_grace'] ),
					'grace_until'               => isset( $ls['grace_until'] ) && is_string( $ls['grace_until'] ) ? trim( $ls['grace_until'] ) : $status['grace_until'],
					'shortfall'                 => isset( $ls['shortfall'] ) && is_numeric( $ls['shortfall'] ) ? max( 0, (int) $ls['shortfall'] ) : 0,
					'dismissed_low'             => ! empty( $ls['dismissed_low'] ),
					'should_show_inline_notice' => array_key_exists( 'should_show_inline_notice', $ls ) ? ! empty( $ls['should_show_inline_notice'] ) : true,
				);
			}

			if ( isset( $config['wallet_client'] ) && is_object( $config['wallet_client'] ) && method_exists( $config['wallet_client'], 'evaluate_balance_level' ) ) {
				$eval = $config['wallet_client']->evaluate_balance_level( $status );
				if ( is_array( $eval ) ) {
					$eval['dismissed_low'] = isset( $eval['should_show_inline_notice'] ) && 'low' === (string) ( $eval['level'] ?? '' ) && ! $eval['should_show_inline_notice'];
					return $eval;
				}
			}

			if ( empty( $status['configured'] ) ) {
				return array(
					'level'                     => 'unconfigured',
					'in_grace'                  => false,
					'grace_until'               => null,
					'shortfall'                 => 0,
					'dismissed_low'             => false,
					'should_show_inline_notice' => false,
				);
			}

			$avail     = (int) $status['available_for_service'];
			$commit    = (int) $status['monthly_commitment'];
			$low_line  = (int) $status['low_balance_threshold'];
			$days_left = $status['estimated_days_left'];
			$grace     = $status['grace_until'];
			$grace_ts  = false;
			if ( is_string( $grace ) && '' !== trim( $grace ) ) {
				$trimmed_grace = trim( $grace );
				$grace_ts      = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $trimmed_grace )
					? strtotime( $trimmed_grace . ' 23:59:59 UTC' )
					: strtotime( $trimmed_grace );
			}
			$in_grace = false !== $grace_ts && $grace_ts > time();

			if ( 'insufficient' === $status['status'] || $in_grace ) {
				return array(
					'level'                     => 'insufficient',
					'in_grace'                  => $in_grace,
					'grace_until'               => $grace,
					'shortfall'                 => (int) $status['shortfall_for_monthly'],
					'dismissed_low'             => false,
					'should_show_inline_notice' => true,
				);
			}
			if ( 'critical' === $status['status'] || ( $commit > 0 && $avail < $commit ) || ( is_int( $days_left ) && $days_left < 3 ) ) {
				return array(
					'level'                     => 'critical',
					'in_grace'                  => false,
					'grace_until'               => null,
					'shortfall'                 => max( 0, $commit - $avail ),
					'dismissed_low'             => false,
					'should_show_inline_notice' => true,
				);
			}
			if ( 'low' === $status['status'] || $avail < max( 2 * $commit, $low_line ) || ( is_int( $days_left ) && $days_left < 7 ) ) {
				return array(
					'level'                     => 'low',
					'in_grace'                  => false,
					'grace_until'               => null,
					'shortfall'                 => 0,
					'dismissed_low'             => false,
					'should_show_inline_notice' => true,
				);
			}
			return array(
				'level'                     => 'healthy',
				'in_grace'                  => false,
				'grace_until'               => null,
				'shortfall'                 => 0,
				'dismissed_low'             => false,
				'should_show_inline_notice' => false,
			);
		}

		/**
		 * Strictly anchor checkout topup URLs to https://wenpai.net/.
		 *
		 * @param mixed  $raw      Candidate URL.
		 * @param string $fallback Safe fallback URL.
		 * @return string
		 */
		protected static function wallet_sanitize_topup_url( $raw, $fallback = 'https://wenpai.net/checkout/credits' ) {
			if ( ! is_string( $raw ) ) {
				return $fallback;
			}
			$trimmed = trim( $raw );
			if ( 0 !== strpos( $trimmed, 'https://wenpai.net/' ) && 'https://wenpai.net' !== $trimmed ) {
				return $fallback;
			}
			$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $trimmed ) : parse_url( $trimmed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Offline CLI fallback.
			if ( ! is_array( $parts )
				|| 'https' !== strtolower( isset( $parts['scheme'] ) ? (string) $parts['scheme'] : '' )
				|| 'wenpai.net' !== strtolower( isset( $parts['host'] ) ? (string) $parts['host'] : '' )
				|| isset( $parts['user'] )
				|| isset( $parts['pass'] )
			) {
				return $fallback;
			}
			return $trimmed;
		}

		/**
		 * Render the budget controls card (Section C).
		 *
		 * @param array $config Panel configuration.
		 * @param array $status Normalized wallet_status.
		 * @return string
		 */
		protected static function wallet_budget_card_html( array $config, array $status ) {
			$budget_action = isset( $config['budget_action'] ) ? sanitize_key( (string) $config['budget_action'] ) : '';
			$nonce         = isset( $config['nonce'] ) ? (string) $config['nonce'] : '';
			$locks         = isset( $config['budget_locks'] ) && is_array( $config['budget_locks'] ) ? $config['budget_locks'] : array();
			$post_url      = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';
			$rate          = max( 1, (int) $status['currency_rate'] );
			$low_val       = (int) $status['low_balance_threshold'];
			$low_cny       = number_format( $low_val / $rate, 2 );
			$cap_val       = null !== $status['monthly_cap'] ? (string) (int) $status['monthly_cap'] : '';

			$low_ro   = ! empty( $locks['low_balance_threshold']['readonly'] );
			$over_ro  = ! empty( $locks['overage_enabled']['readonly'] );
			$cap_ro   = ! empty( $locks['monthly_cap']['readonly'] );
			$pause_ro = ! empty( $locks['auto_pause_on_empty']['readonly'] );

			$html  = '<section class="card wenpai-wallet-budget">';
			$html .= '<div class="card-head"><div><h2 class="card-title">预算护栏</h2><p class="card-sub">自定义低余额提醒与封顶保护，避免意外超额支出。</p></div></div>';
			$html .= '<form method="post" action="' . esc_url( $post_url ) . '" class="wenpai-wallet-budget-form" data-wenpai-wallet-budget-form>';
			if ( '' !== $budget_action ) {
				$html .= '<input type="hidden" name="action" value="' . esc_attr( $budget_action ) . '" />';
			}
			if ( '' !== $nonce ) {
				$html .= '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '" />';
			}

			$html .= '<div class="field wenpai-field--row">';
			$html .= '<div class="field-label"><label for="wenpai-wallet-low-line">低余额提醒线</label>' . self::wallet_lock_tip( $locks, 'low_balance_threshold' ) . '<p class="field-desc">可用积分低于该值时，仅在钱包与用量页显示温和提醒。</p></div>';
			$html .= '<div class="field-ctl"><div class="wenpai-wallet-inline-input"><input type="number" id="wenpai-wallet-low-line" name="low_balance_threshold" min="0" step="100" value="' . esc_attr( (string) $low_val ) . '" data-wenpai-wallet-rate="' . esc_attr( (string) $rate ) . '"' . disabled( $low_ro, true, false ) . ' /><span class="meta wenpai-wallet-cny-hint" data-wenpai-wallet-low-cny>约 ¥' . esc_html( $low_cny ) . '</span></div></div>';
			$html .= '</div>';

			$html .= '<div class="field wenpai-field--row">';
			$html .= '<div class="field-label"><label for="wenpai-wallet-overage">开启超额弹性护航</label>' . self::wallet_lock_tip( $locks, 'overage_enabled' ) . '<p class="field-desc">允许按月度封顶额度弹性扣费，超出封顶自动停止。</p></div>';
			$html .= '<div class="field-ctl"><span class="wenpai-switch"><input type="hidden" name="overage_enabled" value="0"' . disabled( $over_ro, true, false ) . ' /><input type="checkbox" role="switch" id="wenpai-wallet-overage" name="overage_enabled" value="1" class="wenpai-switch__input"' . checked( ! empty( $status['overage_enabled'] ), true, false ) . disabled( $over_ro, true, false ) . ' /><span class="wenpai-switch__track" aria-hidden="true"></span></span></div>';
			$html .= '</div>';

			$dep_json = wp_json_encode(
				array(
					'field' => 'overage_enabled',
					'is'    => true,
				)
			);
			$html    .= '<div class="field wenpai-field--row" data-wenpai-depends="' . esc_attr( is_string( $dep_json ) ? $dep_json : '' ) . '">';
			$html    .= '<div class="field-label"><label for="wenpai-wallet-monthly-cap">月度封顶积分</label>' . self::wallet_lock_tip( $locks, 'monthly_cap' ) . '<p class="field-desc">留空表示不设额外月度封顶。</p></div>';
			$html    .= '<div class="field-ctl"><input type="number" id="wenpai-wallet-monthly-cap" name="monthly_cap" min="0" step="1000" value="' . esc_attr( $cap_val ) . '" placeholder="例如 50000"' . disabled( $cap_ro, true, false ) . ' /></div>';
			$html    .= '</div>';

			$html .= '<div class="field wenpai-field--row">';
			$html .= '<div class="field-label"><label for="wenpai-wallet-autopause">余额不足自动暂停付费扩展</label>' . self::wallet_lock_tip( $locks, 'auto_pause_on_empty' ) . '<p class="field-desc">余额用尽时自动暂停付费扩展并回退免费基础层，绝不透支。</p></div>';
			$html .= '<div class="field-ctl"><span class="wenpai-switch"><input type="hidden" name="auto_pause_on_empty" value="0"' . disabled( $pause_ro, true, false ) . ' /><input type="checkbox" role="switch" id="wenpai-wallet-autopause" name="auto_pause_on_empty" value="1" class="wenpai-switch__input"' . checked( ! empty( $status['auto_pause_on_empty'] ), true, false ) . disabled( $pause_ro, true, false ) . ' /><span class="wenpai-switch__track" aria-hidden="true"></span></span></div>';
			$html .= '</div>';

			$html .= '<div class="card-foot"><button type="submit" class="btn btn-primary" data-wenpai-human-write="1">保存预算设置</button></div>';
			return $html . '</form></section>';
		}

		/**
		 * Render a lock tip icon when a budget field is network-locked.
		 *
		 * @param array  $locks Budget lock metadata map.
		 * @param string $field Field key.
		 * @return string
		 */
		protected static function wallet_lock_tip( array $locks, $field ) {
			if ( empty( $locks[ $field ]['readonly'] ) ) {
				return '';
			}
			$source = isset( $locks[ $field ]['source'] ) && is_scalar( $locks[ $field ]['source'] ) ? (string) $locks[ $field ]['source'] : 'network';
			$reason = 'constant' === $source ? '该项已由配置文件常量锁定，不可修改。' : '该项已由多站点网络超级管理员统一锁定。';
			return ' ' . self::tip_html(
				array(
					'text'  => $reason,
					'label' => '查看锁定原因',
				)
			);
		}

		/**
		 * Format one RFC 4180 CSV cell with spreadsheet formula-injection protection.
		 *
		 * @param mixed $raw Cell value.
		 * @return string
		 */
		protected static function wallet_csv_escape_cell( $raw ) {
			$val = is_scalar( $raw ) ? (string) $raw : '';
			if ( '' !== $val ) {
				$first = $val[0];
				if ( in_array( $first, array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
					$val = "'" . $val;
				}
			}
			if ( false !== strpbrk( $val, ",\"\r\n" ) ) {
				$val = '"' . str_replace( '"', '""', $val ) . '"';
			}
			return $val;
		}
	}
}
