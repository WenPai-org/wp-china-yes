<?php
/**
 * Savebar and overview hub components: drawer toggle, stat hub, view tabs/panes, metric tiles, quota list, tag feed, ad slot, and icon grid.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-ui-overview-feeds.php';

if ( ! trait_exists( 'Wenpai_Admin_UI_Overview', false ) ) {
	/**
	 * Savebar and overview hub components: drawer toggle, stat hub, view tabs/panes, metric tiles, quota list, tag feed, ad slot, and icon grid.
	 */
	trait Wenpai_Admin_UI_Overview {

		use Wenpai_Admin_UI_Overview_Feeds;

		/**
		 * Echo a sticky dirty-form save bar for multi-field settings forms (kit 0.12.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function savebar( $args = array() ) {
			self::emit( self::savebar_html( $args ) );
		}

		/**
		 * Return sticky dirty-form save bar markup (kit 0.12.0).
		 *
		 * Hidden until an input inside the enclosing form (or [data-wenpai-savebar-for] target form)
		 * differs from its initial value. Gives multi-field forms one consistent explicit-save contract.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $message      Prompt text (default 「有未保存的设置更改」).
		 *     @type string $reset_label  Reset button label (default 「放弃更改」; '' omits reset button).
		 *     @type string $submit_label Submit button label (default 「保存设置」).
		 *     @type string $busy_label   Optional data-wenpai-busy label on submit button.
		 *     @type string $form         Optional target form id when rendered outside <form>.
		 *     @type bool   $sticky_dirty Emit data-wenpai-sticky-dirty="1" for enhanced dirty reveal (kit 0.17.0).
		 *     @type string $class        Extra classes.
		 *     @type array  $attrs        Extra attributes.
		 * }
		 * @return string
		 */
		public static function savebar_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::savebar' );
			$msg    = isset( $args['message'] ) && '' !== (string) $args['message'] ? (string) $args['message'] : '有未保存的设置更改';
			$reset  = array_key_exists( 'reset_label', $args ) ? (string) $args['reset_label'] : '放弃更改';
			$submit = isset( $args['submit_label'] ) && '' !== (string) $args['submit_label'] ? (string) $args['submit_label'] : '保存设置';
			$form   = isset( $args['form'] ) ? (string) $args['form'] : '';
			$cls    = self::classes( array( 'wenpai-savebar', self::extra_class( $args ) ) );
			$f_attr = '' !== $form ? ' data-wenpai-savebar-for="' . esc_attr( $form ) . '"' : '';
			$s_attr = ! empty( $args['sticky_dirty'] ) ? ' data-wenpai-sticky-dirty="1"' : '';
			$html   = '<div class="' . esc_attr( $cls ) . '" data-wenpai-savebar' . $f_attr . $s_attr . self::extra_attrs( $args, array( 'hidden' ) ) . ' hidden>';
			$html  .= '<span class="wenpai-savebar__msg">' . esc_html( $msg ) . '</span>';
			$html  .= '<div class="wenpai-savebar__actions">';
			if ( '' !== $reset ) {
				$html .= '<button type="reset" class="btn btn-ghost"' . ( '' !== $form ? ' form="' . esc_attr( $form ) . '"' : '' ) . ' data-wenpai-savebar-reset>' . esc_html( $reset ) . '</button>';
			}
			$btn_args = array(
				'type'    => 'submit',
				'variant' => 'primary',
				'label'   => $submit,
			);
			if ( '' !== $form ) {
				$btn_args['form'] = $form;
			}
			if ( ! empty( $args['busy_label'] ) ) {
				$btn_args['busy_label'] = (string) $args['busy_label'];
			}
			$html .= self::button_html( $btn_args );
			$html .= '</div></div>';
			return $html;
		}

		/**
		 * Echo an inline lede drawer trigger button for stat_hub() (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function drawer_toggle( $args = array() ) {
			self::emit( self::drawer_toggle_html( $args ) );
		}

		/**
		 * Return an inline lede drawer trigger button (e.g. 「通道详情 ▾」) wired to stat_hub() (kit 0.13.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $target      Target drawer id (matches stat_hub drawer_id).
		 *     @type string $label       Closed label (default 「通道详情」).
		 *     @type string $open_label  Expanded label (default 「收起通道」).
		 *     @type bool   $open        Initial expanded state. Default false.
		 *     @type string $class       Extra classes.
		 *     @type array  $attrs       Extra attributes.
		 * }
		 * @return string
		 */
		public static function drawer_toggle_html( $args = array() ) {
			$args       = self::args( $args, 'Wenpai_Admin_UI::drawer_toggle' );
			$target     = isset( $args['target'] ) ? sanitize_html_class( (string) $args['target'] ) : '';
			$label      = isset( $args['label'] ) && '' !== (string) $args['label'] ? (string) $args['label'] : '通道详情';
			$open_label = isset( $args['open_label'] ) && '' !== (string) $args['open_label'] ? (string) $args['open_label'] : '收起通道';
			$open       = ! empty( $args['open'] );
			$chevron    = class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( 'chevron-down' ) : '';
			$cls        = self::classes( array( 'wenpai-lede-toggle', $open ? 'is-open' : '', self::extra_class( $args ) ) );
			$html       = '<button type="button" class="' . esc_attr( $cls ) . '"';
			if ( '' !== $target ) {
				$html .= ' data-wenpai-drawer-toggle="' . esc_attr( $target ) . '" aria-controls="' . esc_attr( $target ) . '"';
			}
			$html .= ' aria-expanded="' . ( $open ? 'true' : 'false' ) . '"';
			$html .= ' data-wenpai-label-closed="' . esc_attr( $label ) . '" data-wenpai-label-open="' . esc_attr( $open_label ) . '"';
			$html .= self::extra_attrs( $args );
			$html .= '><span data-wenpai-toggle-text>' . esc_html( $open ? $open_label : $label ) . '</span>' . $chevron . '</button>';
			return $html;
		}

		/**
		 * Echo a silent-when-healthy statbar hub card with anomaly alert strip and flush channel drawer (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function stat_hub( $args = array() ) {
			self::emit( self::stat_hub_html( $args ) );
		}

		/**
		 * Return stat_hub markup: 4-col numeric statbar + optional warm fallback strip + flush expandable channel grid (kit 0.13.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $stats          Items passed to statbar_html().
		 *     @type string $drawer_id      DOM id for the expandable drawer (default 'wenpai-stat-drawer').
		 *     @type array  $alert          Optional array{ visible?: bool, text?: string, action_label?: string }.
		 *     @type array  $channels       Channel cells: array of array{ label, value, tone?, attrs?, value_attrs? }.
		 *     @type string $collapse_label Collapse button text in the last channel cell (default 「收起」).
		 *     @type bool   $open           Initial open state for the channel drawer. Default false.
		 *     @type string $class          Extra classes on section.card.
		 *     @type array  $attrs          Extra attributes on section.card.
		 * }
		 * @return string
		 */
		public static function stat_hub_html( $args = array() ) {
			$args           = self::args( $args, 'Wenpai_Admin_UI::stat_hub' );
			$stats          = isset( $args['stats'] ) && is_array( $args['stats'] ) ? $args['stats'] : array();
			$drawer_id      = isset( $args['drawer_id'] ) && '' !== (string) $args['drawer_id'] ? sanitize_html_class( (string) $args['drawer_id'] ) : 'wenpai-stat-drawer';
			$channels       = isset( $args['channels'] ) && is_array( $args['channels'] ) ? array_values( $args['channels'] ) : array();
			$open           = ! empty( $args['open'] );
			$alert          = isset( $args['alert'] ) && is_array( $args['alert'] ) ? $args['alert'] : array();
			$alert_visible  = ! empty( $alert['visible'] );
			$alert_text     = isset( $alert['text'] ) ? (string) $alert['text'] : '';
			$alert_act      = isset( $alert['action_label'] ) && '' !== (string) $alert['action_label'] ? (string) $alert['action_label'] : '展开查看';
			$collapse_label = isset( $args['collapse_label'] ) && '' !== (string) $args['collapse_label'] ? (string) $args['collapse_label'] : '收起';
			$chevron        = class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( 'chevron-down' ) : '';
			$has_bottom     = $open || ( $alert_visible && '' !== $alert_text );

			$cls   = self::classes( array( 'card', 'wenpai-stat-hub', $has_bottom ? 'has-drawer-visible' : '', self::extra_class( $args ) ) );
			$html  = '<section class="' . esc_attr( $cls ) . '" data-wenpai-stat-hub="' . esc_attr( $drawer_id ) . '"' . self::extra_attrs( $args ) . '>';
			$html .= self::statbar_html( array( 'items' => $stats ) );

			if ( '' !== $alert_text || $alert_visible ) {
				$show_bar = $alert_visible && ! $open;
				$acls     = self::classes( array( 'wenpai-stat-hub__alert', $show_bar ? 'is-visible' : '' ) );
				$html    .= '<button type="button" class="' . esc_attr( $acls ) . '" data-wenpai-drawer-open="' . esc_attr( $drawer_id ) . '" data-wenpai-has-issue="' . ( $alert_visible ? '1' : '0' ) . '">';
				$html    .= '<span class="wenpai-stat-hub__alert-lead"><i class="wenpai-stat-hub__dot" aria-hidden="true"></i><span data-wenpai-alert-text>' . esc_html( $alert_text ) . '</span></span>';
				$html    .= '<span class="wenpai-stat-hub__alert-act">' . esc_html( $alert_act ) . $chevron . '</span>';
				$html    .= '</button>';
			}

			if ( array() !== $channels ) {
				$dcls  = self::classes( array( 'wenpai-stat-hub__drawer', $open ? 'is-open' : '' ) );
				$html .= '<div class="' . esc_attr( $dcls ) . '" id="' . esc_attr( $drawer_id ) . '" data-wenpai-drawer' . ( $open ? '' : ' hidden' ) . '>';
				$last  = count( $channels ) - 1;
				foreach ( $channels as $idx => $ch ) {
					if ( ! is_array( $ch ) ) {
						continue;
					}
					$tone   = isset( $ch['tone'] ) ? (string) $ch['tone'] : '';
					$ccls   = self::classes( array( 'wenpai-stat-hub__cell', ( 'warn' === $tone || 'bad' === $tone ) ? 'is-' . $tone : '' ) );
					$cattrs = isset( $ch['attrs'] ) && is_array( $ch['attrs'] ) ? self::extra_attrs( array( 'attrs' => $ch['attrs'] ) ) : '';
					$vattrs = isset( $ch['value_attrs'] ) && is_array( $ch['value_attrs'] ) ? self::extra_attrs( array( 'attrs' => $ch['value_attrs'] ) ) : '';
					$html  .= '<div class="' . esc_attr( $ccls ) . '"' . $cattrs . '>';
					$html  .= '<div class="wenpai-stat-hub__cell-head">';
					$html  .= '<span class="wenpai-stat-hub__k"><i aria-hidden="true"></i>' . esc_html( isset( $ch['label'] ) ? (string) $ch['label'] : '' ) . '</span>';
					if ( $idx === $last ) {
						$html .= '<button type="button" class="wenpai-stat-hub__collapse" data-wenpai-drawer-close="' . esc_attr( $drawer_id ) . '">' . esc_html( $collapse_label ) . $chevron . '</button>';
					}
					$html  .= '</div>';
					$ch_kpi = self::classify_kpi_value( $ch );
					$ch_cls = self::classes(
						array(
							'wenpai-stat-hub__v',
							'empty' === $ch_kpi['kind'] ? 'is-empty' : '',
							'zero' === $ch_kpi['kind'] ? 'is-zero' : '',
						)
					);
					$html  .= '<span class="' . esc_attr( $ch_cls ) . '"' . $vattrs . '>' . esc_html( $ch_kpi['display'] ) . '</span>';
					$html  .= '</div>';
				}
				$html .= '</div>';
			}

			return $html . '</section>';
		}

		/**
		 * Echo card-header segmented view tabs wired to view_panes() (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function view_tabs( $args = array() ) {
			self::emit( self::view_tabs_html( $args ) );
		}

		/**
		 * Return card-header segmented view tabs markup (kit 0.13.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $group      Shared group name matching view_panes() group.
		 *     @type string $aria_label Accessible tablist label.
		 *     @type array  $items      Array of array{ id, label, active?: bool, card_title?: string, foot_meta?: string, foot_label?: string, foot_href?: string }.
		 *     @type string $class      Extra classes.
		 *     @type array  $attrs      Extra attributes.
		 * }
		 * @return string
		 */
		public static function view_tabs_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::view_tabs' );
			$group = isset( $args['group'] ) ? sanitize_key( (string) $args['group'] ) : 'default';
			$label = isset( $args['aria_label'] ) ? (string) $args['aria_label'] : '';
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$cls   = self::classes( array( 'wenpai-seg-tabs', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $cls ) . '" role="tablist" data-wenpai-tabs="' . esc_attr( $group ) . '"';
			if ( '' !== $label ) {
				$html .= ' aria-label="' . esc_attr( $label ) . '"';
			}
			$html .= self::extra_attrs( $args ) . '>';
			foreach ( $items as $idx => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$id     = isset( $item['id'] ) ? sanitize_key( (string) $item['id'] ) : 'tab-' . (int) $idx;
				$active = ! empty( $item['active'] );
				$html  .= '<button type="button" role="tab" class="' . ( $active ? 'is-active' : '' ) . '" aria-selected="' . ( $active ? 'true' : 'false' ) . '" data-wenpai-tab="' . esc_attr( $id ) . '"';
				if ( isset( $item['card_title'] ) && '' !== (string) $item['card_title'] ) {
					$html .= ' data-wenpai-card-title="' . esc_attr( (string) $item['card_title'] ) . '"';
				}
				if ( isset( $item['foot_meta'] ) ) {
					$html .= ' data-wenpai-foot-meta="' . esc_attr( (string) $item['foot_meta'] ) . '"';
				}
				if ( isset( $item['foot_label'] ) ) {
					$html .= ' data-wenpai-foot-label="' . esc_attr( (string) $item['foot_label'] ) . '"';
				}
				if ( isset( $item['foot_href'] ) ) {
					$html .= ' data-wenpai-foot-href="' . esc_url( (string) $item['foot_href'] ) . '"';
				}
				$html .= '>' . esc_html( isset( $item['label'] ) ? (string) $item['label'] : '' ) . '</button>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo zero-jump overlapping view panes (grid-area: 1/1) paired with view_tabs() (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function view_panes( $args = array() ) {
			self::emit( self::view_panes_html( $args ) );
		}

		/**
		 * Return zero-jump overlapping view panes markup (kit 0.13.0).
		 *
		 * Inactive panes stay in the same CSS Grid cell with visibility:hidden so switching
		 * tabs never alters card height or page scroll position.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $group Shared group name matching view_tabs() group.
		 *     @type array  $panes Array of array{ id, html, active?: bool }.
		 *     @type string $class Extra classes on .wenpai-view-panes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function view_panes_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::view_panes' );
			$group = isset( $args['group'] ) ? sanitize_key( (string) $args['group'] ) : 'default';
			$panes = isset( $args['panes'] ) && is_array( $args['panes'] ) ? $args['panes'] : array();
			$cls   = self::classes( array( 'wenpai-view-panes', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $cls ) . '" data-wenpai-panes="' . esc_attr( $group ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $panes as $idx => $pane ) {
				if ( ! is_array( $pane ) ) {
					continue;
				}
				$id     = isset( $pane['id'] ) ? sanitize_key( (string) $pane['id'] ) : 'pane-' . (int) $idx;
				$active = ! empty( $pane['active'] );
				$pcls   = self::classes( array( 'wenpai-view-pane', $active ? '' : 'is-inactive' ) );
				$html  .= '<div class="' . esc_attr( $pcls ) . '" role="tabpanel" data-wenpai-pane="' . esc_attr( $id ) . '"' . ( $active ? '' : ' inert' ) . '>';
				$html  .= isset( $pane['html'] ) ? self::kses( (string) $pane['html'], 'pane' ) : '';
				$html  .= '</div>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo a 2x2 soft-surface metric tile grid (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function metric_tiles( $args = array() ) {
			self::emit( self::metric_tiles_html( $args ) );
		}

		/**
		 * Return 2x2 soft-surface metric tile grid markup (kit 0.13.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items Array of array{ label, badge?: string, value, unit?: string, sub?: string, tone?: string, attrs?: array, value_attrs?: array, sub_attrs?: array }.
		 *     @type string $class Extra classes.
		 *     @type array  $attrs Extra attributes.
		 * }
		 * @return string
		 */
		public static function metric_tiles_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::metric_tiles' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$cls   = self::classes( array( 'wenpai-metric-tiles', self::extra_class( $args ) ) );
			$html  = '<div class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$tone   = isset( $item['tone'] ) ? (string) $item['tone'] : '';
				$tcls   = self::classes( array( 'wenpai-metric-tile', ( 'warn' === $tone || 'bad' === $tone ) ? 'is-' . $tone : '' ) );
				$iattrs = isset( $item['attrs'] ) && is_array( $item['attrs'] ) ? self::extra_attrs( array( 'attrs' => $item['attrs'] ) ) : '';
				$vattrs = isset( $item['value_attrs'] ) && is_array( $item['value_attrs'] ) ? self::extra_attrs( array( 'attrs' => $item['value_attrs'] ) ) : '';
				$sattrs = isset( $item['sub_attrs'] ) && is_array( $item['sub_attrs'] ) ? self::extra_attrs( array( 'attrs' => $item['sub_attrs'] ) ) : '';
				$html  .= '<div class="' . esc_attr( $tcls ) . '"' . $iattrs . '>';
				$html  .= '<div class="wenpai-metric-tile__head">';
				$html  .= '<span class="wenpai-metric-tile__name">' . esc_html( isset( $item['label'] ) ? (string) $item['label'] : '' ) . '</span>';
				if ( isset( $item['badge'] ) && '' !== (string) $item['badge'] ) {
					$html .= '<span class="wenpai-metric-tile__badge">' . esc_html( (string) $item['badge'] ) . '</span>';
				}
				$html .= '</div>';
				$kpi   = self::classify_kpi_value( $item );
				$vcls  = self::classes(
					array(
						'wenpai-metric-tile__val',
						'empty' === $kpi['kind'] ? 'is-empty' : '',
						'zero' === $kpi['kind'] ? 'is-zero' : '',
						'text' === $kpi['kind'] ? 'wenpai-metric__val--text' : '',
					)
				);
				$html .= '<div class="' . esc_attr( $vcls ) . '"' . $vattrs . '>' . esc_html( $kpi['display'] );
				if ( 'empty' !== $kpi['kind'] && isset( $item['unit'] ) && '' !== (string) $item['unit'] ) {
					$html .= '<small>' . esc_html( (string) $item['unit'] ) . '</small>';
				}
				$html .= '</div>';
				$sub   = isset( $item['sub'] ) && '' !== (string) $item['sub'] ? (string) $item['sub'] : '';
				if ( 'empty' === $kpi['kind'] && '' === $sub && isset( $item['empty_text'] ) && '' !== (string) $item['empty_text'] ) {
					$sub = (string) $item['empty_text'];
				}
				if ( '' !== $sub ) {
					$html .= '<span class="wenpai-metric-tile__sub"' . $sattrs . '><i aria-hidden="true"></i><span>' . esc_html( $sub ) . '</span></span>';
				}
				$html .= '</div>';
			}
			return $html . '</div>';
		}

		/**
		 * Echo an auto-sorted scrollable service quota list (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function quota_list( $args = array() ) {
			self::emit( self::quota_list_html( $args ) );
		}

		/**
		 * Delegate to render_quota_list_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function quota_list_html( $args = array() ) {
			return self::render_quota_list_html( $args );
		}

		/**
		 * Echo a single-line micro-tag timeline / notice / suggestion list (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function tag_feed( $args = array() ) {
			self::emit( self::tag_feed_html( $args ) );
		}

		/**
		 * Delegate to render_tag_feed_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function tag_feed_html( $args = array() ) {
			return self::render_tag_feed_html( $args );
		}

		/**
		 * Echo a compact 20rem cloud ad / white-label agency support slot card (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function ad_slot( $args = array() ) {
			self::emit( self::ad_slot_html( $args ) );
		}

		/**
		 * Delegate to render_ad_slot_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function ad_slot_html( $args = array() ) {
			return self::render_ad_slot_html( $args );
		}

		/**
		 * Echo an icon-box launcher grid for lightweight tools and ecosystem mini-apps (kit 0.13.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function icon_grid( $args = array() ) {
			self::emit( self::icon_grid_html( $args ) );
		}

		/**
		 * Delegate to render_icon_grid_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function icon_grid_html( $args = array() ) {
			return self::render_icon_grid_html( $args );
		}

		/**
		 * Echo a seamless horizontal quick-action bar card (kit 0.15.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function quick_bar( $args = array() ) {
			self::emit( self::quick_bar_html( $args ) );
		}

		/**
		 * Return seamless horizontal quick-action bar card markup (kit 0.15.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items      Array of array{ icon?: string, icon_html?: string, title: string, desc?: string, href?: string, target?: string }.
		 *     @type int    $columns    Grid columns on desktop (2, 3, or 4; default 3).
		 *     @type string $aria_label Accessible section label.
		 *     @type string $class      Extra classes on section.card.
		 *     @type array  $attrs      Extra attributes on section.card.
		 * }
		 * @return string
		 */
		public static function quick_bar_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::quick_bar' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( array() === $items ) {
				return '';
			}
			$cols = isset( $args['columns'] ) ? (int) $args['columns'] : 3;
			if ( ! in_array( $cols, array( 2, 3, 4 ), true ) ) {
				$cols = 3;
			}
			$label = isset( $args['aria_label'] ) ? (string) $args['aria_label'] : '';
			$skip  = '' !== $label ? array( 'aria-label' ) : array();
			$cls   = self::classes( array( 'card', 'wenpai-quick-bar', 3 !== $cols ? 'wenpai-quick-bar--' . $cols : '', self::extra_class( $args ) ) );
			$html  = '<section class="' . esc_attr( $cls ) . '"';
			if ( '' !== $label ) {
				$html .= ' aria-label="' . esc_attr( $label ) . '"';
			}
			$html .= self::extra_attrs( $args, $skip ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$icon = '';
				if ( isset( $item['icon_html'] ) && '' !== (string) $item['icon_html'] ) {
					$icon = self::kses( (string) $item['icon_html'], 'svg' );
				} elseif ( isset( $item['icon'] ) && '' !== (string) $item['icon'] ) {
					$icon = self::icon_svg( (string) $item['icon'] );
				}
				$title = isset( $item['title'] ) ? (string) $item['title'] : '';
				$desc  = isset( $item['desc'] ) ? (string) $item['desc'] : '';
				$href  = isset( $item['href'] ) ? (string) $item['href'] : '';
				$inner = $icon . '<span class="wenpai-quick-bar__body"><strong>' . esc_html( $title ) . '</strong>';
				if ( '' !== $desc ) {
					$inner .= '<small>' . esc_html( $desc ) . '</small>';
				}
				$inner .= '</span>';
				if ( '' !== $href ) {
					$tgt   = ! empty( $item['target'] ) ? ' target="' . esc_attr( (string) $item['target'] ) . '" rel="noopener noreferrer"' : '';
					$html .= '<a class="wenpai-quick-bar__item" href="' . esc_url( $href ) . '"' . $tgt . '>' . $inner . '</a>';
				} else {
					$html .= '<div class="wenpai-quick-bar__item">' . $inner . '</div>';
				}
			}
			return $html . '</section>';
		}

		/**
		 * Echo a seamless 2-column hairline entry/capability grid card (kit 0.15.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function cell_grid( $args = array() ) {
			self::emit( self::cell_grid_html( $args ) );
		}

		/**
		 * Delegate to render_cell_grid_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function cell_grid_html( $args = array() ) {
			return self::render_cell_grid_html( $args );
		}

		/**
		 * Echo a compact thumbnail action list (kit 0.15.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function thumb_list( $args = array() ) {
			self::emit( self::thumb_list_html( $args ) );
		}

		/**
		 * Delegate to render_thumb_list_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function thumb_list_html( $args = array() ) {
			return self::render_thumb_list_html( $args );
		}

		/**
		 * Echo a compact clickable pending-items queue or empty hint box (kit 0.15.0).
		 *
		 * @param array $args Arguments.
		 */
		public static function mini_queue( $args = array() ) {
			self::emit( self::mini_queue_html( $args ) );
		}

		/**
		 * Delegate to render_mini_queue_html().
		 *
		 * @param array $args Arguments.
		 * @return string
		 */
		public static function mini_queue_html( $args = array() ) {
			return self::render_mini_queue_html( $args );
		}
	}
}
