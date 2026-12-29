<?php
/**
 * The "your agreement" panel on My Account's subscription page (plan 3.3):
 * what the customer agreed to, when, the exact words, and how to cancel.
 *
 * Read-only, and only for the subscription's own customer. It claims an
 * agreement only when the record says one was given: a subscription with a
 * missing record, or none, gets the renewal terms and how to cancel, never
 * "you agreed".
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_My_Account {

	public static function boot(): void {
		// After the totals, before WooCommerce Subscriptions' related orders (priority 10).
		add_action( 'woocommerce_subscription_details_after_subscription_table', array( self::class, 'render' ), 5, 1 );
	}

	/** @param WC_Subscription $subscription */
	public static function render( $subscription ): void {
		if ( ! $subscription instanceof WC_Subscription ) {
			return;
		}
		$user_id = get_current_user_id();
		// WooCommerce Subscriptions checks access before the template runs; this is the second lock.
		if ( 0 === $user_id || (int) $subscription->get_customer_id() !== $user_id ) {
			return;
		}

		$rows   = Remindproof_Consent_Repo::for_subscription( $subscription->get_id() );
		$record = $rows ? $rows[ count( $rows ) - 1 ] : null;
		$given  = null !== $record && 'given' === $record['status'];
		$live   = $subscription->has_status( array( 'active', 'on-hold', 'pending' ) );
		$now    = self::terms( self::minor( (float) $subscription->get_total() ), $subscription->get_currency(), $subscription->get_billing_period(), (int) $subscription->get_billing_interval() );

		if ( ! $given && ! $live ) {
			return;
		}

		echo '<section class="remindproof-agreement">';
		if ( $given ) {
			$agreed = self::terms( (int) $record['recurring_amount'], (string) $record['currency'], (string) $record['billing_period'], (int) $record['billing_interval'] );
			echo '<h2>' . esc_html__( 'Your agreement', 'remindproof' ) . '</h2>';
			/* translators: %s: the date the customer agreed. */
			echo '<p>' . esc_html( sprintf( __( 'You agreed to automatic renewal at checkout on %s. These are the words you were shown:', 'remindproof' ), self::date( (string) $record['consented_at'] ) ) ) . '</p>';
			echo '<blockquote class="remindproof-agreement__words">' . nl2br( esc_html( (string) $record['text_snapshot'] ) ) . '</blockquote>';
			/* translators: %s: an amount and period, such as "$12.00 every month". */
			echo '<p>' . esc_html( sprintf( __( 'Agreed terms: %s.', 'remindproof' ), $agreed ) ) . '</p>';
			if ( $live && $now !== $agreed ) {
				/* translators: %s: an amount and period, such as "$14.00 every month". */
				echo '<p class="remindproof-agreement__changed">' . esc_html( sprintf( __( 'The terms have changed since. Now: %s.', 'remindproof' ), $now ) ) . '</p>';
			}
		} else {
			echo '<h2>' . esc_html__( 'Automatic renewal', 'remindproof' ) . '</h2>';
			/* translators: %s: an amount and period, such as "$12.00 every month". */
			echo '<p>' . esc_html( sprintf( __( 'This subscription renews automatically at %s until you cancel.', 'remindproof' ), $now ) ) . '</p>';
		}

		if ( $live ) {
			echo '<h3>' . esc_html__( 'How to cancel', 'remindproof' ) . '</h3>';
			echo '<p>' . esc_html( (string) Remindproof_Settings::get()['cancel_how'] ) . '</p>';
			// The same action list as the buttons above, so a replaced cancel URL (Phase 4) is used here too.
			$actions = function_exists( 'wcs_get_all_user_actions_for_subscription' ) ? wcs_get_all_user_actions_for_subscription( $subscription, $user_id ) : array();
			if ( ! empty( $actions['cancel']['url'] ) ) {
				echo '<p><a class="remindproof-agreement__cancel" href="' . esc_url( (string) $actions['cancel']['url'] ) . '">' . esc_html__( 'Cancel this subscription', 'remindproof' ) . '</a></p>';
			}
		}
		echo '</section>';
	}

	private static function minor( float $amount ): int {
		return (int) round( $amount * ( 10 ** wc_get_price_decimals() ) );
	}

	/** "$12.00 every month", from an amount in minor units. */
	private static function terms( int $minor, string $currency, string $period, int $interval ): string {
		$price = html_entity_decode( wp_strip_all_tags( wc_price( $minor / ( 10 ** wc_get_price_decimals() ), array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
		/* translators: 1: a price, 2: a billing period such as "month" or "2 months". */
		return sprintf( __( '%1$s every %2$s', 'remindproof' ), $price, wcs_get_subscription_period_strings( max( 1, $interval ), $period ) );
	}

	private static function date( string $mysql_gmt ): string {
		return date_i18n( wc_date_format(), (int) strtotime( $mysql_gmt . ' UTC' ) );
	}
}
