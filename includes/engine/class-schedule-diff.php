<?php
/**
 * What the scheduler must change so the queue matches the plan (plan 3.4):
 * the reminders to add, the queued ones to remove, the ones already right.
 *
 * Replanning is idempotent: the same plan against the same queue changes
 * nothing, because WooCommerce Subscriptions fires its date hook twice on an
 * early renewal (spike S-3) and a daily reconcile replans everything.
 *
 * A reminder already final for the same kind and event date (sent, skipped as too
 * late, or closed after retries) is never planned again: without this a late
 * reminder ("send today") would be planned for a new today on every replan. One
 * that failed waits until the next day (plan 4.2).
 *
 * One event date can owe several emails, when two states' windows share no day.
 * So "final" is read per email: a notice that went out meets the rules it was
 * sent under and any rule whose window held that day, and no other; a window
 * that closed is closed for its own rules only.
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Schedule_Diff {

	/** A send handed to the mail function and refused this many times is not tried again (plan 4.2). */
	public const MAX_FAILURES = 2;

	/**
	 * The queued action's arguments for one planned reminder. subscription_id
	 * comes first, so the queue can be searched by it.
	 *
	 * @param array{kind:string,event:string,send_on:?string,rules:list<string>,status:string} $planned
	 * @return array{subscription_id:int,kind:string,event:string,planned_for:string,rule_ids:list<string>}
	 */
	public static function args( int $subscription_id, array $planned ): array {
		$rules = $planned['rules'];
		sort( $rules );

		return array(
			'subscription_id' => $subscription_id,
			'kind'            => $planned['kind'],
			'event'           => $planned['event'],
			'planned_for'     => (string) $planned['send_on'],
			'rule_ids'        => array_values( array_unique( $rules ) ),
		);
	}

	/** The identity of a reminder across replans: its kind and the event's date. */
	public static function done_key( string $kind, string $event ): string {
		return $kind . '|' . $event;
	}

	/**
	 * Is this planned email already final?
	 *
	 * @param array{kind:string,event:string,rules:list<string>,latest?:string,earliest?:string} $planned
	 * @param list<string|array{key:string,day:?string,rules:list<string>}> $done Each final step: its
	 *        done_key(), the day it was sent (null when it was skipped or closed) and its rules.
	 *        A bare key stands for every email of that kind and date.
	 */
	public static function covered( array $planned, array $done ): bool {
		$key = self::done_key( $planned['kind'], $planned['event'] );
		foreach ( $done as $d ) {
			if ( is_string( $d ) ) {
				if ( $d === $key ) {
					return true;
				}
				continue;
			}
			if ( $d['key'] !== $key ) {
				continue;
			}
			if ( array() === $d['rules'] || array() === array_diff( $planned['rules'], $d['rules'] ) ) {
				return true;
			}
			if ( null !== $d['day'] && isset( $planned['earliest'], $planned['latest'] ) && $d['day'] >= $planned['earliest'] && $d['day'] <= $planned['latest'] ) {
				return true;
			}
		}

		return false;
	}

	/** The key one email's own attempts are kept under, when a date owes more than one. */
	public static function attempt_key( string $kind, string $event, array $rules ): string {
		sort( $rules );

		return self::done_key( $kind, $event ) . '|' . implode( ',', array_unique( $rules ) );
	}

	/**
	 * Split a plan into the reminders to queue, the too-late ones to record, and
	 * those whose window closed on retries, leaving out any already final.
	 *
	 * After a failed or retryable attempt the next one is no earlier than the
	 * following day (plan 4.2), and never past the window's last day. A send that
	 * failed twice is final.
	 *
	 * @param list<array{kind:string,event:string,send_on:?string,latest:string,rules:list<string>,status:string}> $plan
	 * @param list<string|array{key:string,day:?string,rules:list<string>}> $done Every step already final (covered()).
	 * @param array<string,array{failed:int,last_day:string}> $attempts By done_key() and by attempt_key():
	 *        failed sends and the last attempt's day.
	 * @return array{queue:list<array>,too_late:list<array>,closed:list<array>}
	 */
	public static function wanted( int $subscription_id, array $plan, array $done, array $attempts = array() ): array {
		$out    = array(
			'queue'    => array(),
			'too_late' => array(),
			'closed'   => array(),
		);
		$emails = array_count_values( array_map( static fn( array $p ): string => self::done_key( $p['kind'], $p['event'] ), $plan ) );
		foreach ( $plan as $p ) {
			$key = self::done_key( $p['kind'], $p['event'] );
			if ( self::covered( $p, $done ) ) {
				continue;
			}
			if ( 'planned' !== $p['status'] ) {
				$out['too_late'][] = $p;
				continue;
			}
			if ( $emails[ $key ] > 1 ) {
				$key = self::attempt_key( $p['kind'], $p['event'], $p['rules'] );
			}
			if ( isset( $attempts[ $key ] ) ) {
				$a = $attempts[ $key ];
				if ( $a['failed'] >= self::MAX_FAILURES ) {
					$out['closed'][] = $p + array( 'after' => 'two_failures' );
					continue;
				}
				$earliest = ( new DateTimeImmutable( $a['last_day'] ) )->modify( '+1 day' )->format( 'Y-m-d' );
				if ( $earliest > $p['latest'] ) {
					$out['closed'][] = $p + array( 'after' => 'window_closed' );
					continue;
				}
				$p['send_on'] = max( (string) $p['send_on'], $earliest );
			}
			$out['queue'][] = self::args( $subscription_id, $p );
		}

		return $out;
	}

	/**
	 * @param list<array> $want Arguments from args().
	 * @param list<array> $have Arguments of the actions already queued.
	 * @return array{add:list<array>,remove:list<array>,keep:list<array>}
	 */
	public static function diff( array $want, array $have ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- the engine is pure (ArchitectureTest): no WordPress functions.
		$key  = static fn( array $a ): string => (string) json_encode( self::normal( $a ) );
		$want = array_column( array_map( static fn( array $a ): array => array( $key( $a ), $a ), $want ), 1, 0 );
		$have = array_column( array_map( static fn( array $a ): array => array( $key( $a ), $a ), $have ), 1, 0 );

		return array(
			'add'    => array_values( array_diff_key( $want, $have ) ),
			'remove' => array_values( array_diff_key( $have, $want ) ),
			'keep'   => array_values( array_intersect_key( $have, $want ) ),
		);
	}

	/** Field order and types as args() makes them, whatever the queue gave back. */
	private static function normal( array $a ): array {
		$rules = array_map( 'strval', (array) ( $a['rule_ids'] ?? array() ) );
		sort( $rules );

		return array(
			'subscription_id' => (int) ( $a['subscription_id'] ?? 0 ),
			'kind'            => (string) ( $a['kind'] ?? '' ),
			'event'           => (string) ( $a['event'] ?? '' ),
			'planned_for'     => (string) ( $a['planned_for'] ?? '' ),
			'rule_ids'        => array_values( array_unique( $rules ) ),
		);
	}
}
