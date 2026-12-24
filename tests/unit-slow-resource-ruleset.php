<?php
/**
 * Offline unit tests for SlowResourceRuleset, SlowResourceAudit, and PublicAssetsModule cron.
 *
 * Covers static baseline 5 public domains, publisher-aligned Ed25519 verification,
 * tampered payload fallback, bare/URL forbidden internal host rejection, 7-day LKG
 * cache fallback, zero-HTTP diagnostics, and PublicAssetsModule WP-Cron registration.
 *
 * Run: php tests/unit-slow-resource-ruleset.php
 *
 * @package WenPai\ChinaYes\Tests
 */

declare(strict_types=1);

$root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $root . '/' );
}
if ( ! defined( 'CHINA_YES_SKIP_BOOT' ) ) {
	define( 'CHINA_YES_SKIP_BOOT', true );
}

$wpcy_test_actions   = array();
$wpcy_test_scheduled = array();

if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url( string $file ): string { return 'https://example.test/wp-content/plugins/wp-china-yes/'; }
}
if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( string $file ): string { return rtrim( dirname( $file ), '/\\' ) . '/'; }
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool {
		global $wpcy_test_actions;
		$wpcy_test_actions[ $tag ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): bool { return true; }
}
if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string { return $text; }
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( string $hook ) {
		global $wpcy_test_scheduled;
		return isset( $wpcy_test_scheduled[ $hook ] ) ? $wpcy_test_scheduled[ $hook ]['timestamp'] : false;
	}
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( int $timestamp, string $recurrence, string $hook ): bool {
		global $wpcy_test_scheduled;
		$wpcy_test_scheduled[ $hook ] = array( 'timestamp' => $timestamp, 'recurrence' => $recurrence );
		return true;
	}
}

require_once $root . '/wp-china-yes.php';

use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Connectivity\MirrorHealth;
use WenPai\ChinaYes\Connectivity\PublicAssets\AssetMap;
use WenPai\ChinaYes\Connectivity\PublicAssets\ManifestVerifier;
use WenPai\ChinaYes\Connectivity\PublicAssets\PublicAssetsModule;
use WenPai\ChinaYes\Connectivity\PublicAssets\SlowResourceRuleset;
use WenPai\ChinaYes\Core\Config;
use WenPai\ChinaYes\Diagnostics\HealthAudit;
use WenPai\ChinaYes\Diagnostics\SlowResourceAudit;

$pass = 0;
$fail = 0;

function wpcy_sr_assert( bool $cond, string $label ): void {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "PASS: {$label}\n";
	} else {
		++$fail;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
}

function wpcy_sr_sign_payload( array $unsigned, string $secret_key ): array {
	$canonical             = ManifestVerifier::canonical_json( $unsigned );
	$sig_bin               = sodium_crypto_sign_detached( (string) $canonical, $secret_key );
	$unsigned['signature'] = ManifestVerifier::SIG_PREFIX . base64_encode( $sig_bin );
	return $unsigned;
}

// 1. Static baseline maps 5 real public mirrors and zero forbidden internal hosts.
$baseline          = SlowResourceRuleset::static_baseline();
$expected_baseline = array(
	'fonts.googleapis.com' => 'googlefonts.admincdn.com',
	'fonts.gstatic.com'    => 'gstatic.admincdn.com',
	'ajax.googleapis.com'  => 'googleajax.admincdn.com',
	'cdnjs.cloudflare.com' => 'cdnjs.admincdn.com',
	'cdn.jsdelivr.net'     => 'jsd.admincdn.com',
);
wpcy_sr_assert( count( $baseline ) === 5, 'static_baseline contains 5 public rules' );
foreach ( $expected_baseline as $src_host => $dst_host ) {
	wpcy_sr_assert( ( $baseline[ $src_host ]['target'] ?? '' ) === $dst_host, "static_baseline maps {$src_host} -> {$dst_host}" );
}
wpcy_sr_assert( ! SlowResourceRuleset::contains_forbidden_internal_host( $baseline ), 'static_baseline contains zero forbidden internal hosts' );

// 2. Publisher-aligned Ed25519-signed ruleset (with strategy + plugins list) verifies and syncs.
$kp      = sodium_crypto_sign_keypair();
$pub     = sodium_crypto_sign_publickey( $kp );
$sec     = sodium_crypto_sign_secretkey( $kp );
$now     = 1796342400; // 2026-12-04T00:00:00Z
$keyring = array(
	'ed25519-2026-11' => array(
		'publicKeyB64' => base64_encode( $pub ),
		'status'       => 'active',
		'notBefore'    => '2026-11-01T00:00:00Z',
	),
);

$valid_payload = wpcy_sr_sign_payload(
	array(
		'schema'      => SlowResourceRuleset::SCHEMA,
		'version'     => 2026120401,
		'generatedAt' => '2026-12-04T00:00:00Z',
		'keyId'       => 'ed25519-2026-11',
		'rules'       => array(
			'fonts.googleapis.com' => array( 'target' => 'https://googlefonts.admincdn.com', 'strategy' => 'mirror_rewrite', 'plugins' => array( 'elementor', 'astra' ) ),
			'ajax.googleapis.com'  => array( 'target' => 'googleajax.admincdn.com', 'strategy' => 'mirror_rewrite', 'plugins' => array( 'woocommerce' ) ),
			'use.fontawesome.com'  => array( 'target' => 'https://cdnjs.admincdn.com/ajax/libs/font-awesome/', 'strategy' => 'mirror_rewrite', 'plugins' => array( 'elementor' ) ),
		),
	),
	$sec
);

$store      = array();
$http_calls = 0;
$rs         = new SlowResourceRuleset(
	$keyring,
	function ( string $url, array $headers ) use ( $valid_payload, &$http_calls ): array {
		++$http_calls;
		return array( 'ok' => true, 'status' => 200, 'body' => (string) json_encode( $valid_payload ), 'etag' => '"v1"' );
	},
	function () use ( &$store ): array { return $store; },
	function ( array $next ) use ( &$store ): void { $store = $next; }
);

$sync_res = $rs->sync( true, $now );
wpcy_sr_assert( $sync_res['ok'] && 'updated' === $sync_res['status'], 'valid publisher-format signed ruleset syncs successfully' );
wpcy_sr_assert( 1 === $http_calls, 'primary endpoint succeeded on first request' );
$status = $rs->get_status( $now );
wpcy_sr_assert( 'cloud_signed' === $status['source'] && 2026120401 === $status['version'] && 3 === $status['rule_count'], 'status reports cloud_signed v2026120401 with 3 rules' );
$matched = $rs->match_hosts( array( 'https://use.fontawesome.com/releases/v6.css', 'example.com' ), $now );
wpcy_sr_assert( isset( $matched['use.fontawesome.com'] ) && ! isset( $matched['example.com'] ), 'match_hosts matches cloud rule and ignores unrelated host' );

// 3. Tampered payload fails Ed25519 verification and falls back to static baseline.
$tampered                          = $valid_payload;
$tampered['rules']['evil.example'] = array( 'target' => 'googlefonts.admincdn.com', 'strategy' => 'mirror_rewrite', 'plugins' => array() );
$empty_store                       = array();
$rs_tampered                       = new SlowResourceRuleset(
	$keyring,
	function () use ( $tampered ): array { return array( 'ok' => true, 'status' => 200, 'body' => (string) json_encode( $tampered ), 'etag' => '"bad"' ); },
	function () use ( &$empty_store ): array { return $empty_store; },
	function ( array $next ) use ( &$empty_store ): void { $empty_store = $next; }
);
$tamper_res = $rs_tampered->sync( true, $now );
wpcy_sr_assert( ! $tamper_res['ok'] && 'invalid_signature' === $tamper_res['code'], 'tampered payload rejected with invalid_signature' );
wpcy_sr_assert( 'static_baseline' === $rs_tampered->get_status( $now )['source'], 'tampered payload falls back to static_baseline' );

// 4. Forbidden internal hosts fail closed for both bare hostnames and https:// URL targets.
foreach ( SlowResourceRuleset::FORBIDDEN_INTERNAL_HOSTS as $forbidden_host ) {
	foreach ( array( $forbidden_host, 'https://' . $forbidden_host . '/assets/test.js' ) as $target_val ) {
		$bad_payload = wpcy_sr_sign_payload(
			array(
				'schema'      => SlowResourceRuleset::SCHEMA,
				'version'     => 2026120402,
				'generatedAt' => '2026-12-04T00:00:00Z',
				'keyId'       => 'ed25519-2026-11',
				'rules'       => array( 'cdn.jsdelivr.net' => array( 'target' => $target_val, 'strategy' => 'mirror_rewrite', 'plugins' => array() ) ),
			),
			$sec
		);
		$check = $rs_tampered->verify_detailed( $bad_payload, $now );
		wpcy_sr_assert( ! $check['ok'] && 'forbidden_internal_host' === $check['code'], "forbidden internal target rejected fail-closed: {$target_val}" );
	}
}

// 5. LKG cache persists across network failures within 7 days and expires after 7 days.
$rs_offline = new SlowResourceRuleset(
	$keyring,
	function (): array { return array( 'ok' => false, 'status' => 0, 'body' => '', 'etag' => '' ); },
	function () use ( &$store ): array { return $store; },
	function ( array $next ) use ( &$store ): void { $store = $next; }
);
$fail_sync = $rs_offline->sync( true, $now + 3600 );
wpcy_sr_assert( ! $fail_sync['ok'] && 'network_error' === $fail_sync['code'], 'network failure recorded cleanly' );
wpcy_sr_assert( 'cloud_signed' === $rs_offline->get_status( $now + 3600 )['source'], 'LKG cache remains active within 7-day window' );
wpcy_sr_assert( 'static_baseline' === $rs_offline->get_status( $now + SlowResourceRuleset::LKG_MAX_AGE_SECONDS + 10 )['source'], 'expired LKG (>7d) falls back to static_baseline' );

// 6. Diagnostics read-only check: 0 outbound HTTP, expected summary fields and auditor URL.
$diag_http_calls = 0;
$rs_diag         = new SlowResourceRuleset(
	$keyring,
	function () use ( &$diag_http_calls ): array { ++$diag_http_calls; return array( 'ok' => false, 'status' => 0, 'body' => '', 'etag' => '' ); },
	function () use ( &$store ): array { return $store; },
	function ( array $next ) use ( &$store ): void { $store = $next; }
);
$diag = SlowResourceAudit::summarize( $rs_diag, $now + 100 );
wpcy_sr_assert( 0 === $diag_http_calls, 'SlowResourceAudit::summarize triggers 0 outbound HTTP requests' );
wpcy_sr_assert( 'cloud_signed' === $diag['source'] && 2026120401 === $diag['version'] && 3 === $diag['rule_count'], 'SlowResourceAudit reports accurate cloud_signed summary' );
wpcy_sr_assert( 'https://admincdn.com/lab/link-auditor/?utm_source=wpcy_plugin&utm_medium=diagnostics&utm_content=slow_resource' === $diag['auditor_url'], 'SlowResourceAudit exposes expected read-only link auditor URL' );
$health = HealthAudit::evaluate( array(), array() );
wpcy_sr_assert( isset( $health['slow_resource_ruleset']['auditor_url'] ) && 6 === count( $health['items'] ), 'HealthAudit::evaluate embeds slow_resource_ruleset and preserves 6 scored items' );

// 7. PublicAssetsModule registers WP-Cron hook without outbound HTTP during register().
$cron_http_calls = 0;
$cron_store      = array();
$rs_cron         = new SlowResourceRuleset(
	$keyring,
	function () use ( &$cron_http_calls ): array { ++$cron_http_calls; return array( 'ok' => false, 'status' => 0, 'body' => '', 'etag' => '' ); },
	function () use ( &$cron_store ): array { return $cron_store; },
	function ( array $next ) use ( &$cron_store ): void { $cron_store = $next; }
);
$stub_config = new class implements Config {
	public function get( string $path, $fallback = null ) { return $fallback; }
	public function has( string $path ): bool { return false; }
};
$module = new PublicAssetsModule( $stub_config, new AssetMap(), new MirrorHealth(), null, null, $rs_cron );
$module->register();
wpcy_sr_assert( ! empty( $wpcy_test_actions[ SlowResourceRuleset::CRON_HOOK ] ), 'PublicAssetsModule registers wpcy_slow_resource_ruleset_sync action' );
wpcy_sr_assert( ( $wpcy_test_scheduled[ SlowResourceRuleset::CRON_HOOK ]['recurrence'] ?? '' ) === SlowResourceRuleset::CRON_SCHEDULE, 'PublicAssetsModule schedules daily WP-Cron event' );
wpcy_sr_assert( 0 === $cron_http_calls, 'PublicAssetsModule::register triggers 0 outbound HTTP requests' );
$module->sync_slow_resource_ruleset();
wpcy_sr_assert( $cron_http_calls >= 1 && 'static_baseline' === $rs_cron->get_status()['source'], 'cron callback degrades silently to static_baseline on network error' );

echo "\nSummary: {$pass} passed, {$fail} failed\n";
exit( $fail > 0 ? 1 : 0 );
