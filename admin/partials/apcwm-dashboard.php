<?php
/**
 * Dashboard view.
 *
 * Engagements grouped by state, a strip of counts, and the attention flags a
 * practitioner needs to see first thing (spec-08 Section 13). Further cards and
 * flags are added through apcwm_dashboard_cards and apcwm_dashboard_flags.
 *
 * @package APCWM_Casework_Manager
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_counts      = APCWM_Engagement::counts_by_status();
$apcwm_statuses    = APCWM_Engagement::statuses();
$apcwm_engagements = APCWM_Engagement::all( array( 'limit' => 200 ) );

// Attention flags. Each is a real query, not a placeholder: a flag that never
// fires proves nothing.
$apcwm_flags = array();
foreach ( $apcwm_engagements as $apcwm_row ) {
	// Submitting the intake form moves an enquiry to scoping, so the flag
	// looks for scoping with the form in: an engagement waiting on the
	// practitioner's decision.
	if ( APCWM_Engagement::STATUS_SCOPING === $apcwm_row['status'] && APCWM_Intake::is_submitted( (int) $apcwm_row['id'] ) ) {
		$apcwm_flags[] = array(
			'engagement' => $apcwm_row,
			'key'        => 'intake_waiting',
			'text'       => __( '- the intake form is in and waiting for you.', 'ap-casework-manager' ),
		);
	}
	if ( ! empty( $apcwm_row['retention_until'] ) && $apcwm_row['retention_until'] <= gmdate( 'Y-m-d' ) ) {
		$apcwm_flags[] = array(
			'engagement' => $apcwm_row,
			'key'        => 'retention_due',
			'text'       => sprintf(
				/* translators: %s: retention date. */
				__( '- retention period ended %s. Open it to delete it permanently, unless you still need it.', 'ap-casework-manager' ),
				$apcwm_row['retention_until']
			),
		);
	}
}

/**
 * Filters the "Needs your attention" list.
 *
 * @since 0.5.0
 * @param array[] $flags       Each array( 'engagement' => row, 'key' => string, 'text' => string ).
 * @param array[] $engagements The engagements on the dashboard.
 */
$apcwm_flags = (array) apply_filters( 'apcwm_dashboard_flags', $apcwm_flags, $apcwm_engagements );

/** This filter is documented in admin/partials/apcwm-engagement-list.php */
$apcwm_columns = (array) apply_filters( 'apcwm_engagement_list_columns', array(), 'dashboard' );
?>
<div class="wrap apcwm-wrap">
	<h1><?php esc_html_e( 'Casework Dashboard', 'ap-casework-manager' ); ?></h1>
	<?php
	$apcwm_protection     = APCWM_Files::protection();
	$apcwm_protection_all = false;
	require APCWM_PATH . 'admin/partials/apcwm-protection-status.php';
	?>

	<div class="apcwm-capacity">
		<?php
		/**
		 * Fires at the start of the dashboard's strip of counts.
		 *
		 * @since 0.5.0
		 * @param array[]           $engagements The engagements on the dashboard.
		 * @param array<string,int> $counts      Engagements per status.
		 */
		do_action( 'apcwm_dashboard_cards', $apcwm_engagements, $apcwm_counts );
		?>
		<div class="apcwm-stat">
			<span class="apcwm-stat__value"><?php echo esc_html( number_format_i18n( (int) $apcwm_counts[ APCWM_Engagement::STATUS_ENQUIRY ] ) ); ?></span>
			<span class="apcwm-stat__label"><?php esc_html_e( 'New enquiries', 'ap-casework-manager' ); ?></span>
		</div>
		<div class="apcwm-stat">
			<span class="apcwm-stat__value"><?php echo esc_html( number_format_i18n( (int) $apcwm_counts[ APCWM_Engagement::STATUS_SCOPING ] ) ); ?></span>
			<span class="apcwm-stat__label"><?php esc_html_e( 'In scoping', 'ap-casework-manager' ); ?></span>
		</div>
	</div>

	<?php if ( $apcwm_flags ) : ?>
		<div class="apcwm-flags">
			<h2><?php esc_html_e( 'Needs your attention', 'ap-casework-manager' ); ?></h2>
			<ul>
				<?php foreach ( $apcwm_flags as $apcwm_flag ) : ?>
					<li>
						<a href="<?php echo esc_url( APCWM_Admin::url( '-engagements', array( 'engagement' => (int) $apcwm_flag['engagement']['id'] ) ) ); ?>">
							<?php echo esc_html( $apcwm_flag['engagement']['title'] ); ?>
						</a>
						<?php echo esc_html( $apcwm_flag['text'] ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Engagements by stage', 'ap-casework-manager' ); ?></h2>

	<?php if ( ! $apcwm_engagements ) : ?>
		<p>
			<?php esc_html_e( 'No engagements yet.', 'ap-casework-manager' ); ?>
			<a href="<?php echo esc_url( APCWM_Admin::url( '-engagements' ) ); ?>"><?php esc_html_e( 'Create the first one.', 'ap-casework-manager' ); ?></a>
		</p>
	<?php else : ?>
		<?php
		// Every status present in the data gets a group, including one this
		// site does not define - an engagement is never hidden because its
		// status is unfamiliar.
		foreach ( array_unique( wp_list_pluck( $apcwm_engagements, 'status' ) ) as $apcwm_found ) {
			if ( ! isset( $apcwm_statuses[ $apcwm_found ] ) ) {
				$apcwm_statuses[ $apcwm_found ] = APCWM_Engagement::status_label( $apcwm_found );
			}
		}

		foreach ( $apcwm_statuses as $apcwm_status => $apcwm_label ) :
			$apcwm_group = array_filter(
				$apcwm_engagements,
				static function ( $row ) use ( $apcwm_status ) {
					return $row['status'] === $apcwm_status;
				}
			);
			if ( ! $apcwm_group ) {
				continue;
			}
			?>
			<h3><?php echo esc_html( $apcwm_label ); ?> <span class="apcwm-count">(<?php echo esc_html( number_format_i18n( count( $apcwm_group ) ) ); ?>)</span></h3>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Engagement', 'ap-casework-manager' ); ?></th>
						<th><?php esc_html_e( 'Client', 'ap-casework-manager' ); ?></th>
						<?php foreach ( $apcwm_columns as $apcwm_heading ) : ?>
							<th><?php echo esc_html( $apcwm_heading ); ?></th>
						<?php endforeach; ?>
						<th><?php esc_html_e( 'Updated', 'ap-casework-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $apcwm_group as $apcwm_row ) : ?>
						<tr>
							<td>
								<a href="<?php echo esc_url( APCWM_Admin::url( '-engagements', array( 'engagement' => (int) $apcwm_row['id'] ) ) ); ?>">
									<strong><?php echo esc_html( $apcwm_row['title'] ); ?></strong>
								</a>
							</td>
							<td><?php echo esc_html( $apcwm_row['client_name'] ? $apcwm_row['client_name'] : __( '(client removed)', 'ap-casework-manager' ) ); ?></td>
							<?php foreach ( array_keys( $apcwm_columns ) as $apcwm_column ) : ?>
								<td>
									<?php
									/** This action is documented in admin/partials/apcwm-engagement-list.php */
									do_action( 'apcwm_engagement_list_cell', $apcwm_column, $apcwm_row, 'dashboard' );
									?>
								</td>
							<?php endforeach; ?>
							<td><?php echo esc_html( $apcwm_row['updated_at'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
