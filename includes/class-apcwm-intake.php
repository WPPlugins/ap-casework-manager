<?php
/**
 * AP Casework Manager - Intake
 *
 * The structured, genealogy-aware intake form (spec-08 Section 7). The
 * practitioner sends it as a tokenised link, or opens the same link themselves
 * and fills it in during a call - one form, not two, so what a client sees and
 * what a practitioner types can never drift apart.
 *
 * ONE DEFINITION, MANY CONSUMERS. schema() below is the single source of truth:
 * the public form renders from it, the submission is validated against it, and
 * the admin view labels the answers with it. Adding a question means editing
 * one array. Nothing else in the plugin hardcodes a field name.
 *
 * VERSIONED ANSWERS. Every intake stores the schema_version it was completed
 * under, so a form that changes next year does not silently relabel answers
 * given this year (spec-08 Section 4.4).
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes
 * @since      0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The intake form: definition, drafts and submission.
 *
 * @since 0.2.0
 */
class APCWM_Intake {

	/**
	 * The schema version this build writes.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	const SCHEMA_VERSION = 2;

	/**
	 * The most person blocks one intake may carry.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	const MAX_SUBJECTS = 8;

	/**
	 * The form definition (schema version 1).
	 *
	 * Field types: text, email, tel, textarea, select, checkbox, checklist,
	 * date_approx, url, consent, subjects, uploads.
	 *
	 * @since  0.2.0
	 * @return array[] Sections, each with a key, title, intro and fields.
	 */
	public static function schema() {
		$sections = array(

			// 1. Contact and consent. The consent box is the lawful basis for
			// holding everything else, so it is required and its text is
			// configurable by the practitioner (spec-08 Sections 7, 14).
			array(
				'key'    => 'contact',
				'title'  => __( 'About you', 'ap-casework-manager' ),
				'intro'  => __( 'So we know who we are working for and how to reach you.', 'ap-casework-manager' ),
				'fields' => array(
					array(
						'key'      => 'your_name',
						'label'    => __( 'Your name', 'ap-casework-manager' ),
						'type'     => 'text',
						'required' => true,
					),
					array(
						'key'      => 'your_email',
						'label'    => __( 'Email address', 'ap-casework-manager' ),
						'type'     => 'email',
						'required' => true,
					),
					array(
						'key'   => 'your_phone',
						'label' => __( 'Phone number', 'ap-casework-manager' ),
						'type'  => 'tel',
					),
					array(
						'key'      => 'consent',
						'label'    => __( 'Permission to hold your information', 'ap-casework-manager' ),
						'type'     => 'consent',
						'required' => true,
					),
				),
			),

			// 2. The goal. Free text first, because a client describes their
			// problem in their own words before it fits anyone's categories;
			// the select is a sorting aid, never a gate.
			array(
				'key'    => 'goal',
				'title'  => __( 'What you want to find out', 'ap-casework-manager' ),
				'intro'  => __( 'In your own words. Do not worry about getting the wording right - we will shape it together.', 'ap-casework-manager' ),
				'fields' => array(
					array(
						'key'      => 'goal_text',
						'label'    => __( 'What do you want to find out?', 'ap-casework-manager' ),
						'type'     => 'textarea',
						'required' => true,
						'rows'     => 5,
					),
					array(
						'key'     => 'goal_type',
						'label'   => __( 'Which of these comes closest?', 'ap-casework-manager' ),
						'type'    => 'select',
						'options' => array(
							''              => __( 'Please choose', 'ap-casework-manager' ),
							'ancestor_id'   => __( 'Identifying a particular ancestor', 'ap-casework-manager' ),
							'brick_wall'    => __( 'Getting past a brick wall', 'ap-casework-manager' ),
							'one_line_back' => __( 'Taking one line back as far as possible', 'ap-casework-manager' ),
							'heir_probate'  => __( 'Heir or probate research', 'ap-casework-manager' ),
							'dna_mystery'   => __( 'Making sense of a DNA result', 'ap-casework-manager' ),
							'other'         => __( 'Something else', 'ap-casework-manager' ),
						),
					),
				),
			),

			// 3. Subjects: repeatable person blocks. Only a name is asked for -
			// everything else is optional, because a client who knew the dates
			// would not need a genealogist.
			array(
				'key'    => 'subjects',
				'title'  => __( 'The people you are researching', 'ap-casework-manager' ),
				'intro'  => __( 'Add whoever you know about. Only the name matters - leave anything you are unsure of blank, and say so in the notes if you are guessing.', 'ap-casework-manager' ),
				'fields' => array(
					array(
						'key'    => 'subjects',
						'type'   => 'subjects',
						'label'  => __( 'People', 'ap-casework-manager' ),
						'blocks' => array(
							array(
								'key'   => 'name',
								'label' => __( 'Name', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'alt_spellings',
								'label' => __( 'Other spellings you have seen', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'birth',
								'label' => __( 'Born (roughly when, and where)', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'death',
								'label' => __( 'Died (roughly when, and where)', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'marriages',
								'label' => __( 'Marriages', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'religion',
								'label' => __( 'Religion', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'military',
								'label' => __( 'Military service', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'occupation',
								'label' => __( 'Occupation', 'ap-casework-manager' ),
								'type'  => 'text',
							),
							array(
								'key'   => 'notes',
								'label' => __( 'Anything else about this person', 'ap-casework-manager' ),
								'type'  => 'textarea',
								'rows'  => 3,
							),
						),
					),
				),
			),

			// 4. What the client already holds.
			array(
				'key'    => 'holdings',
				'title'  => __( 'What you already have', 'ap-casework-manager' ),
				'intro'  => __( 'Anything you send now saves time later - and stops us paying for records you already hold.', 'ap-casework-manager' ),
				'fields' => array(
					array(
						'key'     => 'holdings',
						'label'   => __( 'Tick anything you have', 'ap-casework-manager' ),
						'type'    => 'checklist',
						'options' => array(
							'tree'           => __( 'A family tree (on paper, in software, or on a website)', 'ap-casework-manager' ),
							'documents'      => __( 'Certificates or other documents', 'ap-casework-manager' ),
							'photos'         => __( 'Photographs', 'ap-casework-manager' ),
							'dna'            => __( 'DNA test results', 'ap-casework-manager' ),
							'prior_research' => __( 'Research done by someone else previously', 'ap-casework-manager' ),
						),
					),
					array(
						'key'         => 'tree_link',
						'label'       => __( 'Link to your tree', 'ap-casework-manager' ),
						'type'        => 'url',
						'description' => __( 'Your AncestorPress family tree website, or an Ancestry, MyHeritage or FamilySearch share link, if you have one. You can also upload a GEDCOM below.', 'ap-casework-manager' ),
					),
					array(
						'key'   => 'dna_company',
						'label' => __( 'Which DNA company?', 'ap-casework-manager' ),
						'type'  => 'text',
					),
					array(
						'key'         => 'dna_manager',
						'label'       => __( 'Who manages the DNA kit?', 'ap-casework-manager' ),
						'type'        => 'text',
						'description' => __( 'If it is not you, we may need their permission to look at the matches.', 'ap-casework-manager' ),
					),
					array(
						'key'   => 'prior_research_detail',
						'label' => __( 'What previous research has been done, and by whom?', 'ap-casework-manager' ),
						'type'  => 'textarea',
						'rows'  => 3,
					),
					array(
						'key'   => 'uploads',
						'label' => __( 'Upload anything useful', 'ap-casework-manager' ),
						'type'  => 'uploads',
					),
				),
			),

			// 5. Sources already consulted. This exists because of a specific,
			// measured failure: clients paying for a search they had already
			// done themselves and receiving what they already knew
			// (spec-08 Section 7).
			array(
				'key'    => 'consulted',
				'title'  => __( 'Where you have already looked', 'ap-casework-manager' ),
				'intro'  => __( 'This matters more than it sounds. Knowing where you have already searched stops us repeating it and charging you for what you already know.', 'ap-casework-manager' ),
				'fields' => array(
					array(
						'key'         => 'sources_consulted',
						'label'       => __( 'Websites, archives, record offices or books you have already tried', 'ap-casework-manager' ),
						'type'        => 'textarea',
						'rows'        => 5,
						'description' => __( 'A rough list is fine. Include anything you searched without success - that is just as useful to us.', 'ap-casework-manager' ),
					),
				),
			),

			// 6. Practicalities. Budget is a BAND, not a number: an open box
			// makes a client guess against an unknown scale.
			array(
				'key'    => 'practicalities',
				'title'  => __( 'Practicalities', 'ap-casework-manager' ),
				'intro'  => __( 'So we can propose something that fits.', 'ap-casework-manager' ),
				'fields' => array(
					array(
						'key'     => 'budget_band',
						'label'   => __( 'What sort of budget did you have in mind?', 'ap-casework-manager' ),
						'type'    => 'select',
						'options' => array(
							''          => __( 'Please choose', 'ap-casework-manager' ),
							'under_250' => __( 'Under 250', 'ap-casework-manager' ),
							'250_500'   => __( '250 to 500', 'ap-casework-manager' ),
							'500_1000'  => __( '500 to 1,000', 'ap-casework-manager' ),
							'1000_2500' => __( '1,000 to 2,500', 'ap-casework-manager' ),
							'over_2500' => __( 'Over 2,500', 'ap-casework-manager' ),
							'unsure'    => __( 'I am not sure - please advise', 'ap-casework-manager' ),
						),
					),
					array(
						'key'     => 'timescale',
						'label'   => __( 'When do you need this by?', 'ap-casework-manager' ),
						'type'    => 'select',
						'options' => array(
							''         => __( 'Please choose', 'ap-casework-manager' ),
							'no_rush'  => __( 'No particular deadline', 'ap-casework-manager' ),
							'3_months' => __( 'Within about three months', 'ap-casework-manager' ),
							'1_month'  => __( 'Within about a month', 'ap-casework-manager' ),
							'urgent'   => __( 'Urgent - there is a deadline', 'ap-casework-manager' ),
						),
					),
					array(
						'key'         => 'deadline_detail',
						'label'       => __( 'If there is a deadline, what is it?', 'ap-casework-manager' ),
						'type'        => 'text',
						'description' => __( 'A court date, a family occasion, a probate deadline.', 'ap-casework-manager' ),
					),
					array(
						// A checklist from schema 2; schema 1 stored one choice as a
						// string, which as_list() still reads.
						'key'     => 'contact_method',
						'label'   => __( 'How can we contact you? Tick all that suit you.', 'ap-casework-manager' ),
						'type'    => 'checklist',
						'options' => array(
							'email' => __( 'Email', 'ap-casework-manager' ),
							'phone' => __( 'Phone', 'ap-casework-manager' ),
							'post'  => __( 'Post', 'ap-casework-manager' ),
						),
					),
					array(
						'key'     => 'update_frequency',
						'label'   => __( 'How often would you like to hear from us?', 'ap-casework-manager' ),
						'type'    => 'select',
						'options' => array(
							''            => __( 'Please choose', 'ap-casework-manager' ),
							'milestones'  => __( 'When something significant happens', 'ap-casework-manager' ),
							'fortnightly' => __( 'Every couple of weeks', 'ap-casework-manager' ),
							'monthly'     => __( 'Monthly', 'ap-casework-manager' ),
							'end_only'    => __( 'Only when the work is finished', 'ap-casework-manager' ),
						),
					),
				),
			),
		);

		/**
		 * Filters the intake form definition.
		 *
		 * Changing this changes what is rendered, what is accepted and how
		 * stored answers are labelled - all three, because they read the same
		 * array. Bump SCHEMA_VERSION alongside any change that alters meaning.
		 *
		 * @since 0.2.0
		 * @param array[] $sections The form definition.
		 */
		return apply_filters( 'apcwm_intake_schema', $sections );
	}

	/**
	 * The consent wording shown beside the consent box.
	 *
	 * @since  0.2.0
	 * @return string
	 */
	public static function consent_text() {
		$default = __( 'I agree that the information I have given here may be held and used for the purpose of carrying out this research. I understand I can ask for a copy of it, or ask for it to be removed, at any time.', 'ap-casework-manager' );
		$text    = (string) get_option( 'apcwm_consent_text', '' );
		return '' === trim( $text ) ? $default : $text;
	}

	/**
	 * Every field in the schema, flattened and keyed.
	 *
	 * @since  0.2.0
	 * @return array<string,array>
	 */
	public static function fields() {
		$fields = array();
		foreach ( self::schema() as $section ) {
			foreach ( $section['fields'] as $field ) {
				$fields[ $field['key'] ] = $field;
			}
		}
		return $fields;
	}

	/**
	 * The answers that identify the person who filled the form in, rather than
	 * describe the research: their name and how to reach them, a link to their
	 * own online tree, and the name of whoever manages a DNA kit. Cleared when a
	 * client is anonymised or asks to be erased; the research answers stay.
	 *
	 * @since  0.9.0
	 * @return string[] Field keys.
	 */
	public static function identifying_fields() {
		/**
		 * Filters the intake answers that identify a living person.
		 *
		 * A field added through apcwm_intake_schema that asks for a living
		 * person's details belongs here too, or it survives an erasure.
		 *
		 * @since 0.9.0
		 * @param string[] $keys Field keys.
		 */
		$keys = (array) apply_filters( 'apcwm_intake_identifying_fields', array( 'your_name', 'your_email', 'your_phone', 'tree_link', 'dna_manager' ) );
		return array_values( array_unique( array_map( 'strval', $keys ) ) );
	}

	/**
	 * Whether any intake row for an engagement still holds an identifying
	 * answer.
	 *
	 * @since  0.9.0
	 * @param  int $engagement_id Engagement ID.
	 * @return bool True also when a row cannot be read: unreadable is not clean.
	 */
	public static function holds_identifying( $engagement_id ) {
		foreach ( self::rows( $engagement_id ) as $row ) {
			if ( null === $row['responses_json'] || '' === $row['responses_json'] ) {
				continue;
			}
			$data = json_decode( (string) $row['responses_json'], true );
			if ( ! is_array( $data ) ) {
				return true;
			}
			foreach ( self::identifying_fields() as $key ) {
				if ( isset( $data[ $key ] ) && ! in_array( $data[ $key ], array( '', array() ), true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Clear the identifying answers from an engagement's intake, then read it
	 * back.
	 *
	 * The one write to a submitted intake. The answers are otherwise a fixed
	 * record of what the client told us, but a person's right to have their
	 * details removed outranks that; what they said about the research stays.
	 *
	 * @since  0.9.0
	 * @param  int $engagement_id Engagement ID.
	 * @return true|WP_Error
	 */
	public static function clear_identifying( $engagement_id ) {
		global $wpdb;

		foreach ( self::rows( $engagement_id ) as $row ) {
			$data = json_decode( (string) $row['responses_json'], true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$changed = false;
			foreach ( self::identifying_fields() as $key ) {
				if ( isset( $data[ $key ] ) && '' !== $data[ $key ] ) {
					$data[ $key ] = '';
					$changed      = true;
				}
			}
			if ( $changed ) {
				// updated_at is stamped here: the column's ON UPDATE default would use the
				// database's own time zone, not UTC.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
				$wpdb->update(
					APCWM_DB::intake(),
					array(
						'responses_json' => wp_json_encode( $data ),
						'updated_at'     => current_time( 'mysql', true ),
					),
					array( 'id' => (int) $row['id'] ),
					array( '%s', '%s' ),
					array( '%d' )
				);
			}
		}

		if ( self::holds_identifying( $engagement_id ) ) {
			return new WP_Error(
				'apcwm_intake_not_cleared',
				__( 'The contact details in the intake form could not be removed.', 'ap-casework-manager' )
			);
		}
		return true;
	}

	/**
	 * The engagements whose intake was filled in with an email address.
	 *
	 * @since  0.9.0
	 * @param  string $email Email address.
	 * @return int[] Engagement IDs.
	 */
	public static function engagements_for_email( $email ) {
		global $wpdb;

		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return array();
		}

		// The domain narrows the search in SQL - it cannot contain the
		// characters JSON escapes - and the answer is then compared exactly.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT engagement_id, responses_json FROM %i WHERE responses_json LIKE %s',
				APCWM_DB::intake(),
				'%' . $wpdb->esc_like( substr( $email, $at ) ) . '%'
			),
			ARRAY_A
		);

		$ids = array();
		foreach ( (array) $rows as $row ) {
			$data = json_decode( (string) $row['responses_json'], true );
			if ( is_array( $data ) && isset( $data['your_email'] ) && is_string( $data['your_email'] ) && strtolower( trim( $data['your_email'] ) ) === $email ) {
				$ids[] = (int) $row['engagement_id'];
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Every intake row for an engagement.
	 *
	 * @since  0.9.0
	 * @param  int $engagement_id Engagement ID.
	 * @return array[]
	 */
	protected static function rows( $engagement_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, responses_json FROM %i WHERE engagement_id = %d', APCWM_DB::intake(), absint( $engagement_id ) ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch the intake row for an engagement.
	 *
	 * @since  0.2.0
	 * @param  int $engagement_id Engagement ID.
	 * @return array|null
	 */
	public static function get( $engagement_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE engagement_id = %d ORDER BY id DESC LIMIT 1',
				APCWM_DB::intake(),
				absint( $engagement_id )
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * The stored answers for an engagement.
	 *
	 * @since  0.2.0
	 * @param  int $engagement_id Engagement ID.
	 * @return array
	 */
	public static function responses( $engagement_id ) {
		$row = self::get( $engagement_id );
		if ( ! $row || empty( $row['responses_json'] ) ) {
			return array();
		}
		$data = json_decode( (string) $row['responses_json'], true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Whether an engagement's intake has been submitted.
	 *
	 * @since  0.2.0
	 * @param  int $engagement_id Engagement ID.
	 * @return bool
	 */
	public static function is_submitted( $engagement_id ) {
		$row = self::get( $engagement_id );
		return $row && ! empty( $row['submitted_at'] );
	}

	/**
	 * Validate and normalise a set of raw answers against the schema.
	 *
	 * Required fields are enforced ONLY on submit. A draft may be as empty as
	 * the client likes - the whole point of saving a draft is that it is not
	 * finished yet (spec-08 Section 7).
	 *
	 * @since  0.2.0
	 * @param  array $raw    The submitted values, already unslashed.
	 * @param  bool  $submit Whether this is a final submission.
	 * @return array|WP_Error Clean answers, or WP_Error listing what is missing.
	 */
	public static function validate( $raw, $submit ) {
		$clean   = array();
		$missing = array();

		foreach ( self::schema() as $section ) {
			foreach ( $section['fields'] as $field ) {
				$key   = $field['key'];
				$type  = $field['type'];
				$given = isset( $raw[ $key ] ) ? $raw[ $key ] : null;

				switch ( $type ) {

					case 'subjects':
						$clean[ $key ] = self::clean_subjects( $given, $field );
						break;

					case 'checklist':
						$picked        = self::as_list( $given );
						$valid         = array_keys( $field['options'] );
						$clean[ $key ] = array_values( array_intersect( array_map( 'sanitize_key', $picked ), $valid ) );
						break;

					case 'select':
						$value = sanitize_key( (string) $given );
						// An unrecognised option is dropped, not stored: a
						// value that is not in the list would render as blank
						// later and look like an answer that was never given.
						$clean[ $key ] = array_key_exists( $value, $field['options'] ) ? $value : '';
						break;

					case 'consent':
						$clean[ $key ] = ! empty( $given ) ? 1 : 0;
						break;

					case 'email':
						$value = trim( (string) $given );
						if ( '' !== $value && ! is_email( $value ) ) {
							return new WP_Error(
								'apcwm_intake_email',
								__( 'That email address does not look right.', 'ap-casework-manager' )
							);
						}
						$clean[ $key ] = $value;
						break;

					case 'url':
						$clean[ $key ] = esc_url_raw( trim( (string) $given ) );
						break;

					case 'textarea':
						$clean[ $key ] = sanitize_textarea_field( (string) $given );
						break;

					case 'uploads':
						// Files are handled separately - they are rows, not
						// values, and are already stored by the time we get here.
						continue 2;

					default:
						$clean[ $key ] = sanitize_text_field( (string) $given );
						break;
				}

				if ( $submit && ! empty( $field['required'] ) ) {
					$empty = ( 'consent' === $type )
						? empty( $clean[ $key ] )
						: ( '' === trim( (string) $clean[ $key ] ) );
					if ( $empty ) {
						$missing[] = $field['label'];
					}
				}
			}
		}

		if ( $missing ) {
			return new WP_Error(
				'apcwm_intake_incomplete',
				sprintf(
					/* translators: %s: comma-separated list of field labels. */
					__( 'Please complete these before sending: %s.', 'ap-casework-manager' ),
					implode( ', ', $missing )
				),
				array( 'missing' => $missing )
			);
		}

		return $clean;
	}

	/**
	 * Clean the repeatable person blocks.
	 *
	 * A block with nothing in it at all is dropped rather than stored as an
	 * empty person: a form that always shows three boxes should not record
	 * three people.
	 *
	 * @since  0.2.0
	 * @param  mixed $given The submitted blocks.
	 * @param  array $field The field definition.
	 * @return array[]
	 */
	protected static function clean_subjects( $given, $field ) {
		if ( ! is_array( $given ) ) {
			return array();
		}

		$out = array();
		foreach ( array_slice( $given, 0, self::MAX_SUBJECTS ) as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$person = array();
			$filled = false;
			foreach ( $field['blocks'] as $sub ) {
				$value                 = isset( $block[ $sub['key'] ] ) ? (string) $block[ $sub['key'] ] : '';
				$value                 = 'textarea' === $sub['type']
					? sanitize_textarea_field( $value )
					: sanitize_text_field( $value );
				$person[ $sub['key'] ] = $value;
				if ( '' !== trim( $value ) ) {
					$filled = true;
				}
			}

			if ( $filled ) {
				$out[] = $person;
			}
		}

		return $out;
	}

	/**
	 * Save answers, as a draft or as a submission.
	 *
	 * @since  0.2.0
	 * @param  int   $engagement_id Engagement ID.
	 * @param  array $answers       Clean answers from validate().
	 * @param  bool  $submit        Whether to mark it submitted.
	 * @return true|WP_Error
	 */
	public static function save( $engagement_id, $answers, $submit = false ) {
		global $wpdb;

		$engagement_id = absint( $engagement_id );
		$engagement    = APCWM_Engagement::get( $engagement_id );

		if ( ! $engagement ) {
			return new WP_Error(
				'apcwm_engagement_not_found',
				__( 'That engagement no longer exists.', 'ap-casework-manager' )
			);
		}

		$existing = self::get( $engagement_id );

		// A submitted intake is a record of what the client told us at the
		// time. It is not reopened for editing by a link that is still in
		// somebody's inbox.
		if ( $existing && ! empty( $existing['submitted_at'] ) ) {
			return new WP_Error(
				'apcwm_intake_already_submitted',
				__( 'This form has already been sent. Please contact your researcher if something needs changing.', 'ap-casework-manager' )
			);
		}

		$now  = current_time( 'mysql', true );
		$data = array(
			'engagement_id'  => $engagement_id,
			'schema_version' => self::SCHEMA_VERSION,
			'responses_json' => wp_json_encode( $answers ),
			'updated_at'     => $now,
		);
		$fmt  = array( '%d', '%d', '%s', '%s' );

		if ( $submit ) {
			$data['submitted_at'] = $now;
			$fmt[]                = '%s';
		}

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$written = $wpdb->update( APCWM_DB::intake(), $data, array( 'id' => (int) $existing['id'] ), $fmt, array( '%d' ) );
		} else {
			$data['created_at'] = $now;
			$fmt[]              = '%s';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
			$written = $wpdb->insert( APCWM_DB::intake(), $data, $fmt );
		}

		if ( false === $written ) {
			return new WP_Error(
				'apcwm_intake_save_failed',
				__( 'Your answers could not be saved. Nothing was changed - please try again.', 'ap-casework-manager' )
			);
		}

		if ( $submit ) {
			self::on_submit( $engagement_id, $answers );
		}

		return true;
	}

	/**
	 * Everything that follows a completed intake.
	 *
	 * Each step is independent and none of them may cost the client their
	 * submission: the answers are already saved by the time this runs, so a
	 * failure to email or to move the engagement is recorded, never fatal.
	 *
	 * @since  0.2.0
	 * @param  int   $engagement_id Engagement ID.
	 * @param  array $answers       The submitted answers.
	 * @return void
	 */
	protected static function on_submit( $engagement_id, $answers ) {
		$engagement = APCWM_Engagement::get( $engagement_id );

		// 1. Record consent against the client (spec-08 Section 14).
		if ( $engagement && ! empty( $answers['consent'] ) ) {
			$client = APCWM_Clients::get( (int) $engagement['client_id'] );
			if ( $client && empty( $client['consent_captured_at'] ) ) {
				APCWM_Clients::update(
					(int) $engagement['client_id'],
					array( 'consent_captured_at' => current_time( 'mysql', true ) )
				);
			}
		}

		// 2. Move enquiry -> scoping. Any other state means the practitioner
		// has already moved it on, which is not an error.
		if ( $engagement && APCWM_Engagement::STATUS_ENQUIRY === $engagement['status'] ) {
			APCWM_Engagement::transition(
				$engagement_id,
				APCWM_Engagement::STATUS_SCOPING,
				array(
					'context' => 'microsite',
					'note'    => __( 'Intake form completed by the client.', 'ap-casework-manager' ),
				)
			);
		}

		// 3. Tell the practitioner.
		self::notify( $engagement_id );

		/**
		 * Fires once an intake has been submitted and processed.
		 *
		 * @since 0.2.0
		 * @param int   $engagement_id The engagement.
		 * @param array $answers       The submitted answers.
		 */
		do_action( 'apcwm_intake_submitted', $engagement_id, $answers );
	}

	/**
	 * Email the practitioner that an intake has arrived.
	 *
	 * The message deliberately carries NO client answers - it is a nudge to
	 * log in, not a copy of the personal data sent over unencrypted email.
	 *
	 * @since  0.2.0
	 * @param  int $engagement_id Engagement ID.
	 * @return bool Whether the mail was accepted for sending.
	 */
	public static function notify( $engagement_id ) {
		$engagement = APCWM_Engagement::get( $engagement_id );
		if ( ! $engagement ) {
			return false;
		}

		$to = (string) get_option( 'apcwm_notify_email', '' );
		if ( '' === trim( $to ) || ! is_email( $to ) ) {
			$to = (string) get_option( 'admin_email' );
		}

		if ( ! is_email( $to ) ) {
			return false;
		}

		// Nothing about the case goes into the email - not even the engagement's
		// title, which a practitioner may well name after the client ("John Smith
		// family research"). The link opens the answers on the site, behind a login.
		$subject = __( 'A client intake form has been completed', 'ap-casework-manager' );

		$body = sprintf(
			/* translators: %s: admin link to the engagement's intake answers. */
			__( "A client has completed their intake form, and the engagement has moved to Scoping. Open it to read their answers:\n%s\n\nThis message deliberately contains no client details - they are on the site.", 'ap-casework-manager' ),
			APCWM_Admin::url(
				'-engagements',
				array(
					'engagement' => absint( $engagement_id ),
					'tab'        => 'intake',
				)
			)
		);

		return (bool) wp_mail( $to, $subject, $body );
	}

	/**
	 * A checklist answer as a list of option keys.
	 *
	 * A field that was a single-choice select under an earlier schema holds a
	 * string; reading it as an empty list would lose the answer the client gave.
	 *
	 * @since  0.5.0
	 * @param  mixed $value A stored or submitted checklist value.
	 * @return string[]
	 */
	public static function as_list( $value ) {
		if ( is_array( $value ) ) {
			return $value;
		}
		return ( is_scalar( $value ) && '' !== (string) $value ) ? array( (string) $value ) : array();
	}

	/**
	 * A stored value rendered for reading, given its field definition.
	 *
	 * @since  0.2.0
	 * @param  array $field  The field definition.
	 * @param  mixed $value  The stored value.
	 * @return string Plain text; the caller escapes.
	 */
	public static function display_value( $field, $value ) {
		switch ( $field['type'] ) {
			case 'select':
				if ( '' === (string) $value ) {
					return '';
				}
				return isset( $field['options'][ $value ] )
					? (string) $field['options'][ $value ]
					// A value with no matching option means the form changed
					// after this was answered. Show the raw value and say so,
					// rather than showing nothing and losing the answer.
					: sprintf(
						/* translators: %s: the stored value. */
						__( '%s (no longer an option on this form)', 'ap-casework-manager' ),
						(string) $value
					);

			case 'checklist':
				$picked = self::as_list( $value );
				$labels = array();
				foreach ( $picked as $key ) {
					$labels[] = isset( $field['options'][ $key ] ) ? $field['options'][ $key ] : $key;
				}
				return implode( ', ', $labels );

			case 'consent':
				return $value
					? __( 'Given', 'ap-casework-manager' )
					: __( 'Not given', 'ap-casework-manager' );

			default:
				return (string) $value;
		}
	}
}
