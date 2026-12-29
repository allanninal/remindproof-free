<?php
/**
 * A Remindproof reminder, HTML. The body is the merchant's text with its fields
 * filled; it is escaped here and its links made clickable.
 *
 * @package Remindproof
 * @var Remindproof_Email_Reminder $email
 * @var string                     $text
 * @var string                     $email_heading
 * @var string                     $additional_content
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );

foreach ( preg_split( '/\n{2,}/', trim( $text ) ) as $paragraph ) {
	echo '<p>' . wp_kses_post( nl2br( make_clickable( esc_html( $paragraph ) ) ) ) . '</p>';
}

echo '<p><small>' . esc_html__( 'The amount is your subscription\'s current total. A change in tax or shipping can change the amount charged.', 'remindproof' ) . '</small></p>';

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
