<?php
/**
 * Persistent native WordPress `文派` plugin install tab (`plugin-install.php?tab=wenpai`).
 *
 * Shared across WenPai hub plugins (`wp-china-yes`, `wp-multisite-dashboard`, etc.)
 * with single-owner deduplication via `$GLOBALS['wenpai_install_tab_owner']`.
 * Inherits 100% WordPress native `.plugin-card` markup and CSS with zero custom overrides.
 *
 * @package WenPai\PluginCore\Ecosystem
 * @since   0.4.0
 */

namespace WenPai\PluginCore\Ecosystem;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

/**
 * Registers the persistent native `文派` tab on single-site and network plugin install screens.
 */
final class InstallTab {

	const TAB_SLUG           = 'wenpai';
	const FALLBACK_ICON_BASE = 'https://api.motucloud.com/api/motu-wenpai-ecosystem/';

	/**
	 * Owner plugin slug that claimed registration.
	 *
	 * @var string
	 */
	private $owner;

	/**
	 * Optional custom catalog provider callback returning slug => array metadata.
	 *
	 * @var callable|null
	 */
	private $catalog_provider;

	/**
	 * Optional static SVG icon URL resolver callback (string $slug => string $url).
	 *
	 * @var callable|null
	 */
	private $icon_resolver;

	/**
	 * Constructor.
	 *
	 * @param string        $owner            Owning plugin slug.
	 * @param callable|null $catalog_provider Optional catalog callback.
	 * @param callable|null $icon_resolver    Optional icon URL resolver.
	 */
	public function __construct( string $owner, $catalog_provider = null, $icon_resolver = null ) {
		$this->owner            = PackageInstaller::clean_slug( $owner );
		$this->catalog_provider = is_callable( $catalog_provider ) ? $catalog_provider : null;
		$this->icon_resolver    = is_callable( $icon_resolver ) ? $icon_resolver : null;
	}

	/**
	 * Claims global ownership (if unclaimed) and attaches WordPress native install-tab hooks.
	 *
	 * @param string        $owner            Owning plugin slug (e.g. `wp-china-yes`, `wp-multisite-dashboard`).
	 * @param callable|null $catalog_provider Optional catalog provider callback.
	 * @param callable|null $icon_resolver    Optional static SVG URL resolver callback.
	 * @return self|null Active instance if claimed by this caller, null if already claimed.
	 */
	public static function boot( string $owner, $catalog_provider = null, $icon_resolver = null ) {
		if ( ! empty( $GLOBALS['wenpai_install_tab_owner'] ) ) {
			return null;
		}
		$instance = new self( $owner, $catalog_provider, $icon_resolver );
		$instance->register();
		return $instance;
	}

	/**
	 * Registers hooks on both single-site and multisite Network Admin plugin-install screens.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! empty( $GLOBALS['wenpai_install_tab_owner'] ) ) {
			return;
		}
		$GLOBALS['wenpai_install_tab_owner'] = '' !== $this->owner ? $this->owner : 'wenpai-plugin-core';

		if ( ! function_exists( 'add_filter' ) || ! function_exists( 'add_action' ) ) {
			return;
		}

		add_filter( 'install_plugins_tabs', array( $this, 'register_tab' ), 20 );
		add_filter( 'install_plugins_table_api_args_' . self::TAB_SLUG, array( $this, 'filter_table_args' ) );
		add_action( 'install_plugins_' . self::TAB_SLUG, array( $this, 'render_tab_table' ) );
		add_filter( 'plugins_api', array( $this, 'filter_plugins_api' ), 25, 3 );
		add_filter( 'plugin_install_action_links', array( $this, 'filter_action_links' ), 20, 2 );
	}

	/**
	 * Builds the native WordPress `plugin-install.php?tab=wenpai` URL.
	 *
	 * @param string $focus_slug Optional slug to focus.
	 * @param bool   $network    Whether to target Network Admin install screen.
	 * @return string
	 */
	public static function tab_url( string $focus_slug = '', bool $network = true ): string {
		$args = array( 'tab' => self::TAB_SLUG );
		if ( '' !== $focus_slug ) {
			$args['wenpai_focus'] = PackageInstaller::clean_slug( $focus_slug );
		}
		if ( $network && function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'network_admin_url' ) && function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( $args, network_admin_url( 'plugin-install.php' ) );
		}
		if ( function_exists( 'admin_url' ) && function_exists( 'add_query_arg' ) ) {
			return (string) add_query_arg( $args, admin_url( 'plugin-install.php' ) );
		}
		return 'plugin-install.php?' . http_build_query( $args );
	}

	/**
	 * Inserts the `文派` tab right after `featured` on single-site and network install screens.
	 *
	 * @param array<string, string> $tabs Existing WordPress install tabs.
	 * @return array<string, string>
	 */
	public function register_tab( array $tabs ): array {
		if ( isset( $tabs[ self::TAB_SLUG ] ) ) {
			return $tabs;
		}
		$out      = array();
		$inserted = false;
		foreach ( $tabs as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'featured' === $key ) {
				$out[ self::TAB_SLUG ] = '文派';
				$inserted              = true;
			}
		}
		if ( ! $inserted ) {
			$out[ self::TAB_SLUG ] = '文派';
		}
		return $out;
	}

	/**
	 * Instructs WP_Plugin_Install_List_Table to query our `wenpai` catalog.
	 *
	 * @param array<string, mixed>|false $args Existing API arguments.
	 * @return array<string, mixed>
	 */
	public function filter_table_args( $args ): array {
		$base             = is_array( $args ) ? $args : array();
		$base['browse']   = self::TAB_SLUG;
		$base['page']     = isset( $base['page'] ) ? max( 1, (int) $base['page'] ) : 1;
		$base['per_page'] = 30;
		return $base;
	}

	/**
	 * Renders WordPress native plugin card grid for the `文派` tab.
	 *
	 * @return void
	 */
	public function render_tab_table(): void {
		if ( function_exists( 'display_plugins_table' ) ) {
			display_plugins_table();
		}
	}

	/**
	 * Replaces disabled install buttons for catalog items without a public ZIP with an official link.
	 *
	 * @param array<int, string>   $links  Existing action links.
	 * @param array<string, mixed> $plugin Plugin card array.
	 * @return array<int, string>
	 */
	public function filter_action_links( array $links, array $plugin ): array {
		$slug    = isset( $plugin['slug'] ) ? PackageInstaller::clean_slug( (string) $plugin['slug'] ) : '';
		$catalog = $this->resolve_catalog();
		if ( '' === $slug || ! isset( $catalog[ $slug ] ) ) {
			return $links;
		}
		$download_link = isset( $plugin['download_link'] ) && is_string( $plugin['download_link'] )
			? trim( $plugin['download_link'] )
			: '';
		if ( '' !== $download_link ) {
			return $links;
		}
		$first               = isset( $links[0] ) ? (string) $links[0] : '';
		$is_disabled_install = false !== strpos( $first, 'install-now' ) && false !== strpos( $first, 'button-disabled' );
		if ( '' === trim( $first ) || $is_disabled_install ) {
			$url      = (string) ( $catalog[ $slug ]['homepage'] ?? 'https://wpcy.com' );
			$links[0] = '<a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">'
				. '获取插件<span aria-hidden="true"> ↗</span>'
				. '<span class="screen-reader-text">（在新标签页打开）</span></a>';
		}
		return $links;
	}

	/**
	 * Supplies native `plugins_api` payloads for `browse=wenpai` and unclaimed `plugin_information` modals.
	 *
	 * Runs at priority 25 and never overwrites an existing non-false `plugin_information` result
	 * (e.g. from WPBridge:10 or UpdaterClient:20).
	 *
	 * @param false|object|array<string, mixed> $result Existing result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function filter_plugins_api( $result, string $action, $args ) {
		if ( ! is_object( $args ) ) {
			return $result;
		}
		$catalog = $this->resolve_catalog();

		if ( 'query_plugins' === $action && isset( $args->browse ) && self::TAB_SLUG === (string) $args->browse ) {
			$installed_meta = self::installed_plugins_meta();
			$remote_map     = PackageInstaller::fetch_catalog_metadata( array_keys( $catalog ) );
			$plugins        = array();
			foreach ( $catalog as $slug => $item ) {
				$plugins[] = $this->to_wp_plugin_card( $slug, $item, $remote_map[ $slug ] ?? array(), $installed_meta );
			}
			$res          = new \stdClass();
			$res->info    = array(
				'page'    => 1,
				'pages'   => 1,
				'results' => count( $plugins ),
			);
			$res->plugins = $plugins;
			return $res;
		}

		if ( 'plugin_information' === $action && false === $result && ! empty( $args->slug ) ) {
			$slug = PackageInstaller::clean_slug( (string) $args->slug );
			if ( isset( $catalog[ $slug ] ) ) {
				$remote = PackageInstaller::fetch_bridge_metadata( $slug );
				return $this->to_wp_plugin_card( $slug, $catalog[ $slug ], $remote, self::installed_plugins_meta() );
			}
		}

		return $result;
	}

	/**
	 * Resolves the public WenPai plugin catalog (pure Chinese brand names, excluding `wenpai-*` internal plugins).
	 *
	 * @return array<string, array<string, string>>
	 */
	public function resolve_catalog(): array {
		$items = array();
		if ( null !== $this->catalog_provider ) {
			$provided = call_user_func( $this->catalog_provider );
			if ( is_array( $provided ) ) {
				$items = $provided;
			}
		}

		$ui_class   = 'Wenpai_Admin_UI';
		$affiliated = array( $ui_class, 'affiliated_plugins_catalog' );
		if ( empty( $items ) && class_exists( $ui_class, false ) && is_callable( $affiliated ) ) {
			$is_multisite = function_exists( 'is_multisite' ) && is_multisite();
			$ms_first     = array();
			$multisite_cb = array( $ui_class, 'multisite_plugins_catalog' );
			if ( $is_multisite && is_callable( $multisite_cb ) ) {
				foreach ( (array) call_user_func( $multisite_cb ) as $slug => $meta ) {
					$clean = PackageInstaller::clean_slug( (string) $slug );
					if ( '' === $clean || 0 === strpos( $clean, 'wenpai-' ) ) {
						continue;
					}
					$ms_first[ $clean ] = array(
						'name'     => self::strip_english_parens( (string) ( $meta['label'] ?? $clean ) ),
						'desc'     => (string) ( $meta['default_desc'] ?? '' ),
						'homepage' => (string) ( $meta['url'] ?? 'https://wpmultisite.com' ),
					);
				}
			}
			$catalog = (array) call_user_func( $affiliated );
			$regular = array();
			foreach ( $catalog as $slug => $meta ) {
				$clean = PackageInstaller::clean_slug( (string) $slug );
				if ( '' === $clean || 0 === strpos( $clean, 'wenpai-' ) ) {
					continue;
				}
				if ( isset( $meta['public_catalog'] ) && false === $meta['public_catalog'] ) {
					continue;
				}
				$entry = array(
					'name'     => self::strip_english_parens( (string) ( $meta['label'] ?? $clean ) ),
					'desc'     => (string) ( $meta['default_desc'] ?? '' ),
					'homepage' => (string) ( $meta['url'] ?? 'https://wpcy.com' ),
				);
				if ( ! empty( $meta['multisite_suite'] ) ) {
					if ( $is_multisite ) {
						$ms_first[ $clean ] = $entry;
					}
					continue;
				}
				$regular[ $clean ] = $entry;
			}
			$items = array_merge( $ms_first, $regular );
		}

		$filtered = array();
		foreach ( $items as $slug => $entry ) {
			$clean = PackageInstaller::clean_slug( (string) $slug );
			if ( '' === $clean || 0 === strpos( $clean, 'wenpai-' ) || ! is_array( $entry ) ) {
				continue;
			}
			$filtered[ $clean ] = $entry;
		}
		if ( function_exists( 'apply_filters' ) ) {
			$applied = apply_filters( 'wenpai_install_tab_catalog', $filtered, $this->owner );
			if ( is_array( $applied ) ) {
				$filtered = $applied;
			}
		}
		return $filtered;
	}

	/**
	 * Strips legacy trailing English parentheses from a catalog label.
	 *
	 * @param string $label Raw label.
	 * @return string
	 */
	public static function strip_english_parens( string $label ): string {
		$clean = preg_replace( '/（[^）]+）$/u', '', trim( $label ) );
		return is_string( $clean ) && '' !== trim( $clean ) ? trim( $clean ) : trim( $label );
	}

	/**
	 * Converts a catalog entry into the native `stdClass` structure expected by WP_Plugin_Install_List_Table.
	 *
	 * @param string                               $slug           Plugin slug.
	 * @param array<string, string>                $item           Local catalog entry.
	 * @param array<string, mixed>                 $remote         Optional remote bridge metadata.
	 * @param array<string, array<string, string>> $installed_meta Installed local plugin headers by slug.
	 * @return \stdClass
	 */
	private function to_wp_plugin_card( string $slug, array $item, array $remote, array $installed_meta ): \stdClass {
		$local        = $installed_meta[ $slug ] ?? array();
		$local_ver    = (string) ( $local['version'] ?? '' );
		$remote_ver   = (string) ( $remote['version'] ?? '' );
		$download_url = (string) ( $remote['download_link'] ?? '' );
		$version      = '' !== $download_url && '' !== $remote_ver
			? $remote_ver
			: ( '' !== $local_ver ? $local_ver : ( '' !== $remote_ver ? $remote_ver : '1.0.0' ) );

		$raw_author  = '' !== (string) ( $local['author'] ?? '' ) ? (string) $local['author'] : (string) ( $remote['author'] ?? '' );
		$raw_profile = '' !== (string) ( $local['author_uri'] ?? '' ) ? (string) $local['author_uri'] : (string) ( $remote['author_profile'] ?? '' );
		$author_name = PackageInstaller::normalize_author( $raw_author );
		$author_url  = PackageInstaller::normalize_author_profile( $author_name, $raw_profile );

		$icons = $this->resolve_icons( $slug, $remote );

		$esc_url                = function_exists( 'esc_url' ) ? esc_url( $author_url ) : htmlspecialchars( $author_url, ENT_QUOTES, 'UTF-8' );
		$esc_author             = function_exists( 'esc_html' ) ? esc_html( $author_name ) : htmlspecialchars( $author_name, ENT_QUOTES, 'UTF-8' );
		$esc_desc               = function_exists( 'esc_html' ) ? esc_html( (string) ( $item['desc'] ?? '' ) ) : htmlspecialchars( (string) ( $item['desc'] ?? '' ), ENT_QUOTES, 'UTF-8' );
		$obj                    = new \stdClass();
		$obj->name              = (string) ( $item['name'] ?? $slug );
		$obj->slug              = $slug;
		$obj->version           = $version;
		$obj->author            = '<a href="' . $esc_url . '" target="_blank" rel="noopener noreferrer">' . $esc_author . '</a>';
		$obj->author_profile    = $author_url;
		$obj->requires          = (string) ( $remote['requires'] ?? '6.4' );
		$obj->tested            = (string) ( $remote['tested'] ?? ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '6.8' ) );
		$obj->requires_php      = (string) ( $remote['requires_php'] ?? '7.4' );
		$obj->rating            = 0;
		$obj->num_ratings       = 0;
		$obj->active_installs   = 0;
		$obj->downloaded        = 0;
		$raw_updated            = isset( $remote['last_updated'] ) && is_string( $remote['last_updated'] ) ? trim( $remote['last_updated'] ) : '';
		$updated_ts             = '' !== $raw_updated ? strtotime( $raw_updated ) : false;
		$obj->last_updated      = ( false !== $updated_ts && $updated_ts > 0 ) ? $raw_updated : gmdate( 'Y-m-d H:i:s' );
		$obj->homepage          = (string) ( $item['homepage'] ?? 'https://wpcy.com' );
		$obj->short_description = (string) ( $item['desc'] ?? '' );
		$obj->download_link     = PackageInstaller::is_allowed_package_url( $download_url ) ? $download_url : '';
		$obj->icons             = $icons;
		$obj->banners           = PackageInstaller::sanitize_banners( $remote['banners'] ?? array() );
		$obj->sections          = array(
			'description' => '<p>' . $esc_desc . '</p>',
		);
		return $obj;
	}

	/**
	 * Resolves real HTTP(S) icons (static SVG via resolver first, then remote bridge icons).
	 *
	 * Never emits `data:` URIs because WordPress `esc_url()` strips them.
	 *
	 * @param string               $slug   Plugin slug.
	 * @param array<string, mixed> $remote Remote metadata.
	 * @return array<string, string>
	 */
	private function resolve_icons( string $slug, array $remote ): array {
		if ( null !== $this->icon_resolver ) {
			$url = (string) call_user_func( $this->icon_resolver, $slug );
			if ( '' !== $url && 0 !== strpos( $url, 'data:' ) ) {
				return array_fill_keys( array( 'svg', '2x', '1x', 'default' ), $url );
			}
		}
		if ( isset( $remote['icons'] ) && is_array( $remote['icons'] ) && ! empty( $remote['icons'] ) ) {
			$clean = array();
			foreach ( $remote['icons'] as $k => $v ) {
				if ( is_string( $v ) && '' !== $v && 0 !== strpos( $v, 'data:' ) ) {
					$clean[ (string) $k ] = $v;
				}
			}
			if ( ! empty( $clean ) ) {
				if ( ! isset( $clean['default'] ) ) {
					$first            = reset( $clean );
					$clean['default'] = $clean['svg'] ?? $clean['2x'] ?? $clean['1x'] ?? ( is_string( $first ) ? $first : '' );
				}
				return $clean;
			}
		}
		return array_fill_keys( array( 'svg', '2x', '1x', 'default' ), self::fallback_icon_url( $slug ) );
	}

	/**
	 * Maps known WenPai ecosystem slugs to verified HTTPS brand icons, defaulting to `wenpai-rounded.svg`.
	 *
	 * @param string $slug Plugin slug.
	 * @return string
	 */
	private static function fallback_icon_url( string $slug ): string {
		$map   = array(
			'wp-china-yes'        => 'wpcy',
			'bisheng'             => 'bisheng',
			'wpmind'              => 'wpmind',
			'wpbee'               => 'wpbee',
			'wpbridge'            => 'wpbridge',
			'wpfonts'             => 'windfonts',
			'wpphoto'             => 'motucloud',
			'wpavatar'            => 'cravatar',
			'feimail-smtp'        => 'feimail',
			'cyberforums-connect' => 'cyberforums',
			'wp-domain-mapping'   => 'wpmultisite',
		);
		$brand = $map[ $slug ] ?? ( ( 0 === strpos( $slug, 'wpmultisite' ) || 0 === strpos( $slug, 'wp-multisite' ) ) ? 'wpmultisite' : 'wenpai' );
		return self::FALLBACK_ICON_BASE . $brand . '-rounded.svg';
	}

	/**
	 * Reads installed plugin versions and authors from local WordPress plugin headers.
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function installed_plugins_meta(): array {
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			return array();
		}
		$out = array();
		foreach ( get_plugins() as $file => $hdr ) {
			$dir = dirname( (string) $file );
			if ( '' === $dir || '.' === $dir ) {
				continue;
			}
			$out[ PackageInstaller::clean_slug( $dir ) ] = array(
				'version'    => isset( $hdr['Version'] ) ? (string) $hdr['Version'] : '',
				'author'     => isset( $hdr['AuthorName'] ) && '' !== (string) $hdr['AuthorName']
					? (string) $hdr['AuthorName']
					: ( isset( $hdr['Author'] ) ? (string) $hdr['Author'] : '' ),
				'author_uri' => isset( $hdr['AuthorURI'] ) ? (string) $hdr['AuthorURI'] : '',
			);
		}
		return $out;
	}
}
