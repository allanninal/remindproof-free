<?php
/**
 * The three reminder emails (plan 3.4), as WooCommerce emails, so a merchant
 * edits their subject, heading and format under WooCommerce, Settings, Emails
 * beside WooCommerce Subscriptions' own. The body is the active version of
 * Remindproof's text for the kind, so the version sent is on record.
 *
 * Loaded only inside woocommerce_email_classes, when WC_Email exists.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

abstract class Remindproof_Email_Reminder extends WC_Email {

	/** The rendered body for the subscription being sent. */
	public string $text = '';

	public function __construct() {
		$this->customer_email = true;
		$this->template_base  = REMINDPROOF_PATH . 'templates/';
		$this->template_html  = 'emails/reminder.php';
		$this->template_plain = 'emails/plain/reminder.php';
		$this->placeholders   = array_merge(
			$this->placeholders,
			array(
				'{product}'      => '',
				'{renewal_date}' => '',
				'{trial_end}'    => '',
			)
		);

		parent::__construct();
	}

	/**
	 * Send one reminder. The subscription is set before is_enabled() runs, so the
	 * enabled filter sees this subscription and not the one sent before it in the
	 * same queue run (spike S-3: WooCommerce Subscriptions' own emails get this wrong).
	 *
	 * @param array<string,string> $values The template's field values.
	 * @return string sent (handed to wp_mail, not delivered), failed, email_disabled or no_email.
	 */
	public function send_for( WC_Subscription $subscription, string $text, array $values ): string {
		$would = $this->preview( $subscription, $text, $values );
		if ( ! $would['enabled'] ) {
			return 'email_disabled';
		}
		if ( '' === $would['recipient'] ) {
			return 'no_email';
		}
		$this->setup_locale();
		$ok = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();

		return $ok ? 'sent' : 'failed';
	}

	/**
	 * What send_for() would send, without sending: the subject, whether the email is on,
	 * and the recipient. The subscription is set first, so the enabled filter sees it.
	 *
	 * @param array<string,string> $values
	 * @return array{subject:string,enabled:bool,recipient:string}
	 */
	public function preview( WC_Subscription $subscription, string $text, array $values ): array {
		$this->object    = $subscription;
		$this->text      = $text;
		$this->recipient = (string) $subscription->get_billing_email();
		foreach ( array( 'product', 'renewal_date', 'trial_end' ) as $field ) {
			$this->placeholders[ '{' . $field . '}' ] = (string) ( $values[ $field ] ?? '' );
		}

		return array(
			'subject'   => (string) $this->get_subject(),
			'enabled'   => $this->is_enabled(),
			'recipient' => (string) $this->get_recipient(),
		);
	}

	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->template_args( false ), '', $this->template_base );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->template_args( true ), '', $this->template_base );
	}

	public function get_default_additional_content() {
		return '';
	}

	private function template_args( bool $plain ): array {
		return array(
			'email'              => $this,
			'subscription'       => $this->object,
			'text'               => $this->text,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
		);
	}
}

final class Remindproof_Email_Renewal extends Remindproof_Email_Reminder {
	public function __construct() {
		$this->id          = 'remindproof_renewal_reminder';
		$this->title       = __( 'Remindproof: renewal reminder', 'remindproof' );
		$this->description = __( 'Sent before a subscription renews, when a state rule asks for a notice. The body is the renewal text in Remindproof.', 'remindproof' );
		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Your {site_title} subscription renews on {renewal_date}', 'remindproof' );
	}

	public function get_default_heading() {
		return __( 'Your subscription renews soon', 'remindproof' );
	}
}

final class Remindproof_Email_Trial extends Remindproof_Email_Reminder {
	public function __construct() {
		$this->id          = 'remindproof_trial_reminder';
		$this->title       = __( 'Remindproof: trial reminder', 'remindproof' );
		$this->description = __( 'Sent before a free trial ends, when a state rule asks for a notice. The body is the trial text in Remindproof.', 'remindproof' );
		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Your {site_title} trial ends on {trial_end}', 'remindproof' );
	}

	public function get_default_heading() {
		return __( 'Your trial ends soon', 'remindproof' );
	}
}

final class Remindproof_Email_Annual extends Remindproof_Email_Reminder {
	public function __construct() {
		$this->id          = 'remindproof_annual_reminder';
		$this->title       = __( 'Remindproof: yearly reminder', 'remindproof' );
		$this->description = __( 'Sent once a year, when a state rule asks for a yearly notice. The body is the yearly text in Remindproof.', 'remindproof' );
		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'A yearly note about your {site_title} subscription', 'remindproof' );
	}

	public function get_default_heading() {
		return __( 'About your subscription', 'remindproof' );
	}
}
