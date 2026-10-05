<?php
/**
 * AP Casework Manager - Clients
 *
 * The client record: the person or organisation commissioning the research.
 * A client owns zero or more engagements and is the subject of the GDPR
 * obligations in spec-08 Section 14 (consent capture, data export, anonymise).
 *
 * ANONYMISE, NOT DELETE: a practitioner still needs their own business record
 * of work done and paid for, so anonymising replaces the personal details and
 * keeps the engagement skeleton. Deleting a client outright is deliberately
 * not offered.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes
 * @since      0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Client records.
 *
 * @since 0.1.0
 */
class APCWM_Clients {

	const STATUS_ACTIVE     = 'active';
	const STATUS_ARCHIVED   = 'archived';
	const STATUS_ANONYMISED = 'anonymised';

	/**
	 * A client status as the practitioner reads it.
	 *
	 * @since  1.0.0
	 * @param  string $status The stored status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			self::STATUS_ACTIVE     => __( 'Active', 'ap-casework-manager' ),
			self::STATUS_ARCHIVED   => __( 'Archived', 'ap-casework-manager' ),
			self::STATUS_ANONYMISED => __( 'Anonymised', 'ap-casework-manager' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * Validate an email address on its way in.
	 *
	 * Blank is allowed - not every client supplies one. Anything else must be a
	 * real address, and the check is made against what the PRACTITIONER TYPED,
	 * not against the sanitised result: sanitize_email() turns rubbish into an
	 * empty string, so testing the sanitised value lets a malformed address
	 * through as "no email given". The practitioner would then have a client
	 * whose address had silently vanished - and the address is how the client's
	 * access link reaches them.
	 *
	 * @since  0.1.0
	 * @param  string $raw The address as supplied.
	 * @return string|WP_Error The clean address, or WP_Error.
	 */
	protected static function clean_email( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		$email = sanitize_email( $raw );
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error(
				'apcwm_client_email_invalid',
				__( 'That email address does not look right. Correct it, or leave the field empty.', 'ap-casework-manager' )
			);
		}

		return $email;
	}

	/**
	 * Create a client.
	 *
	 * @since  0.1.0
	 * @param  array $data Client fields.
	 * @return int|WP_Error New client ID, or WP_Error.
	 */
	public static function create( $data ) {
		global $wpdb;

		$display_name = isset( $data['display_name'] ) ? sanitize_text_field( $data['display_name'] ) : '';
		if ( '' === $display_name ) {
			return new WP_Error(
				'apcwm_client_name_required',
				__( 'A client needs a name.', 'ap-casework-manager' )
			);
		}

		$email = self::clean_email( isset( $data['email'] ) ? $data['email'] : '' );
		if ( is_wp_error( $email ) ) {
			return $email;
		}

		$now = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$inserted = $wpdb->insert(
			APCWM_DB::clients(),
			array(
				'wp_user_id'     => isset( $data['wp_user_id'] ) ? absint( $data['wp_user_id'] ) : null,
				'display_name'   => $display_name,
				'email'          => $email,
				'phone'          => isset( $data['phone'] ) ? sanitize_text_field( $data['phone'] ) : null,
				'postal_address' => isset( $data['postal_address'] ) ? sanitize_textarea_field( $data['postal_address'] ) : null,
				'notes'          => isset( $data['notes'] ) ? sanitize_textarea_field( $data['notes'] ) : null,
				'status'         => self::STATUS_ACTIVE,
				'created_at'     => $now,
				'updated_at'     => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new WP_Error(
				'apcwm_client_insert_failed',
				__( 'The client could not be saved.', 'ap-casework-manager' )
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Update a client's editable fields.
	 *
	 * @since  0.1.0
	 * @param  int   $client_id Client ID.
	 * @param  array $data      Fields to change.
	 * @return true|WP_Error
	 */
	public static function update( $client_id, $data ) {
		global $wpdb;

		$client_id = absint( $client_id );
		$client    = self::get( $client_id );

		if ( ! $client ) {
			return new WP_Error(
				'apcwm_client_not_found',
				__( 'That client no longer exists.', 'ap-casework-manager' )
			);
		}

		if ( self::STATUS_ANONYMISED === $client['status'] ) {
			return new WP_Error(
				'apcwm_client_anonymised',
				__( 'This client has been anonymised and cannot be edited.', 'ap-casework-manager' )
			);
		}

		$fields = array();
		$fmt    = array();

		$text = array(
			'display_name'   => 'sanitize_text_field',
			'phone'          => 'sanitize_text_field',
			'postal_address' => 'sanitize_textarea_field',
			'notes'          => 'sanitize_textarea_field',
		);
		foreach ( $text as $key => $callback ) {
			if ( isset( $data[ $key ] ) ) {
				$fields[ $key ] = call_user_func( $callback, $data[ $key ] );
				$fmt[]          = '%s';
			}
		}

		if ( isset( $data['email'] ) ) {
			$email = self::clean_email( $data['email'] );
			if ( is_wp_error( $email ) ) {
				return $email;
			}
			$fields['email'] = $email;
			$fmt[]           = '%s';
		}

		if ( isset( $data['status'] ) ) {
			$status = sanitize_key( $data['status'] );
			if ( ! in_array( $status, array( self::STATUS_ACTIVE, self::STATUS_ARCHIVED ), true ) ) {
				return new WP_Error(
					'apcwm_client_status_invalid',
					__( 'That is not a client status.', 'ap-casework-manager' )
				);
			}
			$fields['status'] = $status;
			$fmt[]            = '%s';
		}

		if ( isset( $data['wp_user_id'] ) ) {
			$fields['wp_user_id'] = absint( $data['wp_user_id'] );
			$fmt[]                = '%d';
		}

		if ( isset( $data['consent_captured_at'] ) ) {
			$fields['consent_captured_at'] = sanitize_text_field( $data['consent_captured_at'] );
			$fmt[]                         = '%s';
		}

		if ( empty( $fields ) ) {
			return true;
		}

		$fields['updated_at'] = current_time( 'mysql', true );
		$fmt[]                = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$updated = $wpdb->update( APCWM_DB::clients(), $fields, array( 'id' => $client_id ), $fmt, array( '%d' ) );

		if ( false === $updated ) {
			return new WP_Error(
				'apcwm_client_update_failed',
				__( 'The client could not be saved.', 'ap-casework-manager' )
			);
		}

		return true;
	}

	/**
	 * Fetch one client.
	 *
	 * @since  0.1.0
	 * @param  int $client_id Client ID.
	 * @return array|null
	 */
	public static function get( $client_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', APCWM_DB::clients(), absint( $client_id ) ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * List clients.
	 *
	 * @since  0.1.0
	 * @param  array $args {
	 *     Optional. Query arguments.
	 *
	 *     @type string $status Limit to one status. Default '' (all).
	 *     @type string $search Match against name or email.
	 *     @type int    $limit  Rows per page. Default 50.
	 *     @type int    $offset Offset. Default 0.
	 * }
	 * @return array[]
	 */
	public static function all( $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'status' => '',
				'search' => '',
				'limit'  => 50,
				'offset' => 0,
			)
		);

		$like = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.*, COUNT( e.id ) AS engagement_count
				 FROM %i c
				 LEFT JOIN %i e ON e.client_id = c.id
				 WHERE ( %d = 0 OR c.status = %s )
				   AND ( %d = 0 OR c.display_name LIKE %s OR c.email LIKE %s )
				 GROUP BY c.id
				 ORDER BY c.display_name ASC
				 LIMIT %d OFFSET %d',
				APCWM_DB::clients(),
				APCWM_DB::engagements(),
				'' === $args['status'] ? 0 : 1,
				(string) $args['status'],
				'' === $args['search'] ? 0 : 1,
				$like,
				$like,
				absint( $args['limit'] ),
				absint( $args['offset'] )
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Export everything held about a client, for a GDPR subject access request.
	 *
	 * Returns the client row, every engagement, and the rows of EVERY table
	 * keyed to an engagement - read from the schema, so a table added through
	 * apcwm_table_definitions is exported without anyone remembering to list it.
	 * The access tokens table is not dumped - it holds credentials - but each
	 * engagement's links are listed without them, because the note of who a
	 * link was given to names a person (0.8.0). File
	 * BINARIES are not included - the export lists them so the practitioner can
	 * supply them deliberately.
	 *
	 * @since  0.1.0
	 * @param  int $client_id Client ID.
	 * @return array|WP_Error
	 */
	public static function export( $client_id ) {
		global $wpdb;

		$client = self::get( $client_id );
		if ( ! $client ) {
			return new WP_Error(
				'apcwm_client_not_found',
				__( 'That client no longer exists.', 'ap-casework-manager' )
			);
		}

		$engagements = APCWM_Engagement::all(
			array(
				'client_id' => $client_id,
				'limit'     => 1000,
			)
		);

		$keyed = array_diff( APCWM_DB::keyed_tables(), array( 'access_tokens' ) );

		$related = array();
		$links   = array();
		foreach ( $engagements as $engagement ) {
			$id = (int) $engagement['id'];

			$related[ $id ] = array();
			foreach ( $keyed as $key ) {
				$table = APCWM_DB::table( $key );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
				$rows = $wpdb->get_results(
					$wpdb->prepare( 'SELECT * FROM %i WHERE engagement_id = %d', $table, $id ),
					ARRAY_A
				);

				$related[ $id ][ $key ] = is_array( $rows ) ? $rows : array();
			}

			$links[ $id ] = array();
			foreach ( APCWM_Tokens::for_engagement( $id ) as $link ) {
				unset( $link['pin_hash'], $link['token_hash'] );
				$links[ $id ][] = $link;
			}
		}

		return array(
			'client'      => $client,
			'engagements' => $engagements,
			'records'     => $related,
			'links'       => $links,
			'exported_at' => current_time( 'mysql', true ),
		);
	}

	/**
	 * The client's engagements that are not closed yet.
	 *
	 * @since  0.9.0
	 * @param  int $client_id Client ID.
	 * @return array[] Engagement rows.
	 */
	public static function open_work( $client_id ) {
		return array_values(
			array_filter(
				APCWM_Engagement::all(
					array(
						'client_id' => absint( $client_id ),
						'limit'     => 1000,
					)
				),
				static fn( $engagement ) => APCWM_Engagement::STATUS_CLOSED !== $engagement['status']
			)
		);
	}

	/**
	 * Anonymise a client: replace the personal details, keep the business record.
	 *
	 * Irreversible by design. The engagements survive with their titles, hours
	 * and payment history intact so the practitioner keeps a lawful record of
	 * the work; the identifying columns are overwritten, not blanked, so a row
	 * cannot be mistaken for one that was simply never filled in.
	 *
	 * Removed (2026-10-01, Paul): the client record's details, the contact
	 * answers in every intake form, the files the CLIENT uploaded (their own
	 * copies - what the practitioner made is kept), and the notes of who each
	 * link was given to; every link stops working. REFUSED while any of their
	 * engagements is still open: close the work first, so nothing is left
	 * running against a client who is no longer there.
	 *
	 * The client record is changed LAST. A failure part-way leaves the client
	 * not yet marked anonymised, so the same action can simply be run again.
	 *
	 * @since  0.1.0
	 * @param  int $client_id Client ID.
	 * @return true|WP_Error
	 */
	public static function anonymise( $client_id ) {
		global $wpdb;

		$client_id = absint( $client_id );
		$client    = self::get( $client_id );

		if ( ! $client ) {
			return new WP_Error(
				'apcwm_client_not_found',
				__( 'That client no longer exists.', 'ap-casework-manager' )
			);
		}

		if ( self::STATUS_ANONYMISED === $client['status'] ) {
			return new WP_Error(
				'apcwm_client_already_anonymised',
				__( 'This client has already been anonymised.', 'ap-casework-manager' )
			);
		}

		$open = self::open_work( $client_id );
		if ( $open ) {
			return new WP_Error(
				'apcwm_client_has_open_work',
				sprintf(
					/* translators: %s: engagement titles. */
					_n( 'This client still has work open: %s. Close it first, then anonymise.', 'This client still has work open: %s. Close them first, then anonymise.', count( $open ), 'ap-casework-manager' ),
					'"' . implode( '", "', wp_list_pluck( $open, 'title' ) ) . '"'
				)
			);
		}

		$engagement_ids = array_map(
			'intval',
			wp_list_pluck(
				APCWM_Engagement::all(
					array(
						'client_id' => $client_id,
						'limit'     => 1000,
					)
				),
				'id'
			)
		);

		$scrubbed = self::scrub_engagements( $engagement_ids );
		if ( is_wp_error( $scrubbed ) ) {
			return $scrubbed;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$updated = $wpdb->update(
			APCWM_DB::clients(),
			array(
				'display_name'   => sprintf(
					/* translators: %d: client record number. */
					__( 'Anonymised client %d', 'ap-casework-manager' ),
					$client_id
				),
				'email'          => '',
				'phone'          => null,
				'postal_address' => null,
				'notes'          => null,
				'wp_user_id'     => null,
				'status'         => self::STATUS_ANONYMISED,
				'updated_at'     => current_time( 'mysql', true ),
			),
			array( 'id' => $client_id ),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error(
				'apcwm_client_anonymise_failed',
				__( 'The client could not be anonymised. Nothing was changed.', 'ap-casework-manager' )
			);
		}

		// Read back: an anonymise that reports success while leaving the
		// details in place is the failure this check exists to catch.
		$after = self::get( $client_id );
		if ( ! $after || self::STATUS_ANONYMISED !== $after['status'] || '' !== (string) $after['email'] || null !== $after['phone'] || null !== $after['postal_address'] || null !== $after['notes'] ) {
			return new WP_Error(
				'apcwm_client_anonymise_unverified',
				__( 'The client record still holds personal details after anonymising. Check the database before relying on this.', 'ap-casework-manager' )
			);
		}

		/**
		 * Fires once a client has been anonymised and checked.
		 *
		 * @since 0.9.0
		 * @param int   $client_id      The client.
		 * @param int[] $engagement_ids Their engagements, all closed.
		 */
		do_action( 'apcwm_client_anonymised', $client_id, $engagement_ids );

		return true;
	}

	/**
	 * Remove what identifies a person from a client's engagements, and confirm
	 * it: the contact answers in the intake, the files the client uploaded, and
	 * the notes of who each link was given to - often relatives. Every link is
	 * revoked.
	 *
	 * @since  0.9.0
	 * @param  int[] $engagement_ids Engagement IDs.
	 * @return true|WP_Error
	 */
	protected static function scrub_engagements( $engagement_ids ) {
		global $wpdb;

		$now = current_time( 'mysql', true );
		foreach ( $engagement_ids as $engagement_id ) {
			$cleared = APCWM_Intake::clear_identifying( $engagement_id );
			if ( is_wp_error( $cleared ) ) {
				return $cleared;
			}

			foreach ( APCWM_Files::for_engagement( $engagement_id ) as $file ) {
				if ( 'client' !== $file['uploaded_by'] ) {
					continue;
				}
				$path = APCWM_Files::path( $file );
				APCWM_Files::delete( (int) $file['id'] );
				if ( APCWM_Files::get( (int) $file['id'] ) || ( ! is_wp_error( $path ) && file_exists( $path ) ) ) {
					return new WP_Error(
						'apcwm_client_file_left',
						sprintf(
							/* translators: %s: file name. */
							__( 'A file the client uploaded could not be deleted: %s.', 'ap-casework-manager' ),
							$file['original_name']
						)
					);
				}
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$wpdb->update( APCWM_DB::access_tokens(), array( 'label' => '' ), array( 'engagement_id' => $engagement_id ), array( '%s' ), array( '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET revoked_at = %s WHERE engagement_id = %d AND revoked_at IS NULL', APCWM_DB::access_tokens(), $now, $engagement_id ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE engagement_id = %d AND ( label <> '' OR revoked_at IS NULL )", APCWM_DB::access_tokens(), $engagement_id ) );
			if ( $left ) {
				return new WP_Error(
					'apcwm_client_links_left',
					__( 'The client\'s links could not all be stopped. Nothing about the client record was changed.', 'ap-casework-manager' )
				);
			}
		}

		return true;
	}
}
