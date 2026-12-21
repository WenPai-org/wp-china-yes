<?php
/**
 * Overview quota list, tag feed, ad slot, and icon grid render implementations.
 *
 * @package Wenpai_Admin_UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_UI_Overview_Feeds', false ) ) {
	/**
	 * Overview quota list, tag feed, ad slot, and icon grid render implementations.
	 */
	trait Wenpai_Admin_UI_Overview_Feeds {

		/**
		 * Return auto-sorted scrollable service quota list markup (kit 0.13.0).
		 *
		 * High-consumption services automatically float to the top (when auto_sort is true),
		 * while unlimited / permanently-free items stay at the bottom without progress bars.
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items     Array of array{ name, usage, percent?: int|null, note?: string, tone?: string, action_label?: string, action_url?: string }.
		 *     @type bool   $auto_sort Sort descending by percent (null/unlimited last). Default true.
		 *     @type string $class     Extra classes.
		 *     @type array  $attrs     Extra attributes.
		 * }
		 * @return string
		 */
		private static function render_quota_list_html( $args = array() ) {
			$args      = self::args( $args, 'Wenpai_Admin_UI::quota_list' );
			$raw_items = isset( $args['items'] ) && is_array( $args['items'] ) ? array_values( $args['items'] ) : array();
			$auto_sort = ! isset( $args['auto_sort'] ) || (bool) $args['auto_sort'];
			if ( $auto_sort && count( $raw_items ) > 1 ) {
				$indexed = array();
				foreach ( $raw_items as $i => $row ) {
					if ( is_array( $row ) ) {
						$row['_idx'] = $i;
						$indexed[]   = $row;
					}
				}
				usort(
					$indexed,
					function ( $a, $b ) {
						$pa = isset( $a['percent'] ) && null !== $a['percent'] ? (int) $a['percent'] : -1;
						$pb = isset( $b['percent'] ) && null !== $b['percent'] ? (int) $b['percent'] : -1;
						if ( $pa !== $pb ) {
							return $pb <=> $pa;
						}
						return (int) $a['_idx'] <=> (int) $b['_idx'];
					}
				);
				$raw_items = $indexed;
			}

			$cls  = self::classes( array( 'wenpai-quota-scroll', self::extra_class( $args ) ) );
			$html = '<div class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '><ul class="wenpai-quota-list">';
			foreach ( $raw_items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$has_pct = isset( $item['percent'] ) && null !== $item['percent'] && '' !== (string) $item['percent'];
				$pct     = $has_pct ? max( 0, min( 100, (int) $item['percent'] ) ) : 0;
				$tone    = isset( $item['tone'] ) ? (string) $item['tone'] : '';
				if ( '' === $tone && $has_pct && $pct >= 85 ) {
					$tone = 'warn';
				}
				$icls  = self::classes( array( 'wenpai-quota-item', ( 'warn' === $tone || 'bad' === $tone ) ? 'is-' . $tone : '', ( $has_pct && $pct >= 100 ) ? 'is-full' : '' ) );
				$html .= '<li class="' . esc_attr( $icls ) . '">';
				$html .= '<div class="wenpai-quota-item__head">';
				$html .= '<span class="wenpai-quota-item__name">' . esc_html( isset( $item['name'] ) ? (string) $item['name'] : '' ) . '</span>';
				$html .= '<span class="wenpai-quota-item__num">' . esc_html( isset( $item['usage'] ) ? (string) $item['usage'] : '' ) . '</span>';
				$html .= '</div>';
				if ( $has_pct ) {
					$html .= '<div class="wenpai-quota-item__rail" aria-hidden="true"><i style="inline-size:' . (int) $pct . '%"></i></div>';
				}
				$note = isset( $item['note'] ) ? (string) $item['note'] : '';
				$albl = isset( $item['action_label'] ) ? (string) $item['action_label'] : '';
				$aurl = isset( $item['action_url'] ) ? (string) $item['action_url'] : '';
				if ( '' !== $note || ( '' !== $albl && '' !== $aurl ) ) {
					$html .= '<div class="wenpai-quota-item__foot">';
					$html .= '<span>' . esc_html( $note ) . '</span>';
					if ( '' !== $albl && '' !== $aurl ) {
						$html .= '<a class="wenpai-quota-item__act" href="' . esc_url( $aurl ) . '">' . esc_html( $albl ) . '</a>';
					}
					$html .= '</div>';
				}
				$html .= '</li>';
			}
			return $html . '</ul></div>';
		}

		/**
		 * Return single-line micro-tag timeline / feed / suggestion list markup (kit 0.13.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items      Array of array{ tag, tone?: string, title, url?: string, target?: string, note?: string, when?: string, action_html?: string, action_label?: string, action_url?: string, action_variant?: string, attrs?: array }.
		 *     @type bool   $scrollable Wrap list in .wenpai-tag-feed-scroll (5-row cap + vertical scroll). Default false.
		 *     @type array  $empty      Optional empty_state() args when items is empty.
		 *     @type string $class      Extra classes.
		 *     @type array  $attrs      Extra attributes.
		 * }
		 * @return string
		 */
		private static function render_tag_feed_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::tag_feed' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( array() === $items ) {
				return isset( $args['empty'] ) && is_array( $args['empty'] ) ? self::empty_state_html( $args['empty'] ) : '';
			}
			$scroll = ! empty( $args['scrollable'] );
			$cls    = self::classes( array( 'wenpai-tag-feed', self::extra_class( $args ) ) );
			$html   = ( $scroll ? '<div class="wenpai-tag-feed-scroll">' : '' ) . '<ul class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$tone   = isset( $item['tone'] ) ? (string) $item['tone'] : '';
				$tcls   = self::classes( array( 'wenpai-micro-tag', in_array( $tone, array( 'accent', 'warn', 'ok', 'bad' ), true ) ? 'is-' . $tone : '' ) );
				$iattrs = isset( $item['attrs'] ) && is_array( $item['attrs'] ) ? self::extra_attrs( array( 'attrs' => $item['attrs'] ) ) : '';
				$html  .= '<li' . $iattrs . '>';
				$html  .= '<span class="' . esc_attr( $tcls ) . '">' . esc_html( isset( $item['tag'] ) ? (string) $item['tag'] : '' ) . '</span>';
				$html  .= '<span class="wenpai-tag-feed__text">';
				$title  = isset( $item['title'] ) ? (string) $item['title'] : '';
				if ( isset( $item['url'] ) && '' !== (string) $item['url'] ) {
					$tgt   = ! empty( $item['target'] ) ? ' target="' . esc_attr( (string) $item['target'] ) . '" rel="noopener noreferrer"' : '';
					$html .= '<a href="' . esc_url( (string) $item['url'] ) . '"' . $tgt . '>' . esc_html( $title ) . '</a>';
				} else {
					$html .= '<span>' . esc_html( $title ) . '</span>';
				}
				if ( isset( $item['note'] ) && '' !== (string) $item['note'] ) {
					$html .= '<small>' . esc_html( (string) $item['note'] ) . '</small>';
				}
				$html .= '</span>';
				$html .= '<span class="wenpai-tag-feed__side">';
				if ( isset( $item['when'] ) && '' !== (string) $item['when'] ) {
					$html .= '<span>' . esc_html( (string) $item['when'] ) . '</span>';
				}
				if ( isset( $item['action_html'] ) && '' !== (string) $item['action_html'] ) {
					$html .= self::kses( (string) $item['action_html'], 'control' );
				} elseif ( isset( $item['action_label'], $item['action_url'] ) && '' !== (string) $item['action_label'] && '' !== (string) $item['action_url'] ) {
					$html .= self::button_html(
						array(
							'label'   => (string) $item['action_label'],
							'href'    => (string) $item['action_url'],
							'variant' => isset( $item['action_variant'] ) ? (string) $item['action_variant'] : 'secondary',
							'size'    => 'sm',
						)
					);
				}
				$html .= '</span></li>';
			}
			return $html . '</ul>' . ( $scroll ? '</div>' : '' );
		}

		/**
		 * Return compact cloud ad / white-label agency support slot card markup (kit 0.13.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type string $title         Card header title (default 「精选推荐」).
		 *     @type bool   $agency        True renders neutral white-label support card without pager or close button.
		 *     @type bool   $dismissible   Show × close button (default true when not agency).
		 *     @type string $dismiss_label Accessible title for close button (default 「隐藏推荐位」).
		 *     @type array  $slides        Array of array{ badge?: string, sub?: string, title, desc?: string, pills?: string[], foot_meta?: string, cta_label?: string, cta_url?: string, cta_target?: string }.
		 *     @type string $class         Extra classes on section.card.
		 *     @type array  $attrs         Extra attributes on section.card.
		 * }
		 * @return string
		 */
		private static function render_ad_slot_html( $args = array() ) {
			$args   = self::args( $args, 'Wenpai_Admin_UI::ad_slot' );
			$slides = isset( $args['slides'] ) && is_array( $args['slides'] ) ? array_values( $args['slides'] ) : array();
			if ( array() === $slides ) {
				return '';
			}
			$agency      = ! empty( $args['agency'] );
			$dismissible = ! $agency && ( ! isset( $args['dismissible'] ) || (bool) $args['dismissible'] );
			$title       = isset( $args['title'] ) && '' !== (string) $args['title'] ? (string) $args['title'] : ( $agency ? '技术支持与维护' : '精选推荐' );
			$close_lbl   = isset( $args['dismiss_label'] ) && '' !== (string) $args['dismiss_label'] ? (string) $args['dismiss_label'] : '隐藏推荐位';
			$count       = count( $slides );
			$first       = is_array( $slides[0] ) ? $slides[0] : array();

			$cls   = self::classes( array( 'card', 'wenpai-card--equal', 'wenpai-ad-slot', self::extra_class( $args ) ) );
			$html  = '<section class="' . esc_attr( $cls ) . '" data-wenpai-ad-slot' . self::extra_attrs( $args ) . '>';
			$html .= '<div class="card-head"><div><h2 class="card-title">' . esc_html( $title ) . '</h2></div>';
			if ( ( ! $agency && $count > 1 ) || $dismissible ) {
				$html .= '<div class="head-actions">';
				if ( ! $agency && $count > 1 ) {
					$html .= '<div class="wenpai-ad-pager">';
					$html .= '<button type="button" data-wenpai-ad-step="-1" aria-label="上一条">&#8249;</button>';
					$html .= '<span data-wenpai-ad-index>1 / ' . (int) $count . '</span>';
					$html .= '<button type="button" data-wenpai-ad-step="1" aria-label="下一条">&#8250;</button>';
					$html .= '</div>';
				}
				if ( $dismissible ) {
					$html .= '<button type="button" class="wenpai-ad-close" data-wenpai-ad-dismiss aria-label="' . esc_attr( $close_lbl ) . '" title="' . esc_attr( $close_lbl ) . '">&times;</button>';
				}
				$html .= '</div>';
			}
			$html .= '</div>';

			$html .= '<div class="wenpai-card__body"><div class="wenpai-view-panes">';
			foreach ( $slides as $idx => $slide ) {
				if ( ! is_array( $slide ) ) {
					continue;
				}
				$active = 0 === $idx;
				$pcls   = self::classes( array( 'wenpai-view-pane', $active ? '' : 'is-inactive' ) );
				$scls   = self::classes( array( 'wenpai-ad-stage', $agency ? 'is-neutral' : '' ) );
				$fmeta  = isset( $slide['foot_meta'] ) ? (string) $slide['foot_meta'] : '';
				$clbl   = isset( $slide['cta_label'] ) ? (string) $slide['cta_label'] : '';
				$curl   = isset( $slide['cta_url'] ) ? (string) $slide['cta_url'] : '';
				$html  .= '<div class="' . esc_attr( $pcls ) . '" data-wenpai-ad-slide="' . (int) $idx . '" data-wenpai-foot-meta="' . esc_attr( $fmeta ) . '" data-wenpai-cta-label="' . esc_attr( $clbl ) . '" data-wenpai-cta-url="' . esc_url( $curl ) . '"' . ( $active ? '' : ' inert' ) . '>';
				$html  .= '<div class="' . esc_attr( $scls ) . '">';
				$html  .= '<div class="wenpai-ad-stage__top">';
				if ( isset( $slide['badge'] ) && '' !== (string) $slide['badge'] ) {
					$bcls  = self::classes( array( 'wenpai-micro-tag', $agency ? '' : 'is-accent' ) );
					$html .= '<span class="' . esc_attr( $bcls ) . '">' . esc_html( (string) $slide['badge'] ) . '</span>';
				}
				if ( isset( $slide['sub'] ) && '' !== (string) $slide['sub'] ) {
					$html .= '<span class="wenpai-ad-stage__sub">' . esc_html( (string) $slide['sub'] ) . '</span>';
				}
				$html .= '</div>';
				$html .= '<div class="wenpai-ad-stage__body">';
				$html .= '<h3 class="wenpai-ad-stage__title">' . esc_html( isset( $slide['title'] ) ? (string) $slide['title'] : '' ) . '</h3>';
				if ( isset( $slide['desc'] ) && '' !== (string) $slide['desc'] ) {
					$html .= '<p class="wenpai-ad-stage__desc">' . esc_html( (string) $slide['desc'] ) . '</p>';
				}
				$html .= '</div>';
				if ( isset( $slide['pills'] ) && is_array( $slide['pills'] ) && array() !== $slide['pills'] ) {
					$html .= '<div class="wenpai-ad-stage__pills">';
					foreach ( $slide['pills'] as $pill ) {
						if ( is_scalar( $pill ) && '' !== (string) $pill ) {
							$html .= '<span class="wenpai-ad-pill">' . esc_html( (string) $pill ) . '</span>';
						}
					}
					$html .= '</div>';
				}
				$html .= '</div></div>';
			}
			$html .= '</div></div>';

			$first_meta = isset( $first['foot_meta'] ) ? (string) $first['foot_meta'] : '';
			$first_lbl  = isset( $first['cta_label'] ) ? (string) $first['cta_label'] : '';
			$first_url  = isset( $first['cta_url'] ) ? (string) $first['cta_url'] : '';
			$first_tgt  = ! empty( $first['cta_target'] ) ? ' target="' . esc_attr( (string) $first['cta_target'] ) . '" rel="noopener noreferrer"' : '';
			$html      .= '<div class="card-foot start">';
			$html      .= '<span class="meta" data-wenpai-ad-foot-meta>' . esc_html( $first_meta ) . '</span>';
			if ( '' !== $first_lbl && '' !== $first_url ) {
				$html .= '<a class="btn btn-ghost btn-sm" href="' . esc_url( $first_url ) . '"' . $first_tgt . ' data-wenpai-ad-foot-cta>' . esc_html( $first_lbl ) . '</a>';
			}
			$html .= '</div></section>';
			return $html;
		}

		/**
		 * Return icon-box launcher grid markup (kit 0.13.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items   Array of array{ label, icon?: string, icon_html?: string, href?: string, target?: string, dashed?: bool, state?: string, badge?: string, badge_tone?: string, title?: string, attrs?: array }.
		 *     @type int    $columns Grid columns on desktop (2, 3, 4, 5, or 6; default 4).
		 *     @type string $class   Extra classes.
		 *     @type array  $attrs   Extra attributes.
		 * }
		 * @return string
		 */
		private static function render_icon_grid_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::icon_grid' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			$cols  = isset( $args['columns'] ) ? (int) $args['columns'] : 4;
			if ( ! in_array( $cols, array( 2, 3, 4, 5, 6 ), true ) ) {
				$cols = 4;
			}
			$cls  = self::classes( array( 'wenpai-icon-grid', 4 !== $cols ? 'wenpai-icon-grid--' . $cols : '', self::extra_class( $args ) ) );
			$html = '<div class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$glyph = '';
				if ( isset( $item['icon_html'] ) && '' !== (string) $item['icon_html'] ) {
					$glyph = self::kses( (string) $item['icon_html'], 'svg' );
				} elseif ( isset( $item['icon'] ) && '' !== (string) $item['icon'] && class_exists( 'Wenpai_Admin_Icons', false ) ) {
					$glyph = Wenpai_Admin_Icons::svg( (string) $item['icon'] );
				}
				$badge = isset( $item['badge'] ) ? trim( (string) $item['badge'] ) : '';
				$btone = isset( $item['badge_tone'] ) && in_array( (string) $item['badge_tone'], array( 'ok', 'warn', 'accent' ), true ) ? (string) $item['badge_tone'] : '';
				$state = isset( $item['state'] ) && in_array( (string) $item['state'], array( 'ok', 'warn' ), true ) ? (string) $item['state'] : '';
				$mark  = '';
				if ( '' !== $badge ) {
					$mark = '<span class="' . esc_attr( self::classes( array( 'wenpai-icon-box__badge', '' !== $btone ? 'is-' . $btone : '' ) ) ) . '">' . esc_html( $badge ) . '</span>';
				} elseif ( '' !== $state ) {
					$mark = '<span class="wenpai-icon-box__dot is-' . esc_attr( $state ) . '" aria-hidden="true"></span>';
				}
				$bcls   = self::classes( array( 'wenpai-icon-box', ! empty( $item['dashed'] ) ? 'is-more' : '' ) );
				$iattrs = isset( $item['attrs'] ) && is_array( $item['attrs'] ) ? self::extra_attrs( array( 'attrs' => $item['attrs'] ) ) : '';
				$tattr  = isset( $item['title'] ) && '' !== (string) $item['title'] ? ' title="' . esc_attr( (string) $item['title'] ) . '"' : '';
				$label  = isset( $item['label'] ) ? (string) $item['label'] : '';
				$inner  = $mark . '<span class="wenpai-icon-box__glyph" aria-hidden="true">' . $glyph . '</span><span class="wenpai-icon-box__label">' . esc_html( $label ) . '</span>';
				if ( isset( $item['href'] ) && '' !== (string) $item['href'] ) {
					$tgt   = ! empty( $item['target'] ) ? ' target="' . esc_attr( (string) $item['target'] ) . '" rel="noopener noreferrer"' : '';
					$html .= '<a class="' . esc_attr( $bcls ) . '" href="' . esc_url( (string) $item['href'] ) . '"' . $tgt . $tattr . $iattrs . '>' . $inner . '</a>';
				} else {
					$html .= '<button type="button" class="' . esc_attr( $bcls ) . '"' . $tattr . $iattrs . '>' . $inner . '</button>';
				}
			}
			return $html . '</div>';
		}

		/**
		 * Return compact thumbnail action list markup (kit 0.15.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items Array of array{ thumb_url?: string, thumb_html?: string, href?: string, target?: string, title: string, title_suffix_html?: string, meta?: string, actions?: array, actions_html?: string }.
		 *     @type array  $empty Optional empty_state() args when items is empty.
		 *     @type string $class Extra classes on ul.wenpai-thumb-list.
		 *     @type array  $attrs Extra attributes on ul.wenpai-thumb-list.
		 * }
		 * @return string
		 */
		private static function render_thumb_list_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::thumb_list' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( array() === $items ) {
				return isset( $args['empty'] ) && is_array( $args['empty'] ) ? self::empty_state_html( $args['empty'] ) : '';
			}
			$cls  = self::classes( array( 'wenpai-thumb-list', self::extra_class( $args ) ) );
			$html = '<ul class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$href  = isset( $item['href'] ) ? (string) $item['href'] : '';
				$tgt   = ! empty( $item['target'] ) ? ' target="' . esc_attr( (string) $item['target'] ) . '" rel="noopener noreferrer"' : '';
				$thumb = '';
				if ( isset( $item['thumb_html'] ) && '' !== (string) $item['thumb_html'] ) {
					$thumb = self::kses( (string) $item['thumb_html'], 'post' );
				} elseif ( isset( $item['thumb_url'] ) && '' !== (string) $item['thumb_url'] ) {
					$thumb = '<img src="' . esc_url( (string) $item['thumb_url'] ) . '" alt="" loading="lazy" decoding="async">';
				}
				$html .= '<li class="wenpai-thumb-list__row">';
				if ( '' !== $thumb ) {
					if ( '' !== $href ) {
						$html .= '<a class="wenpai-thumb-list__thumb" href="' . esc_url( $href ) . '"' . $tgt . ' aria-hidden="true" tabindex="-1">' . $thumb . '</a>';
					} else {
						$html .= '<span class="wenpai-thumb-list__thumb" aria-hidden="true">' . $thumb . '</span>';
					}
				}
				$title  = isset( $item['title'] ) ? (string) $item['title'] : '';
				$suffix = isset( $item['title_suffix_html'] ) && '' !== (string) $item['title_suffix_html']
					? self::kses( (string) $item['title_suffix_html'], 'post' )
					: '';
				$html  .= '<div class="wenpai-thumb-list__main">';
				$html  .= '<div class="wenpai-thumb-list__title"><span>' . esc_html( $title ) . '</span>' . $suffix . '</div>';
				if ( isset( $item['meta'] ) && '' !== (string) $item['meta'] ) {
					$html .= '<div class="wenpai-thumb-list__meta">' . esc_html( (string) $item['meta'] ) . '</div>';
				}
				$html .= '</div>';

				$acts = '';
				if ( isset( $item['actions'] ) && is_array( $item['actions'] ) ) {
					foreach ( $item['actions'] as $btn ) {
						if ( is_array( $btn ) ) {
							$btn   = array_merge(
								array(
									'variant' => 'ghost',
									'size'    => 'sm',
								),
								$btn
							);
							$acts .= self::button_html( $btn );
						}
					}
				}
				if ( isset( $item['actions_html'] ) && '' !== (string) $item['actions_html'] ) {
					$acts .= self::kses( (string) $item['actions_html'], 'post' );
				}
				if ( '' !== $acts ) {
					$html .= '<div class="wenpai-thumb-list__acts">' . $acts . '</div>';
				}
				$html .= '</li>';
			}
			return $html . '</ul>';
		}

		/**
		 * Return compact clickable pending-items queue or empty hint box markup (kit 0.15.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items      Array of array{ title: string, sub?: string, cta?: string, href?: string, target?: string }.
		 *     @type string $empty_hint Optional subtle hint box copy rendered when items is empty.
		 *     @type string $class      Extra classes.
		 *     @type array  $attrs      Extra attributes.
		 * }
		 * @return string
		 */
		private static function render_mini_queue_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::mini_queue' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( array() === $items ) {
				$hint = isset( $args['empty_hint'] ) ? (string) $args['empty_hint'] : '';
				if ( '' === $hint ) {
					return '';
				}
				$hcls = self::classes( array( 'wenpai-hint-box', self::extra_class( $args ) ) );
				return '<div class="' . esc_attr( $hcls ) . '"' . self::extra_attrs( $args ) . '>' . esc_html( $hint ) . '</div>';
			}
			$cls  = self::classes( array( 'wenpai-mini-queue', self::extra_class( $args ) ) );
			$html = '<div class="' . esc_attr( $cls ) . '"' . self::extra_attrs( $args ) . '>';
			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$title = isset( $item['title'] ) ? (string) $item['title'] : '';
				$sub   = isset( $item['sub'] ) ? (string) $item['sub'] : '';
				$cta   = isset( $item['cta'] ) ? (string) $item['cta'] : '';
				$href  = isset( $item['href'] ) ? (string) $item['href'] : '';
				$inner = '<span class="wenpai-mini-queue__body"><strong class="wenpai-mini-queue__title">' . esc_html( $title ) . '</strong>';
				if ( '' !== $sub ) {
					$inner .= '<small class="wenpai-mini-queue__sub">' . esc_html( $sub ) . '</small>';
				}
				$inner .= '</span>';
				if ( '' !== $cta ) {
					$inner .= '<em class="wenpai-mini-queue__cta">' . esc_html( $cta ) . '</em>';
				}
				if ( '' !== $href ) {
					$tgt   = ! empty( $item['target'] ) ? ' target="' . esc_attr( (string) $item['target'] ) . '" rel="noopener noreferrer"' : '';
					$html .= '<a class="wenpai-mini-queue__item" href="' . esc_url( $href ) . '"' . $tgt . '>' . $inner . '</a>';
				} else {
					$html .= '<div class="wenpai-mini-queue__item">' . $inner . '</div>';
				}
			}
			return $html . '</div>';
		}

		/**
		 * Return seamless 2-column hairline entry/capability grid card markup (kit 0.15.0).
		 *
		 * @param array $args {
		 *     Helper arguments.
		 *
		 *     @type array  $items      Array of array{ icon?: string, icon_html?: string, title: string, desc?: string, meta?: string, meta_tone?: string, href?: string, target?: string }.
		 *     @type string $aria_label Accessible section label.
		 *     @type string $class      Extra classes on section.card.
		 *     @type array  $attrs      Extra attributes on section.card.
		 * }
		 * @return string
		 */
		private static function render_cell_grid_html( $args = array() ) {
			$args  = self::args( $args, 'Wenpai_Admin_UI::cell_grid' );
			$items = isset( $args['items'] ) && is_array( $args['items'] ) ? $args['items'] : array();
			if ( array() === $items ) {
				return '';
			}
			$label = isset( $args['aria_label'] ) ? (string) $args['aria_label'] : '';
			$skip  = '' !== $label ? array( 'aria-label' ) : array();
			$cls   = self::classes( array( 'card', 'wenpai-cell-grid', self::extra_class( $args ) ) );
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
				$meta  = isset( $item['meta'] ) ? (string) $item['meta'] : '';
				$mtone = isset( $item['meta_tone'] ) && in_array( (string) $item['meta_tone'], array( 'warn', 'ok', 'bad' ), true ) ? (string) $item['meta_tone'] : '';
				$href  = isset( $item['href'] ) ? (string) $item['href'] : '';
				$inner = '<div class="wenpai-cell-grid__head">';
				if ( '' !== $icon ) {
					$inner .= '<span class="wenpai-cell-grid__ico" aria-hidden="true">' . $icon . '</span>';
				}
				$inner .= '<span class="wenpai-cell-grid__title">' . esc_html( $title ) . '</span>';
				if ( '' !== $meta ) {
					$mcls   = self::classes( array( 'wenpai-cell-grid__meta', '' !== $mtone ? 'is-' . $mtone : '' ) );
					$inner .= '<span class="' . esc_attr( $mcls ) . '">' . esc_html( $meta ) . '</span>';
				}
				$inner .= '</div>';
				if ( '' !== $desc ) {
					$inner .= '<p class="wenpai-cell-grid__desc">' . esc_html( $desc ) . '</p>';
				}
				if ( '' !== $href ) {
					$tgt   = ! empty( $item['target'] ) ? ' target="' . esc_attr( (string) $item['target'] ) . '" rel="noopener noreferrer"' : '';
					$html .= '<a class="wenpai-cell-grid__item" href="' . esc_url( $href ) . '"' . $tgt . '>' . $inner . '</a>';
				} else {
					$html .= '<div class="wenpai-cell-grid__item">' . $inner . '</div>';
				}
			}
			return $html . '</section>';
		}
	}
}
