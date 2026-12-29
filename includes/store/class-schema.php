<?php
/**
 * Remindproof's three tables (plan 3.3, 3.4).
 *
 * - consent: one row per subscription per agreement: what the customer saw, when,
 *            from where, and the amounts it described. `missing` is a status, not
 *            a gap (plan 3.3). The durable record; order and subscription meta
 *            only carry the value to it.
 * - texts:   every saved version of an editable text, immutable once written, so
 *            a consent row can always show the exact words it points to.
 * - events:  what happened to each subscription: reminders scheduled, sent,
 *            skipped with a reason, failed; cancellations and their confirmations;
 *            which system owned each reminder (plan 3.4 point 5).
 *
 * Every time is GMT. Amounts are in minor units with the currency beside them.
 *
 * Uninstall keeps all three unless the store defines REMINDPROOF_REMOVE_ALL_DATA,
 * as WooCommerce does with WC_REMOVE_ALL_DATA: California asks a business to keep
 * proof of consent for at least three years (17602(a)(6)), and deleting a plugin
 * must not delete that proof by accident.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

/*
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- this class IS the table gateway for the plugin's own tables; WordPress has no API for them.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- schema maintenance only.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange -- migrate() and uninstall() are the schema owner.
 */

final class Remindproof_Schema {

	/** Bumped whenever the schema changes. */
	public const DB_VERSION = '1';

	private const VERSION_OPTION = 'remindproof_db_version';

	public const TABLES = array( 'consent', 'texts', 'events' );

	public static function table( string $name ): string {
		global $wpdb;

		if ( ! in_array( $name, self::TABLES, true ) ) {
			throw new InvalidArgumentException( "Unknown table: {$name}" );
		}

		return $wpdb->prefix . 'remindproof_' . $name;
	}

	/** Create or migrate. Gated on the version option, so it is one option read per load. */
	public static function migrate(): void {
		if ( self::DB_VERSION === get_option( self::VERSION_OPTION ) ) {
			return;
		}

		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$c = $wpdb->get_charset_collate();

		// record_hash is sha256 hex over the row's canonical form (plan 3.3): a changed row is
		// detectable, not impossible. status: given or missing. channel: classic, block, express,
		// admin, rest, import.
		dbDelta(
			'CREATE TABLE ' . self::table( 'consent' ) . " (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				subscription_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				consented_at DATETIME NOT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'given',
				channel VARCHAR(16) NOT NULL DEFAULT '',
				text_version INT UNSIGNED NOT NULL DEFAULT 0,
				text_hash CHAR(64) NOT NULL DEFAULT '',
				text_snapshot LONGTEXT NULL,
				country CHAR(2) NOT NULL DEFAULT '',
				state VARCHAR(16) NOT NULL DEFAULT '',
				recurring_amount BIGINT NOT NULL DEFAULT 0,
				currency CHAR(3) NOT NULL DEFAULT '',
				billing_period VARCHAR(8) NOT NULL DEFAULT '',
				billing_interval SMALLINT UNSIGNED NOT NULL DEFAULT 1,
				trial_end DATETIME NULL,
				ip VARCHAR(45) NOT NULL DEFAULT '',
				user_agent VARCHAR(255) NOT NULL DEFAULT '',
				record_hash CHAR(64) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY one_agreement (subscription_id, text_version, consented_at),
				KEY order_id (order_id),
				KEY status (status),
				KEY consented (consented_at)
			) {$c};"
		);

		dbDelta(
			'CREATE TABLE ' . self::table( 'texts' ) . " (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				kind VARCHAR(32) NOT NULL DEFAULT '',
				version INT UNSIGNED NOT NULL DEFAULT 0,
				sha256 CHAR(64) NOT NULL DEFAULT '',
				body LONGTEXT NOT NULL,
				created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY kind_version (kind, version)
			) {$c};"
		);

		// owner: remindproof or wcs, for reminders (plan 3.4 point 5). rule_ids and detail are JSON.
		dbDelta(
			'CREATE TABLE ' . self::table( 'events' ) . " (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				logged_at DATETIME NOT NULL,
				subscription_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				kind VARCHAR(32) NOT NULL DEFAULT '',
				reminder VARCHAR(32) NOT NULL DEFAULT '',
				owner VARCHAR(16) NOT NULL DEFAULT '',
				planned_for DATE NULL,
				rule_ids TEXT NULL,
				actor VARCHAR(64) NOT NULL DEFAULT '',
				detail LONGTEXT NULL,
				PRIMARY KEY  (id),
				KEY subscription (subscription_id, logged_at),
				KEY kind (kind, logged_at)
			) {$c};"
		);

		update_option( self::VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * Called by Freemius's after_uninstall. Keeps every table unless the store has
	 * defined REMINDPROOF_REMOVE_ALL_DATA as true (see the class comment).
	 *
	 * @return bool Whether anything was removed.
	 */
	public static function uninstall(): bool {
		if ( ! defined( 'REMINDPROOF_REMOVE_ALL_DATA' ) || true !== REMINDPROOF_REMOVE_ALL_DATA ) {
			return false;
		}

		global $wpdb;

		foreach ( self::TABLES as $t ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $t ) ) );
		}
		delete_option( self::VERSION_OPTION );
		delete_option( 'remindproof_settings' );

		return true;
	}
}
