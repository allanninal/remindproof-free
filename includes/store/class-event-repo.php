<?php
/**
 * The event log (plan 3.4, 3.6): append-only, one row per thing that happened.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

/*
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- an append-only log.
 */

final class Remindproof_Event_Repo {

	/** @param array<string,mixed> $detail No personal data: ids and reasons only. */
	public static function log( int $subscription_id, string $kind, array $detail = array(), string $actor = 'system' ): void {
		global $wpdb;

		$wpdb->insert(
			Remindproof_Schema::table( 'events' ),
			array(
				'logged_at'       => gmdate( 'Y-m-d H:i:s' ),
				'subscription_id' => $subscription_id,
				'kind'            => $kind,
				'actor'           => $actor,
				'detail'          => wp_json_encode( $detail ),
			)
		);
	}

	/**
	 * A reminder's step: scheduled, unscheduled, skipped_too_late, sent, failed.
	 * planned_for is the date of the event the reminder is about (the renewal or
	 * the trial's end), so every step of one reminder shares it.
	 *
	 * @param list<string>        $rule_ids
	 * @param array<string,mixed> $detail No personal data: ids, dates and reasons only.
	 */
	public static function log_reminder( int $subscription_id, string $kind, string $reminder, string $event, array $rule_ids, array $detail = array(), string $owner = 'remindproof' ): void {
		global $wpdb;

		$wpdb->insert(
			Remindproof_Schema::table( 'events' ),
			array(
				'logged_at'       => gmdate( 'Y-m-d H:i:s' ),
				'subscription_id' => $subscription_id,
				'kind'            => $kind,
				'reminder'        => $reminder,
				'owner'           => $owner,
				'planned_for'     => $event,
				'rule_ids'        => wp_json_encode( array_values( $rule_ids ) ),
				'actor'           => 'system',
				'detail'          => wp_json_encode( $detail ),
			)
		);
	}

	/**
	 * Reminder-and-event keys (Remindproof_Schedule_Diff::done_key) with a step of these kinds.
	 *
	 * @param list<string> $kinds
	 * @return list<string>
	 */
	public static function reminder_keys( int $subscription_id, array $kinds ): array {
		global $wpdb;

		$in = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one placeholder per kind, built above.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT reminder, planned_for FROM %i WHERE subscription_id = %d AND kind IN ({$in})", Remindproof_Schema::table( 'events' ), $subscription_id, ...$kinds ), ARRAY_A );

		return array_map( static fn( array $r ): string => Remindproof_Schedule_Diff::done_key( (string) $r['reminder'], (string) $r['planned_for'] ), $rows );
	}

	/**
	 * Every reminder step that is final, as Remindproof_Schedule_Diff::covered() reads it:
	 * the key, the store day it was sent (null for a skip or a closed window) and the rules.
	 *
	 * @param list<string> $kinds
	 * @return list<array{key:string,day:?string,rules:list<string>}>
	 */
	public static function done( int $subscription_id, array $kinds ): array {
		global $wpdb;

		$in = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one placeholder per kind, built above.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, reminder, planned_for, logged_at, rule_ids FROM %i WHERE subscription_id = %d AND kind IN ({$in}) ORDER BY id", Remindproof_Schema::table( 'events' ), $subscription_id, ...$kinds ), ARRAY_A );

		return array_map(
			static fn( array $r ): array => array(
				'key'   => Remindproof_Schedule_Diff::done_key( (string) $r['reminder'], (string) $r['planned_for'] ),
				'day'   => 'sent' === $r['kind'] ? wp_date( 'Y-m-d', (int) strtotime( $r['logged_at'] . ' UTC' ) ) : null,
				'rules' => array_map( 'strval', (array) json_decode( (string) $r['rule_ids'], true ) ),
			),
			$rows
		);
	}

	/**
	 * Attempts that may be tried again, by reminder: how many sends failed and the
	 * store day of the last failed or retryable attempt (Remindproof_Schedule_Diff::wanted()).
	 *
	 * @return array<string,array{failed:int,last_day:string}>
	 */
	public static function attempts( int $subscription_id ): array {
		global $wpdb;

		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, reminder, planned_for, logged_at, detail, rule_ids FROM %i WHERE subscription_id = %d AND kind IN ('failed', 'skipped') ORDER BY id", Remindproof_Schema::table( 'events' ), $subscription_id ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$detail = json_decode( (string) $r['detail'], true );
			if ( 'skipped' === $r['kind'] && ! in_array( $detail['reason'] ?? '', Remindproof_Reminder_Outcomes::RETRYABLE, true ) ) {
				continue;
			}
			$rules = array_map( 'strval', (array) json_decode( (string) $r['rule_ids'], true ) );
			foreach ( array(
				Remindproof_Schedule_Diff::done_key( (string) $r['reminder'], (string) $r['planned_for'] ),
				Remindproof_Schedule_Diff::attempt_key( (string) $r['reminder'], (string) $r['planned_for'], $rules ),
			) as $key ) {
				$out[ $key ] = array(
					'failed'   => ( $out[ $key ]['failed'] ?? 0 ) + ( 'failed' === $r['kind'] ? 1 : 0 ),
					'last_day' => wp_date( 'Y-m-d', (int) strtotime( $r['logged_at'] . ' UTC' ) ),
				);
			}
		}

		return $out;
	}

	/**
	 * How many events of each kind since a time, for the Overview.
	 *
	 * @param list<string> $kinds
	 * @return array<string,int>
	 */
	public static function counts_since( string $since_gmt, array $kinds ): array {
		global $wpdb;

		$in = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one placeholder per kind, built above.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kind, COUNT(*) AS n FROM %i WHERE logged_at >= %s AND kind IN ({$in}) GROUP BY kind", Remindproof_Schema::table( 'events' ), $since_gmt, ...$kinds ), ARRAY_A );
		$out  = array_fill_keys( $kinds, 0 );
		foreach ( $rows as $r ) {
			$out[ (string) $r['kind'] ] = (int) $r['n'];
		}

		return $out;
	}

	/**
	 * The latest events of one kind, any subscription, newest first.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function latest( string $kind, string $since_gmt, int $limit ): array {
		global $wpdb;

		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE kind = %s AND logged_at >= %s ORDER BY id DESC LIMIT %d', Remindproof_Schema::table( 'events' ), $kind, $since_gmt, $limit ), ARRAY_A );
	}

	/**
	 * The latest events of these kinds, any subscription, newest first.
	 *
	 * @param list<string> $kinds
	 * @return list<array<string,mixed>>
	 */
	public static function recent( array $kinds, int $limit ): array {
		global $wpdb;

		$in = implode( ',', array_fill( 0, count( $kinds ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one placeholder per kind, built above.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE kind IN ({$in}) ORDER BY id DESC LIMIT %d", Remindproof_Schema::table( 'events' ), ...array_merge( $kinds, array( $limit ) ) ), ARRAY_A );
	}

	/** @return list<array<string,mixed>> */
	public static function for_subscription( int $subscription_id, string $kind = '' ): array {
		global $wpdb;

		$t = Remindproof_Schema::table( 'events' );

		return (array) ( '' === $kind
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d ORDER BY id', $t, $subscription_id ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d AND kind = %s ORDER BY id', $t, $subscription_id, $kind ), ARRAY_A ) );
	}
}
