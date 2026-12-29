<?php
/**
 * What the engine knows about one subscription. The WooCommerce layer fills it
 * from a WC_Subscription through CRUD getters; the engine only reads it.
 *
 * Dates are calendar days in the store's time zone, as DateTimeImmutable at
 * midnight. Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Subscription_Facts {

	public const PERIODS = array( 'day', 'week', 'month', 'year' );

	/**
	 * @param list<string> $categories Covered-category flags from the products (ME: online_service, health_club).
	 * @throws InvalidArgumentException On an unknown billing period or a non-positive interval.
	 */
	public function __construct(
		public readonly DateTimeImmutable $start,
		public readonly string $billing_period,
		public readonly int $billing_interval,
		public readonly ?DateTimeImmutable $trial_end,
		public readonly ?DateTimeImmutable $next_payment,
		public readonly string $billing_country,
		public readonly string $billing_state,
		public readonly string $billing_postcode = '',
		public readonly string $shipping_country = '',
		public readonly string $shipping_state = '',
		public readonly string $shipping_postcode = '',
		public readonly bool $is_business = false,
		public readonly array $categories = array()
	) {
		if ( ! in_array( $billing_period, self::PERIODS, true ) ) {
			throw new InvalidArgumentException( "Unknown billing period '{$billing_period}'." );
		}
		if ( $billing_interval < 1 ) {
			throw new InvalidArgumentException( 'The billing interval must be at least 1.' );
		}
	}

	/** The term in whole months: a year is 12; weeks and days count as 0 (shorter than any month rule). */
	public function term_months(): int {
		return match ( $this->billing_period ) {
			'year'  => 12 * $this->billing_interval,
			'month' => $this->billing_interval,
			default => 0,
		};
	}

	/** The term's length in days, counted from the start (a real calendar, so February is short). */
	public function term_days(): int {
		$end = $this->start->modify( "+{$this->billing_interval} {$this->billing_period}" );

		return (int) $this->start->diff( $end )->days;
	}

	public function has_trial(): bool {
		return null !== $this->trial_end && $this->trial_end > $this->start;
	}

	public function trial_days(): int {
		return $this->has_trial() ? (int) $this->start->diff( $this->trial_end )->days : 0;
	}
}
