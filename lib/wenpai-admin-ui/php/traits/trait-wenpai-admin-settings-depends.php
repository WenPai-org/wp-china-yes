<?php
/**
 * Declarative depends_on condition tree normalization and evaluation.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Wenpai_Admin_Settings_Depends', false ) ) {
	/**
	 * Declarative depends_on condition tree normalization and evaluation.
	 */
	trait Wenpai_Admin_Settings_Depends {

		// --- depends_on ---

		/**
		 * Normalize depends_on into a condition tree.
		 *
		 * Accepted: one condition array( field, value, not ); a list (all must
		 * hold); or a group array( 'mode' => hide|disable, 'relation' => AND|OR,
		 * 'rules' => array( conditions or nested groups ) ).
		 *
		 * @param mixed $dep Schema value.
		 * @return array|null Group array( mode, relation, rules ) or null.
		 */
		private static function dep_tree( $dep ) {
			if ( empty( $dep ) || ! is_array( $dep ) ) {
				return null;
			}
			$mode = isset( $dep['mode'] ) && in_array( $dep['mode'], array( 'hide', 'disable', 'exclude' ), true ) ? $dep['mode'] : 'hide';
			$node = self::dep_node( $dep );
			if ( null === $node ) {
				return null;
			}
			if ( ! isset( $node['rules'] ) ) {
				$node = array(
					'relation' => 'AND',
					'rules'    => array( $node ),
					'reason'   => '',
				);
			}
			$node['mode'] = $mode;
			return $node;
		}

		/**
		 * Normalize one node of a depends_on tree.
		 *
		 * @param mixed $n Condition, list or group.
		 * @return array|null
		 */
		private static function dep_node( $n ) {
			if ( ! is_array( $n ) ) {
				return null;
			}
			if ( isset( $n['field'] ) ) {
				$vals = array_key_exists( 'value', $n ) ? $n['value'] : true;
				$norm = array();
				foreach ( ( is_array( $vals ) ? $vals : array( $vals ) ) as $x ) {
					$norm[] = is_bool( $x ) ? ( $x ? '1' : '0' ) : (string) $x;
				}
				return array(
					'field'  => (string) $n['field'],
					'value'  => $norm,
					'not'    => ! empty( $n['not'] ),
					'reason' => isset( $n['reason'] ) ? (string) $n['reason'] : '',
				);
			}
			$relation = isset( $n['relation'] ) && 'OR' === strtoupper( (string) $n['relation'] ) ? 'OR' : 'AND';
			$list     = $n;
			if ( isset( $n['any'] ) && is_array( $n['any'] ) ) {
				$relation = 'OR';
				$list     = $n['any'];
			} elseif ( isset( $n['all'] ) && is_array( $n['all'] ) ) {
				$relation = 'AND';
				$list     = $n['all'];
			} elseif ( isset( $n['rules'] ) && is_array( $n['rules'] ) ) {
				$list = $n['rules'];
			}
			$rules = array();
			foreach ( $list as $k => $child ) {
				if ( in_array( $k, array( 'mode', 'relation', 'reason' ), true ) ) {
					continue;
				}
				$c = self::dep_node( $child );
				if ( null !== $c ) {
					$rules[] = $c;
				}
			}
			if ( empty( $rules ) ) {
				return null;
			}
			return array(
				'relation' => $relation,
				'rules'    => $rules,
				'reason'   => isset( $n['reason'] ) ? (string) $n['reason'] : '',
			);
		}

		/**
		 * Tree with field ids replaced by input names, for the JSON attribute.
		 *
		 * @param array $node Normalized node.
		 * @return array
		 */
		private function dep_json( array $node ) {
			if ( isset( $node['field'] ) ) {
				$c = array(
					'on'    => $this->field_name( $node['field'] ),
					'value' => $node['value'],
					'not'   => $node['not'],
				);
				if ( '' !== $node['reason'] ) {
					$c['reason'] = $node['reason'];
				}
				$saved = $this->saved_flag( $node );
				if ( null !== $saved ) {
					$c['saved'] = $saved;
				}
				return $c;
			}
			$out = array(
				'relation' => $node['relation'],
				'rules'    => array(),
			);
			if ( '' !== $node['reason'] ) {
				$out['reason'] = $node['reason'];
			}
			if ( isset( $node['mode'] ) ) {
				$out = array( 'mode' => $node['mode'] ) + $out;
			}
			foreach ( $node['rules'] as $r ) {
				$out['rules'][] = $this->dep_json( $r );
			}
			return $out;
		}

		/**
		 * Result of one condition against saved values, for kit JS to use when
		 * the trigger's control is not on the page. Only a boolean is emitted,
		 * never a value; conditions on secret fields emit nothing.
		 *
		 * @param array $node Normalized condition.
		 * @return bool|null
		 */
		private function saved_flag( array $node ) {
			if ( ! isset( $this->fields[ $node['field'] ] ) || self::is_secret( $this->fields[ $node['field'] ] ) ) {
				return null;
			}
			$values = $this->all();
			return $this->node_met( $node, $values, $this->inactive_fields( $values ) );
		}

		/**
		 * Data attributes for kit JS. The initial state (hidden / disabled) is
		 * printed by the caller from saved values, see server_off().
		 *
		 * Each condition also carries `saved` (data-wenpai-depends-saved="1|0"
		 * in the plain form): its result against saved values, used by kit JS
		 * when the trigger control is not on the page.
		 *
		 * One plain condition: data-wenpai-depends-on, data-wenpai-depends-value
		 * (a value, or a JSON list for "any of"), data-wenpai-depends-not,
		 * data-wenpai-depends-mode="disable". Anything else: data-wenpai-depends,
		 * a JSON tree {mode, relation, rules: [{on, value, not} | group]}.
		 *
		 * @param mixed $dep Schema depends_on.
		 * @return string
		 */
		private function depends_attrs( $dep ) {
			$tree = self::dep_tree( $dep );
			if ( null === $tree ) {
				return '';
			}
			if ( 1 === count( $tree['rules'] ) && isset( $tree['rules'][0]['field'] ) ) {
				$c   = $tree['rules'][0];
				$val = 1 === count( $c['value'] ) ? $c['value'][0] : wp_json_encode( $c['value'] );
				$why = '' !== $c['reason'] ? $c['reason'] : $tree['reason'];
				return ' data-wenpai-depends-on="' . esc_attr( $this->field_name( $c['field'] ) ) . '" data-wenpai-depends-value="' . esc_attr( $val ) . '"'
					. ( $c['not'] ? ' data-wenpai-depends-not' : '' )
					. ( in_array( $tree['mode'], array( 'disable', 'exclude' ), true ) ? ' data-wenpai-depends-mode="' . $tree['mode'] . '"' : '' )
					. ( in_array( $tree['mode'], array( 'disable', 'exclude' ), true ) && '' !== $why ? ' data-wenpai-depends-reason="' . esc_attr( $why ) . '"' : '' )
					. ( null !== $this->saved_flag( $c ) ? ' data-wenpai-depends-saved="' . ( $this->saved_flag( $c ) ? '1' : '0' ) . '"' : '' );
			}
			return ' data-wenpai-depends="' . esc_attr( wp_json_encode( $this->dep_json( $tree ) ) ) . '"';
		}

		/**
		 * Attributes for a hand-written block, card, section or tab link that
		 * should follow a field.
		 *
		 * The condition is checked against saved values and ' hidden inert
		 * data-wenpai-dep-hidden' is added when it fails, so the block is right
		 * without JS. Hand-written blocks only get hide mode on the server; put
		 * fields with mode=disable|exclude through render_field(). For exclude,
		 * kit JS disables the block's controls on boot — without JS they would
		 * still submit, so hand-written forms must validate server-side anyway.
		 *
		 * @param array $depends_on Same shape as the schema key.
		 * @param array $args       Optional. 'server' (bool, kept for 0.3.0-dev callers; always on now).
		 * @return string Leading space included.
		 */
		public function depends_on_attrs( array $depends_on, array $args = array() ) {
			$out = $this->depends_attrs( $depends_on );
			unset( $args );
			if ( ! $this->condition_met( $depends_on ) ) {
				$out .= ' hidden inert data-wenpai-dep-hidden';
			}
			return $out;
		}

		/**
		 * Evaluate depends_on against saved values (for tabs, sections and
		 * server-side decisions).
		 *
		 * @param array $depends_on Same shape as the schema key.
		 * @return bool True when there is no condition.
		 */
		public function condition_met( array $depends_on ) {
			$tree = self::dep_tree( $depends_on );
			return null === $tree ? true : $this->node_met( $tree, $this->all(), $this->inactive_fields( $this->all() ) );
		}

		/**
		 * Evaluate one node against values.
		 *
		 * @param array $node     Normalized node.
		 * @param array $values   Field values.
		 * @param array $inactive Field ids (keys) that are hidden or disabled; they never match.
		 * @return bool
		 */
		private function node_met( array $node, array $values, array $inactive = array() ) {
			if ( isset( $node['field'] ) ) {
				if ( ! array_key_exists( $node['field'], $values ) ) {
					return true;
				}
				if ( isset( $inactive[ $node['field'] ] ) ) {
					// A hidden or disabled trigger never satisfies a condition, `not` included (spec §12).
					return false;
				}
				$have = array();
				foreach ( ( is_array( $values[ $node['field'] ] ) ? $values[ $node['field'] ] : array( $values[ $node['field'] ] ) ) as $x ) {
					$have[] = is_bool( $x ) ? ( $x ? '1' : '0' ) : (string) $x;
				}
				$match = array() !== array_intersect( $have, $node['value'] );
				return $node['not'] ? ! $match : $match;
			}
			foreach ( $node['rules'] as $r ) {
				$ok = $this->node_met( $r, $values, $inactive );
				if ( 'OR' === $node['relation'] && $ok ) {
					return true;
				}
				if ( 'AND' === $node['relation'] && ! $ok ) {
					return false;
				}
			}
			return 'AND' === $node['relation'];
		}
	}
}
