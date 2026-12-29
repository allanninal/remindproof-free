<?php
/**
 * A reminder window: the days before an event (a renewal, a trial's end, a
 * cancellation deadline) on which a notice may be sent, both edges inclusive.
 * min_days is the late edge (closest to the event), max_days the early edge.
 *
 * Several rules at once (plan 3.2): intersect their windows; if the result is
 * not empty, one email inside it covers them all.
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Window {

	/**
	 * @throws InvalidArgumentException When the window is empty or starts before day 0.
	 */
	public function __construct(
		public readonly int $min_days,
		public readonly int $max_days
	) {
		if ( $min_days < 0 || $max_days < $min_days ) {
			throw new InvalidArgumentException( "A window must satisfy 0 <= min <= max, got {$min_days} to {$max_days}." );
		}
	}

	public function contains( int $days_before ): bool {
		return $days_before >= $this->min_days && $days_before <= $this->max_days;
	}

	/** The days both windows allow, or null when none. */
	public function intersect( self $other ): ?self {
		$min = max( $this->min_days, $other->min_days );
		$max = min( $this->max_days, $other->max_days );

		return $min <= $max ? new self( $min, $max ) : null;
	}

	/**
	 * The intersection of every window given, or null when they share no day.
	 *
	 * @param list<self> $windows At least one.
	 * @throws InvalidArgumentException When given no windows.
	 */
	public static function intersect_all( array $windows ): ?self {
		if ( array() === $windows ) {
			throw new InvalidArgumentException( 'No windows to intersect.' );
		}
		$out = array_shift( $windows );
		foreach ( $windows as $w ) {
			$out = $out->intersect( $w );
			if ( null === $out ) {
				return null;
			}
		}

		return $out;
	}

	/**
	 * The send day for a window shared by several rules: the latest of their own
	 * targets that the window allows, but never closer to the event than the retry
	 * margin. When the window is too narrow for the margin, its early edge.
	 *
	 * @param list<int> $preferred Each rule's own target_days.
	 */
	public function choose_target( array $preferred, int $margin ): int {
		$floor = $this->min_days + $margin;
		if ( $floor > $this->max_days ) {
			return $this->max_days;
		}
		$fits = array_filter( $preferred, fn( int $d ): bool => $d >= $floor && $d <= $this->max_days );

		return array() === $fits ? $floor : min( $fits );
	}

	/** True when, with this many days left before the event, the window has already closed. */
	public function is_too_late( int $days_left ): bool {
		return $days_left < $this->min_days;
	}

	public function __toString(): string {
		return "{$this->min_days} to {$this->max_days} days";
	}
}
