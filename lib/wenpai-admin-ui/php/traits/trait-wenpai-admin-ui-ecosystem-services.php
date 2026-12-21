<?php
/**
 * EcosystemServicesPanel component and local Cravatar mystery-person fallback helpers (ARCH-STD-2026-12 / DESIGN-KIT-2026-16).
 *
 * Zero outbound HTTP during render. Consumes EcoServiceGuard or an isomorphic static array.
 *
 * @package Wenpai_Admin_UI
 * @since   0.16.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-ecosystem-services-helpers.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Ecosystem_Services', false ) ) {
	/**
	 * Ecosystem services governance panel and bundled local Cravatar fallback helpers.
	 */
	trait Wenpai_Admin_UI_Ecosystem_Services {
		use Wenpai_Admin_UI_Ecosystem_Services_Helpers;

		/**
		 * Echo the ecosystem services governance panel.
		 *
		 * @param array $config Panel configuration.
		 * @return void
		 */
		public static function ecosystem_services_panel( array $config = array() ) {
			self::emit( self::ecosystem_services_panel_html( $config ) );
		}

		/**
		 * Return ecosystem services governance panel HTML.
		 *
		 * @param array $config Panel configuration (see DESIGN-KIT-2026-16 §1.3).
		 * @return string
		 */
		public static function ecosystem_services_panel_html( array $config = array() ) {
			$config         = self::args( $config, 'Wenpai_Admin_UI::ecosystem_services_panel' );
			$items          = self::ecosvc_normalize_services( $config );
			$plugin_slug    = isset( $config['plugin_slug'] ) && is_scalar( $config['plugin_slug'] ) ? sanitize_key( (string) $config['plugin_slug'] ) : 'wenpai';
			$current_preset = isset( $config['current_preset'] ) && is_scalar( $config['current_preset'] ) ? sanitize_key( (string) $config['current_preset'] ) : 'custom';
			$offline_locked = self::ecosvc_is_offline_locked( $config );
			$can_manage     = self::ecosvc_can_manage( $config );
			$nonce          = isset( $config['nonce'] ) ? (string) $config['nonce'] : '';
			$toggle_action  = isset( $config['toggle_action'] ) ? sanitize_key( (string) $config['toggle_action'] ) : '';
			$preset_action  = isset( $config['preset_action'] ) ? sanitize_key( (string) $config['preset_action'] ) : '';
			$allowlist_url  = isset( $config['allowlist_url'] ) && is_string( $config['allowlist_url'] ) ? trim( $config['allowlist_url'] ) : '';
			$allowlist_txt  = self::ecosvc_resolve_allowlist_txt( $config, $items );
			$filename       = 'wenpai-allowlist-' . ( '' !== $plugin_slug ? $plugin_slug : 'wenpai' ) . '.txt';
			$prefix         = 'wenpai-ecosvc-' . ( '' !== $plugin_slug ? $plugin_slug : 'panel' );
			$ajax_url       = function_exists( 'admin_url' ) ? admin_url( 'admin-ajax.php' ) : 'admin-ajax.php';
			$post_url       = function_exists( 'admin_url' ) ? admin_url( 'admin-post.php' ) : 'admin-post.php';

			$strings = array_merge(
				array(
					'title'         => '生态服务',
					'sub'           => '按需管理外部连接。停用云端能力时仅暂停外呼，保留本地配置与历史快照。',
					'offline_badge' => '已启用全局离线锁定',
					'export_btn'    => '导出防火墙白名单',
					'save_btn'      => '保存更改',
					'col_service'   => '生态服务',
					'col_mode'      => '级别与模式',
					'col_impact'    => '禁用影响',
					'col_state'     => '状态与开关',
					'empty'         => '当前插件未声明需要管理的外部生态服务。',
				),
				isset( $config['strings'] ) && is_array( $config['strings'] ) ? $config['strings'] : array()
			);

			$has_active_cloud = false;
			foreach ( $items as $it ) {
				if ( ! empty( $it['enabled'] ) && in_array( (int) $it['tier'], array( 1, 2 ), true ) ) {
					$has_active_cloud = true;
					break;
				}
			}

			$card_cls = self::classes( array( 'card', 'wenpai-ecosvc', self::extra_class( $config ) ) );
			$html     = '<section class="' . esc_attr( $card_cls ) . '" data-wenpai-ecosvc data-ajax="' . esc_attr( $ajax_url ) . '" data-nonce="' . esc_attr( $nonce ) . '" data-toggle-action="' . esc_attr( $toggle_action ) . '" data-preset-action="' . esc_attr( $preset_action ) . '"' . self::extra_attrs( $config, array( 'data-wenpai-ecosvc' ) ) . '>';

			$html .= '<div class="card-head"><div class="wenpai-ecosvc-head-info">';
			$html .= '<h2 class="card-title">' . esc_html( (string) $strings['title'] );
			if ( $offline_locked ) {
				$html .= ' ' . self::pill_html(
					array(
						'text'  => (string) $strings['offline_badge'],
						'state' => 'mute',
					)
				);
			}
			$html .= '</h2>';
			if ( '' !== (string) $strings['sub'] ) {
				$html .= '<p class="card-sub">' . esc_html( (string) $strings['sub'] ) . '</p>';
			}
			$html .= '</div>';

			$html   .= '<div class="head-actions wenpai-ecosvc-actions">';
			$presets = array(
				'offline'            => '纯离线降级',
				'opensource_default' => '开源轻连',
				'full_ecosystem'     => '文派全生态',
			);
			$html   .= '<div class="seg wenpai-ecosvc-presets" role="group" aria-label="预设模式">';
			foreach ( $presets as $pkey => $plabel ) {
				$is_on = $current_preset === $pkey;
				$pcls  = $is_on ? 'on' : '';
				$pattr = ' type="button" data-wenpai-ecosvc-preset="' . esc_attr( $pkey ) . '" aria-pressed="' . ( $is_on ? 'true' : 'false' ) . '" data-wenpai-human-write="1"';
				if ( '' !== $pcls ) {
					$pattr .= ' class="' . esc_attr( $pcls ) . '"';
				}
				if ( 'offline' === $pkey && $has_active_cloud ) {
					$pattr .= ' data-wenpai-confirm="仅停用可选云服务，保留全部本地配置与历史快照。" data-wenpai-confirm-title="切换为纯离线降级" data-wenpai-confirm-ok="确认切换"';
				}
				if ( $offline_locked || ! $can_manage ) {
					$pattr .= ' disabled="disabled" aria-disabled="true"';
				}
				$html .= '<button' . $pattr . '>' . esc_html( $plabel ) . '</button>';
			}
			$html .= '</div>';

			$export_attrs = ' type="button" class="btn btn-secondary btn-sm" data-wenpai-ecosvc-allowlist data-filename="' . esc_attr( $filename ) . '"';
			if ( '' !== $allowlist_url ) {
				$export_attrs .= ' data-allowlist-url="' . esc_url( $allowlist_url ) . '"';
			}
			$html .= '<button' . $export_attrs . '>' . self::icon_svg( 'download' ) . esc_html( (string) $strings['export_btn'] ) . '</button>';
			$html .= '</div></div>';

			$html .= '<div class="wenpai-ecosvc-status" role="status" aria-live="polite" hidden></div>';

			if ( array() === $items ) {
				$html .= self::empty_state_html( array( 'text' => (string) $strings['empty'] ) );
				return $html . '</section>';
			}

			$html .= '<form method="post" action="' . esc_url( $post_url ) . '" class="wenpai-ecosvc-form">';
			if ( '' !== $toggle_action ) {
				$html .= '<input type="hidden" name="action" value="' . esc_attr( $toggle_action ) . '" />';
			}
			if ( '' !== $nonce ) {
				$html .= '<input type="hidden" name="_wpnonce" value="' . esc_attr( $nonce ) . '" />';
			}
			$html .= '<div class="wenpai-table-wrap"><table class="tbl wenpai-ecosvc-tbl">';
			$html .= '<thead><tr>';
			$html .= '<th scope="col">' . esc_html( (string) $strings['col_service'] ) . '</th>';
			$html .= '<th scope="col">' . esc_html( (string) $strings['col_mode'] ) . '</th>';
			$html .= '<th scope="col">' . esc_html( (string) $strings['col_impact'] ) . '</th>';
			$html .= '<th scope="col" class="num">' . esc_html( (string) $strings['col_state'] ) . '</th>';
			$html .= '</tr></thead><tbody>';

			$chev_svg = self::icon_svg( 'chevron-right' );
			$lock_svg = self::icon_svg( 'shield-check' );

			foreach ( $items as $item ) {
				$detail_id  = $prefix . '-detail-' . $item['id'];
				$sw_id      = $prefix . '-sw-' . $item['id'];
				$badge      = self::ecosvc_badge_spec( $item['tier'], $item['mode'] );
				$is_locked  = ! empty( $item['locked'] ) || 0 === (int) $item['tier'] || ! $can_manage;
				$guard_attr = '';
				if ( 'deerlogin_sso' === $item['id'] ) {
					$guard_attr = ' data-wenpai-ecosvc-guard="self_lock" data-wenpai-ecosvc-guard-msg="停用前将自动核验本地管理员账号是否可用，防止管理员无法登录。"';
				} elseif ( 'wenpai_wallet' === $item['id'] ) {
					$guard_attr = ' data-wenpai-ecosvc-guard="wallet_cascade" data-wenpai-ecosvc-guard-msg="停用共享钱包后，已开启的付费云能力将自动退回免费本地层，历史配置与快照完整保留。"';
				}

				$html .= '<tr class="wenpai-ecosvc-row" data-wenpai-ecosvc-id="' . esc_attr( $item['id'] ) . '">';
				$html .= '<td><button type="button" class="wenpai-ecosvc-rowbtn" data-wenpai-ecosvc-toggle="' . esc_attr( $item['id'] ) . '" aria-expanded="false" aria-controls="' . esc_attr( $detail_id ) . '"><span class="t">' . esc_html( $item['label'] ) . '</span></button></td>';
				$html .= '<td>' . self::pill_html(
					array(
						'text'  => $badge['label'],
						'state' => $badge['state'],
					)
				) . '</td>';
				$html .= '<td class="wenpai-ecosvc-impact">' . esc_html( $item['disable_impact'] ) . '</td>';
				$html .= '<td class="num"><div class="wenpai-ecosvc-ctl">';

				if ( $is_locked && '' !== $item['lock_reason'] ) {
					$html .= '<span class="wenpai-ecosvc-lock" aria-hidden="true">' . $lock_svg . '</span>';
					$html .= self::tip_html(
						array(
							'id'    => $prefix . '-lock-tip-' . $item['id'],
							'text'  => $item['lock_reason'],
							'label' => sprintf( '查看「%s」锁定原因', $item['label'] ),
						)
					);
				}

				$html .= '<span class="wenpai-switch">';
				$html .= '<input type="hidden" name="wenpai_ecosvc[' . esc_attr( $item['id'] ) . ']" value="0" />';
				$html .= '<input type="checkbox" role="switch" id="' . esc_attr( $sw_id ) . '" name="wenpai_ecosvc[' . esc_attr( $item['id'] ) . ']" value="1" class="wenpai-switch__input" data-wenpai-ecosvc-switch="' . esc_attr( $item['id'] ) . '" data-wenpai-human-write="1" aria-label="' . esc_attr( $item['label'] ) . '"' . $guard_attr . checked( $item['enabled'], true, false ) . ( $is_locked ? ' disabled="disabled" aria-disabled="true"' : '' ) . ' />';
				$html .= '<span class="wenpai-switch__track" aria-hidden="true"></span>';
				$html .= '</span>';

				$html .= '<button type="button" class="wenpai-ecosvc-chev" data-wenpai-ecosvc-toggle="' . esc_attr( $item['id'] ) . '" aria-expanded="false" aria-controls="' . esc_attr( $detail_id ) . '" aria-label="' . esc_attr( sprintf( '展开「%s」详情', $item['label'] ) ) . '">' . $chev_svg . '</button>';
				$html .= '</div></td>';
				$html .= '</tr>';
				$html .= self::ecosvc_detail_row_html( $item, $config, $prefix );
			}

			$html .= '</tbody></table></div>';

			if ( '' !== $allowlist_txt ) {
				$html .= '<div class="wenpai-ecosvc-allowlist-bar">';
				$html .= '<span class="meta">已启用服务的出站白名单可一键复制或导出给防火墙放行。</span>';
				$html .= self::copy_button_html(
					array(
						'text'    => $allowlist_txt,
						'label'   => '复制白名单',
						'variant' => 'ghost',
						'class'   => 'btn-sm',
					)
				);
				$html .= '</div>';
			}

			$html .= '<noscript><div class="card-foot"><button type="submit" class="btn btn-secondary btn-sm">' . esc_html( (string) $strings['save_btn'] ) . '</button></div></noscript>';
			$html .= '</form>';

			$json_payload = wp_json_encode(
				array(
					'filename' => $filename,
					'text'     => $allowlist_txt,
				)
			);
			if ( is_string( $json_payload ) ) {
				$safe_json = str_replace( '</', '<\/', $json_payload );
				$html     .= '<script type="application/json" data-wenpai-ecosvc-allowlist-json>' . $safe_json . '</script>';
			}

			return $html . '</section>';
		}

		/**
		 * Return the local absolute URL of the bundled official Cravatar mystery-person image (zero external calls).
		 *
		 * @return string
		 */
		public static function cravatar_fallback_url() {
			$dir = function_exists( 'wenpai_admin_ui_winner_dir' ) ? wenpai_admin_ui_winner_dir() : '';
			if ( '' === $dir ) {
				$dir = dirname( __DIR__, 2 );
			}
			$dir = rtrim( (string) $dir, '/\\' );
			if ( function_exists( 'plugins_url' ) ) {
				return (string) plugins_url( 'assets/cravatar-mp.webp', $dir . '/VERSION' );
			}
			return '../assets/cravatar-mp.webp';
		}

		/**
		 * Return an escaped <img> tag pointing to the bundled local Cravatar mystery-person asset.
		 *
		 * @param array $args {
		 *     Optional image arguments.
		 *
		 *     @type int    $size  Width/height in pixels. Default 48.
		 *     @type string $alt   Alternative text. Default '默认头像'.
		 *     @type string $class Extra CSS class.
		 * }
		 * @return string
		 */
		public static function cravatar_fallback_img_html( array $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::cravatar_fallback_img_html' );
			$size = isset( $args['size'] ) && is_numeric( $args['size'] ) ? (int) $args['size'] : 48;
			if ( $size < 16 ) {
				$size = 16;
			} elseif ( $size > 512 ) {
				$size = 512;
			}
			$alt = isset( $args['alt'] ) && is_scalar( $args['alt'] ) ? (string) $args['alt'] : '默认头像';
			$cls = self::classes( array( 'wenpai-ecosvc-avatar', self::extra_class( $args ) ) );
			return '<img src="' . esc_url( self::cravatar_fallback_url() ) . '" width="' . esc_attr( (string) $size ) . '" height="' . esc_attr( (string) $size ) . '" alt="' . esc_attr( $alt ) . '" class="' . esc_attr( $cls ) . '" loading="lazy" decoding="async" />';
		}
	}
}
