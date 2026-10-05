<?php
/**
 * Clients list, detail and the "new client" form.
 *
 * @package APCWM_Casework_Manager
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_client_id = isset( $apcwm_view_args['client_id'] ) ? absint( $apcwm_view_args['client_id'] ) : 0;
$apcwm_client    = $apcwm_client_id ? APCWM_Clients::get( $apcwm_client_id ) : null;
?>
<div class="wrap apcwm-wrap">
	<h1><?php esc_html_e( 'Clients', 'ap-casework-manager' ); ?></h1>

	<?php if ( $apcwm_client ) : ?>
		<h2><?php echo esc_html( $apcwm_client['display_name'] ); ?></h2>
		<p><a href="<?php echo esc_url( APCWM_Admin::url( '-clients' ) ); ?>">&larr; <?php esc_html_e( 'All clients', 'ap-casework-manager' ); ?></a></p>

		<?php if ( APCWM_Clients::STATUS_ANONYMISED === $apcwm_client['status'] ) : ?>
			<div class="notice notice-warning inline">
				<p><?php esc_html_e( 'This client has been anonymised. Their personal details were removed; the engagement record was kept for your business records.', 'ap-casework-manager' ); ?></p>
			</div>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apcwm_save_client' ); ?>
				<input type="hidden" name="action" value="apcwm_save_client" />
				<input type="hidden" name="client_id" value="<?php echo esc_attr( $apcwm_client_id ); ?>" />
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="apcwm-name"><?php esc_html_e( 'Name', 'ap-casework-manager' ); ?></label></th>
						<td><input type="text" name="display_name" id="apcwm-name" class="regular-text" value="<?php echo esc_attr( $apcwm_client['display_name'] ); ?>" required /></td>
					</tr>
					<tr>
						<th scope="row"><label for="apcwm-email"><?php esc_html_e( 'Email', 'ap-casework-manager' ); ?></label></th>
						<td><input type="email" name="email" id="apcwm-email" class="regular-text" value="<?php echo esc_attr( $apcwm_client['email'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="apcwm-phone"><?php esc_html_e( 'Phone', 'ap-casework-manager' ); ?></label></th>
						<td><input type="text" name="phone" id="apcwm-phone" class="regular-text" value="<?php echo esc_attr( (string) $apcwm_client['phone'] ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><label for="apcwm-address"><?php esc_html_e( 'Postal address', 'ap-casework-manager' ); ?></label></th>
						<td><textarea name="postal_address" id="apcwm-address" rows="3" class="large-text"><?php echo esc_textarea( (string) $apcwm_client['postal_address'] ); ?></textarea></td>
					</tr>
					<tr>
						<th scope="row"><label for="apcwm-notes"><?php esc_html_e( 'Private notes', 'ap-casework-manager' ); ?></label></th>
						<td>
							<textarea name="notes" id="apcwm-notes" rows="4" class="large-text"><?php echo esc_textarea( (string) $apcwm_client['notes'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Only you see these. They never appear on the client page.', 'ap-casework-manager' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Consent', 'ap-casework-manager' ); ?></th>
						<td>
							<?php if ( ! empty( $apcwm_client['consent_captured_at'] ) ) : ?>
								<?php
								printf(
									/* translators: %s: date and time. */
									esc_html__( 'Captured at intake on %s.', 'ap-casework-manager' ),
									esc_html( $apcwm_client['consent_captured_at'] )
								);
								?>
							<?php else : ?>
								<?php esc_html_e( 'Not recorded yet. It is recorded when the client sends their intake form.', 'ap-casework-manager' ); ?>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save client', 'ap-casework-manager' ) ); ?>
			</form>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Engagements', 'ap-casework-manager' ); ?></h3>
		<?php $apcwm_their_work = APCWM_Engagement::all( array( 'client_id' => $apcwm_client_id ) ); ?>
		<?php if ( ! $apcwm_their_work ) : ?>
			<p><?php esc_html_e( 'None yet.', 'ap-casework-manager' ); ?></p>
		<?php else : ?>
			<ul class="ul-disc">
				<?php foreach ( $apcwm_their_work as $apcwm_row ) : ?>
					<li>
						<a href="<?php echo esc_url( APCWM_Admin::url( '-engagements', array( 'engagement' => (int) $apcwm_row['id'] ) ) ); ?>">
							<?php echo esc_html( $apcwm_row['title'] ); ?>
						</a>
						&mdash; <?php echo esc_html( APCWM_Engagement::status_label( $apcwm_row['status'] ) ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Their data', 'ap-casework-manager' ); ?></h3>
		<?php
		$apcwm_export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'apcwm_export_client',
					'client' => $apcwm_client_id,
				),
				admin_url( 'admin-post.php' )
			),
			'apcwm_export_client_' . $apcwm_client_id
		);
		?>
		<p><a class="button" href="<?php echo esc_url( $apcwm_export_url ); ?>"><?php esc_html_e( 'Download everything held about this client', 'ap-casework-manager' ); ?></a></p>
		<p class="description"><?php esc_html_e( 'One file with every record about them and their engagements, to send them if they ask for a copy. Files are listed in it, not included - send any they ask for. To handle a request by email address, use Tools > Export Personal Data and Erase Personal Data: this plugin takes part in both.', 'ap-casework-manager' ); ?></p>

		<?php if ( APCWM_Clients::STATUS_ANONYMISED !== $apcwm_client['status'] ) : ?>
			<h4><?php esc_html_e( 'Anonymise this client', 'ap-casework-manager' ); ?></h4>
			<p><?php esc_html_e( 'Removes their name, contact details and your notes about them, the contact answers on their intake forms, the files they uploaded, and the notes of who each link was given to - and stops every link. The record of the work is kept: what was found and written, the files you made, the hours and the payments. This cannot be undone.', 'ap-casework-manager' ); ?></p>
			<?php $apcwm_open = APCWM_Clients::open_work( $apcwm_client_id ); ?>
			<?php if ( $apcwm_open ) : ?>
				<div class="notice notice-info inline">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: engagement titles. */
								__( 'Close their open work first: %s.', 'ap-casework-manager' ),
								'"' . implode( '", "', wp_list_pluck( $apcwm_open, 'title' ) ) . '"'
							)
						);
						?>
					</p>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'apcwm_anonymise_client' ); ?>
					<input type="hidden" name="action" value="apcwm_anonymise_client" />
					<input type="hidden" name="client_id" value="<?php echo esc_attr( $apcwm_client_id ); ?>" />
					<p>
						<label>
							<input type="checkbox" name="confirm" value="1" required />
							<?php esc_html_e( 'I understand this cannot be undone', 'ap-casework-manager' ); ?>
						</label>
					</p>
					<?php submit_button( __( 'Anonymise this client', 'ap-casework-manager' ), 'delete', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	<?php else : ?>
		<?php $apcwm_clients = APCWM_Clients::all(); ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Name', 'ap-casework-manager' ); ?></th>
					<th><?php esc_html_e( 'Email', 'ap-casework-manager' ); ?></th>
					<th><?php esc_html_e( 'Engagements', 'ap-casework-manager' ); ?></th>
					<th><?php esc_html_e( 'Status', 'ap-casework-manager' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $apcwm_clients ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No clients yet.', 'ap-casework-manager' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $apcwm_clients as $apcwm_row ) : ?>
					<tr>
						<td>
							<a href="<?php echo esc_url( APCWM_Admin::url( '-clients', array( 'client' => (int) $apcwm_row['id'] ) ) ); ?>">
								<strong><?php echo esc_html( $apcwm_row['display_name'] ); ?></strong>
							</a>
						</td>
						<td><?php echo esc_html( $apcwm_row['email'] ); ?></td>
						<td><?php echo esc_html( number_format_i18n( (int) $apcwm_row['engagement_count'] ) ); ?></td>
						<td><?php echo esc_html( APCWM_Clients::status_label( $apcwm_row['status'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h2><?php esc_html_e( 'New client', 'ap-casework-manager' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'apcwm_save_client' ); ?>
			<input type="hidden" name="action" value="apcwm_save_client" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="apcwm-new-name"><?php esc_html_e( 'Name', 'ap-casework-manager' ); ?></label></th>
					<td><input type="text" name="display_name" id="apcwm-new-name" class="regular-text" required /></td>
				</tr>
				<tr>
					<th scope="row"><label for="apcwm-new-email"><?php esc_html_e( 'Email', 'ap-casework-manager' ); ?></label></th>
					<td><input type="email" name="email" id="apcwm-new-email" class="regular-text" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="apcwm-new-phone"><?php esc_html_e( 'Phone', 'ap-casework-manager' ); ?></label></th>
					<td><input type="text" name="phone" id="apcwm-new-phone" class="regular-text" /></td>
				</tr>
			</table>
			<?php submit_button( __( 'Add client', 'ap-casework-manager' ) ); ?>
		</form>
	<?php endif; ?>
</div>
