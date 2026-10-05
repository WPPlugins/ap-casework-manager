<?php
/**
 * AP Casework Manager - Access tokens
 *
 * The built-in access model: a tokenised link, no login (spec-08 Section 6).
 * The token IS the credential, so this file is the security boundary for every
 * page a client ever sees.
 *
 * Rules enforced here:
 *
 *   - 256 bits of entropy per token, from the CSPRNG.
 *   - Only the HASH is stored. The raw token is returned once, at creation, and
 *     cannot be recovered afterwards - not by the practitioner, not by an
 *     administrator, not from the database.
 *   - Failed attempts are rate limited per IP and per token, so a token cannot
 *     be enumerated and a PIN cannot be ground down by guessing.
 *   - Revocation and expiry are checked on every use, not at issue.
 *
 * ARRIVES AT 0.2.0, NOT 0.4.0. The build sequence lists token infrastructure
 * under the micro-site at 0.4.0, but Section 7 sends the intake form as a
 * tokenised link, so the intake build needs it. Scopes beyond `intake` simply
 * have no surface to render until 0.4.0.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes
 * @since      0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Issue, verify and revoke access tokens.
 *
 * @since 0.2.0
 */
class APCWM_Tokens {

	/**
	 * The scope of a link that opens the intake form.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	const SCOPE_INTAKE = 'intake';

	/**
	 * Characters a token is built from, and the number of them used.
	 *
	 * 43 characters drawn from a 62-character alphabet carry log2(62) * 43 =
	 * 256 bits. Picking characters directly avoids a big-integer base
	 * conversion that would need gmp or bcmath, neither of which is guaranteed
	 * to be present.
	 *
	 * @since 0.2.0
	 * @var string
	 */
	const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
	const LENGTH   = 43;

	/**
	 * How many failures are tolerated, and for how long the lockout lasts.
	 *
	 * @since 0.2.0
	 * @var int
	 */
	const MAX_FAILURES    = 10;
	const LOCKOUT_SECONDS = 900;

	/**
	 * Every scope with its practitioner-facing label.
	 *
	 * @since  0.2.0
	 * @return array<string,string>
	 */
	public static function scopes() {
		$scopes = array(
			self::SCOPE_INTAKE => __( 'Intake form', 'ap-casework-manager' ),
		);

		/**
		 * Filters the kinds of link this site issues.
		 *
		 * A scope added here must also be rendered: see the apcwm_render_link
		 * action in APCWM_Microsite::route().
		 *
		 * @since 0.5.0
		 * @param array<string,string> $scopes Scope => label.
		 */
		return (array) apply_filters( 'apcwm_token_scopes', $scopes );
	}

	/**
	 * Hash a raw token for storage and lookup.
	 *
	 * Plain SHA-256 is correct here BECAUSE the input carries 256 bits of
	 * entropy: there is no dictionary to run against it and no work factor
	 * worth adding. Contrast hash_pin(), where the input is four to six digits.
	 *
	 * @since  0.2.0
	 * @param  string $raw The raw token.
	 * @return string 64-character hex hash.
	 */
	public static function hash( $raw ) {
		return hash( 'sha256', (string) $raw );
	}

	/**
	 * Hash a PIN for storage.
	 *
	 * A four to six digit PIN has at most twenty bits of entropy, so a plain
	 * digest of it could be reversed from a stolen database with a lookup table
	 * in seconds. This is therefore a KEYED hash: the key is a WordPress salt,
	 * which lives in wp-config.php rather than the database, so a database-only
	 * leak does not carry what is needed to attack it.
	 *
	 * CONSEQUENCE, documented rather than discovered later: rotating the
	 * WordPress salts invalidates every stored PIN. Links keep working; the
	 * practitioner clears or re-sets the PIN on the affected links.
	 *
	 * @since  0.2.0
	 * @param  string $pin The PIN as typed.
	 * @return string 64-character hex hash.
	 */
	public static function hash_pin( $pin ) {
		return hash_hmac( 'sha256', (string) $pin, wp_salt( 'auth' ) );
	}

	/**
	 * Issue a token.
	 *
	 * @since  0.2.0
	 * @param  int    $engagement_id Engagement the token belongs to.
	 * @param  string $scope         A key of scopes().
	 * @param  array  $args {
	 *     Optional. Token settings.
	 *
	 *     @type string $pin        4-6 digit PIN, or '' for none.
	 *     @type int    $expires_in Days until expiry, or 0 for no expiry.
	 *     @type string $label      Optional note of who the link is for.
	 * }
	 * @return array|WP_Error {
	 *     The new token. The raw value appears here ONCE.
	 *
	 *     @type int    $id    Row ID.
	 *     @type string $token The raw token.
	 *     @type string $url   The link to send.
	 * }
	 */
	public static function issue( $engagement_id, $scope, $args = array() ) {
		global $wpdb;

		$engagement_id = absint( $engagement_id );
		$scope         = sanitize_key( $scope );

		if ( ! array_key_exists( $scope, self::scopes() ) ) {
			return new WP_Error(
				'apcwm_token_scope_invalid',
				__( 'That is not a kind of link this plugin issues.', 'ap-casework-manager' )
			);
		}

		if ( ! APCWM_Engagement::get( $engagement_id ) ) {
			return new WP_Error(
				'apcwm_engagement_not_found',
				__( 'That engagement no longer exists.', 'ap-casework-manager' )
			);
		}

		$args = wp_parse_args(
			$args,
			array(
				'pin'        => '',
				'expires_in' => 0,
				'label'      => '',
			)
		);

		$pin_hash = null;
		$pin      = preg_replace( '/[^0-9]/', '', (string) $args['pin'] );
		if ( '' !== $pin ) {
			if ( strlen( $pin ) < 4 || strlen( $pin ) > 6 ) {
				return new WP_Error(
					'apcwm_pin_invalid',
					__( 'A PIN must be 4 to 6 digits, or left empty.', 'ap-casework-manager' )
				);
			}
			$pin_hash = self::hash_pin( $pin );
		}

		$expires_at = null;
		$days       = absint( $args['expires_in'] );
		if ( $days > 0 ) {
			$expires_at = gmdate( 'Y-m-d H:i:s', time() + ( $days * DAY_IN_SECONDS ) );
		}

		$raw = self::generate();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$inserted = $wpdb->insert(
			APCWM_DB::access_tokens(),
			array(
				'engagement_id' => $engagement_id,
				'token_hash'    => self::hash( $raw ),
				'scope'         => $scope,
				'label'         => mb_substr( sanitize_text_field( (string) $args['label'] ), 0, 100 ),
				'pin_hash'      => $pin_hash,
				'expires_at'    => $expires_at,
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return new WP_Error(
				'apcwm_token_insert_failed',
				__( 'The link could not be created.', 'ap-casework-manager' )
			);
		}

		return array(
			'id'    => (int) $wpdb->insert_id,
			'token' => $raw,
			'url'   => self::url( $raw ),
		);
	}

	/**
	 * Generate a raw token.
	 *
	 * @since  0.2.0
	 * @return string
	 */
	public static function generate() {
		$max = strlen( self::ALPHABET ) - 1;
		$out = '';
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$out .= self::ALPHABET[ random_int( 0, $max ) ];
		}
		return $out;
	}

	/**
	 * The public URL for a raw token, or for one page or file behind it.
	 *
	 * THE one builder of client addresses: every link, surface, report and
	 * file address goes through here, so a permalink setting can never be
	 * honoured by some links and not others.
	 *
	 * @since  0.2.0
	 * @since  1.0.0 Takes $parts, and builds Plain-permalink addresses.
	 * @param  string $raw   The raw token.
	 * @param  array  $parts Optional. 'section' (a page slug), 'item' (an id
	 *                       within it), or 'file' (a file id).
	 * @return string
	 */
	public static function url( $raw, $parts = array() ) {
		$section = isset( $parts['section'] ) ? sanitize_key( (string) $parts['section'] ) : '';
		$item    = isset( $parts['item'] ) ? absint( $parts['item'] ) : 0;
		$file    = isset( $parts['file'] ) ? absint( $parts['file'] ) : 0;

		// Plain permalinks: the rewrite rules never match, so the route is the
		// query variables the rules map to anyway. Before 1.0.0 every link was
		// a pretty path, and on such a site none of them opened.
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$args = array( 'apcwm_token' => (string) $raw );
			if ( $file ) {
				$args['apcwm_file'] = $file;
			} elseif ( '' !== $section ) {
				$args['apcwm_section'] = $section;
				if ( $item ) {
					$args['apcwm_item'] = $item;
				}
			}
			return add_query_arg( $args, home_url( '/' ) );
		}

		$url = home_url( '/ap-client/' . rawurlencode( (string) $raw ) . '/' );
		if ( $file ) {
			return $url . 'file/' . $file . '/';
		}
		if ( '' !== $section ) {
			$url .= rawurlencode( $section ) . '/';
			if ( $item ) {
				$url .= $item . '/';
			}
		}
		return $url;
	}

	/**
	 * Verify a presented token.
	 *
	 * Every refusal returns a WP_Error whose CODE distinguishes the reason, so
	 * a caller can tell "no such link" from "this link was revoked" from "the
	 * PIN is wrong". The MESSAGES shown to a visitor deliberately do not make
	 * that distinction as sharply - an unknown token and a revoked token read
	 * the same to whoever typed them.
	 *
	 * @since  0.2.0
	 * @param  string $raw The token as presented.
	 * @param  string $pin The PIN as presented, if the token carries one.
	 * @return array|WP_Error The token row, or WP_Error.
	 */
	public static function verify( $raw, $pin = '' ) {
		global $wpdb;

		$raw = (string) $raw;

		if ( self::is_locked_out() ) {
			return new WP_Error(
				'apcwm_token_locked',
				__( 'Too many attempts. Please wait fifteen minutes and try again.', 'ap-casework-manager' )
			);
		}

		// Shape check before touching the database: anything that cannot be a
		// token is a bad request, not a lookup.
		if ( strlen( $raw ) !== self::LENGTH || ! preg_match( '/^[A-Za-z0-9]+$/', $raw ) ) {
			self::record_failure( $raw );
			return new WP_Error(
				'apcwm_token_unknown',
				__( 'That link is not valid. Please check it, or ask for a new one.', 'ap-casework-manager' )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE token_hash = %s LIMIT 1',
				APCWM_DB::access_tokens(),
				self::hash( $raw )
			),
			ARRAY_A
		);

		if ( ! $row ) {
			self::record_failure( $raw );
			return new WP_Error(
				'apcwm_token_unknown',
				__( 'That link is not valid. Please check it, or ask for a new one.', 'ap-casework-manager' )
			);
		}

		if ( ! empty( $row['revoked_at'] ) ) {
			return new WP_Error(
				'apcwm_token_revoked',
				__( 'That link is no longer active. Please ask for a new one.', 'ap-casework-manager' )
			);
		}

		if ( ! empty( $row['expires_at'] ) && strtotime( $row['expires_at'] ) < time() ) {
			return new WP_Error(
				'apcwm_token_expired',
				__( 'That link has expired. Please ask for a new one.', 'ap-casework-manager' )
			);
		}

		if ( ! empty( $row['pin_hash'] ) ) {
			$given = preg_replace( '/[^0-9]/', '', (string) $pin );
			// No PIN typed with this request: accept the proof left by a PIN
			// typed earlier in this browser (remember_pin()). Without it a
			// PIN-protected link opened its form and then refused the form's
			// own submission - the POST carries no PIN - so a client with a
			// PIN could never save or send their intake.
			if ( '' === $given && ! self::has_pin_proof( $row ) ) {
				return new WP_Error(
					'apcwm_pin_required',
					__( 'This link is protected by a PIN.', 'ap-casework-manager' )
				);
			}
			// Guesses at ONE link's PIN, from anywhere: the per-IP lockout above
			// cannot see an attempt spread across addresses, so the link's own
			// count is read here. Only PIN attempts are refused - a browser that
			// already holds the proof cookie carries no PIN and is unaffected,
			// so whoever has the link cannot lock its client out.
			if ( '' !== $given && self::is_link_locked( $raw ) ) {
				return new WP_Error(
					'apcwm_token_locked',
					__( 'Too many attempts. Please wait fifteen minutes and try again.', 'ap-casework-manager' )
				);
			}
			if ( '' !== $given && ! hash_equals( (string) $row['pin_hash'], self::hash_pin( $given ) ) ) {
				self::record_failure( $raw );
				return new WP_Error(
					'apcwm_pin_wrong',
					__( 'That PIN is not right.', 'ap-casework-manager' )
				);
			}
		}

		self::clear_failures( $raw );
		self::touch( (int) $row['id'] );

		/**
		 * Filters whether a client may reach an engagement.
		 *
		 * A membership or gating plugin can override the built-in token check
		 * (spec-08 Section 3.2). Returning false refuses access even when the
		 * token itself is good.
		 *
		 * @since 0.2.0
		 * @param bool   $allowed       Whether access is allowed.
		 * @param int    $engagement_id The engagement.
		 * @param string $context       The token scope.
		 */
		$allowed = apply_filters( 'apcwm_client_can_access', true, (int) $row['engagement_id'], (string) $row['scope'] );
		if ( ! $allowed ) {
			return new WP_Error(
				'apcwm_access_denied',
				__( 'This page is not available to you.', 'ap-casework-manager' )
			);
		}

		return $row;
	}

	/**
	 * The link's row if this browser may open it - WITHOUT changing anything.
	 *
	 * For answering a refused form only, never for admitting a request:
	 * verify() is that check, and it counts failed attempts and marks the
	 * link used. This only reads - no attempt counted or cleared, no lockout
	 * extended, last_used_at left alone. A PIN-protected link needs the proof
	 * left by a PIN typed earlier in this browser; a PIN is never accepted
	 * here.
	 *
	 * @since  1.0.0
	 * @param  string $raw The token as presented.
	 * @return array|null The token row, or null.
	 */
	public static function peek( $raw ) {
		global $wpdb;

		$raw = (string) $raw;
		if ( strlen( $raw ) !== self::LENGTH || ! preg_match( '/^[A-Za-z0-9]+$/', $raw ) ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE token_hash = %s LIMIT 1',
				APCWM_DB::access_tokens(),
				self::hash( $raw )
			),
			ARRAY_A
		);

		if ( ! $row || ! self::is_live( $row ) ) {
			return null;
		}
		if ( ! empty( $row['pin_hash'] ) && ! self::has_pin_proof( $row ) ) {
			return null;
		}

		/** This filter is documented in includes/class-apcwm-tokens.php */
		if ( ! apply_filters( 'apcwm_client_can_access', true, (int) $row['engagement_id'], (string) $row['scope'] ) ) {
			return null;
		}

		return $row;
	}

	/**
	 * The proof, for one link, that its PIN was typed correctly in this
	 * browser: a keyed hash bound to the link AND its current PIN. It is not
	 * the PIN and cannot be turned back into it, and it stops working the
	 * moment the PIN changes.
	 *
	 * @since  0.7.0
	 * @param  array $row The token row.
	 * @return string
	 */
	protected static function pin_proof( $row ) {
		return hash_hmac( 'sha256', 'apcwm-pin|' . (int) $row['id'] . '|' . (string) $row['pin_hash'], wp_salt( 'auth' ) );
	}

	/**
	 * The cookie that carries a link's PIN proof.
	 *
	 * @since  0.7.0
	 * @param  array $row The token row.
	 * @return string
	 */
	public static function pin_cookie( $row ) {
		return 'apcwm_pin_' . (int) $row['id'];
	}

	/**
	 * Whether this request carries a valid PIN proof for the link.
	 *
	 * @since  0.7.0
	 * @param  array $row The token row.
	 * @return bool
	 */
	protected static function has_pin_proof( $row ) {
		$name = self::pin_cookie( $row );
		if ( empty( $row['pin_hash'] ) || ! isset( $_COOKIE[ $name ] ) ) {
			return false;
		}
		$given = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );
		return hash_equals( self::pin_proof( $row ), $given );
	}

	/**
	 * Remember in this browser, for twelve hours, that the link's PIN was
	 * typed correctly - so its forms and its other pages work without asking
	 * again. Called only after verify() accepted a typed PIN.
	 *
	 * @since  0.7.0
	 * @param  array $row The verified token row.
	 * @return void
	 */
	public static function remember_pin( $row ) {
		if ( empty( $row['pin_hash'] ) || headers_sent() ) {
			return;
		}
		setcookie(
			self::pin_cookie( $row ),
			self::pin_proof( $row ),
			array(
				'expires'  => time() + 12 * HOUR_IN_SECONDS,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Record that a token was used.
	 *
	 * @since  0.2.0
	 * @param  int $token_id Token row ID.
	 * @return void
	 */
	protected static function touch( $token_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$wpdb->update(
			APCWM_DB::access_tokens(),
			array( 'last_used_at' => current_time( 'mysql', true ) ),
			array( 'id' => absint( $token_id ) ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Revoke a token.
	 *
	 * @since  0.2.0
	 * @param  int $token_id Token row ID.
	 * @return true|WP_Error
	 */
	public static function revoke( $token_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$updated = $wpdb->update(
			APCWM_DB::access_tokens(),
			array( 'revoked_at' => current_time( 'mysql', true ) ),
			array( 'id' => absint( $token_id ) ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $updated ) {
			return new WP_Error(
				'apcwm_token_revoke_failed',
				__( 'The link could not be revoked. Nothing was changed.', 'ap-casework-manager' )
			);
		}

		return true;
	}

	/**
	 * Every token issued for an engagement, newest first.
	 *
	 * @since  0.2.0
	 * @param  int    $engagement_id Engagement ID.
	 * @param  string $scope         Optional. Limit to one scope.
	 * @return array[]
	 */
	public static function for_engagement( $engagement_id, $scope = '' ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, engagement_id, scope, label, pin_hash, expires_at, revoked_at, last_used_at, created_at
				 FROM %i
				 WHERE engagement_id = %d AND ( %d = 0 OR scope = %s )
				 ORDER BY id DESC',
				APCWM_DB::access_tokens(),
				absint( $engagement_id ),
				'' === $scope ? 0 : 1,
				(string) $scope
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Whether a token row is usable right now.
	 *
	 * @since  0.2.0
	 * @param  array $row Token row.
	 * @return bool
	 */
	public static function is_live( $row ) {
		if ( ! empty( $row['revoked_at'] ) ) {
			return false;
		}
		if ( ! empty( $row['expires_at'] ) && strtotime( $row['expires_at'] ) < time() ) {
			return false;
		}
		return true;
	}

	// ── Rate limiting ─────────────────────────────────────────────────────────

	/**
	 * The requesting IP address.
	 *
	 * REMOTE_ADDR only. Forwarded headers are NOT trusted: on a site behind a
	 * proxy they can be set by the client, which would let an attacker reset
	 * their own rate limit at will. A site that genuinely needs the forwarded
	 * address should set REMOTE_ADDR properly at the server.
	 *
	 * @since  0.2.0
	 * @return string
	 */
	protected static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';
	}

	/**
	 * The transient key for an IP's failure count.
	 *
	 * @since  0.2.0
	 * @return string
	 */
	protected static function ip_key() {
		return 'apcwm_fail_ip_' . md5( self::ip() );
	}

	/**
	 * The transient key for a token's failure count.
	 *
	 * @since  0.2.0
	 * @param  string $raw The presented token.
	 * @return string
	 */
	protected static function token_key( $raw ) {
		return 'apcwm_fail_tk_' . md5( (string) $raw );
	}

	/**
	 * Whether this requester is currently locked out.
	 *
	 * @since  0.2.0
	 * @return bool
	 */
	public static function is_locked_out() {
		return (int) get_transient( self::ip_key() ) >= self::MAX_FAILURES;
	}

	/**
	 * Whether one link has had too many wrong PINs, from any address.
	 *
	 * The counter has been written since 0.2.0 (record_failure()); before
	 * 1.0.0 nothing read it, so guesses at a known link's PIN spread across
	 * addresses were never stopped.
	 *
	 * @since  1.0.0
	 * @param  string $raw The presented token.
	 * @return bool
	 */
	public static function is_link_locked( $raw ) {
		return (int) get_transient( self::token_key( $raw ) ) >= self::MAX_FAILURES;
	}

	/**
	 * Count a failed attempt.
	 *
	 * Counted against BOTH the IP and the token: the IP count stops one
	 * attacker walking the token space, and the token count stops a
	 * distributed attempt at one known link's PIN.
	 *
	 * @since  0.2.0
	 * @param  string $raw The presented token.
	 * @return void
	 */
	protected static function record_failure( $raw ) {
		foreach ( array( self::ip_key(), self::token_key( $raw ) ) as $key ) {
			$count = (int) get_transient( $key );
			set_transient( $key, $count + 1, self::LOCKOUT_SECONDS );
		}
	}

	/**
	 * Clear the failure counters after a good attempt.
	 *
	 * @since  0.2.0
	 * @param  string $raw The presented token.
	 * @return void
	 */
	protected static function clear_failures( $raw ) {
		delete_transient( self::ip_key() );
		delete_transient( self::token_key( $raw ) );
	}
}
