<?php
/**
 * Copy button, code blocks, status list, license card, dashboard widget, quick edit, and action links.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-widgets-helpers.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Widgets', false ) ) {
	/**
	 * Copy button, code blocks, status list, license card, dashboard widget, quick edit, and action links.
	 */
	trait Wenpai_Admin_UI_Widgets {
		use Wenpai_Admin_UI_Widgets_Helpers;

		/**
		 * Echo a copy-to-clipboard button (0.8).
		 *
		 * @param array $args Arguments.
		 */
		public static function copy_button( $args = array() ) {
			self::emit( self::copy_button_html( $args ) );
		}

		/**
		 * Return copy button markup. Kit JS handles the click: it writes
		 * data-wenpai-copy-text verbatim, or reads textContent/value from the
		 * data-wenpai-copy-target selector. A target starting with "self:"
		 * resolves inside the closest .wenpai-code ancestor (code_block uses
		 * "self:code").
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $text       Literal text to copy (data-wenpai-copy-text).
		 *     @type string $target     CSS selector to copy from (data-wenpai-copy-target).
		 *                              text and target together → doing_it_wrong, text wins.
		 *     @type string $label      Button text and data-label. Default 「复制」.
		 *     @type string $done_label data-done-label while .is-done. Default 「已复制」.
		 *     @type string $variant    primary|secondary|ghost|danger|'' (default secondary), or
		 *                              text: a token chip (no .btn) whose label defaults to
		 *                              $text, plus a screen-reader hint (strings copy_hint).
		 *     @type array  $strings    Optional copy_hint override.
		 *     @type string $class      Extra classes.
		 *     @type array  $attrs      Extra attributes.
		 * }
		 * @return string
		 */
		public static function copy_button_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::copy_button' );
			$text   = isset( $args['text'] ) ? (string) $args['text'] : '';
			$target = isset( $args['target'] ) ? trim( (string) $args['target'] ) : '';
			if ( '' !== $text && '' !== $target ) {
				self::doing_it_wrong( 'copy_button text and target cannot be combined; text wins.', 'Wenpai_Admin_UI::copy_button' );
				$target = '';
			}
			if ( '' === $text && '' === $target ) {
				self::doing_it_wrong( 'copy_button needs text or target.', 'Wenpai_Admin_UI::copy_button' );
			}
			$variant = isset( $args['variant'] ) ? (string) $args['variant'] : '';
			if ( '' === $variant ) {
				$variant = 'secondary';
			}
			$token = 'text' === $variant;
			if ( ! $token && ! in_array( $variant, self::$button_variants, true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid button variant 「%s」.', $variant ), 'Wenpai_Admin_UI::copy_button' );
				$variant = 'secondary';
			}
			$label = isset( $args['label'] ) && '' !== (string) $args['label'] ? (string) $args['label'] : '复制';
			if ( $token && ( ! isset( $args['label'] ) || '' === (string) $args['label'] ) && '' !== $text ) {
				$label = $text;
			}
			$done  = isset( $args['done_label'] ) ? (string) $args['done_label'] : '已复制';
			$class = $token
				? self::classes( array( 'wenpai-copy', 'wenpai-copy--text', self::extra_class( $args ) ) )
				: self::classes( array( 'btn', 'btn-' . $variant, 'wenpai-copy', self::extra_class( $args ) ) );
			$html  = '<button type="button" class="' . esc_attr( $class ) . '"';
			if ( '' !== $text ) {
				$html .= ' data-wenpai-copy-text="' . esc_attr( $text ) . '"';
			} elseif ( '' !== $target ) {
				$html .= ' data-wenpai-copy-target="' . esc_attr( $target ) . '"';
			}
			$html .= ' data-label="' . esc_attr( $label ) . '" data-done-label="' . esc_attr( $done ) . '"';
			$html .= self::extra_attrs( $args ) . '>' . esc_html( $label );
			if ( $token ) {
				$html .= '<span class="screen-reader-text">' . esc_html( self::ui_string( $args, 'copy_hint', '（点击复制）' ) ) . '</span>';
			}
			return $html . '</button>';
		}

		/**
		 * Echo a code block with optional language tag and copy button (0.8).
		 *
		 * @param array $args Arguments.
		 */
		public static function code_block( $args = array() ) {
			self::emit( self::code_block_html( $args ) );
		}

		/**
		 * Return code block markup.
		 *
		 * The code text is esc_html'd as a whole: it is code content, not HTML,
		 * so kses does not apply. lang feeds a language-{lang} class (sanitized)
		 * and the bar label.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $code       Code content (required; missing → doing_it_wrong + '').
		 *     @type string $lang       Language name, e.g. php. Adds .wenpai-code__lang
		 *                              and class="language-{lang}" on <code>.
		 *     @type bool   $copy       Add a copy_button targeting "self:code". Default true.
		 *     @type int    $max_height Max height in px; adds inline max-height + overflow.
		 *     @type string $class       Extra classes on .wenpai-code.
		 *     @type array  $attrs       Extra attributes on .wenpai-code.
		 * }
		 * @return string
		 */
		public static function code_block_html( $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::code_block' );
			if ( ! array_key_exists( 'code', $args ) ) {
				self::doing_it_wrong( 'code_block needs code.', 'Wenpai_Admin_UI::code_block' );
				return '';
			}
			$lang = isset( $args['lang'] ) ? (string) $args['lang'] : '';
			$copy = ! array_key_exists( 'copy', $args ) || $args['copy'];
			$bar  = '';
			if ( '' !== $lang || $copy ) {
				$bar = '<div class="wenpai-code__bar"><span class="wenpai-code__lang">' . esc_html( $lang ) . '</span>';
				if ( $copy ) {
					$bar .= self::copy_button_html(
						array(
							'target'  => 'self:code',
							'variant' => 'ghost',
						)
					);
				}
				$bar .= '</div>';
			}
			$code_attr = '';
			if ( '' !== $lang ) {
				$code_attr = ' class="language-' . esc_attr( sanitize_html_class( $lang ) ) . '"';
			}
			$wrap = '<div class="' . esc_attr( self::classes( array( 'wenpai-code', self::extra_class( $args ) ) ) ) . '"';
			if ( isset( $args['max_height'] ) && (float) $args['max_height'] > 0 ) {
				$wrap .= ' style="max-height:' . esc_attr( (string) (int) $args['max_height'] ) . 'px;overflow:auto"';
			}
			$wrap .= self::extra_attrs( $args ) . '>';
			return $wrap . $bar . '<pre><code' . $code_attr . '>' . esc_html( (string) $args['code'] ) . '</code></pre></div>';
		}

		/**
		 * Echo a one-line code value with a copy button (0.9).
		 *
		 * For short inline values (webhook URL, key, command). Multi-line or
		 * language-tagged content belongs to code_block.
		 *
		 * @param array $args Arguments.
		 */
		public static function code_inline( $args = array() ) {
			self::emit( self::code_inline_html( $args ) );
		}

		/**
		 * Return one-line code + copy markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $code         Code content (required; missing -> doing_it_wrong + '').
		 *     @type bool   $copy         Add a ghost copy_button with the literal text. Default true.
		 *     @type array  $button       Extra copy_button args (label, done_label, variant...);
		 *                                text is always the code value, variant defaults ghost.
		 *     @type array  $actions      Optional trailing button argument arrays rendered via button_html() (0.15.0+).
		 *     @type string $actions_html Optional trailing action HTML (kses control) (0.15.0+).
		 *     @type string $result_id    Optional id for a hidden live-status <p class="wenpai-field__result"> right under the row (0.15.0+).
		 *     @type string $class        Extra classes on the .wenpai-code-row wrapper.
		 *     @type array  $attrs        Extra attributes on the wrapper.
		 * }
		 * @return string
		 */
		public static function code_inline_html( $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::code_inline' );
			if ( ! array_key_exists( 'code', $args ) ) {
				self::doing_it_wrong( 'code_inline needs code.', 'Wenpai_Admin_UI::code_inline' );
				return '';
			}
			$code = (string) $args['code'];
			$acts = '';
			if ( isset( $args['actions'] ) && is_array( $args['actions'] ) ) {
				foreach ( $args['actions'] as $act_btn ) {
					if ( is_array( $act_btn ) ) {
						$acts .= self::button_html( $act_btn );
					}
				}
			}
			if ( isset( $args['actions_html'] ) && '' !== (string) $args['actions_html'] ) {
				$acts .= self::kses( (string) $args['actions_html'], 'control' );
			}
			$cls  = self::classes( array( 'wenpai-code-row', '' !== $acts ? 'wenpai-code-row--actions' : '', self::extra_class( $args ) ) );
			$html = '<span class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '>'
				. '<code class="wenpai-code">' . esc_html( $code ) . '</code>';
			if ( ! array_key_exists( 'copy', $args ) || $args['copy'] ) {
				$btn         = isset( $args['button'] ) && is_array( $args['button'] ) ? $args['button'] : array();
				$btn         = array_merge( array( 'variant' => 'ghost' ), $btn );
				$btn['text'] = $code;
				$html       .= self::copy_button_html( $btn );
			}
			$html .= $acts . '</span>';
			if ( isset( $args['result_id'] ) && '' !== (string) $args['result_id'] ) {
				$html .= '<p class="wenpai-field__result" id="' . esc_attr( (string) $args['result_id'] ) . '" role="status" aria-live="polite" hidden></p>';
			}
			return $html;
		}

		/**
		 * Echo a status list (0.8).
		 *
		 * @param array $args Arguments.
		 */
		public static function status_list( $args = array() ) {
			self::emit( self::status_list_html( $args ) );
		}

		/**
		 * Return status list markup: a <dl> of label/value rows with an
		 * optional state chip (.wenpai-status-list__state.is-{state}).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items   array of array(
		 *                             'label'       => row label (dt),
		 *                             'value'       => row value (dd, escaped),
		 *                             'value_html'  => row value HTML (kses post), wins over value,
		 *                             'tone'        => ''|ok|warn|bad|accent -> semantic value text color without dots (recommended Direction 1),
		 *                             'icon'        => optional Wenpai_Admin_Icons semantic glyph before value (e.g. check|warn|error, 0.15.0+),
		 *                             'dot'         => ''|ok|warn|bad|accent -> optional live-status dot ONLY when real-time heartbeat is needed,
		 *                             'href'        => optional link URL wrapping value (renders subtle chevron-right unless chevron => false, 0.15.0+),
		 *                             'chevron'     => bool, default true when href is set (0.15.0+),
		 *                             'target'      => optional link target when href is set (0.15.0+),
		 *                             'state'       => ''|ok|warn|bad|accent -> is-{state} chip,
		 *                             'state_label' => chip text (default: the state token; also renders muted chip when state is ''),
		 *                             'desc'        => optional .meta note inside dd,
		 *                             'action_html' => optional right-aligned action HTML (kses post) after chip,
		 *                           ).
		 *     @type bool   $compact Flush horizontal key-value layout with right-aligned tabular values (0.15.0+).
		 *     @type string $class   Extra classes on dl.
		 *     @type array  $attrs   Extra attributes on dl.
		 * }
		 * @return string
		 */
		public static function status_list_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::status_list' );
			$items   = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$compact = ! empty( $args['compact'] );
			$dl_cls  = self::classes( array( 'wenpai-status-list', $compact ? 'wenpai-status-list--compact' : '', self::extra_class( $args ) ) );
			$html    = '<dl class="' . esc_attr( $dl_cls ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$kv       = self::item_kv( $item, array( 'label', 'value', 'state' ) );
				$state    = self::state( $kv['state'], array( '', 'ok', 'warn', 'bad', 'accent' ), '', 'Wenpai_Admin_UI::status_list' );
				$dot      = isset( $item['dot'] ) ? self::state( $item['dot'], array( '', 'ok', 'warn', 'bad', 'accent' ), '', 'Wenpai_Admin_UI::status_list' ) : '';
				$tone     = isset( $item['tone'] ) ? self::state( $item['tone'], array( '', 'ok', 'warn', 'bad', 'accent' ), '', 'Wenpai_Admin_UI::status_list' ) : '';
				$ico_name = isset( $item['icon'] ) ? (string) $item['icon'] : '';
				$ico_html = '' !== $ico_name && class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( $ico_name )
					? Wenpai_Admin_Icons::svg( $ico_name, 'wenpai-ico wenpai-status-list__ico' )
					: '';
				$stext    = isset( $item['state_label'] ) ? trim( (string) $item['state_label'] ) : '';
				$dot_html = '' !== $dot ? '<i class="wenpai-status-dot is-' . esc_attr( $dot ) . '" aria-hidden="true"></i>' : '';
				$lead     = $ico_html . $dot_html;
				$val_html = isset( $item['value_html'] ) && '' !== (string) $item['value_html']
					? self::kses( (string) $item['value_html'], 'post' )
					: esc_html( (string) $kv['value'] );
				$href     = isset( $item['href'] ) ? (string) $item['href'] : '';
				if ( '' !== $href ) {
					$link_cls = self::classes( array( 'wenpai-status-list__link', '' !== $tone ? 'is-' . $tone : '' ) );
					$tgt      = ! empty( $item['target'] ) ? ' target="' . esc_attr( (string) $item['target'] ) . '" rel="noopener noreferrer"' : '';
					$show_chv = ! isset( $item['chevron'] ) || (bool) $item['chevron'];
					$chv_html = $show_chv && class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( 'chevron-right' )
						? Wenpai_Admin_Icons::svg( 'chevron-right', 'wenpai-ico wenpai-status-list__chev' )
						: '';
					$val_cell = '<a class="' . esc_attr( $link_cls ) . '" href="' . esc_url( $href ) . '"' . $tgt . '>' . $lead . $val_html . $chv_html . '</a>';
				} elseif ( '' !== $tone || '' !== $ico_html ) {
					$val_cls  = self::classes( array( 'wenpai-status-list__val', '' !== $tone ? 'is-' . $tone : '' ) );
					$val_cell = '<span class="' . esc_attr( $val_cls ) . '">' . $lead . $val_html . '</span>';
				} else {
					$val_cell = $dot_html . $val_html;
				}
				$html .= '<div class="wenpai-status-list__row"><dt>' . esc_html( (string) $kv['label'] ) . '</dt><dd>' . $val_cell;
				if ( '' !== $state || '' !== $stext ) {
					$chip_cls = self::classes( array( 'wenpai-status-list__state', '' !== $state ? 'is-' . $state : '' ) );
					$html    .= ' <span class="' . esc_attr( $chip_cls ) . '">' . esc_html( '' !== $stext ? $stext : $state ) . '</span>';
				}
				if ( isset( $item['desc'] ) && '' !== (string) $item['desc'] ) {
					$html .= ' <span class="meta">' . esc_html( (string) $item['desc'] ) . '</span>';
				}
				if ( isset( $item['action_html'] ) && '' !== (string) $item['action_html'] ) {
					$html .= ' <span class="wenpai-status-list__action">' . self::kses( (string) $item['action_html'], 'post' ) . '</span>';
				}
				$html .= '</dd></div>';
			}
			return $html . '</dl>';
		}

		/**
		 * Echo a license / plan card (0.8).
		 *
		 * @param array $args Arguments.
		 */
		public static function license_card( $args = array() ) {
			self::emit( self::license_card_html( $args ) );
		}

		/**
		 * Return license card markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title        Plan name (h3 in .wenpai-license__head).
		 *     @type string $status       ''|ok|warn|bad → .wenpai-license__state.is-{status}.
		 *     @type string $status_label Chip text (default: the status token).
		 *     @type string $pitch        Marketing line (.wenpai-license__pitch).
		 *     @type array  $meta         Rows: label => value map, or a list of
		 *                                array( 'label', 'value', 'value_html'? ).
		 *                                value_html is kses post.
		 *     @type array  $actions      button() argument arrays (.wenpai-license__actions).
		 *     @type string $class        Extra classes on .wenpai-license.
		 *     @type array  $attrs        Extra attributes on .wenpai-license.
		 * }
		 * @return string
		 */
		public static function license_card_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::license_card' );
			$title  = isset( $args['title'] ) ? (string) $args['title'] : '';
			$status = isset( $args['status'] ) ? (string) $args['status'] : '';
			if ( ! in_array( $status, array( '', 'ok', 'warn', 'bad' ), true ) ) {
				self::doing_it_wrong( sprintf( 'Invalid license status 「%s」.', $status ), 'Wenpai_Admin_UI::license_card' );
				$status = '';
			}
			$meta  = isset( $args['meta'] ) && is_array( $args['meta'] ) ? $args['meta'] : array();
			$class = self::classes( array( 'wenpai-license', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			if ( '' !== $title || '' !== $status ) {
				$html .= '<div class="wenpai-license__head">';
				if ( '' !== $title ) {
					$html .= '<h3>' . esc_html( $title ) . '</h3>';
				}
				if ( '' !== $status ) {
					$stext = isset( $args['status_label'] ) && '' !== (string) $args['status_label'] ? (string) $args['status_label'] : $status;
					$html .= '<span class="wenpai-license__state is-' . esc_attr( $status ) . '">' . esc_html( $stext ) . '</span>';
				}
				$html .= '</div>';
			}
			if ( isset( $args['pitch'] ) && '' !== (string) $args['pitch'] ) {
				$html .= '<p class="wenpai-license__pitch">' . esc_html( (string) $args['pitch'] ) . '</p>';
			}
			if ( array() !== $meta ) {
				$html .= '<dl class="wenpai-license__meta">';
				foreach ( $meta as $mk => $mv ) {
					if ( is_array( $mv ) ) {
						$row = self::item_kv( $mv, array( 'label', 'value' ) );
						$lab = '' !== (string) $row['label'] ? (string) $row['label'] : (string) $mk;
						$val = isset( $mv['value_html'] ) && '' !== (string) $mv['value_html']
							? self::kses( (string) $mv['value_html'], 'post' )
							: esc_html( (string) $row['value'] );
					} else {
						$lab = (string) $mk;
						$val = esc_html( (string) $mv );
					}
					$html .= '<div><dt>' . esc_html( $lab ) . '</dt><dd>' . $val . '</dd></div>';
				}
				$html .= '</dl>';
			}
			$actions = isset( $args['actions'] ) && is_array( $args['actions'] ) ? $args['actions'] : array();
			$btns    = '';
			foreach ( $actions as $btn ) {
				if ( is_array( $btn ) ) {
					$btns .= self::button_html( $btn );
				}
			}
			if ( '' !== $btns ) {
				$html .= '<div class="wenpai-license__actions">' . $btns . '</div>';
			}
			return $html . '</div>';
		}
	}
}
