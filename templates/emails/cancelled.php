<?php
/**
 * Cancellation confirmation, HTML.
 *
 * @package Remindproof
 * @var Remindproof_Email_Cancelled $email
 * @var list<string>                $lines
 * @var string                      $email_heading
 * @var string                      $additional_content
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );

foreach ( $lines as $line ) {
	echo '<p>' . esc_html( $line ) . '</p>';
}

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
