<?php
/**
 * Does a rule's `applies_when` hold for a subscription (plan 3.2)?
 *
 * An unknown condition is an error, never a silent "applies": a typo in the
 * rule table must not turn a rule on for everyone, or off for everyone.
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Applicability {

	public const CONDITIONS = array( 'b2c_only', 'min_term_months', 'min_renewal_months', 'min_term_days', 'trial_longer_than', 'category' );

	/**
	 * @throws InvalidArgumentException On a condition this class does not know.
	 */
	public static function applies( Remindproof_Rule $rule, Remindproof_Subscription_Facts $facts ): bool {
		foreach ( $rule->applies_when as $condition => $value ) {
			if ( ! self::holds( $rule->id, (string) $condition, $value, $facts ) ) {
				return false;
			}
		}

		// A reminder needs the event it reminds of.
		return match ( $rule->kind ) {
			'trial_reminder'   => $facts->has_trial(),
			'renewal_reminder' => null !== $facts->next_payment,
			default            => true,
		};
	}

	private static function holds( string $id, string $condition, mixed $value, Remindproof_Subscription_Facts $facts ): bool {
		switch ( $condition ) {
			case 'b2c_only':
				return ! $value || ! $facts->is_business;
			case 'min_term_months':
			case 'min_renewal_months':
				// WooCommerce Subscriptions renews for the same period it started with.
				return $facts->term_months() >= (int) $value;
			case 'min_term_days':
				return $facts->term_days() >= (int) $value;
			case 'trial_longer_than':
				return self::trial_longer_than( $id, (array) $value, $facts );
			case 'category':
				return array() !== array_intersect( (array) $value, $facts->categories );
		}

		throw new InvalidArgumentException( "Rule {$id}: unknown condition '{$condition}'." );
	}

	/**
	 * "Longer than N days" counts days; "longer than N months" compares calendar
	 * months, so a trial from 31 January is longer than a month only after 28 or
	 * 29 February.
	 *
	 * @param array<string,int> $length { days: N } or { months: N }.
	 * @throws InvalidArgumentException On any other shape.
	 */
	private static function trial_longer_than( string $id, array $length, Remindproof_Subscription_Facts $facts ): bool {
		if ( ! $facts->has_trial() ) {
			return false;
		}
		if ( array( 'days' ) === array_keys( $length ) ) {
			return $facts->trial_days() > (int) $length['days'];
		}
		if ( array( 'months' ) === array_keys( $length ) ) {
			$n = (int) $length['months'];

			return $facts->trial_end > self::add_months( $facts->start, $n );
		}

		throw new InvalidArgumentException( "Rule {$id}: trial_longer_than needs exactly one of days or months." );
	}

	/** Calendar months without PHP's overflow (31 January + 1 month is 28 or 29 February, not 3 March). */
	public static function add_months( DateTimeImmutable $date, int $months ): DateTimeImmutable {
		$first = $date->modify( 'first day of this month' )->modify( "+{$months} months" );
		$day   = min( (int) $date->format( 'j' ), (int) $first->format( 't' ) );

		return $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), $day );
	}
}
