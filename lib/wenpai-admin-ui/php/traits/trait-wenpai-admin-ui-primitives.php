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
		 * Incremental sequence for auto-generated tip popover IDs.
		 *
		 * @var int
		 */
		private static $tip_seq = 0;

		/**
		 * Allowed icon_style values for rows, folds, and card heads (0.15.0+).
		 *
		 * @var string[]
		 */
		private static $icon_styles = array( 'tile', 'bare', 'none' );

		/**
		 * Echo an on-demand ? help popover (Plan B, 0.15.0+).
		 *
		 * @param array|string $args Tip text or arguments array.
		 */
		public static function tip( $args = array() ) {
			self::emit( self::tip_html( $args ) );
		}

		/**
		 * Return on-demand ? help popover markup (Plan B, 0.15.0+).
		 *
		 * Accepts a plain string or an associative array. Never place inside <label>
		 * or <a>; place immediately adjacent to <label> or inside a non-link title.
		 *
		 * @param array|string $args {
		 *     Tip text string or helper arguments.
		 *
		 *     @type string $text  Plain help text (escaped).
		 *     @type string $html  Rich help HTML (kses post), wins over $text.
		 *     @type string $label Accessible button label. Default 「查看说明」.
		 *     @type string $id    Optional popover element id.
		 *     @type string $class Extra classes on .wenpai-tip.
		 *     @type array  $attrs Extra attributes on .wenpai-tip.
		 * }
		 * @return string
		 */
		public static function tip_html( $args = array() ) {
			if ( is_string( $args ) ) {
				$args = array( 'text' => $args );
			}
			$args = self::args( $args, 'Wenpai_Admin_UI::tip' );
			$html = isset( $args['html'] ) && '' !== (string) $args['html'] ? self::kses( (string) $args['html'], 'post' ) : '';
			$text = isset( $args['text'] ) ? (string) $args['text'] : '';
			if ( '' === $html && '' === $text ) {
				return '';
			}
			$body  = '' !== $html ? $html : esc_html( $text );
			$label = isset( $args['label'] ) && '' !== (string) $args['label'] ? (string) $args['label'] : '查看说明';
			if ( isset( $args['id'] ) && '' !== (string) $args['id'] ) {
				$pop_id = (string) $args['id'];
			} else {
				++self::$tip_seq;
				$pop_id = 'wenpai-tip-' . self::$tip_seq;
			}
			$icon  = self::icon_svg( 'help' );
			$title = '' === $html && '' !== $text ? ' title="' . esc_attr( $text ) . '"' : '';
			$class = self::classes( array( 'wenpai-tip', self::extra_class( $args ) ) );
			return '<span class="' . esc_attr( $class ) . '" data-wenpai-tip' . self::extra_attrs( $args, array( 'data-wenpai-tip' ) ) . '>'
				. '<button type="button" class="wenpai-tip__btn" aria-expanded="false" aria-controls="' . esc_attr( $pop_id ) . '" aria-label="' . esc_attr( $label ) . '"' . $title . '>' . $icon . '</button>'
				. '<span class="wenpai-tip__pop" id="' . esc_attr( $pop_id ) . '" role="tooltip" hidden>' . $body . '</span>'
				. '</span>';
		}

		/**
		 * Render tip_html() from common 'tip' / 'tip_html' keys on any helper args.
		 *
		 * @param array  $args  Helper arguments.
		 * @param string $title Optional item title for accessible button label.
		 * @return string
		 */
		protected static function item_tip_html( array $args, $title = '' ) {
			$has_html = isset( $args['tip_html'] ) && '' !== (string) $args['tip_html'];
			$has_text = isset( $args['tip'] ) && '' !== (string) $args['tip'];
			if ( ! $has_html && ! $has_text ) {
				return '';
			}
			$tip_args = array();
			if ( $has_html ) {
				$tip_args['html'] = (string) $args['tip_html'];
			}
			if ( $has_text ) {
				$tip_args['text'] = (string) $args['tip'];
			}
			if ( '' !== $title ) {
				$tip_args['label'] = sprintf( '查看「%s」说明', $title );
			}
			if ( isset( $args['tip_id'] ) && '' !== (string) $args['tip_id'] ) {
				$tip_args['id'] = (string) $args['tip_id'];
			}
			return self::tip_html( $tip_args );
		}

		/**
		 * Resolve icon style ('bare'|'tile'|'none'|'') from helper args or active Shell.
		 *
		 * @param array  $args        Helper arguments.
		 * @param bool   $allow_shell Whether to inherit Wenpai_Admin_Shell::row_icon_style().
		 * @param string $context     Calling helper for _doing_it_wrong.
		 * @return string '' when caller did not opt in (preserves legacy tile output).
		 */
		protected static function resolve_icon_style( array $args, $allow_shell = true, $context = 'Wenpai_Admin_UI' ) {
			if ( isset( $args['icon_style'] ) && '' !== (string) $args['icon_style'] ) {
				$style = (string) $args['icon_style'];
				if ( in_array( $style, self::$icon_styles, true ) ) {
					return $style;
				}
				self::doing_it_wrong( sprintf( 'Invalid icon_style 「%s」.', $style ), $context );
				return '';
			}
			if ( $allow_shell && class_exists( 'Wenpai_Admin_Shell', false ) ) {
				return Wenpai_Admin_Shell::row_icon_style();
			}
			return '';
		}

		/**
		 * Render a leading icon according to icon_style ('bare' | 'none' | 'tile'/default).
		 *
		 * @param array  $args  Args with optional icon, icon_html, state.
		 * @param string $style Resolved icon style.
		 * @return string
		 */
		protected static function row_icon_html( array $args, $style ) {
			if ( 'none' === $style ) {
				return '';
			}
			if ( 'bare' === $style ) {
				$icon = self::icon_svg( isset( $args['icon'] ) ? $args['icon'] : '' );
				if ( isset( $args['icon_html'] ) && '' !== (string) $args['icon_html'] ) {
					$icon = self::kses( (string) $args['icon_html'], 'svg' );
				}
				if ( '' === $icon ) {
					return '';
				}
				$state = self::state( isset( $args['state'] ) ? $args['state'] : '', self::$tile_states, '', 'Wenpai_Admin_UI::tile', true );
				$cls   = self::classes( array( 'wenpai-row-ico', $state ) );
				return '<span class="' . esc_attr( $cls ) . '" aria-hidden="true">' . $icon . '</span>';
			}
			return self::tile_html(
				array(
					'icon'      => isset( $args['icon'] ) ? $args['icon'] : '',
					'state'     => isset( $args['state'] ) ? $args['state'] : '',
					'icon_html' => isset( $args['icon_html'] ) ? $args['icon_html'] : '',
				)
			);
		}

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
		 *     @type string $icon  Optional Wenpai_Admin_Icons semantic glyph (e.g. check|warn|error, 0.15.0+).
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function pill_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::pill' );
			$state = self::state( isset( $args['state'] ) ? $args['state'] : '', self::$pill_states, '', 'Wenpai_Admin_UI::pill' );
			$text  = isset( $args['text'] ) ? (string) $args['text'] : '';
			$icon  = isset( $args['icon'] ) ? self::icon_svg( (string) $args['icon'] ) : '';
			if ( '' === trim( $text ) && '' === $icon ) {
				return '';
			}
			$class = self::classes( array( 'pill', $state, self::extra_class( $args ) ) );
			return '<span class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . $icon . esc_html( $text ) . '</span>';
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
			$args      = self::args( $args, 'Wenpai_Admin_UI::notice' );
			$raw_level = 'info';
			if ( isset( $args['level'] ) && is_scalar( $args['level'] ) && '' !== trim( (string) $args['level'] ) ) {
				$raw_level = (string) $args['level'];
			} elseif ( isset( $args['tone'] ) && is_scalar( $args['tone'] ) && '' !== trim( (string) $args['tone'] ) ) {
				$raw_level = (string) $args['tone'];
			} elseif ( isset( $args['type'] ) && is_scalar( $args['type'] ) && '' !== trim( (string) $args['type'] ) ) {
				$raw_level = (string) $args['type'];
			}
			$alias_map = array(
				'success' => 'ok',
				'warning' => 'warn',
				'error'   => 'bad',
				'danger'  => 'bad',
			);
			$lower_lvl = strtolower( trim( $raw_level ) );
			$level     = isset( $alias_map[ $lower_lvl ] ) ? $alias_map[ $lower_lvl ] : $raw_level;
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
		 *     @type string $tip      Optional on-demand ? help popover text beside title (0.15.0+).
		 *     @type string $tip_html Optional on-demand ? help popover HTML (kses post).
		 *     @type string $icon     Tile or bare icon name.
		 *     @type string $state    Icon/tile state.
		 *     @type string $icon_style 'tile'|'bare'|'none' (0.15.0+). Inherits Shell row_icon_style when omitted.
		 *     @type bool   $tile     False: no tile in the head (title block only); icon,
		 *                            icon_html and state are ignored. Default true.
		 *     @type bool   $tight    .card.tight.
		 *     @type bool   $stretch  .card.wenpai-card--stretch (0.15.0+).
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
			$args       = self::args( $args, 'Wenpai_Admin_UI::card_open' );
			$tight      = ! empty( $args['tight'] );
			$stretch    = ! empty( $args['stretch'] );
			$class      = self::classes( array( 'card', $tight ? 'tight' : '', $stretch ? 'wenpai-card--stretch' : '', self::extra_class( $args ) ) );
			$html       = '<section class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			$title      = isset( $args['title'] ) ? (string) $args['title'] : '';
			$has_sub    = array_key_exists( 'sub_html', $args ) || ( isset( $args['sub'] ) && '' !== (string) $args['sub'] );
			$no_tile    = isset( $args['tile'] ) && false === $args['tile'];
			$icon_style = $no_tile ? 'none' : self::resolve_icon_style( $args, true, 'Wenpai_Admin_UI::card_open' );
			$icon       = ! $no_tile && isset( $args['icon'] ) ? (string) $args['icon'] : '';
			$icon_html  = ! $no_tile && isset( $args['icon_html'] ) ? (string) $args['icon_html'] : '';
			if ( '' === $title && ! $has_sub && '' === $icon && '' === $icon_html ) {
				return $html;
			}
			$heading = self::heading( isset( $args['heading'] ) ? $args['heading'] : 2, 'Wenpai_Admin_UI::card_open' );
			$tile    = $no_tile ? '' : self::row_icon_html(
				array(
					'icon'      => $icon,
					'state'     => isset( $args['state'] ) ? $args['state'] : '',
					'icon_html' => $icon_html,
				),
				$icon_style
			);
			$tip     = self::item_tip_html( $args, $title );
			$html   .= '<div class="card-head">' . $tile . '<div>';
			if ( '' !== $title ) {
				$html .= '<h' . $heading . ' class="card-title">' . esc_html( $title ) . $tip . '</h' . $heading . '>';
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
