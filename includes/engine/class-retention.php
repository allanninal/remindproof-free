<?php
/**
 * How long a consent record is kept (plan 3.3): at least three years from the
 * consent, and at least one year after the subscription ended, whichever is
 * later (CA 17602(a)(6)). A store can lengthen the three years, never shorten
 * them. While the subscription runs, there is no end date yet, so the record is
 * kept.
 *
 * Pure: no WordPress, no clock (now is passed in), no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Retention {

	public const MIN_YEARS_FROM_CONSENT = 3;
	public const MIN_YEARS_AFTER_END    = 1;

	/**
	 * The first day the record may be anonymised or purged, or null while it must be kept
	 * (the subscription has not ended).
	 *
	 * @param int $years_from_consent The store's setting; anything below the minimum counts as the minimum.
	 */
	public static function keep_until( DateTimeImmutable $consented, ?DateTimeImmutable $ended, bool $still_running, int $years_from_consent = self::MIN_YEARS_FROM_CONSENT ): ?DateTimeImmutable {
		if ( $still_running ) {
			return null;
		}
		$years = max( self::MIN_YEARS_FROM_CONSENT, $years_from_consent );
		$from  = Remindproof_Applicability::add_months( $consented, 12 * $years );
		// An ended subscription whose end date is unknown is treated as ending at consent.
		$after = Remindproof_Applicability::add_months( $ended ?? $consented, 12 * self::MIN_YEARS_AFTER_END );

		return max( $from, $after );
	}

	public static function may_release( DateTimeImmutable $consented, ?DateTimeImmutable $ended, bool $still_running, DateTimeImmutable $now, int $years_from_consent = self::MIN_YEARS_FROM_CONSENT ): bool {
		$until = self::keep_until( $consented, $ended, $still_running, $years_from_consent );

		return null !== $until && $now >= $until;
	}
}
