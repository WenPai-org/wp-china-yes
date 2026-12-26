<?php
/**
 * Shell feedback URL builder, runtime summary, and white-label URL resolver.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Shell_Feedback', false ) ) {
	/**
	 * Shell feedback URL builder, runtime summary, and white-label URL resolver.
	 */
	trait Wenpai_Admin_Shell_Feedback {

		/**
		 * Build a standard prefilled Cyberforums feedback URL with a sanitized runtime summary.
		 *
		 * Only includes non-sensitive environment facts (plugin name/version, WordPress version,
		 * PHP major.minor.release, multisite boolean) plus optional caller-provided extra_context.
		 * Never collects site domain, IP, email, keys, or user PII.
		 *
		 * In white-label mode (explicit whitelabel flag, WPCY_WHITELABEL* constants, or
		 * wenpai_plugin_display filter), returns '' when no custom base_url or feedback_url
		 * override is supplied so default meta.cyberforums.com links are never exposed.
		 *
		 * @param array $args {
		 *     Feedback URL arguments.
		 *
		 *     @type int          $category_id    Cyberforums category ID. Default 2 (文派开源).
		 *     @type array|string $tags           Topic tag(s). Default array( 'bug' ).
		 *     @type string       $plugin_name    Optional plugin display name.
		 *     @type string       $plugin_version Optional plugin version string.
		 *     @type string       $title          Optional prefilled topic title.
		 *     @type string|array $extra_context  Optional extra non-sensitive context appended to body.
		 *     @type string       $base_url       Optional endpoint base URL (defaults to
		 *                                        https://meta.cyberforums.com/new-topic; white-label overridable).
		 *     @type string       $feedback_url   Optional explicit full custom feedback URL override.
		 *     @type string       $slug           Optional plugin slug for wenpai_plugin_display filter.
		 *     @type bool         $whitelabel     Optional explicit white-label flag.
		 * }
		 * @return string Escaped http(s) URL via esc_url(), or '' when suppressed/invalid.
		 */
		public static function feedback_url( $args = array() ) {
			if ( ! is_array( $args ) ) {
				$args = array();
			}
			$raw = self::build_feedback_url_raw( $args );
			return '' === $raw ? '' : esc_url( $raw, array( 'http', 'https' ) );
		}

		/**
		 * Resolve an optional feedback slot (URL string or feedback_url() config array) with white-label protection.
		 *
		 * Internal helper shared by Wenpai_Admin_Shell::close() and Wenpai_Admin_UI::help_html().
		 * Returns a raw validated http(s) URL so the caller escapes it once with esc_url().
		 *
		 * @param string|array $feedback URL string or feedback_url() args (plus optional 'label').
		 * @param array        $context  Optional surrounding shell/help args (slug, whitelabel, feedback_label, feedback_url).
		 * @return array{url: string, label: string}
		 */
		public static function resolve_feedback( $feedback, $context = array() ) {
			$empty   = array(
				'url'   => '',
				'label' => '',
			);
			$context = is_array( $context ) ? $context : array();
			$default = isset( $context['feedback_label'] ) && '' !== trim( (string) $context['feedback_label'] )
				? trim( (string) $context['feedback_label'] )
				: '反馈';

			if ( is_string( $feedback ) ) {
				$url = self::sanitize_http_url( $feedback );
				if ( '' === $url ) {
					return $empty;
				}
				if ( self::is_default_feedback_host( $url ) ) {
					$wl = self::whitelabel_state( $context );
					if ( $wl['active'] ) {
						$override = self::resolve_whitelabel_override_url( $context, $wl );
						if ( '' === $override ) {
							return $empty;
						}
						$url = $override;
					}
				}
				return array(
					'url'   => $url,
					'label' => $default,
				);
			}

			if ( ! is_array( $feedback ) || array() === $feedback ) {
				return $empty;
			}

			$cfg = $feedback;
			if ( ! isset( $cfg['slug'] ) && isset( $context['slug'] ) ) {
				$cfg['slug'] = $context['slug'];
			}
			if ( ! isset( $cfg['whitelabel'] ) && isset( $context['whitelabel'] ) ) {
				$cfg['whitelabel'] = $context['whitelabel'];
			}
			$url = self::build_feedback_url_raw( $cfg, $context );
			if ( '' === $url ) {
				return $empty;
			}
			$label = isset( $feedback['label'] ) && '' !== trim( (string) $feedback['label'] )
				? trim( (string) $feedback['label'] )
				: $default;

			return array(
				'url'   => $url,
				'label' => $label,
			);
		}

		/**
		 * Build a raw (non-HTML-entity-escaped) prefilled feedback URL.
		 *
		 * @param array $args    feedback_url() args.
		 * @param array $context Optional caller context for white-label fallback.
		 * @return string Raw http(s) URL, or '' when suppressed/invalid.
		 */
		private static function build_feedback_url_raw( array $args, array $context = array() ) {
			$wl = self::whitelabel_state( $args );

			$has_explicit = isset( $args['feedback_url'] ) && is_string( $args['feedback_url'] ) && '' !== trim( $args['feedback_url'] );
			if ( $has_explicit ) {
				$explicit = self::sanitize_http_url( $args['feedback_url'] );
				if ( '' === $explicit ) {
					return '';
				}
				if ( $wl['active'] && self::is_default_feedback_host( $explicit ) ) {
					return self::resolve_whitelabel_override_url( $context, $wl );
				}
				return $explicit;
			}

			$has_custom_base = isset( $args['base_url'] ) && is_string( $args['base_url'] ) && '' !== trim( $args['base_url'] );
			$base_url        = $has_custom_base
				? self::sanitize_http_url( $args['base_url'] )
				: self::DEFAULT_FEEDBACK_BASE_URL;
			if ( '' === $base_url ) {
				return '';
			}

			if ( $wl['active'] && self::is_default_feedback_host( $base_url ) ) {
				return self::resolve_whitelabel_override_url( $context, $wl );
			}

			$category_id = self::DEFAULT_FEEDBACK_CATEGORY_ID;
			if ( isset( $args['category_id'] ) && is_numeric( $args['category_id'] ) && 0 < (int) $args['category_id'] ) {
				$category_id = (int) $args['category_id'];
			}

			$query = array(
				'category_id' => (string) $category_id,
			);

			$tags = self::normalize_feedback_tags( $args );
			if ( '' !== $tags ) {
				$query['tags'] = $tags;
			}

			if ( isset( $args['title'] ) && is_scalar( $args['title'] ) ) {
				$title = self::clean_single_line( (string) $args['title'] );
				if ( '' !== $title ) {
					$query['title'] = $title;
				}
			}

			$query['body'] = self::build_feedback_body( $args );

			$pairs = array();
			foreach ( $query as $key => $value ) {
				$pairs[] = rawurlencode( $key ) . '=' . rawurlencode( $value );
			}
			$sep = false === strpos( $base_url, '?' ) ? '?' : '&';
			return $base_url . $sep . implode( '&', $pairs );
		}

		/**
		 * Normalize feedback tags into a comma-separated string.
		 *
		 * @param array $args feedback_url() args.
		 * @return string
		 */
		private static function normalize_feedback_tags( array $args ) {
			if ( ! array_key_exists( 'tags', $args ) || null === $args['tags'] ) {
				return 'bug';
			}
			$raw = $args['tags'];
			if ( is_string( $raw ) ) {
				$raw = explode( ',', $raw );
			} elseif ( ! is_array( $raw ) ) {
				return '';
			}
			$clean = array();
			foreach ( $raw as $tag ) {
				if ( ! is_scalar( $tag ) ) {
					continue;
				}
				$tag = self::clean_single_line( (string) $tag );
				if ( '' !== $tag ) {
					$clean[] = $tag;
				}
			}
			return implode( ',', array_values( array_unique( $clean ) ) );
		}

		/**
		 * Build sanitized runtime environment body text (zero PII / domain / IP / keys).
		 *
		 * @param array $args feedback_url() args.
		 * @return string
		 */
		private static function build_feedback_body( array $args ) {
			$plugin_name    = isset( $args['plugin_name'] ) && is_scalar( $args['plugin_name'] )
				? self::clean_single_line( (string) $args['plugin_name'] )
				: '';
			$plugin_version = isset( $args['plugin_version'] ) && is_scalar( $args['plugin_version'] )
				? self::clean_single_line( (string) $args['plugin_version'] )
				: '';

			$env_lines = array();
			$plugin    = trim( $plugin_name . ( '' !== $plugin_version ? ' ' . $plugin_version : '' ) );
			if ( '' !== $plugin ) {
				$env_lines[] = '- 插件：' . $plugin;
			}
			$env_lines[] = '- WordPress：' . self::safe_wp_version();
			$env_lines[] = '- PHP：' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
			$multisite   = function_exists( 'is_multisite' ) && is_multisite();
			$env_lines[] = '- 多站点：' . ( $multisite ? '是' : '否' );

			$body = "### 运行环境\n" . implode( "\n", $env_lines );

			$extra = self::normalize_extra_context( isset( $args['extra_context'] ) ? $args['extra_context'] : '' );
			if ( '' !== $extra ) {
				$body .= "\n\n### 补充信息\n" . $extra;
			}
			return $body;
		}

		/**
		 * Format optional extra_context (string or array) safely as plain text.
		 *
		 * @param mixed $extra Caller-provided context.
		 * @return string
		 */
		private static function normalize_extra_context( $extra ) {
			if ( is_string( $extra ) ) {
				$text = str_replace( array( "\r\n", "\r" ), "\n", $extra );
				$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
				return trim( (string) $text );
			}
			if ( ! is_array( $extra ) ) {
				return '';
			}
			$lines = array();
			foreach ( $extra as $key => $val ) {
				if ( ! is_scalar( $val ) ) {
					continue;
				}
				$clean_val = self::clean_single_line( (string) $val );
				if ( '' === $clean_val ) {
					continue;
				}
				if ( is_string( $key ) && '' !== trim( $key ) ) {
					$lines[] = '- ' . self::clean_single_line( $key ) . '：' . $clean_val;
				} else {
					$lines[] = '- ' . $clean_val;
				}
			}
			return implode( "\n", $lines );
		}

		/**
		 * Sanitized WordPress version string without reading site metadata.
		 *
		 * @return string
		 */
		private static function safe_wp_version() {
			global $wp_version;
			$ver = '';
			if ( isset( $wp_version ) && is_string( $wp_version ) ) {
				$ver = $wp_version;
			} elseif ( function_exists( 'get_bloginfo' ) ) {
				$ver = (string) get_bloginfo( 'version' );
			}
			$ver = (string) preg_replace( '/[^0-9A-Za-z._-]/', '', trim( $ver ) );
			return '' !== $ver ? $ver : 'unknown';
		}

		/**
		 * Detect active white-label state and any configured custom feedback URL override.
		 *
		 * @param array $args Args that may include 'whitelabel' and 'slug'.
		 * @return array{active: bool, override_url: string}
		 */
		private static function whitelabel_state( array $args ) {
			$active       = ! empty( $args['whitelabel'] );
			$hide_links   = false;
			$override_url = '';

			if ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) ) {
				$active = true;
			}
			if ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) ) {
				$active     = true;
				$hide_links = true;
			}
			if ( defined( 'WPCY_WHITELABEL_FEEDBACK_URL' ) && is_scalar( constant( 'WPCY_WHITELABEL_FEEDBACK_URL' ) ) ) {
				$const_url = trim( (string) constant( 'WPCY_WHITELABEL_FEEDBACK_URL' ) );
				if ( '' !== $const_url ) {
					$override_url = $const_url;
				}
			}

			if ( function_exists( 'apply_filters' ) ) {
				$slug        = isset( $args['slug'] ) && is_string( $args['slug'] ) ? sanitize_key( $args['slug'] ) : '';
				$wl_defaults = array(
					'active'       => $active,
					'hide_links'   => $hide_links,
					'feedback_url' => $override_url,
				);
				$wl_config   = apply_filters( 'wenpai_admin_ui_whitelabel_config', $wl_defaults, $slug, $args );
				if ( is_array( $wl_config ) ) {
					if ( array_key_exists( 'active', $wl_config ) ) {
						$active = (bool) $wl_config['active'];
					}
					if ( ! empty( $wl_config['enabled'] ) ) {
						$active = true;
					}
					if ( ! empty( $wl_config['hide_links'] ) ) {
						$active = true;
					}
					if ( isset( $wl_config['feedback_url'] ) && is_string( $wl_config['feedback_url'] ) ) {
						$filter_url = trim( $wl_config['feedback_url'] );
						if ( '' !== $filter_url ) {
							$override_url = $filter_url;
						}
					}
				}

				$defaults = array(
					'brand'         => '',
					'brand_name'    => '',
					'plugin_name'   => '',
					'help_url'      => '',
					'feedback_url'  => '',
					'docs_url'      => '',
					'news_feed_url' => '',
					'whitelabel'    => false,
					'hide_links'    => false,
				);
				$display  = apply_filters( 'wenpai_plugin_display', $defaults, $slug ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide display contract defined in docs/design/wenpai-admin-ui/display-names.md.
				if ( is_array( $display ) ) {
					if ( ! empty( $display['whitelabel'] ) || ! empty( $display['hide_links'] ) ) {
						$active = true;
					}
					if ( isset( $display['brand_name'] ) && is_string( $display['brand_name'] ) && '' !== trim( $display['brand_name'] ) ) {
						$active = true;
					}
					if ( isset( $display['feedback_url'] ) && is_string( $display['feedback_url'] ) && '' !== trim( $display['feedback_url'] ) ) {
						$display_feedback_url = trim( $display['feedback_url'] );
						if ( ! self::is_default_feedback_host( $display_feedback_url ) ) {
							$active = true;
							if ( '' === $override_url ) {
								$override_url = $display_feedback_url;
							}
						}
					}
				}
			}

			return array(
				'active'       => $active,
				'override_url' => $override_url,
			);
		}

		/**
		 * Resolve a non-default custom feedback URL when white-label mode is active.
		 *
		 * @param array $context Caller context that may include 'feedback_url'.
		 * @param array $wl      Result from whitelabel_state().
		 * @return string Validated non-default http(s) URL, or ''.
		 */
		private static function resolve_whitelabel_override_url( array $context, array $wl ) {
			$candidates = array();
			if ( isset( $context['feedback_url'] ) && is_string( $context['feedback_url'] ) ) {
				$candidates[] = $context['feedback_url'];
			}
			if ( isset( $wl['override_url'] ) && is_string( $wl['override_url'] ) ) {
				$candidates[] = $wl['override_url'];
			}
			foreach ( $candidates as $candidate ) {
				$clean = self::sanitize_http_url( $candidate );
				if ( '' !== $clean && ! self::is_default_feedback_host( $clean ) ) {
					return $clean;
				}
			}
			return '';
		}

		/**
		 * Validate and normalize an http(s) URL string.
		 *
		 * @param string $url Raw URL.
		 * @return string Clean URL or ''.
		 */
		private static function sanitize_http_url( $url ) {
			$url = trim( (string) $url );
			if ( '' === $url || ! preg_match( '#^https?://[^/\s]+#i', $url ) ) {
				return '';
			}
			if ( function_exists( 'esc_url_raw' ) ) {
				$url = esc_url_raw( $url, array( 'http', 'https' ) );
			}
			return preg_match( '#^https?://[^/\s]+#i', $url ) ? $url : '';
		}

		/**
		 * Whether a URL points to the default WenPai Cyberforums host.
		 *
		 * @param string $url URL to inspect.
		 * @return bool
		 */
		/**
		 * Whether a URL belongs to an official WenPai / partner ecosystem host (hidden under white-label).
		 *
		 * @since 0.19.0
		 *
		 * @param string $url Candidate URL.
		 * @return bool
		 */
		private static function is_official_ecosystem_url( $url ) {
			$raw = trim( (string) $url );
			if ( '' === $raw || ! preg_match( '#^https?://([^/:]+)#i', $raw, $m ) ) {
				return false;
			}
			$host  = strtolower( (string) $m[1] );
			$hosts = array(
				'wpcy.com',
				'wenpai.org',
				'wenpai.net',
				'wenpai.cn',
				'weixiaoduo.com',
				'motucloud.com',
				'windfonts.com',
				'cravatar.com',
				'wpbee.com',
				'wpmultisite.com',
				'feimail.com',
				'cyberforums.com',
			);
			foreach ( $hosts as $domain ) {
				if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Whether a URL points to the default Cyberforums feedback host.
		 *
		 * @param string $url Candidate URL.
		 * @return bool
		 */
		private static function is_default_feedback_host( $url ) {
			if ( ! preg_match( '~^https?://(?:[^@/?#]+@)?(\[[^\]]+\]|[^/:?#]+)~i', (string) $url, $m ) ) {
				return false;
			}
			$host = strtolower( rtrim( $m[1], '.' ) );
			return 'meta.cyberforums.com' === $host || '.meta.cyberforums.com' === substr( $host, -21 );
		}

		/**
		 * Strip control characters and collapse newlines for single-line text.
		 *
		 * @param string $value Input string.
		 * @return string
		 */
		private static function clean_single_line( $value ) {
			$value = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $value );
			return trim( (string) $value );
		}

		/**
		 * Resolve optional control-mode state for Shell::open() without loading UI unless active.
		 *
		 * @param array  $args open() args.
		 * @param string $slug Product slug.
		 * @return array
		 */
		private static function resolve_shell_control_state( array $args, $slug ) {
			$opt = array_key_exists( 'control_mode', $args ) ? $args['control_mode'] : 'auto';
			if ( false === $opt ) {
				return array();
			}
			$has_override = is_array( $opt );
			$filtered     = ! $has_override && function_exists( 'apply_filters' )
				? apply_filters( 'wenpai_agent_control_state', null, $slug ) // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared suite-wide control-plane state hook defined in ARCH-STD-2026-13.
				: null;
			$has_signal   = $has_override
				|| is_array( $filtered )
				|| class_exists( 'WenPai\\PluginCore\\ControlPlane\\AgentControlState', false )
				|| defined( 'WENPAI_CONTROL_MODE' );
			if ( ! $has_signal ) {
				return array();
			}
			$ui_file = dirname( __DIR__ ) . '/class-wenpai-admin-ui.php';
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) && is_readable( $ui_file ) ) {
				require_once $ui_file;
			}
			if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'resolve_control_mode_state' ) ) {
				return array();
			}
			return Wenpai_Admin_UI::resolve_control_mode_state( $slug, $has_override ? $opt : array() );
		}
	}
}
