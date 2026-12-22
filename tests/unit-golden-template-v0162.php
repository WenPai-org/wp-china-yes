<?php
/**
 * Offline unit tests for WPCY Golden Template (M1 Multisite + SuiteRegistrar +
 * D-54 Opt-In Telemetry + DEMO-STD-2026-21 DemoFixtures + Tushuo recipe).
 *
 * Run: php tests/unit-golden-template-v0162.php
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $root . '/' );
}
if ( ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	define( 'WENPAI_CORE_UNIT_TEST', true );
}
if ( ! defined( 'CHINA_YES_SKIP_BOOT' ) ) {
	define( 'CHINA_YES_SKIP_BOOT', true );
}

$GLOBALS['wpcy_gt'] = array(
	'env'           => 'local',
	'is_multisite'  => false,
	'is_net_admin'  => false,
	'caps'          => array(
		'manage_options'         => true,
		'manage_network_options' => true,
	),
	'blog_id'       => 1,
	'blog_stack'    => array(),
	'options'       => array( 1 => array(), 2 => array() ),
	'site_options'  => array(),
	'transients'    => array(),
	'actions'       => array(),
	'filters'       => array(),
	'removed_menus' => array(),
	'cli_logs'      => array(),
);

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		public string $code;
		public string $message;
		public $data;
		public function __construct( string $code = '', string $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
		public function get_error_code(): string { return $this->code; }
		public function get_error_message(): string { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}
if ( ! class_exists( 'WP_CLI', false ) ) {
	class WP_CLI {
		public static function success( string $msg ): void { $GLOBALS['wpcy_gt']['cli_logs'][] = array( 'success', $msg ); }
		public static function error( string $msg ): void { $GLOBALS['wpcy_gt']['cli_logs'][] = array( 'error', $msg ); }
		public static function line( string $msg ): void { $GLOBALS['wpcy_gt']['cli_logs'][] = array( 'line', $msg ); }
	}
}

function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
function wp_get_environment_type(): string { return (string) $GLOBALS['wpcy_gt']['env']; }
function is_multisite(): bool { return (bool) $GLOBALS['wpcy_gt']['is_multisite']; }
function is_network_admin(): bool { return (bool) $GLOBALS['wpcy_gt']['is_net_admin']; }
function is_admin(): bool { return true; }
function current_user_can( string $cap ): bool { return ! empty( $GLOBALS['wpcy_gt']['caps'][ $cap ] ); }
function get_current_blog_id(): int { return (int) $GLOBALS['wpcy_gt']['blog_id']; }
function get_site( int $blog_id ) { return isset( $GLOBALS['wpcy_gt']['options'][ $blog_id ] ) ? (object) array( 'blog_id' => $blog_id ) : null; }
function switch_to_blog( int $blog_id ): bool {
	$GLOBALS['wpcy_gt']['blog_stack'][] = $GLOBALS['wpcy_gt']['blog_id'];
	$GLOBALS['wpcy_gt']['blog_id']      = $blog_id;
	if ( ! isset( $GLOBALS['wpcy_gt']['options'][ $blog_id ] ) ) {
		$GLOBALS['wpcy_gt']['options'][ $blog_id ] = array();
	}
	return true;
}
function restore_current_blog(): bool {
	$prev = array_pop( $GLOBALS['wpcy_gt']['blog_stack'] );
	$GLOBALS['wpcy_gt']['blog_id'] = null !== $prev ? (int) $prev : 1;
	return true;
}
function get_option( string $key, $default = false ) {
	$b = $GLOBALS['wpcy_gt']['blog_id'];
	return array_key_exists( $key, $GLOBALS['wpcy_gt']['options'][ $b ] ) ? $GLOBALS['wpcy_gt']['options'][ $b ][ $key ] : $default;
}
function update_option( string $key, $val, $autoload = null ): bool {
	unset( $autoload );
	$b = $GLOBALS['wpcy_gt']['blog_id'];
	$GLOBALS['wpcy_gt']['options'][ $b ][ $key ] = $val;
	return true;
}
function delete_option( string $key ): bool {
	$b = $GLOBALS['wpcy_gt']['blog_id'];
	unset( $GLOBALS['wpcy_gt']['options'][ $b ][ $key ] );
	return true;
}
function get_site_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['wpcy_gt']['site_options'] ) ? $GLOBALS['wpcy_gt']['site_options'][ $key ] : $default;
}
function update_site_option( string $key, $val ): bool {
	$GLOBALS['wpcy_gt']['site_options'][ $key ] = $val;
	return true;
}
function delete_site_option( string $key ): bool {
	unset( $GLOBALS['wpcy_gt']['site_options'][ $key ] );
	return true;
}
function get_transient( string $key ) {
	return array_key_exists( $key, $GLOBALS['wpcy_gt']['transients'] ) ? $GLOBALS['wpcy_gt']['transients'][ $key ] : false;
}
function set_transient( string $key, $val, int $exp = 0 ): bool {
	unset( $exp );
	$GLOBALS['wpcy_gt']['transients'][ $key ] = $val;
	return true;
}
function delete_transient( string $key ): bool {
	unset( $GLOBALS['wpcy_gt']['transients'][ $key ] );
	return true;
}
function add_action( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['wpcy_gt']['actions'][ $tag ][] = array( $cb, $prio, $args );
	return true;
}
function add_filter( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['wpcy_gt']['filters'][ $tag ][] = array( $cb, $prio, $args );
	return true;
}
function apply_filters( string $tag, $val ) {
	$args = func_get_args();
	array_shift( $args );
	if ( empty( $GLOBALS['wpcy_gt']['filters'][ $tag ] ) ) {
		return $val;
	}
	foreach ( $GLOBALS['wpcy_gt']['filters'][ $tag ] as $entry ) {
		$val     = call_user_func_array( $entry[0], array_slice( $args, 0, max( 1, (int) $entry[2] ) ) );
		$args[0] = $val;
	}
	return $val;
}
function remove_menu_page( string $slug ): bool {
	$GLOBALS['wpcy_gt']['removed_menus'][] = $slug;
	return true;
}
function plugin_dir_url( string $file ): string { unset( $file ); return 'https://example.test/wp-content/plugins/wp-china-yes/'; }
function plugin_dir_path( string $file ): string { return rtrim( dirname( $file ), '/\\' ) . '/'; }
function __( string $s, string $d = '' ): string { unset( $d ); return $s; }
function esc_html( $s ): string { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ): string { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ): string { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $s ): string { return (string) $s; }
function esc_html__( string $s, string $d = '' ): string { unset( $d ); return esc_html( $s ); }
function esc_attr__( string $s, string $d = '' ): string { unset( $d ); return esc_attr( $s ); }
function sanitize_key( $s ): string { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function sanitize_html_class( $s ): string { return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s ); }
function sanitize_text_field( $s ): string { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function wp_strip_all_tags( $s ): string { return trim( strip_tags( (string) $s ) ); }
function wp_kses( $s ): string { return (string) $s; }
function wp_kses_post( $s ): string { return (string) $s; }
function wp_kses_allowed_html( string $ctx = 'post' ): array { unset( $ctx ); return array(); }
function esc_textarea( $s ): string { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function absint( $v ): int { return abs( (int) $v ); }
function wp_parse_args( $a, $d = array() ): array { return array_merge( (array) $d, (array) $a ); }
function wp_json_encode( $data ): string { return (string) json_encode( $data ); }
function wp_create_nonce( string $action = '' ): string { return 'nonce_' . $action; }
function admin_url( string $path = '' ): string { return 'https://example.test/wp-admin/' . ltrim( $path, '/' ); }
function network_admin_url( string $path = '' ): string { return 'https://example.test/wp-admin/network/' . ltrim( $path, '/' ); }
function add_query_arg( $args, string $url = '' ): string {
	return $url . ( is_array( $args ) && array() !== $args ? '?' . http_build_query( $args ) : '' );
}
function get_bloginfo( string $show = '' ): string { return 'version' === $show ? '6.8' : '示例站点'; }
function wp_next_scheduled( string $hook ) { unset( $hook ); return false; }
function wp_schedule_event( int $ts, string $rec, string $hook ): bool { unset( $ts, $rec, $hook ); return true; }
function wp_clear_scheduled_hook( string $hook ): int { unset( $hook ); return 1; }
function checked( $a, $b = true, bool $e = true ): string { $r = (bool) $a === (bool) $b ? ' checked="checked"' : ''; if ( $e ) { echo $r; } return $r; }
function selected( $a, $b, bool $e = true ): string { $r = (string) $a === (string) $b ? ' selected="selected"' : ''; if ( $e ) { echo $r; } return $r; }
function disabled( $a, $b = true, bool $e = true ): string { $r = (bool) $a === (bool) $b ? ' disabled="disabled"' : ''; if ( $e ) { echo $r; } return $r; }

require_once $root . '/wp-china-yes.php';
if ( function_exists( 'wenpai_plugin_core_boot' ) ) {
	wenpai_plugin_core_boot();
}
if ( function_exists( 'wenpai_admin_ui_boot' ) ) {
	wenpai_admin_ui_boot();
}

use WenPai\ChinaYes\Admin\Views\HelpView;
use WenPai\ChinaYes\Admin\Views\MultisiteUi;
use WenPai\ChinaYes\Admin\Views\SettingsView;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\MultisiteStore;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Core\SuiteTelemetry;
use WenPai\ChinaYes\Demo\DemoCliCommand;
use WenPai\ChinaYes\Demo\DemoFixtures;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Rest\DocumentWriter;
use WenPai\ChinaYes\Stats\Counters;
use WenPai\PluginCore\Ecosystem\SuiteRegistrar;
use WenPai\PluginCore\Storage\MultisiteOptionStore;

$pass = 0;
$fail = 0;
function wpcy_gt_assert( bool $cond, string $label ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "PASS: {$label}\n";
	} else {
		++$fail;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
}

// --- 1. Version Freeze & Packaging Guardrails ---
$plugin_hdr = (string) file_get_contents( $root . '/wp-china-yes.php' );
wpcy_gt_assert( false !== strpos( $plugin_hdr, 'Version: 4.0.0' ), 'wp-china-yes.php Version aligned to 4.0.0' );
wpcy_gt_assert( '4.0.0' === CHINA_YES_VERSION, 'CHINA_YES_VERSION constant aligned to 4.0.0' );
wpcy_gt_assert( function_exists( 'wpcy_is_available' ) && wpcy_is_available(), 'wpcy_is_available() preserved' );

// --- 2. SuiteRegistrar + D-54 Opt-In Telemetry ---
SuiteRegistrar::reset_for_tests();
SuiteTelemetry::reset_for_tests();
MultisiteStore::reset_for_tests();
wpcy_gt_assert( false === SuiteTelemetry::is_opted_in(), 'telemetry_opt_in strictly defaults to false' );
wpcy_gt_assert( SuiteTelemetry::register_suite(), 'SuiteRegistrar::register() succeeds for wp-china-yes' );
$meta = SuiteRegistrar::display_meta( 'wp-china-yes' );
wpcy_gt_assert( '文派叶子' === ( $meta['name'] ?? '' ) && 'https://wpcy.com' === ( $meta['homepage_url'] ?? '' ), 'SuiteRegistrar::display_meta() exposes 文派叶子 and wpcy.com' );
$diag_entries = apply_filters( 'wenpai_site_diagnostics', array() );
wpcy_gt_assert( isset( $diag_entries['wp-china-yes'] ) && '4.0.0' === ( $diag_entries['wp-china-yes']['version'] ?? '' ), 'SuiteRegistrar wires wenpai_site_diagnostics for wp-china-yes' );
$beacon = SuiteRegistrar::beacon( 'wp-china-yes' );
wpcy_gt_assert( null !== $beacon && SuiteTelemetry::CRON_HOOK === $beacon->cron_hook(), 'UsageBeacon wired with wpcy_usage_beacon cron hook' );
wpcy_gt_assert( false === $beacon->is_opted_in(), 'UsageBeacon::is_opted_in() strictly defaults to false' );
wpcy_gt_assert( SuiteTelemetry::ENDPOINT_URL === 'https://updates.wenpai.net/api/v1/telemetry', 'Telemetry endpoint points to updates.wenpai.net' );

$features = SuiteTelemetry::enabled_features();
$joined   = implode( ',', $features );
wpcy_gt_assert( in_array( 'profile_domestic', $features, true ), 'enabled_features() includes profile_domestic' );
wpcy_gt_assert( false === strpos( $joined, '@' ) && false === strpos( $joined, 'http' ), 'enabled_features() has zero PII or URLs' );

ob_start();
HelpView::render( array( 'help' => 'https://wpcy.com/go/support' ), Defaults::settings(), '4.0.0' );
$help_html = (string) ob_get_clean();
wpcy_gt_assert( false !== strpos( $help_html, 'data-wenpai-telemetry-card="1"' ), 'HelpView renders D-54 telemetry opt-in card' );
wpcy_gt_assert( false === strpos( $help_html, 'name="wpcy_telemetry_opt_in" value="1"' ) || false === strpos( $help_html, 'checked="checked"' ), 'HelpView telemetry switch unchecked by default' );

$wl_settings                                   = Defaults::settings();
$wl_settings['admin']['whitelabel']['enabled'] = true;
$GLOBALS['wpcy_gt']['filters']['wpcy_whitelabel_entitled'] = array( array( static fn () => true, 10, 1 ) );
ob_start();
HelpView::render( array( 'help' => 'https://wpcy.com/go/support' ), $wl_settings, '4.0.0' );
$help_wl_html = (string) ob_get_clean();
unset( $GLOBALS['wpcy_gt']['filters']['wpcy_whitelabel_entitled'] );
wpcy_gt_assert( false === strpos( $help_wl_html, 'data-wenpai-telemetry-card="1"' ), 'HelpView suppresses telemetry card in white-label mode' );

// --- 3. Multisite M1 Lock Enforcement, Hide Menu & Site Cleanup ---
$GLOBALS['wpcy_gt']['is_multisite'] = true;
$GLOBALS['wpcy_gt']['is_net_admin'] = false;
$store                              = MultisiteStore::store( true );
wpcy_gt_assert( null !== $store && MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE === $store->get_mode(), 'MultisiteStore uses M1 MODE_NETWORK_DEFAULT_SITE_OVERRIDE' );

$net_doc                                     = Defaults::network_settings();
$net_doc['allow_site_override']              = true;
$net_doc['connectivity']['wordpress_org']    = 'auto';
$net_doc['connectivity']['avatar']           = 'cravatar_cn';
update_site_option( Schema::NETWORK_SETTINGS, $net_doc );
MultisiteStore::sync_from_network_document( $net_doc );

$GLOBALS['wpcy_gt']['caps']['manage_network_options'] = false;
$deny_lock = MultisiteStore::set_locked_keys( array( 'connectivity.wordpress_org' ) );
wpcy_gt_assert( is_wp_error( $deny_lock ), 'Non-Super Admin denied set_locked_keys()' );

$GLOBALS['wpcy_gt']['caps']['manage_network_options'] = true;
$ok_lock = MultisiteStore::set_locked_keys( array( 'connectivity.wordpress_org' ) );
wpcy_gt_assert( ! is_wp_error( $ok_lock ) && array( 'connectivity.wordpress_org' ) === MultisiteStore::get_locked_keys(), 'Super Admin locks connectivity.wordpress_org' );

// Subsite has override attempting to turn off locked wordpress_org and change unlocked avatar.
update_option(
	Schema::SITE_OVERRIDES,
	array(
		'schema_version' => 2,
		'connectivity'   => array(
			'wordpress_org' => 'off',
			'avatar'        => 'cravatar_global',
		),
	)
);
$repo = new Repository();
wpcy_gt_assert( 'auto' === $repo->get( 'connectivity.wordpress_org' ), 'Locked key enforces network baseline over subsite override' );
wpcy_gt_assert( 'cravatar_global' === $repo->get( 'connectivity.avatar' ), 'Unlocked key allows subsite override' );
wpcy_gt_assert( true === $repo->is_locked_path( 'connectivity.wordpress_org' ), 'Repository::is_locked_path() true for per-field locked key' );
wpcy_gt_assert( false === $repo->is_locked_path( 'connectivity.avatar' ), 'Repository::is_locked_path() false for unlocked key' );

$writer   = new DocumentWriter( $repo );
$err_lock = $writer->put_site( array( 'connectivity' => array( 'wordpress_org' => 'off' ) ) );
wpcy_gt_assert( is_wp_error( $err_lock ) && 'wpcy_settings_locked' === $err_lock->get_error_code(), 'DocumentWriter::put_site() returns 409 wpcy_settings_locked on locked key mutation' );
$ok_unlock = $writer->put_site( array( 'connectivity' => array( 'avatar' => 'off' ) ) );
wpcy_gt_assert( true === $ok_unlock, 'DocumentWriter::put_site() permits unlocked key mutation' );

// Hide subsite menu: visible to Super Admin, hidden from Subsite Admin.
MultisiteStore::set_subsite_menu_hidden( true );
$GLOBALS['wpcy_gt']['caps']['manage_network_options'] = true;
wpcy_gt_assert( false === MultisiteStore::should_hide_subsite_menu(), 'hide_subsite_menu keeps menu visible to Super Admin' );
$GLOBALS['wpcy_gt']['caps']['manage_network_options'] = false;
wpcy_gt_assert( true === MultisiteStore::should_hide_subsite_menu(), 'hide_subsite_menu hides menu for subsite admin' );
$GLOBALS['wpcy_gt']['removed_menus'] = array();
MultisiteStore::maybe_hide_subsite_menu();
wpcy_gt_assert( array( 'wpcy' ) === $GLOBALS['wpcy_gt']['removed_menus'], 'maybe_hide_subsite_menu() removes wpcy top-level menu for subsite admin' );
$GLOBALS['wpcy_gt']['caps']['manage_network_options'] = true;

// Network Admin & Subsite UI rendering (zero inline styles).
ob_start();
SettingsView::render( $net_doc, false, true );
$net_html = (string) ob_get_clean();
wpcy_gt_assert( false !== strpos( $net_html, 'data-wenpai-ms-scope="network"' ), 'Network Settings renders multisite_scope_banner' );
wpcy_gt_assert( false !== strpos( $net_html, '_wenpai_locked_keys[]' ), 'Network Settings renders inline network_lock_toggle controls' );
wpcy_gt_assert( false !== strpos( $net_html, 'wpcy-hide-subsite-menu' ), 'Network Settings renders network_hide_subsite_menu_row' );
wpcy_gt_assert( false !== strpos( $net_html, '文派多站点' ), 'Network Settings uses canonical 文派多站点 terminology' );
wpcy_gt_assert( false === strpos( $net_html, 'style="' ), 'Network Settings has zero inline styles' );

ob_start();
SettingsView::render( $repo->all(), false, false );
$sub_html = (string) ob_get_clean();
wpcy_gt_assert( false !== strpos( $sub_html, 'data-wenpai-ms-scope="site"' ), 'Subsite Settings renders site scope banner' );
wpcy_gt_assert( false !== strpos( $sub_html, 'wenpai-ms-badge' ), 'Subsite Settings renders field_provenance_badge pills' );
wpcy_gt_assert( false === strpos( $sub_html, 'style="' ), 'Subsite Settings has zero inline styles' );

// Deleted subsite cleanup hook.
MultisiteStore::register_cleanup_hook();
wpcy_gt_assert( ! empty( $GLOBALS['wpcy_gt']['actions']['wp_delete_site'] ), 'register_cleanup_hook() wires wp_delete_site action' );
switch_to_blog( 2 );
update_option( Schema::SITE_OVERRIDES, array( 'schema_version' => 2 ) );
update_option( 'wpcy_telemetry_opt_in', 1 );
update_option( '_wpcy_demo_state', array( 'state' => 'demo' ) );
restore_current_blog();
MultisiteStore::cleanup_deleted_site_extras( 2 );
switch_to_blog( 2 );
wpcy_gt_assert( false === get_option( Schema::SITE_OVERRIDES, false ), 'Deleted subsite cleanup removes wpcy_site_overrides' );
wpcy_gt_assert( false === get_option( 'wpcy_telemetry_opt_in', false ), 'Deleted subsite cleanup removes wpcy_telemetry_opt_in' );
wpcy_gt_assert( false === get_option( '_wpcy_demo_state', false ), 'Deleted subsite cleanup removes _wpcy_demo_state' );
restore_current_blog();

// --- 4. DemoFixtures (DEMO-STD-2026-21) ---
$GLOBALS['wpcy_gt']['is_multisite'] = false;
$GLOBALS['wpcy_gt']['options'][1]   = array(
	Schema::SETTINGS => array(
		'schema_version' => 2,
		'profile'        => 'crossborder',
	),
);
$GLOBALS['wpcy_gt']['transients']   = array();

// Production guard refuses without --allow-prod.
$GLOBALS['wpcy_gt']['env'] = 'production';
$prod_err                  = DemoFixtures::seed( 'demo', false );
wpcy_gt_assert( is_wp_error( $prod_err ) && 'wpcy_demo_prod_blocked' === $prod_err->get_error_code(), 'DemoFixtures refuses production seed without --allow-prod' );
$prod_reset_err = DemoFixtures::reset( false );
wpcy_gt_assert( is_wp_error( $prod_reset_err ) && 'wpcy_demo_prod_blocked' === $prod_reset_err->get_error_code(), 'DemoFixtures refuses production reset without --allow-prod' );

// Production with --allow-prod succeeds.
$prod_ok = DemoFixtures::seed( 'demo', true );
wpcy_gt_assert( is_array( $prod_ok ) && true === $prod_ok['active'] && 'demo' === $prod_ok['state'], 'DemoFixtures allows production seed with --allow-prod' );
wpcy_gt_assert( 7 === count( (array) get_option( Counters::OPTION, array() ) ), 'Demo state populates 7-day synthetic stats' );
wpcy_gt_assert( is_array( get_transient( Checker::STORE_KEY ) ), 'Demo state populates diagnostics probe snapshot' );
wpcy_gt_assert( 0 === get_option( SuiteTelemetry::OPT_IN_OPTION ), 'Demo state keeps telemetry_opt_in disabled (0)' );

// Double-seed idempotency: original crossborder backup is preserved!
$GLOBALS['wpcy_gt']['env'] = 'local';
$err_seed                  = DemoFixtures::seed( 'error', false );
wpcy_gt_assert( is_array( $err_seed ) && 'error' === $err_seed['state'], 'Second seed transitions to error state' );
$seeded_cfg = get_option( Schema::SETTINGS, array() );
wpcy_gt_assert( ! empty( $seeded_cfg['recovery_mode'] ), 'Error state activates recovery_mode' );

// Exact reset restores original crossborder settings and leaves 0 _wpcy_demo_* keys.
$reset_st = DemoFixtures::reset( false );
wpcy_gt_assert( is_array( $reset_st ) && false === $reset_st['active'] && 0 === $reset_st['demo_option_count'], 'Reset clears active state with 0 _wpcy_demo_* residue' );
$restored_cfg = get_option( Schema::SETTINGS, array() );
wpcy_gt_assert( 'crossborder' === ( $restored_cfg['profile'] ?? '' ), 'Reset restores exact pre-demo profile (crossborder)' );
wpcy_gt_assert( false === get_option( Counters::OPTION, false ), 'Reset deletes options absent before demo seeding' );
wpcy_gt_assert( false === get_transient( Checker::STORE_KEY ), 'Reset deletes diagnostics transient absent before demo seeding' );

// Invalid state rejected.
$bad_state = DemoFixtures::seed( 'invalid_xyz' );
wpcy_gt_assert( is_wp_error( $bad_state ) && 'wpcy_demo_invalid_state' === $bad_state->get_error_code(), 'Invalid demo state returns wpcy_demo_invalid_state' );

// DemoCliCommand smoke test.
$cli = new DemoCliCommand();
$cli->seed( array(), array( 'state' => 'empty' ) );
$cli->status( array(), array( 'format' => 'json' ) );
$cli->reset( array(), array() );
wpcy_gt_assert( 3 === count( $GLOBALS['wpcy_gt']['cli_logs'] ), 'DemoCliCommand seed/status/reset execute cleanly' );

// --- 5. Tushuo Recipe, File Budgets & Copy Guardrails ---
$recipe_path = $root . '/.tushuo/wp-china-yes.json';
wpcy_gt_assert( is_readable( $recipe_path ), '.tushuo/wp-china-yes.json exists' );
$recipe = json_decode( (string) file_get_contents( $recipe_path ), true );
wpcy_gt_assert( is_array( $recipe ) && 'tutorial' === ( $recipe['preset'] ?? '' ), 'Tushuo recipe uses tutorial preset' );
wpcy_gt_assert( 'admin.php?page=wpcy' === ( $recipe['wpAdminPath'] ?? '' ), 'Tushuo recipe uses portable wpAdminPath' );
wpcy_gt_assert( isset( $recipe['shots'] ) && is_array( $recipe['shots'] ) && count( $recipe['shots'] ) >= 3, 'Tushuo recipe covers >= 3 key views' );

$budget_files = array(
	'src/Config/MultisiteStore.php' => 500,
	'src/Core/SuiteTelemetry.php'   => 500,
	'src/Admin/Views/MultisiteUi.php' => 500,
	'src/Admin/Views/HelpView.php'  => 500,
	'src/Demo/DemoFixtures.php'     => 320,
	'src/Demo/DemoCatalog.php'      => 260,
	'src/Demo/DemoCliCommand.php'   => 160,
);
foreach ( $budget_files as $rel => $limit ) {
	$lines = count( file( $root . '/' . $rel ) ?: array() );
	wpcy_gt_assert( $lines > 0 && $lines <= $limit, "file budget {$rel} <= {$limit}L ({$lines}L)" );
}

$banned = array( "\u{6587}\u{6D3E}\u{7AD9}\u{7FA4}", "docs.cocobook.com", "\u{2014}\u{2014}", "\u{6536}\u{53E3}", "\u{95ED}\u{73AF}", "\u{62C9}\u{9F50}", "\u{6253}\u{7A7F}", "\u{843D}\u{76D8}", "\u{843D}\u{5730}", "\u{8D4B}\u{80FD}", "\u{62CD}\u{677F}", "\u{780D}\u{6389}" );
foreach ( array_merge( array_keys( $budget_files ), array( '.tushuo/wp-china-yes.json' ) ) as $rel ) {
	$txt = (string) file_get_contents( $root . '/' . $rel );
	$hit = '';
	foreach ( $banned as $term ) {
		if ( false !== strpos( $txt, $term ) ) {
			$hit = $term;
			break;
		}
	}
	wpcy_gt_assert( '' === $hit, "zero banned copy in {$rel}" . ( '' !== $hit ? " (found {$hit})" : '' ) );
}

echo "\nSummary: {$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
