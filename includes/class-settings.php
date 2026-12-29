<?php
/**
 * The merchant's settings, one autoloaded option with defaults. The settings
 * screen (Phase 5) writes it; everything else reads through get().
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Settings {

	public const OPTION = 'remindproof_settings';

	public const DEFAULTS = array(
		// How to cancel, in the disclosure's {cancel_how} (plan 3.3).
		'cancel_how'          => 'You can cancel at any time in My Account.',
		// IP at consent: by_country (full for US, anonymised for EEA, UK, CH), full, anonymised, none.
		'ip_mode'             => 'by_country',
		// Years a consent record is kept from consent; never below 3 (CA 17602(a)(6), plan 3.3).
		'retention_years'     => 3,
		// Rule id => enabled, overriding each row's default (plan 3.2).
		'rules'               => array(),
		// Refuse any subscription order without a tick, including express wallets, which never
		// see the box (plan 8.3 item 6: off by default; on, wallet checkout stops for subscriptions).
		'require_consent'     => false,
		// Every notice names a way to reach the business (CA 17602(a)(8)). Empty: the store's email
		// "From" address under WooCommerce, Settings, Emails.
		'business_contact'    => '',
		// Shown in a reminder when one of its rules expects phone or mail handling (needs_offline).
		'offline_instruction' => '',
		// ME 1210-C: the refund policy, for the {refund_policy} field.
		'refund_policy'       => '',
		// Remindproof sends the renewal and trial reminders a rule asks for, in place of WooCommerce
		// Subscriptions' own (plan 3.4). Off: WooCommerce Subscriptions sends them as set, and
		// Remindproof sends only the yearly notice.
		'takeover'            => true,
		// The German cancellation button (§312k BGB): on, off, or auto (on for a store based in Germany).
		'de_button'           => 'auto',
		// Treat every US customer by the strictest enabled rule (plan 3.2).
		'strictest_for_us'    => false,
	);

	/** @return array<string,mixed> */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array_merge( self::DEFAULTS, $saved );
		if ( ! isset( $saved['cancel_how'] ) && function_exists( '__' ) ) {
			// The default in the site's language until the merchant writes their own.
			$out['cancel_how'] = __( 'You can cancel at any time in My Account.', 'remindproof' );
		}

		return $out;
	}

	public const IP_MODES  = array( 'by_country', 'full', 'anonymised', 'none' );
	public const DE_BUTTON = array( 'auto', 'on', 'off' );
	private const TEXTS    = array(
		'cancel_how'          => 500,
		'business_contact'    => 200,
		'offline_instruction' => 500,
		'refund_policy'       => 2000,
	);
	// The Settings screen's switches only: strictest_for_us is the Rules screen's, and an absent box must not clear it.
	private const SWITCHES = array( 'require_consent', 'takeover' );

	/**
	 * The Settings screen's fields, checked: the values to save and, for anything
	 * refused, why. A refused field keeps its saved value. Rule choices are saved
	 * by save_rules(), not here.
	 *
	 * @param array<string,mixed> $in The posted fields.
	 * @return array{settings:array<string,mixed>,errors:list<string>}
	 */
	public static function sanitize( array $in ): array {
		$out    = self::get();
		$errors = array();
		foreach ( self::TEXTS as $key => $max ) {
			if ( isset( $in[ $key ] ) ) {
				$value = trim( sanitize_textarea_field( (string) $in[ $key ] ) );
				if ( mb_strlen( $value ) > $max ) {
					/* translators: 1: field, 2: characters. */
					$errors[] = sprintf( __( '%1$s is longer than %2$d characters; it was not changed.', 'remindproof' ), $key, $max );
				} else {
					$out[ $key ] = $value;
				}
			}
		}
		if ( '' === trim( (string) $out['cancel_how'] ) ) {
			$out['cancel_how'] = __( 'You can cancel at any time in My Account.', 'remindproof' );
			$errors[]          = __( 'How to cancel cannot be empty: the checkout text needs it. The default was kept.', 'remindproof' );
		}
		foreach ( self::SWITCHES as $key ) {
			$out[ $key ] = ! empty( $in[ $key ] );
		}
		foreach ( array(
			'ip_mode'   => self::IP_MODES,
			'de_button' => self::DE_BUTTON,
		) as $key => $allowed ) {
			if ( ! isset( $in[ $key ] ) ) {
				continue;
			}
			if ( in_array( $in[ $key ], $allowed, true ) ) {
				$out[ $key ] = (string) $in[ $key ];
			} else {
				/* translators: %s: setting name. */
				$errors[] = sprintf( __( 'Unknown value for %s; it was not changed.', 'remindproof' ), $key );
			}
		}
		if ( isset( $in['retention_years'] ) ) {
			$years = (int) $in['retention_years'];
			if ( $years < Remindproof_Retention::MIN_YEARS_FROM_CONSENT || $years > 20 ) {
				/* translators: %d: minimum years. */
				$errors[] = sprintf( __( 'Records are kept at least %d years from consent (California 17602(a)(6)); the retention was not changed.', 'remindproof' ), Remindproof_Retention::MIN_YEARS_FROM_CONSENT );
			} else {
				$out['retention_years'] = $years;
			}
		}

		return array(
			'settings' => $out,
			'errors'   => $errors,
		);
	}

	/**
	 * The Rules screen's choices. An unverified (U) rule is turned on only with its
	 * confirmation box ticked; without it, it stays off and the reason is given.
	 *
	 * @param array<string,mixed> $on      Rule id => anything, for the rules ticked on.
	 * @param array<string,mixed> $confirm Rule id => anything, for the unverified rules confirmed.
	 * @return array{rules:array<string,bool>,errors:list<string>}
	 */
	public static function sanitize_rules( Remindproof_Rule_Table $table, array $on, array $confirm ): array {
		$rules  = array();
		$errors = array();
		foreach ( $table->all() as $id => $rule ) {
			$want = isset( $on[ $id ] );
			if ( $want && ! $rule->is_verified() && ! isset( $confirm[ $id ] ) ) {
				/* translators: %s: rule id. */
				$errors[] = sprintf( __( '%s is not verified and stays off: tick the box that says you have read why.', 'remindproof' ), $id );
				$want     = false;
			}
			// Only choices that differ from the row's default are stored.
			if ( $want !== $rule->enabled_by_default ) {
				$rules[ $id ] = $want;
			}
		}

		return array(
			'rules'  => $rules,
			'errors' => $errors,
		);
	}

	/** The IP stored for a customer in this country, under the setting. */
	public static function ip_mode_for( string $country ): string {
		$mode = (string) self::get()['ip_mode'];

		return 'by_country' === $mode ? Remindproof_Consent_Record::default_ip_mode( $country ) : $mode;
	}
}
