<?php
/**
 * A single message page: thanks, expiry, refusal.
 *
 * @package APCWM_Casework_Manager
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_heading = isset( $apcwm_args['heading'] ) ? $apcwm_args['heading'] : __( 'This link', 'ap-casework-manager' );
$apcwm_message = isset( $apcwm_args['message'] ) ? $apcwm_args['message'] : '';

$apcwm_page_title = $apcwm_heading;
require APCWM_PATH . 'public/partials/apcwm-header.php';
?>
<div class="apcwm-card apcwm-card--centred">
	<h1><?php echo esc_html( $apcwm_heading ); ?></h1>
	<p class="apcwm-lead"><?php echo esc_html( $apcwm_message ); ?></p>
</div>
<?php
require APCWM_PATH . 'public/partials/apcwm-footer.php';
