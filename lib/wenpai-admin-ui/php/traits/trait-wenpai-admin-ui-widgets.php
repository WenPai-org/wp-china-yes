<?php
/**
 * Copy button, code blocks, status list, license card, dashboard widget, quick edit, and action links.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Widgets', false ) ) {
	/**
	 * Copy button, code blocks, status list, license card, dashboard widget, quick edit, and action links.
	 */
	trait Wenpai_Admin_UI_Widgets {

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
		 *     @type string $code    Code content (required; missing → doing_it_wrong + '').
		 *     @type bool   $copy    Add a ghost copy_button with the literal text. Default true.
		 *     @type array  $button  Extra copy_button args (label, done_label, variant…);
		 *                           text is always the code value, variant defaults ghost.
		 *     @type string $class   Extra classes on the .wenpai-code-row wrapper.
		 *     @type array  $attrs   Extra attributes on the wrapper.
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
			$html = '<span class="' . esc_attr( self::classes( array( 'wenpai-code-row', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>'
				. '<code class="wenpai-code">' . esc_html( $code ) . '</code>';
			if ( ! array_key_exists( 'copy', $args ) || $args['copy'] ) {
				$btn         = isset( $args['button'] ) && is_array( $args['button'] ) ? $args['button'] : array();
				$btn         = array_merge( array( 'variant' => 'ghost' ), $btn );
				$btn['text'] = $code;
				$html       .= self::copy_button_html( $btn );
			}
			return $html . '</span>';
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
		 *     @type array $items array of array(
		 *                       'label'       => row label (dt),
		 *                       'value'       => row value (dd, escaped),
		 *                       'value_html'  => row value HTML (kses post), wins over value,
		 *                       'state'       => ''|ok|warn|bad|accent → is-{state} chip,
		 *                       'state_label' => chip text (default: the state token),
		 *                       'desc'        => optional .meta note inside dd,
		 *                     ).
		 *     @type string $class Extra classes on dl.
		 *     @type array  $attrs Extra attributes on dl.
		 * }
		 * @return string
		 */
		public static function status_list_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::status_list' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$html  = '<dl class="' . esc_attr( self::classes( array( 'wenpai-status-list', self::extra_class( $args ) ) ) ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$kv    = self::item_kv( $item, array( 'label', 'value', 'state' ) );
				$state = self::state( $kv['state'], array( '', 'ok', 'warn', 'bad', 'accent' ), '', 'Wenpai_Admin_UI::status_list' );
				$html .= '<div class="wenpai-status-list__row"><dt>' . esc_html( (string) $kv['label'] ) . '</dt><dd>';
				if ( isset( $item['value_html'] ) && '' !== (string) $item['value_html'] ) {
					$html .= self::kses( (string) $item['value_html'], 'post' );
				} else {
					$html .= esc_html( (string) $kv['value'] );
				}
				if ( '' !== $state ) {
					$stext = isset( $item['state_label'] ) && '' !== (string) $item['state_label'] ? (string) $item['state_label'] : $state;
					$html .= ' <span class="wenpai-status-list__state is-' . esc_attr( $state ) . '">' . esc_html( $stext ) . '</span>';
				}
				if ( isset( $item['desc'] ) && '' !== (string) $item['desc'] ) {
					$html .= ' <span class="meta">' . esc_html( (string) $item['desc'] ) . '</span>';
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
