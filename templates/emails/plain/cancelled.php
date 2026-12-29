<?php
/**
 * Cancellation confirmation, plain text.
 *
 * @package Remindproof
 * @var list<string> $lines
 * @var string       $email_heading
 * @var string       $additional_content
 */

defined( 'ABSPATH' ) || exit;

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
foreach ( $lines as $line ) {
	echo esc_html( $line ) . "\n\n";
}
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
