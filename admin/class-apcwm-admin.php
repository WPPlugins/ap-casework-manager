<?php
/**
 * AP Casework Manager - Admin
 *
 * Menu, screen router and form handlers. Every screen and every handler checks
 * the custom capability; every write checks a nonce (spec-08 Section 14).
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/admin
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens.
 *
 * @since 0.1.0
 */
class APCWM_Admin {

	/**
	 * Capability required for every admin surface.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const CAP = 'manage_apcwm';

	/**
	 * Top-level menu slug.
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const MENU_SLUG = 'apcwm';

	/**
	 * The plugin's pages on ancestorpress.com (owner, 2026-10-01).
	 *
	 * @since 0.9.0
	 * @var string
	 */
	const DOCS_URL    = 'https://www.ancestorpress.com/ap-casework-manager-wordpress-plugin/casework-manager-documentation/';
	const ROADMAP_URL = 'https://www.ancestorpress.com/ap-casework-manager-wordpress-plugin/casework-manager-future-direction/';

	/**
	 * Add Documentation and Roadmap links under this plugin on the Plugins screen.
	 *
	 * @since  0.9.0
	 * @param  string[] $links Links already shown.
	 * @param  string   $file  The plugin each row is for.
	 * @return string[]
	 */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( APCWM_FILE ) !== $file ) {
			return $links;
		}
		$links[] = '<a href="' . esc_url( self::DOCS_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'ap-casework-manager' ) . '</a>';
		$links[] = '<a href="' . esc_url( self::ROADMAP_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Roadmap', 'ap-casework-manager' ) . '</a>';
		return $links;
	}

	/**
	 * Register hooks.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function init() {
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_apcwm_save_client', array( __CLASS__, 'handle_save_client' ) );
		add_action( 'admin_post_apcwm_save_engagement', array( __CLASS__, 'handle_save_engagement' ) );
		add_action( 'admin_post_apcwm_transition', array( __CLASS__, 'handle_transition' ) );
		add_action( 'admin_post_apcwm_issue_token', array( __CLASS__, 'handle_issue_token' ) );
		add_action( 'admin_post_apcwm_revoke_token', array( __CLASS__, 'handle_revoke_token' ) );
		add_action( 'admin_post_apcwm_download', array( __CLASS__, 'handle_download' ) );
		add_action( 'admin_post_apcwm_save_settings', array( __CLASS__, 'handle_save_settings' ) );
		add_action( 'admin_post_apcwm_export_client', array( __CLASS__, 'handle_export_client' ) );
		add_action( 'admin_post_apcwm_anonymise_client', array( __CLASS__, 'handle_anonymise_client' ) );
		add_action( 'admin_post_apcwm_delete_engagement', array( __CLASS__, 'handle_delete_engagement' ) );
		add_action( 'admin_post_apcwm_check_protection', array( __CLASS__, 'handle_check_protection' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_styles' ) );
	}

	/**
	 * Register the admin menu.
	 *
	 * Sidebar position 30.5 continues the suite sequence (Trees 30, One-Name
	 * Studies 30.1, Archive 30.2, Records 30.3, Research 30.4).
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'Casework Manager', 'ap-casework-manager' ),
			__( 'Casework', 'ap-casework-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-portfolio',
			'30.5'
		);

		$screens = array(
			self::MENU_SLUG                  => __( 'Dashboard', 'ap-casework-manager' ),
			self::MENU_SLUG . '-engagements' => __( 'Engagements', 'ap-casework-manager' ),
			self::MENU_SLUG . '-clients'     => __( 'Clients', 'ap-casework-manager' ),
			self::MENU_SLUG . '-settings'    => __( 'Settings', 'ap-casework-manager' ),
		);

		foreach ( $screens as $slug => $title ) {
			add_submenu_page(
				self::MENU_SLUG,
				$title,
				$title,
				self::CAP,
				$slug,
				array( __CLASS__, 'render' )
			);
		}
	}

	/**
	 * Enqueue the admin stylesheet on this plugin's screens only.
	 *
	 * @since  0.1.0
	 * @param  string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_styles( $hook ) {
		if ( false === strpos( (string) $hook, self::MENU_SLUG ) ) {
			return;
		}

		$path = APCWM_PATH . 'admin/css/apcwm-admin.css';
		wp_enqueue_style(
			'apcwm-admin',
			APCWM_URL . 'admin/css/apcwm-admin.css',
			array(),
			file_exists( $path ) ? (string) filemtime( $path ) : APCWM_VERSION
		);
	}

	/**
	 * Route the current screen to its view.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view casework.', 'ap-casework-manager' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing of a GET screen; every write path verifies its own nonce.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::MENU_SLUG;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing of a GET screen.
		$id = isset( $_GET['engagement'] ) ? absint( wp_unslash( $_GET['engagement'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing of a GET screen.
		$client_id = isset( $_GET['client'] ) ? absint( wp_unslash( $_GET['client'] ) ) : 0;

		self::render_notices();

		switch ( $page ) {
			case self::MENU_SLUG . '-engagements':
				if ( $id ) {
					self::view( 'engagement-detail', array( 'engagement_id' => $id ) );
				} else {
					self::view( 'engagement-list' );
				}
				break;

			case self::MENU_SLUG . '-clients':
				self::view( 'clients', array( 'client_id' => $client_id ) );
				break;

			case self::MENU_SLUG . '-settings':
				self::view( 'settings' );
				break;

			default:
				self::view( 'dashboard' );
				break;
		}
	}

	/**
	 * Load a view file.
	 *
	 * @since  0.1.0
	 * @param  string $name View file name, without extension.
	 * @param  array  $args Variables the view may read.
	 * @return void
	 */
	protected static function view( $name, $args = array() ) {
		$file = APCWM_PATH . 'admin/partials/apcwm-' . sanitize_file_name( $name ) . '.php';

		if ( ! file_exists( $file ) ) {
			printf(
				'<div class="wrap"><div class="notice notice-error"><p>%s</p></div></div>',
				esc_html__( 'That screen is missing from this build.', 'ap-casework-manager' )
			);
			return;
		}

		// The included view reads this. A distinctly named variable keeps the
		// contract explicit rather than relying on the parameter name leaking
		// into the included file's scope.
		$apcwm_view_args = (array) $args;

		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- Path is built from a sanitised, hardcoded screen name.
		include $file;
	}

	/**
	 * Print any queued success or error notice.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function render_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only; the message is a fixed key, never echoed raw.
		$notice = isset( $_GET['apcwm_notice'] ) ? sanitize_key( wp_unslash( $_GET['apcwm_notice'] ) ) : '';
		if ( '' === $notice ) {
			return;
		}

		$messages = array(
			'client_saved'       => array( 'success', __( 'Client saved.', 'ap-casework-manager' ) ),
			'engagement_saved'   => array( 'success', __( 'Engagement saved.', 'ap-casework-manager' ) ),
			'transitioned'       => array( 'success', __( 'Engagement status updated.', 'ap-casework-manager' ) ),
			'client_anonymised'  => array( 'success', __( 'Client anonymised. Their details, the files they sent and their links are gone; the record of the work has been kept.', 'ap-casework-manager' ) ),
			'engagement_deleted' => array( 'success', __( 'The engagement and its files have been deleted permanently.', 'ap-casework-manager' ) ),
			'protection_checked' => array( 'success', __( 'Checked again. The result is under Keeping records.', 'ap-casework-manager' ) ),
			'token_revoked'      => array( 'success', __( 'That link will no longer work.', 'ap-casework-manager' ) ),
			'settings_saved'     => array( 'success', __( 'Settings saved.', 'ap-casework-manager' ) ),
		);

		/**
		 * Filters the notices a handler can redirect back with.
		 *
		 * @since 0.5.0
		 * @param array<string,array{0:string,1:string}> $messages Key => array( type, text ).
		 */
		$messages = (array) apply_filters( 'apcwm_admin_notices', $messages );

		// The issued-link notice is rendered by the Intake tab itself, which
		// shows the link; a second banner here would only repeat it.
		if ( 'token_issued' === $notice ) {
			return;
		}

		if ( isset( $messages[ $notice ] ) ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $messages[ $notice ][0] ),
				esc_html( $messages[ $notice ][1] )
			);
			return;
		}

		// An error carries its own text through a transient keyed to the user,
		// so a WP_Error message reaches the screen without going in the URL.
		$stored = get_transient( 'apcwm_error_' . get_current_user_id() );
		if ( 'error' === $notice && $stored ) {
			delete_transient( 'apcwm_error_' . get_current_user_id() );
			printf(
				'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
				esc_html( $stored )
			);
		}
	}

	/**
	 * Redirect back to a screen with a notice key.
	 *
	 * @since  0.1.0
	 * @param  string        $notice Notice key, or 'error'.
	 * @param  array         $args   Extra query arguments.
	 * @param  WP_Error|null $error  Error whose message should be shown.
	 * @return void
	 */
	public static function redirect( $notice, $args = array(), $error = null ) {
		if ( $error instanceof WP_Error ) {
			set_transient( 'apcwm_error_' . get_current_user_id(), $error->get_error_message(), MINUTE_IN_SECONDS );
		}

		$args['apcwm_notice'] = $notice;
		if ( ! isset( $args['page'] ) ) {
			$args['page'] = self::MENU_SLUG;
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Verify the capability for a write, or stop.
	 *
	 * The NONCE check is deliberately NOT done here. It is written out at the
	 * top of each handler instead, so the nonce verification sits in the same
	 * function as the code reading $_POST. A static analyser - including the
	 * WordPress.org scanner, which ignores phpcs:ignore annotations - cannot
	 * follow the check through a helper, and a reviewer reading one handler
	 * should not have to either.
	 *
	 * Since 1.0.0 the handlers in THIS file write the capability check out
	 * too, for the same reason (WordPress.org's pre-review asked for nonce and
	 * permission checks before processing); this helper serves the others.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function guard_capability() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
	}

	// ── Handlers ──────────────────────────────────────────────────────────────

	/**
	 * Create or update a client.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function handle_save_client() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_save_client' );

		$client_id = isset( $_POST['client_id'] ) ? absint( wp_unslash( $_POST['client_id'] ) ) : 0;

		$data = array(
			'display_name'   => isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '',
			// Sanitised as TEXT here, not as an email: sanitize_email() turns a
			// malformed address into an empty string, which would reach the model
			// as "no email given" and be saved silently. Passing it as text keeps
			// it intact so APCWM_Clients::clean_email() can reject it and tell the
			// practitioner. The model is what validates it.
			'email'          => isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '',
			'phone'          => isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '',
			'postal_address' => isset( $_POST['postal_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['postal_address'] ) ) : '',
			'notes'          => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		);

		$result = $client_id
			? APCWM_Clients::update( $client_id, $data )
			: APCWM_Clients::create( $data );

		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', array( 'page' => self::MENU_SLUG . '-clients' ), $result );
		}

		self::redirect( 'client_saved', array( 'page' => self::MENU_SLUG . '-clients' ) );
	}

	/**
	 * Download everything held about a client, as a JSON file.
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public static function handle_export_client() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		$client_id = isset( $_GET['client'] ) ? absint( wp_unslash( $_GET['client'] ) ) : 0;
		check_admin_referer( 'apcwm_export_client_' . $client_id );

		$file = APCWM_Privacy::client_export_file( $client_id );
		if ( is_wp_error( $file ) ) {
			self::redirect( 'error', array( 'page' => self::MENU_SLUG . '-clients' ), $file );
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file['name'] . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $file['json']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A JSON file download, not HTML.
		exit;
	}

	/**
	 * Anonymise a client, once the practitioner has confirmed it.
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public static function handle_anonymise_client() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_anonymise_client' );

		$client_id = isset( $_POST['client_id'] ) ? absint( wp_unslash( $_POST['client_id'] ) ) : 0;
		$back      = array(
			'page'   => self::MENU_SLUG . '-clients',
			'client' => $client_id,
		);

		if ( empty( $_POST['confirm'] ) ) {
			self::redirect( 'error', $back, new WP_Error( 'apcwm_not_confirmed', __( 'Nothing was changed. Tick the box to confirm you understand this cannot be undone.', 'ap-casework-manager' ) ) );
		}

		$result = APCWM_Clients::anonymise( $client_id );
		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', $back, $result );
		}
		self::redirect( 'client_anonymised', $back );
	}

	/**
	 * Measure again whether the web server refuses direct requests for
	 * casework files.
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public static function handle_check_protection() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_check_protection' );

		APCWM_Files::protection( true );
		self::redirect( 'protection_checked', array( 'page' => self::MENU_SLUG . '-settings' ) );
	}

	/**
	 * Delete an engagement for good, once its retention period has ended and
	 * the practitioner has confirmed it.
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public static function handle_delete_engagement() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_delete_engagement' );

		$engagement_id = isset( $_POST['engagement_id'] ) ? absint( wp_unslash( $_POST['engagement_id'] ) ) : 0;
		$back          = array(
			'page'       => self::MENU_SLUG . '-engagements',
			'engagement' => $engagement_id,
		);

		if ( empty( $_POST['confirm'] ) ) {
			self::redirect( 'error', $back, new WP_Error( 'apcwm_not_confirmed', __( 'Nothing was deleted. Tick the box to confirm you understand this cannot be undone.', 'ap-casework-manager' ) ) );
		}

		$result = APCWM_Privacy::delete_engagement( $engagement_id );
		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', $back, $result );
		}
		self::redirect( 'engagement_deleted', array( 'page' => self::MENU_SLUG . '-engagements' ) );
	}

	/**
	 * Create or update an engagement.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function handle_save_engagement() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_save_engagement' );

		$engagement_id = isset( $_POST['engagement_id'] ) ? absint( wp_unslash( $_POST['engagement_id'] ) ) : 0;

		$data = array(
			'title'             => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
			'research_question' => isset( $_POST['research_question'] ) ? sanitize_textarea_field( wp_unslash( $_POST['research_question'] ) ) : '',
		);

		// The client is chosen once, when the engagement is created; an
		// engagement never moves between clients.
		if ( ! $engagement_id ) {
			$data['client_id'] = isset( $_POST['client_id'] ) ? absint( wp_unslash( $_POST['client_id'] ) ) : 0;
		}

		$result = $engagement_id
			? APCWM_Engagement::update( $engagement_id, $data )
			: APCWM_Engagement::create( $data );

		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', array( 'page' => self::MENU_SLUG . '-engagements' ), $result );
		}

		$target = $engagement_id ? $engagement_id : (int) $result;
		self::redirect(
			'engagement_saved',
			array(
				'page'       => self::MENU_SLUG . '-engagements',
				'engagement' => $target,
			)
		);
	}

	/**
	 * Move an engagement to a new status.
	 *
	 * @since  0.1.0
	 * @return void
	 */
	public static function handle_transition() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_transition' );

		$engagement_id = isset( $_POST['engagement_id'] ) ? absint( wp_unslash( $_POST['engagement_id'] ) ) : 0;
		$to            = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : '';
		$note          = isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '';
		$force         = ! empty( $_POST['force'] );

		$result = APCWM_Engagement::transition(
			$engagement_id,
			$to,
			array(
				'context' => 'admin',
				'note'    => $note,
				'force'   => $force,
			)
		);

		$args = array(
			'page'       => self::MENU_SLUG . '-engagements',
			'engagement' => $engagement_id,
		);

		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', $args, $result );
		}

		self::redirect( 'transitioned', $args );
	}

	/**
	 * Issue an access token for an engagement.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	public static function handle_issue_token() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_issue_token' );

		$engagement_id = isset( $_POST['engagement_id'] ) ? absint( wp_unslash( $_POST['engagement_id'] ) ) : 0;
		$scope         = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		$pin           = isset( $_POST['pin'] ) ? sanitize_text_field( wp_unslash( $_POST['pin'] ) ) : '';
		$expires_in    = isset( $_POST['expires_in'] ) ? absint( wp_unslash( $_POST['expires_in'] ) ) : 0;
		$label         = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';

		$issued = APCWM_Tokens::issue(
			$engagement_id,
			$scope,
			array(
				'pin'        => $pin,
				'expires_in' => $expires_in,
				'label'      => $label,
			)
		);

		// Return to whichever tab asked for the link.
		$tab  = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'intake';
		$args = array(
			'page'       => self::MENU_SLUG . '-engagements',
			'engagement' => $engagement_id,
			'tab'        => $tab,
		);

		if ( is_wp_error( $issued ) ) {
			self::redirect( 'error', $args, $issued );
		}

		// The raw token exists for exactly this one hand-off. It goes in a
		// short-lived transient keyed to this user rather than in the redirect
		// URL, because a URL is logged by the server, kept in browser history
		// and sent in a referrer.
		set_transient( 'apcwm_new_token_' . get_current_user_id(), $issued['url'], 5 * MINUTE_IN_SECONDS );

		self::redirect( 'token_issued', $args );
	}

	/**
	 * Revoke an access token.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	public static function handle_revoke_token() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_revoke_token' );

		$engagement_id = isset( $_POST['engagement_id'] ) ? absint( wp_unslash( $_POST['engagement_id'] ) ) : 0;
		$token_id      = isset( $_POST['token_id'] ) ? absint( wp_unslash( $_POST['token_id'] ) ) : 0;

		$tab  = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : 'intake';
		$args = array(
			'page'       => self::MENU_SLUG . '-engagements',
			'engagement' => $engagement_id,
			'tab'        => $tab,
		);

		// A token belongs to an engagement. Check this one belongs to the
		// engagement named in the request, so a guessed id cannot revoke
		// somebody else's link.
		$token = null;
		foreach ( APCWM_Tokens::for_engagement( $engagement_id ) as $candidate ) {
			if ( (int) $candidate['id'] === $token_id ) {
				$token = $candidate;
				break;
			}
		}

		if ( ! $token ) {
			self::redirect(
				'error',
				$args,
				new WP_Error( 'apcwm_token_not_found', __( 'That link was not found on this engagement.', 'ap-casework-manager' ) )
			);
		}

		$result = APCWM_Tokens::revoke( $token_id );
		if ( is_wp_error( $result ) ) {
			self::redirect( 'error', $args, $result );
		}

		self::redirect( 'token_revoked', $args );
	}

	/**
	 * Stream a stored file to the practitioner.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	public static function handle_download() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_download' );

		$file_id = isset( $_GET['file'] ) ? absint( wp_unslash( $_GET['file'] ) ) : 0;

		$result = APCWM_Files::stream( $file_id );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
	}

	/**
	 * Save the settings screen.
	 *
	 * @since  0.4.0
	 * @return void
	 */
	public static function handle_save_settings() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to change casework.', 'ap-casework-manager' ) );
		}
		check_admin_referer( 'apcwm_save_settings' );

		foreach ( array( 'apcwm_brand_name', 'apcwm_brand_footer' ) as $key ) {
			update_option( $key, isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '' );
		}

		update_option( 'apcwm_brand_logo', isset( $_POST['apcwm_brand_logo'] ) ? esc_url_raw( wp_unslash( $_POST['apcwm_brand_logo'] ) ) : '' );

		// A colour that is not a colour would be printed into a style block, so
		// it is validated here rather than trusted to the browser's picker.
		$accent = isset( $_POST['apcwm_brand_accent'] ) ? sanitize_hex_color( wp_unslash( $_POST['apcwm_brand_accent'] ) ) : '';
		update_option( 'apcwm_brand_accent', $accent ? $accent : '#2c5f5d' );

		$email = isset( $_POST['apcwm_notify_email'] ) ? sanitize_email( wp_unslash( $_POST['apcwm_notify_email'] ) ) : '';
		update_option( 'apcwm_notify_email', is_email( $email ) ? $email : '' );

		update_option( 'apcwm_consent_text', isset( $_POST['apcwm_consent_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['apcwm_consent_text'] ) ) : '' );

		$megabytes = isset( $_POST['apcwm_max_upload_mb'] ) ? absint( wp_unslash( $_POST['apcwm_max_upload_mb'] ) ) : 20;
		update_option( 'apcwm_max_upload_bytes', max( 1, min( 200, $megabytes ) ) * MB_IN_BYTES );

		$years = isset( $_POST['apcwm_retention_years'] ) ? absint( wp_unslash( $_POST['apcwm_retention_years'] ) ) : 6;
		update_option( 'apcwm_retention_years', min( 50, $years ) );

		update_option( APCWM_Deactivator::DESTROY_OPTION, empty( $_POST['apcwm_destroy_on_uninstall'] ) ? '' : '1' );

		/**
		 * Fires when the settings screen is saved, after the nonce and the
		 * capability have been checked and this screen's own options written.
		 *
		 * @since 0.5.0
		 */
		do_action( 'apcwm_save_settings' );

		self::redirect( 'settings_saved', array( 'page' => self::MENU_SLUG . '-settings' ) );
	}

	/**
	 * A nonced download link for a stored file.
	 *
	 * @since  0.2.0
	 * @param  int $file_id File row ID.
	 * @return string
	 */
	public static function file_url( $file_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'apcwm_download',
					'file'   => absint( $file_id ),
				),
				admin_url( 'admin-post.php' )
			),
			'apcwm_download'
		);
	}

	/**
	 * Build a URL to one of this plugin's screens.
	 *
	 * @since  0.1.0
	 * @param  string $page Page slug suffix, e.g. '-engagements'.
	 * @param  array  $args Extra query arguments.
	 * @return string
	 */
	public static function url( $page = '', $args = array() ) {
		$args['page'] = self::MENU_SLUG . $page;
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}
}
