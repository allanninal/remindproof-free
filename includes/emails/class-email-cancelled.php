<?php
/**
 * The customer's cancellation confirmation (plan 3.5, 3.6): the subscription,
 * the date and time the cancellation was received, and the date it ends.
 * WooCommerce Subscriptions sends the customer none by default (spike S-4).
 *
 * Loaded only inside woocommerce_email_classes, when WC_Email exists.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Email_Cancelled extends WC_Email {

	/** @var array{status:string,received:int,end:int,declaration?:array<string,string>} */
	public array $result = array(
		'status'   => '',
		'received' => 0,
		'end'      => 0,
	);

	public function __construct() {
		$this->id             = 'remindproof_cancelled';
		$this->customer_email = true;
		$this->title          = __( 'Remindproof: cancellation confirmation', 'remindproof' );
		$this->description    = __( 'Sent to the customer when they cancel a subscription online, with the time the cancellation was received and the date the subscription ends.', 'remindproof' );
		$this->template_base  = REMINDPROOF_PATH . 'templates/';
		$this->template_html  = 'emails/cancelled.php';
		$this->template_plain = 'emails/plain/cancelled.php';
		$this->placeholders   = array_merge( $this->placeholders, array( '{subscription_number}' => '' ) );

		parent::__construct();
	}

	public function get_default_subject() {
		return __( 'Your {site_title} subscription #{subscription_number} is cancelled', 'remindproof' );
	}

	public function get_default_heading() {
		return __( 'Your cancellation is confirmed', 'remindproof' );
	}

	public function get_default_additional_content() {
		return '';
	}

	/**
	 * The subscription is set before is_enabled(), as in Remindproof_Email_Reminder.
	 *
	 * @param array{status:string,received:int,end:int} $result
	 */
	public function send_for( WC_Subscription $subscription, array $result ): bool {
		$this->object                                = $subscription;
		$this->result                                = $result;
		$this->recipient                             = (string) $subscription->get_billing_email();
		$this->placeholders['{subscription_number}'] = (string) $subscription->get_order_number();
		if ( ! $this->is_enabled() || '' === $this->get_recipient() ) {
			return false;
		}
		$this->setup_locale();
		$ok = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();

		return (bool) $ok;
	}

	/** @return list<string> The lines of the confirmation, plain text; the templates escape. */
	public function lines(): array {
		$s     = $this->object;
		$names = array();
		foreach ( $s->get_items() as $item ) {
			$names[] = $item->get_name();
		}
		$when = wc_date_format() . ' ' . wc_time_format();
		$out  = array(
			/* translators: 1: subscription number, 2: product names. */
			sprintf( __( 'Subscription #%1$s: %2$s', 'remindproof' ), $s->get_order_number(), implode( ', ', $names ) ),
			/* translators: %s: date and time. */
			sprintf( __( 'We received your cancellation on %s.', 'remindproof' ), wp_date( $when, $this->result['received'] ) ),
			'cancelled' === $this->result['status']
				/* translators: %s: date. */
				? sprintf( __( 'Your subscription ended on %s. You will not be charged again.', 'remindproof' ), wp_date( wc_date_format(), $this->result['end'] ) )
				/* translators: %s: date. */
				: ( 'active' === $this->result['status']
					/* translators: %s: date. */
					? sprintf( __( 'Your subscription ends on %s, the date you asked for.', 'remindproof' ), wp_date( wc_date_format(), $this->result['end'] ) )
					/* translators: %s: date. */
					: sprintf( __( 'Your subscription ends on %s. You keep access until then and will not be charged again.', 'remindproof' ), wp_date( wc_date_format(), $this->result['end'] ) ) ),
		);

		// The German form: its content confirmed back (§312k(4)).
		$d = $this->result['declaration'] ?? array();
		if ( array() !== $d ) {
			/* translators: %s: name. */
			$out[] = sprintf( __( 'Name: %s', 'remindproof' ), $d['name'] ?? '' );
			$out[] = 'extraordinary' === ( $d['type'] ?? '' ) ? __( 'Type: extraordinary termination', 'remindproof' ) : __( 'Type: ordinary termination', 'remindproof' );
			if ( '' !== ( $d['reason'] ?? '' ) ) {
				/* translators: %s: the reason given. */
				$out[] = sprintf( __( 'Reason: %s', 'remindproof' ), $d['reason'] );
			}
			$out[] = '' === ( $d['date'] ?? '' )
				? __( 'Termination date asked for: the earliest possible date', 'remindproof' )
				/* translators: %s: date. */
				: sprintf( __( 'Termination date asked for: %s', 'remindproof' ), wp_date( wc_date_format(), ( new DateTimeImmutable( $d['date'], wp_timezone() ) )->getTimestamp() ) );
		}

		return $out;
	}

	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->args( false ), '', $this->template_base );
	}

	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->args( true ), '', $this->template_base );
	}

	private function args( bool $plain ): array {
		return array(
			'email'              => $this,
			'lines'              => $this->lines(),
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
		);
	}
}
