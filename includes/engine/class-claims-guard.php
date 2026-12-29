<?php
/**
 * The wording rule (plan 4.4): the standing words every admin screen, the readme,
 * the product page and the Freemius description carry, and the phrases nothing
 * Remindproof says may contain. A store is never told it is "compliant".
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Claims_Guard {

	/** The standing words, verbatim (plan 4.4). The only place "compliant" and "legal" may appear. */
	public const STANDING = array(
		'Remindproof records consent, times reminders and provides a cancel path. It does not make a store compliant, and it is not legal advice. Your lawyer decides what your store must do.',
		'Some states also expect cancellation by phone or mail when you enrol customers that way or publish a cancellation number. This plugin cannot provide that. You must.',
	);

	/** Claims Remindproof never makes (plan 4.4, item 1). */
	public const FORBIDDEN = '/\b(?:compliant|compliance|comply|complies|legal(?:ly)?|lawful(?:ly)?|guarantee[sd]?|certified|safe\s+harbou?r|protects\s+you|avoid\s+fines|avoid\s+lawsuits|meets\s+the\s+law|fully\s+covered)\b/i';

	/**
	 * Every forbidden phrase in a text, once the standing words are taken out.
	 *
	 * @return list<string>
	 */
	public static function violations( string $text ): array {
		$text = str_replace( self::STANDING, ' ', $text );
		preg_match_all( self::FORBIDDEN, $text, $m );

		return array_values( array_unique( array_map( static fn( string $p ): string => strtolower( (string) preg_replace( '/\s+/', ' ', $p ) ), $m[0] ) ) );
	}
}
