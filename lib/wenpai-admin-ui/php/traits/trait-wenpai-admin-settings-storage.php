<?php
/**
 * Settings storage, registration, export/import, upgrades, and nested paths.
 *
 * @package WenpaiAdminUI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-wenpai-admin-settings-storage-paths.php';

if ( ! trait_exists( 'Wenpai_Admin_Settings_Storage', false ) ) {
	/**
	 * Settings storage, registration, export/import, upgrades, and nested paths.
	 */
	trait Wenpai_Admin_Settings_Storage {

		use Wenpai_Admin_Settings_Storage_Paths;

		/**
		 * Register the option with the Settings API. Hooked on admin_init for 'site' scope.
		 */
		public function register_setting() {
			if ( 'network' === $this->scope ) {
				return;
			}
			register_setting(
				$this->group,
				$this->option,
				array(
					'type'              => 'array',
					'default'           => array(),
					'show_in_rest'      => false,
					'sanitize_callback' => array( $this, 'sanitize' ),
				)
			);
		}

		/**
		 * Settings API option group.
		 *
		 * @return string
		 */
		public function group() {
			return $this->group;
		}

		/**
		 * Option name.
		 *
		 * @return string
		 */
		public function option() {
			return $this->option;
		}

		/**
		 * Field schema with defaults filled in.
		 *
		 * @return array
		 */
		public function fields() {
			return $this->fields;
		}

		/**
		 * Default value of every stored field.
		 *
		 * @return array
		 */
		public function defaults() {
			$out = array();
			foreach ( $this->fields as $id => $f ) {
				if ( self::stores( $f ) ) {
					$out[ $id ] = $f['default'];
				}
			}
			return $out;
		}

		/**
		 * Stored values merged over defaults. Never includes _schema.
		 * When register() was given version, old stored values are upgraded in memory.
		 *
		 * @return array
		 */
		public function all() {
			$stored = $this->stored();
			$from   = $this->stored_schema( $stored );
			unset( $stored[ self::SCHEMA_KEY ] );
			// Upgrades see the stored values as saved, so they can tell a missing key from a default.
			if ( $this->version_explicit && $from < $this->version ) {
				$up = $this->run_upgrades( $stored, $from, $this->version );
				if ( $up['ok'] ) {
					$stored = $up['values'];
				}
			}
			// Field-id view: path fields are read from nested option keys; flat fields stay top-level.
			$values = $this->flatten_stored( $stored );
			$values = wp_parse_args( $values, $this->defaults() );
			unset( $values[ self::SCHEMA_KEY ] );
			return $values;
		}

		/**
		 * Value of one field.
		 *
		 * @param string $id Field id.
		 * @return mixed|null Null for an unknown field.
		 */
		public function get( $id ) {
			$all = $this->all();
			return isset( $all[ $id ] ) ? $all[ $id ] : null;
		}

		/**
		 * Ids of the fields in a tab, in schema order.
		 *
		 * @param string $tab Tab id.
		 * @return string[]
		 */
		public function fields_in_tab( $tab ) {
			$out = array();
			foreach ( $this->fields as $id => $f ) {
				if ( isset( $f['group'] ) && '' !== $f['group'] ) {
					continue;
				}
				if ( self::in_tab( $f, $tab ) ) {
					$out[] = (string) $id;
				}
			}
			return $out;
		}

		/**
		 * Values for export, with secret fields removed.
		 *
		 * @return array
		 */
		public function export() {
			$data = $this->all();
			foreach ( $this->fields as $id => $f ) {
				if ( self::is_secret( $f ) ) {
					unset( $data[ $id ] );
				}
			}
			return $data;
		}

		/**
		 * Import values; secret fields keep their current value.
		 *
		 * @param array $data Values to import.
		 * @return bool Result of update_option() or update_site_option().
		 */
		public function import( array $data ) {
			$current = $this->all();
			foreach ( $this->fields as $id => $f ) {
				if ( self::is_secret( $f ) ) {
					unset( $data[ $id ] );
				}
			}
			unset( $data[ self::TAB_KEY ], $data[ self::CLEAR_KEY ] );
			$this->importing = true;
			try {
				$clean = $this->sanitize( wp_parse_args( $data, $current ) );
			} finally {
				$this->importing = false;
			}
			foreach ( $this->fields as $id => $f ) {
				if ( self::is_secret( $f ) ) {
					$clean = $this->write_field_value( $clean, $id, $current[ $id ] );
				}
			}
			return $this->write_option( $clean );
		}

		/**
		 * Sanitize $input with the importing flag (no tab-marker notice) and write it.
		 *
		 * @param array $input Values as if posted.
		 * @return bool Result of update_option() or update_site_option().
		 */
		public function commit( array $input ) {
			$this->importing = true;
			try {
				$clean = $this->sanitize( $input );
			} finally {
				$this->importing = false;
			}
			return $this->write_option( $clean );
		}

		/**
		 * Registered schema version (1 when register() omitted version).
		 *
		 * @return int
		 */
		public function schema_version() {
			return $this->version;
		}

		/**
		 * UI strings after defaults and overrides are merged.
		 *
		 * @return array<string, string>
		 */
		public function strings() {
			return $this->strings;
		}

		/**
		 * Tools instance, or null when register() was not given tools.
		 *
		 * @return Wenpai_Admin_Tools|null
		 */
		public function tools() {
			return $this->tools;
		}

		/**
		 * Echo the three tools cards.
		 *
		 * @param array $args reset_confirm, reset_note.
		 */
		public function render_tools( $args = array() ) {
			echo $this->tools_html( $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped parts.
		}

		/**
		 * Markup for the three tools cards. Empty (and _doing_it_wrong) without tools.
		 *
		 * @param array $args reset_confirm, reset_note.
		 * @return string
		 */
		public function tools_html( $args = array() ) {
			if ( ! $this->tools ) {
				self::doing_it_wrong( 'register() with a tools.plugin argument before render_tools().', 'Wenpai_Admin_Settings::render_tools' );
				return '';
			}
			return $this->tools->cards_html( is_array( $args ) ? $args : array() );
		}

		/**
		 * Write upgraded values when stored schema is older than register() version.
		 * No-op when version was omitted, the option is missing, or an upgrade callback fails.
		 */
		public function maybe_upgrade() {
			if ( ! $this->version_explicit ) {
				return;
			}
			$raw = $this->read_option( null );
			if ( ! is_array( $raw ) ) {
				return;
			}
			$from = $this->stored_schema( $raw );
			if ( $from >= $this->version ) {
				return;
			}
			unset( $raw[ self::SCHEMA_KEY ] );
			$up = $this->run_upgrades( $raw, $from, $this->version );
			if ( ! $up['ok'] ) {
				return;
			}
			$this->import( $up['values'] );
		}

		/**
		 * Run upgrades from $from+1 through $to. On throw or non-array, returns the pre-upgrade values.
		 *
		 * @param array $values Field values (no _schema).
		 * @param int   $from   Stored (or file) schema version.
		 * @param int   $to     Target schema version.
		 * @return array{ok: bool, values: array}
		 */
		public function run_upgrades( array $values, $from, $to ) {
			unset( $values[ self::SCHEMA_KEY ] );
			$original = $values;
			$from     = (int) $from;
			$to       = (int) $to;
			for ( $v = $from + 1; $v <= $to; $v++ ) {
				if ( ! isset( $this->upgrades[ $v ] ) || ! is_callable( $this->upgrades[ $v ] ) ) {
					continue;
				}
				try {
					$next = call_user_func( $this->upgrades[ $v ], $values );
				} catch ( Exception $e ) {
					self::doing_it_wrong( sprintf( 'Upgrade callback for version %1$d of option 「%2$s」 threw; stored values were not written.', $v, $this->option ), 'Wenpai_Admin_Settings::run_upgrades' );
					return array(
						'ok'     => false,
						'values' => $original,
					);
				} catch ( Error $e ) {
					self::doing_it_wrong( sprintf( 'Upgrade callback for version %1$d of option 「%2$s」 threw; stored values were not written.', $v, $this->option ), 'Wenpai_Admin_Settings::run_upgrades' );
					return array(
						'ok'     => false,
						'values' => $original,
					);
				}
				if ( ! is_array( $next ) ) {
					self::doing_it_wrong( sprintf( 'Upgrade callback for version %1$d of option 「%2$s」 did not return an array; stored values were not written.', $v, $this->option ), 'Wenpai_Admin_Settings::run_upgrades' );
					return array(
						'ok'     => false,
						'values' => $original,
					);
				}
				$values = $next;
				unset( $values[ self::SCHEMA_KEY ] );
			}
			return array(
				'ok'     => true,
				'values' => $values,
			);
		}

		/**
		 * Check control-plane write gate for settings mutations (0.16.0).
		 *
		 * @param string $operation Operation category ('regular_write', ...).
		 * @param bool   $exempt    Per-action exemption flag.
		 * @return true|WP_Error
		 */
		protected function check_control_write_gate( $operation = 'regular_write', $exempt = false ) {
			if ( $exempt || $this->control_exempt ) {
				return true;
			}
			$op = '' !== (string) $operation ? (string) $operation : 'regular_write';
			if ( class_exists( 'WenPai\\PluginCore\\ControlPlane\\AgentControlState', false ) ) {
				return \WenPai\PluginCore\ControlPlane\AgentControlState::assert_human_write_allowed( $this->plugin_slug, $op );
			}
			if ( class_exists( 'Wenpai_Admin_UI', false ) && method_exists( 'Wenpai_Admin_UI', 'assert_control_write_allowed' ) ) {
				return Wenpai_Admin_UI::assert_control_write_allowed( $this->plugin_slug, $op );
			}
			return true;
		}
	}
}
