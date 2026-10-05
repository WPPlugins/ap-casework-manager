<?php
/**
 * Whether the web server refuses direct requests for casework files, as last
 * measured by APCWM_Files::protection(). Shown on the dashboard when files are
 * exposed, and always in Settings > Keeping records.
 *
 * Reads $apcwm_protection (the measurement) and $apcwm_protection_all (true
 * to show every state, not only a problem).
 *
 * @package APCWM_Casework_Manager
 * @since   0.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_protection_url  = wp_nonce_url( add_query_arg( 'action', 'apcwm_check_protection', admin_url( 'admin-post.php' ) ), 'apcwm_check_protection' );
$apcwm_protection_path = APCWM_Files::folder_path();
?>
<?php if ( 'exposed' === $apcwm_protection['state'] ) : ?>
	<div class="notice notice-warning inline apcwm-protection">
		<p>
			<strong><?php esc_html_e( 'Your web server hands out casework files to anyone who has their address.', 'ap-casework-manager' ); ?></strong>
			<?php esc_html_e( 'Files are stored under long random names that cannot be guessed, and this plugin never shows those addresses - but the folder should also be closed to the web.', 'ap-casework-manager' ); ?>
			<?php
			echo esc_html(
				'' !== $apcwm_protection['server']
					/* translators: %s: web server software, for example nginx/1.26.1. */
					? sprintf( __( 'Your server (%s) ignores the .htaccess file this plugin writes there.', 'ap-casework-manager' ), $apcwm_protection['server'] )
					: __( 'Your server ignores the .htaccess file this plugin writes there.', 'ap-casework-manager' )
			);
			?>
		</p>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: the folder's address, for example /wp-content/uploads/ap-casework-manager/. */
					__( 'Ask your host to block web access to %s - or, on nginx, add this to the site\'s configuration:', 'ap-casework-manager' ),
					$apcwm_protection_path
				)
			);
			?>
			<br /><code>location ^~ <?php echo esc_html( $apcwm_protection_path ); ?> { deny all; }</code>
		</p>
		<p><a href="<?php echo esc_url( $apcwm_protection_url ); ?>"><?php esc_html_e( 'Check again', 'ap-casework-manager' ); ?></a></p>
	</div>
<?php elseif ( $apcwm_protection_all && 'unknown' === $apcwm_protection['state'] ) : ?>
	<p>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: the folder's address. */
				__( 'This site could not test whether its web server refuses direct requests for casework files: it could not reach itself. Make sure %s cannot be opened from a browser.', 'ap-casework-manager' ),
				$apcwm_protection_path
			)
		);
		?>
		<a href="<?php echo esc_url( $apcwm_protection_url ); ?>"><?php esc_html_e( 'Check again', 'ap-casework-manager' ); ?></a>
	</p>
<?php elseif ( $apcwm_protection_all ) : ?>
	<p>
		<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
		<?php
		echo esc_html(
			sprintf(
				/* translators: %s: date and time. */
				__( 'Direct web requests for casework files are refused (checked %s).', 'ap-casework-manager' ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $apcwm_protection['checked'] )
			)
		);
		?>
		<a href="<?php echo esc_url( $apcwm_protection_url ); ?>"><?php esc_html_e( 'Check again', 'ap-casework-manager' ); ?></a>
	</p>
<?php endif; ?>
