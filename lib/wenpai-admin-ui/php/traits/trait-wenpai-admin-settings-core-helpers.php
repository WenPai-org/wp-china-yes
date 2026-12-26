<?php
/**
 * Default copy strings, KSES whitelist, and diagnostic helpers for Wenpai_Admin_Settings.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Core_Helpers', false ) ) {
	/**
	 * Default copy strings, KSES whitelist, and diagnostic helpers for Wenpai_Admin_Settings.
	 */
	trait Wenpai_Admin_Settings_Core_Helpers {

		/**
		 * Default UI strings (zh_CN, same wording as the WPSlug and wpsss packs).
		 *
		 * @return array<string, string>
		 */
		public static function default_strings() {
			return array(
				'on'                     => '已开启',
				'off'                    => '未开启',
				'secret_saved'           => '已保存一个值，出于安全不会显示。留空表示不修改。',
				'secret_empty'           => '还没有填写。',
				'secret_clear'           => '清除已保存的值',
				'secret_show'            => '显示',
				'media_select'           => '选择',
				'media_clear'            => '清除',
				'media_empty'            => '未选择',
				'secret_hide'            => '隐藏',
				'saved'                  => '设置已保存。',
				'save_settings'          => '保存设置',
				'saving'                 => '正在保存…',
				'partial_saved'          => '其余设置已保存。',
				/* translators: %d: number of fields that were not saved. */
				'invalid'                => '暂时无法保存 %d 项设置，请按字段下的提示修改。',
				/* translators: %d: total number of fields with errors. */
				'invalid_more'           => '等 %d 项',
				'invalid_value'          => '这一项的值无效，已保留原来的设置。',
				'follow_global'          => '跟随全局设置',
				/* translators: %s: what would be listed, e.g. 文章类型. */
				'empty_choices'          => '还没有可选的%s。',
				/* translators: 1: hidden tab label, 2: first tab label. */
				'tab_hidden'             => '当前模式不需要%1$s的设置，已切回%2$s。',
				// In-progress copy without the trailing 「…」: kit JS appends it.
				'action_busy'            => '正在处理',
				'action_ok'              => '已完成。',
				// Global fallback only. A handler names the service in its WP_Error message.
				'action_failed'          => '暂时无法完成操作，请稍后再试。',
				'tab_expired'            => '暂时无法保存，页面已过期，请刷新后再试。',
				'action_denied'          => '暂时无法完成操作，请刷新页面后再试。',
				'confirm_needed'         => '暂时无法完成操作，请先勾选确认。',
				'invalid_email'          => '请填写有效的邮箱地址。',
				'invalid_url'            => '请填写以 http:// 或 https:// 开头的地址。',
				// Screen-reader hint after a status link with target=_blank.
				'new_tab'                => '（在新标签页打开）',
				// P-7 「不再提示」 on a referral (status field). Capability labels['dismiss'] wins when set.
				'dismiss'                => '不再提示',
				/* translators: %s: the recommended product (status dismiss context, else the field label). Screen-reader only. */
				'dismiss_context'        => '：%s的推荐',
				// Announced (aria-live) after kit JS removed the referral.
				'dismissed'              => '已关闭这条推荐。',
				// A secret can only be one line (password inputs drop line breaks).
				'secret_multiline'       => '暂时无法保存密钥，请填写单行的值。',
				'imported'               => '已导入设置。',
				/* translators: %d: number of fields that were not imported. */
				'imported-partial'       => '已导入设置，其中 %d 项无效，已保留原来的值。',
				'import-invalid'         => '暂时无法导入这份文件，请确认它是本插件导出的设置。',
				'import-newer'           => '暂时无法导入较新版本的设置，请先升级插件。',
				'import-size'            => '暂时无法导入这份文件，请确认文件小于 256 KB。',
				'reset'                  => '已恢复默认设置。',
				'reset-confirm'          => '暂时无法重置，请先勾选确认。',
				'import-confirm'         => '暂时无法导入，请先勾选确认。',
				'reset_confirm'          => '我已确认要把本插件的设置恢复为默认值',
				'tools_export_title'     => '导出设置',
				'tools_export_sub'       => '下载一份设置文件（JSON），不含密钥。',
				'tools_export_button'    => '导出设置',
				'tools_import_title'     => '导入设置',
				'tools_import_sub'       => '用之前导出的文件恢复设置。密钥保持不变。',
				'tools_import_button'    => '导入设置',
				'tools_import_file'      => '设置文件',
				'tools_import_confirm'   => '我已确认用这份文件覆盖当前设置',
				'tools_import_need_file' => '先选择文件',
				'tools_reset_title'      => '重置设置',
				/* translators: %s: in-page link labelled 导出一份. */
				'tools_reset_sub'        => '把本插件的设置恢复为默认值，不可撤销。建议先%s。',
				'tools_reset_export'     => '导出一份',
				'tools_reset_button'     => '重置设置',
				'tools_reset_clear'      => '同时清除已保存的密钥',
				'tools_reset_busy'       => '正在重置…',
				'repeater_item'          => '第 %d 项',
				'repeater_delete'        => '删除第 %d 项',
				'repeater_add'           => '添加一项',
				'repeater_move_up'       => '上移',
				'repeater_move_down'     => '下移',
				/* translators: 1: selected count, 2: total count (checkgroup head). */
				'checkgroup_count'       => '已选 %1$d / %2$d',
				'checkgroup_all'         => '全选',
				'checkgroup_none'        => '清空',
				'catalog_filter'         => '过滤…',
				'entity_search'          => '搜索…',
				'entity_empty'           => '没有匹配的结果',
				'entity_clear'           => '清除',
				'file_choose'            => '选择文件',
				'file_drop'              => '拖入文件，或点击选择',
				'file_remove'            => '移除',
				'file_uploading'         => '上传中…',
				'file_failed'            => '上传失败',
				'tags_placeholder'       => '输入后回车添加',
				/* translators: %s: human-readable next run time. */
				'schedule_next'          => '下次运行：%s',
				'schedule_none'          => '未安排',
				'generate'               => '生成',
				/* translators: %s: item title (sortable move-up button aria-label). */
				'sortable_move_up'       => '把 %s 上移',
				/* translators: %s: item title (sortable move-down button aria-label). */
				'sortable_move_down'     => '把 %s 下移',
				/* translators: 1: item title, 2: new position, 3: item count (sortable live announcement). */
				'sortable_moved'         => '%1$s 已移到第 %2$d 位，共 %3$d 项',
				'chart_data'             => '查看数据',
				'statbar_empty'          => '还没有数据',
				'copy_hint'              => '（点击复制）',
			);
		}

		/**
		 * Filter caller HTML: choice icon_html (SVG only) and status render
		 * (post HTML plus SVG). Without wp_kses (outside WP) it is escaped.
		 *
		 * @param string $html    Caller HTML.
		 * @param string $context 'svg' or 'post'.
		 * @return string
		 */
		private static function kses( $html, $context ) {
			self::ensure_ui();
			if ( class_exists( 'Wenpai_Admin_UI', false ) ) {
				return Wenpai_Admin_UI::kses( $html, $context );
			}
			return function_exists( 'esc_html' ) ? esc_html( $html ) : (string) $html;
		}

		/**
		 * Developer notice, only with WP_DEBUG on.
		 *
		 * @param string $message  Message (English, developer-facing, plain text; core escapes it when displaying).
		 * @param string $where   Function to name.
		 */
		private static function doing_it_wrong( $message, $where = 'Wenpai_Admin_Settings::register' ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( '_doing_it_wrong' ) ) {
				_doing_it_wrong( $where, $message, '0.3.0' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain developer text from field ids; core escapes it when displaying.
			}
		}

		/**
		 * Whether a depends_on tree carries reason copy anywhere.
		 *
		 * @param array $node Normalized node.
		 * @return bool
		 */
		private static function tree_has_reason( array $node ) {
			if ( isset( $node['reason'] ) && '' !== $node['reason'] ) {
				return true;
			}
			foreach ( isset( $node['rules'] ) ? $node['rules'] : array() as $r ) {
				if ( self::tree_has_reason( $r ) ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Whether a field is disabled or locked read-only (KIT-01).
		 *
		 * @since 0.19.0
		 *
		 * @param string $id Field id.
		 * @param array  $f  Normalized field schema.
		 * @return bool
		 */
		private function field_is_disabled( $id, array $f ) {
			return ! empty( $f['disabled'] ) || ! empty( $f['locked'] ) || isset( $this->locked_keys[ (string) $id ] );
		}

		/**
		 * Whether a field is explicitly locked via locked_keys or field schema (KIT-01).
		 *
		 * @since 0.19.0
		 *
		 * @param string $id Field id.
		 * @param array  $f  Normalized field schema.
		 * @return bool
		 */
		private function field_is_locked( $id, array $f ) {
			return ! empty( $f['locked'] ) || isset( $this->locked_keys[ (string) $id ] );
		}

		/**
		 * Render provenance badge HTML for a field when configured via schema or register() args (KIT-01).
		 *
		 * @since 0.19.0
		 *
		 * @param string $id Field id.
		 * @param array  $f  Normalized field schema.
		 * @return string
		 */
		private function field_provenance_html( $id, array $f ) {
			$prov = null;
			if ( isset( $f['provenance'] ) && null !== $f['provenance'] && '' !== $f['provenance'] ) {
				$prov = $f['provenance'];
			} elseif ( isset( $this->provenance[ (string) $id ] ) ) {
				$prov = $this->provenance[ (string) $id ];
			}
			if ( null === $prov || '' === $prov ) {
				return '';
			}
			self::ensure_ui();
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'field_provenance_badge_html' ) ) {
				return '';
			}
			if ( is_string( $prov ) ) {
				return Wenpai_Admin_UI::field_provenance_badge_html( $prov );
			}
			if ( is_array( $prov ) && ! empty( $prov['source'] ) && is_scalar( $prov['source'] ) ) {
				$opts = isset( $prov['opts'] ) && is_array( $prov['opts'] ) ? $prov['opts'] : $prov;
				unset( $opts['source'], $opts['opts'] );
				return Wenpai_Admin_UI::field_provenance_badge_html( (string) $prov['source'], $opts );
			}
			return '';
		}
	}
}
