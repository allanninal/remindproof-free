<?php
/**
 * Every step a reminder's log can show, in the words the merchant reads (plan
 * 4.1, 4.3). A unit test fails if the code logs a kind or a skip reason that is
 * not here, so the screens never show a bare code.
 *
 * English source strings; the WordPress layer translates them. Pure (ArchitectureTest).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Reminder_Outcomes {

	/** Event kinds for a reminder. */
	public const KINDS = array(
		'scheduled'             => 'Scheduled.',
		'unscheduled'           => 'Removed from the schedule: the subscription changed.',
		'sent'                  => 'Handed to the mail function. This is not proof of delivery.',
		'failed'                => 'The mail function refused it. One more try the next day, if the window allows.',
		'skipped'               => 'Not sent.',
		'skipped_too_late'      => 'Not sent: the window had already closed when it was planned. Never sent late.',
		'skipped_window_closed' => 'Not sent: the window closed before it could be sent again.',
		'wcs_unscheduled'       => 'WooCommerce Subscriptions\' own reminder was removed: Remindproof sends this one.',
		'wcs_suppressed'        => 'WooCommerce Subscriptions\' own reminder was stopped: Remindproof sends this one.',
		'left_to_wcs'           => 'Sent by WooCommerce Subscriptions: no Remindproof rule covers it.',
		'sent_by_hand'          => 'Sent by hand outside the reminder window, so it does not count as the reminder owed. Handed to the mail function, which is not proof of delivery.',
		'failed_by_hand'        => 'Sent by hand, and the mail function refused it.',
		'skipped_by_hand'       => 'Asked for by hand, not sent.',
	);

	/** Why a reminder was skipped. Those in RETRYABLE are tried again the next day while the window is open. */
	public const REASONS = array(
		'subscription_gone' => 'The subscription no longer exists.',
		'not_production'    => 'This is not the live site, so no customer is emailed.',
		'already_sent'      => 'It had already been sent.',
		'not_active'        => 'The subscription is not active.',
		'no_longer_due'     => 'The dates or rules changed; what is owed now was scheduled instead.',
		'missing_fields'    => 'A field in the text had no value.',
		'email_disabled'    => 'This email is turned off under WooCommerce, Settings, Emails.',
		'no_email'          => 'The customer has no email address.',
		'email_missing'     => 'The email type was not registered with WooCommerce.',
		'no_charge'         => 'The subscription charges nothing.',
	);

	/** Skips the merchant can fix: tried again the next day while the window is open. */
	public const RETRYABLE = array( 'missing_fields', 'email_disabled', 'no_email', 'email_missing' );

	/** Why retries stopped (skipped_window_closed). */
	public const CLOSED_AFTER = array(
		'two_failures'  => 'It failed twice.',
		'window_closed' => 'The next try would have fallen after the window.',
	);
}
