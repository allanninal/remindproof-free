<?php
/**
 * A WC_Subscription read into the engine's Remindproof_Subscription_Facts,
 * through CRUD getters only, so posts and HPOS stores read the same.
 *
 * Dates become calendar days in the store's time zone. Every customer counts
 * as a consumer unless the filter says otherwise: a business rule skipped by
 * mistake loses a notice the law asks for, a consumer rule applied to a
 * business only sends one email more.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Facts {

	/** Product meta: the covered categories a product belongs to (ME 1210-C: online_service, health_club). */
	public const CATEGORY_META = '_remindproof_categories';

	/** Null when the subscription has a period the engine does not know. */
	public static function of( WC_Subscription $subscription ): ?Remindproof_Subscription_Facts {
		$period = (string) $subscription->get_billing_period();
		if ( ! in_array( $period, Remindproof_Subscription_Facts::PERIODS, true ) || (int) $subscription->get_billing_interval() < 1 ) {
			return null;
		}
		$start = (int) $subscription->get_time( 'start' );
		if ( 0 === $start && $subscription->get_date_created() ) {
			$start = $subscription->get_date_created()->getTimestamp();
		}

		$categories = array();
		foreach ( $subscription->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			if ( $product ) {
				$parent     = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : null;
				$categories = array_merge( $categories, (array) $product->get_meta( self::CATEGORY_META ), $parent ? (array) $parent->get_meta( self::CATEGORY_META ) : array() );
			}
		}

		return new Remindproof_Subscription_Facts(
			self::day( $start ),
			$period,
			(int) $subscription->get_billing_interval(),
			self::day_or_null( (int) $subscription->get_time( 'trial_end' ) ),
			self::day_or_null( (int) $subscription->get_time( 'next_payment' ) ),
			(string) $subscription->get_billing_country(),
			(string) $subscription->get_billing_state(),
			(string) $subscription->get_billing_postcode(),
			(string) $subscription->get_shipping_country(),
			(string) $subscription->get_shipping_state(),
			(string) $subscription->get_shipping_postcode(),
			(bool) apply_filters( 'remindproof_is_business', false, $subscription ),
			array_values( array_unique( array_filter( array_map( 'strval', $categories ) ) ) )
		);
	}

	/** Midnight of the calendar day a timestamp falls on, in the store's time zone. */
	public static function day( int $timestamp ): DateTimeImmutable {
		return ( new DateTimeImmutable( '@' . $timestamp ) )->setTimezone( wp_timezone() )->setTime( 0, 0 );
	}

	private static function day_or_null( int $timestamp ): ?DateTimeImmutable {
		return $timestamp > 0 ? self::day( $timestamp ) : null;
	}
}
