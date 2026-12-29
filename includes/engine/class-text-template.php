<?php
/**
 * An editable text with merge fields: the checkout disclosure and the reminder
 * emails (plan 3.3).
 *
 * The check is mechanical presence only. A template must contain the fields its
 * kind needs, or it cannot be activated; whether the wording is adequate is a
 * lawyer's call, not this class's. A field name it does not know is an error,
 * so a typo ({prcie}) fails at save instead of printing braces to a customer.
 *
 * Fields are written {name}. Rendering substitutes the values it is given; the
 * caller escapes them for the output it builds (HTML, email, plain text).
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Text_Template {

	/** Every field a template may use. */
	public const FIELDS = array(
		'product',          // The subscription's product names.
		'price',            // Recurring amount with currency, as the store formats it.
		'period',           // Like every month, or every 2 years.
		'first_renewal',    // The first date the customer is charged after checkout.
		'renewal_date',     // The date the reminder is about.
		'trial_end',        // The day a trial ends.
		'cancel_how',       // How to cancel, in words.
		'cancel_link',      // The cancel page's URL.
		'business_name',
		'business_contact', // An email address or phone number for the business.
		'refund_policy',    // ME 1210-C: the refund policy, for covered products.
	);

	/**
	 * What each kind must contain (plan 3.3 and 1.5). The disclosure: price, period
	 * and how to cancel. Every notice: a cancel link and the business's contact
	 * details (CA 17602(a)(8)), plus what it is about.
	 */
	public const REQUIRED = array(
		'disclosure'       => array( 'price', 'period', 'cancel_how' ),
		// The yearly notice rides on a renewal notice for the same day (Reminder_Plan), and CA 17602(h)
		// asks it to state the frequency, so a renewal notice always carries the period.
		'renewal_reminder' => array( 'product', 'price', 'period', 'renewal_date', 'cancel_link', 'business_contact' ),
		'trial_reminder'   => array( 'product', 'price', 'trial_end', 'cancel_link', 'business_contact' ),
		'annual_reminder'  => array( 'product', 'price', 'period', 'cancel_link', 'business_contact' ),
	);

	private const PATTERN = '/\{([a-z_]+)\}/';

	private function __construct(
		public readonly string $kind,
		public readonly string $body
	) {}

	/**
	 * @throws InvalidArgumentException On an unknown kind.
	 */
	public static function of( string $kind, string $body ): self {
		if ( ! isset( self::REQUIRED[ $kind ] ) ) {
			throw new InvalidArgumentException( "Unknown text kind '{$kind}'." );
		}

		return new self( $kind, $body );
	}

	/** @return list<string> Every field name the body uses, in order, once each. */
	public function fields(): array {
		preg_match_all( self::PATTERN, $this->body, $m );

		return array_values( array_unique( $m[1] ) );
	}

	/**
	 * Why the template cannot be activated, in plain words; empty when it can.
	 *
	 * @return list<string>
	 */
	public function problems(): array {
		$out = array();
		if ( '' === trim( $this->body ) ) {
			$out[] = 'The text is empty.';
		}
		foreach ( array_diff( $this->fields(), self::FIELDS ) as $unknown ) {
			$out[] = "Unknown field {{$unknown}}.";
		}
		foreach ( array_diff( self::REQUIRED[ $this->kind ], $this->fields() ) as $missing ) {
			$out[] = "Missing the required field {{$missing}}.";
		}

		return $out;
	}

	public function can_activate(): bool {
		return array() === $this->problems();
	}

	/** The identity of the exact words, for the consent record and the texts table. */
	public function sha256(): string {
		return hash( 'sha256', $this->body );
	}

	/**
	 * The body with each field replaced by its value. A field with no value is left
	 * as written, so a missing value is visible in a preview instead of silently blank.
	 *
	 * @param array<string,string> $values
	 */
	public function render( array $values ): string {
		return (string) preg_replace_callback(
			self::PATTERN,
			static fn( array $m ): string => array_key_exists( $m[1], $values ) ? (string) $values[ $m[1] ] : $m[0],
			$this->body
		);
	}

	/**
	 * The fields this template uses that the values do not supply. A sender refuses
	 * to send while this is not empty.
	 *
	 * @param array<string,string> $values
	 * @return list<string>
	 */
	public function unfilled( array $values ): array {
		return array_values( array_diff( $this->fields(), array_keys( array_filter( $values, static fn( $v ): bool => '' !== trim( (string) $v ) ) ) ) );
	}
}
