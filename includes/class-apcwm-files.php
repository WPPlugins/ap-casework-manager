<?php
/**
 * AP Casework Manager - Files
 *
 * Uploads live in wp-content/uploads/ap-casework-manager/{engagement_id}/ with direct web
 * access denied, and are served only through an authenticated streaming
 * endpoint (spec-08 Sections 4.5, 14). They are deliberately NOT put in the
 * WordPress media library: a client's birth certificate must not appear in a
 * media picker or be reachable by guessing an attachment URL.
 *
 * Defence in depth, because each layer alone has a known failure mode:
 *
 *   1. An .htaccess denying everything in the folder. Apache only - it does
 *      nothing on nginx, which is why it is not the only measure.
 *   2. Stored filenames are 20 random characters. The original name is kept in
 *      the database for display. A directory with no index and unguessable
 *      names cannot be walked even where .htaccess is ignored.
 *   3. Every download goes through stream(), which checks the capability or a
 *      live token for that engagement before a byte is sent.
 *
 * @package    APCWM_Casework_Manager
 * @subpackage APCWM_Casework_Manager/includes
 * @since      0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Upload handling and the streaming endpoint.
 *
 * @since 0.2.0
 */
class APCWM_Files {

	/**
	 * The plugin's folder inside the uploads directory: the plugin's slug, as
	 * WordPress.org asks. Every path to a stored file, the PDF cache, the
	 * protection probe and the folder removed at erasure or uninstall is built
	 * from this, never from the name written out.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	const UPLOAD_SUBDIR = 'ap-casework-manager';

	/**
	 * Where the last measurement of the folder's protection is kept.
	 *
	 * @since 0.9.0
	 * @var string
	 */
	const PROTECTION_OPTION = 'apcwm_uploads_protection';

	/**
	 * Allowed extensions mapped to the MIME types they may really be
	 * (spec-08 Section 4.5).
	 *
	 * @since  0.2.0
	 * @return array<string,string[]>
	 */
	public static function allowed_types() {
		/**
		 * Filters the upload types the plugin accepts.
		 *
		 * @since 0.2.0
		 * @param array $types Extension => allowed MIME types.
		 */
		return apply_filters( 'apcwm_allowed_upload_types', self::base_types() );
	}

	/**
	 * The plugin's own file types, before any filter - the list a file the
	 * plugin WRITES itself is held to (store_generated()), so no filter can
	 * make it write a kind of file a server would run.
	 *
	 * @since  1.0.0
	 * @return array<string,string[]> Extension => allowed MIME types.
	 */
	public static function base_types() {
		return array(
			// Newer libmagic (measured: PHP 8.5.7) reads a GEDCOM as its registered
			// type; without it every .ged upload failed the MIME agreement check.
			'ged'  => array( 'text/plain', 'text/vnd.familysearch.gedcom', 'application/octet-stream' ),
			'pdf'  => array( 'application/pdf' ),
			'jpg'  => array( 'image/jpeg' ),
			'jpeg' => array( 'image/jpeg' ),
			'png'  => array( 'image/png' ),
			'gif'  => array( 'image/gif' ),
			'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip' ),
			'txt'  => array( 'text/plain' ),
		);
	}

	/**
	 * The largest upload accepted, in bytes.
	 *
	 * @since  0.2.0
	 * @return int
	 */
	public static function max_size() {
		$limit = (int) get_option( 'apcwm_max_upload_bytes', 20 * MB_IN_BYTES );

		// Never claim to accept more than the server will actually take: a
		// limit the server overrules is a promise the form cannot keep.
		$server = (int) wp_max_upload_size();
		if ( $server > 0 && $limit > $server ) {
			$limit = $server;
		}

		return $limit;
	}

	/**
	 * The directory an engagement's files live in, creating it if needed.
	 *
	 * @since  0.2.0
	 * @param  int $engagement_id Engagement ID.
	 * @return array|WP_Error {
	 *     @type string $path Absolute directory path.
	 *     @type string $base Absolute plugin upload root.
	 * }
	 */
	public static function directory( $engagement_id ) {
		$uploads = wp_upload_dir();

		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'apcwm_uploads_unavailable', $uploads['error'] );
		}

		$base = trailingslashit( $uploads['basedir'] ) . self::UPLOAD_SUBDIR;
		$path = $base . '/' . absint( $engagement_id );

		if ( ! wp_mkdir_p( $path ) ) {
			return new WP_Error(
				'apcwm_upload_dir_failed',
				__( 'The uploads folder could not be created.', 'ap-casework-manager' )
			);
		}

		self::protect( $base );

		// Each engagement's folder gets its own index file, so a server that
		// lists folders shows nothing even where .htaccess is ignored.
		if ( ! file_exists( $path . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A guard file in a folder this plugin owns, as in protect().
			file_put_contents( $path . '/index.php', "<?php\n// Silence is golden.\n" );
		}

		return array(
			'path' => $path,
			'base' => $base,
		);
	}

	/**
	 * Whether the web server refuses a direct request for a file in the
	 * casework folder - MEASURED, never assumed from the .htaccess file being
	 * there: nginx ignores .htaccess entirely, and so does Apache where
	 * overrides are off. Kept for a day, then measured again when asked.
	 *
	 * @since  0.9.0
	 * @param  bool $force Measure now, whatever is kept.
	 * @return array{state: string, checked: int, server: string} state is
	 *               protected, exposed, or unknown (the site could not ask
	 *               itself - which is NOT the same as protected).
	 */
	public static function protection( $force = false ) {
		$known = get_option( self::PROTECTION_OPTION, array() );
		if ( ! $force && is_array( $known ) && isset( $known['state'], $known['checked'] ) && time() - (int) $known['checked'] < DAY_IN_SECONDS ) {
			return $known;
		}

		$result  = array(
			'state'   => 'unknown',
			'checked' => time(),
			'server'  => '',
		);
		$uploads = wp_upload_dir();
		$base    = trailingslashit( $uploads['basedir'] ) . self::UPLOAD_SUBDIR;
		if ( empty( $uploads['error'] ) && wp_mkdir_p( $base ) ) {
			self::protect( $base );

			// A throwaway file with a secret in it: if a plain web request
			// gets the secret back, anyone with a file's address could too.
			$name   = 'protection-check-' . wp_generate_password( 16, false, false ) . '.txt';
			$secret = wp_generate_password( 32, false, false );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A short-lived probe file in a folder this plugin owns.
			if ( false !== file_put_contents( $base . '/' . $name, $secret ) ) {
				$response = wp_remote_get(
					trailingslashit( $uploads['baseurl'] ) . self::UPLOAD_SUBDIR . '/' . $name,
					// Certificate checking stays on: an answer over an unverified
					// connection is not a measurement of this site. A site that
					// cannot reach itself with a verified request is reported
					// as unknown, never as protected.
					array(
						'timeout'     => 5,
						'redirection' => 0,
					)
				);
				wp_delete_file( $base . '/' . $name );

				if ( ! is_wp_error( $response ) ) {
					$code             = (int) wp_remote_retrieve_response_code( $response );
					$result['server'] = sanitize_text_field( (string) wp_remote_retrieve_header( $response, 'server' ) );
					if ( 200 === $code && false !== strpos( (string) wp_remote_retrieve_body( $response ), $secret ) ) {
						$result['state'] = 'exposed';
					} elseif ( $code >= 400 && $code < 500 ) {
						$result['state'] = 'protected';
					}
				}
			}
		}

		update_option( self::PROTECTION_OPTION, $result, false );
		return $result;
	}

	/**
	 * Remove an engagement's folder if nothing but its guard file is left in
	 * it. A folder still holding a file is kept, so its going is proof that
	 * every file went first.
	 *
	 * @since  0.9.0
	 * @param  int $engagement_id Engagement ID.
	 * @return bool Whether the folder is gone.
	 */
	public static function remove_folder( $engagement_id ) {
		$uploads = wp_upload_dir();
		$path    = trailingslashit( $uploads['basedir'] ) . self::UPLOAD_SUBDIR . '/' . absint( $engagement_id );
		if ( ! is_dir( $path ) ) {
			return true;
		}
		$left = array_diff( (array) scandir( $path ), array( '.', '..', 'index.php' ) );
		if ( $left ) {
			return false;
		}
		wp_delete_file( $path . '/index.php' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing an empty folder this plugin made; WP_Filesystem would demand FTP credentials for it.
		rmdir( $path );
		return ! is_dir( $path );
	}

	/**
	 * The casework folder's address on this site, as a server rule needs it.
	 *
	 * @since  0.9.0
	 * @return string For example /wp-content/uploads/ap-casework-manager/.
	 */
	public static function folder_path() {
		$uploads = wp_upload_dir();
		$path    = (string) wp_parse_url( trailingslashit( $uploads['baseurl'] ) . self::UPLOAD_SUBDIR . '/', PHP_URL_PATH );
		return '' === $path ? '/wp-content/uploads/' . self::UPLOAD_SUBDIR . '/' : $path;
	}

	/**
	 * Write the guard files that deny direct web access.
	 *
	 * @since  0.2.0
	 * @param  string $base The plugin's upload root.
	 * @return void
	 */
	protected static function protect( $base ) {
		if ( ! is_dir( $base ) || ! wp_is_writable( $base ) ) {
			return;
		}

		$htaccess = $base . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// "Require all denied" is Apache 2.4; "Deny from all" is 2.2. Both
			// are written, each inside the version guard that ignores it on the
			// other, so one file covers both without a 500.
			$rules = "# Client casework files. Served only through the plugin's authenticated endpoint.\n"
				. "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
			// Whether the server HONOURS it is measured by protection(), not
			// assumed from the file being written.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing a protection file into a folder this plugin owns; WP_Filesystem would demand FTP credentials for it.
			file_put_contents( $htaccess, $rules );
		}

		$index = $base . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- As above.
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Store one uploaded file.
	 *
	 * @since  0.2.0
	 * @param  array  $file          One entry from $_FILES.
	 * @param  int    $engagement_id Engagement ID.
	 * @param  string $kind          Row kind, e.g. intake_upload.
	 * @param  string $uploaded_by   practitioner|client.
	 * @return int|WP_Error New file row ID, or WP_Error.
	 */
	public static function store( $file, $engagement_id, $kind = 'intake_upload', $uploaded_by = 'client' ) {
		global $wpdb;

		$engagement_id = absint( $engagement_id );

		// The one check that cannot live in validate_upload(): it asks the PHP
		// runtime whether this path really came from this request's upload, and
		// is therefore false for any file not posted through a browser.
		if ( is_array( $file ) && isset( $file['tmp_name'] ) && ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'apcwm_upload_not_uploaded', __( 'That file did not arrive as an upload.', 'ap-casework-manager' ) );
		}

		$valid = self::validate_upload( $file, $engagement_id );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$original = sanitize_file_name( (string) $file['name'] );
		$ext      = strtolower( pathinfo( $original, PATHINFO_EXTENSION ) );
		$real     = self::detect_mime( $file['tmp_name'], $original );
		$size     = (int) $file['size'];

		$dir = self::directory( $engagement_id );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		// A random stored name: the original is kept for display only, so a
		// guessable or hostile filename never reaches the filesystem.
		$stored = wp_generate_password( 20, false, false ) . '.' . $ext;

		// WordPress's own upload handler moves the file, pointed at this
		// engagement's protected folder instead of the media library. Its
		// type test is off because validate_upload() has already judged the
		// file by its BYTES against this plugin's own list, which is stricter
		// and knows types WordPress does not (a GEDCOM).
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$to_folder = static function ( $dirs ) use ( $dir, $engagement_id ) {
			$dirs['path']   = $dir['path'];
			$dirs['url']    = '';
			$dirs['subdir'] = '/' . self::UPLOAD_SUBDIR . '/' . $engagement_id;
			$dirs['error']  = false;
			return $dirs;
		};
		add_filter( 'upload_dir', $to_folder, PHP_INT_MAX );
		$moved = wp_handle_upload(
			array_merge( $file, array( 'name' => $stored ) ),
			array(
				'test_form' => false,
				'test_type' => false,
			)
		);
		remove_filter( 'upload_dir', $to_folder, PHP_INT_MAX );

		// Read back: another plugin hooked on uploads could rename or move the
		// file. Anything that did not land, as a file, in this folder is
		// refused rather than recorded somewhere it is not protected.
		$target = isset( $moved['file'] ) ? (string) $moved['file'] : '';
		if ( ! empty( $moved['error'] ) || '' === $target || ! is_file( $target ) || wp_normalize_path( dirname( $target ) ) !== wp_normalize_path( $dir['path'] ) ) {
			if ( '' !== $target && is_file( $target ) ) {
				wp_delete_file( $target );
			}
			return new WP_Error(
				'apcwm_upload_move_failed',
				__( 'That file could not be saved. Nothing was stored.', 'ap-casework-manager' )
			);
		}
		$stored = basename( $target );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Setting a non-executable mode on a file this plugin just created.
		chmod( $target, 0644 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$inserted = $wpdb->insert(
			APCWM_DB::files(),
			array(
				'engagement_id' => $engagement_id,
				'kind'          => sanitize_key( $kind ),
				'original_name' => $original,
				'stored_path'   => absint( $engagement_id ) . '/' . $stored,
				'mime'          => $real ? $real : '',
				'size_bytes'    => $size,
				'uploaded_by'   => 'practitioner' === $uploaded_by ? 'practitioner' : 'client',
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( ! $inserted ) {
			// The row is the record of the file. Without it the file is
			// unreachable litter, so remove it rather than leave it behind.
			wp_delete_file( $target );
			return new WP_Error(
				'apcwm_upload_record_failed',
				__( 'That file could not be recorded, so it was not kept.', 'ap-casework-manager' )
			);
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Store a file the plugin produced itself, in the same protected place
	 * and with the same kind of row as an upload.
	 *
	 * Not for anything a visitor sent: that goes through store(), which
	 * checks the bytes. These bytes come from the plugin's own code.
	 *
	 * @since  0.5.0
	 * @param  string $bytes         The file's content.
	 * @param  int    $engagement_id Engagement ID.
	 * @param  string $kind          Row kind.
	 * @param  string $name          The name to show and download it as.
	 * @param  string $mime          Its MIME type.
	 * @return int|WP_Error New file row ID, or WP_Error.
	 */
	public static function store_generated( $bytes, $engagement_id, $kind, $name, $mime ) {
		global $wpdb;

		$engagement_id = absint( $engagement_id );
		$dir           = self::directory( $engagement_id );
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}

		$original = sanitize_file_name( (string) $name );
		$ext      = strtolower( pathinfo( $original, PATHINFO_EXTENSION ) );

		// Only a kind of file this plugin holds, never one a server would run:
		// the stored name is random, but its extension comes from $name, and
		// "report.php" must never become a .php file in uploads. Held to the
		// plugin's own list BEFORE any filter (base_types()), so a filter that
		// widens what clients may upload cannot widen what is written here.
		if ( ! array_key_exists( $ext, self::base_types() ) ) {
			return new WP_Error( 'apcwm_generated_type', __( 'That kind of file cannot be stored.', 'ap-casework-manager' ) );
		}

		$stored = wp_generate_password( 20, false, false ) . '.' . $ext;
		$target = $dir['path'] . '/' . $stored;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing a file this plugin produced into its own protected folder.
		if ( false === file_put_contents( $target, (string) $bytes ) ) {
			return new WP_Error( 'apcwm_generated_write_failed', __( 'The file could not be saved. Nothing was stored.', 'ap-casework-manager' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$inserted = $wpdb->insert(
			APCWM_DB::files(),
			array(
				'engagement_id' => $engagement_id,
				'kind'          => sanitize_key( $kind ),
				'original_name' => $original,
				'stored_path'   => $engagement_id . '/' . $stored,
				'mime'          => sanitize_text_field( (string) $mime ),
				'size_bytes'    => strlen( (string) $bytes ),
				'uploaded_by'   => 'practitioner',
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);

		if ( ! $inserted ) {
			wp_delete_file( $target );
			return new WP_Error( 'apcwm_generated_record_failed', __( 'The file could not be recorded, so it was not kept.', 'ap-casework-manager' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Decide whether a file may be stored.
	 *
	 * Split out of store() DELIBERATELY. Every rule that refuses a file lives
	 * here, where it can be called without a real HTTP upload - because
	 * is_uploaded_file() is false for any fixture, and a test that drove the
	 * whole of store() would see every bad file refused for that reason alone
	 * and prove nothing about the type, size or scanner checks.
	 *
	 * @since  0.2.0
	 * @param  array $file          A $_FILES entry.
	 * @param  int   $engagement_id Engagement ID.
	 * @return true|WP_Error
	 */
	public static function validate_upload( $file, $engagement_id ) {
		if ( ! is_array( $file ) || ! isset( $file['error'] ) ) {
			return new WP_Error( 'apcwm_upload_missing', __( 'No file was received.', 'ap-casework-manager' ) );
		}

		if ( UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
			return new WP_Error( 'apcwm_upload_none', __( 'No file was chosen.', 'ap-casework-manager' ) );
		}

		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return new WP_Error(
				'apcwm_upload_error',
				self::upload_error_message( (int) $file['error'] )
			);
		}

		$size = (int) $file['size'];
		if ( $size <= 0 ) {
			return new WP_Error( 'apcwm_upload_empty', __( 'That file is empty.', 'ap-casework-manager' ) );
		}
		if ( $size > self::max_size() ) {
			return new WP_Error(
				'apcwm_upload_too_big',
				sprintf(
					/* translators: %s: formatted file size, e.g. "20 MB". */
					__( 'That file is larger than the %s limit.', 'ap-casework-manager' ),
					size_format( self::max_size() )
				)
			);
		}

		$original = sanitize_file_name( (string) $file['name'] );
		$ext      = strtolower( pathinfo( $original, PATHINFO_EXTENSION ) );
		$allowed  = self::allowed_types();

		if ( ! isset( $allowed[ $ext ] ) ) {
			return new WP_Error(
				'apcwm_upload_type',
				sprintf(
					/* translators: %s: comma-separated list of file extensions. */
					__( 'That kind of file is not accepted. You can upload: %s.', 'ap-casework-manager' ),
					implode( ', ', array_keys( $allowed ) )
				)
			);
		}

		// The extension is what the sender CLAIMS. Read the bytes and decide.
		//
		// This does NOT lean on wp_check_filetype_and_ext() or finfo, because
		// neither can be relied on: finfo is a compile-time option and is
		// absent on the test server, and wp_check_filetype_and_ext() returned
		// "image/jpeg" for a PHP script named photo.jpg on WordPress 7.1 -
		// measured, not assumed. A check that silently degrades to trusting
		// the file extension is worse than no check, because it reads as one.
		$verified = self::verify_content( $file['tmp_name'], $ext );
		if ( is_wp_error( $verified ) ) {
			return $verified;
		}

		// Belt and braces: a MIME reading, where one is available, must also
		// agree. An unavailable reading is not treated as agreement.
		$real = self::detect_mime( $file['tmp_name'], $original );
		if ( '' !== $real && ! in_array( $real, $allowed[ $ext ], true ) ) {
			return new WP_Error(
				'apcwm_upload_mismatch',
				__( 'That file does not look like the kind of file its name says it is.', 'ap-casework-manager' )
			);
		}

		/**
		 * Filters an upload before it is stored, for virus scanning.
		 *
		 * Return a WP_Error to refuse the file. When no scanner is connected
		 * this does nothing and type and size validation stand alone
		 * (spec-08 Section 7) - documented, not silently assumed to be scanning.
		 *
		 * @since 0.2.0
		 * @param true|WP_Error $result        Whether the file may be stored.
		 * @param array         $file          The $_FILES entry.
		 * @param int           $engagement_id The engagement.
		 */
		$scanned = apply_filters( 'apcwm_scan_upload', true, $file, $engagement_id );
		if ( is_wp_error( $scanned ) ) {
			return $scanned;
		}

		return true;
	}

	/**
	 * Decide whether a file's CONTENT matches the extension it claims.
	 *
	 * Deliberately self-contained: it reads the opening bytes and judges them,
	 * so it behaves the same on every server regardless of which PHP extensions
	 * happen to be compiled in. Each branch fails CLOSED - a file it cannot
	 * positively identify is refused, not waved through.
	 *
	 * @since  0.2.0
	 * @param  string $path Path to the file.
	 * @param  string $ext  The lower-case extension claimed.
	 * @return true|WP_Error
	 */
	public static function verify_content( $path, $ext ) {
		$mismatch = new WP_Error(
			'apcwm_upload_mismatch',
			__( 'That file does not look like the kind of file its name says it is.', 'ap-casework-manager' )
		);

		if ( ! is_readable( $path ) ) {
			return new WP_Error(
				'apcwm_upload_unreadable',
				__( 'That file could not be read.', 'ap-casework-manager' )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- A local temp file, not a URL: wp_remote_get() is for HTTP, and WP_Filesystem cannot read only the first 8KB of a file that may be 20MB.
		$head = (string) file_get_contents( $path, false, null, 0, 8192 );

		// No uploaded file of any accepted type legitimately contains a PHP
		// open tag. Refusing it outright costs nothing and closes the whole
		// family of "rename the script" attempts at once.
		if ( false !== stripos( $head, '<?php' ) || false !== strpos( $head, '<?=' ) ) {
			return $mismatch;
		}

		switch ( $ext ) {
			case 'jpg':
			case 'jpeg':
			case 'png':
			case 'gif':
				// getimagesize() parses the actual image header. It is part of
				// core PHP, unlike finfo.
				$expected = array(
					'jpg'  => IMAGETYPE_JPEG,
					'jpeg' => IMAGETYPE_JPEG,
					'png'  => IMAGETYPE_PNG,
					'gif'  => IMAGETYPE_GIF,
				);
				$info     = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize() emits a warning for any non-image, which is the ordinary refusal path here, not an exceptional one.
				if ( ! is_array( $info ) || ! isset( $info[2] ) || $expected[ $ext ] !== $info[2] ) {
					return $mismatch;
				}
				return true;

			case 'pdf':
				return 0 === strpos( $head, '%PDF-' ) ? true : $mismatch;

			case 'docx':
				// A .docx is a zip. PK\x03\x04 is the local file header.
				return 0 === strpos( $head, "PK\x03\x04" ) ? true : $mismatch;

			case 'ged':
			case 'txt':
				// Text files: reject anything carrying a null byte in the
				// opening block, which marks it as binary whatever it claims.
				return false === strpos( $head, "\0" ) ? true : $mismatch;

			default:
				// An extension reaching here is one the allow-list admitted but
				// this function has no test for. Refuse rather than assume:
				// adding a type to allowed_types() must mean adding its check.
				return $mismatch;
		}
	}

	/**
	 * Best available reading of what a file really is.
	 *
	 * @since  0.2.0
	 * @param  string $path     Temporary path.
	 * @param  string $original Original filename.
	 * @return string The MIME type, or '' when it could not be determined.
	 */
	protected static function detect_mime( $path, $original ) {
		$checked = wp_check_filetype_and_ext( $path, $original );
		if ( ! empty( $checked['type'] ) ) {
			return (string) $checked['type'];
		}

		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$type = finfo_file( $finfo, $path );
				// finfo_close() is deprecated from PHP 8.5 and the handle is
				// released when it goes out of scope, so it is not called.
				if ( $type ) {
					return (string) $type;
				}
			}
		}

		// Returning '' means UNKNOWN, not "fine". The caller treats an unknown
		// type as unverified rather than as a match.
		return '';
	}

	/**
	 * A readable message for a PHP upload error code.
	 *
	 * @since  0.2.0
	 * @param  int $code The UPLOAD_ERR_* code.
	 * @return string
	 */
	protected static function upload_error_message( $code ) {
		switch ( $code ) {
			case UPLOAD_ERR_INI_SIZE:
			case UPLOAD_ERR_FORM_SIZE:
				return sprintf(
					/* translators: %s: formatted file size. */
					__( 'That file is larger than the %s limit.', 'ap-casework-manager' ),
					size_format( self::max_size() )
				);
			case UPLOAD_ERR_PARTIAL:
				return __( 'That file only uploaded partly. Please try again.', 'ap-casework-manager' );
			case UPLOAD_ERR_NO_TMP_DIR:
			case UPLOAD_ERR_CANT_WRITE:
				return __( 'The server could not save that file. Please tell your researcher.', 'ap-casework-manager' );
			default:
				return __( 'That file could not be uploaded.', 'ap-casework-manager' );
		}
	}

	/**
	 * Fetch one file row.
	 *
	 * @since  0.2.0
	 * @param  int $file_id File row ID.
	 * @return array|null
	 */
	public static function get( $file_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', APCWM_DB::files(), absint( $file_id ) ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Every file on an engagement, optionally of one kind.
	 *
	 * @since  0.2.0
	 * @param  int    $engagement_id Engagement ID.
	 * @param  string $kind          Optional kind filter.
	 * @return array[]
	 */
	public static function for_engagement( $engagement_id, $kind = '' ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE engagement_id = %d AND ( %d = 0 OR kind = %s ) ORDER BY id DESC',
				APCWM_DB::files(),
				absint( $engagement_id ),
				'' === $kind ? 0 : 1,
				(string) $kind
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The absolute path of a stored file.
	 *
	 * @since  0.2.0
	 * @param  array $row File row.
	 * @return string|WP_Error
	 */
	public static function path( $row ) {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'apcwm_uploads_unavailable', $uploads['error'] );
		}

		$base = trailingslashit( $uploads['basedir'] ) . self::UPLOAD_SUBDIR . '/';
		$path = $base . ltrim( (string) $row['stored_path'], '/' );

		// The stored path comes from our own insert, but this is the function
		// that turns a database value into a filesystem read, so it is where a
		// traversal would land if a row were ever tampered with.
		$real     = realpath( $path );
		$realbase = realpath( $base );
		if ( ! $real || ! $realbase || 0 !== strpos( $real, $realbase ) ) {
			return new WP_Error(
				'apcwm_file_missing',
				__( 'That file is no longer on the server.', 'ap-casework-manager' )
			);
		}

		return $real;
	}

	/**
	 * Stream a file to an authorised requester.
	 *
	 * Authorisation is checked HERE, immediately before the read, rather than
	 * being assumed from how the caller was reached.
	 *
	 * @since  0.2.0
	 * @param  int   $file_id   File row ID.
	 * @param  array $token_row Token row when the requester is a client, or
	 *                          an empty array for a practitioner.
	 * @return void|WP_Error Exits on success.
	 */
	public static function stream( $file_id, $token_row = array() ) {
		$row = self::get( $file_id );
		if ( ! $row ) {
			return new WP_Error( 'apcwm_file_not_found', __( 'That file was not found.', 'ap-casework-manager' ) );
		}

		if ( ! self::can_access( $row, $token_row ) ) {
			return new WP_Error( 'apcwm_file_denied', __( 'That file is not available to you.', 'ap-casework-manager' ) );
		}

		$path = self::path( $row );
		if ( is_wp_error( $path ) ) {
			return $path;
		}

		/**
		 * Filters whether a file that has passed every access check is sent.
		 *
		 * The last word before the bytes leave, and asked only here - after the
		 * access decision - so a listener keeping a record of what was fetched
		 * never counts a refused request. A listener that cannot write its
		 * record returns false, and the file is not sent unrecorded.
		 *
		 * @since 0.8.0
		 * @param bool  $send      True to send the file.
		 * @param array $row       The file row.
		 * @param array $token_row The verified token row, or empty for a
		 *                         practitioner.
		 */
		if ( ! apply_filters( 'apcwm_serve_file', true, $row, $token_row ) ) {
			return new WP_Error( 'apcwm_file_unavailable', __( 'That file cannot be sent just now. Please try again later.', 'ap-casework-manager' ) );
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Content-Type: ' . ( $row['mime'] ? $row['mime'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( $row['original_name'] ) . '"' );
		header( 'Content-Length: ' . (int) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming an authorised download; WP_Filesystem would read the whole file into memory.
		readfile( $path );
		exit;
	}

	/**
	 * Decide whether a requester may fetch a file.
	 *
	 * Split out of stream() DELIBERATELY, for the same reason validate_upload()
	 * is split out of store(): stream() ends the request once it starts sending,
	 * so a test that drove it could only ever observe the refusals. With the
	 * decision on its own, the "allowed" answers can be asserted as well - and
	 * an access rule that is only ever tested for saying no has not been
	 * tested.
	 *
	 * @since  0.5.0
	 * @param  array $row       The file row.
	 * @param  array $token_row Token row for a client, or empty for a practitioner.
	 * @return bool
	 */
	public static function can_access( $row, $token_row = array() ) {
		if ( ! is_array( $row ) ) {
			return false;
		}

		$allowed = false;

		if ( current_user_can( APCWM_Admin::CAP ) ) {
			$allowed = true;
		} elseif ( ! empty( $token_row ) && (int) $token_row['engagement_id'] === (int) $row['engagement_id'] ) {
			// A link reaches only its own engagement's files, and then only
			// what a rule registered below allows. FAIL CLOSED: with no rule,
			// no link reaches any file. The alternative - files visible by
			// default - would make the next feature that stores a
			// practitioner-only file leak it the day it shipped.

			/**
			 * Filters whether a verified client link may fetch a file on its
			 * own engagement.
			 *
			 * @since 0.5.0
			 * @param bool  $allowed   False unless a rule allows it.
			 * @param array $row       The file row.
			 * @param array $token_row The verified token row.
			 */
			$allowed = (bool) apply_filters( 'apcwm_client_can_access_file', false, $row, $token_row );
		}

		return $allowed;
	}

	/**
	 * Delete a file and its row.
	 *
	 * @since  0.2.0
	 * @param  int $file_id File row ID.
	 * @return true|WP_Error
	 */
	public static function delete( $file_id ) {
		global $wpdb;

		$row = self::get( $file_id );
		if ( ! $row ) {
			return new WP_Error( 'apcwm_file_not_found', __( 'That file was not found.', 'ap-casework-manager' ) );
		}

		$path = self::path( $row );
		if ( ! is_wp_error( $path ) ) {
			wp_delete_file( $path );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; no cache layer applies.
		$wpdb->delete( APCWM_DB::files(), array( 'id' => absint( $file_id ) ), array( '%d' ) );

		return true;
	}
}
