<?php
/**
 * Engagement detail: the tabbed shell.
 *
 * This screen renders the Overview and Intake tabs. Further tabs are
 * registered on apcwm_engagement_tabs and rendered by the
 * apcwm_render_engagement_tab action.
 *
 * @package APCWM_Casework_Manager
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_id         = isset( $apcwm_view_args['engagement_id'] ) ? absint( $apcwm_view_args['engagement_id'] ) : 0;
$apcwm_engagement = APCWM_Engagement::get( $apcwm_id );

if ( ! $apcwm_engagement ) {
	printf(
		'<div class="wrap"><div class="notice notice-error"><p>%s</p></div></div>',
		esc_html__( 'That engagement no longer exists.', 'ap-casework-manager' )
	);
	return;
}

$apcwm_client = APCWM_Clients::get( (int) $apcwm_engagement['client_id'] );
$apcwm_status = (string) $apcwm_engagement['status'];

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab routing.
$apcwm_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';

/**
 * Filters the tabs on an engagement's screen.
 *
 * @since 0.5.0
 * @param array<string,string> $tabs       Key => label, in display order.
 * @param array                $engagement The engagement row.
 */
$apcwm_tabs = (array) apply_filters(
	'apcwm_engagement_tabs',
	array(
		'overview' => __( 'Overview', 'ap-casework-manager' ),
		'intake'   => __( 'Intake', 'ap-casework-manager' ),
	),
	$apcwm_engagement
);

if ( ! isset( $apcwm_tabs[ $apcwm_tab ] ) ) {
	$apcwm_tab = 'overview';
}
?>
<div class="wrap apcwm-wrap">
	<h1>
		<?php echo esc_html( $apcwm_engagement['title'] ); ?>
		<span class="apcwm-status-pill"><?php echo esc_html( APCWM_Engagement::status_label( $apcwm_status ) ); ?></span>
	</h1>

	<p class="apcwm-subtitle">
		<?php if ( $apcwm_client ) : ?>
			<a href="<?php echo esc_url( APCWM_Admin::url( '-clients', array( 'client' => (int) $apcwm_client['id'] ) ) ); ?>">
				<?php echo esc_html( $apcwm_client['display_name'] ); ?>
			</a>
		<?php else : ?>
			<?php esc_html_e( '(client removed)', 'ap-casework-manager' ); ?>
		<?php endif; ?>
		<?php
		/**
		 * Fires at the end of the line under an engagement's title.
		 *
		 * @since 0.5.0
		 * @param array $engagement The engagement row.
		 */
		do_action( 'apcwm_engagement_subtitle', $apcwm_engagement );
		?>
	</p>

	<nav class="nav-tab-wrapper">
		<?php
		foreach ( $apcwm_tabs as $apcwm_key => $apcwm_meta ) :
			$apcwm_tab_url = APCWM_Admin::url(
				'-engagements',
				array(
					'engagement' => $apcwm_id,
					'tab'        => $apcwm_key,
				)
			);
			?>
			<a href="<?php echo esc_url( $apcwm_tab_url ); ?>"
				class="nav-tab <?php echo $apcwm_tab === $apcwm_key ? 'nav-tab-active' : ''; ?>">
				<?php echo esc_html( $apcwm_meta ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div class="apcwm-tab-panel">
	<?php if ( 'intake' === $apcwm_tab ) : ?>
		<?php require APCWM_PATH . 'admin/partials/apcwm-tab-intake.php'; ?>

	<?php elseif ( 'overview' !== $apcwm_tab ) : ?>
		<?php
		/**
		 * Renders an engagement tab registered on apcwm_engagement_tabs.
		 *
		 * @since 0.5.0
		 * @param string $tab        Tab key.
		 * @param array  $engagement The engagement row.
		 */
		do_action( 'apcwm_render_engagement_tab', $apcwm_tab, $apcwm_engagement );
		?>

	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'apcwm_save_engagement' ); ?>
			<input type="hidden" name="action" value="apcwm_save_engagement" />
			<input type="hidden" name="engagement_id" value="<?php echo esc_attr( $apcwm_id ); ?>" />
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="apcwm-title"><?php esc_html_e( 'Title', 'ap-casework-manager' ); ?></label></th>
					<td><input type="text" name="title" id="apcwm-title" class="regular-text" value="<?php echo esc_attr( $apcwm_engagement['title'] ); ?>" required /></td>
				</tr>
				<tr>
					<th scope="row"><label for="apcwm-question"><?php esc_html_e( 'Research question', 'ap-casework-manager' ); ?></label></th>
					<td><textarea name="research_question" id="apcwm-question" rows="3" class="large-text"><?php echo esc_textarea( (string) $apcwm_engagement['research_question'] ); ?></textarea></td>
				</tr>
			</table>
			<?php submit_button( __( 'Save engagement', 'ap-casework-manager' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Move this engagement on', 'ap-casework-manager' ); ?></h2>
		<?php
		$apcwm_next = APCWM_Engagement::allowed_transitions( $apcwm_status );
		if ( ! $apcwm_next ) :
			?>
			<p><?php esc_html_e( 'This engagement is closed. Nothing further happens to it.', 'ap-casework-manager' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'apcwm_transition' ); ?>
				<input type="hidden" name="action" value="apcwm_transition" />
				<input type="hidden" name="engagement_id" value="<?php echo esc_attr( $apcwm_id ); ?>" />
				<p>
					<select name="to">
						<?php foreach ( $apcwm_next as $apcwm_to ) : ?>
							<option value="<?php echo esc_attr( $apcwm_to ); ?>"><?php echo esc_html( APCWM_Engagement::status_label( $apcwm_to ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<input type="text" name="note" class="regular-text" placeholder="<?php esc_attr_e( 'Note for your records (optional)', 'ap-casework-manager' ); ?>" />
				</p>
				<?php
				/**
				 * Fires inside the status form, before its button.
				 *
				 * @since 0.5.0
				 * @param array $engagement The engagement row.
				 */
				do_action( 'apcwm_transition_form_fields', $apcwm_engagement );
				?>
				<?php submit_button( __( 'Update status', 'ap-casework-manager' ), 'secondary' ); ?>
			</form>
		<?php endif; ?>

		<h2><?php esc_html_e( 'History', 'ap-casework-manager' ); ?></h2>
		<?php $apcwm_trail = APCWM_Engagement::audit_trail( $apcwm_id ); ?>
		<?php if ( ! $apcwm_trail ) : ?>
			<p><?php esc_html_e( 'Nothing yet. Every status change is recorded here.', 'ap-casework-manager' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'When', 'ap-casework-manager' ); ?></th>
						<th><?php esc_html_e( 'Change', 'ap-casework-manager' ); ?></th>
						<th><?php esc_html_e( 'By', 'ap-casework-manager' ); ?></th>
						<th><?php esc_html_e( 'Note', 'ap-casework-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $apcwm_trail as $apcwm_entry ) :
						$apcwm_user = (int) $apcwm_entry['actor_user_id'] ? get_userdata( (int) $apcwm_entry['actor_user_id'] ) : null;
						?>
						<tr>
							<td><?php echo esc_html( $apcwm_entry['created_at'] ); ?></td>
							<td>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: previous status, 2: new status. */
										__( '%1$s to %2$s', 'ap-casework-manager' ),
										APCWM_Engagement::status_label( $apcwm_entry['from_status'] ),
										APCWM_Engagement::status_label( $apcwm_entry['to_status'] )
									)
								);
								?>
							</td>
							<td>
								<?php
								if ( $apcwm_user ) {
									echo esc_html( $apcwm_user->display_name );
								} elseif ( 'system' === $apcwm_entry['actor_context'] ) {
									esc_html_e( 'Automatically', 'ap-casework-manager' );
								} else {
									esc_html_e( 'Client page', 'ap-casework-manager' );
								}
								?>
							</td>
							<td><?php echo esc_html( (string) $apcwm_entry['note'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php if ( APCWM_Engagement::STATUS_CLOSED === $apcwm_status ) : ?>
			<h2><?php esc_html_e( 'Keeping records', 'ap-casework-manager' ); ?></h2>
			<?php $apcwm_deletable = APCWM_Privacy::deletable( $apcwm_engagement ); ?>
			<?php if ( is_wp_error( $apcwm_deletable ) ) : ?>
				<p><?php echo esc_html( $apcwm_deletable->get_error_message() ); ?></p>
			<?php else : ?>
				<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: date. */
							__( 'Its retention period ended on %s. If you no longer need it, delete it permanently: every record of it, all its files, and the client record too if they have no other engagement. Nothing is ever deleted automatically.', 'ap-casework-manager' ),
							$apcwm_engagement['retention_until']
						)
					);
					?>
				</p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'apcwm_delete_engagement' ); ?>
					<input type="hidden" name="action" value="apcwm_delete_engagement" />
					<input type="hidden" name="engagement_id" value="<?php echo esc_attr( $apcwm_id ); ?>" />
					<p>
						<label>
							<input type="checkbox" name="confirm" value="1" required />
							<?php esc_html_e( 'I understand this deletes everything about this engagement and cannot be undone', 'ap-casework-manager' ); ?>
						</label>
					</p>
					<?php submit_button( __( 'Delete permanently', 'ap-casework-manager' ), 'delete', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
	</div>
</div>
