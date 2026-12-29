<?php
/**
 * Consent records (plan 3.3): insert and read. No general update: a record is
 * evidence. The two later changes are both after the retention minimum and both
 * logged: anonymise() (the privacy eraser) and delete() (the purge).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

/*
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- records are read where shown.
 */

final class Remindproof_Consent_Repo {

	/**
	 * Store one record with its hash.
	 *
	 * @param array<string,mixed> $row The fields in Remindproof_Consent_Record::HASHED.
	 * @return int The new row's id, or 0 when this exact agreement is already stored.
	 */
	public static function insert( array $row ): int {
		global $wpdb;

		$row['record_hash'] = Remindproof_Consent_Record::hash( $row );
		$data               = array_intersect_key( $row, array_flip( array_merge( Remindproof_Consent_Record::HASHED, array( 'record_hash' ) ) ) );

		$wpdb->suppress_errors( true );
		$ok = $wpdb->insert( Remindproof_Schema::table( 'consent' ), $data );
		$wpdb->suppress_errors( false );

		return 1 === $ok ? (int) $wpdb->insert_id : 0;
	}

	/** @return list<array<string,mixed>> Oldest first. */
	public static function for_subscription( int $subscription_id ): array {
		global $wpdb;

		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE subscription_id = %d ORDER BY id', Remindproof_Schema::table( 'consent' ), $subscription_id ), ARRAY_A );
	}

	/** @return array<string,mixed>|null */
	public static function get( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Remindproof_Schema::table( 'consent' ), $id ), ARRAY_A );

		return $row ?: null;
	}

	/**
	 * @param list<int> $user_ids
	 * @param list<int> $order_ids
	 * @return list<array<string,mixed>>
	 */
	public static function for_people( array $user_ids, array $order_ids ): array {
		global $wpdb;

		$user_ids  = array_values( array_filter( array_map( 'intval', $user_ids ) ) );
		$order_ids = array_values( array_filter( array_map( 'intval', $order_ids ) ) );
		if ( array() === $user_ids && array() === $order_ids ) {
			return array();
		}
		$where = array();
		$args  = array( Remindproof_Schema::table( 'consent' ) );
		if ( $user_ids ) {
			$where[] = 'user_id IN (' . implode( ',', array_fill( 0, count( $user_ids ), '%d' ) ) . ')';
			$args    = array_merge( $args, $user_ids );
		}
		if ( $order_ids ) {
			$where[] = 'order_id IN (' . implode( ',', array_fill( 0, count( $order_ids ), '%d' ) ) . ')';
			$args    = array_merge( $args, $order_ids );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above, one per value.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ' . implode( ' OR ', $where ) . ' ORDER BY id', ...$args ), ARRAY_A );
	}

	/** Blank the personal fields and re-hash; the words, amounts and dates stay. Logged. */
	public static function anonymise( int $id ): bool {
		global $wpdb;

		$row = self::get( $id );
		if ( null === $row ) {
			return false;
		}
		$row['ip']          = '';
		$row['user_agent']  = '';
		$row['user_id']     = 0;
		$row['record_hash'] = Remindproof_Consent_Record::hash( $row );
		$ok                 = false !== $wpdb->update(
			Remindproof_Schema::table( 'consent' ),
			array(
				'ip'          => '',
				'user_agent'  => '',
				'user_id'     => 0,
				'record_hash' => $row['record_hash'],
			),
			array( 'id' => $id )
		);
		if ( $ok ) {
			Remindproof_Event_Repo::log( (int) $row['subscription_id'], 'consent_anonymised', array( 'consent_id' => $id ) );
		}

		return $ok;
	}

	public static function delete( int $id ): bool {
		global $wpdb;

		$row = self::get( $id );
		if ( null === $row ) {
			return false;
		}
		$ok = 1 === (int) $wpdb->delete( Remindproof_Schema::table( 'consent' ), array( 'id' => $id ) );
		if ( $ok ) {
			Remindproof_Event_Repo::log( (int) $row['subscription_id'], 'consent_purged', array( 'consent_id' => $id ) );
		}

		return $ok;
	}

	/**
	 * One page of records for the admin screen, newest first, with the total that match.
	 *
	 * @param array{status?:string,channel?:string,subscription?:int} $filter
	 * @return array{rows:list<array<string,mixed>>,total:int}
	 */
	public static function page( array $filter, int $limit, int $offset ): array {
		global $wpdb;

		$where = array( '1=1' );
		$args  = array();
		if ( in_array( $filter['status'] ?? '', Remindproof_Consent_Record::STATUSES, true ) ) {
			$where[] = 'status = %s';
			$args[]  = $filter['status'];
		}
		if ( in_array( $filter['channel'] ?? '', Remindproof_Consent_Record::CHANNELS, true ) ) {
			$where[] = 'channel = %s';
			$args[]  = $filter['channel'];
		}
		if ( ! empty( $filter['subscription'] ) ) {
			$where[] = 'subscription_id = %d';
			$args[]  = (int) $filter['subscription'];
		}
		$table = Remindproof_Schema::table( 'consent' );
		$sql   = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $sql is built from fixed fragments above, one placeholder per value.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", $table, ...$args ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", $table, ...array_merge( $args, array( max( 1, $limit ), max( 0, $offset ) ) ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return array(
			'rows'  => $rows,
			'total' => $total,
		);
	}

	/** @return list<int> Every record id, oldest first, in pages. */
	public static function ids( int $after_id, int $limit ): array {
		global $wpdb;

		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %d ORDER BY id LIMIT %d', Remindproof_Schema::table( 'consent' ), $after_id, $limit ) ) );
	}
}
