<?php
/**
 * Multisite M1 UI helpers for WPCY Settings & Network Settings screens.
 *
 * Delegates rendering to wenpai-admin-ui v0.16.2 multisite primitives
 * (MULTISITE-STD-2026-20): scope banner, field provenance badge, inline
 * network lock toggle, and hide-subsite-menu row.
 *
 * @package WenPai\ChinaYes\Admin\Views
 * @since   3.9.3
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\Views;

use WenPai\ChinaYes\Admin\AdminModule;
use WenPai\ChinaYes\Admin\WhiteLabel;
use WenPai\ChinaYes\Config\MultisiteStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders MULTISITE-STD-2026-20 controls inside SettingsView.
 */
final class MultisiteUi {

	/**
	 * Whether multisite UI primitives should be shown for the current render context.
	 *
	 * @param bool $network Whether rendering Network Admin.
	 * @return bool
	 */
	public static function is_active( bool $network ): bool {
		return $network || ( function_exists( 'is_multisite' ) && is_multisite() );
	}

	/**
	 * Render compact multisite scope banner on Network Admin or Subsite Admin.
	 *
	 * No-op on single-site installs so single-site layout stays uncluttered.
	 *
	 * @param bool                 $network  Whether rendering Network Admin.
	 * @param array<string, mixed> $settings Optional settings snapshot for white-label neutralization.
	 * @return void
	 */
	public static function render_scope_banner( bool $network, array $settings = array() ): void {
		if ( ! self::is_active( $network ) || ! class_exists( '\Wenpai_Admin_UI', false ) ) {
			return;
		}
		$wl    = WhiteLabel::resolve( $settings );
		$wl_on = ! empty( $wl['enabled'] );

		if ( $network ) {
			\Wenpai_Admin_UI::multisite_scope_banner(
				array(
					'scope' => 'network',
					'title' => $wl_on ? __( '多站点 · 全网默认策略', 'wp-china-yes' ) : __( '文派多站点 · 全网默认策略', 'wp-china-yes' ),
					'desc'  => __( '此处配置作为全网子站默认值；勾选「锁定全网」的加速项将禁止子站修改。', 'wp-china-yes' ),
				)
			);
			return;
		}

		$summary = MultisiteStore::provenance_summary();
		\Wenpai_Admin_UI::multisite_scope_banner(
			array(
				'scope'           => 'site',
				'title'           => $wl_on ? __( '多站点 · 当前子站配置', 'wp-china-yes' ) : __( '文派多站点 · 当前子站配置', 'wp-china-yes' ),
				'locked_count'    => $summary['locked'],
				'inherited_count' => $summary['inherited'],
				'network_url'     => KitUi::page_url( AdminModule::NETWORK_SLUG, true ),
				'network_label'   => __( '前往网络设置', 'wp-china-yes' ),
			)
		);
	}

	/**
	 * Return inline HTML suffix for a lockable setting row:
	 * - Network Admin: inline `network_lock_toggle_html()` checkbox
	 * - Subsite Admin (multisite): inline `field_provenance_badge_html()` pill
	 * - Single-site: empty string
	 *
	 * @param string $field_key Dotted key from MultisiteStore::LOCKABLE_KEYS.
	 * @param bool   $network   Whether rendering Network Admin.
	 * @return string
	 */
	public static function field_control_suffix( string $field_key, bool $network ): string {
		if ( ! self::is_active( $network ) || ! class_exists( '\Wenpai_Admin_UI', false ) ) {
			return '';
		}

		if ( $network ) {
			$locked_keys = MultisiteStore::get_locked_keys();
			$is_locked   = in_array( $field_key, $locked_keys, true );
			return ' ' . \Wenpai_Admin_UI::network_lock_toggle_html(
				$field_key,
				$is_locked,
				'_wenpai_locked_keys[]',
				array(
					'label' => __( '锁定全网', 'wp-china-yes' ),
				)
			);
		}

		$source = MultisiteStore::field_provenance( $field_key );
		return ' ' . \Wenpai_Admin_UI::field_provenance_badge_html( $source );
	}

	/**
	 * Whether a specific field should be disabled on Subsite Admin due to global or per-field lock.
	 *
	 * @param string $field_key Dotted key from MultisiteStore::LOCKABLE_KEYS.
	 * @param bool   $locked    Global subsite lock state (`allow_site_override === false`).
	 * @param bool   $network   Whether rendering Network Admin.
	 * @return bool
	 */
	public static function is_field_disabled( string $field_key, bool $locked, bool $network ): bool {
		if ( $network ) {
			return false;
		}
		return $locked || MultisiteStore::is_key_locked( $field_key );
	}

	/**
	 * Render Network Admin policy card: allow_site_override toggle + hide-subsite-menu row.
	 *
	 * Only rendered when $network === true.
	 *
	 * @param array<string, mixed> $settings Network settings snapshot.
	 * @return void
	 */
	public static function render_network_policy_card( array $settings ): void {
		if ( ! class_exists( '\Wenpai_Admin_UI', false ) ) {
			return;
		}

		$allow_override = ! array_key_exists( 'allow_site_override', $settings ) || ! empty( $settings['allow_site_override'] );
		$hide_menu      = MultisiteStore::is_subsite_menu_hidden();
		$wl             = WhiteLabel::resolve( $settings );
		$wl_on          = ! empty( $wl['enabled'] );
		$brand          = WhiteLabel::brand_name( $settings );

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => $wl_on ? __( '多站点策略', 'wp-china-yes' ) : __( '文派多站点策略', 'wp-china-yes' ),
				'tile'  => false,
			)
		);

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => 'shield-check',
				'title'        => __( '允许子站覆盖未锁定项', 'wp-china-yes' ),
				'tip'          => __( '关闭后所有子站统一继承网络配置，子站后台转为只读；开启后子站仅可调整未勾选「锁定全网」的配置项。', 'wp-china-yes' ),
				'control_html' => KitUi::toggle_control( 'allow_site_override', $allow_override, false ),
			)
		);

		\Wenpai_Admin_UI::network_hide_subsite_menu_row(
			array(
				'layout'  => 'row',
				'name'    => '_wenpai_hide_subsite_menu',
				'id'      => 'wpcy-hide-subsite-menu',
				'checked' => $hide_menu,
				'title'   => $wl_on
					? sprintf( /* translators: %s: plugin brand name */ __( '对子站管理员隐藏%s菜单', 'wp-china-yes' ), $brand )
					: __( '对子站管理员隐藏文派叶子菜单', 'wp-china-yes' ),
				'desc'    => '',
				'tip'     => __( '开启后子站管理员在子站后台将看不到本插件菜单；拥有网络管理权限的超级管理员仍可见。', 'wp-china-yes' ),
			)
		);

		\Wenpai_Admin_UI::card_close();
	}
}
