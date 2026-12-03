<?php
/**
 * 3.x `wp_china_yes` → 4.0 settings (rewrite plan §7.2).
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Migration;

use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Config\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure mapping. Does not read or write WordPress options.
 */
final class Mappers {
	use MappersHelpersTrait;

	/**
	 * 3.x admincdn_public / admincdn_files / admincdn_dev tokens still in the 4.0 whitelist.
	 *
	 * @var array<string, string>
	 */
	private const PUBLIC_ASSET_MAP = array(
		'googlefonts'  => 'google_fonts',
		'google_fonts' => 'google_fonts',
		'googleajax'   => 'google_ajax',
		'google_ajax'  => 'google_ajax',
		'cdnjs'        => 'cdnjs',
		'jsdelivr'     => 'jsdelivr',
		'emoji'        => 'emoji',
	);

	/**
	 * 3.x cravatar → 4.0 connectivity.avatar.
	 *
	 * @var array<string, string>
	 */
	private const AVATAR_MAP = array(
		'cn'       => 'cravatar_cn',
		'global'   => 'cravatar_global',
		'weavatar' => 'cravatar_cn',
		'off'      => 'off',
	);

	/**
	 * Ignored-report row when 3.x cravatar=weavatar is rewritten to cravatar_cn.
	 *
	 * @var array{key: string, value: string, reason: string}
	 */
	private const WEAVATAR_IGNORED = array(
		'key'    => 'cravatar',
		'value'  => 'weavatar',
		'reason' => 'WeAvatar 已不再支持，已改为 Cravatar 中国线路',
	);

	/**
	 * Optional family allow-list. Empty means schema-valid families pass.
	 *
	 * @var array<int, string>
	 */
	private array $font_catalog;

	/**
	 * Schema walker used to fill a complete 4.0 document.
	 *
	 * @var Validator
	 */
	private Validator $validator;

	/**
	 * Extra ignored rows (key/value/reason) appended after mapping, e.g. weavatar.
	 *
	 * @var list<array{key: string, value: string, reason: string}>
	 */
	private array $ignored_entries = array();

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param array<int, string> $font_catalog Optional Windfonts family catalog.
	 * @param Validator|null     $validator    Schema walker.
	 */
	public function __construct( array $font_catalog = array(), $validator = null ) {
		$this->font_catalog = $font_catalog;
		$this->validator    = $validator instanceof Validator ? $validator : new Validator();
	}

	/**
	 * Map a 3.x option array onto a 4.0 settings document.
	 *
	 * @since 4.0.0
	 *
	 * @param array<int|string, mixed> $legacy   Raw `wp_china_yes`.
	 * @param array<string, mixed>     $defaults Base document (site or network).
	 */
	public function map( array $legacy, array $defaults ): Report {
		$kept                  = array();
		$ignored               = array();
		$ignored_reasons       = array();
		$this->ignored_entries = array();
		$settings              = $defaults;

		foreach ( $legacy as $key => $_value ) {
			unset( $_value );
			$key = (string) $key;
			if ( '' === $key ) {
				continue;
			}
			switch ( $key ) {
				case 'store':
					$mapped = $this->map_store( $legacy[ $key ] );
					if ( null === $mapped ) {
						$ignored[]               = $key;
						$ignored_reasons[ $key ] = 'invalid_value';
						break;
					}
					$settings['connectivity']['wordpress_org'] = $mapped;
					$kept[]                                    = $key;
					break;

				case 'admincdn_public':
				case 'admincdn_files':
				case 'admincdn_dev':
					// Applied once when any of the three keys is present; present keys stay kept.
					break;

				case 'cravatar':
					$mapped = $this->map_avatar( $legacy[ $key ] );
					if ( null === $mapped ) {
						$ignored[]               = $key;
						$ignored_reasons[ $key ] = 'invalid_value';
						break;
					}
					$settings['connectivity']['avatar'] = $mapped;
					$kept[]                             = $key;
					break;

				case 'windfonts':
					$settings['modules']['windfonts'] = $this->is_enabled_switch( $legacy[ $key ] );
					$kept[]                           = $key;
					break;

				case 'windfonts_list':
					$fonts = $this->map_windfonts_list( $legacy[ $key ] );
					if ( null === $fonts ) {
						$ignored[]               = $key;
						$ignored_reasons[ $key ] = $this->windfonts_list_reason( $legacy[ $key ] );
						break;
					}
					if ( ! isset( $settings['integrations'] ) || ! is_array( $settings['integrations'] ) ) {
						$settings['integrations'] = array();
					}
					$settings['integrations']['windfonts'] = array( 'fonts' => $fonts );
					$kept[]                                = $key;
					break;

				case 'adblock':
					$settings['modules']['notice_control'] = $this->map_notice_control( $legacy );
					$kept[]                                = $key;
					break;

				case 'notice_control':
					if ( $this->has_meaningful_value( $legacy[ $key ] ) ) {
						$settings['modules']['notice_control'] = true;
						$kept[]                                = $key;
						break;
					}
					$ignored[]               = $key;
					$ignored_reasons[ $key ] = 'empty';
					break;

				case 'bridge':
					$ignored[]               = $key;
					$ignored_reasons[ $key ] = 'login_state';
					break;

				case 'telemetry':
				case 'telemetry_site_url':
					$ignored[]               = $key;
					$ignored_reasons[ $key ] = 'not_migrated';
					break;

				case 'adblock_rule':
					$ignored[]               = $key;
					$ignored_reasons[ $key ] = 'replaced_by_remote';
					break;

				case 'admincdn':
					// 3.8 checkbox group. Presence (even [] / '') drives public_assets below.
					$ignored[]               = $key;
					$ignored_reasons[ $key ] = 'unsupported_whitelist';
					break;

				case 'waimao':
				case 'waimao_enable':
				case 'waimao_language_split':
				case 'waimao_admin_language':
				case 'waimao_frontend_language':
				case 'waimao_auto_detect':
					// 3.x cross-border language keys. 4.0 does not migrate them.
					$ignored[]               = $key;
					$ignored_reasons[ $key ] = 'feature_removed';
					break;

				default:
					$ignored[]               = $key;
					$ignored_reasons[ $key ] = 'feature_removed';
					break;
			}
		}

		$has_v38_admincdn = array_key_exists( 'admincdn', $legacy );

		if ( array_key_exists( 'admincdn_public', $legacy )
			|| array_key_exists( 'admincdn_files', $legacy )
			|| array_key_exists( 'admincdn_dev', $legacy )
			|| $has_v38_admincdn
		) {
			$mapped                                    = $this->map_public_assets( $legacy );
			$settings['connectivity']['public_assets'] = array(
				'items' => $mapped['assets'],
				'scope' => 'both',
			);
			foreach ( $mapped['unknown'] as $token ) {
				$ignored[]                 = $token;
				$ignored_reasons[ $token ] = 'unsupported_whitelist';
			}
			if ( array_key_exists( 'admincdn_public', $legacy ) ) {
				$kept[] = 'admincdn_public';
			}
			if ( array_key_exists( 'admincdn_files', $legacy ) ) {
				$kept[] = 'admincdn_files';
			}
			if ( array_key_exists( 'admincdn_dev', $legacy ) ) {
				$kept[] = 'admincdn_dev';
			}
			if ( $mapped['admin_assets'] ) {
				$this->ignored_entries[] = array(
					'key'    => 'admin',
					'value'  => 'on',
					'reason' => '后台静态加速已取消（易致后台界面问题）',
				);
			}
		}

		if ( isset( $settings['connectivity']['avatar'] ) && is_array( $settings['connectivity']['avatar'] ) ) {
			$settings['connectivity']['avatar'] = $this->collapse_stored_avatar( $settings['connectivity']['avatar'] );
		}

		$settings['profile']        = 'domestic';
		$settings['schema_version'] = Schema::VERSION;

		$kept    = array_values( array_unique( $kept ) );
		$ignored = array_values( array_unique( $ignored ) );

		$option = isset( $defaults['allow_site_override'] ) ? Schema::NETWORK_SETTINGS : Schema::SETTINGS;
		$clean  = $this->validator->sanitize( $settings, $option );

		return new Report( $kept, $ignored, $ignored_reasons, $clean, $this->ignored_entries );
	}

	/**
	 * Site-option mapping (single-site defaults).
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $legacy Raw `wp_china_yes`.
	 */
	public function map_site( array $legacy ): Report {
		return $this->map( $legacy, Defaults::settings() );
	}

	/**
	 * Network-option mapping.
	 *
	 * @since 4.0.0
	 *
	 * @param array<string, mixed> $legacy Raw `wp_china_yes`.
	 */
	public function map_network( array $legacy ): Report {
		return $this->map( $legacy, Defaults::network_settings() );
	}
}
