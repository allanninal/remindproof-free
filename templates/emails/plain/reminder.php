<?php
/**
 * A Remindproof reminder, plain text.
 *
 * @package Remindproof
 * @var string $text
 * @var string $email_heading
 * @var string $additional_content
 */

defined( 'ABSPATH' ) || exit;

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
echo esc_html( wp_strip_all_tags( $text ) ) . "\n\n";
echo esc_html__( 'The amount is your subscription\'s current total. A change in tax or shipping can change the amount charged.', 'remindproof' ) . "\n\n";
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
