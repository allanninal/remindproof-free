<?php
/**
 * One consent record (plan 3.3) as a value: its canonical form and the hash
 * over it, so a changed row is detectable. Detectable, not tamper-proof: an
 * administrator with database access can rewrite a row and its hash together,
 * and the readme says so.
 *
 * Also the IP handling the plan sets: full, anonymised (IPv4 last octet, IPv6
 * last 80 bits) or not stored, chosen by the customer's country by default.
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Consent_Record {

	/** The fields the hash covers, in this order. Never reorder: old hashes would stop matching. */
	public const HASHED = array(
		'subscription_id',
		'order_id',
		'user_id',
		'consented_at',
		'status',
		'channel',
		'text_version',
		'text_hash',
		'text_snapshot',
		'country',
		'state',
		'recurring_amount',
		'currency',
		'billing_period',
		'billing_interval',
		'trial_end',
		'ip',
		'user_agent',
	);

	public const STATUSES = array( 'given', 'missing' );
	public const CHANNELS = array( 'classic', 'block', 'express', 'admin', 'rest', 'import' );

	/** EEA, UK and Switzerland: anonymised by default (plan 3.3, owner decision 8.3 item 5). */
	public const ANONYMISE_BY_DEFAULT = array(
		'AT',
		'BE',
		'BG',
		'HR',
		'CY',
		'CZ',
		'DK',
		'EE',
		'FI',
		'FR',
		'DE',
		'GR',
		'HU',
		'IE',
		'IT',
		'LV',
		'LT',
		'LU',
		'MT',
		'NL',
		'PL',
		'PT',
		'RO',
		'SK',
		'SI',
		'ES',
		'SE',
		'IS',
		'LI',
		'NO',
		'GB',
		'CH',
	);

	/**
	 * The row's fields in the canonical order, every value a string, so the same
	 * record hashes the same in PHP and after a database round trip.
	 *
	 * @param array<string,mixed> $row
	 * @throws InvalidArgumentException On an unknown status or channel.
	 */
	public static function canonical( array $row ): string {
		if ( ! in_array( (string) ( $row['status'] ?? '' ), self::STATUSES, true ) ) {
			throw new InvalidArgumentException( 'Unknown consent status.' );
		}
		if ( ! in_array( (string) ( $row['channel'] ?? '' ), self::CHANNELS, true ) ) {
			throw new InvalidArgumentException( 'Unknown consent channel.' );
		}
		$out = array();
		foreach ( self::HASHED as $field ) {
			$out[ $field ] = null === ( $row[ $field ] ?? null ) ? '' : (string) $row[ $field ];
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- the engine is pure (ArchitectureTest): no WordPress functions.
		return (string) json_encode( $out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/** @param array<string,mixed> $row */
	public static function hash( array $row ): string {
		return hash( 'sha256', self::canonical( $row ) );
	}

	/** @param array<string,mixed> $row A row read back, including record_hash. */
	public static function verify( array $row ): bool {
		return hash_equals( (string) ( $row['record_hash'] ?? '' ), self::hash( $row ) );
	}

	/**
	 * The stored form of an IP address under a mode: full, anonymised or none.
	 * Anything that is not an IP address is stored as empty, never as given.
	 */
	public static function ip_for_storage( string $ip, string $mode ): string {
		$ip = trim( $ip );
		if ( 'none' === $mode || false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		if ( 'full' === $mode ) {
			return $ip;
		}
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return (string) preg_replace( '/\.\d+$/', '.0', $ip );
		}
		// IPv6: keep the first 48 bits, zero the last 80.
		$bin = (string) inet_pton( $ip );

		return (string) inet_ntop( substr( $bin, 0, 6 ) . str_repeat( "\0", 10 ) );
	}

	/** The default IP mode for a billing country (plan 3.3): anonymised in Europe, full elsewhere. */
	public static function default_ip_mode( string $country ): string {
		return in_array( strtoupper( $country ), self::ANONYMISE_BY_DEFAULT, true ) ? 'anonymised' : 'full';
	}
}
