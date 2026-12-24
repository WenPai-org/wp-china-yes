<?php
/**
 * Site-profile default matrix (ADR-004 D2). Switching resets connectivity keys.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * D2 matrix plus inbound (ADR-004 2026-09-11). Avatar is a single site-wide enum.
 */
final class Profile {

	/**
	 * Five public-asset tokens used by every profile column.
	 *
	 * @since 4.0.0
	 *
	 * @var list<string>
	 */
	public const ITEMS = array(
		'google_fonts',
		'google_ajax',
		'cdnjs',
		'jsdelivr',
		'emoji',
	);

	/**
	 * Connectivity defaults for one profile. Does not include notice /
	 * diagnostics / recovery / telemetry / data_residency.
	 *
	 * @since 4.0.0
	 *
	 * @param string $profile domestic|crossborder|inbound|mixed.
	 * @return array<string, mixed>
	 */
	public static function apply_defaults( string $profile ): array {
		$matrix = self::matrix();
		if ( ! isset( $matrix[ $profile ] ) ) {
			$profile = 'domestic';
		}

		return $matrix[ $profile ];
	}

	/**
	 * Overlay D2 connectivity keys onto an existing settings document.
	 *
	 * Leaves notice_control, admin.hide_promo, diagnostics,
	 * recovery_mode, data_residency, and apps untouched.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $settings Current document.
	 * @param string               $profile  Target profile.
	 * @return array<string, mixed>
	 */
	public static function apply_to( array $settings, string $profile ): array {
		$defaults = self::apply_defaults( $profile );

		$settings['profile'] = $profile;

		if ( ! isset( $settings['connectivity'] ) || ! is_array( $settings['connectivity'] ) ) {
			$settings['connectivity'] = array();
		}
		$settings['connectivity']['wordpress_org']   = $defaults['connectivity']['wordpress_org'];
		$settings['connectivity']['public_assets']   = $defaults['connectivity']['public_assets'];
		$settings['connectivity']['avatar']          = $defaults['connectivity']['avatar'];
		$settings['connectivity']['heartbeat']       = $defaults['connectivity']['heartbeat'];
		$settings['connectivity']['dashboard_feeds'] = $defaults['connectivity']['dashboard_feeds'];
		$settings['connectivity']['captcha']         = $defaults['connectivity']['captcha'];
		$settings['connectivity']['woocommerce']     = $defaults['connectivity']['woocommerce'];

		$photos = ( isset( $settings['connectivity']['icon_photos'] ) && is_array( $settings['connectivity']['icon_photos'] ) )
			? $settings['connectivity']['icon_photos']
			: array();

		$photos['enabled']                       = $defaults['connectivity']['icon_photos']['enabled'];
		$photos['mirrored_base']                 = isset( $photos['mirrored_base'] ) && is_string( $photos['mirrored_base'] )
			? $photos['mirrored_base']
			: '';
		$photos['native_api_base']               = isset( $photos['native_api_base'] ) && is_string( $photos['native_api_base'] )
			? $photos['native_api_base']
			: '';
		$settings['connectivity']['icon_photos'] = $photos;

		if ( ! isset( $settings['modules'] ) || ! is_array( $settings['modules'] ) ) {
			$settings['modules'] = array();
		}
		$settings['modules']['windfonts'] = $defaults['modules']['windfonts'];

		return $settings;
	}

	/**
	 * D2 default matrix. Copied from config-schema.md; do not change cells.
	 *
	 * Avatar is site-wide cravatar_cn for every scene (2026-09-11 merge).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function matrix(): array {
		$five = self::ITEMS;

		return array(
			'domestic'    => array(
				'connectivity' => array(
					'wordpress_org'   => 'auto',
					'public_assets'   => array(
						'items' => $five,
						'scope' => 'both',
					),
					'avatar'          => 'cravatar_cn',
					'heartbeat'       => 'off',
					'dashboard_feeds' => 'allow',
					'icon_photos'     => array(
						'enabled'         => 'on',
						'mirrored_base'   => '',
						'native_api_base' => '',
					),
					'captcha'         => 'recaptcha_net',
					'woocommerce'     => array(
						'payment_bypass'    => true,
						'geoip_accel'       => true,
						'block_admin_noise' => true,
					),
				),
				'modules'      => array(
					'windfonts' => false,
				),
			),
			'crossborder' => array(
				'connectivity' => array(
					'wordpress_org'   => 'off',
					'public_assets'   => array(
						'items' => $five,
						'scope' => 'admin',
					),
					'avatar'          => 'cravatar_cn',
					'heartbeat'       => 'on',
					'dashboard_feeds' => 'block',
					'icon_photos'     => array(
						'enabled'         => 'admin',
						'mirrored_base'   => '',
						'native_api_base' => '',
					),
					'captcha'         => 'off',
					'woocommerce'     => array(
						'payment_bypass'    => true,
						'geoip_accel'       => true,
						'block_admin_noise' => false,
					),
				),
				'modules'      => array(
					'windfonts' => false,
				),
			),
			'inbound'     => array(
				'connectivity' => array(
					'wordpress_org'   => 'off',
					'public_assets'   => array(
						'items' => $five,
						'scope' => 'frontend',
					),
					'avatar'          => 'cravatar_cn',
					'heartbeat'       => 'off',
					'dashboard_feeds' => 'allow',
					'icon_photos'     => array(
						'enabled'         => 'on',
						'mirrored_base'   => '',
						'native_api_base' => '',
					),
					'captcha'         => 'off',
					'woocommerce'     => array(
						'payment_bypass'    => true,
						'geoip_accel'       => true,
						'block_admin_noise' => false,
					),
				),
				'modules'      => array(
					'windfonts' => false,
				),
			),
			'mixed'       => array(
				'connectivity' => array(
					'wordpress_org'   => 'auto',
					'public_assets'   => array(
						'items' => $five,
						'scope' => 'admin',
					),
					'avatar'          => 'cravatar_cn',
					'heartbeat'       => 'on',
					'dashboard_feeds' => 'block',
					'icon_photos'     => array(
						'enabled'         => 'admin',
						'mirrored_base'   => '',
						'native_api_base' => '',
					),
					'captcha'         => 'recaptcha_net',
					'woocommerce'     => array(
						'payment_bypass'    => true,
						'geoip_accel'       => true,
						'block_admin_noise' => true,
					),
				),
				'modules'      => array(
					'windfonts' => false,
				),
			),
		);
	}
}
