<?php
/**
 * Consent records as CSV, JSON or a printable page for a dispute (plan 3.3).
 * No PDF in v1: the page prints to one.
 *
 * A CSV cell that a spreadsheet would run as a formula (=, +, -, @, tab, CR) is
 * prefixed with an apostrophe, because the text snapshot and the user agent
 * come from outside the store.
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Consent_Export {

	public const COLUMNS = array(
		'id',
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
		'record_hash',
		'hash_verifies',
	);

	/** @param list<array<string,mixed>> $rows */
	public static function csv( array $rows ): string {
		$lines = array( self::csv_line( self::COLUMNS ) );
		foreach ( $rows as $row ) {
			$lines[] = self::csv_line( array_map( static fn( string $c ): string => self::cell( $row, $c ), self::COLUMNS ) );
		}

		return implode( "\r\n", $lines ) . "\r\n";
	}

	/** @param list<array<string,mixed>> $rows */
	public static function json( array $rows ): string {
		$out = array();
		foreach ( $rows as $row ) {
			$item = array();
			foreach ( self::COLUMNS as $c ) {
				$item[ $c ] = 'hash_verifies' === $c ? Remindproof_Consent_Record::verify( $row ) : ( $row[ $c ] ?? null );
			}
			$out[] = $item;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- the engine is pure (ArchitectureTest): no WordPress functions.
		return (string) json_encode( $out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * A page a merchant can print or attach to a dispute: one section per record, the exact words,
	 * and whether the record's hash still matches.
	 *
	 * @param list<array<string,mixed>> $rows
	 */
	public static function html( array $rows, string $store_name ): string {
		$e   = static fn( $v ): string => htmlspecialchars( (string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		$out = '<!doctype html><html><head><meta charset="utf-8"><title>' . $e( $store_name ) . ' consent records</title>'
			. '<style>body{font:14px/1.5 system-ui,sans-serif;max-width:46rem;margin:2rem auto;padding:0 1rem}dt{font-weight:600}dd{margin:0 0 .5rem}blockquote{white-space:pre-line;border-left:3px solid #999;margin:.5rem 0;padding-left:1rem}section{border-top:1px solid #ccc;padding-top:1rem;margin-top:1rem}</style></head><body>'
			. '<h1>' . $e( $store_name ) . ': consent records</h1>';
		foreach ( $rows as $row ) {
			$ok   = Remindproof_Consent_Record::verify( $row );
			$out .= '<section><h2>Subscription #' . $e( $row['subscription_id'] ?? '' ) . '</h2><dl>';
			foreach ( array(
				'Status'       => $row['status'] ?? '',
				'Agreed at'    => ( $row['consented_at'] ?? '' ) . ' UTC',
				'Order'        => '#' . ( $row['order_id'] ?? '' ),
				'Checkout'     => $row['channel'] ?? '',
				'Location'     => trim( ( $row['state'] ?? '' ) . ' ' . ( $row['country'] ?? '' ) ),
				'Text version' => $row['text_version'] ?? '',
				'IP address'   => '' === (string) ( $row['ip'] ?? '' ) ? 'not stored' : $row['ip'],
				'Browser'      => $row['user_agent'] ?? '',
				'Record hash'  => ( $row['record_hash'] ?? '' ) . ( $ok ? ' (matches the record)' : ' (DOES NOT match the record: it was changed after it was written)' ),
			) as $label => $value ) {
				$out .= '<dt>' . $e( $label ) . '</dt><dd>' . $e( $value ) . '</dd>';
			}
			$out .= '</dl><p>The words shown to the customer:</p><blockquote>' . $e( $row['text_snapshot'] ?? '' ) . '</blockquote></section>';
		}

		return $out . '</body></html>';
	}

	private static function cell( array $row, string $column ): string {
		if ( 'hash_verifies' === $column ) {
			return Remindproof_Consent_Record::verify( $row ) ? 'yes' : 'no';
		}
		$v = (string) ( $row[ $column ] ?? '' );

		return '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ? "'" . $v : $v;
	}

	/** @param list<string> $cells */
	private static function csv_line( array $cells ): string {
		return implode( ',', array_map( static fn( string $c ): string => '"' . str_replace( '"', '""', $c ) . '"', $cells ) );
	}
}
