<?php
/**
 * Commercial extension update providers card view for the Services screen.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin;

use WenPai\ChinaYes\Providers\Presets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the commercial update source card on the Services screen.
 */
final class ProvidersView {

	/**
	 * Render the providers management card unless suppressed by White-Label settings.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $wl     Resolved White-Label settings.
	 * @param bool                 $locked Whether subsite settings are network-locked.
	 * @return void
	 */
	public static function render_card( array $wl, bool $locked ): void {
		if ( ! empty( $wl['enabled'] ) && ! empty( $wl['hide_links'] ) ) {
			return;
		}
		if ( ! class_exists( '\Wenpai_Admin_UI', false ) ) {
			return;
		}

		$wl_on = ! empty( $wl['enabled'] );

		\Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '商业扩展授权与更新源', 'wp-china-yes' ),
				'tile'  => false,
				'attrs' => array(
					'data-wpcy-providers-card' => '1',
					'data-wpcy-locked'         => $locked ? '1' : '0',
				),
			)
		);

		self::render_provider_item(
			Presets::WEIXIAODUO_MALL,
			'plug',
			$wl_on ? __( '商业主题与插件更新源', 'wp-china-yes' ) : __( '薇晓朵商城', 'wp-china-yes' ),
			$wl_on
				? __( '连接商业授权密钥后，已购主题与插件可通过国内通道自动接收升级。', 'wp-china-yes' )
				: __( '连接商城授权密钥后，已购商业主题与插件可通过国内通道自动接收升级。', 'wp-china-yes' ),
			$locked,
			$wl_on
		);

		self::render_provider_item(
			Presets::WENPAI_MARKETPLACE,
			'sparkle',
			$wl_on ? __( '扩展市场更新源', 'wp-china-yes' ) : __( '文派集市', 'wp-china-yes' ),
			$wl_on
				? __( '连接扩展授权密钥后，已购插件与扩展可自动接收更新升级。', 'wp-china-yes' )
				: __( '连接文派集市授权密钥后，已购商业插件与扩展可自动接收更新升级。', 'wp-china-yes' ),
			$locked,
			$wl_on
		);

		\Wenpai_Admin_UI::card_close();
	}

	/**
	 * Render one interactive provider row and its collapsible connection panel.
	 *
	 * @since 4.0.0
	 *
	 * @param string $id     Preset provider id.
	 * @param string $icon   Kit icon key.
	 * @param string $title  Display name.
	 * @param string $desc   Row description.
	 * @param bool   $locked Whether subsite settings are network-locked.
	 * @param bool   $wl_on  Whether white-label mode is active.
	 * @return void
	 */
	private static function render_provider_item( string $id, string $icon, string $title, string $desc, bool $locked, bool $wl_on = false ): void {
		$field_cls  = 'wenpai-field field wenpai-field--row' . ( $locked ? ' is-disabled' : '' );
		$dis_attr   = $locked ? ' disabled' : '';
		$email_id   = 'wpcy-prov-email-' . $id;
		$key_id     = 'wpcy-prov-key-' . $id;
		$update_url = function_exists( 'admin_url' ) ? admin_url( 'update-core.php?force-check=1' ) : 'update-core.php?force-check=1';

		$toggle_btn = \Wenpai_Admin_UI::button_html(
			array(
				'label'    => __( '配置连接', 'wp-china-yes' ),
				'type'     => 'button',
				'variant'  => 'secondary',
				'class'    => 'btn-sm',
				'disabled' => $locked,
				'attrs'    => array(
					'data-wpcy-prov-toggle' => $id,
					'aria-expanded'         => 'false',
				),
			)
		);

		$bridge_managed = \WenPai\ChinaYes\Providers\UpdateBridge::wpbridge_manages_provider( $id );
		if ( $wl_on ) {
			$row_tip = $bridge_managed
				? __( '已检测到独立更新管理插件正在管理该更新源，当前组件已自动退让不重复检查更新；在此保存的凭据可供自动继承。', 'wp-china-yes' )
				: __( '采用独立加密存储，不会互相覆盖；同时安装独立更新管理插件时支持自动继承此处凭据并统一接管更新检查。', 'wp-china-yes' );
		} else {
			$row_tip = $bridge_managed
				? __( '已检测到文派云桥正在管理该更新源，文派叶子已自动退让不重复检查更新；在此保存的凭据可供文派云桥自动继承。', 'wp-china-yes' ) // wenpai-lint-disable-line copy-hard-bans.
				: __( '与文派云桥采用独立加密存储，不会互相覆盖；同时安装文派云桥时支持自动继承此处凭据并由云桥统一接管更新检查。', 'wp-china-yes' ); // wenpai-lint-disable-line copy-hard-bans.
		}

		\Wenpai_Admin_UI::row(
			array(
				'icon'         => $icon,
				'title'        => $title,
				'desc'         => $desc,
				'tip'          => $row_tip,
				'pill'         => array(
					'text'  => $bridge_managed
						? ( $wl_on ? __( '已由更新组件接管', 'wp-china-yes' ) : __( '云桥已接管', 'wp-china-yes' ) )
						: __( '未连接', 'wp-china-yes' ),
					'state' => $bridge_managed ? 'ok' : 'mute',
				),
				'control_html' => '<span data-wpcy-prov-actions="' . esc_attr( $id ) . '">' . $toggle_btn . '</span>',
				'attrs'        => array(
					'data-wpcy-prov-row' => $id,
				),
			)
		);

		echo '<div class="wenpai-stack--xs wpcy-prov-panel" data-wpcy-prov-panel="' . esc_attr( $id ) . '" data-wpcy-prov-name="' . esc_attr( $title ) . '" hidden>';
		echo '<p class="meta" data-wpcy-prov-status="' . esc_attr( $id ) . '"></p>';

		echo '<div class="wenpai-stack--xs" data-wpcy-prov-form="' . esc_attr( $id ) . '">';
		echo '<div class="' . esc_attr( $field_cls ) . '">';
		echo '<div class="field-label"><label for="' . esc_attr( $email_id ) . '">' . esc_html__( '购买邮箱', 'wp-china-yes' ) . '</label></div>';
		echo '<div class="field-ctl"><input id="' . esc_attr( $email_id ) . '" type="email" autocomplete="email" placeholder="' . esc_attr__( '输入购买时填写的邮箱', 'wp-china-yes' ) . '" data-wpcy-prov-email="' . esc_attr( $id ) . '"' . $dis_attr . '></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static disabled attribute.
		echo '</div>';

		echo '<div class="' . esc_attr( $field_cls ) . '">';
		echo '<div class="field-label"><label for="' . esc_attr( $key_id ) . '">' . esc_html__( '授权密钥', 'wp-china-yes' ) . '</label></div>';
		echo '<div class="field-ctl"><input id="' . esc_attr( $key_id ) . '" type="password" value="" autocomplete="new-password" data-wenpai-secret="1" placeholder="' . esc_attr__( '输入订单授权密钥', 'wp-china-yes' ) . '" data-wpcy-prov-key="' . esc_attr( $id ) . '"' . $dis_attr . '></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static disabled attribute.
		echo '</div>';

		echo '<div class="wenpai-row wenpai-row--tight">';
		\Wenpai_Admin_UI::button(
			array(
				'label'    => __( '验证并连接', 'wp-china-yes' ),
				'type'     => 'button',
				'variant'  => 'primary',
				'class'    => 'btn-sm',
				'disabled' => $locked,
				'attrs'    => array(
					'data-wpcy-prov-connect' => $id,
				),
			)
		);
		echo '</div>';
		echo '</div>';

		echo '<div class="wenpai-row wenpai-row--tight" data-wpcy-prov-connected="' . esc_attr( $id ) . '" hidden>';
		\Wenpai_Admin_UI::button(
			array(
				'label'    => __( '检测连接', 'wp-china-yes' ),
				'type'     => 'button',
				'variant'  => 'secondary',
				'class'    => 'btn-sm',
				'disabled' => $locked,
				'attrs'    => array(
					'data-wpcy-prov-test' => $id,
				),
			)
		);
		\Wenpai_Admin_UI::button(
			array(
				'label'   => __( '已购清单', 'wp-china-yes' ),
				'type'    => 'button',
				'variant' => 'secondary',
				'class'   => 'btn-sm',
				'attrs'   => array(
					'data-wpcy-prov-products-btn' => $id,
				),
			)
		);
		\Wenpai_Admin_UI::button(
			array(
				'label'   => __( '检查更新', 'wp-china-yes' ),
				'href'    => $update_url,
				'variant' => 'ghost',
				'size'    => 'sm',
				'attrs'   => array(
					'data-wpcy-prov-updates' => $id,
				),
			)
		);
		\Wenpai_Admin_UI::button(
			array(
				'label'    => __( '断开连接', 'wp-china-yes' ),
				'type'     => 'button',
				'variant'  => 'ghost',
				'class'    => 'btn-sm',
				'disabled' => $locked,
				'attrs'    => array(
					'data-wpcy-prov-disconnect'  => $id,
					'data-wenpai-confirm'        => __( '断开连接后将清除本站保存的该更新源授权密钥，已购商业扩展将暂停自动更新检查。确定继续？', 'wp-china-yes' ),
					'data-wenpai-confirm-title'  => __( '断开更新源连接', 'wp-china-yes' ),
					'data-wenpai-confirm-ok'     => __( '断开连接', 'wp-china-yes' ),
					'data-wenpai-confirm-danger' => '1',
				),
			)
		);
		echo '</div>';

		echo '<div data-wpcy-prov-products="' . esc_attr( $id ) . '" hidden></div>';
		echo '</div>';
	}
}
