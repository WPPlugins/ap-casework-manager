<?php
/**
 * AP Casework Manager - Deactivator
 *
 * Deactivation is deliberately almost a no-op. Client engagement data must
 * never vanish on an accidental deactivate or delete (spec-08 Section 14): no
 * table is dropped, no file is removed and no option holding practitioner
 * settings is deleted here. Data destruction happens only through the explicit
 * opt-in uninstall path.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deactivation routines.
 *
 * @since 0.1.0
 */
class APCWM_Deactivator {

	/**
	 * Run on deactivation.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function deactivate() {
		// The micro-site registers rewrite rules (from target 0.4.0); flushing
		// on the way out keeps a deactivated plugin from leaving dead rules in
		// the site's permalink structure.
		flush_rewrite_rules();

		// The daily housekeeping job, if anything scheduled it.
		wp_clear_scheduled_hook( 'apcwm_daily' );
	}

	/**
	 * The option that asks for casework data to be destroyed on uninstall.
	 *
	 * @since 0.9.0
	 * @var string
	 */
	const DESTROY_OPTION = 'apcwm_destroy_on_uninstall';

	/**
	 * Run when the plugin is deleted (hooked on Freemius after_uninstall).
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public static function uninstall() {
		self::carry_out( self::uninstall_plan() );
		self::remove_capability();
	}

	/**
	 * Take the plugin's capability back from every role.
	 *
	 * Activation grants it to administrators (and a practice may have given it
	 * to a staff role); deleting the plugin leaves nothing behind in the roles.
	 * Reinstalling grants it again. Kept out of carry_out(), which the suites
	 * call with plans of their own on a site that must keep its access.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function remove_capability() {
		foreach ( wp_roles()->role_objects as $role ) {
			if ( $role->has_cap( APCWM_Activator::CAP ) ) {
				$role->remove_cap( APCWM_Activator::CAP );
			}
		}
	}

	/**
	 * What deleting the plugin would remove, worked out before anything is.
	 *
	 * The plugin's settings always go. Its tables and stored files go ONLY when
	 * the practitioner has ticked "delete everything" in Settings: client
	 * engagement data must never vanish because a plugin was deleted by
	 * accident (spec-08 Section 14).
	 *
	 * The tables are the ones the database actually HAS with the plugin's
	 * prefix, not the ones this edition defines: a site that used the fuller
	 * edition and now runs the other still has every table, and a list of
	 * what this code knows about would leave some behind.
	 *
	 * @since  0.9.0
	 * @return array{options:string[],tables:string[],folder:string}
	 */
	public static function uninstall_plan() {
		global $wpdb;

		$destroy = '1' === (string) get_option( self::DESTROY_OPTION, '' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Enumerating this plugin's own options at uninstall.
		$options = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( 'apcwm_' ) . '%',
				$wpdb->esc_like( '_transient_apcwm_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_apcwm_' ) . '%'
			)
		);

		$tables = array();
		$folder = '';
		if ( $destroy ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Enumerating this plugin's own tables at uninstall.
			$tables  = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . APCWM_DB::PLUGIN_PREFIX ) . '%' ) );
			$uploads = wp_upload_dir();
			$folder  = empty( $uploads['error'] ) ? trailingslashit( $uploads['basedir'] ) . APCWM_Files::UPLOAD_SUBDIR : '';
		}

		return array(
			'options' => array_map( 'strval', (array) $options ),
			'tables'  => array_map( 'strval', (array) $tables ),
			'folder'  => $folder,
		);
	}

	/**
	 * Carry out an uninstall plan.
	 *
	 * @since  0.9.0
	 * @param  array $plan From uninstall_plan().
	 * @return void
	 */
	public static function carry_out( $plan ) {
		global $wpdb, $wp_filesystem;

		foreach ( (array) $plan['tables'] as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Dropping this plugin's own tables at the owner's request.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}

		if ( '' !== (string) $plan['folder'] && is_dir( $plan['folder'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( WP_Filesystem() && $wp_filesystem ) {
				$wp_filesystem->rmdir( $plan['folder'], true );
			}
		}

		foreach ( (array) $plan['options'] as $option ) {
			delete_option( $option );
		}

		wp_clear_scheduled_hook( 'apcwm_daily' );
	}
}
