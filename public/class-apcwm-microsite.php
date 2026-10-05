<?php
/**
 * AP Casework Manager - Client micro-site
 *
 * Rewrite rules, token authentication and the template loader for everything a
 * client sees (spec-08 Section 6). This class renders the intake form. A link
 * of any other scope registered on apcwm_token_scopes is handed to the
 * apcwm_render_link action, with its rewrite rules registered on
 * apcwm_rewrite_rules.
 *
 * The pages here are SELF-CONTAINED documents with their own minimal CSS. They
 * do not load the active theme, because the practitioner's theme is not part of
 * the contract and a theme update must not be able to break a client's form.
 *
 * Every response carries noindex, as a header AND a meta tag: a tokenised URL
 * that reaches a search index is a private page made public.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/public
 * @since      0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public, tokenised surfaces.
 *
 * @since 0.2.0
 */
class APCWM_Microsite {

	/**
	 * The URL segment every client page sits under.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	const BASE = 'ap-client';

	/**
	 * The option holding the rewrite-rules version, so a change to the rules
	 * flushes them once rather than on every request.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	const RULES_OPTION  = 'apcwm_rules_version';
	const RULES_VERSION = 4;

	/**
	 * Register hooks.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrites' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ) );
		add_action( 'admin_post_nopriv_apcwm_intake_save', array( __CLASS__, 'handle_intake_save' ) );
		add_action( 'admin_post_apcwm_intake_save', array( __CLASS__, 'handle_intake_save' ) );
	}

	/**
	 * The rewrite rules: pattern => query.
	 *
	 * @since  0.5.0
	 * @return array<string,string>
	 */
	public static function rules() {
		$rules = array(
			'^' . self::BASE . '/([A-Za-z0-9]{43})/?$' => 'index.php?apcwm_token=$matches[1]',
		);

		/**
		 * Filters the client-link rewrite rules.
		 *
		 * Every rule must sit under the ap-client/{token}/ base, so the token
		 * check in route() guards it.
		 *
		 * @since 0.5.0
		 * @param array<string,string> $rules Pattern => query.
		 */
		return (array) apply_filters( 'apcwm_rewrite_rules', $rules );
	}

	/**
	 * Register the rewrite rules.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	public static function add_rewrites() {
		foreach ( self::rules() as $pattern => $query ) {
			add_rewrite_rule( $pattern, $query, 'top' );
		}

		self::heal_rules();
	}

	/**
	 * Make sure the stored rewrite rules actually contain ours.
	 *
	 * A version flag alone is NOT enough, and this is measured rather than
	 * theoretical: the rules were flushed away during testing and the flag
	 * said the work had already been done, so every client link returned 404
	 * with nothing reporting a problem. Anything on the site can flush the
	 * rules - another plugin, a theme, a permalink save - and if that happens
	 * before this class has registered its rules, ours are simply absent.
	 *
	 * So the check reads the stored rules and looks for our own, which moves
	 * when the thing we care about is broken rather than when a bookkeeping
	 * flag is unset. The flush is rate limited by a transient so a site that
	 * cannot write the option never flushes on every request.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	protected static function heal_rules() {
		$version_changed = (int) get_option( self::RULES_OPTION ) !== self::RULES_VERSION;

		// EVERY rule this site registers, not merely one of them: a rule added
		// later (by a different edition of the plugin, say) is exactly the one
		// the stored set will be missing.
		$stored  = get_option( 'rewrite_rules' );
		$missing = false;
		if ( is_array( $stored ) ) {
			$missing = (bool) array_diff( array_keys( self::rules() ), array_keys( $stored ) );
		}

		if ( ! $version_changed && ! $missing ) {
			return;
		}

		// Never flush more than once every few minutes, whatever the cause.
		if ( $missing && ! $version_changed && get_transient( 'apcwm_rules_flushed' ) ) {
			return;
		}

		flush_rewrite_rules();
		update_option( self::RULES_OPTION, self::RULES_VERSION );
		set_transient( 'apcwm_rules_flushed', 1, 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Register the query variables.
	 *
	 * These are the fallback route for a site whose permalinks are plain, where
	 * the rewrite rules above never match.
	 *
	 * @since  0.2.0
	 * @param  string[] $vars Registered query vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'apcwm_token';
		return $vars;
	}

	/**
	 * Route a tokenised request.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	public static function route() {
		$token = get_query_var( 'apcwm_token' );
		if ( ! $token ) {
			return;
		}

		// A posted PIN must come from this link's own PIN form, so the form's
		// nonce is checked BEFORE the PIN is read or verify() runs (verify()
		// counts attempts and marks the link used). A stale page - left open
		// past the nonce's life - is asked again, and nothing is counted.
		if ( isset( $_POST['apcwm_pin'] ) && ( ! isset( $_POST['apcwm_form_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['apcwm_form_nonce'] ) ), self::nonce_action( $token ) ) ) ) {
			self::render(
				'pin',
				array(
					'token'   => $token,
					'action'  => self::here( $token ),
					'message' => __( 'This page had been open for a long time. Please enter your PIN again.', 'ap-casework-manager' ),
				)
			);
		}

		// The PIN is read from a POST body only: in a query string it would be
		// kept in browser history and server logs.
		$pin = isset( $_POST['apcwm_pin'] ) ? sanitize_text_field( wp_unslash( $_POST['apcwm_pin'] ) ) : '';

		$verified = APCWM_Tokens::verify( $token, $pin );

		if ( is_wp_error( $verified ) ) {
			if ( 'apcwm_pin_required' === $verified->get_error_code() || 'apcwm_pin_wrong' === $verified->get_error_code() ) {
				self::render(
					'pin',
					array(
						'token'   => $token,
						'action'  => self::here( $token ),
						'message' => 'apcwm_pin_wrong' === $verified->get_error_code() ? $verified->get_error_message() : '',
					)
				);
			}
			self::render( 'message', array( 'message' => $verified->get_error_message() ) );
		}

		// A PIN typed with this request was right: remember it, so the page's
		// forms and the link's other pages do not ask again - then send the
		// client to the same page by GET, so a refresh cannot resubmit the PIN
		// and the page they read authenticates from the proof cookie alone.
		if ( '' !== $pin ) {
			APCWM_Tokens::remember_pin( $verified );
			wp_safe_redirect( self::here( $token ), 303 );
			exit;
		}

		/**
		 * Fires for every verified link, before this class renders the intake
		 * form. A handler that answers the request - a page, a download - must
		 * end it; one that does not recognise the request returns.
		 *
		 * @since 0.5.0
		 * @param array  $verified The verified token row.
		 * @param string $token    The raw token.
		 */
		do_action( 'apcwm_render_link', $verified, $token );

		if ( APCWM_Tokens::SCOPE_INTAKE === $verified['scope'] ) {
			self::render_intake( $verified );
		}

		// Nothing rendered it: a link this site cannot open. Say so plainly
		// rather than showing a blank page or a misleading error about the
		// link itself.
		self::render(
			'message',
			array(
				'message' => __( 'This link cannot be opened at the moment. Please contact your researcher.', 'ap-casework-manager' ),
			)
		);
		exit;
	}

	/**
	 * The address of the page this request is for: the page a PIN prompt
	 * posts back to and, once the PIN is right, redirects to.
	 *
	 * Rebuilt from the route's query variables by APCWM_Tokens::url(), never
	 * from the request's own address - so it is right for Plain permalinks
	 * (where the token itself is a query variable, which stripping the query
	 * string would have dropped) as well as pretty ones, and it carries no
	 * other query arguments, the PIN included.
	 *
	 * @since  1.0.0
	 * @param  string $token The raw token.
	 * @return string
	 */
	protected static function here( $token ) {
		return APCWM_Tokens::url(
			$token,
			array(
				'section' => (string) get_query_var( 'apcwm_section' ),
				'item'    => absint( get_query_var( 'apcwm_item' ) ),
				'file'    => absint( get_query_var( 'apcwm_file' ) ),
			)
		);
	}

	/**
	 * Extra stylesheet handles a page asked for (use_style()).
	 *
	 * @since 1.0.0
	 * @var string[]
	 */
	protected static $page_styles = array();

	/**
	 * Ask for a registered stylesheet on the client page being rendered.
	 *
	 * Call before the page's header is included; styles() enqueues it.
	 *
	 * @since  1.0.0
	 * @param  string $handle A handle registered with wp_register_style().
	 * @return void
	 */
	public static function use_style( $handle ) {
		self::$page_styles[] = (string) $handle;
	}

	/**
	 * The stylesheets a client page prints, through WordPress's own style
	 * API: enqueued here with wp_enqueue_style(), then printed by the page
	 * head with wp_print_styles().
	 *
	 * These pages never call wp_head() - they are deliberately free of the
	 * theme, so a theme change cannot break a form a client is part-way
	 * through - so the head prints exactly these handles, never the site's
	 * whole style queue.
	 *
	 * @since  1.0.0
	 * @param  string $accent The practice's accent colour, already sanitised.
	 * @return string[] Handles to print.
	 */
	public static function styles( $accent ) {
		wp_enqueue_style( 'apcwm-public', APCWM_URL . 'public/css/apcwm-public.css', array(), APCWM_VERSION );
		wp_add_inline_style( 'apcwm-public', ':root { --apcwm-accent: ' . $accent . '; }' );

		/**
		 * Filters the stylesheet handles every client page prints.
		 *
		 * Register the stylesheet (wp_register_style()) and return the handles
		 * with it added; every handle is enqueued here.
		 *
		 * @since 1.0.0
		 * @param string[] $handles Registered style handles.
		 */
		$handles = (array) apply_filters( 'apcwm_client_page_styles', array( 'apcwm-public' ) );
		$handles = array_values( array_unique( array_merge( $handles, self::$page_styles ) ) );

		foreach ( $handles as $handle ) {
			wp_enqueue_style( $handle );
		}

		return $handles;
	}

	/**
	 * The nonce action for a form on one link's pages.
	 *
	 * Per link, and keyed on the token's hash, never the token: the token is
	 * the credential, and the nonce adds the WordPress check on top of it.
	 *
	 * @since  1.0.0
	 * @param  string $raw The raw token.
	 * @return string
	 */
	public static function nonce_action( $raw ) {
		return 'apcwm_link_' . substr( APCWM_Tokens::hash( (string) $raw ), 0, 16 );
	}

	/**
	 * Print the nonce field for a form on one link's pages.
	 *
	 * @since  1.0.0
	 * @param  string $raw The raw token.
	 * @return void
	 */
	public static function nonce_field( $raw ) {
		wp_nonce_field( self::nonce_action( $raw ), 'apcwm_form_nonce' );
	}

	/**
	 * Answer a client form whose nonce failed, and stop.
	 *
	 * Each handler checks the nonce itself, first, with wp_verify_nonce(); this
	 * is only the reply. It changes nothing about the link (APCWM_Tokens::peek()
	 * counts no attempt and leaves "last used" alone) and keeps nothing the
	 * client sent - only the reason is carried back to the page, and only for
	 * a link this browser may open.
	 *
	 * @since  1.0.0
	 * @param  string $raw     The raw token.
	 * @param  string $message Why nothing was saved.
	 * @param  string $url     The page to return to. Defaults to the link.
	 * @return void
	 */
	public static function refuse_stale( $raw, $message, $url = '' ) {
		$row = APCWM_Tokens::peek( $raw );
		if ( ! $row ) {
			self::render( 'message', array( 'message' => __( 'This page had been open for a long time. Please open your link again.', 'ap-casework-manager' ) ) );
		}
		self::bounce( $row, array( 'error' => $message ), $url );
	}

	/**
	 * Render the intake form for a verified token.
	 *
	 * @since  0.2.0
	 * @param  array $token_row The verified token row.
	 * @return void
	 */
	protected static function render_intake( $token_row ) {
		$engagement_id = (int) $token_row['engagement_id'];
		$engagement    = APCWM_Engagement::get( $engagement_id );

		if ( ! $engagement ) {
			self::render( 'message', array( 'message' => __( 'That link is no longer valid.', 'ap-casework-manager' ) ) );
		}

		if ( APCWM_Intake::is_submitted( $engagement_id ) ) {
			self::render(
				'message',
				array(
					'heading' => __( 'Thank you', 'ap-casework-manager' ),
					'message' => __( 'Your form has been sent. Your researcher will be in touch.', 'ap-casework-manager' ),
				)
			);
		}

		// Carry a rejected submission's values back to the form so nothing the
		// client typed is lost to a validation error.
		$notice = get_transient( self::draft_key( $token_row['id'] ) );
		if ( $notice ) {
			delete_transient( self::draft_key( $token_row['id'] ) );
		}

		self::render(
			'intake-form',
			array(
				'token'      => get_query_var( 'apcwm_token' ),
				'token_row'  => $token_row,
				'engagement' => $engagement,
				'answers'    => is_array( $notice ) && isset( $notice['answers'] ) ? $notice['answers'] : APCWM_Intake::responses( $engagement_id ),
				'error'      => is_array( $notice ) && isset( $notice['error'] ) ? $notice['error'] : '',
				'saved'      => is_array( $notice ) && ! empty( $notice['saved'] ),
				'files'      => APCWM_Files::for_engagement( $engagement_id, 'intake_upload' ),
			)
		);
	}

	/**
	 * The transient key carrying a rejected submission back to the form.
	 *
	 * Keyed on the TOKEN, not the user: the client has no account, so there is
	 * no session to hang this on.
	 *
	 * @since  0.2.0
	 * @param  int $token_id Token row ID.
	 * @return string
	 */
	public static function draft_key( $token_id ) {
		return 'apcwm_form_' . absint( $token_id );
	}

	/**
	 * Handle a submitted intake form.
	 *
	 * Reached by logged-out clients through admin-post.php. The credential is
	 * the token in the request body, verified here - not the WordPress session,
	 * which a client does not have.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	public static function handle_intake_save() {
		// The token is read first only because it names the nonce action (one
		// per link). Nothing else is read, and nothing is verified, counted or
		// stored, until the nonce has passed.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read only to name the nonce action, which is verified immediately below.
		$token = isset( $_POST['apcwm_token'] ) ? sanitize_text_field( wp_unslash( $_POST['apcwm_token'] ) ) : '';

		if ( ! isset( $_POST['apcwm_form_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['apcwm_form_nonce'] ) ), self::nonce_action( $token ) ) ) {
			// A page left open past the nonce's life: nothing was saved, and
			// what they typed was not read. They return to their form - with
			// anything saved earlier - and the reason.
			self::refuse_stale( $token, __( 'This page had been open for a long time, so this was not saved. Anything you saved before is shown below - please add what was missing and press the button again. Any files will need choosing again.', 'ap-casework-manager' ) );
		}

		// Then the link and its PIN: the token is the client's credential.
		$pin = isset( $_POST['apcwm_pin'] ) ? sanitize_text_field( wp_unslash( $_POST['apcwm_pin'] ) ) : '';

		$verified = APCWM_Tokens::verify( $token, $pin );
		if ( is_wp_error( $verified ) ) {
			self::render( 'message', array( 'message' => $verified->get_error_message() ) );
		}

		if ( APCWM_Tokens::SCOPE_INTAKE !== $verified['scope'] ) {
			self::render( 'message', array( 'message' => __( 'That link cannot be used to send this form.', 'ap-casework-manager' ) ) );
		}

		$engagement_id = (int) $verified['engagement_id'];

		$submit = isset( $_POST['apcwm_submit'] );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The raw array is handed straight to validate(), which sanitises every value per its declared type; sanitising here first would flatten the nested subject blocks.
		$raw = isset( $_POST['apcwm'] ) ? wp_unslash( $_POST['apcwm'] ) : array();
		$raw = is_array( $raw ) ? $raw : array();

		// Files first: an upload that is stored but whose answers then fail
		// validation is still the client's file, and they should not have to
		// choose it again.
		$upload_errors = self::handle_uploads( $engagement_id );

		$answers = APCWM_Intake::validate( $raw, $submit );

		if ( is_wp_error( $answers ) ) {
			// Keep a draft of what they typed even though it is incomplete, so
			// a validation failure never costs them their work.
			$draft = APCWM_Intake::validate( $raw, false );
			if ( ! is_wp_error( $draft ) ) {
				APCWM_Intake::save( $engagement_id, $draft, false );
			}
			self::bounce(
				$verified,
				array(
					'answers' => is_wp_error( $draft ) ? array() : $draft,
					'error'   => $answers->get_error_message() . self::join_errors( $upload_errors ),
				)
			);
		}

		$saved = APCWM_Intake::save( $engagement_id, $answers, $submit );

		if ( is_wp_error( $saved ) ) {
			self::bounce(
				$verified,
				array(
					'answers' => $answers,
					'error'   => $saved->get_error_message(),
				)
			);
		}

		if ( $submit ) {
			// The links have done their job. Revoking them means a forwarded
			// email cannot reopen somebody's intake later.
			//
			// EVERY live intake link for this engagement, not just the one
			// that was used: a practitioner who re-sent the link because the
			// first email went astray has two in circulation, and leaving the
			// other one live would leave a way back into a completed form.
			self::revoke_intake_links( $engagement_id );
			self::render(
				'message',
				array(
					'heading' => __( 'Thank you', 'ap-casework-manager' ),
					'message' => __( 'Your answers have been sent. Your researcher will read them and be in touch.', 'ap-casework-manager' ),
				)
			);
		}

		self::bounce(
			$verified,
			array(
				'answers' => $answers,
				'saved'   => true,
				'error'   => self::join_errors( $upload_errors ),
			)
		);
	}

	/**
	 * Revoke every live intake link for an engagement.
	 *
	 * @since  0.2.0
	 * @param  int $engagement_id Engagement ID.
	 * @return int How many links were revoked.
	 */
	public static function revoke_intake_links( $engagement_id ) {
		$revoked = 0;
		foreach ( APCWM_Tokens::for_engagement( $engagement_id, APCWM_Tokens::SCOPE_INTAKE ) as $link ) {
			if ( APCWM_Tokens::is_live( $link ) ) {
				APCWM_Tokens::revoke( (int) $link['id'] );
				++$revoked;
			}
		}
		return $revoked;
	}

	/**
	 * Store any files attached to this submission.
	 *
	 * @since  0.2.0
	 * @param  int $engagement_id Engagement ID.
	 * @return string[] Messages for uploads that were refused.
	 */
	protected static function handle_uploads( $engagement_id ) {
		$errors = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller, handle_intake_save(), verified the form's nonce and then the link's token before calling this.
		if ( empty( $_FILES['apcwm_uploads'] ) || ! is_array( $_FILES['apcwm_uploads'] ) ) {
			return $errors;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- $_FILES metadata; every member is validated inside APCWM_Files::store(), which is the only thing that trusts it.
		$bundle = $_FILES['apcwm_uploads'];

		if ( ! isset( $bundle['name'] ) || ! is_array( $bundle['name'] ) ) {
			return $errors;
		}

		$count = count( $bundle['name'] );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! isset( $bundle['error'][ $i ] ) || UPLOAD_ERR_NO_FILE === (int) $bundle['error'][ $i ] ) {
				continue;
			}

			$file = array(
				'name'     => isset( $bundle['name'][ $i ] ) ? $bundle['name'][ $i ] : '',
				'type'     => isset( $bundle['type'][ $i ] ) ? $bundle['type'][ $i ] : '',
				'tmp_name' => isset( $bundle['tmp_name'][ $i ] ) ? $bundle['tmp_name'][ $i ] : '',
				'error'    => (int) $bundle['error'][ $i ],
				'size'     => isset( $bundle['size'][ $i ] ) ? (int) $bundle['size'][ $i ] : 0,
			);

			$stored = APCWM_Files::store( $file, $engagement_id, 'intake_upload', 'client' );
			if ( is_wp_error( $stored ) ) {
				$errors[] = sprintf(
					/* translators: 1: file name, 2: the reason. */
					__( '%1$s was not uploaded: %2$s', 'ap-casework-manager' ),
					sanitize_file_name( (string) $file['name'] ),
					$stored->get_error_message()
				);
			}
		}

		return $errors;
	}

	/**
	 * Fold a list of upload problems into one sentence.
	 *
	 * @since  0.2.0
	 * @param  string[] $errors Messages.
	 * @return string
	 */
	protected static function join_errors( $errors ) {
		return $errors ? ' ' . implode( ' ', $errors ) : '';
	}

	/**
	 * Send the client back to their form, carrying state.
	 *
	 * @since  0.2.0
	 * @param  array  $token_row The verified token row.
	 * @param  array  $state     What to show on arrival.
	 * @param  string $url       The page to return to - the one that reads the
	 *                           state. Defaults to the link itself.
	 * @return void
	 */
	public static function bounce( $token_row, $state, $url = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only rebuilds the address to return to. Every caller has already checked the form's nonce and then the link.
		$token = isset( $_POST['apcwm_token'] ) ? sanitize_text_field( wp_unslash( $_POST['apcwm_token'] ) ) : '';

		set_transient( self::draft_key( $token_row['id'] ), $state, 30 * MINUTE_IN_SECONDS );

		// Redirect after POST so a refresh cannot resubmit the form - and to
		// the page that shows the state, or the message is never seen and
		// turns up, stale, the next time that page is opened.
		wp_safe_redirect( '' !== $url ? $url : APCWM_Tokens::url( $token ) );
		exit;
	}

	/**
	 * Render a self-contained page and stop.
	 *
	 * @since  0.2.0
	 * @param  string $template Template name.
	 * @param  array  $args     Variables the template reads.
	 * @return void
	 */
	public static function render( $template, $args = array() ) {
		self::render_file( APCWM_PATH . 'public/partials/apcwm-' . sanitize_file_name( $template ) . '.php', $args );
	}

	/**
	 * Render a self-contained page from a template file and stop.
	 *
	 * @since  0.5.0
	 * @param  string $file Absolute path to a template inside this plugin.
	 * @param  array  $args Variables the template reads.
	 * @return void
	 */
	public static function render_file( $file, $args = array() ) {
		if ( 0 !== strpos( wp_normalize_path( (string) $file ), wp_normalize_path( APCWM_PATH ) ) || ! file_exists( $file ) ) {
			wp_die( esc_html__( 'That page is missing from this build.', 'ap-casework-manager' ) );
		}

		self::send_headers();

		$apcwm_args = $args;

		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- Path is built from a sanitised, hardcoded template name.
		include $file;
		exit;
	}

	/**
	 * Send the headers every client page carries.
	 *
	 * @since  0.2.0
	 * @return void
	 */
	protected static function send_headers() {
		if ( headers_sent() ) {
			return;
		}

		status_header( 200 );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
		header( 'Content-Type: text/html; charset=' . get_bloginfo( 'charset' ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );
	}

	/**
	 * The practitioner's branding for the client pages.
	 *
	 * @since  0.2.0
	 * @return array{name:string,logo:string,accent:string,footer:string}
	 */
	public static function branding() {
		return array(
			'name'   => (string) get_option( 'apcwm_brand_name', get_bloginfo( 'name' ) ),
			'logo'   => (string) get_option( 'apcwm_brand_logo', '' ),
			'accent' => (string) get_option( 'apcwm_brand_accent', '#2c5f5d' ),
			'footer' => (string) get_option( 'apcwm_brand_footer', '' ),
		);
	}
}
