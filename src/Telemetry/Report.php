<?php
/**
 * Compatibility report collector (format 2.1). Ported from 3.x Site Health.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Telemetry;

use WenPai\ChinaYes\Config\Repository;
use WenPai\ChinaYes\Diagnostics\Checker;
use WenPai\ChinaYes\Diagnostics\ConflictDetector;
use WenPai\ChinaYes\Rest\ClientProbeController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the always-on compatibility report. No user-facing switch.
 */
final class Report {
	use ReportCollectorsTrait;

	/**
	 * Payload format version. Keep the 3.x constant value.
	 *
	 * @since 4.0.0
	 */
	public const TELEMETRY_VERSION = '2.1';

	/**
	 * PHP extensions included in the platform block.
	 *
	 * @since 4.0.0
	 * @var list<string>
	 */
	public const CRITICAL_PHP_EXTENSIONS = array(
		'gd',
		'imagick',
		'curl',
		'mbstring',
		'xml',
		'zip',
		'openssl',
		'mysqli',
		'pdo_mysql',
		'intl',
		'json',
		'sodium',
		'exif',
		'fileinfo',
		'iconv',
	);

	/**
	 * Config repository used for wpcy_site_identity.site_uuid.
	 *
	 * PHP 7.4 has no union property types.
	 *
	 * @var Repository|null
	 */
	private $config;

	/**
	 * Request-local count_users() result. Avoids a second usermeta scan.
	 *
	 * PHP 7.4 has no union property types.
	 *
	 * @var array<string, mixed>|null
	 */
	private $user_counts;

	/**
	 * Create a collector.
	 *
	 * @since 4.0.0
	 *
	 * @param Repository|null $config Identity source. Null leaves site_uuid empty in tests.
	 */
	public function __construct( $config = null ) {
		$this->config      = $config instanceof Repository ? $config : null;
		$this->user_counts = null;
	}

	/**
	 * Collect the 2.1 report. Always includes site_url. WooCommerce key only when active.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	public function collect(): array {
		$report = array(
			'site_uuid'         => $this->site_uuid(),
			'profile'           => $this->profile(),
			'site_url'          => function_exists( 'home_url' ) ? home_url() : '',
			'wp_version'        => function_exists( 'get_bloginfo' ) ? get_bloginfo( 'version' ) : '',
			'php_version'       => PHP_VERSION,
			'mysql_version'     => $this->get_mysql_version(),
			'is_multisite'      => function_exists( 'is_multisite' ) ? is_multisite() : false,
			'active_theme'      => function_exists( 'get_stylesheet' ) ? get_stylesheet() : '',
			'locale'            => function_exists( 'get_locale' ) ? get_locale() : '',
			'server_software'   => isset( $_SERVER['SERVER_SOFTWARE'] ) ? $this->sanitize_server_software( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized by sanitize_server_software().
			'wpcy_version'      => defined( 'CHINA_YES_VERSION' ) ? CHINA_YES_VERSION : 'unknown',
			'telemetry_version' => self::TELEMETRY_VERSION,
			'plugins'           => $this->get_plugin_list(),
			'platform'          => $this->get_platform_info(),
			'themes'            => $this->get_theme_list(),
			'translations'      => $this->get_translations(),
		);

		$wc_data = $this->get_woocommerce_data();
		if ( null !== $wc_data ) {
			$report['woocommerce'] = $wc_data;
		}

		$probe_summary = $this->get_cached_probe_summary();
		if ( array() !== $probe_summary ) {
			$report['probes'] = $probe_summary;
		}

		$scan = ConflictDetector::scan();
		if ( array() !== $scan['synergies'] ) {
			$report['companions'] = array_map(
				static function ( array $syn ): string {
					return $syn['slug'];
				},
				$scan['synergies']
			);
		}
		if ( array() !== $scan['conflicts'] ) {
			$report['conflicts'] = array_map(
				static function ( array $conf ): string {
					return $conf['slug'];
				},
				$scan['conflicts']
			);
		}

		return $report;
	}

	/**
	 * Collect cached server + browser probe summaries without issuing any outbound HTTP request.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function get_cached_probe_summary(): array {
		$summary = array();

		if ( function_exists( 'get_transient' ) ) {
			$raw_srv = get_transient( Checker::STORE_KEY );
			if ( is_array( $raw_srv ) ) {
				$srv_rows = array();
				foreach ( $raw_srv as $row ) {
					if ( ! is_array( $row ) || empty( $row['target'] ) || empty( $row['result'] ) ) {
						continue;
					}
					$srv_rows[] = array(
						'target'     => (string) $row['target'],
						'result'     => (string) $row['result'],
						'latency_ms' => isset( $row['latency_ms'] ) && is_numeric( $row['latency_ms'] ) ? (int) $row['latency_ms'] : null,
					);
				}
				if ( array() !== $srv_rows ) {
					$summary['server'] = $srv_rows;
				}
			}
		}

		$browser_enabled = true;
		if ( $this->config instanceof Repository ) {
			$browser_enabled = (bool) $this->config->get( 'diagnostics.client_probe_enabled', true );
		}

		if ( $browser_enabled && function_exists( 'get_option' ) ) {
			$raw_cli = get_option( ClientProbeController::OPTION, array() );
			if ( is_array( $raw_cli ) && isset( $raw_cli['probes'] ) && is_array( $raw_cli['probes'] ) ) {
				$cli_rows = array();
				foreach ( $raw_cli['probes'] as $row ) {
					if ( ! is_array( $row ) || empty( $row['target'] ) || empty( $row['result'] ) ) {
						continue;
					}
					$item = array(
						'target'     => (string) $row['target'],
						'result'     => (string) $row['result'],
						'latency_ms' => isset( $row['latency_ms'] ) && is_numeric( $row['latency_ms'] ) ? (int) $row['latency_ms'] : null,
					);
					foreach ( array( 'province', 'isp' ) as $str_key ) {
						if ( isset( $row[ $str_key ] ) && is_string( $row[ $str_key ] ) && '' !== $row[ $str_key ] ) {
							if ( function_exists( 'mb_substr' ) ) {
								$item[ $str_key ] = mb_substr( $row[ $str_key ], 0, 32, 'UTF-8' );
							} else {
								$cut              = preg_replace( '/^(.{0,32}).*/su', '$1', $row[ $str_key ] );
								$item[ $str_key ] = is_string( $cut ) ? $cut : '';
							}
						}
					}
					foreach ( array( 'switched_fallback', 'tao' ) as $bool_key ) {
						if ( isset( $row[ $bool_key ] ) && is_bool( $row[ $bool_key ] ) ) {
							$item[ $bool_key ] = $row[ $bool_key ];
						}
					}
					$cli_rows[] = $item;
				}
				if ( array() !== $cli_rows ) {
					$summary['browser'] = $cli_rows;
				}
			}
		}

		return $summary;
	}

	/**
	 * Site UUID from wpcy_site_identity.site_uuid.
	 *
	 * @since 4.0.0
	 */
	private function site_uuid(): string {
		if ( $this->config instanceof Repository ) {
			$identity = $this->config->get_identity();
			return isset( $identity['site_uuid'] ) ? (string) $identity['site_uuid'] : '';
		}
		return '';
	}

	/**
	 * Effective settings profile. Defaults to domestic.
	 *
	 * @since 4.0.0
	 */
	private function profile(): string {
		if ( $this->config instanceof Repository ) {
			$profile = $this->config->get( 'profile', 'domestic' );
			if ( in_array( $profile, array( 'domestic', 'crossborder', 'inbound', 'mixed' ), true ) ) {
				return $profile;
			}
		}

		return 'domestic';
	}

	/**
	 * Sanitize SERVER_SOFTWARE.
	 *
	 * @param mixed $value Raw server value.
	 */
	private function sanitize_server_software( $value ): string {
		$text = is_string( $value ) ? $value : '';
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $text );
		}
		return trim( strip_tags( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- unit bootstrap has no WordPress.
	}

	/**
	 * MySQL / MariaDB version string.
	 *
	 * @since 4.0.0
	 */
	private function get_mysql_version(): string {
		global $wpdb;
		if ( ! $wpdb ) {
			return '';
		}
		$version = $wpdb->get_var( 'SELECT VERSION()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- version probe, no cache table.
		return $version ? (string) $version : '';
	}

	/**
	 * Installed plugins with metadata. Author tags stripped.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array<string, mixed>>
	 */
	private function get_plugin_list(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			if ( defined( 'ABSPATH' ) && is_readable( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			return array();
		}

		$all_plugins    = get_plugins();
		$active_plugins = function_exists( 'get_option' ) ? get_option( 'active_plugins', array() ) : array();
		$network_active = array();
		if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_site_option' ) ) {
			$network_active = array_keys( get_site_option( 'active_sitewide_plugins', array() ) );
		}
		$list = array();

		foreach ( $all_plugins as $file => $data ) {
			$slug = dirname( $file );
			if ( '.' === $slug ) {
				$slug = basename( $file, '.php' );
			}
			$list[] = array(
				'slug'           => $slug,
				'version'        => isset( $data['Version'] ) ? $data['Version'] : '',
				'active'         => in_array( $file, $active_plugins, true ),
				'name'           => isset( $data['Name'] ) ? $data['Name'] : '',
				'author'         => isset( $data['Author'] ) ? $this->strip_tags_text( $data['Author'] ) : '',
				'requires_wp'    => isset( $data['RequiresWP'] ) ? $data['RequiresWP'] : '',
				'requires_php'   => isset( $data['RequiresPHP'] ) ? $data['RequiresPHP'] : '',
				'network_active' => in_array( $file, $network_active, true ),
			);
		}

		return $list;
	}

	/**
	 * Strip HTML from a plugin/theme author string.
	 *
	 * @param mixed $value Raw author.
	 */
	private function strip_tags_text( $value ): string {
		$text = is_string( $value ) ? $value : '';
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return wp_strip_all_tags( $text );
		}
		return trim( strip_tags( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- unit bootstrap has no WordPress.
	}

	/**
	 * Platform block.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function get_platform_info(): array {
		$memory_limit = (string) ini_get( 'memory_limit' );
		$post_max     = (string) ini_get( 'post_max_size' );

		return array(
			'os'                     => PHP_OS,
			'bits'                   => PHP_INT_SIZE * 8,
			'php_memory_limit'       => $memory_limit,
			'php_max_input_vars'     => (int) ini_get( 'max_input_vars' ),
			'php_post_max_size'      => $post_max,
			'php_max_execution_time' => (int) ini_get( 'max_execution_time' ),
			'php_extensions'         => $this->get_php_extensions(),
			'is_ssl'                 => function_exists( 'is_ssl' ) ? is_ssl() : false,
			'image_support'          => $this->get_image_support(),
			'myisam_tables'          => $this->count_myisam_tables(),
			'users_count'            => $this->get_users_count(),
			'blogs_count'            => ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_blog_count' ) )
				? (int) get_blog_count()
				: 1,
		);
	}

	/**
	 * Critical PHP extensions that are loaded.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{name: string, version: string}>
	 */
	private function get_php_extensions(): array {
		$loaded = get_loaded_extensions();
		$result = array();

		foreach ( self::CRITICAL_PHP_EXTENSIONS as $ext ) {
			if ( in_array( $ext, $loaded, true ) ) {
				$ver      = phpversion( $ext );
				$result[] = array(
					'name'    => $ext,
					'version' => false !== $ver ? $ver : '',
				);
			}
		}

		return $result;
	}

	/**
	 * Image format support flags.
	 *
	 * @since 4.0.0
	 *
	 * @return array{webp: bool, avif: bool, heic: bool, jxl: bool}
	 */
	private function get_image_support(): array {
		$support = array(
			'webp' => false,
			'avif' => false,
			'heic' => false,
			'jxl'  => false,
		);

		if ( function_exists( 'gd_info' ) ) {
			$gd = gd_info();
			if ( ! empty( $gd['WebP Support'] ) ) {
				$support['webp'] = true;
			}
			if ( ! empty( $gd['AVIF Support'] ) ) {
				$support['avif'] = true;
			}
		}

		if ( class_exists( 'Imagick' ) ) {
			try {
				$formats = \Imagick::queryFormats();
				if ( in_array( 'WEBP', $formats, true ) ) {
					$support['webp'] = true;
				}
				if ( in_array( 'AVIF', $formats, true ) ) {
					$support['avif'] = true;
				}
				if ( in_array( 'HEIC', $formats, true ) ) {
					$support['heic'] = true;
				}
				if ( in_array( 'JXL', $formats, true ) ) {
					$support['jxl'] = true;
				}
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		return $support;
	}
}
