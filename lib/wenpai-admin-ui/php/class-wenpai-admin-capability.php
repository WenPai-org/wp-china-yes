<?php
/**
 * Cross-plugin capability probe and referral for WenPai sibling products.
 *
 * Use with field type `status` (read-only) and `choice` overlays (hint +
 * disabled). Products pass the sibling's plugin file or callables plus their
 * own copy; the kit only shapes three states (available, installed but not
 * ready, missing) and the permission-aware next step (install, activate,
 * settings). Referral parts can be switched off site-wide, see enabled(),
 * and each user sees them only with install_plugins and until they click
 * 「不再提示」 for that slot (product-guidance.md P-7), see referral().
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/traits/trait-wenpai-admin-capability-helpers.php';

if ( ! class_exists( 'Wenpai_Admin_Capability', false ) ) {

	/**
	 * Sibling-product referral helper (e.g. WPSlug → WenPai XinSi).
	 */
	class Wenpai_Admin_Capability {
		use Wenpai_Admin_Capability_Helpers;

		/**
		 * Default action labels. Products override per call with `labels`.
		 *
		 * @var array<string, string>
		 */
		const LABELS = array(
			'install'  => '安装',
			'activate' => '启用',
			'settings' => '打开设置',
			'learn'    => '了解更多',
			'dismiss'  => '不再提示',
		);

		/**
		 * User meta holding the dismissed referral slots: array( slot => time ).
		 */
		const DISMISS_META = 'wenpai_admin_ui_dismissed';

		/**
		 * The admin-post action and nonce action prefix of 「不再提示」.
		 */
		const DISMISS_ACTION = 'wenpai_admin_ui_dismiss';

		/**
		 * Default 「不再提示」 failure messages by process_dismiss() code. Override or
		 * translate them with the wenpai_admin_ui_dismiss_messages filter (array $messages).
		 *
		 * @var array<string, string>
		 */
		const MESSAGES = array(
			'nonce' => '链接已过期，请刷新页面后再试。',
			'cap'   => '你没有权限关闭这条推荐。',
			'store' => '暂时无法保存，请稍后再试。',
		);

		/**
		 * Failure messages after the wenpai_admin_ui_dismiss_messages filter.
		 *
		 * @return array<string, string>
		 */
		public static function messages() {
			$m = self::MESSAGES;
			if ( function_exists( 'apply_filters' ) ) {
				$m = array_merge( $m, array_map( 'strval', (array) apply_filters( 'wenpai_admin_ui_dismiss_messages', $m ) ) );
			}
			return $m;
		}

		/**
		 * Whether referral parts (recommend hint, install link, missing-state
		 * copy) are shown. Factual states of installed siblings are always shown.
		 *
		 * Off with define( 'WENPAI_ADMIN_UI_REFERRALS', false ) in wp-config.php,
		 * or the wenpai_admin_ui_referrals filter (bool $on, array $args).
		 *
		 * @param array $args Same args as probe(); passed to the filter.
		 * @return bool
		 */
		public static function enabled( array $args = array() ) {
			$on = ! ( defined( 'WENPAI_ADMIN_UI_REFERRALS' ) && ! WENPAI_ADMIN_UI_REFERRALS );
			if ( function_exists( 'apply_filters' ) ) {
				$on = (bool) apply_filters( 'wenpai_admin_ui_referrals', $on, $args );
			}
			return $on;
		}

		/**
		 * Whether the current user sees referral parts for $args (P-7): referrals
		 * are on, the user can install plugins, and has not dismissed the slot.
		 * Editors and authors get facts only, as with referrals off.
		 *
		 * @param array $args probe() args plus optional slot.
		 * @return bool
		 */
		public static function referral( array $args = array() ) {
			return self::enabled( $args ) && self::can( 'install_plugins' ) && ! self::dismissed( self::slot( $args ) );
		}

		/**
		 * Referral slot key: $args['slot'] (product + position, e.g.
		 * 'wpslug-mind-pinyin'), else the sibling's plugin directory, else
		 * 'referral'. Lowercase [a-z0-9_-], at most 64 chars.
		 *
		 * @param array $args probe() args plus optional slot.
		 * @return string
		 */
		public static function slot( array $args ) {
			$slot = isset( $args['slot'] ) ? self::slot_key( $args['slot'] ) : '';
			if ( '' === $slot && ! empty( $args['plugin'] ) ) {
				$parts = explode( '/', (string) $args['plugin'] );
				$slot  = self::slot_key( $parts[0] );
			}
			return '' === $slot ? 'referral' : $slot;
		}

		/**
		 * Whether the current user dismissed this slot.
		 *
		 * @param string $slot Slot key.
		 * @return bool
		 */
		public static function dismissed( $slot ) {
			$slot = self::slot_key( $slot );
			$list = self::dismissed_list();
			return '' !== $slot && isset( $list[ $slot ] );
		}

		/**
		 * Remember 「不再提示」 for the current user (user meta, every browser and device).
		 *
		 * @param string $slot Slot key.
		 * @return bool False when there is no logged-in user or the slot is empty.
		 */
		public static function dismiss( $slot ) {
			$slot = self::slot_key( $slot );
			$uid  = self::user_id();
			if ( '' === $slot || ! $uid || ! function_exists( 'update_user_meta' ) ) {
				return false;
			}
			$list = self::dismissed_list();
			if ( isset( $list[ $slot ] ) ) {
				return true;
			}
			$list[ $slot ] = time();
			return false !== update_user_meta( $uid, self::DISMISS_META, $list );
		}

		/**
		 * The no-JS 「不再提示」 URL: admin-post.php with the slot and a nonce.
		 * Kit JS posts to the same URL with wenpai_js=1.
		 *
		 * @param string $slot Slot key.
		 * @return string '' outside WordPress.
		 */
		public static function dismiss_url( $slot ) {
			$slot = self::slot_key( $slot );
			if ( '' === $slot || ! function_exists( 'wp_nonce_url' ) || ! function_exists( 'admin_url' ) ) {
				return '';
			}
			return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION . '&slot=' . rawurlencode( $slot ) ), self::DISMISS_ACTION . '|' . $slot );
		}

		/**
		 * Check and store one 「不再提示」 request. handle_dismiss() wraps it.
		 *
		 * @param array $req Unslashed request: slot, _wpnonce.
		 * @return array{ok: bool, code: string, slot: string} code is '' | nonce | cap | store.
		 */
		public static function process_dismiss( array $req ) {
			$slot  = isset( $req['slot'] ) && is_string( $req['slot'] ) ? self::slot_key( $req['slot'] ) : '';
			$nonce = isset( $req['_wpnonce'] ) && is_string( $req['_wpnonce'] ) ? $req['_wpnonce'] : '';
			$code  = '';
			if ( '' === $slot || ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, self::DISMISS_ACTION . '|' . $slot ) ) {
				$code = 'nonce';
			} elseif ( ! self::can( 'install_plugins' ) ) {
				$code = 'cap';
			} elseif ( ! self::dismiss( $slot ) ) {
				$code = 'store';
			}
			return array(
				'ok'   => '' === $code,
				'code' => $code,
				'slot' => $slot,
			);
		}

		/**
		 * The admin_post_wenpai_admin_ui_dismiss handler. With wenpai_js=1
		 * (kit JS) it answers JSON; without JS it redirects back to the referring
		 * admin page (wp_safe_redirect). Bad nonce or no install_plugins: 403;
		 * the user meta write failing: 500. Messages: messages().
		 */
		public static function handle_dismiss() {
			$req = array();
			foreach ( array( 'slot', '_wpnonce', 'wenpai_js' ) as $k ) {
				if ( isset( $_REQUEST[ $k ] ) && is_string( $_REQUEST[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- process_dismiss() verifies the nonce.
					$req[ $k ] = sanitize_text_field( wp_unslash( $_REQUEST[ $k ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- process_dismiss() verifies the nonce.
				}
			}
			$js  = ! empty( $req['wenpai_js'] );
			$res = self::process_dismiss( $req );
			if ( ! $res['ok'] ) {
				$all    = self::messages();
				$msg    = isset( $all[ $res['code'] ] ) ? $all[ $res['code'] ] : $all['nonce'];
				$status = 'store' === $res['code'] ? 500 : 403;
				if ( $js ) {
					wp_send_json_error(
						array(
							'message' => $msg,
							'code'    => $res['code'],
						),
						$status
					);
				}
				wp_die(
					esc_html( $msg ),
					'',
					array(
						'response'  => (int) $status,
						'back_link' => true,
					)
				);
			}
			if ( $js ) {
				wp_send_json_success( array( 'slot' => $res['slot'] ) );
			}
			$to = function_exists( 'wp_get_referer' ) ? wp_get_referer() : false;
			wp_safe_redirect( $to ? $to : admin_url() );
			exit;
		}
	}

	if ( function_exists( 'add_action' ) ) {
		add_action( 'admin_post_' . Wenpai_Admin_Capability::DISMISS_ACTION, array( 'Wenpai_Admin_Capability', 'handle_dismiss' ) );
	}
}
