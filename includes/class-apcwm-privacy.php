<?php
/**
 * AP Casework Manager - privacy: WordPress's own personal data tools, the
 * suggested privacy policy text, and deleting an engagement once its
 * retention period has ended (spec-08 Section 14).
 *
 * WordPress's Tools > Export Personal Data and Erase Personal Data find a
 * person by EMAIL ADDRESS. A client is found by the email on their client
 * record, or - when the record has none - by the email they gave on an intake
 * form. Someone who filled in a client's intake with a different email (a
 * relative helping, say) is found by that email too, and only the answers
 * they gave about themselves are theirs to export or erase.
 *
 * Erasing a client is anonymising them (APCWM_Clients::anonymise()): the
 * engagement stays as the practitioner's business record until its retention
 * period ends, and is then deleted from its own screen - never automatically.
 *
 * @package APCWM_Casework_Manager
 * @since   0.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Privacy tools.
 *
 * @since 0.9.0
 */
class APCWM_Privacy {

	/**
	 * The key this plugin's exporter and eraser are registered under.
	 *
	 * @since 0.9.0
	 * @var string
	 */
	const TOOL_KEY = 'ap-casework-manager';

	/**
	 * Columns never shown in an export: row numbers, credentials and server
	 * paths say nothing about the person and some are secrets.
	 *
	 * @since 0.9.0
	 * @var string[]
	 */
	const HIDDEN_COLUMNS = array( 'id', 'engagement_id', 'stored_path', 'token_hash', 'pin_hash' );

	/**
	 * Register the hooks.
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );
	}

	/**
	 * Add the exporter to WordPress's list.
	 *
	 * @since  0.9.0
	 * @param  array $exporters Registered exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters[ self::TOOL_KEY ] = array(
			'exporter_friendly_name' => __( 'Casework Manager', 'ap-casework-manager' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Add the eraser to WordPress's list.
	 *
	 * @since  0.9.0
	 * @param  array $erasers Registered erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers[ self::TOOL_KEY ] = array(
			'eraser_friendly_name' => __( 'Casework Manager', 'ap-casework-manager' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	// ── Who an email address is ──────────────────────────────────────────────

	/**
	 * Everything an email address is the subject of: whole clients, and single
	 * intake forms filled in by someone other than the client.
	 *
	 * @since  0.9.0
	 * @param  string $email Email address.
	 * @return array[] Each array( 'client_id' => int, 'engagement_id' => int ),
	 *                 engagement_id 0 for a whole client.
	 */
	public static function subjects( $email ) {
		global $wpdb;

		$email = strtolower( trim( sanitize_email( (string) $email ) ) );
		if ( '' === $email ) {
			return array();
		}

		$clients = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE LOWER( email ) = %s', APCWM_DB::clients(), $email ) ) as $id ) {
			$clients[ (int) $id ] = true;
		}

		$forms = array();
		foreach ( APCWM_Intake::engagements_for_email( $email ) as $engagement_id ) {
			$engagement = APCWM_Engagement::get( $engagement_id );
			$client     = $engagement ? APCWM_Clients::get( (int) $engagement['client_id'] ) : null;
			if ( ! $client ) {
				continue;
			}
			$client_email = strtolower( trim( (string) $client['email'] ) );
			if ( '' === $client_email ) {
				// A client record with no email of its own: the person who
				// filled in their form is the client.
				$clients[ (int) $client['id'] ] = true;
			} elseif ( $client_email !== $email ) {
				$forms[] = array(
					'client_id'     => (int) $client['id'],
					'engagement_id' => (int) $engagement_id,
				);
			}
		}

		ksort( $clients );
		$subjects = array();
		foreach ( array_keys( $clients ) as $client_id ) {
			$subjects[] = array(
				'client_id'     => $client_id,
				'engagement_id' => 0,
			);
		}
		return array_merge( $subjects, $forms );
	}

	// ── Export ───────────────────────────────────────────────────────────────

	/**
	 * WordPress's exporter callback: one subject per page.
	 *
	 * @since  0.9.0
	 * @param  string $email Email address.
	 * @param  int    $page  Page, from 1.
	 * @return array{data: array[], done: bool}
	 */
	public static function export( $email, $page = 1 ) {
		$subjects = self::subjects( $email );
		$page     = max( 1, (int) $page );
		$subject  = isset( $subjects[ $page - 1 ] ) ? $subjects[ $page - 1 ] : null;

		return array(
			'data' => $subject ? self::export_items( $subject ) : array(),
			'done' => $page >= count( $subjects ),
		);
	}

	/**
	 * The export items for one subject.
	 *
	 * @since  0.9.0
	 * @param  array $subject From subjects().
	 * @return array[]
	 */
	public static function export_items( $subject ) {
		if ( $subject['engagement_id'] ) {
			return self::intake_items( (int) $subject['engagement_id'], true );
		}

		$client = APCWM_Clients::get( (int) $subject['client_id'] );
		if ( ! $client ) {
			return array();
		}

		$items = array(
			self::item(
				'apcwm-client',
				__( 'Casework: client record', 'ap-casework-manager' ),
				__( 'What the researcher holds about you as a client.', 'ap-casework-manager' ),
				'apcwm-client-' . (int) $client['id'],
				array(
					__( 'Name', 'ap-casework-manager' )  => $client['display_name'],
					__( 'Email', 'ap-casework-manager' ) => $client['email'],
					__( 'Phone', 'ap-casework-manager' ) => $client['phone'],
					__( 'Postal address', 'ap-casework-manager' ) => $client['postal_address'],
					__( 'Researcher\'s notes', 'ap-casework-manager' ) => $client['notes'],
					__( 'Permission given', 'ap-casework-manager' ) => $client['consent_captured_at'],
					__( 'Client since', 'ap-casework-manager' ) => $client['created_at'],
				)
			),
		);

		$engagements = APCWM_Engagement::all(
			array(
				'client_id' => (int) $client['id'],
				'limit'     => 1000,
			)
		);
		foreach ( $engagements as $engagement ) {
			$id      = (int) $engagement['id'];
			$items[] = self::item(
				'apcwm-engagements',
				__( 'Casework: engagements', 'ap-casework-manager' ),
				__( 'Each piece of research done for you.', 'ap-casework-manager' ),
				'apcwm-engagement-' . $id,
				array(
					__( 'Title', 'ap-casework-manager' )   => $engagement['title'],
					__( 'Status', 'ap-casework-manager' )  => APCWM_Engagement::status_label( $engagement['status'] ),
					__( 'Research question', 'ap-casework-manager' ) => $engagement['research_question'],
					__( 'Started', 'ap-casework-manager' ) => $engagement['created_at'],
					__( 'Closed', 'ap-casework-manager' )  => $engagement['closed_at'],
					__( 'Kept until', 'ap-casework-manager' ) => $engagement['retention_until'],
				)
			);
			$items   = array_merge( $items, self::intake_items( $id, false ), self::row_items( $id ) );
		}

		return $items;
	}

	/**
	 * An engagement's intake answers, labelled as the form labels them.
	 *
	 * @since  0.9.0
	 * @param  int  $engagement_id Engagement ID.
	 * @param  bool $own_only      Only the answers that identify the person
	 *                             who filled it in - for someone who is not
	 *                             the client.
	 * @return array[]
	 */
	protected static function intake_items( $engagement_id, $own_only ) {
		$answers = APCWM_Intake::responses( $engagement_id );
		if ( ! $answers ) {
			return array();
		}

		$data = array();
		foreach ( APCWM_Intake::fields() as $key => $field ) {
			if ( ! array_key_exists( $key, $answers ) || ( $own_only && ! in_array( $key, APCWM_Intake::identifying_fields(), true ) ) ) {
				continue;
			}
			$label = isset( $field['label'] ) ? (string) $field['label'] : $key;
			if ( 'subjects' === $field['type'] ) {
				foreach ( (array) $answers[ $key ] as $n => $person ) {
					/* translators: %d: person number on the form. */
					$data[ sprintf( __( 'Person %d', 'ap-casework-manager' ), $n + 1 ) ] = self::flatten( $person );
				}
				continue;
			}
			if ( 'uploads' === $field['type'] ) {
				continue;
			}
			$data[ $label ] = APCWM_Intake::display_value( $field, $answers[ $key ] );
		}

		return array(
			self::item(
				'apcwm-intake',
				__( 'Casework: intake form', 'ap-casework-manager' ),
				__( 'What was given on the form that starts a piece of research.', 'ap-casework-manager' ),
				'apcwm-intake-' . (int) $engagement_id,
				$data
			),
		);
	}

	/**
	 * Every other row keyed to an engagement, table by table - read from the
	 * schema, so a table added later is exported without being listed here.
	 *
	 * @since  0.9.0
	 * @param  int $engagement_id Engagement ID.
	 * @return array[]
	 */
	protected static function row_items( $engagement_id ) {
		global $wpdb;

		$labels = array(
			'files'         => __( 'Casework: files', 'ap-casework-manager' ),
			'access_tokens' => __( 'Casework: private links', 'ap-casework-manager' ),
			'audit'         => __( 'Casework: progress of the work', 'ap-casework-manager' ),
		);

		/**
		 * Filters the export group label of each table keyed to an engagement.
		 * A table with no label is shown under its own name.
		 *
		 * @since 0.9.0
		 * @param array<string,string> $labels Table key => label.
		 */
		$labels = (array) apply_filters( 'apcwm_privacy_table_labels', $labels );

		$items = array();
		foreach ( array_diff( APCWM_DB::keyed_tables(), array( 'intake' ) ) as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE engagement_id = %d ORDER BY id', APCWM_DB::table( $key ), $engagement_id ), ARRAY_A );
			foreach ( (array) $rows as $row ) {
				$data = array();
				foreach ( $row as $column => $value ) {
					if ( in_array( $column, self::HIDDEN_COLUMNS, true ) ) {
						continue;
					}
					$data[ ucfirst( str_replace( '_', ' ', $column ) ) ] = self::flatten( $value );
				}
				$items[] = self::item(
					'apcwm-' . $key,
					isset( $labels[ $key ] ) ? $labels[ $key ] : ucfirst( str_replace( '_', ' ', $key ) ),
					'',
					'apcwm-' . $key . '-' . (int) $row['id'],
					$data
				);
			}
		}
		return $items;
	}

	/**
	 * One export item, with empty values left out.
	 *
	 * @since  0.9.0
	 * @param  string $group_id    Group ID.
	 * @param  string $group_label Group label.
	 * @param  string $description Group description.
	 * @param  string $item_id     Item ID.
	 * @param  array  $fields      Name => value.
	 * @return array
	 */
	protected static function item( $group_id, $group_label, $description, $item_id, $fields ) {
		$data = array();
		foreach ( $fields as $name => $value ) {
			$value = self::flatten( $value );
			if ( '' !== $value ) {
				$data[] = array(
					'name'  => (string) $name,
					'value' => $value,
				);
			}
		}
		return array(
			'group_id'          => $group_id,
			'group_label'       => $group_label,
			'group_description' => $description,
			'item_id'           => $item_id,
			'data'              => $data,
		);
	}

	/**
	 * A stored value as readable text: structured values, and JSON held in a
	 * text column, become "name: value" lines.
	 *
	 * @since  0.9.0
	 * @param  mixed $value  The value.
	 * @param  int   $indent Nesting depth.
	 * @return string
	 */
	public static function flatten( $value, $indent = 0 ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '{', '[' ), true ) ) {
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				$value = $decoded;
			}
		}
		if ( null === $value || false === $value ) {
			return '';
		}
		if ( true === $value ) {
			return __( 'Yes', 'ap-casework-manager' );
		}
		if ( ! is_array( $value ) ) {
			return trim( (string) $value );
		}

		$lines = array();
		foreach ( $value as $key => $part ) {
			$text = self::flatten( $part, $indent + 1 );
			if ( '' === $text ) {
				continue;
			}
			$name    = is_int( $key ) ? '-' : ucfirst( str_replace( '_', ' ', (string) $key ) ) . ':';
			$lines[] = str_repeat( '  ', $indent ) . $name . ( false === strpos( $text, "\n" ) ? ' ' . $text : "\n" . $text );
		}
		return implode( "\n", $lines );
	}

	// ── Erase ────────────────────────────────────────────────────────────────

	/**
	 * WordPress's eraser callback.
	 *
	 * Everything for the address is handled in one call. Erasing changes who
	 * the address matches - an anonymised client no longer has it - so paging
	 * through a list that shrinks as it goes would skip people.
	 *
	 * @since  0.9.0
	 * @param  string $email Email address.
	 * @param  int    $page  Page, from 1.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase( $email, $page = 1 ) {
		$result = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
		if ( (int) $page > 1 ) {
			return $result;
		}

		foreach ( self::subjects( $email ) as $subject ) {
			$outcome = $subject['engagement_id'] ? self::erase_form( $subject ) : self::erase_client( (int) $subject['client_id'] );

			$result['items_removed']  = $result['items_removed'] || $outcome['removed'];
			$result['items_retained'] = $result['items_retained'] || $outcome['retained'];
			$result['messages']       = array_merge( $result['messages'], $outcome['messages'] );
		}
		return $result;
	}

	/**
	 * Erase a whole client.
	 *
	 * @since  0.9.0
	 * @param  int $client_id Client ID.
	 * @return array{removed: bool, retained: bool, messages: string[]}
	 */
	protected static function erase_client( $client_id ) {
		$client = APCWM_Clients::get( $client_id );
		$ids    = array_map(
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

		// Found again by an intake email after anonymising: finish the job on
		// the forms rather than report "already anonymised" over details that
		// are still there.
		if ( $client && APCWM_Clients::STATUS_ANONYMISED === $client['status'] ) {
			$removed = false;
			foreach ( $ids as $id ) {
				if ( APCWM_Intake::holds_identifying( $id ) ) {
					$cleared = APCWM_Intake::clear_identifying( $id );
					if ( is_wp_error( $cleared ) ) {
						return array(
							'removed'  => $removed,
							'retained' => true,
							'messages' => array( $cleared->get_error_message() ),
						);
					}
					$removed = true;
				}
			}
			return array(
				'removed'  => $removed,
				'retained' => (bool) $ids,
				'messages' => array_merge( array( __( 'This client had already been anonymised.', 'ap-casework-manager' ) ), self::kept_messages( $client_id ) ),
			);
		}

		$done = APCWM_Clients::anonymise( $client_id );
		if ( is_wp_error( $done ) ) {
			return array(
				'removed'  => false,
				'retained' => true,
				'messages' => array( $done->get_error_message() ),
			);
		}

		return array(
			'removed'  => true,
			'retained' => (bool) $ids,
			'messages' => self::kept_messages( $client_id ),
		);
	}

	/**
	 * Erase the answers someone other than the client gave about themselves
	 * on a client's intake form.
	 *
	 * @since  0.9.0
	 * @param  array $subject From subjects().
	 * @return array{removed: bool, retained: bool, messages: string[]}
	 */
	protected static function erase_form( $subject ) {
		$engagement = APCWM_Engagement::get( (int) $subject['engagement_id'] );
		if ( $engagement && APCWM_Engagement::STATUS_CLOSED !== $engagement['status'] ) {
			return array(
				'removed'  => false,
				'retained' => true,
				'messages' => array(
					sprintf(
						/* translators: %s: engagement title. */
						__( 'Their details on the intake form for "%s" were kept, because that work is still open. Close it, then erase again.', 'ap-casework-manager' ),
						$engagement['title']
					),
				),
			);
		}

		$cleared = APCWM_Intake::clear_identifying( (int) $subject['engagement_id'] );
		if ( is_wp_error( $cleared ) ) {
			return array(
				'removed'  => false,
				'retained' => true,
				'messages' => array( $cleared->get_error_message() ),
			);
		}
		return array(
			'removed'  => true,
			'retained' => false,
			'messages' => array(),
		);
	}

	/**
	 * What an anonymised client's engagements still hold, and until when - so
	 * the erase report says what was kept rather than implying everything went.
	 *
	 * @since  0.9.0
	 * @param  int $client_id Client ID.
	 * @return string[]
	 */
	public static function kept_messages( $client_id ) {
		$engagements = APCWM_Engagement::all(
			array(
				'client_id' => absint( $client_id ),
				'limit'     => 1000,
			)
		);
		if ( ! $engagements ) {
			return array();
		}

		$until    = max( array_map( static fn( $e ) => (string) $e['retention_until'], $engagements ) );
		$messages = array(
			'' !== $until
				? sprintf(
					/* translators: %s: date. */
					__( 'The research itself is kept as the practice\'s business record until %s, then can be deleted: what was found and written, the research answers on the intake form, and the files the researcher made. It is no longer linked to their name, but text written during the work may still mention them.', 'ap-casework-manager' ),
					$until
				)
				: __( 'The research itself is kept as the practice\'s business record: what was found and written, the research answers on the intake form, and the files the researcher made. It is no longer linked to their name, but text written during the work may still mention them.', 'ap-casework-manager' ),
		);

		/**
		 * Filters what the erase report says was kept for an anonymised client.
		 *
		 * @since 0.9.0
		 * @param string[] $messages  Messages.
		 * @param int      $client_id The client.
		 */
		return array_values( (array) apply_filters( 'apcwm_privacy_kept_messages', $messages, absint( $client_id ) ) );
	}

	// ── Privacy policy ───────────────────────────────────────────────────────

	/**
	 * Suggest text for the site's privacy policy (Settings > Privacy).
	 *
	 * @since  0.9.0
	 * @return void
	 */
	public static function add_policy_text() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( __( 'AP Casework Manager', 'ap-casework-manager' ), self::policy_text() );
		}
	}

	/**
	 * The suggested privacy policy text, as HTML.
	 *
	 * @since  0.9.0
	 * @return string
	 */
	public static function policy_text() {
		$years = (int) get_option( 'apcwm_retention_years', 6 );
		$parts = array(
			'<p class="privacy-policy-tutorial">' . esc_html__( 'Casework Manager holds the details of the people you do research for. Change this text to describe your own practice.', 'ap-casework-manager' ) . '</p>',
			'<h2>' . esc_html__( 'Research clients', 'ap-casework-manager' ) . '</h2>',
			'<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'ap-casework-manager' ) . ' </strong>' . esc_html__( 'When you ask us to carry out research, we keep your name and contact details, the answers you give on our intake form - including what you tell us about your family - and any files you send us. They are kept on this website, and we use them only to carry out and report on the research you have asked for.', 'ap-casework-manager' ) . '</p>',
			'<p>' . esc_html__( 'We send you private links to your forms and your research. If a link has a PIN, entering it sets a cookie that lets your browser keep using the link for 12 hours; it holds no personal details. Repeated wrong PINs are counted for a short time against a scrambled form of your device\'s internet address, to stop guessing, and nothing more is kept.', 'ap-casework-manager' ) . '</p>',
			'<p>' . esc_html(
				sprintf(
					/* translators: %d: number of years. */
					_n( 'When the work is finished we keep the record of it for %d year, as our business record, and then delete it.', 'When the work is finished we keep the record of it for %d years, as our business record, and then delete it.', max( 1, $years ), 'ap-casework-manager' ),
					max( 1, $years )
				)
			) . ' ' . esc_html__( 'You can ask for a copy of what we hold about you, or ask us to remove your details, at any time. If you ask us to remove them, your contact details and the files you sent us are deleted; the record of the work itself is kept, no longer linked to your name, until that period ends.', 'ap-casework-manager' ) . '</p>',
		);

		/**
		 * Filters the suggested privacy policy text, as HTML paragraphs.
		 *
		 * @since 0.9.0
		 * @param string[] $parts Paragraphs, already escaped.
		 */
		$parts = (array) apply_filters( 'apcwm_privacy_policy_text', $parts );

		return wp_kses_post( implode( "\n", $parts ) );
	}

	// ── After the retention period ───────────────────────────────────────────

	/**
	 * Whether an engagement may be deleted: closed, with its retention period
	 * over.
	 *
	 * @since  0.9.0
	 * @param  array $engagement Engagement row.
	 * @return true|WP_Error
	 */
	public static function deletable( $engagement ) {
		if ( APCWM_Engagement::STATUS_CLOSED !== $engagement['status'] ) {
			return new WP_Error( 'apcwm_delete_not_closed', __( 'Only a closed engagement can be deleted.', 'ap-casework-manager' ) );
		}
		if ( empty( $engagement['retention_until'] ) || $engagement['retention_until'] > gmdate( 'Y-m-d' ) ) {
			return new WP_Error(
				'apcwm_delete_kept',
				sprintf(
					/* translators: %s: date. */
					__( 'This engagement is being kept until %s, the end of its retention period. It can be deleted after that.', 'ap-casework-manager' ),
					empty( $engagement['retention_until'] ) ? __( 'a date set when it closed', 'ap-casework-manager' ) : $engagement['retention_until']
				)
			);
		}
		return true;
	}

	/**
	 * Delete an engagement for good once its retention period is over: every
	 * row keyed to it, its files and their folder, and the client record too
	 * when this was the client's last engagement. Then read it all back.
	 *
	 * This is the one removal of an engagement's records, insert-only ones
	 * included: they are kept unchanged for exactly as long as the record is
	 * kept, and this is the end of that.
	 *
	 * @since  0.9.0
	 * @param  int $engagement_id Engagement ID.
	 * @return array{rows: int, files: int, client_removed: bool}|WP_Error
	 */
	public static function delete_engagement( $engagement_id ) {
		global $wpdb, $wp_filesystem;

		$engagement_id = absint( $engagement_id );
		$engagement    = APCWM_Engagement::get( $engagement_id );
		if ( ! $engagement ) {
			return new WP_Error( 'apcwm_engagement_not_found', __( 'That engagement no longer exists.', 'ap-casework-manager' ) );
		}
		$allowed = self::deletable( $engagement );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		/**
		 * Fires before an engagement is deleted at the end of its retention
		 * period, while its rows still exist.
		 *
		 * @since 0.9.0
		 * @param int   $engagement_id The engagement.
		 * @param array $engagement    Its row.
		 */
		do_action( 'apcwm_before_engagement_delete', $engagement_id, $engagement );

		$files = 0;
		foreach ( APCWM_Files::for_engagement( $engagement_id ) as $file ) {
			$path = APCWM_Files::path( $file );
			APCWM_Files::delete( (int) $file['id'] );
			if ( ! is_wp_error( $path ) && file_exists( $path ) ) {
				return new WP_Error(
					'apcwm_delete_file_left',
					sprintf(
						/* translators: %s: file name. */
						__( 'A file could not be deleted, so the engagement was kept: %s.', 'ap-casework-manager' ),
						$file['original_name']
					)
				);
			}
			++$files;
		}

		$rows = 0;
		foreach ( APCWM_DB::keyed_tables() as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$rows += (int) $wpdb->delete( APCWM_DB::table( $key ), array( 'engagement_id' => $engagement_id ), array( '%d' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows += (int) $wpdb->delete( APCWM_DB::engagements(), array( 'id' => $engagement_id ), array( '%d' ) );

		$uploads = wp_upload_dir();
		$folder  = trailingslashit( $uploads['basedir'] ) . APCWM_Files::UPLOAD_SUBDIR . '/' . $engagement_id;
		if ( empty( $uploads['error'] ) && is_dir( $folder ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( WP_Filesystem() && $wp_filesystem ) {
				$wp_filesystem->rmdir( $folder, true );
			}
		}

		$client_id      = (int) $engagement['client_id'];
		$client_removed = false;
		if ( $client_id && ! APCWM_Engagement::all(
			array(
				'client_id' => $client_id,
				'limit'     => 1,
			)
		) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$client_removed = (bool) $wpdb->delete( APCWM_DB::clients(), array( 'id' => $client_id ), array( '%d' ) );
		}

		// Read back: anything still there is reported, not assumed gone.
		$left = APCWM_Engagement::get( $engagement_id ) ? 1 : 0;
		foreach ( APCWM_DB::keyed_tables() as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$left += (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE engagement_id = %d', APCWM_DB::table( $key ), $engagement_id ) );
		}
		if ( $left || is_dir( $folder ) ) {
			return new WP_Error(
				'apcwm_delete_unverified',
				__( 'Part of the engagement is still on the site after deleting. Check the database and the uploads folder before relying on this.', 'ap-casework-manager' )
			);
		}

		return array(
			'rows'           => $rows,
			'files'          => $files,
			'client_removed' => $client_removed,
		);
	}

	// ── The practitioner's own download ──────────────────────────────────────

	/**
	 * Everything held about a client as a JSON file, for the practitioner to
	 * send them.
	 *
	 * @since  0.9.0
	 * @param  int $client_id Client ID.
	 * @return array{name: string, json: string}|WP_Error
	 */
	public static function client_export_file( $client_id ) {
		$export = APCWM_Clients::export( $client_id );
		if ( is_wp_error( $export ) ) {
			return $export;
		}
		return array(
			'name' => sprintf( 'casework-client-%d-%s.json', absint( $client_id ), gmdate( 'Y-m-d' ) ),
			'json' => (string) wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		);
	}
}
