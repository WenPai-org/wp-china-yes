<?php
/**
 * Curated built-in CSS rules for persistent third-party promotional banners in wp-admin.
 *
 * Strictly protects WordPress core updates, security alerts, Site Health, and generic notice classes.
 * Supports per-active-plugin CSS pruning plus auto-detection of active ad-heavy plugins.
 * Zero remote rule fetching, zero per-request DB writes.
 *
 * @package WenPai\ChinaYes
 * @since   4.0.0
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Admin\NoticeControl;

use WenPai\ChinaYes\Diagnostics\ConflictDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built-in promotional banner selector registry, active-plugin detector, and safety sanitizer.
 */
final class PromoRules {

	/**
	 * WordPress generic notice tokens that must never be hidden globally.
	 *
	 * @var list<string>
	 */
	public const GENERIC_CLASSES = array(
		'notice',
		'updated',
		'error',
		'update-nag',
		'is-dismissible',
		'inline',
		'settings-error',
		'notice-error',
		'notice-warning',
		'notice-info',
		'notice-success',
	);

	/**
	 * Core / operational class or id tokens that must never be targeted.
	 *
	 * Checked against extracted CSS class/id tokens (not raw substring of plugin prefixes),
	 * so plugin-specific classes like `.wpforms-review-notice` remain valid while
	 * `.update-nag`, `#update-core`, or `.site-health-notice` are rejected.
	 *
	 * @var list<string>
	 */
	public const PROTECTED_TOKEN_PREFIXES = array(
		'update-nag',
		'update-core',
		'core-update',
		'site-health',
		'health-check',
		'wp-site-health',
		'wp-core-ui',
		'security-alert',
		'setting-error',
		'settings-error',
	);

	/**
	 * Curated built-in selectors for well-known persistent third-party promotional banners.
	 *
	 * @return list<array{id: string, plugin: string, selector: string, label: string}>
	 */
	public static function builtin_rules(): array {
		return PromoRulesCatalog::rules();
	}

	/**
	 * Collect active site/network plugin slugs (plus active theme stylesheet/template when known).
	 *
	 * @return list<string>
	 */
	public static function current_active_slugs(): array {
		$slugs = array_keys( ConflictDetector::get_active_plugin_slugs() );
		if ( function_exists( 'get_stylesheet' ) ) {
			$sheet = strtolower( trim( (string) get_stylesheet() ) );
			if ( '' !== $sheet ) {
				$slugs[] = $sheet;
			}
		}
		if ( function_exists( 'get_template' ) ) {
			$tpl = strtolower( trim( (string) get_template() ) );
			if ( '' !== $tpl ) {
				$slugs[] = $tpl;
			}
		}
		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Detect active third-party plugins that match built-in promotional banner rules.
	 *
	 * @param list<string>|null $active_slugs Optional explicit active plugin slugs (for testing).
	 * @return array{
	 *     plugins: list<array{slug: string, name: string, rule_count: int}>,
	 *     plugin_count: int,
	 *     rule_count: int
	 * }
	 */
	public static function detect_active_ad_plugins( ?array $active_slugs = null ): array {
		$slug_set = self::normalize_slug_set( null !== $active_slugs ? $active_slugs : self::current_active_slugs() );

		$counts_by_plugin = array();
		foreach ( self::builtin_rules() as $rule ) {
			$plugin_key = $rule['plugin'];
			if ( ! self::matches_plugin_key( $plugin_key, $slug_set ) ) {
				continue;
			}
			if ( ! isset( $counts_by_plugin[ $plugin_key ] ) ) {
				$counts_by_plugin[ $plugin_key ] = 0;
			}
			++$counts_by_plugin[ $plugin_key ];
		}

		$plugins    = array();
		$rule_total = 0;
		foreach ( $counts_by_plugin as $plugin_key => $count ) {
			$plugins[]   = array(
				'slug'       => $plugin_key,
				'name'       => PromoRulesCatalog::PLUGIN_NAMES[ $plugin_key ] ?? $plugin_key,
				'rule_count' => $count,
			);
			$rule_total += $count;
		}

		$result = array(
			'plugins'      => $plugins,
			'plugin_count' => count( $plugins ),
			'rule_count'   => $rule_total,
		);

		if ( null === $active_slugs && function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_active_ad_plugins', $result );
			if ( is_array( $filtered ) && isset( $filtered['plugins'] ) && is_array( $filtered['plugins'] ) ) {
				$clean_plugins = array();
				$clean_rules   = 0;
				foreach ( $filtered['plugins'] as $entry ) {
					if ( ! is_array( $entry ) ) {
						continue;
					}
					$slug = isset( $entry['slug'] ) && is_string( $entry['slug'] ) ? trim( $entry['slug'] ) : '';
					$name = isset( $entry['name'] ) && is_string( $entry['name'] ) ? trim( $entry['name'] ) : $slug;
					$rcnt = isset( $entry['rule_count'] ) && is_numeric( $entry['rule_count'] ) ? max( 1, (int) $entry['rule_count'] ) : 1;
					if ( '' === $slug ) {
						continue;
					}
					$clean_plugins[] = array(
						'slug'       => $slug,
						'name'       => $name,
						'rule_count' => $rcnt,
					);
					$clean_rules    += $rcnt;
				}
				$result = array(
					'plugins'      => $clean_plugins,
					'plugin_count' => isset( $filtered['plugin_count'] ) && is_numeric( $filtered['plugin_count'] ) ? max( 0, (int) $filtered['plugin_count'] ) : count( $clean_plugins ),
					'rule_count'   => isset( $filtered['rule_count'] ) && is_numeric( $filtered['rule_count'] ) ? max( 0, (int) $filtered['rule_count'] ) : $clean_rules,
				);
			}
		}

		return $result;
	}

	/**
	 * Build the quiet advisory copy shown when `admin.hide_promo` is OFF and ad-heavy plugins are active.
	 *
	 * @param array{plugins: list<array{slug: string, name: string, rule_count: int}>, plugin_count: int, rule_count: int} $detected Detection result.
	 * @return string
	 */
	public static function advisory_message( array $detected ): string {
		$count = $detected['plugin_count'];
		if ( $count < 1 ) {
			return '';
		}
		$names = array();
		foreach ( array_slice( $detected['plugins'], 0, 3 ) as $entry ) {
			$names[] = $entry['name'];
		}
		$joined = implode( '、', $names );
		if ( 1 === $count ) {
			$tpl = function_exists( '__' )
				/* translators: %s: active ad-heavy plugin name */
				? __( '检测到站点启用了 %s 含高频推广条的第三方插件，建议开启「后台去广告」，纯 CSS 隐藏商业横幅，不影响系统更新与安全告警。', 'wp-china-yes' )
				: '检测到站点启用了 %s 含高频推广条的第三方插件，建议开启「后台去广告」，纯 CSS 隐藏商业横幅，不影响系统更新与安全告警。';
			return sprintf( $tpl, $joined );
		}
		$tpl = function_exists( '__' )
			/* translators: 1: comma-separated plugin names, 2: active plugin count */
			? __( '检测到站点启用了 %1$s 等 %2$d 款含高频推广条的第三方插件，建议开启「后台去广告」，纯 CSS 隐藏商业横幅，不影响系统更新与安全告警。', 'wp-china-yes' )
			: '检测到站点启用了 %1$s 等 %2$d 款含高频推广条的第三方插件，建议开启「后台去广告」，纯 CSS 隐藏商业横幅，不影响系统更新与安全告警。';
		return sprintf( $tpl, $joined, $count );
	}

	/**
	 * Build the live matched summary copy shown when `admin.hide_promo` is ON and ad-heavy plugins are active.
	 *
	 * @param array{plugins: list<array{slug: string, name: string, rule_count: int}>, plugin_count: int, rule_count: int} $detected Detection result.
	 * @return string
	 */
	public static function matched_summary_message( array $detected ): string {
		if ( $detected['plugin_count'] < 1 ) {
			return '';
		}
		$tpl = function_exists( '__' )
			/* translators: 1: active plugin count, 2: matched rule count */
			? __( '已为当前站点匹配 %1$d 款第三方插件的 %2$d 条广告屏蔽规则（核心更新与安全告警始终保留）', 'wp-china-yes' )
			: '已为当前站点匹配 %1$d 款第三方插件的 %2$d 条广告屏蔽规则（核心更新与安全告警始终保留）';
		return sprintf( $tpl, $detected['plugin_count'], $detected['rule_count'] );
	}

	/**
	 * Resolve active sanitized CSS selectors (built-in rules + optional filter extensions).
	 *
	 * When `$active_slugs` is null, returns all built-in rules (preserving full compatibility).
	 * When `$active_slugs` is provided, emits only rules matching active plugins plus universal SDKs
	 * (`freemius`, `wpmudev`, `bsf`).
	 * Any plugin matching `$exempt_slugs` is skipped so its own notices remain visible.
	 *
	 * @param list<string>|null  $active_slugs Optional list of active plugin/theme slugs for CSS pruning.
	 * @param array<int, string> $exempt_slugs Optional list of exempted plugin slugs (`admin.promo_exempt_slugs`).
	 * @return list<string>
	 */
	public static function active_selectors( ?array $active_slugs = null, array $exempt_slugs = array() ): array {
		$slug_set   = null !== $active_slugs ? self::normalize_slug_set( $active_slugs ) : null;
		$exempt_set = array() !== $exempt_slugs ? self::normalize_slug_set( $exempt_slugs ) : array();
		$raw        = array();

		foreach ( self::builtin_rules() as $rule ) {
			$plugin_key = $rule['plugin'];
			if ( array() !== $exempt_set && self::matches_plugin_key( $plugin_key, $exempt_set ) ) {
				continue;
			}
			if ( null !== $slug_set ) {
				$is_universal = in_array( $plugin_key, PromoRulesCatalog::UNIVERSAL_SDK_PLUGINS, true );
				if ( ! $is_universal && ! self::matches_plugin_key( $plugin_key, $slug_set ) ) {
					continue;
				}
			}
			$raw[] = $rule['selector'];
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'wpcy_promo_banner_selectors', $raw );
			if ( is_array( $filtered ) ) {
				$raw = $filtered;
			}
		}

		$selectors = array();
		foreach ( $raw as $candidate ) {
			if ( ! is_string( $candidate ) ) {
				continue;
			}
			$clean = self::sanitize_selector( $candidate );
			if ( '' !== $clean ) {
				$selectors[] = $clean;
			}
		}

		return array_values( array_unique( $selectors ) );
	}

	/**
	 * Build a single CSS rule string hiding all active promotional selectors.
	 *
	 * @param list<string>|null  $active_slugs Optional list of active plugin/theme slugs for CSS pruning.
	 * @param array<int, string> $exempt_slugs Optional list of exempted plugin slugs.
	 */
	public static function build_css( ?array $active_slugs = null, array $exempt_slugs = array() ): string {
		$selectors = self::active_selectors( $active_slugs, $exempt_slugs );
		if ( array() === $selectors ) {
			return '';
		}

		return implode( ',', $selectors ) . '{display:none!important;}';
	}

	/**
	 * Validate and sanitize a CSS selector against injection and core-notice red lines.
	 *
	 * @param string $selector Raw CSS selector.
	 */
	public static function sanitize_selector( string $selector ): string {
		$selector = trim( $selector );
		if ( '' === $selector || strlen( $selector ) > 200 ) {
			return '';
		}

		$first = $selector[0];
		if ( '.' !== $first && '#' !== $first ) {
			return '';
		}

		// Disallow universal selector, comma chaining (must be one selector per entry), or CSS escapes/braces.
		if ( false !== strpos( $selector, '*' ) || false !== strpos( $selector, ',' ) ) {
			return '';
		}

		if ( 1 !== preg_match( '/^[A-Za-z0-9_\-.#\[\]="\'\s>+~:()]+$/', $selector ) ) {
			return '';
		}

		if ( self::is_protected_selector( $selector ) ) {
			return '';
		}

		return $selector;
	}

	/**
	 * Whether a selector targets a WordPress core update, security, Site Health, or generic notice.
	 *
	 * @param string $selector CSS selector.
	 */
	public static function is_protected_selector( string $selector ): bool {
		$normalized = strtolower( str_replace( '_', '-', $selector ) );

		$count = preg_match_all( '/[.#]([a-z0-9-]+)/', $normalized, $matches );
		if ( ! is_int( $count ) || $count < 1 ) {
			return true;
		}

		$tokens           = $matches[1];
		$has_specific_tok = false;

		foreach ( $tokens as $token ) {
			foreach ( self::PROTECTED_TOKEN_PREFIXES as $prefix ) {
				if ( $token === $prefix || 0 === strpos( $token, $prefix . '-' ) ) {
					return true;
				}
			}

			if ( 'core' === $token || 'security' === $token ) {
				return true;
			}

			if ( ! in_array( $token, self::GENERIC_CLASSES, true ) && 0 !== strpos( $token, 'notice-' ) ) {
				$has_specific_tok = true;
			}
		}

		// Reject selectors made purely of generic WordPress classes (e.g. `.notice.notice-warning`).
		return ! $has_specific_tok;
	}

	/**
	 * Normalize a list of plugin slugs or basenames into a lowercase lookup map.
	 *
	 * @param array<int, string> $slugs Raw slugs or plugin basenames.
	 * @return array<string, true>
	 */
	private static function normalize_slug_set( array $slugs ): array {
		$set = array();
		foreach ( $slugs as $raw ) {
			$item = strtolower( trim( $raw ) );
			if ( '' === $item ) {
				continue;
			}
			$slash = strpos( $item, '/' );
			$slug  = false !== $slash ? substr( $item, 0, $slash ) : basename( $item, '.php' );
			$slug  = trim( $slug );
			if ( '' !== $slug ) {
				$set[ $slug ] = true;
			}
		}
		return $set;
	}

	/**
	 * Whether a canonical rule plugin key matches any active plugin/theme slug in `$slug_set`.
	 *
	 * @param string              $plugin_key Canonical plugin key from `PromoRulesCatalog`.
	 * @param array<string, true> $slug_set   Normalized active slugs lookup map.
	 * @return bool
	 */
	private static function matches_plugin_key( string $plugin_key, array $slug_set ): bool {
		if ( isset( $slug_set[ $plugin_key ] ) ) {
			return true;
		}
		if ( isset( PromoRulesCatalog::PLUGIN_ALIASES[ $plugin_key ] ) ) {
			foreach ( PromoRulesCatalog::PLUGIN_ALIASES[ $plugin_key ] as $alias ) {
				if ( isset( $slug_set[ $alias ] ) ) {
					return true;
				}
			}
		}
		if ( isset( PromoRulesCatalog::PLUGIN_PREFIXES[ $plugin_key ] ) ) {
			foreach ( PromoRulesCatalog::PLUGIN_PREFIXES[ $plugin_key ] as $prefix ) {
				foreach ( array_keys( $slug_set ) as $active ) {
					if ( 0 === strpos( $active, $prefix ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}
}
