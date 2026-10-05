<?php
/**
 * AP Casework Manager - Database Layer
 *
 * Central point for the plugin-owned table names and their schema. This plugin
 * is STANDALONE: it owns every table it uses and depends on no shared library
 * (spec-08 Section 3 - hard dependencies: none). Engagement data never goes in
 * postmeta (spec-08 Section 4).
 *
 * Table prefix: {wp_prefix}apcwm_ (estate-unique, frozen once released).
 *
 * Conventions (spec-08 Section 4): all datetimes UTC; client-supplied text
 * sanitised on write and escaped on output; JSON payload columns are longtext.
 *
 * SCHEMA NOTE - varchar, not ENUM. The spec writes several columns as ENUM.
 * They are stored as varchar with the allowed values documented beside each
 * one and enforced in PHP, because dbDelta cannot reliably diff an ENUM and
 * re-issues ALTER TABLE on every run when it meets one. The allowed-value sets
 * are the spec's, unchanged.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes/db
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Database base class for the apcwm_ tables.
 *
 * @since 0.1.0
 */
class APCWM_DB {

	/**
	 * Plugin table name prefix (appended to the WordPress prefix).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const PLUGIN_PREFIX = 'apcwm_';

	/**
	 * Option key storing the installed DB version.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const DB_VERSION_OPTION = 'apcwm_db_version';

	/**
	 * Schema revision. Bump on ANY change to the definitions below so the
	 * plugins_loaded self-heal reruns dbDelta - independent of the plugin
	 * version, which changes only on releases.
	 *
	 * 3 (0.8.0): access_tokens.label - a note of who a link was given to, so
	 * the right one can be revoked when an engagement has several.
	 *
	 * @since 0.1.0
	 * @var int
	 */
	const SCHEMA_REV = 3;

	/**
	 * Option key storing the installed schema revision.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const SCHEMA_REV_OPTION = 'apcwm_db_rev';

	/**
	 * Option holding the reason the last schema install stopped. Its presence
	 * drives an admin notice and keeps the self-heal retrying.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const SCHEMA_ERROR_OPTION = 'apcwm_schema_error';

	/**
	 * Return every plugin table name keyed by its short key.
	 *
	 * Read from the definitions, so a table an extension adds through
	 * apcwm_table_definitions is named, checked and dropped like the rest.
	 *
	 * @since  0.1.0
	 * @return array<string,string>
	 */
	public static function table_names() {
		$names = array();
		foreach ( array_keys( self::table_definitions() ) as $key ) {
			$names[ $key ] = self::table( $key );
		}
		return $names;
	}

	/**
	 * The tables whose rows belong to one engagement - every table with an
	 * engagement_id column, read from the definitions.
	 *
	 * The one list that a client's data export, an erasure and the deletion of
	 * an engagement all work from, so a table added later is covered by each
	 * of them without anyone remembering to list it.
	 *
	 * @since  0.9.0
	 * @return string[] Table keys, in definition order.
	 */
	public static function keyed_tables() {
		$keys = array();
		foreach ( self::table_definitions() as $key => $definition ) {
			foreach ( (array) $definition['columns'] as $line ) {
				if ( 0 === strpos( trim( $line ), 'engagement_id ' ) ) {
					$keys[] = $key;
					break;
				}
			}
		}
		return $keys;
	}

	/**
	 * The fully qualified name of one plugin table.
	 *
	 * @since  0.5.0
	 * @param  string $key Table key, e.g. 'clients'.
	 * @return string
	 */
	public static function table( $key ) {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . sanitize_key( $key );
	}

	/**
	 * Return the fully qualified clients table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function clients() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'clients';
	}

	/**
	 * Return the fully qualified engagements table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function engagements() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'engagements';
	}

	/**
	 * Return the fully qualified intake table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function intake() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'intake';
	}

	/**
	 * Return the fully qualified files table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function files() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'files';
	}

	/**
	 * Return the fully qualified access tokens table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function access_tokens() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'access_tokens';
	}

	/**
	 * Return the fully qualified audit table name.
	 *
	 * @since  0.1.0
	 * @return string
	 */
	public static function audit() {
		global $wpdb;
		return $wpdb->prefix . self::PLUGIN_PREFIX . 'audit';
	}

	/**
	 * The schema revision this build expects, filterable so an extension that
	 * adds tables or columns can fold in its own revision.
	 *
	 * @since  0.1.0
	 * @return int
	 */
	public static function schema_rev() {
		return (int) apply_filters( 'apcwm_schema_rev', self::SCHEMA_REV );
	}

	/**
	 * Table definitions: columns and keys per table, filterable so an extension
	 * can add tables and columns without editing this file.
	 *
	 * @since  0.1.0
	 * @return array<string,array<string,array<int,string>>>
	 */
	public static function table_definitions() {
		$definitions = array(

			// The client: the person or organisation commissioning the work.
			// wp_user_id is optional - the built-in access model is tokenised
			// links with no login (spec-08 Section 6); an account is a
			// per-engagement preference, not a requirement. consent_captured_at
			// is written by the intake form (GDPR, spec-08 Section 14).
			// status: active | archived | anonymised.
			'clients'       => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'wp_user_id bigint(20) UNSIGNED DEFAULT NULL',
					"display_name varchar(190) NOT NULL DEFAULT ''",
					"email varchar(190) NOT NULL DEFAULT ''",
					'phone varchar(50) DEFAULT NULL',
					'postal_address text DEFAULT NULL',
					'notes text DEFAULT NULL',
					'consent_captured_at datetime DEFAULT NULL',
					"status varchar(12) NOT NULL DEFAULT 'active'",
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY email (email)',
					'KEY status (status)',
					'KEY wp_user_id (wp_user_id)',
				),
			),

			// The engagement: the first-class object this product exists to
			// manage. status is driven ONLY by APCWM_Engagement::transition()
			// (spec-08 Section 5). retention_until is set when the engagement
			// closes and drives the retention reminder (spec-08 Section 14).
			// settings_json holds per-engagement overrides of site settings.
			'engagements'   => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'client_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					"title varchar(190) NOT NULL DEFAULT ''",
					"status varchar(30) NOT NULL DEFAULT 'enquiry'",
					'research_question text DEFAULT NULL',
					'retention_until date DEFAULT NULL',
					'settings_json longtext DEFAULT NULL',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
					'closed_at datetime DEFAULT NULL',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY client_id (client_id)',
					'KEY status (status)',
					'KEY retention_until (retention_until)',
				),
			),

			// Structured intake responses, one active intake per engagement.
			// schema_version lets the form evolve without rewriting stored
			// answers (spec-08 Section 7). submitted_at NULL while draft.
			'intake'        => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'engagement_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					'schema_version smallint(5) NOT NULL DEFAULT 1',
					'responses_json longtext DEFAULT NULL',
					'submitted_at datetime DEFAULT NULL',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
					'updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY engagement_id (engagement_id)',
				),
			),

			// Uploaded files. Binaries live under uploads/ap-casework-manager/{engagement_id}/
			// with direct access denied and are served ONLY through an
			// authenticated streaming endpoint (spec-08 Sections 4.5, 14).
			// kind:        intake_upload, or a kind an extension stores.
			// uploaded_by: practitioner | client.
			'files'         => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'engagement_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					"kind varchar(20) NOT NULL DEFAULT 'other'",
					"original_name varchar(255) NOT NULL DEFAULT ''",
					"stored_path varchar(500) NOT NULL DEFAULT ''",
					"mime varchar(100) NOT NULL DEFAULT ''",
					'size_bytes bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					"uploaded_by varchar(15) NOT NULL DEFAULT 'practitioner'",
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY engagement_kind (engagement_id, kind)',
				),
			),

			// Client link tokens. Only the SHA-256 hash is stored; the raw
			// token is shown once at creation and never again (spec-08
			// Sections 4.10, 14).
			// scope: intake, or a scope registered on apcwm_token_scopes.
			'access_tokens' => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'engagement_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					"token_hash char(64) NOT NULL DEFAULT ''",
					"scope varchar(15) NOT NULL DEFAULT 'client'",
					"label varchar(100) NOT NULL DEFAULT ''",
					'pin_hash char(64) DEFAULT NULL',
					'expires_at datetime DEFAULT NULL',
					'revoked_at datetime DEFAULT NULL',
					'last_used_at datetime DEFAULT NULL',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'UNIQUE KEY token_hash (token_hash)',
					'KEY engagement_scope (engagement_id, scope)',
				),
			),

			// Engagement state-change audit trail (spec-08 Section 5). Written
			// by APCWM_Engagement::transition() and by nothing else; insert-only
			// while the engagement exists (only the deletion of the whole
			// engagement after its retention period removes it). actor_user_id
			// is 0 for a transition made through the client micro-site.
			'audit'         => array(
				'columns' => array(
					'id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT',
					'engagement_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					"from_status varchar(30) NOT NULL DEFAULT ''",
					"to_status varchar(30) NOT NULL DEFAULT ''",
					'actor_user_id bigint(20) UNSIGNED NOT NULL DEFAULT 0',
					"actor_context varchar(20) NOT NULL DEFAULT 'admin'",
					'note text DEFAULT NULL',
					'created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
				),
				'keys'    => array(
					'PRIMARY KEY (id)',
					'KEY engagement_id (engagement_id)',
				),
			),
		);

		return apply_filters( 'apcwm_table_definitions', $definitions );
	}

	/**
	 * Create or upgrade every plugin table.
	 *
	 * FAILS CLOSED: the schema revision is stamped only once every table and
	 * every defined column has been verified to exist. A partial install
	 * therefore leaves the option unstamped and the self-heal retries, rather
	 * than reporting success over a half-built database.
	 *
	 * @since  0.1.0
	 * @return bool True when the whole schema verified, false otherwise.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$names           = self::table_names();
		$previous        = (int) get_option( self::SCHEMA_REV_OPTION, 0 );

		foreach ( self::table_definitions() as $key => $definition ) {
			if ( ! isset( $names[ $key ] ) || ! is_array( $definition ) ) {
				continue;
			}
			$lines = array_merge(
				isset( $definition['columns'] ) ? (array) $definition['columns'] : array(),
				isset( $definition['keys'] ) ? (array) $definition['keys'] : array()
			);
			dbDelta( "CREATE TABLE {$names[ $key ]} (\n" . implode( ",\n", $lines ) . "\n) {$charset_collate};" );
		}

		$missing = self::missing_schema();
		if ( ! empty( $missing ) ) {
			update_option(
				self::SCHEMA_ERROR_OPTION,
				sprintf(
					/* translators: %s: comma-separated list of missing tables or columns. */
					__( 'The database tables could not be created or updated. Missing: %s', 'ap-casework-manager' ),
					implode( ', ', $missing )
				)
			);
			return false;
		}

		delete_option( self::SCHEMA_ERROR_OPTION );
		update_option( self::SCHEMA_REV_OPTION, self::schema_rev() );
		update_option( self::DB_VERSION_OPTION, APCWM_VERSION );

		if ( self::schema_rev() !== $previous ) {
			/**
			 * Fires once the schema has been verified at a new revision, so a
			 * data change that needs new columns runs after they exist - and
			 * only on the install that moved, never on every load.
			 *
			 * @since 0.6.0
			 * @param int $previous The revision before this install (0 if none).
			 * @param int $current  The revision now installed.
			 */
			do_action( 'apcwm_schema_upgraded', $previous, self::schema_rev() );
		}

		return true;
	}

	/**
	 * Report any table that does not exist, or any defined column missing from
	 * a table that does. This is the instrument the install check reads: it
	 * moves when the schema is wrong, not merely when dbDelta returned.
	 *
	 * @since  0.1.0
	 * @return string[] Human-readable descriptions of what is missing.
	 */
	public static function missing_schema() {
		global $wpdb;

		$missing = array();
		$names   = self::table_names();

		foreach ( self::table_definitions() as $key => $definition ) {
			if ( ! isset( $names[ $key ] ) ) {
				continue;
			}
			$table = $names[ $key ];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check; no cache layer applies.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
			if ( $exists !== $table ) {
				$missing[] = $table;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check; no cache layer applies.
			$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
			$columns = is_array( $columns ) ? array_map( 'strtolower', $columns ) : array();

			foreach ( (array) $definition['columns'] as $line ) {
				$parts  = explode( ' ', trim( $line ), 2 );
				$column = strtolower( trim( $parts[0] ) );
				if ( '' !== $column && ! in_array( $column, $columns, true ) ) {
					$missing[] = $table . '.' . $column;
				}
			}
		}

		return $missing;
	}

	/**
	 * Whether the stored schema revision is behind this build's.
	 *
	 * @since  0.1.0
	 * @return bool
	 */
	public static function needs_install() {
		return (int) get_option( self::SCHEMA_REV_OPTION, 0 ) !== self::schema_rev();
	}

	/**
	 * Drop every plugin table. Used ONLY by the opt-in uninstall path.
	 *
	 * Client engagement data must never vanish on an accidental deactivate or
	 * delete (spec-08 Section 14), so nothing calls this unless the
	 * practitioner has explicitly enabled data destruction in Settings.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;
		foreach ( self::table_names() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- The deliberate opt-in uninstall path.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}
		delete_option( self::SCHEMA_REV_OPTION );
		delete_option( self::DB_VERSION_OPTION );
	}
}
