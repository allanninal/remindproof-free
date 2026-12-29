<?php
/**
 * The texts Remindproof ships (plan 3.3). A starting point the merchant edits,
 * not advice: the admin shows "Have your lawyer read this before you turn it on"
 * above each, and the owner's lawyer review of these defaults happens before
 * 1.0.0 (plan 8.3 item 2).
 *
 * English source strings; the WordPress layer translates them. Pure (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Default_Texts {

	public const LAWYER_NOTE = 'Have your lawyer read this before you turn it on.';

	public const TEXTS = array(
		'disclosure'       => 'This subscription renews automatically at {price} {period} until you cancel. Your first renewal is on {first_renewal}. {cancel_how}',

		'renewal_reminder' => "Your subscription to {product} renews on {renewal_date} at {price} {period}.\n\nIf you do not want it to renew, cancel before then: {cancel_link}\n\nQuestions: {business_name}, {business_contact}",

		'trial_reminder'   => "Your trial of {product} ends on {trial_end}. After that you will be charged {price} {period} until you cancel.\n\nTo cancel before you are charged: {cancel_link}\n\nQuestions: {business_name}, {business_contact}",

		'annual_reminder'  => "A yearly note about your subscription to {product}: it costs {price} {period} and renews automatically until you cancel.\n\nTo cancel: {cancel_link}\n\nQuestions: {business_name}, {business_contact}",
	);

	public static function template( string $kind ): Remindproof_Text_Template {
		if ( ! isset( self::TEXTS[ $kind ] ) ) {
			throw new InvalidArgumentException( "No default text for '{$kind}'." );
		}

		return Remindproof_Text_Template::of( $kind, self::TEXTS[ $kind ] );
	}
}
