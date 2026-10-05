<?php
/**
 * Engagement detail: the Intake tab.
 *
 * Two jobs: manage the link the client is sent, and read what they answered.
 *
 * There is no separate "fill it in for them" form. The spec asks for the
 * practitioner to be able to complete the intake during a call, and the way to
 * do that is to open the same link the client would use - one form, one
 * renderer, no chance of the two drifting apart.
 *
 * @package APCWM_Casework_Manager
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_intake_row = APCWM_Intake::get( $apcwm_id );
$apcwm_responses  = APCWM_Intake::responses( $apcwm_id );
$apcwm_links      = APCWM_Tokens::for_engagement( $apcwm_id, APCWM_Tokens::SCOPE_INTAKE );
$apcwm_new_link   = get_transient( 'apcwm_new_token_' . get_current_user_id() );
$apcwm_uploads    = APCWM_Files::for_engagement( $apcwm_id, 'intake_upload' );

if ( $apcwm_new_link ) {
	delete_transient( 'apcwm_new_token_' . get_current_user_id() );
}
?>

<?php if ( $apcwm_new_link ) : ?>
	<div class="notice notice-success">
		<p><strong><?php esc_html_e( 'Here is the link to send your client.', 'ap-casework-manager' ); ?></strong></p>
		<p>
			<input
				type="text"
				class="large-text code"
				readonly="readonly"
				onfocus="this.select();"
				value="<?php echo esc_attr( $apcwm_new_link ); ?>" />
		</p>
		<p class="description">
			<?php esc_html_e( 'Copy it now. For your client\'s security it is stored scrambled, so this is the only time it can be shown - if you lose it, create another.', 'ap-casework-manager' ); ?>
		</p>
	</div>
<?php endif; ?>

<h2><?php esc_html_e( 'The intake form', 'ap-casework-manager' ); ?></h2>

<?php if ( $apcwm_intake_row && ! empty( $apcwm_intake_row['submitted_at'] ) ) : ?>

	<p>
		<?php
		printf(
			/* translators: %s: date and time. */
			esc_html__( 'Completed by the client on %s.', 'ap-casework-manager' ),
			esc_html( $apcwm_intake_row['submitted_at'] )
		);
		?>
	</p>

	<?php foreach ( APCWM_Intake::schema() as $apcwm_section ) : ?>
		<h3><?php echo esc_html( $apcwm_section['title'] ); ?></h3>
		<table class="widefat striped apcwm-intake-answers">
			<tbody>
			<?php foreach ( $apcwm_section['fields'] as $apcwm_field ) : ?>

				<?php if ( 'subjects' === $apcwm_field['type'] ) : ?>
					<?php
					$apcwm_people = isset( $apcwm_responses[ $apcwm_field['key'] ] ) && is_array( $apcwm_responses[ $apcwm_field['key'] ] )
						? $apcwm_responses[ $apcwm_field['key'] ]
						: array();
					?>
					<?php if ( ! $apcwm_people ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $apcwm_field['label'] ); ?></th>
							<td><em><?php esc_html_e( 'None given', 'ap-casework-manager' ); ?></em></td>
						</tr>
					<?php endif; ?>
					<?php foreach ( $apcwm_people as $apcwm_n => $apcwm_person ) : ?>
						<tr>
							<th scope="row">
								<?php
								printf(
									/* translators: %d: person number. */
									esc_html__( 'Person %d', 'ap-casework-manager' ),
									(int) $apcwm_n + 1
								);
								?>
							</th>
							<td>
								<?php foreach ( $apcwm_field['blocks'] as $apcwm_sub ) : ?>
									<?php
									$apcwm_v = isset( $apcwm_person[ $apcwm_sub['key'] ] ) ? trim( (string) $apcwm_person[ $apcwm_sub['key'] ] ) : '';
									if ( '' === $apcwm_v ) {
										continue;
									}
									?>
									<div>
										<strong><?php echo esc_html( $apcwm_sub['label'] ); ?>:</strong>
										<?php echo esc_html( $apcwm_v ); ?>
									</div>
								<?php endforeach; ?>
							</td>
						</tr>
					<?php endforeach; ?>

				<?php elseif ( 'uploads' === $apcwm_field['type'] ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $apcwm_field['label'] ); ?></th>
						<td>
							<?php if ( ! $apcwm_uploads ) : ?>
								<em><?php esc_html_e( 'Nothing uploaded', 'ap-casework-manager' ); ?></em>
							<?php else : ?>
								<ul class="ul-disc">
									<?php foreach ( $apcwm_uploads as $apcwm_file ) : ?>
										<li>
											<a href="<?php echo esc_url( APCWM_Admin::file_url( (int) $apcwm_file['id'] ) ); ?>">
												<?php echo esc_html( $apcwm_file['original_name'] ); ?>
											</a>
											<span class="description">
												(<?php echo esc_html( size_format( (int) $apcwm_file['size_bytes'] ) ); ?>,
												<?php echo esc_html( $apcwm_file['created_at'] ); ?>)
											</span>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</td>
					</tr>

				<?php else : ?>
					<?php
					$apcwm_v = isset( $apcwm_responses[ $apcwm_field['key'] ] ) ? $apcwm_responses[ $apcwm_field['key'] ] : '';
					$apcwm_d = APCWM_Intake::display_value( $apcwm_field, $apcwm_v );
					?>
					<tr>
						<th scope="row"><?php echo esc_html( $apcwm_field['label'] ); ?></th>
						<td>
							<?php if ( '' === trim( (string) $apcwm_d ) ) : ?>
								<em><?php esc_html_e( 'Not answered', 'ap-casework-manager' ); ?></em>
							<?php else : ?>
								<?php echo nl2br( esc_html( $apcwm_d ) ); ?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endif; ?>

			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>

<?php elseif ( $apcwm_intake_row ) : ?>
	<p>
		<?php
		printf(
			/* translators: %s: date and time. */
			esc_html__( 'The client has started the form but not sent it. Last saved %s.', 'ap-casework-manager' ),
			esc_html( $apcwm_intake_row['updated_at'] )
		);
		?>
	</p>
	<p class="description"><?php esc_html_e( 'Their answers appear here once they send it.', 'ap-casework-manager' ); ?></p>
<?php else : ?>
	<p><?php esc_html_e( 'The client has not started the form yet.', 'ap-casework-manager' ); ?></p>
<?php endif; ?>

<h2><?php esc_html_e( 'Intake links', 'ap-casework-manager' ); ?></h2>

<?php if ( $apcwm_links ) : ?>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Created', 'ap-casework-manager' ); ?></th>
				<th><?php esc_html_e( 'PIN', 'ap-casework-manager' ); ?></th>
				<th><?php esc_html_e( 'Expires', 'ap-casework-manager' ); ?></th>
				<th><?php esc_html_e( 'Last opened', 'ap-casework-manager' ); ?></th>
				<th><?php esc_html_e( 'State', 'ap-casework-manager' ); ?></th>
				<th></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $apcwm_links as $apcwm_link ) : ?>
				<tr>
					<td><?php echo esc_html( $apcwm_link['created_at'] ); ?></td>
					<td><?php echo $apcwm_link['pin_hash'] ? esc_html__( 'Yes', 'ap-casework-manager' ) : esc_html__( 'No', 'ap-casework-manager' ); ?></td>
					<td><?php echo esc_html( $apcwm_link['expires_at'] ? $apcwm_link['expires_at'] : __( 'Never', 'ap-casework-manager' ) ); ?></td>
					<td>
						<?php
						echo esc_html(
							$apcwm_link['last_used_at']
								? $apcwm_link['last_used_at']
								// Never opened is a fact worth stating plainly:
								// it is the difference between "they are
								// ignoring us" and "the email never arrived".
								: __( 'Never opened', 'ap-casework-manager' )
						);
						?>
					</td>
					<td>
						<?php if ( ! empty( $apcwm_link['revoked_at'] ) ) : ?>
							<?php esc_html_e( 'Revoked', 'ap-casework-manager' ); ?>
						<?php elseif ( ! APCWM_Tokens::is_live( $apcwm_link ) ) : ?>
							<?php esc_html_e( 'Expired', 'ap-casework-manager' ); ?>
						<?php else : ?>
							<strong><?php esc_html_e( 'Active', 'ap-casework-manager' ); ?></strong>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( APCWM_Tokens::is_live( $apcwm_link ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<?php wp_nonce_field( 'apcwm_revoke_token' ); ?>
								<input type="hidden" name="action" value="apcwm_revoke_token" />
								<input type="hidden" name="engagement_id" value="<?php echo esc_attr( $apcwm_id ); ?>" />
								<input type="hidden" name="token_id" value="<?php echo esc_attr( (int) $apcwm_link['id'] ); ?>" />
								<button type="submit" class="button button-small"><?php esc_html_e( 'Revoke', 'ap-casework-manager' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php else : ?>
	<p><?php esc_html_e( 'No intake link has been created yet.', 'ap-casework-manager' ); ?></p>
<?php endif; ?>

<?php if ( APCWM_Intake::is_submitted( $apcwm_id ) ) : ?>
	<p class="description"><?php esc_html_e( 'The form has been completed, so there is no need for a new link.', 'ap-casework-manager' ); ?></p>
<?php else : ?>
	<h3><?php esc_html_e( 'Create an intake link', 'ap-casework-manager' ); ?></h3>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'apcwm_issue_token' ); ?>
		<input type="hidden" name="action" value="apcwm_issue_token" />
		<input type="hidden" name="engagement_id" value="<?php echo esc_attr( $apcwm_id ); ?>" />
		<input type="hidden" name="scope" value="<?php echo esc_attr( APCWM_Tokens::SCOPE_INTAKE ); ?>" />
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="apcwm-token-pin"><?php esc_html_e( 'PIN (optional)', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="text" name="pin" id="apcwm-token-pin" size="8" maxlength="6" inputmode="numeric" />
					<p class="description"><?php esc_html_e( '4 to 6 digits. Give it to your client separately from the link - by phone, not in the same email.', 'ap-casework-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="apcwm-token-expiry"><?php esc_html_e( 'Expires after', 'ap-casework-manager' ); ?></label></th>
				<td>
					<input type="number" name="expires_in" id="apcwm-token-expiry" value="30" min="0" max="365" size="4" />
					<?php esc_html_e( 'days (0 for no expiry)', 'ap-casework-manager' ); ?>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Create link', 'ap-casework-manager' ), 'secondary' ); ?>
	</form>
<?php endif; ?>
