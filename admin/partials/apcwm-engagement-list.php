<?php
/**
 * Engagement list and "new engagement" form.
 *
 * @package APCWM_Casework_Manager
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
$apcwm_filter      = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
$apcwm_statuses    = APCWM_Engagement::statuses();
$apcwm_engagements = APCWM_Engagement::all( array( 'status' => $apcwm_filter ) );
$apcwm_clients     = APCWM_Clients::all( array( 'status' => APCWM_Clients::STATUS_ACTIVE ) );

/**
 * Filters the extra columns in an engagement table, shown after the stage.
 *
 * @since 0.5.0
 * @param array<string,string> $columns Key => heading.
 * @param string               $context 'list' or 'dashboard'.
 */
$apcwm_columns = (array) apply_filters( 'apcwm_engagement_list_columns', array(), 'list' );
?>
<div class="wrap apcwm-wrap">
	<h1><?php esc_html_e( 'Engagements', 'ap-casework-manager' ); ?></h1>

	<ul class="subsubsub">
		<li>
			<a href="<?php echo esc_url( APCWM_Admin::url( '-engagements' ) ); ?>" class="<?php echo '' === $apcwm_filter ? 'current' : ''; ?>">
				<?php esc_html_e( 'All', 'ap-casework-manager' ); ?>
			</a>
		</li>
		<?php foreach ( $apcwm_statuses as $apcwm_status => $apcwm_label ) : ?>
			<li>
				|
				<a href="<?php echo esc_url( APCWM_Admin::url( '-engagements', array( 'status' => $apcwm_status ) ) ); ?>" class="<?php echo $apcwm_filter === $apcwm_status ? 'current' : ''; ?>">
					<?php echo esc_html( $apcwm_label ); ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Engagement', 'ap-casework-manager' ); ?></th>
				<th><?php esc_html_e( 'Client', 'ap-casework-manager' ); ?></th>
				<th><?php esc_html_e( 'Stage', 'ap-casework-manager' ); ?></th>
				<?php foreach ( $apcwm_columns as $apcwm_heading ) : ?>
					<th><?php echo esc_html( $apcwm_heading ); ?></th>
				<?php endforeach; ?>
				<th><?php esc_html_e( 'Updated', 'ap-casework-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $apcwm_engagements ) : ?>
				<tr><td colspan="<?php echo esc_attr( 4 + count( $apcwm_columns ) ); ?>"><?php esc_html_e( 'No engagements match.', 'ap-casework-manager' ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $apcwm_engagements as $apcwm_row ) : ?>
				<tr>
					<td>
						<a href="<?php echo esc_url( APCWM_Admin::url( '-engagements', array( 'engagement' => (int) $apcwm_row['id'] ) ) ); ?>">
							<strong><?php echo esc_html( $apcwm_row['title'] ); ?></strong>
						</a>
					</td>
					<td><?php echo esc_html( $apcwm_row['client_name'] ? $apcwm_row['client_name'] : __( '(client removed)', 'ap-casework-manager' ) ); ?></td>
					<td><?php echo esc_html( APCWM_Engagement::status_label( $apcwm_row['status'] ) ); ?></td>
					<?php foreach ( array_keys( $apcwm_columns ) as $apcwm_column ) : ?>
						<td>
							<?php
							/**
							 * Prints the content of one extra column's cell.
							 *
							 * @since 0.5.0
							 * @param string $column  Column key.
							 * @param array  $row     The engagement row.
							 * @param string $context 'list' or 'dashboard'.
							 */
							do_action( 'apcwm_engagement_list_cell', $apcwm_column, $apcwm_row, 'list' );
							?>
						</td>
					<?php endforeach; ?>
					<td><?php echo esc_html( $apcwm_row['updated_at'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<h2><?php esc_html_e( 'New engagement', 'ap-casework-manager' ); ?></h2>

	<?php if ( ! $apcwm_clients ) : ?>
		<p>
			<?php esc_html_e( 'Add a client first - every engagement belongs to one.', 'ap-casework-manager' ); ?>
			<a href="<?php echo esc_url( APCWM_Admin::url( '-clients' ) ); ?>"><?php esc_html_e( 'Add a client', 'ap-casework-manager' ); ?></a>
		</p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'apcwm_save_engagement' ); ?>
			<input type="hidden" name="action" value="apcwm_save_engagement" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="apcwm-client"><?php esc_html_e( 'Client', 'ap-casework-manager' ); ?></label></th>
					<td>
						<select name="client_id" id="apcwm-client" required>
							<?php foreach ( $apcwm_clients as $apcwm_client ) : ?>
								<option value="<?php echo esc_attr( (int) $apcwm_client['id'] ); ?>">
									<?php echo esc_html( $apcwm_client['display_name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="apcwm-title"><?php esc_html_e( 'Title', 'ap-casework-manager' ); ?></label></th>
					<td>
						<input type="text" name="title" id="apcwm-title" class="regular-text" required />
						<p class="description"><?php esc_html_e( 'For example: Gray line, Yorkshire, pre-1837.', 'ap-casework-manager' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="apcwm-question"><?php esc_html_e( 'Research question', 'ap-casework-manager' ); ?></label></th>
					<td>
						<textarea name="research_question" id="apcwm-question" rows="3" class="large-text"></textarea>
						<p class="description"><?php esc_html_e( 'One focused question. You can refine it during scoping.', 'ap-casework-manager' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Create engagement', 'ap-casework-manager' ) ); ?>
		</form>
	<?php endif; ?>
</div>
