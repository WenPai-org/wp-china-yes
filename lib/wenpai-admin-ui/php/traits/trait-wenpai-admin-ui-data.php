<?php
/**
 * Tables, WP_List_Table skin, list bar, row actions, suggest output, preview, and help.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Data', false ) ) {
	/**
	 * Tables, WP_List_Table skin, list bar, row actions, suggest output, preview, and help.
	 */
	trait Wenpai_Admin_UI_Data {

		/**
		 * Echo a table.
		 *
		 * @param array $args Arguments.
		 */
		public static function table( $args = array() ) {
			self::emit( self::table_html( $args ) );
		}

		/**
		 * Return table markup.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $columns key => label, or key => array( label, num ).
		 *     @type array  $rows    Row maps keyed by column key. A cell may be
		 *                           array( 'html' => … ) for rich content (pill,
		 *                           buttons, row action forms; kses control).
		 *     @type string $caption Caption; screen-reader only by default.
		 *     @type bool   $caption_visible Show the caption on screen (components.md 表格).
		 *     @type array  $empty   empty_state() args when there are no rows.
		 *     @type string $class   Extra classes.
		 *     @type array  $attrs   Extra attributes.
		 * }
		 * @return string
		 */
		public static function table_html( $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::table' );
			$rows = isset( $args['rows'] ) && is_array( $args['rows'] ) ? $args['rows'] : array();
			if ( array() === $rows && isset( $args['empty'] ) ) {
				$empty = $args['empty'];
				return self::empty_state_html( is_array( $empty ) ? $empty : array( 'text' => (string) $empty ) );
			}
			$columns = isset( $args['columns'] ) && is_array( $args['columns'] ) ? $args['columns'] : array();
			$cols    = array();
			foreach ( $columns as $key => $col ) {
				if ( is_array( $col ) ) {
					$kv     = self::item_kv( $col, array( 'label', 'num' ) );
					$cols[] = array(
						'key'   => (string) $key,
						'label' => (string) $kv['label'],
						'num'   => ! empty( $kv['num'] ),
					);
				} else {
					$cols[] = array(
						'key'   => (string) $key,
						'label' => (string) $col,
						'num'   => false,
					);
				}
			}
			$class = self::classes( array( 'tbl', self::extra_class( $args ) ) );
			$html  = '<table class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			if ( isset( $args['caption'] ) && '' !== (string) $args['caption'] ) {
				$cap   = empty( $args['caption_visible'] ) ? ' class="screen-reader-text"' : '';
				$html .= '<caption' . $cap . '>' . esc_html( (string) $args['caption'] ) . '</caption>';
			}
			$html .= '<thead><tr>';
			foreach ( $cols as $col ) {
				$html .= $col['num']
					? '<th scope="col" class="num">' . esc_html( $col['label'] ) . '</th>'
					: '<th scope="col">' . esc_html( $col['label'] ) . '</th>';
			}
			$html .= '</tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$row   = is_array( $row ) ? $row : array();
				$html .= '<tr>';
				foreach ( $cols as $col ) {
					$cell = array_key_exists( $col['key'], $row ) ? $row[ $col['key'] ] : '';
					if ( is_array( $cell ) && isset( $cell['html'] ) ) {
						// Rich cell (0.7): pills, buttons, row action forms. kses control keeps form controls.
						$cell  = self::kses( (string) $cell['html'], 'control' );
						$html .= $col['num']
							? '<td class="num">' . $cell . '</td>'
							: '<td>' . $cell . '</td>';
						continue;
					}
					$cell  = is_scalar( $cell ) ? (string) $cell : '';
					$html .= $col['num']
						? '<td class="num">' . esc_html( $cell ) . '</td>'
						: '<td>' . esc_html( $cell ) . '</td>';
				}
				$html .= '</tr>';
			}
			return $html . '</tbody></table>';
		}

		/**
		 * Echo a WP_List_Table inside the kit shell (Track 0.4-list · D-22).
		 *
		 * Does not rewrite WP_List_Table. Skin only.
		 *
		 * @param object $table Table with display().
		 * @param array  $args  Arguments.
		 */
		public static function list_table( $table, $args = array() ) {
			self::emit( self::list_table_html( $table, $args ) );
		}

		/**
		 * Return WP_List_Table wrap markup.
		 *
		 * Render views() + search_box() + display() inside one GET form with hidden page.
		 * Pagination / bulk / sort / screen options stay WP core.
		 *
		 * @param object $table Table implementing display() (WP_List_Table).
		 * @param array  $args {
		 *     Arguments for the list-table wrapper.
		 *     @type bool   $search       Default true.
		 *     @type bool   $views        Default true.
		 *     @type string $page         Hidden input name=page.
		 *     @type string $search_label search_box() text.
		 *     @type string $search_id    search_box() input id.
		 *     @type array  $hidden       Extra hidden GET fields.
		 *     @type string $class        Extra classes on .list-table.
		 *     @type array  $attrs        Extra attributes.
		 * }
		 * @return string
		 */
		public static function list_table_html( $table, $args = array() ) {
			$args = self::args( $args, 'Wenpai_Admin_UI::list_table' );
			if ( ! is_object( $table ) || ! method_exists( $table, 'display' ) ) {
				self::doing_it_wrong( 'table must implement display() (WP_List_Table). Do not rewrite List Table.', 'Wenpai_Admin_UI::list_table' );
				return '';
			}
			$search = ! isset( $args['search'] ) || $args['search'];
			$views  = ! isset( $args['views'] ) || $args['views'];
			$page   = isset( $args['page'] ) ? (string) $args['page'] : '';
			$class  = self::classes( array( 'list-table', self::extra_class( $args ) ) );
			ob_start();
			echo '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- class and attributes are escaped by their helpers.
			echo '<form method="get">';
			if ( '' !== $page ) {
				echo '<input type="hidden" name="page" value="' . esc_attr( $page ) . '" />';
			}
			if ( isset( $args['hidden'] ) && is_array( $args['hidden'] ) ) {
				foreach ( $args['hidden'] as $hk => $hv ) {
					if ( ! is_scalar( $hv ) ) {
						continue;
					}
					echo '<input type="hidden" name="' . esc_attr( (string) $hk ) . '" value="' . esc_attr( (string) $hv ) . '" />';
				}
			}
			if ( $views && method_exists( $table, 'views' ) ) {
				$table->views();
			}
			if ( $search && method_exists( $table, 'search_box' ) ) {
				$label = isset( $args['search_label'] ) ? (string) $args['search_label'] : '搜索';
				$sid   = isset( $args['search_id'] ) ? (string) $args['search_id'] : 'wenpai-list';
				$table->search_box( $label, $sid );
			}
			$table->display();
			echo '</form></div>';
			return ob_get_clean();
		}

		/**
		 * Echo a lightweight list filter bar (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function list_bar( $args = array() ) {
			self::emit( self::list_bar_html( $args ) );
		}

		/**
		 * Return list filter bar markup: a GET form with filter selects, hidden
		 * params and an optional count. Kit JS submits the form on select change;
		 * a noscript submit button covers no-JS.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $filters array of array( name, label, options, current?, attrs? ).
		 *                           options: value => label map, or a list of
		 *                           array( value, label ) / plain strings.
		 *     @type array  $hidden  Extra hidden GET fields (name => scalar value).
		 *     @type string $page    Hidden input name=page.
		 *     @type string $action  Form action URL (default: current URL).
		 *     @type string $count   Count text, e.g. 「5 条」.
		 *     @type string $count_html Count HTML (kses post), wins over $count.
		 *     @type string $submit_label noscript submit label. Default 「筛选」.
		 *     @type string $class   Extra classes on the form.
		 *     @type array  $attrs   Extra attributes on the form.
		 * }
		 * @return string
		 */
		public static function list_bar_html( $args = array() ) {
			$args    = self::args( $args, 'Wenpai_Admin_UI::list_bar' );
			$filters = isset( $args['filters'] ) && is_array( $args['filters'] ) ? $args['filters'] : array();
			$hidden  = isset( $args['hidden'] ) && is_array( $args['hidden'] ) ? $args['hidden'] : array();
			$page    = isset( $args['page'] ) ? (string) $args['page'] : '';
			$action  = isset( $args['action'] ) ? (string) $args['action'] : '';
			$submit  = isset( $args['submit_label'] ) && '' !== (string) $args['submit_label'] ? (string) $args['submit_label'] : '筛选';
			$class   = self::classes( array( 'wenpai-list-bar', self::extra_class( $args ) ) );
			$html    = '<form class="' . esc_attr( $class ) . '" method="get" action="' . esc_url( $action ) . '"' . self::extra_attrs( $args ) . '>';
			if ( '' !== $page ) {
				$html .= '<input type="hidden" name="page" value="' . esc_attr( $page ) . '" />';
			}
			foreach ( $hidden as $hk => $hv ) {
				if ( is_scalar( $hv ) ) {
					$html .= '<input type="hidden" name="' . esc_attr( (string) $hk ) . '" value="' . esc_attr( (string) $hv ) . '" />';
				}
			}
			foreach ( $filters as $filter ) {
				if ( ! is_array( $filter ) || empty( $filter['name'] ) ) {
					continue;
				}
				$name    = (string) $filter['name'];
				$label   = isset( $filter['label'] ) ? (string) $filter['label'] : $name;
				$options = isset( $filter['options'] ) && is_array( $filter['options'] ) ? $filter['options'] : array();
				$current = isset( $filter['current'] ) ? (string) $filter['current'] : '';
				$fattrs  = isset( $filter['attrs'] ) && is_array( $filter['attrs'] ) ? $filter['attrs'] : array();
				$sattrs  = '';
				foreach ( $fattrs as $an => $av ) {
					$an = strtolower( (string) $an );
					if ( 0 === strpos( $an, 'data-' ) || 0 === strpos( $an, 'aria-' ) ) {
						$sattrs .= ' ' . $an . '="' . esc_attr( is_scalar( $av ) ? (string) $av : '' ) . '"';
					}
				}
				$html .= '<span class="wenpai-filter">'
					. '<label class="screen-reader-text" for="' . esc_attr( 'wenpai-filter-' . $name ) . '">' . esc_html( $label ) . '</label>'
					. '<select id="' . esc_attr( 'wenpai-filter-' . $name ) . '" name="' . esc_attr( $name ) . '"' . $sattrs . '>';
				foreach ( $options as $ok => $ol ) {
					$pair  = is_array( $ol )
						? self::item_kv( $ol, array( 'value', 'label' ) )
						: array(
							'value' => $ok,
							'label' => $ol,
						);
					$oval  = is_scalar( $pair['value'] ) ? (string) $pair['value'] : '';
					$html .= '<option value="' . esc_attr( $oval ) . '"' . selected( $current, $oval, false ) . '>' . esc_html( is_scalar( $pair['label'] ) ? (string) $pair['label'] : $oval ) . '</option>';
				}
				$html .= '</select></span>';
			}
			if ( isset( $args['count_html'] ) && '' !== (string) $args['count_html'] ) {
				$html .= '<span class="wenpai-list-bar__count">' . self::kses( (string) $args['count_html'], 'post' ) . '</span>';
			} elseif ( isset( $args['count'] ) && '' !== (string) $args['count'] ) {
				$html .= '<span class="wenpai-list-bar__count">' . esc_html( (string) $args['count'] ) . '</span>';
			}
			$html .= '<noscript><button type="submit" class="btn btn-ghost">' . esc_html( $submit ) . '</button></noscript>';
			return $html . '</form>';
		}

		/**
		 * Echo a table row-actions cluster (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function row_actions( $args = array() ) {
			self::emit( self::row_actions_html( $args ) );
		}

		/**
		 * Return row-actions cluster markup for a table cell.
		 *
		 * Each item is a button_html() argument array, an array with 'html'
		 * (kses control: forms and inputs allowed), or a raw HTML string
		 * (kses control).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array $items Action items.
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function row_actions_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::row_actions' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$html  = '';
			foreach ( $items as $item ) {
				if ( is_string( $item ) ) {
					$html .= self::kses( $item, 'control' );
				} elseif ( is_array( $item ) ) {
					if ( isset( $item['html'] ) ) {
						$html .= self::kses( (string) $item['html'], 'control' );
					} else {
						$html .= self::button_html( $item );
					}
				}
			}
			if ( '' === $html ) {
				return '';
			}
			$class = self::classes( array( 'wenpai-row-actions', self::extra_class( $args ) ) );
			return '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>' . $html . '</div>';
		}

		/**
		 * Echo a suggest dropdown box (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function suggest_out( $args = array() ) {
			self::emit( self::suggest_out_html( $args ) );
		}

		/**
		 * Return suggest dropdown markup. The product owns the input and the
		 * fetch; this is the result slot. Kit JS moves .is-active with
		 * ArrowUp/ArrowDown and activates the item on Enter.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items array of array( label, meta?, html?, active? ).
		 *                        'html' items pass kses control.
		 *     @type string $empty Empty-state text (shown when no items).
		 *     @type string $empty_html Empty-state HTML (kses post), wins over $empty.
		 *     @type bool   $hidden Start hidden (default false).
		 *     @type string $id    Element id (for aria-controls).
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function suggest_out_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::suggest_out' );
			$items  = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$hid    = empty( $args['hidden'] ) ? '' : ' hidden';
			$idattr = self::id_attr( $args, 'id' );
			$class  = self::classes( array( 'wenpai-suggest__out', self::extra_class( $args ) ) );
			$html   = '<div class="' . esc_attr( $class ) . '"' . $idattr . $hid . ' aria-live="polite"' . self::extra_attrs( $args, array( 'id' ) ) . '>';
			$has    = false;
			$html  .= '<ul class="wenpai-suggest__list">';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$has    = true;
				$active = ! empty( $item['active'] ) ? ' class="is-active"' : '';
				$html  .= '<li' . $active . '>';
				if ( isset( $item['html'] ) ) {
					$html .= self::kses( (string) $item['html'], 'control' );
				} else {
					$label = isset( $item['label'] ) ? (string) $item['label'] : '';
					$meta  = isset( $item['meta'] ) ? (string) $item['meta'] : '';
					$html .= '<button type="button" class="wenpai-suggest__item">' . esc_html( $label );
					if ( '' !== $meta ) {
						$html .= '<span class="wenpai-suggest__meta">' . esc_html( $meta ) . '</span>';
					}
					$html .= '</button>';
				}
				$html .= '</li>';
			}
			$html .= '</ul>';
			if ( ! $has ) {
				if ( isset( $args['empty_html'] ) && '' !== (string) $args['empty_html'] ) {
					$html .= '<p class="wenpai-suggest__empty">' . self::kses( (string) $args['empty_html'], 'post' ) . '</p>';
				} elseif ( isset( $args['empty'] ) && '' !== (string) $args['empty'] ) {
					$html .= '<p class="wenpai-suggest__empty">' . esc_html( (string) $args['empty'] ) . '</p>';
				}
			}
			return $html . '</div>';
		}

		/**
		 * Echo a preview output block (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function preview( $args = array() ) {
			self::emit( self::preview_html( $args ) );
		}

		/**
		 * Return preview output markup: key/value rows (or a single text/html line) inside a state frame.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $state '', 'ok' or 'bad'.
		 *     @type array  $rows  array of array( k, v, v_html? ). v_html is kses post.
		 *     @type string $text  Single-line content (escaped). Wins over $rows.
		 *     @type string $html  Single-line content, kses post. Wins over $rows.
		 *     @type string $variant '', 'line' (dashed frame, no fill; for single-value previews).
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function preview_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::preview' );
			$state = isset( $args['state'] ) ? (string) $args['state'] : '';
			if ( ! in_array( $state, array( '', 'ok', 'bad' ), true ) ) {
				self::doing_it_wrong( 'preview state must be ok or bad.', 'Wenpai_Admin_UI::preview' );
				$state = '';
			}
			$rows    = isset( $args['rows'] ) && is_array( $args['rows'] ) ? $args['rows'] : array();
			$variant = isset( $args['variant'] ) ? (string) $args['variant'] : '';
			if ( ! in_array( $variant, array( '', 'line' ), true ) ) {
				self::doing_it_wrong( 'preview variant must be line.', 'Wenpai_Admin_UI::preview' );
				$variant = '';
			}
			$class = self::classes( array( 'wenpai-preview', 'line' === $variant ? 'wenpai-preview--line' : '', '' !== $state ? 'is-' . $state : '', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $class ) . '" aria-live="polite"' . self::extra_attrs( $args ) . '>';
			if ( isset( $args['html'] ) && '' !== (string) $args['html'] ) {
				$html .= '<p class="wenpai-preview__text">' . self::kses( (string) $args['html'], 'post' ) . '</p>';
			} elseif ( isset( $args['text'] ) && '' !== (string) $args['text'] ) {
				$html .= '<p class="wenpai-preview__text">' . esc_html( (string) $args['text'] ) . '</p>';
			} else {
				foreach ( $rows as $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$kv    = self::item_kv( $row, array( 'k', 'v' ) );
					$html .= '<div class="wenpai-preview__row"><span class="wenpai-preview__k">' . esc_html( (string) $kv['k'] ) . '</span><span class="wenpai-preview__v">';
					if ( isset( $row['v_html'] ) && '' !== (string) $row['v_html'] ) {
						$html .= self::kses( (string) $row['v_html'], 'post' );
					} else {
						$html .= esc_html( (string) $kv['v'] );
					}
					$html .= '</span></div>';
				}
			}
			return $html . '</div>';
		}

		/**
		 * Echo a help page skeleton (0.7).
		 *
		 * @param array $args Arguments.
		 */
		public static function help( $args = array() ) {
			self::emit( self::help_html( $args ) );
		}

		/**
		 * Return help page markup: titled groups of numbered steps plus links.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $groups array of array( title, numbered?, steps ).
		 *                        steps: array of array( title, body?, body_html?, no? ).
		 *                        Steps auto-number inside a numbered group;
		 *                        'no' overrides, numbered=false prints 「·」.
		 *                        Optional group keys: 'icon' / 'icon_html' (tile before
		 *                        the title, as tile()), 'desc' (plain subtitle),
		 *                        'collapsible' (group becomes details, title row is the
		 *                        summary and ends with the kit chevron, D-31), 'open'
		 *                        (start expanded; collapsible only).
		 *     @type array        $links    array of array( label, href ) or strings (label only).
		 *     @type string|array $feedback Optional feedback link (URL string or Wenpai_Admin_Shell::feedback_url()
		 *                                  config array plus optional 'label'); hidden automatically in white-label
		 *                                  mode unless a custom URL is provided.
		 *     @type string       $class    Extra classes.
		 *     @type array        $attrs    Extra attributes.
		 * }
		 * @return string
		 */
		public static function help_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::help' );
			$groups = isset( $args['groups'] ) && is_array( $args['groups'] ) ? $args['groups'] : array();
			$class  = self::classes( array( 'wenpai-help', self::extra_class( $args ) ) );
			$html   = '<div class="' . esc_attr( $class ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $groups as $group ) {
				if ( ! is_array( $group ) ) {
					continue;
				}
				$title    = isset( $group['title'] ) ? (string) $group['title'] : '';
				$numbered = ! isset( $group['numbered'] ) || $group['numbered'];
				$steps    = isset( $group['steps'] ) && is_array( $group['steps'] ) ? $group['steps'] : array();
				$fold     = ! empty( $group['collapsible'] );
				$icon     = ( isset( $group['icon'] ) && '' !== (string) $group['icon'] ) || ( isset( $group['icon_html'] ) && '' !== (string) $group['icon_html'] );
				$desc     = isset( $group['desc'] ) ? (string) $group['desc'] : '';
				if ( $fold ) {
					$html .= '<details class="wenpai-help__group is-fold"' . ( empty( $group['open'] ) ? '' : ' open' ) . '><summary class="wenpai-help__head">';
				} else {
					$html .= '<div class="wenpai-help__group">';
					if ( $icon || '' !== $desc ) {
						$html .= '<div class="wenpai-help__head">';
					}
				}
				if ( $icon ) {
					$html .= self::tile_html(
						array(
							'icon'      => isset( $group['icon'] ) ? $group['icon'] : '',
							'icon_html' => isset( $group['icon_html'] ) ? $group['icon_html'] : '',
						)
					);
				}
				if ( '' !== $title ) {
					$html .= '<h3>' . esc_html( $title ) . '</h3>';
				}
				if ( '' !== $desc ) {
					$html .= '<span class="wenpai-help__desc">' . esc_html( $desc ) . '</span>';
				}
				if ( $fold ) {
					if ( class_exists( 'Wenpai_Admin_Icons', false ) && Wenpai_Admin_Icons::has( 'chevron-down' ) ) {
						$html .= Wenpai_Admin_Icons::svg( 'chevron-down', 'wenpai-ico wenpai-fold__chevron' );
					}
					$html .= '</summary><div class="wenpai-help__steps">';
				} elseif ( $icon || '' !== $desc ) {
					$html .= '</div>';
				}
				$i = 0;
				foreach ( $steps as $step ) {
					if ( ! is_array( $step ) ) {
						continue;
					}
					++$i;
					$no = $numbered ? (string) $i : '·';
					if ( isset( $step['no'] ) && '' !== (string) $step['no'] ) {
						$no = (string) $step['no'];
					}
					$html .= '<div class="wenpai-help__step"><span class="wenpai-help__no">' . esc_html( $no ) . '</span><div class="wenpai-help__body">';
					if ( isset( $step['title'] ) && '' !== (string) $step['title'] ) {
						$html .= '<h4>' . esc_html( (string) $step['title'] ) . '</h4>';
					}
					if ( isset( $step['body_html'] ) && '' !== (string) $step['body_html'] ) {
						$html .= self::kses( (string) $step['body_html'], 'post' );
					} elseif ( isset( $step['body'] ) && '' !== (string) $step['body'] ) {
						$html .= '<p>' . esc_html( (string) $step['body'] ) . '</p>';
					}
					$html .= '</div></div>';
				}
				$html .= $fold ? '</div></details>' : '</div>';
			}
			$links = isset( $args['links'] ) && is_array( $args['links'] ) ? $args['links'] : array();
			if ( isset( $args['feedback'] ) && class_exists( 'Wenpai_Admin_Shell', false ) ) {
				$fb = Wenpai_Admin_Shell::resolve_feedback( $args['feedback'], $args );
				if ( '' !== $fb['url'] ) {
					$links[] = array(
						'href'    => $fb['url'],
						'label'   => $fb['label'],
						'new_tab' => true,
					);
				}
			}
			if ( array() !== $links ) {
				$html .= '<div class="wenpai-help__links">';
				foreach ( $links as $link ) {
					if ( is_string( $link ) ) {
						$html .= '<span>' . esc_html( $link ) . '</span>';
						continue;
					}
					if ( ! is_array( $link ) || empty( $link['href'] ) ) {
						continue;
					}
					$new_tab = ! empty( $link['new_tab'] );
					$tgt     = $new_tab ? ' target="_blank" rel="noopener noreferrer"' : '';
					$hint    = '';
					if ( $new_tab ) {
						$nt_label = isset( $args['new_tab_label'] ) ? (string) $args['new_tab_label'] : '（在新标签页打开）';
						if ( '' !== $nt_label ) {
							$hint = '<span class="screen-reader-text">' . esc_html( $nt_label ) . '</span>';
						}
					}
					$html .= '<a href="' . esc_url( (string) $link['href'] ) . '"' . $tgt . '>' . esc_html( isset( $link['label'] ) ? (string) $link['label'] : (string) $link['href'] ) . $hint . '</a>';
				}
				$html .= '</div>';
			}
			return $html . '</div>';
		}
	}
}
