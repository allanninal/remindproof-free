<?php
/**
 * Sends a queued reminder (plan 3.4). Before sending it checks again, because
 * days can pass between queueing and sending: the subscription must still
 * exist, be active and owe this reminder for this event, the site must still be
 * production, and the reminder must not have gone out already.
 *
 * Every outcome is logged (Remindproof_Reminder_Outcomes has the words for each).
 * "sent" means handed to the mail function, not delivered. A failed send is tried
 * once more the next day; a skip the merchant can fix (a disabled email, a field
 * with no value) is tried again each day; both stop when the window closes, and
 * that is logged (plan 4.2).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Reminders {

	/** Reminder kind => email class. A yearly notice riding on a renewal goes as the renewal email. */
	public const EMAILS = array(
		'renewal_reminder' => 'Remindproof_Email_Renewal',
		'trial_reminder'   => 'Remindproof_Email_Trial',
		'annual_reminder'  => 'Remindproof_Email_Annual',
	);

	public static function boot(): void {
		add_filter( 'woocommerce_email_classes', array( self::class, 'register' ) );
		// Action Scheduler passes the queued arguments in order (Remindproof_Schedule_Diff::args()).
		add_action( Remindproof_Scheduler::HOOK, array( self::class, 'send' ), 10, 5 );
	}

	/** @param array<string,WC_Email> $emails */
	public static function register( $emails ) {
		require_once REMINDPROOF_PATH . 'includes/emails/class-email-reminder.php';
		foreach ( self::EMAILS as $class ) {
			$emails[ $class ] = new $class();
		}

		return $emails;
	}

	/**
	 * @param mixed $subscription_id
	 * @param mixed $kind
	 * @param mixed $event       The event's date, Y-m-d.
	 * @param mixed $planned_for The day it was queued for.
	 * @param mixed $rule_ids
	 * @return string The outcome: sent, failed, or the reason it was skipped.
	 */
	public static function send( $subscription_id, $kind = '', $event = '', $planned_for = '', $rule_ids = array() ): string {
		$id       = (int) $subscription_id;
		$kind     = (string) $kind;
		$event    = (string) $event;
		$rule_ids = array_map( 'strval', (array) $rule_ids );
		$skip     = static function ( string $reason, array $more = array() ) use ( $id, $kind, $event, $rule_ids ): string {
			Remindproof_Event_Repo::log_reminder( $id, 'skipped', $kind, $event, $rule_ids, array_merge( array( 'reason' => $reason ), $more ) );
			return $reason;
		};

		$subscription = wcs_get_subscription( $id );
		if ( ! $subscription instanceof WC_Subscription || ! isset( self::EMAILS[ $kind ] ) ) {
			return $skip( 'subscription_gone' );
		}
		if ( ! Remindproof_Scheduler::is_production() ) {
			return $skip( 'not_production' );
		}
		$sent   = Remindproof_Event_Repo::done( $id, array( 'sent' ) );
		$queued = array(
			'kind'  => $kind,
			'event' => $event,
			'rules' => $rule_ids,
		);
		if ( Remindproof_Schedule_Diff::covered( $queued, $sent ) ) {
			return $skip( 'already_sent' );
		}
		if ( ! $subscription->has_status( 'active' ) ) {
			return $skip( 'not_active', array( 'status' => $subscription->get_status() ) );
		}

		// One date can owe several emails: take the one this action was queued for, else one sharing a rule.
		$due  = null;
		$best = -1;
		foreach ( Remindproof_Scheduler::current_plan( $subscription ) as $p ) {
			if ( $kind !== $p['kind'] || $event !== $p['event'] || 'planned' !== $p['status'] ) {
				continue;
			}
			$shared = count( array_intersect( $p['rules'], $rule_ids ) );
			$score  = Remindproof_Schedule_Diff::attempt_key( $kind, $event, $p['rules'] ) === Remindproof_Schedule_Diff::attempt_key( $kind, $event, $rule_ids ) ? PHP_INT_MAX : $shared;
			if ( $score > $best ) {
				$due  = $p;
				$best = $score;
			}
		}
		if ( null !== $due && Remindproof_Schedule_Diff::covered( $due, $sent ) ) {
			return $skip( 'already_sent' );
		}
		if ( null === $due ) {
			// The dates or the rules moved since this was queued: replan, which queues what is owed now.
			$out = $skip( 'no_longer_due' );
			Remindproof_Scheduler::plan( $subscription, 'send_check' );
			return $out;
		}
		$rule_ids = $due['rules'];

		$active  = Remindproof_Texts::active( $kind );
		$message = self::compose( $subscription, $kind, $event, $rule_ids, $active['template'] );
		if ( array() !== $message['unfilled'] ) {
			$out = $skip( 'missing_fields', array( 'fields' => $message['unfilled'] ) );
			Remindproof_Scheduler::plan( $subscription, 'retry' );
			return $out;
		}
		$text   = $message['text'];
		$values = $message['values'];

		$emails = WC()->mailer()->get_emails();
		$email  = $emails[ self::EMAILS[ $kind ] ] ?? null;
		if ( ! $email instanceof Remindproof_Email_Reminder ) {
			$out = $skip( 'email_missing' );
			Remindproof_Scheduler::plan( $subscription, 'retry' );
			return $out;
		}
		$detail = array(
			'email'        => $email->id,
			'text_version' => $active['version'],
		);
		try {
			$outcome = $email->send_for( $subscription, $text, $values );
		} catch ( Throwable $e ) {
			// Our bug or another plugin's must not leave the reminder unlogged and untried.
			$outcome         = 'failed';
			$detail['error'] = get_class( $e );
		}
		if ( array() !== $message['offline_missing'] ) {
			$detail['offline_instruction_missing'] = $message['offline_missing'];
		}
		if ( 'sent' === $outcome || 'failed' === $outcome ) {
			Remindproof_Event_Repo::log_reminder( $id, $outcome, $kind, $event, $rule_ids, $detail );
		} else {
			$skip( $outcome, $detail );
		}
		if ( 'sent' === $outcome ) {
			Remindproof_Takeover::mark_sent_for_wcs( $subscription );
		} else {
			// Queue the next day's try now, or record that the window closed (plan 4.2).
			Remindproof_Scheduler::plan( $subscription, 'retry' );
		}

		return $outcome;
	}

	/**
	 * The email's text for this subscription, as send() and the dry run build it: the
	 * fields, the rendered text with the merchant's phone or mail instruction when a rule
	 * needs one, the fields with no value, and the rules needing an instruction that is
	 * not set.
	 *
	 * @param list<string> $rule_ids
	 * @return array{values:array<string,string>,text:string,unfilled:list<string>,offline_missing:list<string>}
	 */
	public static function compose( WC_Subscription $subscription, string $kind, string $event, array $rule_ids, Remindproof_Text_Template $template ): array {
		$values  = self::values( $subscription, $kind, $event );
		$text    = $template->render( $values );
		$offline = self::offline_rules( $subscription );
		$note    = trim( (string) Remindproof_Settings::get()['offline_instruction'] );
		if ( $offline && '' !== $note ) {
			$text .= "\n\n" . $note;
		}

		return array(
			'values'          => $values,
			'text'            => $text,
			'unfilled'        => $template->unfilled( $values ),
			'offline_missing' => '' === $note ? $offline : array(),
		);
	}

	/**
	 * The rules applying to this subscription that expect phone or mail handling. They are
	 * cancel rules, so the reminder's own rule ids never name them.
	 *
	 * @return list<string>
	 */
	private static function offline_rules( WC_Subscription $subscription ): array {
		$facts = Remindproof_Facts::of( $subscription );
		if ( null === $facts ) {
			return array();
		}

		return array_keys( array_filter( Remindproof_Rules::for_facts( $facts ), static fn( Remindproof_Rule $r ): bool => $r->needs_offline && Remindproof_Applicability::applies( $r, $facts ) ) );
	}

	/**
	 * The template's fields for this subscription. Plain text: the email template escapes.
	 *
	 * @return array<string,string>
	 */
	public static function values( WC_Subscription $subscription, string $kind, string $event ): array {
		$names = array();
		foreach ( $subscription->get_items() as $item ) {
			$names[] = $item->get_name();
		}
		$decimals = wc_get_price_decimals();
		$day      = static fn( string $ymd ): string => '' === $ymd ? '' : wp_date( wc_date_format(), ( new DateTimeImmutable( $ymd, wp_timezone() ) )->getTimestamp() );
		$trial    = (int) $subscription->get_time( 'trial_end' );
		$settings = Remindproof_Settings::get();
		$contact  = trim( (string) $settings['business_contact'] );

		return array(
			'product'          => implode( ', ', $names ),
			'price'            => html_entity_decode(
				wp_strip_all_tags(
					wc_price(
						(float) $subscription->get_total(),
						array(
							'currency' => $subscription->get_currency(),
							'decimals' => $decimals,
						)
					)
				),
				ENT_QUOTES,
				'UTF-8'
			),
			/* translators: %s: a billing period such as "month" or "2 months". */
			'period'           => sprintf( __( 'every %s', 'remindproof' ), wcs_get_subscription_period_strings( max( 1, (int) $subscription->get_billing_interval() ), $subscription->get_billing_period() ) ),
			'renewal_date'     => 'trial_reminder' === $kind ? '' : $day( $event ),
			'trial_end'        => 'trial_reminder' === $kind ? $day( $event ) : ( $trial > 0 ? wp_date( wc_date_format(), $trial ) : '' ),
			// Remindproof's cancel page (Remindproof_Cancel).
			'cancel_link'      => (string) apply_filters( 'remindproof_cancel_link', $subscription->get_view_order_url(), $subscription ),
			'business_name'    => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'business_contact' => '' !== $contact ? $contact : (string) get_option( 'woocommerce_email_from_address' ),
			'refund_policy'    => (string) $settings['refund_policy'],
		);
	}
}
