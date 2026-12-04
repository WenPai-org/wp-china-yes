<?php
/**
 * Core UI primitives: tile, pill, notice, card, task, log list, confirm attrs, and wizard.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-primitives-helpers.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Primitives', false ) ) {
	/**
	 * Core UI primitives: tile, pill, notice, card, task, log list, confirm attrs, and wizard.
	 */
	trait Wenpai_Admin_UI_Primitives {
		use Wenpai_Admin_UI_Primitives_Helpers;

		/**
		 * Echo a tile.
		 *
		 * @param array $args Arguments.
		 */
		public static function tile( $args = array() ) {
			self::emit( self::tile_html( $args ) );
		}

		/**
		 * Return tile markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $state ok|warn|bad|accent|''. mute becomes ''.
		 *     @type string $icon  Wenpai_Admin_Icons name; unknown → empty tile.
		 *     @type string $icon_html Raw product SVG (kses svg), wins over $icon.
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes (id, data-*, aria-*, role, hidden).
		 * }
		 * @return string
		 */
		public static function tile_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::tile' );
			$state = self::state( isset( $args['state'] ) ? $args['state'] : '', self::$tile_states, '', 'Wenpai_Admin_UI::tile', true );
			$icon  = self::icon_svg( isset( $args['icon'] ) ? $args['icon'] : '' );
			if ( isset( $args['icon_html'] ) && '' !== (string) $args['icon_html'] ) {
				$icon = self::kses( (string) $args['icon_html'], 'svg' );
			}
			$class = self::classes( array( 'tile', $state, self::extra_class( $args ) ) );
			return '<span class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . $icon . '</span>';
		}

		/**
		 * Echo a pill.
		 *
		 * @param array $args Arguments.
		 */
		public static function pill( $args = array() ) {
			self::emit( self::pill_html( $args ) );
		}

		/**
		 * Return pill markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $text  Label.
		 *     @type string $state ok|warn|bad|mute|''.
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function pill_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::pill' );
			$state = self::state( isset( $args['state'] ) ? $args['state'] : '', self::$pill_states, '', 'Wenpai_Admin_UI::pill' );
			$text  = isset( $args['text'] ) ? (string) $args['text'] : '';
			$class = self::classes( array( 'pill', $state, self::extra_class( $args ) ) );
			return '<span class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . esc_html( $text ) . '</span>';
		}

		/**
		 * Echo a notice.
		 *
		 * @param array $args Arguments.
		 */
		public static function notice( $args = array() ) {
			self::emit( self::notice_html( $args ) );
		}

		/**
		 * Return notice markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $text      Plain text (escaped).
		 *     @type string $text_html Caller HTML (kses post).
		 *     @type string $level     info|ok|warn|bad. Default info.
		 *     @type bool   $fade      Adds data-wenpai-fade.
		 *     @type bool   $wrap      Wrap in .wenpai-notice-wrap. Default true.
		 *     @type bool   $native    For core screens outside .wenpai-app (media library):
		 *                             adds .wenpai-native (token scope) to the wrap, or to
		 *                             the .notice when wrap is false.
		 *     @type string $class     Extra classes on .notice.
		 *     @type array  $attrs     Extra attributes on .notice.
		 * }
		 * @return string
		 */
		public static function notice_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::notice' );
			$level = isset( $args['level'] ) ? (string) $args['level'] : 'info';
			if ( ! in_array( $level, self::$notice_levels, true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid notice level 「%s」.', $level ), 'Wenpai_Admin_UI::notice' );
				$level = 'info';
			}
			$inner  = array_key_exists( 'text_html', $args )
				? self::kses( (string) $args['text_html'], 'post' )
				: esc_html( isset( $args['text'] ) ? (string) $args['text'] : '' );
			$icon   = self::icon_svg( 'info' );
			$wrap   = ! array_key_exists( 'wrap', $args ) || $args['wrap'];
			$native = ! empty( $args['native'] );
			$class  = self::classes( array( 'notice', $level, $native && ! $wrap ? 'wenpai-native' : '', self::extra_class( $args ) ) );
			$role   = '';
			if ( 'bad' === $level ) {
				$role = 'alert';
			} elseif ( 'ok' === $level || 'warn' === $level ) {
				$role = 'status';
			}
			$attr = ' class="' . esc_attr( $class ) . '"';
			if ( '' !== $role ) {
				$attr .= ' role="' . esc_attr( $role ) . '"';
			}
			$skip = array( 'role' );
			if ( ! empty( $args['fade'] ) ) {
				$attr  .= ' data-wenpai-fade';
				$skip[] = 'data-wenpai-fade';
			}
			$attr .= self::extra_attrs( $args, $skip );
			$html  = '<div' . $attr . '>' . $icon . '<span>' . $inner . '</span></div>';
			if ( ! $wrap ) {
				return $html;
			}
			return '<div class="' . ( $native ? 'wenpai-native wenpai-notice-wrap' : 'wenpai-notice-wrap' ) . '">' . $html . '</div>';
		}

		/**
		 * Echo the opening card markup.
		 *
		 * @param array $args Arguments.
		 */
		public static function card_open( $args = array() ) {
			self::emit( self::card_open_html( $args ) );
		}

		/**
		 * Return the opening card markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title    Card title.
		 *     @type string $sub      Subtitle (escaped).
		 *     @type string $sub_html Subtitle HTML (kses post).
		 *     @type string $icon     Tile icon.
		 *     @type string $state    Tile state.
		 *     @type bool   $tile     False: no tile in the head (title block only); icon,
		 *                            icon_html and state are ignored. Default true.
		 *     @type bool   $tight    .card.tight.
		 *     @type int    $heading  Title level, default 2.
		 *     @type string $class    Extra classes on section.card.
		 *     @type array  $attrs    Extra attributes on section.card.
		 *     @type string $head_actions_html Right slot HTML (kses post) after the title block,
		 *                                wrapped in .head-actions (0.5.0).
		 *     @type string $head_control_html Right slot with form controls (kses control, as
		 *                                row control_html), e.g. list_bar_html(). Printed in
		 *                                div.head-actions after head_actions_html.
		 * }
		 * @return string
		 */
		public static function card_open_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::card_open' );
			$tight   = ! empty( $args['tight'] );
			$class   = self::classes( array( 'card', $tight ? 'tight' : '', self::extra_class( $args ) ) );
			$html    = '<section class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			$title   = isset( $args['title'] ) ? (string) $args['title'] : '';
			$has_sub = array_key_exists( 'sub_html', $args ) || ( isset( $args['sub'] ) && '' !== (string) $args['sub'] );
			$no_tile = isset( $args['tile'] ) && false === $args['tile'];
			$icon    = ! $no_tile && isset( $args['icon'] ) ? (string) $args['icon'] : '';
			if ( '' === $title && ! $has_sub && '' === $icon ) {
				return $html;
			}
			$heading = self::heading( isset( $args['heading'] ) ? $args['heading'] : 2, 'Wenpai_Admin_UI::card_open' );
			$tile    = $no_tile ? '' : self::tile_html(
				array(
					'icon'      => $icon,
					'state'     => isset( $args['state'] ) ? $args['state'] : '',
					'icon_html' => isset( $args['icon_html'] ) ? $args['icon_html'] : '',
				)
			);
			$html   .= '<div class="card-head">' . $tile . '<div>';
			if ( '' !== $title ) {
				$html .= '<h' . $heading . ' class="card-title">' . esc_html( $title ) . '</h' . $heading . '>';
			}
			if ( array_key_exists( 'sub_html', $args ) ) {
				$sub = self::kses( (string) $args['sub_html'], 'post' );
				if ( '' !== $sub ) {
					$html .= '<p class="card-sub">' . $sub . '</p>';
				}
			} elseif ( isset( $args['sub'] ) && '' !== (string) $args['sub'] ) {
				$html .= '<p class="card-sub">' . esc_html( (string) $args['sub'] ) . '</p>';
			}
			$html   .= '</div>';
			$has_act = isset( $args['head_actions_html'] ) && '' !== (string) $args['head_actions_html'];
			$actions = $has_act ? self::kses( (string) $args['head_actions_html'], 'post' ) : '';
			$control = isset( $args['head_control_html'] ) && '' !== (string) $args['head_control_html'] ? self::kses( (string) $args['head_control_html'], 'control' ) : '';
			if ( '' !== $control ) {
				// A form (list_bar_html) cannot sit in a span.
				$html .= '<div class="head-actions">' . $actions . $control . '</div>';
			} elseif ( $has_act ) {
				$html .= '<span class="head-actions">' . $actions . '</span>';
			}
			return $html . '</div>';
		}

		/**
		 * Close a card opened with card_open().
		 */
		public static function card_close() {
			self::emit( self::card_close_html() );
		}

		/**
		 * Return the closing card tag.
		 *
		 * @return string
		 */
		public static function card_close_html() {
			return '</section>';
		}

		/**
		 * Echo a card.
		 *
		 * @param array $args Arguments.
		 */
		public static function card( $args = array() ) {
			self::emit( self::card_html( $args ) );
		}

		/**
		 * Return a full card.
		 *
		 * The body_html arg (and a string foot) goes through kses( …, 'post' ): wp_kses
		 * post tags plus kit SVG. That list has no input, select or option, so
		 * form controls are stripped. For a card that holds a form, use
		 * card_open_html() / card_close_html() and write the form between them.
		 *
		 * @param array $args card_open() args plus body_html and foot.
		 * @return string
		 */
		public static function card_html( $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::card' );
			$html = self::card_open_html( $args );
			if ( isset( $args['body_html'] ) ) {
				$html .= self::kses( (string) $args['body_html'], 'post' );
			}
			if ( isset( $args['foot'] ) ) {
				if ( is_array( $args['foot'] ) ) {
					$html .= self::card_foot_html( $args['foot'] );
				} else {
					$html .= self::kses( (string) $args['foot'], 'post' );
				}
			}
			return $html . self::card_close_html();
		}

		/**
		 * Echo a card footer.
		 *
		 * @param array $args Arguments.
		 */
		public static function card_foot( $args = array() ) {
			self::emit( self::card_foot_html( $args ) );
		}

		/**
		 * Return card footer markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $meta         Meta text, wrapped in span.meta.
		 *     @type string $meta_html    Meta HTML (kses post), used instead of meta.
		 *     @type array  $actions      Button argument arrays. With start and meta, two or
		 *                                more buttons are wrapped in one span so they stay together.
		 *     @type string $actions_html Extra action HTML (kses post), printed as is after actions.
		 *     @type bool   $start        .card-foot.start.
		 *     @type string $class        Extra classes.
		 *     @type array  $attrs        Extra attributes.
		 * }
		 * @return string
		 */
		public static function card_foot_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::card_foot' );
			$start = ! empty( $args['start'] );
			$class = self::classes( array( 'card-foot', $start ? 'start' : '', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			if ( array_key_exists( 'meta_html', $args ) ) {
				$html .= self::kses( (string) $args['meta_html'], 'post' );
			} elseif ( isset( $args['meta'] ) && '' !== (string) $args['meta'] ) {
				$html .= '<span class="meta">' . esc_html( (string) $args['meta'] ) . '</span>';
			}
			$buttons = array();
			if ( isset( $args['actions'] ) && is_array( $args['actions'] ) ) {
				foreach ( $args['actions'] as $btn ) {
					if ( is_array( $btn ) ) {
						$buttons[] = self::button_html( $btn );
					}
				}
			}
			// .start spreads children with space-between: meta left, one action group right.
			$has_meta = array_key_exists( 'meta_html', $args ) || ( isset( $args['meta'] ) && '' !== (string) $args['meta'] );
			if ( $start && $has_meta && count( $buttons ) > 1 ) {
				$html .= '<span>' . implode( '', $buttons ) . '</span>';
			} else {
				$html .= implode( '', $buttons );
			}
			if ( isset( $args['actions_html'] ) ) {
				$html .= self::kses( (string) $args['actions_html'], 'post' );
			}
			return $html . '</div>';
		}
	}
}
