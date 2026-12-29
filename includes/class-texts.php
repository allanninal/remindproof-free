<?php
/**
 * The active version of each editable text. Until the merchant saves one, the
 * shipped default is stored as version 1 the first time it is needed, so every
 * consent record points at a real, stored version.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Texts {

	/** @var array<string,array{template:Remindproof_Text_Template,version:int}> */
	private static array $cache = array();

	/** @return array{template:Remindproof_Text_Template,version:int} */
	public static function active( string $kind ): array {
		if ( isset( self::$cache[ $kind ] ) ) {
			return self::$cache[ $kind ];
		}
		$latest = Remindproof_Text_Repo::latest( $kind );
		if ( null === $latest ) {
			$saved  = Remindproof_Text_Repo::save( self::shipped( $kind ), 0 );
			$latest = Remindproof_Text_Repo::get( $kind, $saved['version'] );
		}
		self::$cache[ $kind ] = array(
			'template' => Remindproof_Text_Template::of( $kind, $latest['body'] ),
			'version'  => $latest['version'],
		);

		return self::$cache[ $kind ];
	}

	/**
	 * The active text without saving anything: the latest stored version, or the shipped
	 * default as version 0 when none is stored yet. For the dry run, which changes nothing.
	 *
	 * @return array{template:Remindproof_Text_Template,version:int}
	 */
	public static function peek( string $kind ): array {
		if ( isset( self::$cache[ $kind ] ) ) {
			return self::$cache[ $kind ];
		}
		$latest = Remindproof_Text_Repo::latest( $kind );

		return null === $latest
			? array(
				'template' => self::shipped( $kind ),
				'version'  => 0,
			)
			: array(
				'template' => Remindproof_Text_Template::of( $kind, $latest['body'] ),
				'version'  => $latest['version'],
			);
	}

	/**
	 * The text Remindproof ships, in the site's language. The strings are written out
	 * here, not read from Remindproof_Default_Texts, so the translation tools find them;
	 * the integration suite checks the English ones match. A translation that loses a
	 * required field falls back to the English text, which never does (TextTemplateTest).
	 */
	public static function shipped( string $kind ): Remindproof_Text_Template {
		$texts = array(
			'disclosure'       => __( 'This subscription renews automatically at {price} {period} until you cancel. Your first renewal is on {first_renewal}. {cancel_how}', 'remindproof' ),
			'renewal_reminder' => __( "Your subscription to {product} renews on {renewal_date} at {price} {period}.\n\nIf you do not want it to renew, cancel before then: {cancel_link}\n\nQuestions: {business_name}, {business_contact}", 'remindproof' ),
			'trial_reminder'   => __( "Your trial of {product} ends on {trial_end}. After that you will be charged {price} {period} until you cancel.\n\nTo cancel before you are charged: {cancel_link}\n\nQuestions: {business_name}, {business_contact}", 'remindproof' ),
			'annual_reminder'  => __( "A yearly note about your subscription to {product}: it costs {price} {period} and renews automatically until you cancel.\n\nTo cancel: {cancel_link}\n\nQuestions: {business_name}, {business_contact}", 'remindproof' ),
		);
		if ( ! isset( $texts[ $kind ] ) ) {
			return Remindproof_Default_Texts::template( $kind );
		}
		$template = Remindproof_Text_Template::of( $kind, $texts[ $kind ] );

		return $template->can_activate() ? $template : Remindproof_Default_Texts::template( $kind );
	}

	/** For tests and after a save: forget what was read. */
	public static function reset(): void {
		self::$cache = array();
	}
}
