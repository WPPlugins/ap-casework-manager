<?php
/**
 * Client page shell: the closing half.
 *
 * @package APCWM_Casework_Manager
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_brand = APCWM_Microsite::branding();
?>
		</main>
		<footer class="apcwm-footer">
			<?php if ( $apcwm_brand['footer'] ) : ?>
				<p><?php echo esc_html( $apcwm_brand['footer'] ); ?></p>
			<?php endif; ?>
			<p class="apcwm-privacy">
				<?php esc_html_e( 'This page is private to you. Please do not share the link.', 'ap-casework-manager' ); ?>
			</p>
		</footer>
	</div>
</body>
</html>
