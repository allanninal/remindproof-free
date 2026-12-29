<?php
/**
 * The dry run (plan 3.4, 3.8): every reminder the active subscriptions are owed
 * in the coming days, who sends it, when, under which rules, and with a preview
 * of the email, without sending, queueing, logging or saving anything.
 *
 * It also works on a staging copy, where nothing is sent, so a merchant can see
 * what the live site would do; the result says which it is. It shows the reminders
 * WooCommerce Subscriptions has queued itself, so the merchant sees both systems.
 * A planned reminder with no queued action is drift the next reconcile repairs.
 *
 * The admin screen (Phase 5) and `wp remindproof schedule --dry-run` (Phase 6)
 * read this.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Calendar {

	/** WooCommerce Subscriptions' notification hooks, by the kind they correspond to. */
	private const WCS_KINDS = array(
		'woocommerce_scheduled_subscription_customer_notification_renewal'          => 'renewal_reminder',
		'woocommerce_subscriptions_scheduled_customer_notification_renewal_additional' => 'renewal_reminder',
		'woocommerce_scheduled_subscription_customer_notification_trial_expiration' => 'trial_reminder',
		'woocommerce_scheduled_subscription_customer_notification_expiration'      => 'expiration',
	);

	/**
	 * @param int  $days    How many days ahead, from today.
	 * @param int  $limit   Most active subscriptions to read; the result says when there were more.
	 * @param bool $preview Render each Remindproof email's subject and text.
	 * @return array{rows:list<array<string,mixed>>,scanned:int,truncated:bool,production:bool,takeover:bool,from:string,to:string}
	 */
	public static function build( int $days = 60, int $limit = 2000, bool $preview = true ): array {
		$today     = Remindproof_Facts::day( time() );
		$from      = $today->format( 'Y-m-d' );
		$to        = $today->modify( '+' . max( 0, $days ) . ' days' )->format( 'Y-m-d' );
		$ids       = wc_get_orders(
			array(
				'type'    => 'shop_subscription',
				'status'  => array( 'wc-active' ),
				'limit'   => $limit + 1,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'return'  => 'ids',
			)
		);
		$truncated = count( $ids ) > $limit;
		$rows      = array();
		foreach ( array_slice( $ids, 0, $limit ) as $id ) {
			$subscription = wcs_get_subscription( $id );
			if ( $subscription ) {
				$rows = array_merge( $rows, self::rows_for( $subscription, $from, $to, $preview ) );
			}
		}

		return array(
			'rows'       => $rows,
			'scanned'    => min( count( $ids ), $limit ),
			'truncated'  => $truncated,
			'production' => Remindproof_Scheduler::is_production(),
			'takeover'   => Remindproof_Takeover::enabled(),
			'from'       => $from,
			'to'         => $to,
		);
	}

	/** @return list<array<string,mixed>> */
	public static function rows_for( WC_Subscription $subscription, string $from, string $to, bool $preview ): array {
		$id     = $subscription->get_id();
		$plan   = Remindproof_Scheduler::plan_ignoring_site( $subscription );
		$closed = Remindproof_Event_Repo::done( $id, array( 'skipped_window_closed' ) );
		$want   = Remindproof_Schedule_Diff::wanted( $id, $plan, Remindproof_Event_Repo::done( $id, Remindproof_Scheduler::FINAL ), Remindproof_Event_Repo::attempts( $id ) );
		$queue  = Remindproof_Scheduler::queued( $id );
		$base   = array(
			'subscription_id' => $id,
			'customer'        => (string) $subscription->get_billing_email(),
			'sender'          => 'remindproof',
		);
		$rows   = array();

		foreach ( $want['queue'] as $args ) {
			if ( $args['planned_for'] < $from || $args['planned_for'] > $to ) {
				continue;
			}
			$queued = array() === Remindproof_Schedule_Diff::diff( array( $args ), $queue )['add'];
			$row    = $base + array(
				'day'        => $args['planned_for'],
				'kind'       => $args['kind'],
				'event'      => $args['event'],
				'rules'      => $args['rule_ids'],
				'status'     => 'planned',
				'queued'     => $queued,
				'queued_for' => $queued ? (int) as_next_scheduled_action( Remindproof_Scheduler::HOOK, $args, Remindproof_Scheduler::GROUP ) : null,
				'problems'   => array(),
			);
			$rows[] = $preview ? self::with_preview( $row, $subscription ) : $row;
		}

		// Never sent, shown so the merchant sees them coming: windows already closed, and retries that ran out.
		foreach ( $plan as $p ) {
			if ( $p['event'] < $from || $p['event'] > $to ) {
				continue;
			}
			if ( 'skipped_too_late' === $p['status'] ) {
				$rows[] = $base + array(
					'day'      => $p['event'],
					'kind'     => $p['kind'],
					'event'    => $p['event'],
					'rules'    => $p['rules'],
					'status'   => 'too_late',
					'queued'   => false,
					'problems' => array(),
				);
			} elseif ( Remindproof_Schedule_Diff::covered( $p, $closed ) ) {
				$rows[] = $base + array(
					'day'      => $p['event'],
					'kind'     => $p['kind'],
					'event'    => $p['event'],
					'rules'    => $p['rules'],
					'status'   => 'closed',
					'queued'   => false,
					'problems' => array(),
				);
			}
		}
		foreach ( $want['closed'] as $p ) {
			if ( $p['event'] >= $from && $p['event'] <= $to && ! Remindproof_Schedule_Diff::covered( $p, $closed ) ) {
				$rows[] = $base + array(
					'day'      => $p['event'],
					'kind'     => $p['kind'],
					'event'    => $p['event'],
					'rules'    => $p['rules'],
					'status'   => 'closed',
					'queued'   => false,
					'problems' => array(),
				);
			}
		}

		// What WooCommerce Subscriptions has queued itself.
		foreach ( self::WCS_KINDS as $hook => $kind ) {
			$at = as_next_scheduled_action( $hook, array( 'subscription_id' => $id ), Remindproof_Takeover::WCS_GROUP );
			if ( ! is_int( $at ) ) {
				continue;
			}
			$day = wp_date( 'Y-m-d', $at );
			if ( $day >= $from && $day <= $to ) {
				$rows[] = array_merge(
					$base,
					array(
						'sender'     => 'wcs',
						'day'        => $day,
						'kind'       => $kind,
						'event'      => '',
						'rules'      => array(),
						'status'     => 'planned',
						'queued'     => true,
						'queued_for' => $at,
						'problems'   => array(),
					)
				);
			}
		}

		return $rows;
	}

	/** The subject and text the email would have, and what would stop it. Reads only. */
	private static function with_preview( array $row, WC_Subscription $subscription ): array {
		$kind        = (string) $row['kind'];
		$message     = Remindproof_Reminders::compose( $subscription, $kind, (string) $row['event'], (array) $row['rules'], Remindproof_Texts::peek( $kind )['template'] );
		$emails      = WC()->mailer()->get_emails();
		$email       = $emails[ Remindproof_Reminders::EMAILS[ $kind ] ] ?? null;
		$row['text'] = $message['text'];
		if ( array() !== $message['unfilled'] ) {
			$row['problems'][] = 'missing_fields';
			$row['unfilled']   = $message['unfilled'];
		}
		if ( ! $email instanceof Remindproof_Email_Reminder ) {
			$row['problems'][] = 'email_missing';
			return $row;
		}
		$would          = $email->preview( $subscription, $message['text'], $message['values'] );
		$row['subject'] = $would['subject'];
		if ( ! $would['enabled'] ) {
			$row['problems'][] = 'email_disabled';
		}
		if ( '' === $would['recipient'] ) {
			$row['problems'][] = 'no_email';
		}

		return $row;
	}
}
