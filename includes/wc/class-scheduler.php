<?php
/**
 * Keeps each subscription's queued reminders equal to its plan (plan 3.4).
 *
 * One Action Scheduler action per reminder, hook remindproof_send_reminder,
 * group remindproof, arguments from Remindproof_Schedule_Diff::args(). A replan
 * runs when WooCommerce Subscriptions changes a status or a date, when the
 * subscription is saved (an address change moves it to another state), and
 * once a day for every active subscription, which also catches the changes
 * that fire no hook (an automatic payment switched to manual, spike S-3) and
 * actions lost from the queue. Every replan is idempotent.
 *
 * Only on a production site: a staging copy of a live store must not email its
 * customers, so anywhere else nothing is queued and anything queued is removed.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Scheduler {

	public const HOOK      = 'remindproof_send_reminder';
	public const RECONCILE = 'remindproof_reconcile';
	public const GROUP     = 'remindproof';

	/** Subscriptions replanned per reconcile action; the next batch is its own action. */
	public const BATCH = 200;

	/** Event kinds after which a reminder is never planned again. */
	public const FINAL = array( 'sent', 'skipped_too_late', 'skipped_window_closed' );

	/** Reminders go out from 09:00 in the store's time zone. */
	public const SEND_HOUR = 9;

	public static function boot(): void {
		add_action( 'woocommerce_subscription_status_updated', array( self::class, 'on_change' ), 20, 1 );
		add_action( 'woocommerce_subscription_date_updated', array( self::class, 'on_change' ), 20, 1 );
		add_action( 'woocommerce_subscription_date_deleted', array( self::class, 'on_change' ), 20, 1 );
		// update_dates() saves through save_dates(), which skips this hook; the date hooks cover it.
		add_action( 'woocommerce_after_subscription_object_save', array( self::class, 'on_change' ), 20, 1 );
		add_action( self::RECONCILE, array( self::class, 'reconcile' ), 10, 1 );
		add_action( 'action_scheduler_init', array( self::class, 'schedule' ) );
	}

	/** The daily reconcile. Its first run, a minute after install, is the activation reconcile (S-3). */
	public static function schedule(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::RECONCILE, array( 'offset' => 0 ), self::GROUP ) ) {
			as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, DAY_IN_SECONDS, self::RECONCILE, array( 'offset' => 0 ), self::GROUP );
		}
	}

	/** @param mixed $subscription */
	public static function on_change( $subscription ): void {
		if ( $subscription instanceof WC_Subscription ) {
			self::plan( $subscription, 'change' );
		}
	}

	/** Not a production site, or a copy WooCommerce Subscriptions has flagged as one. */
	public static function is_production(): bool {
		return 'production' === wp_get_environment_type()
			&& ! ( class_exists( 'WCS_Staging' ) && WCS_Staging::is_duplicate_site() );
	}

	/**
	 * Make the queue match the plan for one subscription.
	 *
	 * @return array{added:int,removed:int,too_late:int}
	 */
	public static function plan( WC_Subscription $subscription, string $why ): array {
		$id   = $subscription->get_id();
		$plan = self::current_plan( $subscription );
		$want = array() === $plan
			? array(
				'queue'    => array(),
				'too_late' => array(),
				'closed'   => array(),
			)
			: Remindproof_Schedule_Diff::wanted( $id, $plan, Remindproof_Event_Repo::done( $id, self::FINAL ), Remindproof_Event_Repo::attempts( $id ) );

		foreach ( $want['too_late'] as $p ) {
			Remindproof_Event_Repo::log_reminder( $id, 'skipped_too_late', $p['kind'], $p['event'], $p['rules'], array( 'why' => $why ) );
		}
		foreach ( $want['closed'] ?? array() as $p ) {
			Remindproof_Event_Repo::log_reminder( $id, 'skipped_window_closed', $p['kind'], $p['event'], $p['rules'], array( 'after' => $p['after'] ) );
		}

		$d = Remindproof_Schedule_Diff::diff( $want['queue'], self::queued( $id ) );
		foreach ( $d['remove'] as $args ) {
			as_unschedule_action( self::HOOK, $args, self::GROUP );
			Remindproof_Event_Repo::log_reminder(
				$id,
				'unscheduled',
				$args['kind'],
				$args['event'],
				$args['rule_ids'],
				array(
					'why'     => $why,
					'was_for' => $args['planned_for'],
				)
			);
		}
		foreach ( $d['add'] as $args ) {
			as_schedule_single_action( self::send_time( $args['planned_for'] ), self::HOOK, $args, self::GROUP );
			Remindproof_Event_Repo::log_reminder(
				$id,
				'scheduled',
				$args['kind'],
				$args['event'],
				$args['rule_ids'],
				array(
					'why'     => $why,
					'send_on' => $args['planned_for'],
				)
			);
		}

		if ( $id > 0 ) {
			// WooCommerce Subscriptions' actions queued before install, or before a rule applied (S-3).
			Remindproof_Takeover::unschedule_wcs( $subscription );
			// Also for reminders sent by an earlier Remindproof, before WooCommerce Subscriptions kept a record.
			Remindproof_Takeover::mark_sent_for_wcs( $subscription );
		}

		return array(
			'added'    => count( $d['add'] ),
			'removed'  => count( $d['remove'] ),
			'too_late' => count( $want['too_late'] ),
		);
	}

	/**
	 * The reminders this subscription is owed as of today: empty unless it is active,
	 * costs something, and this is a production site.
	 *
	 * @return list<array{kind:string,event:string,send_on:?string,rules:list<string>,status:string}>
	 */
	public static function current_plan( WC_Subscription $subscription ): array {
		return self::is_production() ? self::plan_ignoring_site( $subscription ) : array();
	}

	/**
	 * The same plan without the production check, for the dry run: a merchant on a staging
	 * copy can see what the live site would send.
	 *
	 * @return list<array{kind:string,event:string,send_on:?string,latest:string,rules:list<string>,status:string}>
	 */
	public static function plan_ignoring_site( WC_Subscription $subscription ): array {
		if ( $subscription->get_id() <= 0 || ! $subscription->has_status( 'active' ) || (float) $subscription->get_total() <= 0 ) {
			return array();
		}
		$facts = Remindproof_Facts::of( $subscription );
		if ( null === $facts ) {
			return array();
		}
		$rules = Remindproof_Rules::for_facts( $facts );
		if ( ! Remindproof_Settings::get()['takeover'] ) {
			// The merchant left renewal and trial reminders to WooCommerce Subscriptions.
			$rules = array_filter( $rules, static fn( Remindproof_Rule $r ): bool => ! isset( Remindproof_Takeover::TYPES[ $r->kind ] ) );
		}

		return Remindproof_Reminder_Plan::plan( $rules, $facts, Remindproof_Facts::day( time() ) );
	}

	/**
	 * The arguments of every reminder queued for this subscription.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function queued( int $subscription_id ): array {
		if ( $subscription_id <= 0 ) {
			return array();
		}
		// The arguments are stored as JSON starting {"subscription_id":N, so this finds N and not N0.
		$actions = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK,
				'group'    => self::GROUP,
				'status'   => ActionScheduler_Store::STATUS_PENDING,
				'search'   => '{"subscription_id":' . $subscription_id . ',',
				'per_page' => 100,
			)
		);
		$out     = array();
		foreach ( $actions as $action ) {
			$args = $action->get_args();
			if ( (int) ( $args['subscription_id'] ?? 0 ) === $subscription_id ) {
				$out[] = $args;
			}
		}

		return $out;
	}

	/** Replan one batch of active subscriptions, then queue the next batch. */
	public static function reconcile( $offset = 0 ): int {
		$offset = max( 0, (int) $offset );
		$ids    = wc_get_orders(
			array(
				'type'    => 'shop_subscription',
				'status'  => array( 'wc-active' ),
				'limit'   => self::BATCH,
				'offset'  => $offset,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'ids',
			)
		);
		foreach ( $ids as $id ) {
			$subscription = wcs_get_subscription( $id );
			if ( $subscription ) {
				self::plan( $subscription, 'reconcile' );
			}
		}
		if ( self::BATCH === count( $ids ) ) {
			as_enqueue_async_action( self::RECONCILE, array( 'offset' => $offset + self::BATCH ), self::GROUP );
		}

		return count( $ids );
	}

	/** 09:00 store time on the day, or now when that has passed. */
	public static function send_time( string $day ): int {
		$at = ( new DateTimeImmutable( $day, wp_timezone() ) )->setTime( self::SEND_HOUR, 0 )->getTimestamp();

		return max( $at, time() );
	}
}
