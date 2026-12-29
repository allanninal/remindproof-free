<?php
/**
 * One row of the rule table (plan 3.2), checked on construction.
 *
 * A row that would mislead fails here, not on a merchant's screen: no cite, an
 * unknown grade, a reminder without a window, or a target too close to the
 * window's late edge to retry a failed send.
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Rule {

	public const KINDS          = array( 'consent', 'renewal_reminder', 'trial_reminder', 'annual_reminder', 'cancel_online', 'offer_rule' );
	public const WINDOWED_KINDS = array( 'renewal_reminder', 'trial_reminder' );
	public const GRADES         = array( 'V1', 'V2', 'L', 'U' );
	/** What an offer_rule does to save offers (Remindproof_Offer_Gate). */
	public const OFFER_MODES = array( 'ask_first', 'never' );
	/** Days a target must keep from the window's late edge, so a failed send can be retried inside it. */
	public const RETRY_MARGIN = 3;

	/**
	 * @param array<string,mixed> $applies_when
	 */
	private function __construct(
		public readonly string $id,
		public readonly string $jurisdiction,
		public readonly string $kind,
		public readonly ?Remindproof_Window $window,
		public readonly ?int $target_days,
		public readonly array $applies_when,
		public readonly ?string $superseded_by,
		public readonly string $cite,
		public readonly string $source_grade,
		public readonly string $verified_on,
		public readonly bool $enabled_by_default,
		public readonly bool $needs_offline,
		public readonly string $note_for_merchant,
		public readonly ?string $offer_mode = null
	) {}

	/**
	 * @param array<string,mixed> $row One row as decoded from includes/rules/*.json.
	 * @throws InvalidArgumentException When the row is incomplete or contradicts itself.
	 */
	public static function from_array( array $row ): self {
		$id = (string) ( $row['id'] ?? '' );
		if ( '' === $id ) {
			throw new InvalidArgumentException( 'A rule row has no id.' );
		}
		$kind = (string) ( $row['kind'] ?? '' );
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			throw new InvalidArgumentException( "Rule {$id}: unknown kind '{$kind}'." );
		}
		$grade = (string) ( $row['source_grade'] ?? '' );
		if ( ! in_array( $grade, self::GRADES, true ) ) {
			throw new InvalidArgumentException( "Rule {$id}: unknown source grade '{$grade}'." );
		}
		$cite = trim( (string) ( $row['cite'] ?? '' ) );
		if ( '' === $cite ) {
			throw new InvalidArgumentException( "Rule {$id}: no cite." );
		}
		$verified_on = (string) ( $row['verified_on'] ?? '' );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $verified_on ) ) {
			throw new InvalidArgumentException( "Rule {$id}: verified_on must be a YYYY-MM-DD date." );
		}
		$enabled = (bool) ( $row['enabled_by_default'] ?? false );
		if ( $enabled && 'U' === $grade ) {
			throw new InvalidArgumentException( "Rule {$id}: an unverified (U) row cannot be enabled by default." );
		}
		$jurisdiction = (string) ( $row['jurisdiction'] ?? '' );
		if ( 1 !== preg_match( '/^[A-Z]{2}(-[A-Z]{2,3})?$/', $jurisdiction ) ) {
			throw new InvalidArgumentException( "Rule {$id}: jurisdiction '{$jurisdiction}' is not like US-CA or DE." );
		}

		$unknown = array_diff( array_keys( (array) ( $row['applies_when'] ?? array() ) ), Remindproof_Applicability::CONDITIONS );
		if ( array() !== $unknown ) {
			throw new InvalidArgumentException( "Rule {$id}: unknown condition '" . implode( "', '", $unknown ) . "'." );
		}

		$window = null;
		$target = isset( $row['target_days'] ) ? (int) $row['target_days'] : null;
		if ( in_array( $kind, self::WINDOWED_KINDS, true ) ) {
			if ( ! isset( $row['window_min_days'], $row['window_max_days'], $row['target_days'] ) ) {
				throw new InvalidArgumentException( "Rule {$id}: a {$kind} needs window_min_days, window_max_days and target_days." );
			}
			$window = new Remindproof_Window( (int) $row['window_min_days'], (int) $row['window_max_days'] );
			if ( ! $window->contains( (int) $target ) || $target < $window->min_days + self::RETRY_MARGIN ) {
				throw new InvalidArgumentException( "Rule {$id}: target_days {$target} must lie inside {$window} with " . self::RETRY_MARGIN . ' days of margin from the late edge.' );
			}
		} elseif ( 'annual_reminder' === $kind && ( null === $target || $target < 1 ) ) {
			throw new InvalidArgumentException( "Rule {$id}: an annual_reminder needs a positive target_days." );
		}
		$offer_mode = isset( $row['offer_mode'] ) ? (string) $row['offer_mode'] : null;
		if ( ( 'offer_rule' === $kind ) !== ( null !== $offer_mode ) || ( null !== $offer_mode && ! in_array( $offer_mode, self::OFFER_MODES, true ) ) ) {
			throw new InvalidArgumentException( "Rule {$id}: an offer_rule needs offer_mode, one of " . implode( ', ', self::OFFER_MODES ) . ', and no other kind may have one.' );
		}

		return new self(
			$id,
			$jurisdiction,
			$kind,
			$window,
			$target,
			(array) ( $row['applies_when'] ?? array() ),
			isset( $row['superseded_by'] ) ? (string) $row['superseded_by'] : null,
			$cite,
			$grade,
			$verified_on,
			$enabled,
			(bool) ( $row['needs_offline'] ?? false ),
			(string) ( $row['note_for_merchant'] ?? '' ),
			$offer_mode
		);
	}

	public function is_reminder(): bool {
		return in_array( $this->kind, array( 'renewal_reminder', 'trial_reminder', 'annual_reminder' ), true );
	}

	public function is_verified(): bool {
		return 'U' !== $this->source_grade;
	}
}
