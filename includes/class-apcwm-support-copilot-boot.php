<?php
/**
 * AP Casework Manager wiring for the vendored BWD Support Copilot widget.
 *
 * ALL Casework Manager configuration for the copilot lives here: the module in
 * includes/support-copilot/ is host-agnostic and is vendored VERBATIM from its
 * canonical home (01-Plugin-Repos/70-Shared-Modules/bwd-support-copilot, GitHub
 * blackandwhitedigital/bwd-support-copilot) - never edit the vendored copy in
 * place, and never add Casework Manager knowledge to it.
 *
 * This file is part of both editions, and is required at file scope by the main
 * plugin file. The assistant sends nothing until a user who can manage casework
 * opens it and accepts the privacy notice it shows.
 *
 * CLIENTS' INFORMATION NEVER LEAVES THE SITE: the diagnostics are counts, the
 * schema revision and three plain settings - no name, contact detail, intake
 * answer, note or file. No licence or edition is read or sent: the support
 * service works out the edition itself when it authorises a request.
 *
 * Wired to the AncestorPress standard (70-Shared-Modules/bwd-support-copilot/
 * tools/ap_standard.py, 1 Oct 2026): the site's own AI answers wherever one is
 * connected in WordPress, through the core AI Client - not this plugin's own AI
 * code, which is not in every build - and the support service answers only
 * where none is; each settings field is cleaned as it is read.
 *
 * @package APCWM_Casework_Manager
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Support Copilot for AP Casework Manager.
 *
 * @since 1.0.0
 */
class APCWM_Support_Copilot_Boot {

	/**
	 * The Support screen's slug.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const PAGE = 'apcwm-support';

	/**
	 * Register this plugin's vendored copy with the newest-wins loader and
	 * schedule the config queue.
	 *
	 * Registration only - no translated strings here. This runs early so this
	 * copy takes part in the loader's newest-wins negotiation; the config (which
	 * carries translated strings) is queued on `init`.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function register() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		require_once APCWM_PATH . 'includes/support-copilot/support-copilot.php';
		add_action( 'init', array( __CLASS__, 'init' ), 5 );
	}

	/**
	 * Queue the widget config and add the Support screen.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function init() {
		static $queued = false;
		if ( $queued ) {
			return;
		}
		$queued = true;

		$config = array(
			'id'                  => 'apcwm',
			'slug'                => 'ap-casework-manager',
			'version'             => APCWM_VERSION,
			// AncestorPress-branded per the estate rollout decision: the panel
			// header carries the suite name, the subtitle names the plugin.
			'display_name'        => __( 'AncestorPress Support Copilot', 'ap-casework-manager' ),
			'endpoint_default'    => 'https://bwtlsupport.com/wp-json/bwsa/v1',
			'endpoint_option'     => 'apcwm_copilot_endpoint',
			'token_option'        => 'apcwm_copilot_token',
			'consent_option'      => 'apcwm_copilot_consent',
			'capability'          => APCWM_Admin::CAP,
			'settings_capability' => APCWM_Admin::CAP,
			'capability_check'    => array( __CLASS__, 'user_can' ),
			'freemius_install_id' => array( __CLASS__, 'freemius_install_id' ),
			'activation_url'      => array( __CLASS__, 'activation_url' ),
			// The AncestorPress standard: the site's own AI answers wherever one is
			// connected in WordPress (Settings > Connectors); the support service
			// answers only where none is.
			'local_ai'            => array( __CLASS__, 'local_ai' ),
			'local_ai_available'  => array( __CLASS__, 'local_ai_available' ),
			'connectors_url'      => array( __CLASS__, 'connectors_url' ),
			'is_plugin_screen'    => array( __CLASS__, 'is_apcwm_screen' ),
			// Each is a plain setting this plugin's own Settings screen saves
			// (APCWM_Admin::handle_save_settings) or the schema revision.
			'settings_keys'       => array(
				'apcwm_db_rev',
				'apcwm_retention_years',
				'apcwm_max_upload_bytes',
			),
			'diagnostics'         => array( __CLASS__, 'diagnostics' ),
			'suite'               => array( __CLASS__, 'suite_manifest' ),
			// Casework Manager's identity colour (raspberry) in the AncestorPress
			// palette, assets/ancestorpress-palette.css.
			'accent'              => '#C22F63',
			'strings'             => self::strings(),
		);

		/**
		 * Filters the Support Copilot configuration before it is queued.
		 *
		 * @since 1.0.0
		 * @param array $config Widget configuration.
		 */
		$config = (array) apply_filters( 'apcwm_copilot_config', $config );

		\BlackWhiteDigital\SupportCopilot\Loader::queue( $config );

		add_action( 'admin_menu', array( __CLASS__, 'add_page' ), 20 );
		add_action( 'admin_post_apcwm_save_copilot_settings', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * The booted widget instance, or null until the loader has negotiated and
	 * booted.
	 *
	 * @since  1.0.0
	 * @return \BlackWhiteDigital\SupportCopilot\Copilot|null
	 */
	public static function instance() {
		return class_exists( '\BlackWhiteDigital\SupportCopilot\Loader' )
			? \BlackWhiteDigital\SupportCopilot\Loader::instance( 'apcwm' )
			: null;
	}

	/**
	 * Is the given admin screen one of this plugin's? Every screen hangs off the
	 * 'apcwm' menu slug, so every screen id contains "apcwm".
	 *
	 * @since  1.0.0
	 * @param  WP_Screen $screen Current screen.
	 * @return bool
	 */
	public static function is_apcwm_screen( $screen ) {
		return is_object( $screen ) && false !== strpos( (string) $screen->id, 'apcwm' );
	}

	/**
	 * The module's capability gate, routed through this plugin's single
	 * capability, so the module never calls current_user_can() itself.
	 *
	 * @since  1.0.0
	 * @param  string $capability Capability the module is checking.
	 * @return bool
	 */
	public static function user_can( $capability ) {
		return current_user_can( $capability );
	}

	/**
	 * The site's Freemius install id, present once the site has opted in, used
	 * to authorise support answers without a token.
	 *
	 * @since  1.0.0
	 * @return int
	 */
	public static function freemius_install_id() {
		if ( ! function_exists( 'apcwm_fs' ) ) {
			return 0;
		}
		$fs = apcwm_fs();
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_registered' ) || ! $fs->is_registered() ) {
			return 0;
		}
		$site = method_exists( $fs, 'get_site' ) ? $fs->get_site() : null;
		return ( is_object( $site ) && ! empty( $site->id ) ) ? (int) $site->id : 0;
	}

	/**
	 * The Freemius opt-in address, linked from the not-yet-authorised prompt.
	 *
	 * @since  1.0.0
	 * @return string
	 */
	public static function activation_url() {
		if ( ! function_exists( 'apcwm_fs' ) ) {
			return '';
		}
		$fs = apcwm_fs();
		return ( is_object( $fs ) && method_exists( $fs, 'get_activation_url' ) ) ? (string) $fs->get_activation_url() : '';
	}

	/**
	 * Local answering on the site's own AI: one reply from the WordPress core AI
	 * Client (Settings > Connectors), at the customer's own cost. The module
	 * supplies only this plugin's documentation and the administrator's question;
	 * nothing here reads Freemius, a token, a licence or any of this plugin's
	 * data, and it uses no AI code of this plugin's own, so it is the same in
	 * every build. The AncestorPress standard (1 Oct 2026): the customer's AI
	 * answers wherever one is connected; the support service answers only where
	 * none is.
	 *
	 * @param  string $system System prompt.
	 * @param  string $user   User prompt.
	 * @param  array  $opts   max_tokens.
	 * @return string|\WP_Error
	 */
	public static function local_ai( $system, $user, array $opts = array() ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new \WP_Error( 'apcwm_copilot_unavailable', __( 'The WordPress AI Client is not available on this site.', 'ap-casework-manager' ) );
		}
		$max_tokens = isset( $opts['max_tokens'] ) ? (int) $opts['max_tokens'] : 1400;
		$system     = (string) $system;
		try {
			// A combined prompt is the baseline every provider honours; a separate
			// system instruction is preferred where the client supports it. The
			// builder resolves methods via __call, so it is probed by calling inside
			// try/catch - method_exists() reports false for magic methods.
			$builder = wp_ai_client_prompt( '' === $system ? $user : $system . "\n\n" . $user )->using_max_tokens( $max_tokens );
			if ( '' !== $system ) {
				try {
					$b2 = wp_ai_client_prompt( $user )->using_max_tokens( $max_tokens )->using_system_instruction( $system );
					if ( is_object( $b2 ) ) {
						$builder = $b2;
					}
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
			$text = $builder->generate_text();
			return is_wp_error( $text ) ? $text : (string) $text;
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'apcwm_copilot_failed', __( 'The site AI provider could not produce a reply.', 'ap-casework-manager' ) );
		}
	}

	/**
	 * Whether the WordPress core AI Client has a provider that can generate text
	 * right now. The client ships with WordPress 7.0; on older sites this is false
	 * and the support service answers.
	 *
	 * @return bool
	 */
	public static function local_ai_available() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}
		try {
			return (bool) wp_ai_client_prompt( 'test' )->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Where an administrator connects an AI provider: Settings > Connectors from
	 * WordPress 7.0, the general Settings screen before it.
	 *
	 * @return string
	 */
	public static function connectors_url() {
		return admin_url( function_exists( 'wp_get_connectors' ) ? 'options-connectors.php' : 'options-general.php' );
	}

	/**
	 * Read-only diagnostics sent with each chat message: counts, the schema
	 * revision and whether the upload folder is closed to the web. Never a name,
	 * a contact detail, an intake answer, a note or a file.
	 *
	 * @since  1.0.0
	 * @return array
	 */
	public static function diagnostics() {
		global $wpdb;

		$out = array(
			'schema_rev' => (string) APCWM_DB::schema_rev(),
		);

		foreach ( array( 'clients', 'engagements', 'intake', 'files' ) as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table; identifier via %i; a diagnostic count.
			$out[ $key . '_count' ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', APCWM_DB::table( $key ) ) );
		}

		// The last measurement only - a chat request never waits for a new one.
		$protection               = get_option( APCWM_Files::PROTECTION_OPTION, array() );
		$out['upload_protection'] = is_array( $protection ) && isset( $protection['state'] ) ? (string) $protection['state'] : 'not checked';

		/**
		 * Filters the read-only diagnostics sent with each assistant request.
		 * Counts and plain settings only - never a client's information.
		 *
		 * @since 1.0.0
		 * @param array $out Diagnostic name => scalar value.
		 */
		return (array) apply_filters( 'apcwm_copilot_diagnostics', $out );
	}

	/**
	 * The other active AncestorPress plugins and their versions.
	 *
	 * @since  1.0.0
	 * @return array[] Each array( 'slug' => string, 'version' => string ).
	 */
	public static function suite_manifest() {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$manifest = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $basename ) {
			$slug = dirname( (string) $basename );
			if ( '.' === $slug || 'ap-casework-manager' === $slug ) {
				continue;
			}
			if ( 0 !== strpos( $slug, 'ap-' ) && 0 !== strpos( $slug, 'ancp-' ) ) {
				continue;
			}
			$file = WP_PLUGIN_DIR . '/' . $basename;
			if ( ! file_exists( $file ) ) {
				continue;
			}
			$data       = get_plugin_data( $file, false, false );
			$manifest[] = array(
				'slug'    => $slug,
				'version' => (string) ( $data['Version'] ?? '' ),
			);
		}
		return $manifest;
	}

	// ── The Support screen ───────────────────────────────────────────────────

	/**
	 * Add Casework > Support, last in the menu.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function add_page() {
		add_submenu_page(
			APCWM_Admin::MENU_SLUG,
			__( 'Support', 'ap-casework-manager' ),
			__( 'Support', 'ap-casework-manager' ),
			APCWM_Admin::CAP,
			self::PAGE,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Render the Support screen: the module's settings fields in this plugin's
	 * own form and nonce.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( APCWM_Admin::CAP ) ) {
			return;
		}
		$copilot = self::instance();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only notice flag set by our own redirect.
		$notice = isset( $_GET['apcwm_copilot'] ) ? sanitize_key( wp_unslash( $_GET['apcwm_copilot'] ) ) : '';
		?>
		<div class="wrap apcwm-wrap">
			<h1><?php esc_html_e( 'Support', 'ap-casework-manager' ); ?></h1>

			<?php if ( 'saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Support settings saved.', 'ap-casework-manager' ); ?></p></div>
			<?php elseif ( 'error' === $notice ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Support settings could not be saved. Please reload the page and try again.', 'ap-casework-manager' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Support Copilot', 'ap-casework-manager' ); ?></h2>
			<p><?php esc_html_e( 'The Support Copilot is the floating Help button on every Casework screen. It opens a popup chat that answers usage and setup questions instantly, grounded in documentation matched to your installed version. It is read-only: it can explain, but it can never change anything. Your clients\' information never leaves this site - no client, engagement, intake answer, note or file is ever sent, only counts of how many you have.', 'ap-casework-manager' ); ?></p>
			<p>
				<?php esc_html_e( 'Documentation:', 'ap-casework-manager' ); ?>
				<a href="<?php echo esc_url( APCWM_Admin::DOCS_URL ); ?>" target="_blank" rel="noopener"><?php echo esc_html( APCWM_Admin::DOCS_URL ); ?></a>
			</p>

			<?php if ( ! $copilot ) : ?>
				<p><?php esc_html_e( 'The Support Copilot module is not loaded.', 'ap-casework-manager' ); ?></p>
			<?php else : ?>
				<?php if ( ! $copilot->is_configured() ) : ?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'The assistant has no way to answer yet. Connect an AI provider in WordPress (Settings > Connectors) and it answers on your own AI, or connect this site to the AncestorPress support service through the optional Freemius opt-in for a few free answers a month. Either way, the Help button still opens with setup guidance.', 'ap-casework-manager' ); ?></p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'apcwm_copilot_save', 'apcwm_copilot_nonce' ); ?>
					<input type="hidden" name="action" value="apcwm_save_copilot_settings" />
					<?php
					$copilot->render_settings_fields();
					submit_button( __( 'Save support settings', 'ap-casework-manager' ) );
					?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Save the Support settings. This plugin checks its own nonce and the
	 * capability; the module's save_settings() checks its own nonce and the
	 * settings capability again and sanitises every field.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function handle_save() {
		if ( ! current_user_can( APCWM_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to change support assistant settings.', 'ap-casework-manager' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'apcwm_copilot_save', 'apcwm_copilot_nonce' );

		$copilot = self::instance();
		$result  = 'error';
		if ( $copilot ) {
			// Only the fields the settings form posts, each sanitised as it is read;
			// save_settings() also re-verifies its own nonce and the capability.
			$saved  = $copilot->save_settings( self::posted_settings() );
			$result = is_wp_error( $saved ) ? 'error' : 'saved';
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::PAGE,
					'apcwm_copilot' => $result,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * The Support settings fields from the request, each sanitised as it is read.
	 * Nothing else from the request reaches the module.
	 *
	 * @return array Field name => sanitised value.
	 */
	private static function posted_settings() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called from handle_save() after check_admin_referer().
		$fields = array(
			'bwdsc_settings_nonce'   => isset( $_POST['bwdsc_settings_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bwdsc_settings_nonce'] ) ) : '',
			'bwdsc_endpoint'         => isset( $_POST['bwdsc_endpoint'] ) ? esc_url_raw( wp_unslash( $_POST['bwdsc_endpoint'] ) ) : '',
			'bwdsc_token'            => isset( $_POST['bwdsc_token'] ) ? sanitize_text_field( wp_unslash( $_POST['bwdsc_token'] ) ) : '',
			'bwdsc_token_clear'      => empty( $_POST['bwdsc_token_clear'] ) ? '' : '1',
			'bwdsc_withdraw_consent' => empty( $_POST['bwdsc_withdraw_consent'] ) ? '' : '1',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $fields;
	}

	/**
	 * Every widget text, translated here so the vendored module carries no text
	 * domain. Generated from the AncestorPress standard
	 * (70-Shared-Modules/bwd-support-copilot/tools/ap_standard.py) so the six
	 * AncestorPress plugins say the same thing: change it there, not here.
	 *
	 * @return array
	 */
	private static function strings() {
		return array(
			'launcher_label'                   => __( 'Help', 'ap-casework-manager' ),
			'launcher_title'                   => __( 'Open the AncestorPress support assistant (answers usage and setup questions on this screen, no page change)', 'ap-casework-manager' ),
			'panel_subtitle'                   => __( 'Instant answers about AP Casework Manager', 'ap-casework-manager' ),
			'consent_heading'                  => __( 'Before you start', 'ap-casework-manager' ),
			/* translators: %host%: hostname of the support service endpoint (replaced by the widget, not by sprintf). */
			'consent_body'                     => __( 'When this site has an AI provider connected in WordPress (Settings > Connectors), the assistant tries that provider first, at your own cost: your question and chat history go to that provider, and the assistant only fetches the matching product documentation from %host%, sending your site address, the plugin and its version, the admin screen you are on and any support token or Freemius installation identifier - never your question. If that local answer fails and this site is connected to the support service, the assistant automatically falls back to the support service. When the support service answers (no AI provider is connected, or the local answer failed), it receives: your question and recent chat history; your site address and, where available, its Freemius installation identifier or support token, used to authorise the request and apply fair-use limits; the plugin version and those of the other AncestorPress plugins installed; the admin screen you are on; and a short whitelist of non-sensitive diagnostics - your database schema revision, how long you keep closed engagements, your upload size limit, whether your upload folder is closed to the web, and how many clients, engagements, intake forms and files you have. Your clients\' information itself is never sent: no name, contact detail, intake answer, note or file leaves your site, only the counts. Passwords and API keys are never collected, and the assistant cannot change anything on your site. Ordinary questions are not kept after they are answered; only if you choose "Send to support" is the conversation retained, with the email address you give and your WordPress first and last name, so that it can become a support ticket.', 'ap-casework-manager' ),
			'consent_accept'                   => __( 'Agree and start chatting', 'ap-casework-manager' ),
			'consent_accept_hint'              => __( 'Records your agreement for this whole site and enables the assistant for everyone who can use it. Only a user who can manage casework can accept. You can withdraw consent on the Casework > Support screen.', 'ap-casework-manager' ),
			'greeting'                         => __( 'Hi! Ask me anything about setting up or using AP Casework Manager - enquiries and engagements, clients, the intake form and its private links, uploads, your settings, or the privacy tools. I answer from documentation matched to your installed version.', 'ap-casework-manager' ),
			'input_placeholder'                => __( 'Type your question…', 'ap-casework-manager' ),
			'send'                             => __( 'Send', 'ap-casework-manager' ),
			'thinking'                         => __( 'Thinking…', 'ap-casework-manager' ),
			'error_generic'                    => __( 'Sorry - the assistant could not be reached. Please try again in a moment.', 'ap-casework-manager' ),
			'soft_gate'                        => __( 'Usage and setup questions are handled right here in the assistant. Support tickets are prioritised for bugs, billing and data issues.', 'ap-casework-manager' ),
			'escalate_anyway'                  => __( 'Still need to raise a ticket?', 'ap-casework-manager' ),
			'escalate_offer'                   => __( 'Not solved? You can send this conversation to the support team.', 'ap-casework-manager' ),
			'escalate_button'                  => __( 'Send to support', 'ap-casework-manager' ),
			'escalate_confirm_label'           => __( 'Your email for ticket replies', 'ap-casework-manager' ),
			'escalate_confirm_hint'            => __( 'The full chat transcript, the diagnostic snapshot and your WordPress first and last name are attached to the ticket so support can see what was already tried. Your clients\' information is not attached.', 'ap-casework-manager' ),
			'escalate_send'                    => __( 'Create ticket', 'ap-casework-manager' ),
			'escalate_cancel'                  => __( 'Cancel', 'ap-casework-manager' ),
			'escalated_prefix'                 => __( 'Ticket created:', 'ap-casework-manager' ),
			'close_title'                      => __( 'Close the assistant (your conversation is kept until you leave this page)', 'ap-casework-manager' ),
			'new_chat'                         => __( 'New chat', 'ap-casework-manager' ),
			'new_chat_title'                   => __( 'Clear this conversation and start again', 'ap-casework-manager' ),
			'disabled_notice'                  => __( 'The assistant cannot answer yet: connect an AI provider in WordPress (Settings > Connectors), or connect this site to the support service.', 'ap-casework-manager' ),
			'local_no_answer'                  => __( 'The AI provider connected to this site could not answer this from the documentation available. Rephrasing may help, and the optional AncestorPress support service - set up on the Casework > Support screen - can also answer questions and reach human support.', 'ap-casework-manager' ),
			'escalate_needs_service'           => __( 'Sending a conversation to human support uses the support service, which is not connected on this site.', 'ap-casework-manager' ),
			'answered_local'                   => __( 'Answered by your site AI provider', 'ap-casework-manager' ),
			'answered_local_title'             => __( 'This reply was written by the AI provider connected to this site, at your own cost, using product documentation fetched from the support service.', 'ap-casework-manager' ),
			/* translators: %d: number of free hub-answered questions remaining this month (replaced by the widget, not by sprintf). */
			'allowance_left'                   => __( '%d free assistant answer(s) left this month on this site.', 'ap-casework-manager' ),
			'consent_denied'                   => __( 'Only a user who can manage casework can enable the assistant for this site.', 'ap-casework-manager' ),
			'settings_error_cap'               => __( 'You are not allowed to change support assistant settings.', 'ap-casework-manager' ),
			'settings_error_nonce'             => __( 'Security check failed - please reload the page and try again.', 'ap-casework-manager' ),
			'settings_error_https'             => __( 'The support endpoint must be an https:// URL.', 'ap-casework-manager' ),
			'settings_token_label'             => __( 'Support token', 'ap-casework-manager' ),
			'settings_token_ph_set'            => __( '•••••••• (a token is set - leave blank to keep it)', 'ap-casework-manager' ),
			'settings_token_ph_unset'          => __( 'Paste the support token AncestorPress gave you', 'ap-casework-manager' ),
			/* translators: %state%: "enabled" or "disabled" (replaced by the widget, not by sprintf). */
			'settings_token_desc'              => __( 'Authorises this site with the AncestorPress support service, which answers when this site has no AI provider of its own and handles tickets. The service stays %state% until a valid token is entered or the site is connected through the Freemius opt-in. The token is stored in this site\'s database and sent only to the support endpoint below - never to the browser.', 'ap-casework-manager' ),
			'settings_state_enabled'           => __( 'enabled', 'ap-casework-manager' ),
			'settings_state_disabled'          => __( 'disabled', 'ap-casework-manager' ),
			'settings_token_clear_label'       => __( 'Clear the stored token (turns off token-based access).', 'ap-casework-manager' ),
			'settings_endpoint_label'          => __( 'Support endpoint', 'ap-casework-manager' ),
			'settings_endpoint_desc'           => __( 'Base URL of the support service the assistant talks to (must be https://). Leave blank to use the default shown below. Only change this if AncestorPress tells you to.', 'ap-casework-manager' ),
			'settings_mode_label'              => __( 'Answer mode', 'ap-casework-manager' ),
			'settings_mode_local_title'        => __( 'This site\'s own AI (detected)', 'ap-casework-manager' ),
			'settings_mode_local_desc'         => __( 'Questions are answered by the AI provider connected to this site, at your own cost. The support service is asked only for the matching documentation (never your question). If your AI cannot answer and this site is connected to the support service, the assistant automatically falls back to it, and your question and recent chat history are then sent to the service. Replies answered by your AI are labelled in the chat.', 'ap-casework-manager' ),
			'settings_mode_hub_title'          => __( 'Support service', 'ap-casework-manager' ),
			'settings_mode_hub_desc'           => __( 'Questions are answered by the AncestorPress support service, using documentation matched to your installed version - a few free answers a month. Connect an AI provider in WordPress (Settings > Connectors) and your own AI answers instead, as often as you like.', 'ap-casework-manager' ),
			'settings_consent_label'           => __( 'Privacy consent', 'ap-casework-manager' ),
			/* translators: %date%: the date consent was accepted, Y-m-d (replaced by the widget, not by sprintf). */
			'settings_consent_accepted'        => __( 'Accepted on this site on %date%.', 'ap-casework-manager' ),
			'settings_consent_accepted_nodate' => __( 'Accepted on this site.', 'ap-casework-manager' ),
			'settings_consent_withdraw'        => __( 'Withdraw consent. The assistant will show the privacy notice again before the next chat; nothing is sent until someone re-accepts.', 'ap-casework-manager' ),
			'settings_consent_pending'         => __( 'Not yet accepted. Before the first chat, the assistant shows a notice explaining exactly what is sent (your question plus a read-only snapshot of counts and versions, never your clients\' information); a user who can manage casework must agree before anything is sent.', 'ap-casework-manager' ),
			'onboard_heading'                  => __( 'Get instant answers about AP Casework Manager', 'ap-casework-manager' ),
			'onboard_activate_body'            => __( 'No AI provider is connected to this site yet. You can connect it to the AncestorPress support service for a few free answers a month: it registers the site through the optional Freemius opt-in, needs no payment, and you can disconnect at any time.', 'ap-casework-manager' ),
			'onboard_activate_cta'             => __( 'Connect for free answers', 'ap-casework-manager' ),
			'onboard_byok_body'                => __( 'Or answer on your own AI: connect an AI provider in WordPress (Settings > Connectors) and the assistant answers on it, as often as you like, using documentation fetched from the support service.', 'ap-casework-manager' ),
			'onboard_byok_cta'                 => __( 'Connect your own AI provider', 'ap-casework-manager' ),
			'byok_hint'                        => __( 'Connect your own AI provider in WordPress for unlimited answers at your own cost.', 'ap-casework-manager' ),
		);
	}
}
