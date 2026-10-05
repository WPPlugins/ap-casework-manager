<?php
/**
 * The PIN prompt.
 *
 * @package APCWM_Casework_Manager
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_token   = isset( $apcwm_args['token'] ) ? $apcwm_args['token'] : '';
$apcwm_problem = isset( $apcwm_args['message'] ) ? $apcwm_args['message'] : '';
// Posted back to the page that asked, so the PIN never appears in an address
// (history, server logs) and the client lands where they were going.
$apcwm_action = ! empty( $apcwm_args['action'] ) ? $apcwm_args['action'] : APCWM_Tokens::url( $apcwm_token );

$apcwm_page_title = __( 'Enter your PIN', 'ap-casework-manager' );
require APCWM_PATH . 'public/partials/apcwm-header.php';
?>
<div class="apcwm-card apcwm-card--centred">
	<h1><?php esc_html_e( 'Enter your PIN', 'ap-casework-manager' ); ?></h1>
	<p class="apcwm-lead"><?php esc_html_e( 'Your researcher gave you a short PIN for this link.', 'ap-casework-manager' ); ?></p>

	<?php if ( $apcwm_problem ) : ?>
		<p class="apcwm-alert apcwm-alert--error"><?php echo esc_html( $apcwm_problem ); ?></p>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( $apcwm_action ); ?>" class="apcwm-pinform">
		<?php APCWM_Microsite::nonce_field( $apcwm_token ); ?>
		<label for="apcwm-pin"><?php esc_html_e( 'PIN', 'ap-casework-manager' ); ?></label>
		<input
			type="text"
			id="apcwm-pin"
			name="apcwm_pin"
			inputmode="numeric"
			pattern="[0-9]*"
			autocomplete="off"
			maxlength="6"
			required />
		<button type="submit" class="apcwm-button"><?php esc_html_e( 'Continue', 'ap-casework-manager' ); ?></button>
	</form>
</div>
<?php
require APCWM_PATH . 'public/partials/apcwm-footer.php';
