<?php
/**
 * Extracted internal helpers for Report.
 *
 * @package WenPai\ChinaYes
 */

declare(strict_types=1);

namespace WenPai\ChinaYes\Telemetry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait ReportCollectorsTrait {

	/**
	 * Count MyISAM tables in the current schema.
	 *
	 * @since 4.0.0
	 */
	private function count_myisam_tables(): int {
		global $wpdb;
		if ( ! $wpdb ) {
			return 0;
		}

		if ( ! defined( 'DB_NAME' ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-shot schema probe; engine mix is not a request-cached value.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND ENGINE = 'MyISAM'",
				DB_NAME
			)
		);

		return $count ? (int) $count : 0;
	}

	/**
	 * User total, cached in a transient for a day.
	 *
	 * @since 4.0.0
	 */
	private function get_users_count(): int {
		$count = function_exists( 'get_transient' ) ? get_transient( 'wpcy_users_count' ) : false;
		if ( false === $count ) {
			$counts = $this->count_users_once();
			$count  = isset( $counts['total_users'] ) ? (int) $counts['total_users'] : 0;
			if ( function_exists( 'set_transient' ) && defined( 'DAY_IN_SECONDS' ) ) {
				set_transient( 'wpcy_users_count', $count, DAY_IN_SECONDS );
			}
		}
		return (int) $count;
	}

	/**
	 * Run count_users() once per collect().
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>
	 */
	private function count_users_once(): array {
		if ( null === $this->user_counts ) {
			$this->user_counts = function_exists( 'count_users' ) ? count_users() : array();
		}
		return $this->user_counts;
	}

	/**
	 * Installed themes.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array<string, mixed>>
	 */
	private function get_theme_list(): array {
		$themes_data = function_exists( 'get_transient' ) ? get_transient( 'wpcy_themes_cache' ) : false;
		if ( false !== $themes_data && is_array( $themes_data ) ) {
			return $themes_data;
		}

		if ( ! function_exists( 'wp_get_themes' ) ) {
			return array();
		}

		$all_themes   = wp_get_themes();
		$active_theme = function_exists( 'get_stylesheet' ) ? get_stylesheet() : '';
		$list         = array();

		foreach ( $all_themes as $slug => $theme ) {
			$parent = $theme->parent();
			$list[] = array(
				'slug'           => $slug,
				'name'           => $theme->get( 'Name' ),
				'version'        => $theme->get( 'Version' ),
				'author'         => $this->strip_tags_text( $theme->get( 'Author' ) ),
				'is_active'      => ( $slug === $active_theme ),
				'is_child_theme' => ( false !== $parent ),
				'parent_slug'    => $parent ? $parent->get_stylesheet() : '',
				'is_block_theme' => $theme->is_block_theme(),
			);
		}

		if ( function_exists( 'set_transient' ) && defined( 'DAY_IN_SECONDS' ) ) {
			set_transient( 'wpcy_themes_cache', $list, DAY_IN_SECONDS );
		}

		return $list;
	}

	/**
	 * Installed translations, capped at 500 rows.
	 *
	 * @since 4.0.0
	 *
	 * @return list<array{type: string, slug: string, language: string, version: string}>
	 */
	private function get_translations(): array {
		if ( ! function_exists( 'wp_get_installed_translations' ) ) {
			return array();
		}

		$result = array();
		$types  = array( 'plugins', 'themes', 'core' );

		foreach ( $types as $type ) {
			$translations = wp_get_installed_translations( $type );
			foreach ( $translations as $slug => $languages ) {
				foreach ( $languages as $lang => $data ) {
					$result[] = array(
						'type'     => rtrim( $type, 's' ),
						'slug'     => $slug,
						'language' => $lang,
						'version'  => isset( $data['PO-Revision-Date'] ) ? $data['PO-Revision-Date'] : '',
					);
				}
			}
		}

		if ( count( $result ) > 500 ) {
			$result = array_slice( $result, 0, 500 );
		}

		return $result;
	}

	/**
	 * WooCommerce aggregates. Null when WooCommerce is not active.
	 *
	 * Country only in base_location. No order bodies, emails, or keys.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, mixed>|null
	 */
	private function get_woocommerce_data() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return null;
		}

		global $wpdb;
		if ( ! $wpdb ) {
			return null;
		}

		$data = array(
			'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'base_location'  => '',
			'is_ssl'         => function_exists( 'is_ssl' ) ? is_ssl() : false,
			'hpos_enabled'   => $this->is_hpos_enabled(),
			'allow_tracking' => function_exists( 'get_option' ) && get_option( 'woocommerce_allow_tracking', 'no' ) === 'yes',
		);

		if ( function_exists( 'wc_get_base_location' ) ) {
			$location              = wc_get_base_location();
			$data['base_location'] = isset( $location['country'] ) ? $location['country'] : '';
		}

		$data['products_total']   = 0;
		$data['products_by_type'] = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce product-type aggregates for the compatibility report; not a cached read path.
		$product_counts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.slug, COUNT(*) as cnt
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->term_relationships} tr ON p.ID = tr.object_id
				 INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id AND tt.taxonomy = 'product_type'
				 INNER JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
				 WHERE p.post_type = %s AND p.post_status = %s
				 GROUP BY t.slug", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from $wpdb.
				'product',
				'publish'
			)
		);

		if ( $product_counts ) {
			foreach ( $product_counts as $row ) {
				$data['products_by_type'][ $row->slug ] = (int) $row->cnt;
				$data['products_total']                += (int) $row->cnt;
			}
		}

		$data['orders_total']     = 0;
		$data['orders_by_status'] = array();

		$orders_table = $wpdb->prefix . 'wc_orders';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table existence probe before HPOS aggregate.
		if ( $data['hpos_enabled'] && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_table ) ) ) {
			$orders_table_sql = function_exists( 'esc_sql' ) ? esc_sql( $orders_table ) : $orders_table;
			// Table name is $wpdb->prefix + constant, escaped with esc_sql(); %i would need a 6.2+ header while 3.x still ships in this package (M4 raises it).
			$order_counts = $wpdb->get_results( "SELECT status, COUNT(*) AS cnt FROM {$orders_table_sql} GROUP BY status" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- HPOS order-status aggregate for the compatibility report.
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce CPT order-status aggregates for the compatibility report.
			$order_counts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_status as status, COUNT(*) as cnt
					 FROM {$wpdb->posts}
					 WHERE post_type = %s
					 GROUP BY post_status", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
					'shop_order'
				)
			);
		}

		if ( $order_counts ) {
			foreach ( $order_counts as $row ) {
				$data['orders_by_status'][ $row->status ] = (int) $row->cnt;
				$data['orders_total']                    += (int) $row->cnt;
			}
		}

		$data['gateways'] = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways ) {
			foreach ( WC()->payment_gateways->payment_gateways() as $gateway ) {
				$data['gateways'][] = array(
					'id'      => $gateway->id,
					'enabled' => 'yes' === $gateway->enabled,
				);
			}
		}

		$data['shipping_methods'] = array();
		if ( function_exists( 'WC' ) && WC()->shipping ) {
			foreach ( WC()->shipping->get_shipping_methods() as $method ) {
				$data['shipping_methods'][] = array(
					'id'      => $method->id,
					'enabled' => 'yes' === $method->enabled,
				);
			}
		}

		$data['user_roles']           = $this->get_user_role_distribution();
		$data['template_overrides']   = $this->get_wc_template_overrides();
		$data['block_cart']           = $this->page_has_block( 'woocommerce/cart', 'woocommerce_cart_page_id' );
		$data['block_checkout']       = $this->page_has_block( 'woocommerce/checkout', 'woocommerce_checkout_page_id' );
		$data['calc_taxes']           = function_exists( 'get_option' ) && get_option( 'woocommerce_calc_taxes', 'no' ) === 'yes';
		$data['coupons_enabled']      = function_exists( 'get_option' ) && get_option( 'woocommerce_enable_coupons', 'yes' ) === 'yes';
		$data['guest_checkout']       = function_exists( 'get_option' ) && get_option( 'woocommerce_enable_guest_checkout', 'yes' ) === 'yes';
		$data['shipping_zones_count'] = $this->count_shipping_zones();

		return $data;
	}

	/**
	 * Role => count, cached a day.
	 *
	 * @since 4.0.0
	 *
	 * @return array<string, int>
	 */
	private function get_user_role_distribution(): array {
		$cached = function_exists( 'get_transient' ) ? get_transient( 'wpcy_user_roles' ) : false;
		if ( false !== $cached && is_array( $cached ) ) {
			return $cached;
		}

		$user_count = $this->count_users_once();
		$roles      = array();

		if ( isset( $user_count['avail_roles'] ) && is_array( $user_count['avail_roles'] ) ) {
			foreach ( $user_count['avail_roles'] as $role => $count ) {
				if ( $count > 0 ) {
					$roles[ $role ] = (int) $count;
				}
			}
		}

		if ( function_exists( 'set_transient' ) && defined( 'DAY_IN_SECONDS' ) ) {
			set_transient( 'wpcy_user_roles', $roles, DAY_IN_SECONDS );
		}

		return $roles;
	}

	/**
	 * WooCommerce template files overridden by the active theme. Capped at 100.
	 *
	 * @since 4.0.0
	 *
	 * @return list<string>
	 */
	private function get_wc_template_overrides(): array {
		if ( ! function_exists( 'WC' ) || ! function_exists( 'get_stylesheet_directory' ) ) {
			return array();
		}

		$template_path = WC()->plugin_path() . '/templates/';
		$theme_path    = get_stylesheet_directory() . '/woocommerce/';

		if ( ! is_dir( $theme_path ) ) {
			return array();
		}

		$overrides = array();
		$iterator  = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $theme_path, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);

		foreach ( $iterator as $file ) {
			if ( $file->getExtension() !== 'php' ) {
				continue;
			}
			$relative = str_replace( $theme_path, '', $file->getPathname() );
			if ( file_exists( $template_path . $relative ) ) {
				$overrides[] = $relative;
			}
		}

		if ( count( $overrides ) > 100 ) {
			$overrides = array_slice( $overrides, 0, 100 );
		}

		return $overrides;
	}

	/**
	 * Whether a WooCommerce page uses a given block. False when has_block() is missing.
	 *
	 * @since 4.0.0
	 *
	 * @param string $block_name Block name.
	 * @param string $option_key Page id option.
	 */
	private function page_has_block( string $block_name, string $option_key ): bool {
		if ( ! function_exists( 'get_option' ) ) {
			return false;
		}
		$page_id = (int) get_option( $option_key, 0 );
		if ( $page_id < 1 ) {
			return false;
		}

		$post = function_exists( 'get_post' ) ? get_post( $page_id ) : null;
		if ( ! $post || empty( $post->post_content ) ) {
			return false;
		}

		if ( ! function_exists( 'has_block' ) ) {
			return false;
		}

		return has_block( $block_name, $post );
	}

	/**
	 * Shipping zone count.
	 *
	 * @since 4.0.0
	 */
	private function count_shipping_zones(): int {
		global $wpdb;
		if ( ! $wpdb ) {
			return 0;
		}

		$table = $wpdb->prefix . 'woocommerce_shipping_zones';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- table existence probe.
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
			return 0;
		}

		$table_sql = function_exists( 'esc_sql' ) ? esc_sql( $table ) : $table;
		$count     = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_sql}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- shipping-zone count for the compatibility report; table name from prefix + esc_sql.

		return $count ? (int) $count : 0;
	}

	/**
	 * WooCommerce HPOS flag.
	 *
	 * @since 4.0.0
	 */
	private function is_hpos_enabled(): bool {
		if ( ! class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' ) ) {
			return false;
		}
		try {
			return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		} catch ( \Throwable $e ) {
			unset( $e );
			return false;
		}
	}
}
