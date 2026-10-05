<?php
/**
 * AP Casework Manager - Engagement model and state machine
 *
 * The engagement is the first-class object this product exists to manage. Its
 * status is governed by ONE authority: transition(). Nothing else in this
 * codebase writes the status column - not the admin screens, not the
 * micro-site, not a future AI or WooCommerce bridge. That is the point of
 * spec-08 Section 5: an invalid move throws rather than quietly corrupting the
 * engagement's history, and every accepted move writes an audit row.
 *
 * Guards are enforced here rather than in the UI, because a guard the UI owns
 * is a guard a second caller can skip. This class holds the enquiry pipeline;
 * the statuses, moves and guards of the rest of an engagement's life are
 * registered through the apcwm_statuses, apcwm_transitions and
 * apcwm_transition_guard filters, and are enforced here exactly like its own.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Engagement records and the state machine that governs them.
 *
 * @since 0.1.0
 */
class APCWM_Engagement {

	/**
	 * The statuses this class manages itself (spec-08 Section 5).
	 *
	 * @since 0.1.0
	 * @var string
	 */
	const STATUS_ENQUIRY = 'enquiry';
	const STATUS_SCOPING = 'scoping';
	const STATUS_CLOSED  = 'closed';

	/**
	 * The permitted moves: from => list of states reachable from it.
	 *
	 * An enquiry that does not go ahead must be closable, and closing is what
	 * starts the GDPR retention clock - spec-08 Section 5 has no such move, so
	 * without these an enquiry that came to nothing could never be closed.
	 *
	 * @since 0.1.0
	 * @var array<string,string[]>
	 */
	const TRANSITIONS = array(
		self::STATUS_ENQUIRY => array( self::STATUS_SCOPING, self::STATUS_CLOSED ),
		self::STATUS_SCOPING => array( self::STATUS_CLOSED ),
		self::STATUS_CLOSED  => array(),
	);

	/**
	 * Return every valid status with its practitioner-facing label.
	 *
	 * The micro-site shows these same words to clients (spec-08 Section 6), so
	 * they are written as a professional would describe the work, not as
	 * machine states.
	 *
	 * @since  0.1.0
	 * @return array<string,string>
	 */
	public static function statuses() {
		$statuses = array(
			self::STATUS_ENQUIRY => __( 'Enquiry', 'ap-casework-manager' ),
			self::STATUS_SCOPING => __( 'Scoping', 'ap-casework-manager' ),
			self::STATUS_CLOSED  => __( 'Closed', 'ap-casework-manager' ),
		);

		/**
		 * Filters the engagement statuses, in the order they are shown.
		 *
		 * @since 0.5.0
		 * @param array<string,string> $statuses Status key => label.
		 */
		return (array) apply_filters( 'apcwm_statuses', $statuses );
	}

	/**
	 * The practitioner-facing label for one status.
	 *
	 * @since  0.1.0
	 * @param  string $status Status key.
	 * @return string Label, or the key made readable if it is not a status this
	 *                 site knows - data written by another edition of the plugin
	 *                 is still shown, never blanked.
	 */
	public static function status_label( $status ) {
		$statuses = self::statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : ucfirst( str_replace( '_', ' ', (string) $status ) );
	}

	/**
	 * The full map of permitted moves.
	 *
	 * @since  0.5.0
	 * @return array<string,string[]>
	 */
	public static function transitions() {
		/**
		 * Filters the permitted moves between statuses.
		 *
		 * @since 0.5.0
		 * @param array<string,string[]> $transitions From => reachable statuses.
		 */
		return (array) apply_filters( 'apcwm_transitions', self::TRANSITIONS );
	}

	/**
	 * The states reachable from a given state.
	 *
	 * This is what the admin UI offers. It answers "what can happen next",
	 * which is not the same question as "is this move allowed right now" -
	 * a listed destination can still be refused by a guard, and the UI must
	 * report that refusal rather than hide the option.
	 *
	 * A status the map does not know - an engagement written by another
	 * edition of the plugin - can only be closed. Closing is what starts the
	 * retention clock, so a practitioner must never be left unable to do it.
	 *
	 * @since  0.1.0
	 * @param  string $status Current status.
	 * @return string[]
	 */
	public static function allowed_transitions( $status ) {
		$map = self::transitions();
		if ( isset( $map[ $status ] ) ) {
			return (array) $map[ $status ];
		}
		return self::STATUS_CLOSED === $status ? array() : array( self::STATUS_CLOSED );
	}

	/**
	 * Move an engagement to a new status.
	 *
	 * The single authority for the status column. Every refusal returns a
	 * WP_Error naming the reason, and every success writes an audit row before
	 * returning, so "the engagement moved" and "the move was recorded" cannot
	 * come apart.
	 *
	 * @since  0.1.0
	 * @param  int    $engagement_id Engagement ID.
	 * @param  string $to            Destination status.
	 * @param  array  $args {
	 *     Optional. Transition arguments.
	 *
	 *     @type string $context Where the move came from: 'admin', 'microsite'
	 *                           or 'system' (a scheduled job).
	 *     @type string $note    Free-text note stored on the audit row.
	 *     @type bool   $force   Skip the guards. Reserved for an explicit
	 *                           practitioner override; it still cannot make an
	 *                           invalid transition valid, and the override is
	 *                           recorded on the audit row.
	 * }
	 * @return true|WP_Error True on success, WP_Error naming the refusal.
	 */
	public static function transition( $engagement_id, $to, $args = array() ) {
		global $wpdb;

		$engagement_id = absint( $engagement_id );
		$defaults      = array(
			'context' => 'admin',
			'note'    => '',
			'force'   => false,
		);
		$args          = wp_parse_args( $args, $defaults );

		$engagement = self::get( $engagement_id );
		if ( ! $engagement ) {
			return new WP_Error(
				'apcwm_engagement_not_found',
				__( 'That engagement no longer exists.', 'ap-casework-manager' )
			);
		}

		$from = (string) $engagement['status'];

		if ( $from === $to ) {
			return new WP_Error(
				'apcwm_transition_noop',
				sprintf(
					/* translators: %s: status label. */
					__( 'This engagement is already at "%s".', 'ap-casework-manager' ),
					self::status_label( $to )
				)
			);
		}

		if ( ! in_array( $to, self::allowed_transitions( $from ), true ) ) {
			return new WP_Error(
				'apcwm_transition_invalid',
				sprintf(
					/* translators: 1: current status label, 2: attempted status label. */
					__( 'An engagement cannot move from "%1$s" to "%2$s".', 'ap-casework-manager' ),
					self::status_label( $from ),
					self::status_label( $to )
				)
			);
		}

		/**
		 * Filters whether this move must carry a note saying why.
		 *
		 * Asked BEFORE the guards and whatever the override says: the
		 * override skips checks on the client's agreement and payment, and
		 * a reason for the history is neither.
		 *
		 * @since 1.0.0
		 * @param bool   $required   Whether a note is required.
		 * @param array  $engagement The engagement row.
		 * @param string $from       Current status.
		 * @param string $to         Destination status.
		 */
		if ( apply_filters( 'apcwm_transition_note_required', false, $engagement, $from, $to )
			&& '' === trim( (string) $args['note'] ) ) {
			return new WP_Error(
				'apcwm_transition_note_required',
				sprintf(
					/* translators: %s: attempted status label. */
					__( 'Moving this engagement to "%s" needs a note saying why. It is kept in the history.', 'ap-casework-manager' ),
					self::status_label( $to )
				)
			);
		}

		if ( empty( $args['force'] ) ) {
			/**
			 * Filters whether a valid move may happen now.
			 *
			 * Return a WP_Error to refuse the move; its message is shown to the
			 * practitioner. A move the map allows can still be refused here,
			 * and the admin screen reports the refusal rather than hiding the
			 * option.
			 *
			 * @since 0.5.0
			 * @param null|WP_Error $refusal    Null to allow.
			 * @param array         $engagement The engagement row.
			 * @param string        $from       Current status.
			 * @param string        $to         Destination status.
			 * @param array         $args       Transition arguments.
			 */
			$refusal = apply_filters( 'apcwm_transition_guard', null, $engagement, $from, $to, $args );
			if ( is_wp_error( $refusal ) ) {
				return $refusal;
			}
		}

		$data = array(
			'status'     => $to,
			'updated_at' => current_time( 'mysql', true ),
		);
		$fmt  = array( '%s', '%s' );

		// Closing sets the GDPR retention clock (spec-08 Sections 5, 14).
		if ( self::STATUS_CLOSED === $to ) {
			$closed_at               = current_time( 'mysql', true );
			$data['closed_at']       = $closed_at;
			$fmt[]                   = '%s';
			$years                   = (int) apply_filters( 'apcwm_retention_years', (int) get_option( 'apcwm_retention_years', 6 ) );
			$data['retention_until'] = gmdate( 'Y-m-d', strtotime( $closed_at . ' +' . max( 0, $years ) . ' years' ) );
			$fmt[]                   = '%s';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$updated = $wpdb->update( APCWM_DB::engagements(), $data, array( 'id' => $engagement_id ), $fmt, array( '%d' ) );

		if ( false === $updated ) {
			return new WP_Error(
				'apcwm_transition_failed',
				__( 'The engagement status could not be saved. Nothing was changed.', 'ap-casework-manager' )
			);
		}

		self::write_audit( $engagement_id, $from, $to, $args );

		/**
		 * Fires after an engagement has changed status and the change has been
		 * audited.
		 *
		 * @since 0.1.0
		 * @param int    $engagement_id Engagement ID.
		 * @param string $from          Previous status.
		 * @param string $to            New status.
		 */
		do_action( 'apcwm_engagement_transitioned', $engagement_id, $from, $to );

		return true;
	}

	/**
	 * Read one per-engagement setting, falling back to the site default.
	 *
	 * @since  0.1.0
	 * @param  array  $engagement The engagement row.
	 * @param  string $key        Setting key.
	 * @param  bool   $fallback   Value used when neither the engagement nor the
	 *                            site option sets it.
	 * @return bool
	 */
	public static function setting( $engagement, $key, $fallback ) {
		if ( is_array( $engagement ) && ! empty( $engagement['settings_json'] ) ) {
			$settings = json_decode( (string) $engagement['settings_json'], true );
			if ( is_array( $settings ) && array_key_exists( $key, $settings ) ) {
				return (bool) $settings[ $key ];
			}
		}

		return (bool) get_option( 'apcwm_' . $key, $fallback );
	}

	/**
	 * An engagement's own settings, decoded.
	 *
	 * @since  0.9.0
	 * @param  array $engagement The engagement row.
	 * @return array
	 */
	public static function settings( $engagement ) {
		$settings = is_array( $engagement ) && ! empty( $engagement['settings_json'] ) ? json_decode( (string) $engagement['settings_json'], true ) : array();
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Set a yes/no setting for one engagement, or - with null - go back to
	 * the site setting. Every other setting the engagement holds is kept.
	 *
	 * @since  0.9.0
	 * @param  int       $engagement_id Engagement ID.
	 * @param  string    $key           Setting key, as read by setting().
	 * @param  bool|null $value         The engagement's own value, or null.
	 * @return true|WP_Error
	 */
	public static function set_setting( $engagement_id, $key, $value ) {
		$engagement = self::get( $engagement_id );
		if ( ! $engagement ) {
			return new WP_Error( 'apcwm_engagement_not_found', __( 'That engagement no longer exists.', 'ap-casework-manager' ) );
		}

		$settings = self::settings( $engagement );
		if ( null === $value ) {
			unset( $settings[ $key ] );
		} else {
			$settings[ $key ] = (bool) $value;
		}
		return self::update( (int) $engagement_id, array( 'settings_json' => (object) $settings ) );
	}

	/**
	 * Write the audit row for a completed transition.
	 *
	 * @since  0.1.0
	 * @param  int    $engagement_id Engagement ID.
	 * @param  string $from          Previous status.
	 * @param  string $to            New status.
	 * @param  array  $args          Transition arguments.
	 * @return void
	 */
	protected static function write_audit( $engagement_id, $from, $to, $args ) {
		global $wpdb;

		$note = (string) $args['note'];
		if ( ! empty( $args['force'] ) ) {
			$note = trim( $note . ' ' . __( '(guards overridden by the practitioner)', 'ap-casework-manager' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$wpdb->insert(
			APCWM_DB::audit(),
			array(
				'engagement_id' => absint( $engagement_id ),
				'from_status'   => (string) $from,
				'to_status'     => (string) $to,
				'actor_user_id' => get_current_user_id(),
				// admin, microsite (the client), or system (a scheduled job).
				'actor_context' => in_array( $args['context'], array( 'microsite', 'system' ), true ) ? $args['context'] : 'admin',
				'note'          => $note,
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Return the audit trail for an engagement, newest first.
	 *
	 * @since  0.1.0
	 * @param  int $engagement_id Engagement ID.
	 * @param  int $limit         Maximum rows.
	 * @return array[]
	 */
	public static function audit_trail( $engagement_id, $limit = 50 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE engagement_id = %d ORDER BY id DESC LIMIT %d',
				APCWM_DB::audit(),
				absint( $engagement_id ),
				absint( $limit )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	// ── Records ───────────────────────────────────────────────────────────────

	/**
	 * Create an engagement.
	 *
	 * A new engagement always starts at `enquiry`; the status cannot be set
	 * here, because every subsequent move must go through transition() and be
	 * audited.
	 *
	 * @since  0.1.0
	 * @param  array $data Engagement fields.
	 * @return int|WP_Error New engagement ID, or WP_Error.
	 */
	public static function create( $data ) {
		global $wpdb;

		/**
		 * Filters the fields a new engagement is created with, before they are
		 * checked - the place for site-wide defaults of registered fields.
		 *
		 * @since 0.9.0
		 * @param array $data The fields given.
		 */
		$data = (array) apply_filters( 'apcwm_new_engagement', (array) $data );

		$client_id = isset( $data['client_id'] ) ? absint( $data['client_id'] ) : 0;
		$title     = isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '';

		if ( ! $client_id || ! APCWM_Clients::get( $client_id ) ) {
			return new WP_Error(
				'apcwm_client_required',
				__( 'An engagement needs a client. Choose one, or add the client first.', 'ap-casework-manager' )
			);
		}

		if ( '' === $title ) {
			return new WP_Error(
				'apcwm_title_required',
				__( 'Give the engagement a title, for example "Gray line, Yorkshire, pre-1837".', 'ap-casework-manager' )
			);
		}

		$now  = current_time( 'mysql', true );
		$row  = array(
			'client_id'         => $client_id,
			'title'             => $title,
			'status'            => self::STATUS_ENQUIRY,
			'research_question' => isset( $data['research_question'] ) ? sanitize_textarea_field( $data['research_question'] ) : '',
			'created_at'        => $now,
			'updated_at'        => $now,
		);
		$fmt  = array( '%d', '%s', '%s', '%s', '%s', '%s' );
		$more = self::clean_fields( array_diff_key( (array) $data, $row ) );
		$row  = array_merge( $row, $more[0] );
		$fmt  = array_merge( $fmt, $more[1] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$inserted = $wpdb->insert( APCWM_DB::engagements(), $row, $fmt );

		if ( ! $inserted ) {
			return new WP_Error(
				'apcwm_engagement_insert_failed',
				__( 'The engagement could not be saved.', 'ap-casework-manager' )
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update an engagement's editable fields.
	 *
	 * Deliberately CANNOT write the status column: status moves only through
	 * transition(), so a caller that reaches for update() to change a status
	 * fails rather than bypassing the guards and the audit trail.
	 *
	 * @since  0.1.0
	 * @param  int   $engagement_id Engagement ID.
	 * @param  array $data          Fields to change.
	 * @return true|WP_Error
	 */
	public static function update( $engagement_id, $data ) {
		global $wpdb;

		$engagement_id = absint( $engagement_id );
		if ( ! self::get( $engagement_id ) ) {
			return new WP_Error(
				'apcwm_engagement_not_found',
				__( 'That engagement no longer exists.', 'ap-casework-manager' )
			);
		}

		list( $fields, $fmt ) = self::clean_fields( $data );

		if ( empty( $fields ) ) {
			return true;
		}

		$fields['updated_at'] = current_time( 'mysql', true );
		$fmt[]                = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$updated = $wpdb->update( APCWM_DB::engagements(), $fields, array( 'id' => $engagement_id ), $fmt, array( '%d' ) );

		if ( false === $updated ) {
			return new WP_Error(
				'apcwm_engagement_update_failed',
				__( 'The engagement could not be saved.', 'ap-casework-manager' )
			);
		}

		return true;
	}

	/**
	 * The editable engagement columns and how each is cleaned.
	 *
	 * The status column is deliberately absent: it moves only through
	 * transition().
	 * Types: text, textarea, key, url, currency, float, int, id, json.
	 *
	 * @since  0.5.0
	 * @return array<string,string> Column => type.
	 */
	public static function fields() {
		$fields = array(
			'title'             => 'text',
			'research_question' => 'textarea',
			'settings_json'     => 'json',
		);

		/**
		 * Filters the editable engagement columns.
		 *
		 * A column added to the table through apcwm_table_definitions is
		 * written only once it is registered here.
		 *
		 * @since 0.5.0
		 * @param array<string,string> $fields Column => type.
		 */
		$fields = (array) apply_filters( 'apcwm_engagement_fields', $fields );
		unset( $fields['status'], $fields['id'], $fields['client_id'] );
		return $fields;
	}

	/**
	 * Clean the known editable columns out of a data array.
	 *
	 * Anything that is not a registered column is ignored, so a caller cannot
	 * write a column this site's tables do not have.
	 *
	 * @since  0.5.0
	 * @param  array $data Candidate values.
	 * @return array{0:array,1:string[]} Values and their wpdb formats.
	 */
	protected static function clean_fields( $data ) {
		$values = array();
		$format = array();
		$fields = self::fields();

		// A column that is not registered is ignored - but never SILENTLY: a
		// caller that thinks it wrote a value it did not is a defect waiting
		// to be found by its effect, months later.
		$ignored = array_diff( array_keys( (array) $data ), array_keys( $fields ) );
		if ( $ignored ) {
			_doing_it_wrong(
				__METHOD__,
				esc_html(
					sprintf(
						/* translators: %s: comma-separated column names. */
						__( 'These are not editable engagement columns and were not written: %s', 'ap-casework-manager' ),
						implode( ', ', $ignored )
					)
				),
				'0.6.0'
			);
		}

		foreach ( $fields as $key => $type ) {
			if ( ! array_key_exists( $key, (array) $data ) ) {
				continue;
			}
			$value = $data[ $key ];

			switch ( $type ) {
				case 'textarea':
					$values[ $key ] = sanitize_textarea_field( (string) $value );
					$format[]       = '%s';
					break;
				case 'key':
					$values[ $key ] = sanitize_key( (string) $value );
					$format[]       = '%s';
					break;
				case 'url':
					$values[ $key ] = esc_url_raw( (string) $value );
					$format[]       = '%s';
					break;
				case 'currency':
					$values[ $key ] = strtoupper( substr( sanitize_text_field( (string) $value ), 0, 3 ) );
					$format[]       = '%s';
					break;
				case 'float':
					$values[ $key ] = (float) $value;
					$format[]       = '%f';
					break;
				case 'int':
					$values[ $key ] = absint( $value );
					$format[]       = '%d';
					break;
				case 'id':
					// An optional link to another row: empty stays NULL rather
					// than becoming a link to row 0.
					$values[ $key ] = absint( $value ) ? absint( $value ) : null;
					$format[]       = '%d';
					break;
				case 'json':
					$values[ $key ] = wp_json_encode( $value );
					$format[]       = '%s';
					break;
				default:
					$values[ $key ] = sanitize_text_field( (string) $value );
					$format[]       = '%s';
					break;
			}
		}

		return array( $values, $format );
	}

	/**
	 * Fetch one engagement.
	 *
	 * @since  0.1.0
	 * @param  int $engagement_id Engagement ID.
	 * @return array|null
	 */
	public static function get( $engagement_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', APCWM_DB::engagements(), absint( $engagement_id ) ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * List engagements, newest first.
	 *
	 * @since  0.1.0
	 * @param  array $args {
	 *     Optional. Query arguments.
	 *
	 *     @type string $status    Limit to one status.
	 *     @type int    $client_id Limit to one client.
	 *     @type int    $limit     Rows per page. Default 50.
	 *     @type int    $offset    Offset. Default 0.
	 * }
	 * @return array[]
	 */
	public static function all( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status'    => '',
				'client_id' => 0,
				'limit'     => 50,
				'offset'    => 0,
			)
		);

		// Written out in full and prepared once: the integer flags switch each
		// clause off rather than concatenating SQL (estate SQL convention).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT e.*, c.display_name AS client_name
				 FROM %i e
				 LEFT JOIN %i c ON c.id = e.client_id
				 WHERE ( %d = 0 OR e.status = %s )
				   AND ( %d = 0 OR e.client_id = %d )
				 ORDER BY e.updated_at DESC, e.id DESC
				 LIMIT %d OFFSET %d',
				APCWM_DB::engagements(),
				APCWM_DB::clients(),
				'' === $args['status'] ? 0 : 1,
				(string) $args['status'],
				absint( $args['client_id'] ) ? 1 : 0,
				absint( $args['client_id'] ),
				absint( $args['limit'] ),
				absint( $args['offset'] )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count engagements per status.
	 *
	 * Returns every status as a key, including those with no engagements, so a
	 * caller reading a zero can tell it apart from a status that was never
	 * counted.
	 *
	 * @since  0.1.0
	 * @return array<string,int>
	 */
	public static function counts_by_status() {
		global $wpdb;

		$counts = array_fill_keys( array_keys( self::statuses() ), 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT status, COUNT(*) AS total FROM %i GROUP BY status', APCWM_DB::engagements() ),
			ARRAY_A
		);

		foreach ( (array) $rows as $row ) {
			$counts[ $row['status'] ] = (int) $row['total'];
		}

		return $counts;
	}
}
