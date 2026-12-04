<?php
/**
 * Capability probing, action/status rendering, choice gate, and plugin state helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Capability_Helpers', false ) ) {
	/**
	 * Capability probing, action/status rendering, choice gate, and plugin state helpers.
	 */
	trait Wenpai_Admin_Capability_Helpers {

		/**
		 * Resolve the sibling's state.
		 *
		 * @param array $args {
		 *     Probe arguments.
		 *
		 *     @type string        $plugin    Sibling plugin file relative to the plugins dir (wpmind/wpmind.php). Fills installed / active.
		 *     @type callable|bool $installed Sibling present (files or class).
		 *     @type callable|bool $active    Sibling plugin active.
		 *     @type callable|bool $available Sibling ready to use (active and configured).
		 * }
		 * @return array{state: string, installed: bool, active: bool, available: bool} state is available|installed|missing.
		 */
		public static function probe( array $args ) {
			$plugin    = isset( $args['plugin'] ) ? (string) $args['plugin'] : '';
			$installed = array_key_exists( 'installed', $args ) ? self::flag( $args['installed'] ) : self::plugin_installed( $plugin );
			$active    = array_key_exists( 'active', $args ) ? self::flag( $args['active'] ) : self::plugin_active( $plugin );
			$available = array_key_exists( 'available', $args ) ? self::flag( $args['available'] ) : $active;
			if ( $available ) {
				$active = true;
			}
			if ( $active ) {
				$installed = true;
			}
			if ( $available ) {
				$state = 'available';
			} elseif ( $installed ) {
				$state = 'installed';
			} else {
				$state = 'missing';
			}
			return array(
				'state'     => $state,
				'installed' => $installed,
				'active'    => $active,
				'available' => $available,
			);
		}

		/**
		 * Next step for the current user, as a status link, or null.
		 *
		 * When missing, only for referral() users (install_plugins, not
		 * dismissed, referrals on): install_url, else learn_url in a new tab;
		 * everyone else gets null (P-7). Installed but inactive: a nonce
		 * activate link when the user can activate plugins. Active (ready or
		 * not): settings_url when the user can manage options.
		 *
		 * @param array $args probe() args plus install_url, learn_url, settings_url, labels.
		 * @return array{url: string, label: string, target?: string}|null
		 */
		public static function action( array $args ) {
			$probe  = self::probe( $args );
			$labels = array_merge( self::LABELS, isset( $args['labels'] ) ? (array) $args['labels'] : array() );
			if ( 'missing' === $probe['state'] ) {
				if ( ! self::referral( $args ) ) {
					return null;
				}
				if ( ! empty( $args['install_url'] ) ) {
					return array(
						'url'   => (string) $args['install_url'],
						'label' => $labels['install'],
					);
				}
				if ( ! empty( $args['learn_url'] ) ) {
					return array(
						'url'    => (string) $args['learn_url'],
						'label'  => $labels['learn'],
						'target' => '_blank',
					);
				}
				return null;
			}
			$plugin = isset( $args['plugin'] ) ? (string) $args['plugin'] : '';
			if ( ! $probe['active'] && '' !== $plugin && self::can( 'activate_plugin', $plugin ) && function_exists( 'wp_nonce_url' ) ) {
				$base = function_exists( 'self_admin_url' ) ? self_admin_url( 'plugins.php' ) : admin_url( 'plugins.php' );
				return array(
					'url'   => wp_nonce_url( $base . '?action=activate&plugin=' . rawurlencode( $plugin ), 'activate-plugin_' . $plugin ),
					'label' => $labels['activate'],
				);
			}
			if ( $probe['active'] && ! empty( $args['settings_url'] ) && self::can( 'manage_options' ) ) {
				return array(
					'url'   => (string) $args['settings_url'],
					'label' => $labels['settings'],
				);
			}
			return null;
		}

		/**
		 * Status payload for field type `status`.
		 *
		 * Each state's array may set level/text/desc/link; a missing link is
		 * filled from action(). Without referral() (referrals off, no
		 * install_plugins, or dismissed) the missing state keeps only its pill
		 * text (a fact, no pitch): no desc, no link. With a pitch it carries
		 * dismiss: array( url, label, slot ) for the 「不再提示」 control.
		 * Installed and active but not ready uses setup_status when given,
		 * else installed_status.
		 *
		 * @param array $args probe() / action() args plus available_status,
		 *                    installed_status, setup_status, missing_status.
		 * @return array{level: string, text: string, desc: string[], link?: array, dismiss?: array}
		 */
		public static function status( array $args ) {
			$probe = self::probe( $args );
			$key   = $probe['state'] . '_status';
			if ( 'installed' === $probe['state'] && $probe['active'] && isset( $args['setup_status'] ) ) {
				$key = 'setup_status';
			}
			$st  = isset( $args[ $key ] ) && is_array( $args[ $key ] ) ? $args[ $key ] : array();
			$out = array(
				'level' => isset( $st['level'] ) ? (string) $st['level'] : ( 'available' === $probe['state'] ? 'ok' : ( 'installed' === $probe['state'] ? 'warn' : 'mute' ) ),
				'text'  => isset( $st['text'] ) ? (string) $st['text'] : '',
				'desc'  => isset( $st['desc'] ) ? array_values( (array) $st['desc'] ) : array(),
			);
			if ( 'missing' === $probe['state'] && ! self::referral( $args ) ) {
				$out['desc'] = array();
				return $out;
			}
			$link = isset( $st['link'] ) && is_array( $st['link'] ) ? $st['link'] : self::action( $args );
			if ( $link ) {
				$out['link'] = $link;
			}
			if ( 'missing' === $probe['state'] && ( $out['desc'] || $link ) ) {
				$dismiss = self::dismiss_link( $args );
				if ( $dismiss ) {
					$out['dismiss'] = $dismiss;
				}
			}
			return $out;
		}

		/**
		 * Choice-card overlay for a capability-gated option.
		 *
		 * When missing: disabled, with hint_missing (e.g. 推荐) for referral()
		 * users only; with referrals off it is hidden instead (the product
		 * drops the choice). After 「不再提示」 or without install_plugins the
		 * choice stays (P-1), only the hint goes. installed / available:
		 * enabled, product copy owns the label; runtime fallback stays with the
		 * product. dismiss is set with the hint (same slot as status()).
		 *
		 * @param array $args probe() args plus optional hint_missing, slot.
		 * @return array{disabled: bool, hint: string, hidden: bool, dismiss: array|null}
		 */
		public static function choice_gate( array $args ) {
			$probe   = self::probe( $args );
			$missing = 'missing' === $probe['state'];
			$on      = self::enabled( $args );
			$hint    = $missing && isset( $args['hint_missing'] ) && self::referral( $args ) ? (string) $args['hint_missing'] : '';
			return array(
				'disabled' => $missing,
				'hint'     => $hint,
				'hidden'   => $missing && ! $on,
				'dismiss'  => '' !== $hint ? self::dismiss_link( $args ) : null,
			);
		}

		/**
		 * The dismiss part of status() / choice_gate(), or null outside WordPress
		 * or without a logged-in user. context is $args['product'] (the
		 * recommended product's name, for the control's accessible name), or ''.
		 *
		 * @param array $args probe() args plus optional slot, labels, product.
		 * @return array{url: string, label: string, slot: string, context: string}|null
		 */
		private static function dismiss_link( array $args ) {
			$slot = self::slot( $args );
			$url  = self::user_id() ? self::dismiss_url( $slot ) : '';
			if ( '' === $url ) {
				return null;
			}
			$labels = array_merge( self::LABELS, isset( $args['labels'] ) ? (array) $args['labels'] : array() );
			return array(
				'url'     => $url,
				'label'   => (string) $labels['dismiss'],
				'slot'    => $slot,
				'context' => isset( $args['product'] ) && is_scalar( $args['product'] ) ? (string) $args['product'] : '',
			);
		}

		/**
		 * Dismissed slots of the current user.
		 *
		 * @return array<string, int>
		 */
		private static function dismissed_list() {
			$uid = self::user_id();
			if ( ! $uid || ! function_exists( 'get_user_meta' ) ) {
				return array();
			}
			$list = get_user_meta( $uid, self::DISMISS_META, true );
			return is_array( $list ) ? $list : array();
		}

		/**
		 * Current user id, 0 outside WordPress.
		 *
		 * @return int
		 */
		private static function user_id() {
			return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		}

		/**
		 * Normalize a slot key.
		 *
		 * @param mixed $slot Raw slot.
		 * @return string
		 */
		private static function slot_key( $slot ) {
			return is_scalar( $slot ) ? substr( (string) preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $slot ) ), 0, 64 ) : '';
		}

		/**
		 * Whether the plugin file exists in the plugins dir.
		 *
		 * @param string $plugin Plugin file relative to the plugins dir.
		 * @return bool
		 */
		private static function plugin_installed( $plugin ) {
			if ( '' === $plugin || ! defined( 'WP_PLUGIN_DIR' ) || false !== strpos( $plugin, '..' ) ) {
				return false;
			}
			return is_file( WP_PLUGIN_DIR . '/' . $plugin );
		}

		/**
		 * Whether the plugin is active on this site or network-wide.
		 *
		 * @param string $plugin Plugin file relative to the plugins dir.
		 * @return bool
		 */
		private static function plugin_active( $plugin ) {
			if ( '' === $plugin ) {
				return false;
			}
			if ( function_exists( 'is_plugin_active' ) ) {
				return is_plugin_active( $plugin );
			}
			if ( in_array( $plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
				return true;
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
				return array_key_exists( $plugin, (array) get_site_option( 'active_sitewide_plugins', array() ) );
			}
			return false;
		}

		/**
		 * Current user capability check, false outside WordPress.
		 *
		 * @param string $cap  Capability.
		 * @param mixed  ...$a Extra args for meta caps.
		 * @return bool
		 */
		private static function can( $cap, ...$a ) {
			return function_exists( 'current_user_can' ) && current_user_can( $cap, ...$a );
		}

		/**
		 * Bool from a flag or a callable.
		 *
		 * @param callable|bool $v Flag or callable returning bool.
		 * @return bool
		 */
		private static function flag( $v ) {
			if ( is_callable( $v ) ) {
				return (bool) call_user_func( $v );
			}
			return (bool) $v;
		}
	}
}
