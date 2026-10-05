<?php
/**
 * The Settings screen (spec-08 Section 13, screen 5).
 *
 * EVERY FIELD HERE HAS A CONSUMER. Before this screen was written, each option
 * was grepped for to confirm something actually reads it - a settings page full
 * of controls that change nothing is worse than no settings page, because it
 * quietly teaches the practitioner that the plugin ignores them.
 *
 * Sections for features that are not built are not stubbed out here; they
 * arrive with the features that read them, through apcwm_settings_fields.
 *
 * @package APCWM_Casework_Manager
 * @since   0.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap apcwm-wrap">
	<h1><?php esc_html_e( 'Casework Settings', 'ap-casework-manager' ); ?></h1>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'apcwm_save_settings' ); ?>
		<input type="hidden" name="action" value="apcwm_save_settings" />

		<h2><?php esc_html_e( 'How your client pages look', 'ap-casework-manager' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Your client pages do not use your site theme, so that a theme change cannot break a form a client is part-way through. These settings are how you brand them.', 'ap-casework-manager' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="apcwm-brand-name"><?php esc_html_e( 'Practice name', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="text" name="apcwm_brand_name" id="apcwm-brand-name" class="regular-text"
						value="<?php echo esc_attr( get_option( 'apcwm_brand_name', get_bloginfo( 'name' ) ) ); ?>" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="apcwm-brand-logo"><?php esc_html_e( 'Logo', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="url" name="apcwm_brand_logo" id="apcwm-brand-logo" class="large-text"
						value="<?php echo esc_attr( get_option( 'apcwm_brand_logo', '' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Paste the address of an image in your media library. Leave empty to show your practice name as text.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="apcwm-brand-accent"><?php esc_html_e( 'Accent colour', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="color" name="apcwm_brand_accent" id="apcwm-brand-accent"
						value="<?php echo esc_attr( get_option( 'apcwm_brand_accent', '#2c5f5d' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Used for headings and buttons on your client pages.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="apcwm-brand-footer"><?php esc_html_e( 'Footer text', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="text" name="apcwm_brand_footer" id="apcwm-brand-footer" class="large-text"
						value="<?php echo esc_attr( get_option( 'apcwm_brand_footer', '' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'For example your practice name, credentials and contact details.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Intake and notifications', 'ap-casework-manager' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="apcwm-notify-email"><?php esc_html_e( 'Send my notifications to', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="email" name="apcwm_notify_email" id="apcwm-notify-email" class="regular-text"
						value="<?php echo esc_attr( get_option( 'apcwm_notify_email', '' ) ); ?>"
						placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
					<p class="description"><?php esc_html_e( 'Told when a client sends you something through their link. These emails never contain your client\'s answers - only a link to read them here.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="apcwm-consent-text"><?php esc_html_e( 'Consent wording', 'ap-casework-manager' ); ?></label></th>
				<td>
					<textarea name="apcwm_consent_text" id="apcwm-consent-text" rows="4" class="large-text"
						placeholder="<?php echo esc_attr( APCWM_Intake::consent_text() ); ?>"><?php echo esc_textarea( get_option( 'apcwm_consent_text', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Shown beside the consent box on the intake form. Leave empty to use the wording above.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="apcwm-max-upload"><?php esc_html_e( 'Largest upload', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="number" min="1" max="200" name="apcwm_max_upload_mb" id="apcwm-max-upload"
						value="<?php echo esc_attr( (int) round( ( (int) get_option( 'apcwm_max_upload_bytes', 20 * MB_IN_BYTES ) ) / MB_IN_BYTES ) ); ?>" />
					<?php esc_html_e( 'MB', 'ap-casework-manager' ); ?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: the server's own upload limit. */
							esc_html__( 'Your server will not accept more than %s however high you set this, so the lower of the two applies.', 'ap-casework-manager' ),
							esc_html( size_format( wp_max_upload_size() ) )
						);
						?>
					</p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Keeping records', 'ap-casework-manager' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="apcwm-retention"><?php esc_html_e( 'Keep closed engagements for', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="number" min="0" max="50" name="apcwm_retention_years" id="apcwm-retention"
						value="<?php echo esc_attr( (int) get_option( 'apcwm_retention_years', 6 ) ); ?>" />
					<?php esc_html_e( 'years', 'ap-casework-manager' ); ?>
					<p class="description"><?php esc_html_e( 'When you close an engagement this sets a review date. Nothing is ever deleted automatically - the date appears on your dashboard when it arrives, and you can then delete the engagement from its own page if you no longer need it. Six years matches usual practice for financial records.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Client files on the web', 'ap-casework-manager' ); ?></th>
				<td>
					<?php
					$apcwm_protection     = APCWM_Files::protection();
					$apcwm_protection_all = true;
					require APCWM_PATH . 'admin/partials/apcwm-protection-status.php';
					?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'If you delete this plugin', 'ap-casework-manager' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="apcwm_destroy_on_uninstall" value="1" <?php checked( '1', (string) get_option( APCWM_Deactivator::DESTROY_OPTION, '' ) ); ?> />
						<?php esc_html_e( 'Delete every client, engagement and stored file along with it', 'ap-casework-manager' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Left unticked, deleting the plugin removes only its settings: your casework stays in the database and your files stay on the server, so reinstalling brings everything back. Ticked, it is all removed for good and cannot be recovered - export anything you need first.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
		</table>

		<?php
		/**
		 * Fires after the settings sections, inside the form. Fields printed
		 * here are saved on the apcwm_save_settings action.
		 *
		 * @since 0.5.0
		 */
		do_action( 'apcwm_settings_fields' );
		?>

		<?php submit_button( __( 'Save settings', 'ap-casework-manager' ) ); ?>
	</form>
</div>
