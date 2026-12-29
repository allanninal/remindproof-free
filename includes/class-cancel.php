<?php
/**
 * The online cancel page (plan 3.5; spike S-4): a My Account page with one
 * confirm button, cancelling through WooCommerce Subscriptions' own customer
 * handler so every one of its hooks still fires, then a confirmation email with
 * the time received and the date the subscription ends.
 *
 * WooCommerce Subscriptions' own cancel is a one-click link with no confirmation
 * and no email to the customer; it keeps working (S-4). Offering a way to cancel
 * online is what the law asks, so this page needs no licence.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Cancel {

	public const ENDPOINT = 'remindproof-cancel';

	private const NONCE = 'remindproof_cancel_';

	/** Bumped when the endpoint changes, so pretty permalinks are flushed once. */
	private const REWRITE_VERSION = '1';

	public static function boot(): void {
		add_filter( 'woocommerce_get_query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( self::class, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( self::class, 'render' ) );
		add_action( 'template_redirect', array( self::class, 'handle' ) );
		add_action( 'init', array( self::class, 'maybe_flush' ), 99 );
		add_filter( 'woocommerce_email_classes', array( self::class, 'register_email' ) );
		add_filter( 'wcs_view_subscription_actions', array( self::class, 'replace_link' ), 20, 2 );
		add_filter( 'remindproof_cancel_link', array( self::class, 'link_for' ), 10, 2 );
	}

	/** @param array<string,string> $vars */
	public static function query_vars( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;

		return $vars;
	}

	public static function title() {
		return __( 'Cancel your subscription', 'remindproof' );
	}

	public static function maybe_flush(): void {
		if ( self::REWRITE_VERSION !== get_option( 'remindproof_rewrite_version' ) ) {
			flush_rewrite_rules( false );
			update_option( 'remindproof_rewrite_version', self::REWRITE_VERSION, true );
		}
	}

	public static function url( WC_Subscription $subscription ): string {
		return wc_get_endpoint_url( self::ENDPOINT, (string) $subscription->get_id(), wc_get_page_permalink( 'myaccount' ) );
	}

	/** @param mixed $url @param mixed $subscription */
	public static function link_for( $url, $subscription ) {
		return $subscription instanceof WC_Subscription ? self::url( $subscription ) : $url;
	}

	/**
	 * @param array<string,array{url:string,name:string}> $actions
	 * @param mixed                                       $subscription
	 */
	public static function replace_link( $actions, $subscription ) {
		if ( isset( $actions['cancel'] ) && $subscription instanceof WC_Subscription ) {
			$actions['cancel']['url'] = self::url( $subscription );
		}

		return $actions;
	}

	/**
	 * The subscription this customer may cancel, or null. A subscription that is not
	 * theirs and one that does not exist give the same null.
	 */
	public static function own_subscription( int $subscription_id ): ?WC_Subscription {
		$subscription = $subscription_id > 0 ? wcs_get_subscription( $subscription_id ) : null;
		$user_id      = get_current_user_id();
		if ( ! $subscription instanceof WC_Subscription || 0 === $user_id || (int) $subscription->get_customer_id() !== $user_id ) {
			return null;
		}

		return $subscription;
	}

	/** WooCommerce Subscriptions' own rule for when a customer may cancel online. */
	public static function can_cancel( WC_Subscription $subscription ): bool {
		return isset( wcs_get_all_user_actions_for_subscription( $subscription, get_current_user_id() )['cancel'] );
	}

	/** @param mixed $value The subscription id from the URL. */
	public static function render( $value ): void {
		$subscription = self::own_subscription( absint( $value ) );
		if ( null === $subscription ) {
			echo '<p class="remindproof-cancel__none">' . esc_html__( 'We could not find that subscription in your account.', 'remindproof' ) . '</p>';
			return;
		}
		if ( ! self::can_cancel( $subscription ) ) {
			$end = $subscription->get_time( 'end' );
			echo '<p class="remindproof-cancel__done">' . esc_html(
				$end
					/* translators: %s: the date the subscription ends. */
					? sprintf( __( 'This subscription is already cancelled. It ends on %s.', 'remindproof' ), wp_date( wc_date_format(), $end ) )
					: __( 'This subscription cannot be cancelled online at the moment. Please contact us.', 'remindproof' )
			) . '</p>';
			return;
		}

		$prepaid = $subscription->calculate_date( 'end_of_prepaid_term' );
		$until   = $prepaid ? (int) strtotime( $prepaid . ' UTC' ) : 0;
		$names   = array();
		foreach ( $subscription->get_items() as $item ) {
			$names[] = $item->get_name();
		}
		echo '<div class="remindproof-cancel">';
		/* translators: 1: subscription number, 2: product names. */
		echo '<p>' . esc_html( sprintf( __( 'Subscription #%1$s: %2$s', 'remindproof' ), $subscription->get_order_number(), implode( ', ', $names ) ) ) . '</p>';
		echo '<p>' . esc_html(
			$until > time()
				/* translators: %s: the date the paid period ends. */
				? sprintf( __( 'If you cancel, you will not be charged again. You keep access until %s, the end of the period you have paid for.', 'remindproof' ), wp_date( wc_date_format(), $until ) )
				: __( 'If you cancel, you will not be charged again.', 'remindproof' )
		) . '</p>';

		/**
		 * What goes around the cancel button. The button itself is always there and
		 * always first: 'before' may only add a question above it, 'after' goes below.
		 *
		 * @param array{label:string,before:?callable,after:?callable} $page
		 */
		$page = apply_filters(
			'remindproof_cancel_page',
			array(
				'label'  => __( 'Cancel my subscription', 'remindproof' ),
				'before' => null,
				'after'  => null,
			),
			$subscription
		);
		if ( $page['before'] ) {
			( $page['before'] )();
		}
		// The cancel button comes first: no offer is ever above it (CA 17602(e), CO 6-1-732(2.5), NY 527-a).
		// And it looks like a button: a block theme styles wp-element-button, not WooCommerce's
		// "button", so without it Twenty Twenty-Five drew a browser-default button 20px high.
		echo '<form method="post" class="remindproof-cancel__form">';
		wp_nonce_field( self::NONCE . $subscription->get_id(), '_remindproof_nonce' );
		echo '<input type="hidden" name="remindproof_cancel_subscription" value="' . esc_attr( (string) $subscription->get_id() ) . '">';
		echo '<button type="submit" class="button wp-element-button remindproof-cancel__confirm">' . esc_html( $page['label'] ) . '</button>';
		echo '</form></div>';

		if ( $page['after'] ) {
			( $page['after'] )();
		}
	}

	/** The confirm button's POST: cancel through WooCommerce Subscriptions, confirm, redirect. */
	public static function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified below, per subscription.
		if ( ! isset( $_POST['remindproof_cancel_subscription'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line.
		$id           = absint( wp_unslash( $_POST['remindproof_cancel_subscription'] ) );
		$nonce        = isset( $_POST['_remindproof_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_remindproof_nonce'] ) ) : '';
		$subscription = self::own_subscription( $id );
		if ( null === $subscription || ! wp_verify_nonce( $nonce, self::NONCE . $id ) ) {
			wc_add_notice( __( 'That request could not be completed. Please try again.', 'remindproof' ), 'error' );
			return;
		}
		if ( ! self::can_cancel( $subscription ) ) {
			return;
		}

		$result = self::cancel( $subscription, 'my_account' );
		if ( null !== $result ) {
			wc_add_notice(
				/* translators: %s: the date the subscription ends. */
				sprintf( __( 'Your subscription is cancelled. It ends on %s. We have emailed you a confirmation.', 'remindproof' ), wp_date( wc_date_format(), $result['end'] ) )
			);
		}
		wp_safe_redirect( $subscription->get_view_order_url() );
		exit;
	}

	/**
	 * Cancel through WooCommerce Subscriptions' customer handler (every WCS hook fires;
	 * pending cancellation until the paid-through date, S-4), then confirm by email
	 * and log it. The dates are read after the change.
	 *
	 * @param array<string,string> $declaration The German form's content (Remindproof_Kuendigung), confirmed back in the email.
	 * @return array{status:string,received:int,end:int,emailed:string}|null Null when WooCommerce Subscriptions refused.
	 */
	public static function cancel( WC_Subscription $subscription, string $via, array $declaration = array() ): ?array {
		$user_id = (int) $subscription->get_customer_id();
		if ( ! WCS_User_Change_Status_Handler::validate_request( $user_id, $subscription, 'cancelled', null ) ) {
			return null;
		}
		WCS_User_Change_Status_Handler::change_users_subscription( $subscription, 'cancelled' );
		self::drop_wcs_cancelled_notice();
		$after = wcs_get_subscription( $subscription->get_id() );
		if ( ! $after || ! $after->has_status( array( 'pending-cancel', 'cancelled' ) ) ) {
			return null;
		}
		$result            = array(
			'status'      => $after->get_status(),
			'received'    => (int) ( $after->get_time( 'cancelled' ) ?: time() ),
			'end'         => (int) ( $after->get_time( 'end' ) ?: time() ),
			'declaration' => $declaration,
			'emailed'     => '',
		);
		$result['emailed'] = self::confirm( $after, $result, 'de_button' === $via );
		self::log( $after, $via, $result );

		return $result;
	}

	/**
	 * WooCommerce Subscriptions' handler adds "Your subscription has been cancelled." and the
	 * My Account path adds ours, with the end date and the email: two notices saying the same
	 * thing (S4, Phase 7.2). Only that one notice goes, matched by WooCommerce Subscriptions'
	 * own translated words, so any other notice it adds still shows.
	 */
	private static function drop_wcs_cancelled_notice(): void {
		if ( ! function_exists( 'wc_get_notices' ) || ! WC()->session ) {
			return;
		}
		$theirs  = _x( 'Your subscription has been cancelled.', 'Notice displayed to user confirming their action.', 'woocommerce-subscriptions' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce Subscriptions' own string, to recognise it.
		$notices = wc_get_notices();

		$notices['success'] = array_values(
			array_filter(
				(array) ( $notices['success'] ?? array() ),
				static fn( $n ): bool => ( is_array( $n ) ? (string) ( $n['notice'] ?? '' ) : (string) $n ) !== $theirs
			)
		);
		wc_set_notices( $notices );
	}

	/**
	 * The event: how, the status, the times, which email confirmed it. Of the German form
	 * only the type, the date asked for and whether a reason was given: names and reasons
	 * stay out of the log (they are in the customer's email).
	 *
	 * @param array{status:string,received:int,end:int,emailed:string,declaration?:array<string,string>} $result
	 */
	public static function log( WC_Subscription $subscription, string $via, array $result ): void {
		$detail = array(
			'via'          => $via,
			'status'       => $result['status'],
			'received'     => gmdate( 'Y-m-d H:i:s', $result['received'] ),
			'end'          => gmdate( 'Y-m-d H:i:s', $result['end'] ),
			'confirmation' => $result['emailed'],
		);
		if ( ! empty( $result['declaration'] ) ) {
			$d                = $result['declaration'];
			$detail['type']   = $d['type'] ?? '';
			$detail['asked']  = $d['date'] ?? '';
			$detail['reason'] = '' !== ( $d['reason'] ?? '' );
		}
		Remindproof_Event_Repo::log( $subscription->get_id(), 'cancelled', $detail, 'customer:' . (int) $subscription->get_customer_id() );
	}

	/**
	 * The confirmation email. WooCommerce Subscriptions 9.4.0+ has an optional customer
	 * email of its own (off by default, S-4); when it is on it has just been sent and
	 * ours would be a duplicate, except in Germany and for the German button, where
	 * §312k(4) needs ours: it carries the declaration and the time received.
	 *
	 * @param array{status:string,received:int,end:int} $result
	 * @return string remindproof, wcs, or failed.
	 */
	public static function confirm( WC_Subscription $subscription, array $result, bool $always_ours = false ): string {
		$emails = WC()->mailer()->get_emails();
		$theirs = $emails['WCS_Email_Customer_Cancelled_Subscription'] ?? null;
		if ( ! $always_ours && 'DE' !== $subscription->get_billing_country() && $theirs instanceof WC_Email && $theirs->is_enabled() ) {
			return 'wcs';
		}
		$ours = $emails['Remindproof_Email_Cancelled'] ?? null;

		return $ours instanceof Remindproof_Email_Cancelled && $ours->send_for( $subscription, $result ) ? 'remindproof' : 'failed';
	}

	/** @param array<string,WC_Email> $emails */
	public static function register_email( $emails ) {
		require_once REMINDPROOF_PATH . 'includes/emails/class-email-cancelled.php';
		$emails['Remindproof_Email_Cancelled'] = new Remindproof_Email_Cancelled();

		return $emails;
	}
}
