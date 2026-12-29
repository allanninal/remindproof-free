<?php
/**
 * The checkout disclosure, built from the cart's recurring totals (plan 3.3):
 * one rendering of the active template per recurring group, so a cart with a
 * monthly box and a yearly pass states both.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Disclosure {

	public static function cart_has_subscription(): bool {
		return function_exists( 'WC' ) && WC()->cart && class_exists( 'WC_Subscriptions_Cart' ) && WC_Subscriptions_Cart::cart_contains_subscription();
	}

	/**
	 * One entry per recurring cart (WooCommerce Subscriptions' key for it).
	 *
	 * @return array<string,array{product:string,amount:int,currency:string,price:string,period:string,interval:int,period_text:string,first_renewal:string,trial_end:string}>
	 */
	public static function groups(): array {
		$out = array();
		if ( ! self::cart_has_subscription() || empty( WC()->cart->recurring_carts ) ) {
			return $out;
		}
		$currency = get_woocommerce_currency();
		foreach ( WC()->cart->recurring_carts as $key => $recurring ) {
			$names    = array();
			$period   = '';
			$interval = 1;
			foreach ( $recurring->get_cart() as $item ) {
				$names[]  = $item['data']->get_name();
				$period   = (string) WC_Subscriptions_Product::get_period( $item['data'] );
				$interval = max( 1, (int) WC_Subscriptions_Product::get_interval( $item['data'] ) );
			}
			$total                = (float) $recurring->total;
			$out[ (string) $key ] = array(
				'product'       => implode( ', ', $names ),
				'amount'        => (int) round( $total * ( 10 ** wc_get_price_decimals() ) ),
				'currency'      => $currency,
				'price'         => html_entity_decode( wp_strip_all_tags( wc_price( $total ) ), ENT_QUOTES, 'UTF-8' ),
				'period'        => $period,
				'interval'      => $interval,
				/* translators: %s: a billing period such as "month" or "2 months". */
				'period_text'   => sprintf( __( 'every %s', 'remindproof' ), wcs_get_subscription_period_strings( $interval, $period ) ),
				'first_renewal' => self::date( (string) ( $recurring->next_payment_date ?? '' ) ),
				'trial_end'     => self::date( (string) ( $recurring->trial_end_date ?? '' ) ),
			);
		}

		return $out;
	}

	/**
	 * The text the customer sees, and the version it came from.
	 *
	 * @return array{text:string,version:int,hash:string}
	 */
	public static function current(): array {
		$active = Remindproof_Texts::active( 'disclosure' );
		$parts  = array();
		foreach ( self::groups() as $g ) {
			$parts[] = $active['template']->render(
				array(
					'product'       => $g['product'],
					'price'         => $g['price'],
					'period'        => $g['period_text'],
					'first_renewal' => $g['first_renewal'],
					'trial_end'     => $g['trial_end'],
					'cancel_how'    => (string) Remindproof_Settings::get()['cancel_how'],
				)
			);
		}
		$text = implode( "\n", $parts );

		return array(
			'text'    => $text,
			'version' => $active['version'],
			'hash'    => hash( 'sha256', $text ),
		);
	}

	private static function date( string $mysql_gmt ): string {
		if ( '' === $mysql_gmt || str_starts_with( $mysql_gmt, '0' ) ) {
			return '';
		}

		return date_i18n( wc_date_format(), (int) strtotime( $mysql_gmt . ' UTC' ) );
	}
}
