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
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-network.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-sanitize.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-sanitize-helpers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-sanitize-types.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-sanitize-types-helpers.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-render.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-controls.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-widgets.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-depends.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-ajax.php';
require_once __DIR__ . '/traits/trait-wenpai-admin-settings-core-helpers.php';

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
		use Wenpai_Admin_Settings_Core_Helpers;
		use Wenpai_Admin_Settings_Storage;
		use Wenpai_Admin_Settings_Network;
		use Wenpai_Admin_Settings_Sanitize;
		use Wenpai_Admin_Settings_Sanitize_Helpers;
		use Wenpai_Admin_Settings_Sanitize_Types;
		use Wenpai_Admin_Settings_Sanitize_Types_Helpers;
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
		 * Option name in wp_options or wp_sitemeta.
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
		 * Storage and submission scope ('site' or 'network').
		 *
		 * @var string
		 */
		private $scope = 'site';

		/**
		 * Network Admin edit.php action slug when scope is 'network'.
		 *
		 * @var string
		 */
		private $network_action = '';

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
		 * Relative schema registration source captured when WENPAI_DEV_AUDIT is enabled.
		 *
		 * @var string
		 */
		private $dev_audit_src = '';

		/**
		 * Owning plugin slug for control-plane write-gate scoping (0.16.0).
		 *
		 * @var string
		 */
		private $plugin_slug = '';

		/**
		 * Whether writes on this settings instance bypass control-plane write gating (0.16.0).
		 *
		 * @var bool
		 */
		private $control_exempt = false;

		/**
		 * Field ids locked read-only (e.g. multisite network locks, KIT-01).
		 *
		 * @var array<string, bool>
		 */
		private $locked_keys = array();

		/**
		 * Field provenance map: field id => source string or config array (KIT-01).
		 *
		 * @var array<string, mixed>
		 */
		private $provenance = array();

		/**
		 * Optional explicit white-label flag forwarded to inline unlock gates (KIT-04).
		 *
		 * @var bool|null
		 */
		private $whitelabel = null;

		/**
		 * Create and register a settings instance for one option.
		 *
		 * @param string $option Option name.
		 * @param array  $fields Field schema keyed by field id.
		 * @param array  $args   Optional. Supports 'group', 'scope' ('site'|'network', default 'site'),
		 *                       'network_action', 'strings', 'layout' (row|stack, default row),
		 *                       'version', 'upgrades', 'tools', 'sections' (id=>label map for
		 *                       server-side `?section=` resolution of field `group`, kit 0.10).
		 * @return Wenpai_Admin_Settings
		 */
		public static function register( $option, array $fields, array $args = array() ) {
			$inst                      = new self( $option, $fields, $args );
			self::$registry[ $option ] = $inst;
			if ( defined( 'WENPAI_DEV_AUDIT' ) && WENPAI_DEV_AUDIT
				&& ( ! function_exists( 'wp_get_environment_type' ) || 'production' !== wp_get_environment_type() ) ) {
				self::ensure_ui();
				if ( class_exists( 'Wenpai_Admin_UI', false ) ) {
					$inst->dev_audit_src = Wenpai_Admin_UI::dev_audit_source();
				}
			}
			$needs_media = false;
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
				if ( 'network' === $inst->scope ) {
					add_action( 'network_admin_edit_' . $inst->network_action, array( $inst, 'handle_network_save' ) );
				} else {
					add_action( 'admin_init', array( $inst, 'register_setting' ) );
				}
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
		 * Use register() instead.
		 *
		 * @param string $option Option name.
		 * @param array  $fields Field schema keyed by field id.
		 * @param array  $args   Optional args.
		 */
		private function __construct( $option, array $fields, array $args ) {
			$this->option         = $option;
			$this->group          = isset( $args['group'] ) ? $args['group'] : $option . '_group';
			$this->plugin_slug    = isset( $args['plugin_slug'] ) && is_scalar( $args['plugin_slug'] ) ? sanitize_key( (string) $args['plugin_slug'] ) : '';
			$this->control_exempt = ! empty( $args['control_exempt'] );
			if ( isset( $args['locked_keys'] ) && is_array( $args['locked_keys'] ) ) {
				foreach ( $args['locked_keys'] as $lk ) {
					if ( is_scalar( $lk ) && '' !== trim( (string) $lk ) ) {
						$this->locked_keys[ (string) $lk ] = true;
					}
				}
			}
			$this->provenance = isset( $args['provenance'] ) && is_array( $args['provenance'] ) ? $args['provenance'] : array();
			if ( array_key_exists( 'whitelabel', $args ) && null !== $args['whitelabel'] ) {
				$this->whitelabel = (bool) $args['whitelabel'];
			}
			$raw_scope = isset( $args['scope'] ) && is_scalar( $args['scope'] ) ? (string) $args['scope'] : 'site';
			if ( '' === $raw_scope || 'site' === $raw_scope ) {
				$this->scope = 'site';
			} elseif ( 'network' === $raw_scope ) {
				$this->scope = 'network';
			} else {
				self::doing_it_wrong( sprintf( 'Unknown scope 「%s」; expected site or network.', $raw_scope ) );
				$this->scope = 'site';
			}
			if ( 'network' === $this->scope ) {
				$raw_act   = isset( $args['network_action'] ) && is_scalar( $args['network_action'] )
					? (string) $args['network_action']
					: ( isset( $args['action'] ) && is_scalar( $args['action'] ) ? (string) $args['action'] : '' );
				$clean_act = sanitize_key( $raw_act );
				$fallback  = 'wenpai_save_' . sanitize_key( (string) $option );
				if ( 'wenpai_save_' === $fallback ) {
					$fallback = 'wenpai_save_network_settings';
				}
				$this->network_action = '' !== $clean_act ? $clean_act : $fallback;
			}
			$this->strings = array_merge(
				self::default_strings(),
				isset( $args['strings'] ) && is_array( $args['strings'] ) ? $args['strings'] : array()
			);
			// 0.3.1: row (label left, control right; stacks at <=960px) is the default again, as in 0.2.x. 'stack' opts out, 'inline' uses Plan B compact right-aligned row.
			$raw_layout     = isset( $args['layout'] ) ? (string) $args['layout'] : 'row';
			$layout         = in_array( $raw_layout, array( 'stack', 'inline' ), true ) ? $raw_layout : 'row';
			$this->sections = isset( $args['sections'] ) && is_array( $args['sections'] ) ? $args['sections'] : array();
			$this->fields   = array();
			foreach ( $fields as $id => $f ) {
				$f = wp_parse_args(
					$f,
					array(
						'type'                 => 'text',
						'default'              => '',
						'label'                => $id,
						'desc'                 => '',
						'tip'                  => '',
						'tip_html'             => '',
						'icon'                 => '',
						'icon_html'            => '',
						'show_state'           => true,
						'choices'              => array(),
						'choices_from'         => '',
						'rows'                 => array(),
						'row_label'            => '',
						'col_label'            => '',
						'unset_value'          => null,
						'secret'               => false,
						'path'                 => null,
						'validate'             => null,
						'depends_on'           => array(),
						'tab'                  => '',
						'layout'               => $layout,
						'actions'              => array(),
						'generate'             => null,
						'instant'              => '',
						'status'               => null,
						'render'               => null,
						'fields'               => array(),
						'max_rows'             => 20,
						'presentation'         => '',
						'prefix'               => '',
						'suffix'               => '',
						'mode'                 => '',
						'group'                => '',
						'disabled'             => false,
						'locked'               => false,
						'provenance'           => null,
						'requires_plugin'      => '',
						'requires_plugin_args' => array(),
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
				$f['mode']                 = $vmode;
				$f['group']                = sanitize_key( (string) $f['group'] );
				$f['requires_plugin']      = is_scalar( $f['requires_plugin'] ) ? sanitize_key( (string) $f['requires_plugin'] ) : '';
				$f['requires_plugin_args'] = is_array( $f['requires_plugin_args'] ) ? $f['requires_plugin_args'] : array();
				$this->fields[ $id ]       = $f;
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
	}
}
