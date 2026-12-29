<?php
/**
 * Which jurisdictions a subscription falls under (plan 3.2).
 *
 * The billing address decides; a shipping address in another state adds that
 * state too, because over-notifying is safe and under-notifying is not. New
 * York City rows key on a ZIP list the caller supplies (none ships yet).
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Jurisdiction {

	/**
	 * @param list<string> $nyc_zips       Five-digit New York City ZIP codes.
	 * @return list<string> Like US-CA, US-NYC, DE. Empty when nothing is known.
	 */
	public static function for_subscription( Remindproof_Subscription_Facts $facts, array $nyc_zips = array() ): array {
		$out = array();
		foreach ( array(
			array( $facts->billing_country, $facts->billing_state, $facts->billing_postcode ),
			array( $facts->shipping_country, $facts->shipping_state, $facts->shipping_postcode ),
		) as list( $country, $state, $postcode ) ) {
			$country = strtoupper( trim( $country ) );
			$state   = strtoupper( trim( $state ) );
			if ( '' === $country ) {
				continue;
			}
			if ( 'US' !== $country ) {
				$out[] = $country;
				continue;
			}
			if ( '' !== $state ) {
				$out[] = "US-{$state}";
			}
			if ( 'NY' === $state && in_array( substr( preg_replace( '/\D/', '', $postcode ), 0, 5 ), $nyc_zips, true ) ) {
				$out[] = 'US-NYC';
			}
		}

		return array_values( array_unique( $out ) );
	}
}
