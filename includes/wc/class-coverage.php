<?php
/**
 * How many live subscriptions have consent on file, and how the rest came in
 * (plan 3.3: "a merchant-facing warning lists the number of subscriptions
 * without consent and the channels they came through"). The Overview screen
 * (Phase 5) shows it; it never invents a record.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

/*
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- computed on the screen that shows it.
 */

final class Remindproof_Coverage {

	public const LIVE = array( 'active', 'on-hold', 'pending-cancel' );

	/**
	 * @return array{live:int,given:int,missing:int,none:int,missing_by_channel:array<string,int>}
	 *         none: a live subscription with no record at all (created in the admin, imported,
	 *         or from before Remindproof was installed).
	 */
	public static function summary(): array {
		global $wpdb;

		$ids = array_map(
			'intval',
			array_keys(
				wcs_get_subscriptions(
					array(
						'subscriptions_per_page' => -1,
						'subscription_status'    => self::LIVE,
					)
				)
			)
		);
		$out = array(
			'live'               => count( $ids ),
			'given'              => 0,
			'missing'            => 0,
			'none'               => 0,
			'missing_by_channel' => array(),
		);
		if ( array() === $ids ) {
			return $out;
		}
		// The latest record per subscription decides.
		$rows   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT c.subscription_id, c.status, c.channel FROM %i c INNER JOIN (SELECT subscription_id, MAX(id) AS id FROM %i GROUP BY subscription_id) l ON l.id = c.id', Remindproof_Schema::table( 'consent' ), Remindproof_Schema::table( 'consent' ) ), ARRAY_A );
		$latest = array();
		foreach ( $rows as $r ) {
			$latest[ (int) $r['subscription_id'] ] = $r;
		}
		foreach ( $ids as $id ) {
			$r = $latest[ $id ] ?? null;
			if ( null === $r ) {
				++$out['none'];
			} elseif ( 'given' === $r['status'] ) {
				++$out['given'];
			} else {
				++$out['missing'];
				$out['missing_by_channel'][ $r['channel'] ] = ( $out['missing_by_channel'][ $r['channel'] ] ?? 0 ) + 1;
			}
		}

		return $out;
	}
}
