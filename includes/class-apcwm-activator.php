<?php
/**
 * AP Casework Manager - Activator
 *
 * Creates the plugin-owned tables and grants the custom capability. This plugin
 * is standalone: there is no shared library to boot and no co-existence guard to
 * run (spec-08 Section 3 - hard dependencies: none). Safe to call on both fresh
 * installs and upgrades.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Activation routines.
 *
 * @since 0.1.0
 */
class APCWM_Activator {

	/**
	 * The custom capability every admin surface checks (spec-08 Section 2).
	 *
	 * A dedicated capability rather than manage_options, so a small consultancy
	 * can give an editor-level "Practice staff" user access to casework without
	 * handing them the whole site.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const CAP = 'manage_apcwm';

	/**
	 * Create tables, grant the capability and stamp versions.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function activate() {
		$installed = APCWM_DB::create_tables();

		self::grant_capability();

		// Register the client-page rules, then flush, so the tokenised links
		// work on the very first request rather than after a permalink save.
		if ( class_exists( 'APCWM_Microsite' ) ) {
			APCWM_Microsite::add_rewrites();
			flush_rewrite_rules();
		}

		update_option( 'apcwm_version', APCWM_VERSION );
		if ( ! get_option( 'apcwm_activation_time' ) ) {
			update_option( 'apcwm_activation_time', time() );
		}

		// The DB version is stamped inside create_tables(), and only once the
		// schema verified. Leaving it unstamped on failure keeps the
		// plugins_loaded self-heal retrying rather than reporting a database
		// that was never built.
		unset( $installed );
	}

	/**
	 * Grant the casework capability to administrators.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function grant_capability() {
		$role = get_role( 'administrator' );
		if ( $role && ! $role->has_cap( self::CAP ) ) {
			$role->add_cap( self::CAP );
		}
	}

	/**
	 * Re-run the schema install when the stored revision is behind.
	 *
	 * Hooked on plugins_loaded in admin. This is the self-heal that covers an
	 * upgrade landing by file copy rather than through the activation hook.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function maybe_install() {
		if ( ! is_admin() ) {
			return;
		}

		if ( APCWM_DB::needs_install() ) {
			APCWM_DB::create_tables();
		}

		// A site that was activated before the capability existed, or whose
		// administrator role was rebuilt, still needs it.
		self::grant_capability();
	}

	/**
	 * Show the schema error, if the last install could not complete.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function schema_error_notice() {
		$error = get_option( APCWM_DB::SCHEMA_ERROR_OPTION );
		if ( ! $error || ! current_user_can( self::CAP ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'AP Casework Manager:', 'ap-casework-manager' ),
			esc_html( $error )
		);
	}
}
