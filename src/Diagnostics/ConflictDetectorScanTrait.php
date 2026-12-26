<?php
/**
 * ConflictDetector live URL resolution, scanning, and wizard starter helpers.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ConflictDetector live URL resolution, scanning, and wizard starter helpers.
 */
trait ConflictDetectorScanTrait {

	/**
	 * Return companion metadata merged with the shared kit SSOT (`ecosystem-catalog.php`).
	 *
	 * Keeps `COMPANIONS` synergy details while syncing names/URLs and auto-discovering
	 * any newly added official WenPai plugins without manual duplication.
	 *
	 * @since 4.1.0
	 *
	 * @return array<string, array{file: string, const: string, name: string, top: bool, pages: list<string>, installable: bool, url: string, synergy: string}>
	 */
	public static function companions(): array {
		$map = self::COMPANIONS;
		if ( ! class_exists( '\Wenpai_Admin_UI', false ) ) {
			return $map;
		}
		$canonical_names = array(
			'wpslug'         => '文派素格',
			'wpcomments'     => '文派品注',
			'wenpai-ambient' => '文派小朵氛围',
		);
		$ssot            = \Wenpai_Admin_UI::affiliated_plugins_catalog();
		foreach ( $ssot as $slug => $entry ) {
			if ( 'wp-china-yes' === $slug ) {
				continue;
			}
			if ( isset( $map[ $slug ] ) ) {
				if ( isset( $canonical_names[ $slug ] ) ) {
					$map[ $slug ]['name'] = $canonical_names[ $slug ];
				} elseif ( ! empty( $entry['label'] ) ) {
					$map[ $slug ]['name'] = (string) $entry['label'];
				}
				if ( ! empty( $entry['url'] ) ) {
					$map[ $slug ]['url'] = (string) $entry['url'];
				}
				continue;
			}
			$detect_files     = isset( $entry['detect_files'] ) && is_array( $entry['detect_files'] ) ? $entry['detect_files'] : array();
			$detect_constants = isset( $entry['detect_constants'] ) && is_array( $entry['detect_constants'] ) ? $entry['detect_constants'] : array();
			$menu_slug        = ! empty( $entry['menu_slug'] ) ? sanitize_key( (string) $entry['menu_slug'] ) : $slug;
			$pages            = array_values( array_unique( array_filter( array( $menu_slug, $slug ) ) ) );
			$resolved_name    = isset( $canonical_names[ $slug ] )
				? $canonical_names[ $slug ]
				: ( ! empty( $entry['label'] ) ? (string) $entry['label'] : $slug );
			$map[ $slug ]     = array(
				'file'        => ! empty( $detect_files[0] ) ? (string) $detect_files[0] : $slug . '/' . $slug . '.php',
				'const'       => ! empty( $detect_constants[0] ) ? (string) $detect_constants[0] : strtoupper( str_replace( '-', '_', $slug ) ) . '_VERSION',
				'name'        => $resolved_name,
				'top'         => false,
				'pages'       => $pages,
				'installable' => false,
				'url'         => ! empty( $entry['url'] ) ? (string) $entry['url'] : 'https://wpcy.com/' . $slug,
				'synergy'     => ! empty( $entry['default_desc'] ) ? (string) $entry['default_desc'] : '已与文派叶子自动协同。',
			);
		}
		return $map;
	}

	/**
	 * Resolve the live registered admin URL when a user visits a legacy/alias `?page=` slug
	 * or opens a companion page under the wrong parent script (`options-general.php` vs top-level).
	 *
	 * Returns `''` when `$requested_page` does not belong to any known WenPai companion or no live
	 * menu page is registered for that companion.
	 *
	 * @param string $requested_page Requested `$_GET['page']` value.
	 * @return string
	 */
	public static function resolve_live_url_for_page_slug( string $requested_page ): string {
		$clean = strtolower( trim( $requested_page ) );
		if ( '' === $clean ) {
			return '';
		}

		$companions   = self::companions();
		$matched_slug = '';
		foreach ( $companions as $slug => $meta ) {
			if ( $clean === $slug || in_array( $clean, $meta['pages'], true ) ) {
				$matched_slug = $slug;
				break;
			}
		}
		if ( '' === $matched_slug ) {
			return '';
		}

		$adm_script = 'admin';
		$adm_file   = $adm_script . '.php';
		$meta       = $companions[ $matched_slug ];
		$candidates = $meta['pages'];
		if ( ! in_array( $matched_slug, $candidates, true ) ) {
			$candidates[] = $matched_slug;
		}

		if ( isset( $GLOBALS['_parent_pages'] ) && is_array( $GLOBALS['_parent_pages'] ) ) {
			$parents = $GLOBALS['_parent_pages'];
			foreach ( $candidates as $cand ) {
				if ( array_key_exists( $cand, $parents ) ) {
					$parent = (string) $parents[ $cand ];
					$entry  = ( '' !== $parent && ! array_key_exists( $parent, $parents ) ) ? $parent : $adm_file;
					$rel    = $entry . '?page=' . rawurlencode( $cand );
					return function_exists( 'admin_url' ) ? (string) admin_url( $rel ) : $rel;
				}
			}
		}

		foreach ( $candidates as $cand ) {
			if ( class_exists( '\Wenpai_Admin_Menu', false ) && \Wenpai_Admin_Menu::owns_page( $cand ) ) {
				return (string) \Wenpai_Admin_Menu::url( $cand );
			}
		}

		return '';
	}

	/**
	 * Scan active plugins for WenPai companion synergies and third-party conflicts.
	 *
	 * @param list<string>|null $active_files Optional explicit list of active plugin basenames (for testing).
	 * @param bool              $whitelabel   Whether active white-label mode should neutralize WenPai names.
	 * @return array{
	 *     conflicts: list<array{id: string, slug: string, file: string, name: string, level: string, reason: string}>,
	 *     synergies: list<array{slug: string, file: string, name: string, admin: string, url: string, synergy: string}>
	 * }
	 */
	public static function scan( ?array $active_files = null, bool $whitelabel = false ): array {
		$slug_map   = self::active_plugin_slugs( $active_files );
		$synergies  = array();
		$companions = self::companions();
		foreach ( $companions as $slug => $meta ) {
			$is_on = isset( $slug_map[ $slug ] ) || ( null === $active_files && defined( $meta['const'] ) );
			if ( ! $is_on ) {
				continue;
			}
			$file        = $slug_map[ $slug ] ?? $meta['file'];
			$admin_rel   = self::resolve_companion_admin_url( $slug, $file );
			$synergies[] = array(
				'slug'    => $slug,
				'file'    => $file,
				'name'    => $meta['name'],
				'admin'   => $admin_rel,
				'url'     => $meta['url'],
				'synergy' => $meta['synergy'],
			);
		}

		$conflicts = array();
		foreach ( self::CONFLICT_RULES as $slug => $rule ) {
			if ( ! isset( $slug_map[ $slug ] ) ) {
				continue;
			}
			$conflicts[] = array(
				'id'     => 'conflict.' . $slug,
				'slug'   => $slug,
				'file'   => $slug_map[ $slug ],
				'name'   => $rule['name'],
				'level'  => $rule['level'],
				'reason' => $rule['reason'],
			);
		}

		$active_synergy_slugs = array();
		foreach ( $synergies as $syn ) {
			$active_synergy_slugs[ $syn['slug'] ] = true;
		}

		foreach ( self::COMPANION_OVERLAP_RULES as $slug => $rule ) {
			if ( ! isset( $slug_map[ $slug ] ) ) {
				continue;
			}
			if ( ! isset( $active_synergy_slugs[ $rule['companion'] ] ) ) {
				continue;
			}
			$conflicts[] = array(
				'id'     => 'conflict.' . $slug,
				'slug'   => $slug,
				'file'   => $slug_map[ $slug ],
				'name'   => $rule['name'],
				'level'  => $rule['level'],
				'reason' => $rule['reason'],
			);
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_detected_conflicts', $conflicts, $synergies );
			if ( is_array( $filtered ) ) {
				$conflicts = array_values( array_filter( $filtered, 'is_array' ) );
			}
		}

		if ( $whitelabel ) {
			$brand_map = array(
				'文派叶子'     => '本加速插件',
				'文派云桥'     => '更新通道模块', // wenpai-lint-disable-line copy-hard-bans.
				'文派头像'     => '头像管理模块',
				'文派品注'     => '评论审核模块',
				'文派心思'     => '智能助手模块',
				'文派智储'     => '对象存储模块',
				'文派备案'     => '备案公示模块',
				'文派字库'     => '中文字库模块',
				'文派素格'     => '别名转换模块',
				'文派译词'     => '简繁转换模块',
				'文派文档'     => '文档目录模块',
				'文派小蜜蜂'    => '运维连接模块',
				'文派验证'     => '人机验证模块',
				'文派日历'     => '中文日历模块',
				'文派地图'     => '中文地图模块',
				'文派多站点仪表盘' => '多站点仪表盘模块',
				'文派'       => '配套',
				'adminCDN' => '公共静态加速',
				'Cravatar' => '公共头像加速',
			);
			foreach ( $synergies as $i => $syn ) {
				$synergies[ $i ]['name']    = strtr( $syn['name'], $brand_map );
				$synergies[ $i ]['synergy'] = strtr( $syn['synergy'], $brand_map );
			}
			foreach ( $conflicts as $i => $conf ) {
				$conflicts[ $i ]['reason'] = strtr( $conf['reason'], $brand_map );
			}
		}

		return array(
			'conflicts' => $conflicts,
			'synergies' => $synergies,
		);
	}

	/**
	 * Starter bundle recommendations for the Onboarding Wizard Step 3, ordered by priority.
	 *
	 * Every starter item listed here has a verified public release package on WenPai Bridge / WordPress.org
	 * so toggling it on in Wizard Step 3 installs and activates cleanly in one click.
	 *
	 * @param string $profile    Current site profile (`domestic`, `crossborder`, `mixed`).
	 * @param bool   $whitelabel Whether active white-label mode should neutralize WenPai names.
	 * @return list<array{slug: string, file: string, icon: string, name: string, short_desc: string, recommended: bool}>
	 */
	public static function wizard_starter_items( string $profile = 'domestic', bool $whitelabel = false ): array {
		$is_cross = 'crossborder' === $profile;
		return array(
			array(
				'slug'        => 'wpavatar',
				'file'        => 'wpavatar/wpavatar.php',
				'icon'        => 'user',
				'name'        => $whitelabel ? '头像管理' : '文派头像',
				'short_desc'  => '开启本地上传头像、中文首字矢量头像生成与头像本地缓存',
				'recommended' => ! $is_cross,
			),
			array(
				'slug'        => 'wpslug',
				'file'        => 'wpslug/wpslug.php',
				'icon'        => 'equalizer',
				'name'        => $whitelabel ? '别名转换' : '文派素格',
				'short_desc'  => '中文文章标题、分类与上传媒体文件名自动生成干净拼音或英文别名',
				'recommended' => true,
			),
			array(
				'slug'        => 'wpbridge',
				'file'        => 'wpbridge/wpbridge.php',
				'icon'        => 'cloud',
				'name'        => $whitelabel ? '更新通道' : '文派云桥', // wenpai-lint-disable-line copy-hard-bans.
				'short_desc'  => $whitelabel
					? '在后台直接浏览、安装配套独立插件目录并同步国内更新通道'
					: '在后台直接浏览、安装文派生态独立插件目录并同步国内更新通道',
				'recommended' => ! $is_cross,
			),
			array(
				'slug'        => 'wpsss',
				'file'        => 'wpsss/wpsss.php',
				'icon'        => 'server',
				'name'        => $whitelabel ? '对象存储' : '文派智储',
				'short_desc'  => '将媒体库图片与附件自动同步至阿里云 OSS、腾讯云 COS、OBS 或 S3 存储桶',
				'recommended' => false,
			),
			array(
				'slug'        => 'wpmind',
				'file'        => 'wpmind/wpmind.php',
				'icon'        => 'wpmind',
				'name'        => $whitelabel ? '智能助手' : '文派心思',
				'short_desc'  => '统一管理多模型 AI 接口路由、故障自动切换与生成式搜索优化（GEO）',
				'recommended' => false,
			),
			array(
				'slug'        => 'wp-chinese-converter',
				'file'        => 'wp-chinese-converter/wp-chinese-converter.php',
				'icon'        => 'map',
				'name'        => $whitelabel ? '简繁转换' : '文派译词',
				'short_desc'  => '面向港澳台与海外华语访客提供多地区简繁词汇转换与搜索引擎语言标记',
				'recommended' => $is_cross,
			),
		);
	}

	/**
	 * Public accessor for active site + network plugin slugs (`directory_slug => plugin_basename`).
	 *
	 * @since 4.1.0
	 *
	 * @param list<string>|null $explicit Optional explicit active basenames list.
	 * @return array<string, string>
	 */
	public static function get_active_plugin_slugs( ?array $explicit = null ): array {
		return self::active_plugin_slugs( $explicit );
	}

	/**
	 * Build a map of `directory_slug => plugin_basename` for currently active site + network plugins.
	 *
	 * @param list<string>|null $explicit Optional explicit active basenames list.
	 * @return array<string, string>
	 */
	private static function active_plugin_slugs( ?array $explicit = null ): array {
		$files = array();
		if ( null !== $explicit ) {
			$files = $explicit;
		} else {
			if ( function_exists( 'get_option' ) ) {
				$site_active = get_option( 'active_plugins', array() );
				if ( is_array( $site_active ) ) {
					foreach ( $site_active as $f ) {
						if ( is_string( $f ) && '' !== $f ) {
							$files[] = $f;
						}
					}
				}
			}
			if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
				$net_active = get_site_option( 'active_sitewide_plugins', array() );
				if ( is_array( $net_active ) ) {
					foreach ( array_keys( $net_active ) as $nf ) {
						if ( is_string( $nf ) && '' !== $nf ) {
							$files[] = $nf;
						}
					}
				}
			}
		}

		$map = array();
		foreach ( $files as $file ) {
			$pos  = strpos( $file, '/' );
			$slug = false !== $pos ? substr( $file, 0, $pos ) : basename( $file, '.php' );
			$slug = strtolower( trim( $slug ) );
			if ( '' !== $slug && 'wp-china-yes' !== $slug ) {
				$map[ $slug ] = $file;
			}
		}
		return $map;
	}
}
