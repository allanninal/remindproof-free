<?php
/**
 * Turns the agreement carried on the order into one consent record per
 * subscription (plan 3.3, spikes S-1 and S-2): woocommerce_checkout_subscription_created
 * fires once per subscription on both checkouts, and each record states that
 * subscription's own amount and period.
 *
 * WooCommerce Subscriptions copies order meta onto each subscription, so the
 * transport key is removed from the subscription once the record is written,
 * and from the order once checkout is done. The record is the evidence.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Consent_Recorder {

	public static function boot(): void {
		add_action( 'woocommerce_checkout_subscription_created', array( self::class, 'record' ), 20, 3 );
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'clean_order' ), 1000, 1 );
	}

	/**
	 * @param WC_Subscription $subscription
	 * @param WC_Order        $order
	 * @param WC_Cart         $recurring_cart
	 */
	public static function record( $subscription, $order, $recurring_cart ): void {
		$carried = $order->get_meta( Remindproof_Checkout_Classic::META );
		$carried = is_array( $carried ) ? $carried : array();
		$total   = (float) ( $recurring_cart->total ?? $subscription->get_total() );
		$trial   = $subscription->get_date( 'trial_end' );

		Remindproof_Consent_Repo::insert(
			array(
				'subscription_id'  => $subscription->get_id(),
				'order_id'         => $order->get_id(),
				'user_id'          => $order->get_customer_id(),
				'consented_at'     => (string) ( $carried['at'] ?? gmdate( 'Y-m-d H:i:s' ) ),
				// Missing is a value: a subscription that reached checkout without the box gets a row saying so.
				'status'           => 'given' === ( $carried['status'] ?? '' ) ? 'given' : 'missing',
				'channel'          => (string) ( $carried['channel'] ?? ( wp_is_serving_rest_request() ? 'block' : 'classic' ) ),
				'text_version'     => (int) ( $carried['text_version'] ?? 0 ),
				'text_hash'        => (string) ( $carried['text_hash'] ?? '' ),
				'text_snapshot'    => (string) ( $carried['text'] ?? '' ),
				'country'          => $order->get_billing_country(),
				'state'            => $order->get_billing_state(),
				'recurring_amount' => (int) round( $total * ( 10 ** wc_get_price_decimals() ) ),
				'currency'         => $order->get_currency(),
				'billing_period'   => $subscription->get_billing_period(),
				'billing_interval' => (int) $subscription->get_billing_interval(),
				'trial_end'        => $trial ? $trial : null,
				'ip'               => (string) ( $carried['ip'] ?? '' ),
				'user_agent'       => (string) ( $carried['user_agent'] ?? '' ),
			)
		);

		if ( '' !== $subscription->get_meta( Remindproof_Checkout_Classic::META ) ) {
			$subscription->delete_meta_data( Remindproof_Checkout_Classic::META );
			$subscription->save();
		}
	}

	public static function clean_order( int $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( $order && '' !== $order->get_meta( Remindproof_Checkout_Classic::META ) ) {
			$order->delete_meta_data( Remindproof_Checkout_Classic::META );
			$order->save();
		}
	}
}
