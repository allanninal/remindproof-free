<?php
/**
 * The reminders one subscription is owed, and when (plan 3.2).
 *
 * For each event (the trial's end, the next renewal, the yearly anniversary)
 * the applicable rules are combined: if their windows share a day, one email
 * covers them all; if not, one email per rule. A window that has already closed
 * is recorded as skipped_too_late with the rule ids, never sent late and never
 * hidden. A window still open but past its target day sends today.
 *
 * Pure: no WordPress, no clock (today is passed in), no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Reminder_Plan {

	/**
	 * @param array<string,Remindproof_Rule> $rules The enabled rules for the subscription's jurisdictions.
	 * @return list<array{kind:string,event:string,send_on:?string,latest:string,earliest:string,rules:list<string>,status:string}>
	 *         Dates as Y-m-d. earliest and latest are the window's first and last days (a retry
	 *         may not go past latest). status is planned or skipped_too_late.
	 */
	public static function plan( array $rules, Remindproof_Subscription_Facts $facts, DateTimeImmutable $today ): array {
		$applicable = array_filter( $rules, static fn( Remindproof_Rule $r ): bool => $r->is_reminder() && Remindproof_Applicability::applies( $r, $facts ) );

		// When subsections b1 and b2 both apply, only b2 is sent (CA 17602(b)).
		$applicable = array_filter( $applicable, static fn( Remindproof_Rule $r ): bool => null === $r->superseded_by || ! isset( $applicable[ $r->superseded_by ] ) );

		// Grouped by the event's date, not by kind: WooCommerce Subscriptions takes the
		// first payment on the day the trial ends, so a trial notice and a renewal
		// notice for that day are one email when their windows meet.
		$events = array();
		foreach ( array(
			'trial_reminder'   => $facts->trial_end,
			'renewal_reminder' => $facts->next_payment,
		) as $kind => $event ) {
			$group = array_values( array_filter( $applicable, static fn( Remindproof_Rule $r ): bool => $kind === $r->kind ) );
			// A trial that is over has no notice left to send or to miss.
			if ( null === $event || array() === $group || ( 'trial_reminder' === $kind && $event->format( 'Y-m-d' ) < $today->format( 'Y-m-d' ) ) ) {
				continue;
			}
			$key = $event->format( 'Y-m-d' );
			if ( ! isset( $events[ $key ] ) ) {
				$events[ $key ] = array(
					'kind'  => $kind,
					'event' => $event,
					'rules' => array(),
				);
			}
			$events[ $key ]['rules'] = array_merge( $events[ $key ]['rules'], $group );
		}

		$out = array();
		foreach ( $events as list( 'kind' => $kind, 'event' => $event, 'rules' => $group ) ) {
			$shared = Remindproof_Window::intersect_all( array_map( static fn( Remindproof_Rule $r ) => $r->window, $group ) );
			if ( null !== $shared ) {
				$out[] = self::one( $kind, $event, $shared, $group, $today );
				continue;
			}
			foreach ( $group as $rule ) {
				$out[] = self::one( $kind, $event, $rule->window, array( $rule ), $today );
			}
		}

		$annual = array_values( array_filter( $applicable, static fn( Remindproof_Rule $r ): bool => 'annual_reminder' === $r->kind ) );
		if ( array() !== $annual ) {
			$out = self::add_annual( $out, $annual, $facts, $today );
		}

		return $out;
	}

	/**
	 * @param list<Remindproof_Rule> $group
	 */
	private static function one( string $kind, DateTimeImmutable $event, Remindproof_Window $window, array $group, DateTimeImmutable $today ): array {
		$target    = $window->choose_target( array_map( static fn( Remindproof_Rule $r ): int => (int) $r->target_days, $group ), Remindproof_Rule::RETRY_MARGIN );
		$days_left = self::days_between( $today, $event );
		$ids       = array_map( static fn( Remindproof_Rule $r ): string => $r->id, $group );
		$latest    = $event->modify( "-{$window->min_days} days" )->format( 'Y-m-d' );
		$earliest  = $event->modify( "-{$window->max_days} days" )->format( 'Y-m-d' );

		if ( $window->is_too_late( $days_left ) ) {
			return array(
				'kind'     => $kind,
				'event'    => $event->format( 'Y-m-d' ),
				'send_on'  => null,
				'latest'   => $latest,
				'earliest' => $earliest,
				'rules'    => $ids,
				'status'   => 'skipped_too_late',
			);
		}
		$send = $days_left < $target ? $today : $event->modify( "-{$target} days" );

		return array(
			'kind'     => $kind,
			'event'    => $event->format( 'Y-m-d' ),
			'send_on'  => $send->format( 'Y-m-d' ),
			'latest'   => $latest,
			'earliest' => $earliest,
			'rules'    => $ids,
			'status'   => 'planned',
		);
	}

	/**
	 * The yearly notice: on the next anniversary of the start. When a renewal
	 * reminder already goes out for that same date, the annual rules ride on it
	 * instead of sending a second email days apart.
	 *
	 * @param list<Remindproof_Rule> $annual
	 */
	private static function add_annual( array $out, array $annual, Remindproof_Subscription_Facts $facts, DateTimeImmutable $today ): array {
		$years = 1;
		while ( Remindproof_Applicability::add_months( $facts->start, 12 * $years ) < $today ) {
			++$years;
		}
		$anniversary = Remindproof_Applicability::add_months( $facts->start, 12 * $years );
		$ids         = array_map( static fn( Remindproof_Rule $r ): string => $r->id, $annual );

		foreach ( $out as $i => $planned ) {
			if ( 'renewal_reminder' === $planned['kind'] && 'planned' === $planned['status'] && $anniversary->format( 'Y-m-d' ) === $planned['event'] ) {
				$out[ $i ]['rules'] = array_merge( $planned['rules'], $ids );

				return $out;
			}
		}

		$target = max( array_map( static fn( Remindproof_Rule $r ): int => (int) $r->target_days, $annual ) );
		$send   = $anniversary->modify( "-{$target} days" );
		$out[]  = array(
			'kind'     => 'annual_reminder',
			'event'    => $anniversary->format( 'Y-m-d' ),
			'send_on'  => ( $send < $today ? $today : $send )->format( 'Y-m-d' ),
			// No statutory window ("annually"): any day up to the anniversary.
			'latest'   => $anniversary->format( 'Y-m-d' ),
			// A yearly notice sent since the last anniversary is this year's.
			'earliest' => $anniversary->modify( '-1 year +1 day' )->format( 'Y-m-d' ),
			'rules'    => $ids,
			'status'   => 'planned',
		);

		return $out;
	}

	/** Whole calendar days from $from to $to; negative when $to is earlier. */
	private static function days_between( DateTimeImmutable $from, DateTimeImmutable $to ): int {
		$diff = $from->diff( $to );

		return $diff->invert ? -$diff->days : $diff->days;
	}
}
