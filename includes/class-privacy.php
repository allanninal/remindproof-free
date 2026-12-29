<?php
/**
 * Privacy (plan 3.3): the personal-data exporter and eraser WordPress offers
 * under Tools, and the daily retention job.
 *
 * - Exporter: every consent record of the person (by account, and by orders
 *   placed with the email).
 * - Eraser: before the retention minimum it declines and says until when and
 *   why; after it, it blanks IP, browser and account and keeps the words,
 *   amounts and dates.
 * - Purge: deletes records past retention, daily, logged.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Privacy {

	public const PURGE_HOOK = 'remindproof_purge';

	public static function boot(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
		add_action( self::PURGE_HOOK, array( self::class, 'purge' ) );
		add_action( 'action_scheduler_init', array( self::class, 'schedule' ) );
	}

	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::PURGE_HOOK, array(), 'remindproof' ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::PURGE_HOOK, array(), 'remindproof' );
		}
	}

	public static function register_exporter( array $exporters ): array {
		$exporters['remindproof'] = array(
			'exporter_friendly_name' => __( 'Subscription consent records', 'remindproof' ),
			'callback'               => array( self::class, 'export' ),
		);

		return $exporters;
	}

	public static function register_eraser( array $erasers ): array {
		$erasers['remindproof'] = array(
			'eraser_friendly_name' => __( 'Subscription consent records', 'remindproof' ),
			'callback'             => array( self::class, 'erase' ),
		);

		return $erasers;
	}

	/** @return list<array<string,mixed>> */
	private static function rows_for( string $email ): array {
		$user      = get_user_by( 'email', $email );
		$order_ids = wc_get_orders(
			array(
				'billing_email' => $email,
				'return'        => 'ids',
				'limit'         => -1,
				'type'          => 'shop_order',
			)
		);

		return Remindproof_Consent_Repo::for_people( $user ? array( $user->ID ) : array(), (array) $order_ids );
	}

	public static function export( string $email, int $page = 1 ): array {
		$items = array();
		foreach ( self::rows_for( $email ) as $row ) {
			$data = array();
			foreach ( array(
				'subscription_id' => __( 'Subscription', 'remindproof' ),
				'consented_at'    => __( 'Agreed at (UTC)', 'remindproof' ),
				'status'          => __( 'Status', 'remindproof' ),
				'text_snapshot'   => __( 'Words shown', 'remindproof' ),
				'ip'              => __( 'IP address', 'remindproof' ),
				'user_agent'      => __( 'Browser', 'remindproof' ),
			) as $field => $name ) {
				$data[] = array(
					'name'  => $name,
					'value' => (string) $row[ $field ],
				);
			}
			$items[] = array(
				'group_id'    => 'remindproof-consent',
				'group_label' => __( 'Subscription consent records', 'remindproof' ),
				'item_id'     => 'remindproof-consent-' . $row['id'],
				'data'        => $data,
			);
		}

		return array(
			'data' => $items,
			'done' => true,
		);
	}

	public static function erase( string $email, int $page = 1 ): array {
		$removed  = false;
		$retained = false;
		$messages = array();
		$now      = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		foreach ( self::rows_for( $email ) as $row ) {
			$until = self::keep_until( $row );
			if ( null !== $until && $now >= $until ) {
				$removed = Remindproof_Consent_Repo::anonymise( (int) $row['id'] ) || $removed;
				continue;
			}
			$retained   = true;
			$messages[] = null === $until
				/* translators: %d: subscription number. */
				? sprintf( __( 'Consent record for subscription #%d kept: the subscription is still running, and the law asks for proof of consent to be kept.', 'remindproof' ), (int) $row['subscription_id'] )
				/* translators: 1: subscription number, 2: a date. */
				: sprintf( __( 'Consent record for subscription #%1$d kept until %2$s: proof of consent is kept for at least three years, and one year after the subscription ends.', 'remindproof' ), (int) $row['subscription_id'], $until->format( 'Y-m-d' ) );
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * The records past retention now: what purge() deletes and `wp remindproof purge
	 * --dry-run` lists. Read in pages.
	 *
	 * @return list<array{id:int,subscription_id:int,keep_until:string}>
	 */
	public static function due(): array {
		$now   = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$out   = array();
		$after = 0;
		do {
			$ids = Remindproof_Consent_Repo::ids( $after, 200 );
			foreach ( $ids as $id ) {
				$after = $id;
				$row   = Remindproof_Consent_Repo::get( $id );
				$until = $row ? self::keep_until( $row ) : null;
				if ( null !== $until && $now >= $until ) {
					$out[] = array(
						'id'              => $id,
						'subscription_id' => (int) $row['subscription_id'],
						'keep_until'      => $until->format( 'Y-m-d' ),
					);
				}
			}
			$full = 200 === count( $ids );
		} while ( $full );

		return $out;
	}

	/** Deletes the records past retention, each logged. @return int Deleted. */
	public static function purge(): int {
		$deleted = 0;
		foreach ( self::due() as $r ) {
			if ( Remindproof_Consent_Repo::delete( $r['id'] ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/** The retention date for a stored record, from its subscription's state now. */
	public static function keep_until( array $row ): ?DateTimeImmutable {
		$utc       = new DateTimeZone( 'UTC' );
		$consented = new DateTimeImmutable( (string) $row['consented_at'], $utc );
		$sub       = function_exists( 'wcs_get_subscription' ) ? wcs_get_subscription( (int) $row['subscription_id'] ) : false;
		$running   = $sub && ! $sub->has_status( array( 'cancelled', 'expired', 'trash' ) );
		$ended     = null;
		if ( $sub && ! $running ) {
			$end   = $sub->get_date( 'end' ) ?: $sub->get_date( 'cancelled' );
			$ended = $end ? new DateTimeImmutable( $end, $utc ) : null;
		}

		return Remindproof_Retention::keep_until( $consented, $ended, $running, (int) ( Remindproof_Settings::get()['retention_years'] ?? Remindproof_Retention::MIN_YEARS_FROM_CONSENT ) );
	}
}
