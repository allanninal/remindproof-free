<?php
/**
 * Remindproof and WooCommerce Subscriptions' own customer reminders (plan 3.4,
 * 3.4a; spike S-3). A subscription is never reminded by both.
 *
 * When a renewal or trial rule applies to a subscription, Remindproof owns that
 * reminder: WooCommerce Subscriptions is told it is not a valid notification
 * type for the subscription (so it schedules none), any of its actions already
 * queued are removed on every replan (they survive install), and a priority-1
 * guard on its send hook stops its email if one still fires. Its expiration
 * notice is never touched. Where no rule applies, its reminders behave exactly
 * as the merchant set them, and the log says so when one fires.
 *
 * The takeover is off when the merchant turns it off (then WooCommerce
 * Subscriptions sends renewal and trial reminders and Remindproof sends only the
 * yearly notice), on deactivation, and on a WooCommerce Subscriptions version
 * outside the tested range. It needs no licence: the reminders are a legal duty. Each time it goes off, the reminders are
 * handed back: Remindproof's queued reminders are removed and WooCommerce
 * Subscriptions is asked to reschedule its own. Nothing is half on.
 *
 * The merchant's "send the reminder now" on the Edit subscription screen follows
 * the same ownership: for an owned type it sends Remindproof's reminder
 * (Remindproof_Reminders::send_by_hand()), otherwise it is Subscriptions' own.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Takeover {

	/** WooCommerce Subscriptions versions the takeover was tested on: from MIN, below BELOW. */
	public const TESTED_MIN   = '9.3.0';
	public const TESTED_BELOW = '9.7.0';

	/** Set while the takeover runs, so the first load without it knows to hand back. */
	public const ACTIVE_OPTION = 'remindproof_takeover_active';

	/** Remindproof reminder kind => WooCommerce Subscriptions notification (date) type. */
	public const TYPES = array(
		'renewal_reminder' => 'next_payment',
		'trial_reminder'   => 'trial_end',
	);

	/**
	 * WooCommerce Subscriptions' send hook => notification type. The second renewal
	 * reminder has its own hook from 9.6; on earlier versions nothing fires it.
	 */
	public const WCS_HOOKS = array(
		'woocommerce_scheduled_subscription_customer_notification_renewal'            => 'next_payment',
		'woocommerce_subscriptions_scheduled_customer_notification_renewal_additional' => 'next_payment',
		'woocommerce_scheduled_subscription_customer_notification_trial_expiration'   => 'trial_end',
	);

	public const WCS_GROUP = 'wcs_customer_notifications';

	/**
	 * WooCommerce Subscriptions' order action for sending a reminder now => notification
	 * type. The same on 9.3, 9.4 and 9.6; none for the second renewal reminder.
	 */
	public const MANUAL_ACTIONS = array(
		'wcs_customer_notification_renewal'               => 'next_payment',
		'wcs_customer_notification_free_trial_expiration' => 'trial_end',
	);

	private const WCS_FORWARD = array( 'WC_Subscriptions_Email_Notifications', 'forward_action' );

	private const WCS_SEND = array( 'WC_Subscriptions_Email_Notifications', 'send_notification' );

	/** WooCommerce Subscriptions' record of the reminders a subscription has had (9.6 and later). */
	private const WCS_RECORDS = 'Automattic\WooCommerce_Subscriptions\Internal\Notifications\Reminder_Records';

	public static function wcs_version(): string {
		return class_exists( 'WC_Subscriptions' ) && isset( WC_Subscriptions::$version ) ? (string) WC_Subscriptions::$version : '';
	}

	public static function version_tested( string $version ): bool {
		return '' !== $version && version_compare( $version, self::TESTED_MIN, '>=' ) && version_compare( $version, self::TESTED_BELOW, '<' );
	}

	/** The merchant's switch and the version fence. */
	public static function enabled(): bool {
		return (bool) Remindproof_Settings::get()['takeover'] && self::version_tested( self::wcs_version() );
	}

	/**
	 * Called on every load: if the takeover ran last time and may not run now, hand back
	 * once Action Scheduler is ready.
	 */
	public static function maybe_hand_back(): void {
		if ( ! self::enabled() && get_option( self::ACTIVE_OPTION ) ) {
			$why = Remindproof_Settings::get()['takeover'] ? 'wcs_version' : 'setting';
			add_action( 'action_scheduler_init', static fn() => self::hand_back( $why ) );
		}
	}

	public static function boot(): void {
		// The merchant's switch, rules and settings decide ownership: when they change, both sides replan.
		add_action( 'update_option_' . Remindproof_Settings::OPTION, array( self::class, 'settings_changed' ), 10, 2 );
		// The first save adds the option, which fires add_option_*, not update_option_*.
		add_action( 'add_option_' . Remindproof_Settings::OPTION, static fn( $option, $value ) => self::settings_changed( array(), $value ), 10, 2 );
		if ( ! self::enabled() ) {
			return;
		}
		if ( 'yes' !== get_option( self::ACTIVE_OPTION ) ) {
			update_option( self::ACTIVE_OPTION, 'yes', true );
			// Taking over again (a reactivation, or one edition replacing the other) removed every
			// queued reminder when it handed back: queue them now, not at the next daily check.
			add_action(
				'action_scheduler_init',
				static function (): void {
					as_enqueue_async_action( 'remindproof_reconcile', array( 'offset' => 0 ), 'remindproof' );
				}
			);
		}
		add_filter( 'woocommerce_subscription_valid_customer_notification_types', array( self::class, 'filter_types' ), 20, 2 );
		foreach ( array_keys( self::WCS_HOOKS ) as $hook ) {
			add_action( $hook, array( self::class, 'guard' ), 1, 1 );
		}
		// After Subscriptions adds its actions (10), which the filter above leaves it none of for owned types.
		add_filter( 'woocommerce_order_actions', array( self::class, 'order_actions' ), 20, 2 );
		foreach ( array_keys( self::MANUAL_ACTIONS ) as $action ) {
			add_action( 'woocommerce_order_action_' . $action, array( self::class, 'manual_send' ), 1, 1 );
		}
	}

	/**
	 * Offer the reminders Remindproof owns on the subscription's Actions menu, under
	 * Subscriptions' own action names. Its global reminders switch does not matter:
	 * Remindproof's reminders do not depend on it.
	 *
	 * @param mixed $actions
	 * @param mixed $order   Not passed by every caller.
	 * @return mixed
	 */
	public static function order_actions( $actions, $order = null ) {
		$order = $order instanceof WC_Order ? $order : ( $GLOBALS['theorder'] ?? null );
		if ( ! is_array( $actions ) || ! $order instanceof WC_Subscription || ! self::enabled() || ! $order->has_status( array( 'active', 'on-hold', 'pending-cancel' ) ) ) {
			return $actions;
		}
		$owned  = self::owned_types( $order );
		$labels = array(
			'next_payment' => __( 'Send renewal reminder (Remindproof)', 'remindproof' ),
			'trial_end'    => __( 'Send trial reminder (Remindproof)', 'remindproof' ),
		);
		foreach ( self::MANUAL_ACTIONS as $action => $type ) {
			// A date still to come; no renewal notice during a trial, or when nothing is charged.
			if ( ! in_array( $type, $owned, true ) || (int) $order->get_time( $type ) <= time() ) {
				continue;
			}
			if ( 'next_payment' === $type && ( (int) $order->get_time( 'trial_end' ) > time() || (float) $order->get_total() <= 0 ) ) {
				continue;
			}
			$actions[ $action ] = $labels[ $type ];
		}

		return $actions;
	}

	/**
	 * Priority 1 on Subscriptions' order action: for an owned type, send Remindproof's
	 * reminder and take their handler off this one run, as guard() does their sender.
	 *
	 * @param mixed $subscription
	 */
	public static function manual_send( $subscription ): void {
		$hook = current_action();
		$type = self::MANUAL_ACTIONS[ substr( $hook, strlen( 'woocommerce_order_action_' ) ) ] ?? '';
		if ( '' === $type || ! $subscription instanceof WC_Subscription || ! self::enabled() || ! in_array( $type, self::owned_types( $subscription ), true ) ) {
			return;
		}
		remove_action( $hook, self::WCS_FORWARD );
		add_action( $hook, array( self::class, 'restore_manual' ), 11, 0 );
		Remindproof_Reminders::send_by_hand( $subscription, (string) array_search( $type, self::TYPES, true ) );
	}

	public static function restore_manual(): void {
		$hook = current_action();
		add_action( $hook, self::WCS_FORWARD );
		remove_action( $hook, array( self::class, 'restore_manual' ), 11 );
	}

	/**
	 * The notification types Remindproof owns for this subscription: those a renewal or
	 * trial rule applies to, whatever the subscription's status or the site.
	 *
	 * @return list<string>
	 */
	public static function owned_types( WC_Subscription $subscription ): array {
		$facts = Remindproof_Facts::of( $subscription );
		if ( null === $facts ) {
			return array();
		}
		$out = array();
		foreach ( Remindproof_Rules::for_facts( $facts ) as $rule ) {
			if ( isset( self::TYPES[ $rule->kind ] ) && Remindproof_Applicability::applies( $rule, $facts ) ) {
				$out[] = self::TYPES[ $rule->kind ];
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * @param mixed $types
	 * @param mixed $subscription
	 * @return mixed
	 */
	public static function filter_types( $types, $subscription ) {
		// Checked per call: the switch can change within a request (the settings save).
		if ( ! is_array( $types ) || ! $subscription instanceof WC_Subscription || ! self::enabled() ) {
			return $types;
		}

		return array_values( array_diff( $types, self::owned_types( $subscription ) ) );
	}

	/** Remove WooCommerce Subscriptions' queued reminders this subscription no longer needs. Logged. */
	public static function unschedule_wcs( WC_Subscription $subscription ): void {
		if ( ! self::enabled() || ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		$args = array( 'subscription_id' => $subscription->get_id() );
		foreach ( self::owned_types( $subscription ) as $type ) {
			$removed = false;
			foreach ( array_keys( self::WCS_HOOKS, $type, true ) as $hook ) {
				if ( false !== as_next_scheduled_action( $hook, $args, self::WCS_GROUP ) ) {
					as_unschedule_all_actions( $hook, $args, self::WCS_GROUP );
					$removed = true;
				}
			}
			if ( $removed ) {
				Remindproof_Event_Repo::log_reminder( $subscription->get_id(), 'wcs_unscheduled', (string) array_search( $type, self::TYPES, true ), self::event_day( $subscription, $type ), array(), array(), 'wcs' );
			}
		}
	}

	/**
	 * Tell WooCommerce Subscriptions which of this subscription's coming renewal or trial end
	 * Remindproof has already sent a reminder for. From 9.6 it sends a reminder straight away
	 * when its time has passed, so without this a subscription handed back to it (the switch
	 * off, deactivation, a rule that no longer applies) is reminded a second time. Only the
	 * first reminder is marked: a second one the merchant turned on is theirs.
	 */
	public static function mark_sent_for_wcs( WC_Subscription $subscription ): void {
		if ( ! self::version_tested( self::wcs_version() ) || ! is_callable( array( self::WCS_RECORDS, 'record' ) ) || ! is_callable( array( self::WCS_RECORDS, 'has_been_sent' ) ) ) {
			return;
		}
		$sent = null;
		foreach ( self::TYPES as $kind => $type ) {
			$at = (int) $subscription->get_time( $type );
			if ( $at <= time() ) {
				continue;
			}
			$sent ??= array_column( Remindproof_Event_Repo::done( $subscription->get_id(), array( 'sent' ) ), 'key' );
			if ( ! in_array( Remindproof_Schedule_Diff::done_key( $kind, self::event_day( $subscription, $type ) ), $sent, true )
				|| call_user_func( array( self::WCS_RECORDS, 'has_been_sent' ), $subscription, $type, 'first', $at, false ) ) {
				continue;
			}
			call_user_func( array( self::WCS_RECORDS, 'record' ), $subscription, $type, 'first', $at );
		}
	}

	/**
	 * Priority 1 on WooCommerce Subscriptions' send hook: for an owned subscription, take
	 * its sender off this one run and put it back at priority 11, so the next
	 * subscription in the same queue run is sent normally.
	 *
	 * @param mixed $subscription_id
	 */
	public static function guard( $subscription_id ): void {
		$hook         = current_action();
		$type         = self::WCS_HOOKS[ $hook ] ?? '';
		$subscription = wcs_get_subscription( (int) $subscription_id );
		if ( '' === $type || ! $subscription instanceof WC_Subscription || ! self::enabled() ) {
			return;
		}
		$kind = (string) array_search( $type, self::TYPES, true );
		if ( in_array( $type, self::owned_types( $subscription ), true ) ) {
			remove_action( $hook, self::WCS_SEND );
			add_action( $hook, array( self::class, 'restore' ), 11, 0 );
			Remindproof_Event_Repo::log_reminder( $subscription->get_id(), 'wcs_suppressed', $kind, self::event_day( $subscription, $type ), array(), array(), 'wcs' );
			return;
		}
		Remindproof_Event_Repo::log_reminder( $subscription->get_id(), 'left_to_wcs', $kind, self::event_day( $subscription, $type ), array(), array(), 'wcs' );
	}

	public static function restore(): void {
		$hook = current_action();
		add_action( $hook, self::WCS_SEND );
		remove_action( $hook, array( self::class, 'restore' ), 11 );
	}

	/** @param mixed $old @param mixed $new */
	public static function settings_changed( $old, $new ): void {
		$keys = array( 'takeover', 'rules', 'strictest_for_us' );
		$old  = is_array( $old ) ? $old : array();
		$new  = is_array( $new ) ? $new : array();
		foreach ( $keys as $k ) {
			if ( ( $old[ $k ] ?? null ) !== ( $new[ $k ] ?? null ) ) {
				self::wcs_reschedule();
				if ( function_exists( 'as_enqueue_async_action' ) ) {
					as_enqueue_async_action( 'remindproof_reconcile', array( 'offset' => 0 ), 'remindproof' );
				}
				return;
			}
		}
	}

	/** Remove Remindproof's queued reminders and let WooCommerce Subscriptions reschedule its own. */
	public static function hand_back( string $why ): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			// By hook alone: with a hook, empty arguments and a group, Action Scheduler matches only
			// actions whose arguments are empty, which none of these are.
			as_unschedule_all_actions( 'remindproof_send_reminder' );
		}
		self::wcs_reschedule();
		delete_option( self::ACTIVE_OPTION );
		Remindproof_Event_Repo::log(
			0,
			'takeover_handed_back',
			array(
				'why' => $why,
				'wcs' => self::wcs_version(),
			)
		);
	}

	/**
	 * Ask WooCommerce Subscriptions to reschedule every subscription's reminders, as it
	 * does after its own settings change (S-3). Internal API, so only on a tested
	 * version; elsewhere the timestamp alone makes each subscription reschedule on its
	 * next save.
	 */
	public static function wcs_reschedule(): void {
		if ( self::version_tested( self::wcs_version() ) && is_callable( array( 'WC_Subscriptions_Email_Notifications', 'set_notification_settings_update_time' ) ) ) {
			WC_Subscriptions_Email_Notifications::set_notification_settings_update_time();
			return;
		}
		update_option( 'wcs_notification_settings_update_time', time() );
	}

	private static function event_day( WC_Subscription $subscription, string $type ): string {
		$t = (int) $subscription->get_time( $type );

		return $t > 0 ? wp_date( 'Y-m-d', $t ) : '';
	}
}
