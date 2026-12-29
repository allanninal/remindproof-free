<?php
/**
 * Consent on the classic (shortcode) checkout (plan 3.3, spike S-1).
 *
 * - Registered as a checkout field (custom type, rendered by us), so it reaches
 *   $posted_data and Stripe's express buttons carry it (S-2).
 * - Rendered above the order review, outside the fragments WooCommerce replaces
 *   on every refresh: the plan's original spot inside the review unticked the
 *   box whenever the price changed (S-1). Only the text and its hash are swapped.
 * - The posted hash must match the text the server would show now; a script
 *   unticks the box when the text changes, so a tick always means these words.
 * - Never pre-ticked, and no setting can make it so (plan 3.3).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Checkout_Classic {

	public const FIELD      = 'remindproof_consent';
	public const HASH_FIELD = 'remindproof_consent_hash';
	public const META       = '_remindproof_consent';

	public static function boot(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'register' ) );
		add_filter( 'woocommerce_form_field_remindproof_consent', '__return_empty_string' );
		add_action( 'woocommerce_checkout_before_order_review_heading', array( self::class, 'render' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( self::class, 'fragment' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'capture' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'script' ), 20 );
	}

	public static function register( array $fields ): array {
		if ( Remindproof_Disclosure::cart_has_subscription() ) {
			foreach ( array( self::FIELD, self::HASH_FIELD ) as $key ) {
				$fields['order'][ $key ] = array(
					'type'     => 'remindproof_consent',
					'label'    => __( 'Agreement to automatic renewal', 'remindproof' ),
					'required' => false, // Validated in validate(), with its own message.
				);
			}
		}

		return $fields;
	}

	public static function render(): void {
		if ( ! Remindproof_Disclosure::cart_has_subscription() ) {
			return;
		}
		echo '<p class="form-row validate-required remindproof-consent" id="remindproof_consent_field">';
		echo '<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">';
		echo '<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="' . esc_attr( self::FIELD ) . '" id="' . esc_attr( self::FIELD ) . '" value="1" /> ';
		echo self::disclosure_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in disclosure_html().
		echo ' <abbr class="required" title="' . esc_attr__( 'required', 'remindproof' ) . '">*</abbr></label></p>';
	}

	/** The text and its hash, swapped together by the fragment. */
	private static function disclosure_html(): string {
		$d = Remindproof_Disclosure::current();

		return '<span id="remindproof-disclosure" data-hash="' . esc_attr( $d['hash'] ) . '">' . nl2br( esc_html( $d['text'] ) )
			. '<input type="hidden" name="' . esc_attr( self::HASH_FIELD ) . '" value="' . esc_attr( $d['hash'] ) . '" /></span>';
	}

	public static function fragment( array $fragments ): array {
		if ( Remindproof_Disclosure::cart_has_subscription() ) {
			$fragments['#remindproof-disclosure'] = self::disclosure_html();
		}

		return $fragments;
	}

	public static function validate( array $data, WP_Error $errors ): void {
		if ( ! Remindproof_Disclosure::cart_has_subscription() ) {
			return;
		}
		if ( empty( $data[ self::FIELD ] ) ) {
			$errors->add( self::FIELD, __( 'Please tick the box to agree to the automatic renewal.', 'remindproof' ) );
			return;
		}
		if ( ! hash_equals( Remindproof_Disclosure::current()['hash'], (string) ( $data[ self::HASH_FIELD ] ?? '' ) ) ) {
			$errors->add( self::FIELD, __( 'The subscription terms have changed. Please read them again and tick the box.', 'remindproof' ) );
		}
	}

	/** Carries the agreement on the order until each subscription is created (Remindproof_Consent_Recorder). */
	public static function capture( WC_Order $order, array $data ): void {
		if ( ! Remindproof_Disclosure::cart_has_subscription() ) {
			return;
		}
		$d = Remindproof_Disclosure::current();
		$order->update_meta_data(
			self::META,
			array(
				'status'       => empty( $data[ self::FIELD ] ) ? 'missing' : 'given',
				'channel'      => 'classic',
				'at'           => gmdate( 'Y-m-d H:i:s' ),
				'text'         => $d['text'],
				'text_version' => $d['version'],
				'text_hash'    => $d['hash'],
				'ip'           => Remindproof_Consent_Record::ip_for_storage( WC_Geolocation::get_ip_address(), Remindproof_Settings::ip_mode_for( $order->get_billing_country() ) ),
				'user_agent'   => substr( wc_get_user_agent(), 0, 255 ),
			)
		);
	}

	/** Unticks the box when the text under it changes, and says why. */
	public static function script(): void {
		if ( ! is_checkout() || ! wp_script_is( 'wc-checkout', 'enqueued' ) ) {
			return;
		}
		$note = esc_js( __( 'The terms above changed. Please read them and tick the box again.', 'remindproof' ) );
		wp_add_inline_script(
			'wc-checkout',
			"jQuery(function($){var h=$('#remindproof-disclosure').data('hash');$(document.body).on('updated_checkout',function(){var n=$('#remindproof-disclosure').attr('data-hash');if(h&&n&&n!==h){var b=$('#remindproof_consent');if(b.prop('checked')){b.prop('checked',false);$('#remindproof_consent_field .remindproof-changed').remove();$('#remindproof_consent_field').append('<span class=\"remindproof-changed\" role=\"alert\">{$note}</span>');}}h=n;});});"
		);
	}
}
