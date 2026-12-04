<?php
/**
 * Dashboard widget, quick edit box, and plugin action link UI helpers.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Widgets_Helpers', false ) ) {
	/**
	 * Dashboard widget, quick edit box, and plugin action link UI helpers.
	 */
	trait Wenpai_Admin_UI_Widgets_Helpers {

		/**
		 * Register a wp-admin dashboard widget (0.8).
		 *
		 * Wraps wp_add_dashboard_widget() on wp_dashboard_setup. The product's
		 * $callback prints the body; call dashboard_widget_html() inside it for
		 * the .wenpai-dash card. Repeated calls with the same $id are ignored
		 * (idempotent). Multisite: wp_dashboard_setup does not fire on the
		 * network dashboard (wp_network_dashboard_setup); products needing a
		 * network-admin widget hook that action themselves.
		 *
		 * @param string          $id       Widget id.
		 * @param string          $title    Widget title.
		 * @param callable        $callback Render callback.
		 * @param callable|string $args     Passed as wp_add_dashboard_widget()'s
		 *                                  fourth argument (control callback / args).
		 */
		public static function dashboard_widget( $id, $title, $callback, $args = array() ) {
			$id = (string) $id;
			if ( '' === $id ) {
				self::doing_it_wrong( 'dashboard_widget needs an id.', 'Wenpai_Admin_UI::dashboard_widget' );
				return;
			}
			if ( ! is_callable( $callback ) ) {
				self::doing_it_wrong( 'dashboard_widget callback must be callable.', 'Wenpai_Admin_UI::dashboard_widget' );
				return;
			}
			if ( isset( self::$dashboard_widgets[ $id ] ) ) {
				return;
			}
			self::$dashboard_widgets[ $id ] = true;
			add_action(
				'wp_dashboard_setup',
				function () use ( $id, $title, $callback, $args ) {
					if ( function_exists( 'wp_add_dashboard_widget' ) ) {
						wp_add_dashboard_widget( $id, $title, $callback, $args );
					}
				}
			);
		}

		/**
		 * Return dashboard widget body markup (.wenpai-dash card, 0.8).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title     Card title (h3 in .wenpai-dash__head).
		 *     @type string $desc      Description (.wenpai-dash__desc).
		 *     @type string $desc_html Description HTML (kses post), wins over desc.
		 *     @type array  $stats     array of array( 'num'|'value', 'label' ) →
		 *                             .wenpai-dash__stats > .wenpai-dash__stat (.n + .label).
		 *     @type string $body_html Body HTML (kses post).
		 *     @type string $class     Extra classes on .wenpai-dash.
		 *     @type array  $attrs     Extra attributes on .wenpai-dash.
		 * }
		 * @return string
		 */
		public static function dashboard_widget_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::dashboard_widget' );
			$title = isset( $args['title'] ) ? (string) $args['title'] : '';
			$desc  = '';
			if ( isset( $args['desc_html'] ) && '' !== (string) $args['desc_html'] ) {
				$desc = '<p class="wenpai-dash__desc">' . self::kses( (string) $args['desc_html'], 'post' ) . '</p>';
			} elseif ( isset( $args['desc'] ) && '' !== (string) $args['desc'] ) {
				$desc = '<p class="wenpai-dash__desc">' . esc_html( (string) $args['desc'] ) . '</p>';
			}
			$html = '<div class="' . esc_attr( self::classes( array( 'wenpai-native', 'wenpai-dash', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>';
			if ( '' !== $title || '' !== $desc ) {
				$html .= '<div class="wenpai-dash__head">';
				if ( '' !== $title ) {
					$html .= '<h3 class="wenpai-dash__title">' . esc_html( $title ) . '</h3>';
				}
				$html .= $desc . '</div>';
			}
			$stats = isset( $args['stats'] ) && is_array( $args['stats'] ) ? $args['stats'] : array();
			if ( array() !== $stats ) {
				$html .= '<div class="wenpai-dash__stats">';
				foreach ( $stats as $stat ) {
					if ( ! is_array( $stat ) ) {
						continue;
					}
					$kv    = self::item_kv( $stat, array( 'num', 'label' ) );
					$num   = '' !== (string) $kv['num'] ? $kv['num'] : ( isset( $stat['value'] ) ? $stat['value'] : ( isset( $stat[0] ) ? $stat[0] : '' ) );
					$lab   = '' !== (string) $kv['label'] ? $kv['label'] : ( isset( $stat['label'] ) ? $stat['label'] : ( isset( $stat[1] ) ? $stat[1] : '' ) );
					$html .= '<div class="wenpai-dash__stat"><span class="n">' . esc_html( (string) $num ) . '</span><span class="label">' . esc_html( (string) $lab ) . '</span></div>';
				}
				$html .= '</div>';
			}
			if ( isset( $args['body_html'] ) ) {
				$html .= self::kses( (string) $args['body_html'], 'post' );
			}
			return $html . '</div>';
		}

		/**
		 * Echo a quick-edit fieldset for WP inline edit (0.8).
		 *
		 * @param array $args Arguments.
		 */
		public static function quick_edit_box( $args = array() ) {
			self::emit( self::quick_edit_box_html( $args ) );
		}

		/**
		 * Return quick-edit fieldset markup.
		 *
		 * Hook usage: add_action( 'quick_edit_custom_box', … ) prints this inside
		 * the column div; WP core inlineEditPost shows/hides it. Populating the
		 * controls on row open is the product's job.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $legend Fieldset legend (.inline-edit-heading).
		 *     @type array  $fields array of array( 'name', 'label', 'control_html' ).
		 *                           control_html is kses 'control' (form controls kept).
		 *                           name lands on the row as data-name for product JS.
		 * }
		 * @return string
		 */
		public static function quick_edit_box_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::quick_edit_box' );
			$legend = isset( $args['legend'] ) ? (string) $args['legend'] : '';
			$fields = isset( $args['fields'] ) && is_array( $args['fields'] ) ? $args['fields'] : array();
			$html   = '<fieldset class="wenpai-native inline-edit-col-inline wenpai-qe"><legend class="inline-edit-heading">' . esc_html( $legend ) . '</legend>';
			foreach ( $fields as $field ) {
				if ( ! is_array( $field ) ) {
					continue;
				}
				$kv    = self::item_kv( $field, array( 'name', 'label', 'control_html' ) );
				$ctl   = isset( $field['control_html'] ) ? self::kses( (string) $field['control_html'], 'control' ) : '';
				$html .= '<div class="wenpai-qe__row" data-name="' . esc_attr( (string) $kv['name'] ) . '"><label>' . esc_html( (string) $kv['label'] ) . '</label>' . $ctl . '</div>';
			}
			return $html . '</fieldset>';
		}

		/**
		 * Echo plugins.php-style inline action links (0.8).
		 *
		 * @param array $items Items array; see action_links_html().
		 */
		public static function action_links( $items ) {
			self::emit( self::action_links_html( $items ) );
		}

		/**
		 * Return inline action links joined by ' | ' (plugins.php row convention).
		 *
		 * Items whose capability the current user lacks are skipped silently.
		 *
		 * @param array $items array of array( 'label', 'href', 'capability'?, 'current'? ).
		 *                     capability empty → no check; current → aria-current="page".
		 * @return string
		 */
		public static function action_links_html( $items ) {
			if ( ! is_array( $items ) ) {
				self::doing_it_wrong( 'action_links needs an items array.', 'Wenpai_Admin_UI::action_links' );
				return '';
			}
			$links = array();
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$kv = self::item_kv( $item, array( 'label', 'href', 'capability', 'current' ) );
				if ( '' !== (string) $kv['capability'] && function_exists( 'current_user_can' ) && ! current_user_can( (string) $kv['capability'] ) ) {
					continue;
				}
				$href = (string) $kv['href'];
				if ( '' === $href ) {
					continue;
				}
				$link = '<a href="' . esc_url( $href ) . '"';
				if ( ! empty( $kv['current'] ) ) {
					$link .= ' aria-current="page"';
				}
				$link   .= '>' . esc_html( (string) $kv['label'] ) . '</a>';
				$links[] = $link;
			}
			return implode( ' | ', $links );
		}
	}
}
