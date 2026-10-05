<?php
/**
 * Client page shell: the opening half.
 *
 * Self-contained by design - no theme, no theme stylesheet, no plugin scripts.
 * The practitioner's theme is not part of the contract with their client, and a
 * theme update must not be able to break an intake form that is mid-completion.
 *
 * @package APCWM_Casework_Manager
 * @since   0.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$apcwm_brand   = APCWM_Microsite::branding();
$apcwm_heading = isset( $apcwm_page_title ) ? $apcwm_page_title : $apcwm_brand['name'];
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow, noarchive" />
	<title><?php echo esc_html( $apcwm_heading ); ?></title>
	<?php
	// The page's own stylesheets only, through WordPress's style API: this
	// document never calls wp_head(), so the site's whole queue is not printed.
	wp_print_styles( APCWM_Microsite::styles( (string) preg_replace( '/[^#A-Za-z0-9]/', '', (string) $apcwm_brand['accent'] ) ) );

	/**
	 * Fires in the head of every client page, after its stylesheets.
	 *
	 * @since 0.5.0
	 */
	do_action( 'apcwm_client_page_head' );
	?>
</head>
<body class="apcwm-body">
	<div class="apcwm-page">
		<header class="apcwm-masthead">
			<?php if ( $apcwm_brand['logo'] ) : ?>
				<img class="apcwm-logo" src="<?php echo esc_url( $apcwm_brand['logo'] ); ?>" alt="<?php echo esc_attr( $apcwm_brand['name'] ); ?>" />
			<?php else : ?>
				<span class="apcwm-brandname"><?php echo esc_html( $apcwm_brand['name'] ); ?></span>
			<?php endif; ?>
		</header>
		<main class="apcwm-main">
