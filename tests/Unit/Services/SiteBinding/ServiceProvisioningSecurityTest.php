<?php
/**
 * Red-team regression tests for WPCY Passport & Wallet security controls (P0-2, P0-3, P0-4, P1-6).
 *
 * @package WenPai\ChinaYes
 * @since   4.1.1
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Tests\Unit\Services\SiteBinding;

use PHPUnit\Framework\TestCase;
use WenPai\ChinaYes\Config\Defaults;
use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Config\Schema;
use WenPai\ChinaYes\Core\Logger;
use WenPai\ChinaYes\Providers\SecretBox;
use WenPai\ChinaYes\Rest\WalletController;
use WenPai\ChinaYes\Services\SiteBinding\ChallengeClient;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningModule;
use WenPai\ChinaYes\Services\SiteBinding\ServiceProvisioningSanitizer;
use WenPai\ChinaYes\Services\SiteBinding\SiteBindingModule;
use WenPai\ChinaYes\Tests\Unit\Config\OptionStore;
use WenPai\ChinaYes\Tests\Unit\Rest\RestStore;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

require_once __DIR__ . '/wp-binding-stubs.php';
require_once dirname( __DIR__, 2 ) . '/Rest/wp-network-admin-stubs.php';

/**
 * Verifies P0-2 delegated wallet redemption, P0-3 cross-service & caller isolation,
 * P0-4 write-method/nonce & multisite network-lock enforcement, and P1-6 v2 wallet fields.
 */
class ServiceProvisioningSecurityTest extends TestCase {

	/**
	 * Challenge start fixture.
	 *
	 * @var array{challenge_id: string, challenge_token: string, expires_at: string}
	 */
	private $start_fixture;

	/**
	 * Challenge confirm fixture.
	 *
	 * @var array{site_hash: string, credential: string}
	 */
	private $confirm_fixture;

	/**
	 * Temporary fake wp-content root for caller-isolation backtrace probes.
	 *
	 * @var string
	 */
	private string $temp_wp_content = '';

	/**
	 * Reset in-memory stores before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		RestStore::reset();
		OptionStore::reset();
		BindingStore::reset();

		$this->start_fixture               = $this->load_fixture( 'challenge-start.json' );
		$this->confirm_fixture             = $this->load_fixture( 'challenge-confirm.json' );
		BindingStore::$api                 = ChallengeClient::DEFAULT_API;
		RestStore::$caps['manage_options'] = true;
		RestStore::$nonces['test-nonce']   = true;
		$_SERVER['REQUEST_METHOD']         = 'POST';
		$_SERVER['HTTP_X_WP_NONCE']        = 'test-nonce';
	}

	/**
	 * Clean up superglobals and temporary probe files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_X_WP_NONCE'], $_POST['_wpnonce'], $_POST['nonce'] );
		if ( '' !== $this->temp_wp_content && is_dir( $this->temp_wp_content ) ) {
			$this->remove_dir( $this->temp_wp_content );
		}
		$this->temp_wp_content = '';
		parent::tearDown();
	}

	/**
	 * P0-2 & P1-6: `wenpai_wallet_redeem_card` delegates redemption for bound sites even before
	 * companion token issuance, refreshes `wpcy_wallet_status` with full v2 fields, and normalizes Crockford Base32.
	 */
	public function test_p0_2_delegated_wallet_redeem_hook_and_v2_wallet_fields(): void {
		// Crockford Base32 canonical rules: O->0, I/L->1, reject U, strip spaces/underscores/dashes.
		$this->assertSame(
			'WP-CASH-0111-7K4M-9P2Q',
			ServiceProvisioningSanitizer::normalize_card_code( "wp\u{2013}cash\u{2014}o1iL_7k4m 9p2q" )
		);
		$this->assertSame( '', ServiceProvisioningSanitizer::normalize_card_code( 'WP-GIFT-7K4U-9P2Q-3V8X' ) );

		$logger       = $this->logger();
		$repo         = new Repository( $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();

		// Unbound WPCY passes `null` through untouched so standalone plugins can fall back cleanly.
		$unbound_pass = apply_filters(
			'wenpai_wallet_redeem_card',
			null,
			'WP-CASH-7K4M-9P2Q-3V8X',
			array( 'service_slug' => 'wpmind' )
		);
		$this->assertNull( $unbound_pass );

		// Bind WPCY WITHOUT provisioning `wpw_wpmind_*`: delegated hook redeems via site HMAC and syncs cache.
		$this->bind_site( $repo, $logger );
		$this->assertSame( 'https://wenpai.net/my-account/', ServiceProvisioningSanitizer::DEFAULT_TOPUP_URL );
		$custom_topup = ServiceProvisioningModule::DEFAULT_TOPUP_URL . '?pack=5000';
		$this->queue_json(
			array(
				'points_added'  => 20000,
				'bucket_type'   => 'cash',
				'code_hint'     => 'WP-CASH-****-3V8X',
				'wallet_status' => array(
					'configured'            => true,
					'billing_mode'          => 'wallet',
					'service_slug'          => 'wpmind',
					'balance'               => 14500,
					'available_for_service' => 14500,
					'breakdown'             => array(
						'cash'                 => 14500,
						'gift'                 => 0,
						'scoped_promo'         => 0,
						'next_expiring_amount' => 0,
						'next_expiring_at'     => null,
					),
					'monthly_commitment'    => 19000,
					'estimated_days_left'   => 2,
					'low_balance_threshold' => 2000,
					'monthly_cap'           => 50000,
					'overage_enabled'       => true,
					'auto_pause_on_empty'   => true,
					'status'                => 'critical',
					'grace_until'           => '2027-01-05T00:00:00Z',
					'can_subscribe'         => false,
					'shortfall_for_monthly' => 4500,
					'recommended_pack'      => array(
						'sku'          => 'wenpai-credits-5000',
						'points'       => 5000,
						'price_cny'    => 5,
						'leaked_token' => 'wpw_wpmind_secret123456',
					),
					'topup_url'             => $custom_topup,
				),
			)
		);

		$delegated = apply_filters(
			'wenpai_wallet_redeem_card',
			null,
			'wp cash 7k4m 9p2q 3v8x',
			array(
				'service_slug'    => 'wpmind',
				'idempotency_key' => 'redeem_01J_DELEGATED_MIND',
			)
		);

		$this->assertIsArray( $delegated );
		$this->assertTrue( $delegated['redeemed'] );
		$this->assertSame( 20000, $delegated['points_added'] );
		$this->assertSame( 20000, $delegated['added_points'] );

		$req  = end( BindingStore::$requests );
		$body = json_decode( (string) $req['args']['body'], true );
		$this->assertSame( 'WP-CASH-7K4M-9P2Q-3V8X', $body['code'] );
		$this->assertSame( 'wpmind', $body['source_service'] );
		$this->assertSame( 'redeem_01J_DELEGATED_MIND', $body['idempotency_key'] );
		$this->assertSame( 'redeem_01J_DELEGATED_MIND', $req['args']['headers']['Idempotency-Key'] );
		$this->assertArrayHasKey( 'X-WenPai-Signature', $req['args']['headers'] );

		// WPCY local wallet cache immediately reflects v2 status, shortfall, topup_url, and sanitized recommended_pack.
		$identity = apply_filters( 'wenpai_site_identity', null );
		$ws       = $identity['wallet_status'];
		$this->assertSame( 'critical', $ws['status'] );
		$this->assertSame( 19000, $ws['monthly_commitment'] );
		$this->assertSame( 2, $ws['estimated_days_left'] );
		$this->assertSame( 50000, $ws['monthly_cap'] );
		$this->assertTrue( $ws['overage_enabled'] );
		$this->assertFalse( $ws['can_subscribe'] );
		$this->assertSame( 4500, $ws['shortfall_for_monthly'] );
		$this->assertSame( '2027-01-05T00:00:00Z', $ws['grace_until'] );
		$this->assertSame( $custom_topup, $ws['topup_url'] );
		$this->assertSame(
			array(
				'sku'       => 'wenpai-credits-5000',
				'points'    => 5000,
				'price_cny' => 5,
			),
			$ws['recommended_pack']
		);
	}

	/**
	 * P0-3: Never borrows tokens across services during redemption, enforces `redeem` scope,
	 * validates service allowlist & token prefix, and blocks cross-plugin `wenpai_service_credential` reads.
	 */
	public function test_p0_3_cross_service_token_isolation_and_caller_directory_verification(): void {
		$logger = $this->logger();
		$repo   = new Repository( $logger );
		$this->bind_site( $repo, $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();

		// 1. Provision `motusnap` WITH `redeem` scope, and `wpmind` WITHOUT `redeem` scope.
		$motusnap_token = 'wpw_motusnap_11223344556677889900aabb';
		$wpmind_token   = 'wpw_wpmind_9f8a1b2c3d4e5f60718293a4';

		$this->queue_json(
			array(
				'credential_id' => 'cred_01J_SNAP',
				'service_slug'  => 'motusnap',
				'token'         => $motusnap_token,
				'scopes'        => array( 'shots:render', 'redeem' ),
			)
		);
		$this->assertIsArray( apply_filters( 'wenpai_request_service_token', null, 'motusnap', array( 'shots:render', 'redeem' ) ) );

		$this->queue_json(
			array(
				'credential_id' => 'cred_01J_MIND_NO_REDEEM',
				'service_slug'  => 'wpmind',
				'token'         => $wpmind_token,
				'scopes'        => array( 'read', 'charge' ),
			)
		);
		$this->assertIsArray( apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read', 'charge' ) ) );

		// Redeem for `bisheng` (unprovisioned): MUST NOT borrow `motusnap` token; must fall back to site HMAC.
		$this->queue_json( array( 'points_added' => 5000 ) );
		$this->assertIsArray( $provisioning->redeem_card( 'WP-CASH-7K4M-9P2Q-3V8X', 'bisheng' ) );
		$bisheng_req = end( BindingStore::$requests );
		$this->assertNotSame( 'Bearer ' . $motusnap_token, $bisheng_req['args']['headers']['Authorization'] );
		$this->assertArrayHasKey( 'X-WenPai-Signature', $bisheng_req['args']['headers'] );

		// Redeem for `wpmind` (whose token lacks `redeem` scope): MUST NOT use Bearer `wpw_wpmind_*`; falls back to site HMAC.
		$this->queue_json( array( 'points_added' => 5000 ) );
		$this->assertIsArray( $provisioning->redeem_card( 'WP-CASH-7K4M-9P2Q-3V8X', 'wpmind' ) );
		$mind_req = end( BindingStore::$requests );
		$this->assertNotSame( 'Bearer ' . $wpmind_token, $mind_req['args']['headers']['Authorization'] );
		$this->assertArrayHasKey( 'X-WenPai-Signature', $mind_req['args']['headers'] );

		// 2. Undeclared service slug or mismatched upstream token prefix is rejected.
		$bad_slug = apply_filters( 'wenpai_request_service_token', null, 'rogue-third-party', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $bad_slug );
		$this->assertSame( 'wpcy_provisioning_invalid_service', $bad_slug->get_error_code() );
		$this->assertNull( apply_filters( 'wenpai_service_credential', null, 'rogue-third-party' ) );
		$this->assertNull( apply_filters( 'wenpai_service_credential', null, 'WPMIND' ) );
		$this->assertNull( apply_filters( 'wenpai_service_credential', null, ' wpmind ' ) );

		$this->queue_json(
			array(
				'credential_id' => 'cred_01J_MISMATCH',
				'service_slug'  => 'bisheng',
				'token'         => 'wpw_motusnap_wrongprefix99887766',
				'scopes'        => array( 'read' ),
			)
		);
		$mismatch = apply_filters( 'wenpai_request_service_token', null, 'bisheng', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $mismatch );
		$this->assertSame( 'wpcy_provisioning_invalid_token', $mismatch->get_error_code() );

		// Tampered stored token under `bisheng` with wrong service prefix fails closed on read.
		$box            = new SecretBox( ServiceProvisioningModule::SECRET_PURPOSE );
		$map            = OptionStore::$options[ ServiceProvisioningModule::CREDENTIALS_OPTION ];
		$map['bisheng'] = array(
			'sealed_token' => $box->seal( 'wpw_wpmind_stolen1234567890' ),
			'scopes'       => array( 'read' ),
		);
		OptionStore::$options[ ServiceProvisioningModule::CREDENTIALS_OPTION ] = $map;
		$this->assertNull( apply_filters( 'wenpai_service_credential', null, 'bisheng' ) );

		// 3. Real backtrace caller-directory isolation across plugins and themes.
		$this->temp_wp_content = sys_get_temp_dir() . '/wpcy-p03-' . bin2hex( random_bytes( 4 ) ) . '/wp-content';
		$probe_code            = "<?php\nreturn apply_filters( 'wenpai_service_credential', null, 'wpmind' );\n";
		$wpmind_probe          = $this->write_probe_script( 'plugins/wpmind/includes/probe.php', $probe_code );
		$motusnap_probe        = $this->write_probe_script( 'plugins/motusnap/includes/probe.php', $probe_code );
		$rogue_probe           = $this->write_probe_script( 'plugins/rogue-seo/probe.php', $probe_code );
		$theme_probe           = $this->write_probe_script( 'themes/twentytwentyfive/functions.php', $probe_code );

		$own_read = include $wpmind_probe;
		$this->assertIsArray( $own_read );
		$this->assertSame( $wpmind_token, $own_read['token'] );

		$this->assertNull( include $motusnap_probe );
		$this->assertNull( include $rogue_probe );
		$this->assertNull( include $theme_probe );
	}

	/**
	 * P0-4: Enforces write HTTP method, Nonce verification, `check_ajax_referer` tracking,
	 * and multisite `allow_site_override=false` server-side lock on token issuance and wallet redemption.
	 */
	public function test_p0_4_write_method_nonce_and_multisite_lock_enforced_server_side(): void {
		$logger = $this->logger();
		$repo   = new Repository( $logger );
		$this->bind_site( $repo, $logger );
		$provisioning = new ServiceProvisioningModule( $repo, $logger );
		$provisioning->register();
		BindingStore::$requests = array();

		// 1. GET page render attempt is blocked with 405 and zero outbound HTTP calls.
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$get_attempt               = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $get_attempt );
		$this->assertSame( 'wpcy_provisioning_method_not_allowed', $get_attempt->get_error_code() );
		$this->assertSame( 405, $get_attempt->get_error_data()['status'] );
		$this->assertSame( array(), BindingStore::$requests );

		// 2. POST without a valid Nonce is blocked with 403 and zero outbound HTTP calls.
		$_SERVER['REQUEST_METHOD'] = 'POST';
		unset( $_SERVER['HTTP_X_WP_NONCE'] );
		$no_nonce = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $no_nonce );
		$this->assertSame( 'wpcy_provisioning_invalid_nonce', $no_nonce->get_error_code() );
		$this->assertSame( 403, $no_nonce->get_error_data()['status'] );
		$this->assertSame( array(), BindingStore::$requests );

		// Direct `redeem_card()` without Nonce is also blocked.
		$redeem_no_nonce = $provisioning->redeem_card( 'WP-CASH-7K4M-9P2Q-3V8X', 'wpmind' );
		$this->assertInstanceOf( WP_Error::class, $redeem_no_nonce );
		$this->assertSame( 'wpcy_provisioning_invalid_nonce', $redeem_no_nonce->get_error_code() );

		// 3. Companion plugin `check_ajax_referer` verification unlocks the request cleanly.
		do_action( 'check_ajax_referer', 'wpmind_ajax', 1 );
		$this->queue_json(
			array(
				'credential_id' => 'cred_01J_AJAX_OK',
				'service_slug'  => 'wpmind',
				'token'         => 'wpw_wpmind_ajaxverified1234567890',
				'scopes'        => array( 'read', 'charge' ),
			)
		);
		$ajax_ok = apply_filters( 'wenpai_request_service_token', null, 'wpmind', array( 'read', 'charge' ) );
		$this->assertIsArray( $ajax_ok );
		$this->assertSame( 'cred_01J_AJAX_OK', $ajax_ok['credential_id'] );

		// 4. Multisite subsite (`is_network_admin() === false`) with `allow_site_override = false` blocks non-super-admins.
		$fresh_prov = new ServiceProvisioningModule( $repo, $logger );
		$fresh_prov->register();
		$_SERVER['HTTP_X_WP_NONCE']                = 'test-nonce';
		OptionStore::$multisite                    = true;
		RestStore::$network_admin                  = false;
		RestStore::$caps['manage_options']         = true;
		RestStore::$caps['manage_network_options'] = false;

		$net_settings                        = Defaults::network_settings();
		$net_settings['allow_site_override'] = false;
		OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] = $net_settings;

		$subsite_issue = $fresh_prov->filter_request_service_token( null, 'wpmind', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $subsite_issue );
		$this->assertSame( 'wpcy_network_locked', $subsite_issue->get_error_code() );
		$this->assertSame( 403, $subsite_issue->get_error_data()['status'] );

		// `POST /wpcy/v1/wallet/redeem` blocks subsite admin even with valid `X-WP-Nonce`.
		$req                        = new WP_REST_Request();
		$req->headers['x-wp-nonce'] = 'test-nonce';
		$req->json                  = array(
			'code'           => 'WP-CASH-7K4M-9P2Q-3V8X',
			'source_service' => 'wp-china-yes',
		);
		$controller                 = new WalletController( $repo, $fresh_prov, $logger );
		$locked_resp                = $controller->redeem( $req );
		$this->assertInstanceOf( WP_Error::class, $locked_resp );
		$this->assertSame( 'wpcy_network_locked', $locked_resp->get_error_code() );
		$this->assertSame( 403, $locked_resp->get_error_data()['status'] );

		// Delegated `wenpai_wallet_redeem_card` also enforces multisite lock.
		$locked_hook = $fresh_prov->filter_wallet_redeem_card( null, 'WP-CASH-7K4M-9P2Q-3V8X', array( 'service_slug' => 'wpmind' ) );
		$this->assertInstanceOf( WP_Error::class, $locked_hook );
		$this->assertSame( 'wpcy_network_locked', $locked_hook->get_error_code() );

		// Network-only service (`wpbee`) requires `manage_network_options` on multisite even when `allow_site_override = true`.
		$net_settings['allow_site_override']                   = true;
		OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] = $net_settings;
		$net_only_err = $fresh_prov->filter_request_service_token( null, 'wpbee', array( 'read' ) );
		$this->assertInstanceOf( WP_Error::class, $net_only_err );
		$this->assertSame( 'wpcy_provisioning_forbidden', $net_only_err->get_error_code() );

		// Super Admin (`manage_network_options = true`) succeeds under `allow_site_override = false`.
		$net_settings['allow_site_override']                   = false;
		OptionStore::$site_options[ Schema::NETWORK_SETTINGS ] = $net_settings;
		RestStore::$caps['manage_network_options']             = true;
		$this->queue_json(
			array(
				'points_added'  => 5000,
				'bucket_type'   => 'cash',
				'code_hint'     => 'WP-CASH-****-3V8X',
				'wallet_status' => array(
					'configured'            => true,
					'balance'               => 25000,
					'available_for_service' => 25000,
					'status'                => 'healthy',
				),
			)
		);
		$super_resp = $controller->redeem( $req );
		$this->assertInstanceOf( WP_REST_Response::class, $super_resp );
		$this->assertSame( 200, $super_resp->get_status() );
	}

	/**
	 * Write a temporary PHP probe file inside `$this->temp_wp_content`.
	 *
	 * @param string $relative Relative path under fake `wp-content/`.
	 * @param string $code     PHP source code.
	 * @return string Absolute path to probe file.
	 */
	private function write_probe_script( string $relative, string $code ): string {
		$full = $this->temp_wp_content . '/' . ltrim( $relative, '/' );
		$dir  = dirname( $full );
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0700, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- isolated unit test temp directory.
		}
		file_put_contents( $full, $code ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- isolated unit test probe.
		return $full;
	}

	/**
	 * Recursively remove a temporary test directory.
	 *
	 * @param string $dir Directory path.
	 */
	private function remove_dir( string $dir ): void {
		$items = scandir( $dir );
		if ( ! is_array( $items ) ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$target = $dir . '/' . $item;
			if ( is_dir( $target ) ) {
				$this->remove_dir( $target );
			} else {
				unlink( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- isolated unit test cleanup.
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- isolated unit test cleanup.
	}

	/**
	 * Bind a site via SiteBindingModule fixtures.
	 *
	 * @param Repository $repo   Repository.
	 * @param Logger     $logger Logger.
	 */
	private function bind_site( Repository $repo, Logger $logger ): void {
		$site_binding = new SiteBindingModule( $repo, $logger );
		$this->queue_json( $this->start_fixture );
		$this->queue_json( $this->confirm_fixture );
		$started = $site_binding->start();
		$this->assertIsArray( $started );
		$this->assertSame( 'bound', $started['status'] );
	}

	/**
	 * Build capturing logger.
	 *
	 * @return Logger
	 */
	private function logger(): Logger {
		return new Logger(
			'debug',
			static function ( $level, $message, $context ) {
				BindingStore::$log_sink .= $level . ' ' . $message . ' ' . wp_json_encode( $context ) . "\n";
			}
		);
	}

	/**
	 * Queue a 200 JSON response.
	 *
	 * @param array<string, mixed> $payload Response payload.
	 */
	private function queue_json( array $payload ): void {
		BindingStore::$responses[] = array(
			'code' => 200,
			'body' => wp_json_encode( $payload ),
		);
	}

	/**
	 * Load a mock-license fixture.
	 *
	 * @param string $name File name.
	 * @return array<string, mixed>
	 */
	private function load_fixture( string $name ): array {
		$path = dirname( __DIR__, 3 ) . '/fixtures/mock-license/' . $name;
		$raw  = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local fixture.
		$this->assertIsString( $raw );
		$decoded = json_decode( $raw, true );
		$this->assertIsArray( $decoded );
		return $decoded;
	}
}
