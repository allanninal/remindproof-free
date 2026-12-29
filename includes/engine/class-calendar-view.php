<?php
/**
 * The dry-run calendar's rows grouped for reading (plan 3.4, 3.8): by day, in
 * date order, with counts by status and by which system sends.
 *
 * Pure: no WordPress, no clock, no I/O (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Calendar_View {

	/**
	 * @param list<array{day:string,status:string,sender:string}> $rows
	 * @return array<string,list<array>> Day (Y-m-d) => its rows, earliest day first, the order within a day kept.
	 */
	public static function by_day( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			$out[ $r['day'] ][] = $r;
		}
		ksort( $out, SORT_STRING );

		return $out;
	}

	/**
	 * @param list<array{status:string,sender:string,queued?:bool}> $rows
	 * @return array{status:array<string,int>,sender:array<string,int>,not_queued:int}
	 */
	public static function summary( array $rows ): array {
		$out = array(
			'status'     => array(),
			'sender'     => array(),
			'not_queued' => 0,
		);
		foreach ( $rows as $r ) {
			$out['status'][ $r['status'] ] = ( $out['status'][ $r['status'] ] ?? 0 ) + 1;
			$out['sender'][ $r['sender'] ] = ( $out['sender'][ $r['sender'] ] ?? 0 ) + 1;
			if ( 'planned' === $r['status'] && 'remindproof' === $r['sender'] && ! ( $r['queued'] ?? false ) ) {
				++$out['not_queued'];
			}
		}
		ksort( $out['status'] );
		ksort( $out['sender'] );

		return $out;
	}
}
