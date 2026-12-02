<?php
/**
 * Declarative settings framework (roadmap layer 3).
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/traits/trait-wenpai-admin-settings-storage.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-sanitize.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-sanitize-types.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-render.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-controls.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-widgets.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-depends.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-ajax.php';

if ( ! class_exists( 'Wenpai_Admin_Settings' ) ) {
	/**
	 * One instance per option.
	 *
	 * Field schema keys: type, default, label, desc, choices, choices_from, rows,
	 * row_label, col_label, unset_value, min, max, step, unit, secret, sanitize,
	 * validate, depends_on, tab, layout, actions, status, render.
	 * Types: toggle, select, radio, choice, number, text, textarea, multicheck,
	 * multiselect, matrix, secret, map, status, entity, file, tags, schedule,
	 * icon, time, datetime-local, week, range. See docs/framework/settings.md.
	 */
	class Wenpai_Admin_Settings {

		use Wenpai_Admin_Settings_Storage;
		use Wenpai_Admin_Settings_Sanitize;
		use Wenpai_Admin_Settings_Sanitize_Types;
		use Wenpai_Admin_Settings_Render;
		use Wenpai_Admin_Settings_Controls;
		use Wenpai_Admin_Settings_Widgets;
		use Wenpai_Admin_Settings_Depends;
		use Wenpai_Admin_Settings_Ajax;

		/**
		 * Submitted list of secret field ids to clear: {option}[__wenpai_clear][].
		 */
		const CLEAR_KEY = '__wenpai_clear';

		/**
		 * Submitted tab id: {option}[__wenpai_tab]. Only that tab's fields are written.
		 */
		const TAB_KEY = '__wenpai_tab';

		/**
		 * Posted key carrying the nonce of the tab marker.
		 */
		const TAB_NONCE_KEY = '__wenpai_tab_nonce';

		/**
		 * Posted list of secret field ids where kit JS caught a multi-line paste.
		 */
		const MULTILINE_KEY = '__wenpai_multiline';

		/**
		 * Settings error code that tags an options.php save of this option, so the
		 * redirect can be recognised and core's duplicate 「Settings saved.」 dropped.
		 */
		const SAVED_CODE = 'wenpai_saved';

		/**
		 * Stored schema version key. Written only when register() was given 'version'.
		 */
		const SCHEMA_KEY = '_schema';

		/**
		 * Instances keyed by option name.
		 *
		 * @var array<string, Wenpai_Admin_Settings>
		 */
		private static $registry = array();

		/**
		 * Whether the kit 0.8 wp_ajax endpoints were hooked this request.
		 *
		 * @var bool
		 */
		private static $ajax_endpoints = false;

		/**
		 * File-field mime whitelists for wp_ajax_wenpai_file_upload, keyed
		 * {option}__{field id}. Populated when a file control is rendered and
		 * backfilled from registered schemas in file_field_mimes().
		 *
		 * @var array<string, mixed>
		 */
		private static $file_fields = array();

		/**
		 * Whether any registered schema has a media field this request; gates
		 * the scoped wp_enqueue_media() in maybe_enqueue_media() (kit 0.9.2).
		 *
		 * @var bool
		 */
		private static $needs_media = false;

		/**
		 * Option name in wp_options.
		 *
		 * @var string
		 */
		private $option;

		/**
		 * Settings API option group.
		 *
		 * @var string
		 */
		private $group;

		/**
		 * Field schema keyed by field id, with defaults filled in.
		 *
		 * @var array<string, array>
		 */
		private $fields;

		/**
		 * UI strings. The kit has no text domain; plugins pass translated strings.
		 *
		 * @var array<string, string>
		 */
		private $strings;

		/**
		 * Field errors recorded during sanitize() in this request: id => message.
		 *
		 * @var array<string, string>
		 */
		private $errors = array();

		/**
		 * Matrix rows in error: field id => row keys.
		 *
		 * @var array<string, string[]>
		 */
		private $error_rows = array();

		/**
		 * Output of the last sanitize() call, so a second pass over the same
		 * values (a plugin sanitize_callback wrapping ours) changes nothing.
		 *
		 * @var array|null
		 */
		private $last_sanitized = null;

		/**
		 * Whether the "tabbed schema, no tab marker" notice was given this request.
		 *
		 * @var bool
		 */
		private $warned_marker = false;

		/**
		 * Form-level error of this request (e.g. an expired tab marker).
		 *
		 * @var string
		 */
		private $form_error = '';

		/**
		 * Settings errors of this option taken out of core's list on the page
		 * that shows them (see claim_core_notices()); null until claimed.
		 *
		 * @var array|null
		 */
		private $claimed = null;

		/**
		 * True while import() runs sanitize(): no tab-marker notice there.
		 *
		 * @var bool
		 */
		private $importing = false;

		/**
		 * Schema version from register(). 1 when the caller omitted 'version'.
		 *
		 * @var int
		 */
		private $version = 1;

		/**
		 * Whether register() was given an explicit 'version' (then sanitize writes _schema).
		 *
		 * @var bool
		 */
		private $version_explicit = false;

		/**
		 * Upgrade callbacks keyed by target version.
		 *
		 * @var array<int, callable>
		 */
		private $upgrades = array();

		/**
		 * Tools instance when register() was given 'tools'; otherwise null.
		 *
		 * @var Wenpai_Admin_Tools|null
		 */
		private $tools = null;

		/**
		 * Group id => label map for `?section=` resolution (kit 0.10).
		 * Lets schema fields with `group` hide server-side like hand-written
		 * group_attrs(); empty means "JS resolves, no-JS shows all".
		 *
		 * @var array
		 */
		private $sections = array();

		/**
		 * Create and register a settings instance for one option.
		 *
		 * @param string $option Option name.
		 * @param array  $fields Field schema keyed by field id.
		 * @param array  $args   Optional. Supports 'group', 'strings', 'layout' (row|stack, default row),
		 *                       'version', 'upgrades', 'tools', 'sections' (id=>label map for
		 *                       server-side `?section=` resolution of field `group`, kit 0.10).
		 * @return Wenpai_Admin_Settings
		 */
		public static function register( $option, array $fields, array $args = array() ) {
			$inst                      = new self( $option, $fields, $args );
			self::$registry[ $option ] = $inst;
			$needs_media               = false;
			foreach ( $inst->fields as $f ) {
				if ( in_array( $f['type'], array( 'entity', 'file' ), true ) ) {
					// Kit 0.8 pickers need their wp_ajax endpoints on every request
					// (admin-ajax.php never renders the settings page).
					self::ensure_ajax_endpoints();
				}
				if ( 'media' === $f['type'] ) {
					$needs_media = true;
				}
				if ( 'repeater' === $f['type'] && isset( $f['fields'] ) && is_array( $f['fields'] ) ) {
					foreach ( $f['fields'] as $sf ) {
						if ( is_array( $sf ) && isset( $sf['type'] ) && 'media' === $sf['type'] ) {
							$needs_media = true;
						}
					}
				}
			}
			if ( $needs_media && ! self::$needs_media ) {
				// The media picker needs wp.media; enqueue it only on this
				// plugin's admin pages (kit 0.9.2). Products rendering the form
				// on a page outside Wenpai_Admin_Menu call wp_enqueue_media()
				// themselves.
				self::$needs_media = true;
				if ( function_exists( 'add_action' ) ) {
					add_action( 'admin_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_media' ) );
				}
			}
			if ( function_exists( 'add_action' ) ) {
				add_action( 'admin_init', array( $inst, 'register_setting' ) );
				add_action( 'admin_init', array( $inst, 'maybe_upgrade' ) );
				// in_admin_header runs before options-head.php's settings_errors() and before every
				// admin_notices callback (admin-header.php), so neither core nor a plugin calling
				// settings_errors() there prints this option's entries; the page shows one kit notice.
				add_action( 'in_admin_header', array( $inst, 'claim_core_notices' ), 0 );
				// Fallback for screens that print notices without in_admin_header; no-op once claimed.
				add_action( 'all_admin_notices', array( $inst, 'claim_core_notices' ), PHP_INT_MAX );
			}
			return $inst;
		}

		/**
		 * Look up a registered instance.
		 *
		 * @param string $option Option name.
		 * @return Wenpai_Admin_Settings|null
		 */
		public static function get_instance( $option ) {
			return isset( self::$registry[ $option ] ) ? self::$registry[ $option ] : null;
		}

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
		 * Use register() instead.
		 *
		 * @param string $option Option name.
		 * @param array  $fields Field schema keyed by field id.
		 * @param array  $args   Optional args.
		 */
		private function __construct( $option, array $fields, array $args ) {
			$this->option  = $option;
			$this->group   = isset( $args['group'] ) ? $args['group'] : $option . '_group';
			$this->strings = array_merge(
				self::default_strings(),
				isset( $args['strings'] ) && is_array( $args['strings'] ) ? $args['strings'] : array()
			);
			// 0.3.1: row (label left, control right; stacks at <=960px) is the default again, as in 0.2.x. 'stack' opts out.
			$layout         = isset( $args['layout'] ) && 'stack' === $args['layout'] ? 'stack' : 'row';
			$this->sections = isset( $args['sections'] ) && is_array( $args['sections'] ) ? $args['sections'] : array();
			$this->fields   = array();
			foreach ( $fields as $id => $f ) {
				$f = wp_parse_args(
					$f,
					array(
						'type'         => 'text',
						'default'      => '',
						'label'        => $id,
						'desc'         => '',
						'choices'      => array(),
						'choices_from' => '',
						'rows'         => array(),
						'row_label'    => '',
						'col_label'    => '',
						'unset_value'  => null,
						'secret'       => false,
						'path'         => null,
						'validate'     => null,
						'depends_on'   => array(),
						'tab'          => '',
						'layout'       => $layout,
						'actions'      => array(),
						'generate'     => null,
						'instant'      => '',
						'status'       => null,
						'render'       => null,
						'fields'       => array(),
						'max_rows'     => 20,
						'presentation' => '',
						'prefix'       => '',
						'suffix'       => '',
						'mode'         => '',
						'group'        => '',
					)
				);
				if ( 'secret' === $f['type'] ) {
					$f['secret'] = true;
				}
				if ( ! empty( $f['secret'] ) && 'secret' !== $f['type'] ) {
					// A secret is always a password box, so its value never reaches the page source.
					if ( 'text' !== $f['type'] ) {
						self::doing_it_wrong( sprintf( 'Field 「%s」: a secret is always rendered as a password input; type 「%s」 is ignored.', $id, $f['type'] ) );
					}
					$f['type'] = 'secret';
				}
				$f['path'] = self::normalize_path( isset( $f['path'] ) ? $f['path'] : null, (string) $id );
				if ( 'repeater' === $f['type'] ) {
					$f['fields']   = self::normalize_repeater_fields( isset( $f['fields'] ) ? $f['fields'] : array() );
					$f['max_rows'] = max( 1, (int) $f['max_rows'] );
					if ( ! is_array( $f['default'] ) ) {
						$f['default'] = array();
					}
				}
				$pres = sanitize_key( (string) $f['presentation'] );
				if ( 'repeater' === $f['type'] ) {
					$f['presentation'] = 'card' === $pres ? 'card' : '';
				} elseif ( in_array( $f['type'], array( 'multicheck', 'multiselect' ), true ) ) {
					// 0.7: scrollable checklist (checkgroup) and checklist + filter (catalog).
					$f['presentation'] = in_array( $pres, array( 'checkgroup', 'catalog' ), true ) ? $pres : '';
				} elseif ( 'radio' === $f['type'] ) {
					// D-33: two to four exclusive options drawn as .seg, still native radios.
					$f['presentation'] = 'seg' === $pres ? 'seg' : '';
				} else {
					$f['presentation'] = '';
				}
				if ( null !== $f['path'] && ! self::stores( $f ) ) {
					self::doing_it_wrong( sprintf( 'Field 「%s」: path is only for stored fields; ignored on type 「%s」.', $id, $f['type'] ) );
					$f['path'] = null;
				}
				$tree = self::dep_tree( $f['depends_on'] );
				if ( null !== $tree && 'disable' === $tree['mode'] && ! self::tree_has_reason( $tree ) ) {
					self::doing_it_wrong( sprintf( 'Field 「%s」: depends_on mode 「disable」 needs a 「reason」 telling the user why and how to enable it.', $id ) );
				}
				$vmode = sanitize_key( (string) $f['mode'] );
				if ( '' !== $vmode && ! in_array( $vmode, array( 'simple', 'advanced' ), true ) ) {
					self::doing_it_wrong( sprintf( 'Field 「%s」: mode must be 「simple」 or 「advanced」; ignored.', $id ) );
					$vmode = '';
				}
				$f['mode']           = $vmode;
				$f['group']          = sanitize_key( (string) $f['group'] );
				$this->fields[ $id ] = $f;
			}
			$this->version_explicit = array_key_exists( 'version', $args );
			$this->version          = $this->version_explicit ? max( 1, (int) $args['version'] ) : 1;
			$this->upgrades         = isset( $args['upgrades'] ) && is_array( $args['upgrades'] ) ? $args['upgrades'] : array();
			if ( isset( $args['tools'] ) && is_array( $args['tools'] ) ) {
				$plugin = isset( $args['tools']['plugin'] ) ? sanitize_key( (string) $args['tools']['plugin'] ) : '';
				if ( '' === $plugin ) {
					self::doing_it_wrong( 'register() tools.plugin is required (used in the export filename and envelope).' );
				} elseif ( ! class_exists( 'Wenpai_Admin_Tools', false ) ) {
					self::doing_it_wrong( 'Wenpai_Admin_Tools is not loaded; require php/load.php so boot() / complete() load class-wenpai-admin-tools.php.' );
				} else {
					$this->tools = new Wenpai_Admin_Tools( $this, $args['tools'] );
				}
			}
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
		 * Load Wenpai_Admin_UI when Settings was required first.
		 */
		private static function ensure_ui() {
			if ( class_exists( 'Wenpai_Admin_UI', false ) ) {
				return;
			}
			$file = __DIR__ . '/class-wenpai-admin-ui.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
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
	}
}
