<?php
/**
 * The German cancellation button (§312k BGB; plan 3.6, 3.6a).
 *
 * Button one, "Verträge hier kündigen", is a link on every page (footer), on
 * the My Account dashboard and wherever the shortcode [remindproof_kuendigen]
 * is placed, reachable without logging in (BGH I ZR 161/24). It leads to the
 * confirmation page, a page Remindproof creates holding [remindproof_kuendigung]:
 * only the form §312k(2) Nr. 2 asks for and button two, "jetzt kündigen". No
 * offer, pause, survey or "are you sure" (BGH I ZR 200/25), and the form fires
 * no hook another plugin could add to.
 *
 * After button two the declaration is shown at once with the date and time it
 * was received, and emailed at once with the date the contract ends (Abs. 4).
 * A visitor names the contract by its number and billing email; the answer is
 * the same whether or not that pair exists, and attempts are limited per address
 * and per contract number. The cancellation goes through WooCommerce
 * Subscriptions' customer handler (Remindproof_Cancel::cancel()).
 *
 * Needs no licence: the button never disappears.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Kuendigung {

	public const PAGE_OPTION = 'remindproof_kuendigung_page';

	private const NONCE = 'remindproof_kuendigung';

	/** Attempts allowed per hour, per visitor address and per contract number. */
	public const LIMIT_PER_IP       = 5;
	public const LIMIT_PER_CONTRACT = 5;

	/** The result of a POST in this request, shown in place of the form. */
	private static ?array $result = null;

	public static function boot(): void {
		if ( ! self::enabled() ) {
			return;
		}
		add_shortcode( 'remindproof_kuendigen', array( self::class, 'button' ) );
		add_shortcode( 'remindproof_kuendigung', array( self::class, 'page' ) );
		add_action( 'init', array( self::class, 'ensure_page' ), 20 );
		add_action( 'wp_footer', array( self::class, 'footer' ) );
		add_action( 'woocommerce_account_dashboard', array( self::class, 'account' ) );
		add_action( 'template_redirect', array( self::class, 'handle' ) );
	}

	/** Setting de_button: on, off, or auto (on when the store is based in Germany). */
	public static function enabled(): bool {
		$setting = (string) Remindproof_Settings::get()['de_button'];
		if ( 'auto' === $setting ) {
			// The option, not WC()->countries, which does not exist yet at plugins_loaded. "DE" or "DE:BE".
			return 'DE' === strtoupper( strtok( (string) get_option( 'woocommerce_default_country', '' ), ':' ) );
		}

		return 'on' === $setting;
	}

	/** The confirmation page, created once; recreated if it was deleted. */
	public static function ensure_page(): void {
		$id = (int) get_option( self::PAGE_OPTION );
		if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
			return;
		}
		$id = wp_insert_post(
			array(
				'post_title'   => 'Kündigung',
				'post_name'    => 'kuendigung',
				'post_content' => '<!-- wp:shortcode -->[remindproof_kuendigung]<!-- /wp:shortcode -->',
				'post_status'  => 'publish',
				'post_type'    => 'page',
			)
		);
		if ( $id > 0 ) {
			update_option( self::PAGE_OPTION, $id, true );
		}
	}

	public static function url(): string {
		$id = (int) get_option( self::PAGE_OPTION );

		return $id > 0 ? (string) get_permalink( $id ) : '';
	}

	/** Button one. */
	public static function button(): string {
		$url = self::url();

		return '' === $url ? '' : '<a class="button wp-element-button remindproof-kuendigen" href="' . esc_url( $url ) . '">' . esc_html( Remindproof_De_Labels::CANCEL_BUTTON ) . '</a>';
	}

	public static function footer(): void {
		echo '<p class="remindproof-kuendigen-footer">' . self::button() . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
	}

	public static function account(): void {
		echo '<p class="remindproof-kuendigen-account">' . self::button() . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button().
	}

	/**
	 * The confirmation page's content: the form, or after button two the received
	 * declaration. No do_action() or apply_filters() of Remindproof's own here: nothing
	 * may be added to this page (BGH I ZR 200/25).
	 */
	public static function page(): string {
		if ( null !== self::$result ) {
			return self::received( self::$result );
		}
		$email = is_user_logged_in() ? (string) wp_get_current_user()->user_email : '';
		$f     = static fn( string $label, string $field ): string => '<p><label>' . esc_html( $label ) . '<br>' . $field . '</label></p>';

		return '<form method="post" class="remindproof-kuendigung">'
			. wp_nonce_field( self::NONCE, '_remindproof_kuendigung_nonce', false, false )
			. '<fieldset><legend>' . esc_html__( 'Type of termination', 'remindproof' ) . '</legend>'
			. '<label><input type="radio" name="rp_type" value="ordinary" checked> ' . esc_html__( 'Ordinary termination', 'remindproof' ) . '</label><br>'
			. '<label><input type="radio" name="rp_type" value="extraordinary"> ' . esc_html__( 'Extraordinary termination, for the reason below', 'remindproof' ) . '</label>'
			. '</fieldset>'
			. $f( __( 'Reason (only for an extraordinary termination)', 'remindproof' ), '<textarea name="rp_reason" rows="3" maxlength="1000"></textarea>' )
			. $f( __( 'Your name', 'remindproof' ), '<input type="text" name="rp_name" required maxlength="200">' )
			. $f( __( 'Contract (subscription) number', 'remindproof' ), '<input type="text" name="rp_contract" required maxlength="20" inputmode="numeric">' )
			. $f( __( 'Termination date (optional; leave empty for the earliest possible date)', 'remindproof' ), '<input type="date" name="rp_date">' )
			. $f( __( 'Email address for the confirmation (the one on the contract)', 'remindproof' ), '<input type="email" name="rp_email" required maxlength="200" value="' . esc_attr( $email ) . '">' )
			. '<p><button type="submit" class="button wp-element-button remindproof-kuendigung__confirm" name="rp_submit" value="1">' . esc_html( Remindproof_De_Labels::CONFIRM_BUTTON ) . '</button></p>'
			. '</form>';
	}

	/** Button two's POST. The result is shown on the same page, in place of the form. */
	public static function handle(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified below.
		if ( ! isset( $_POST['rp_submit'], $_POST['rp_contract'] ) || ! is_page( (int) get_option( self::PAGE_OPTION ) ) ) {
			return;
		}
		$in    = array(
			'type'     => 'extraordinary' === sanitize_key( wp_unslash( $_POST['rp_type'] ?? '' ) ) ? 'extraordinary' : 'ordinary',
			'reason'   => sanitize_textarea_field( wp_unslash( $_POST['rp_reason'] ?? '' ) ),
			'name'     => sanitize_text_field( wp_unslash( $_POST['rp_name'] ?? '' ) ),
			'contract' => preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['rp_contract'] ) ) ),
			'date'     => sanitize_text_field( wp_unslash( $_POST['rp_date'] ?? '' ) ),
			'email'    => sanitize_email( wp_unslash( $_POST['rp_email'] ?? '' ) ),
		);
		$nonce = sanitize_text_field( wp_unslash( $_POST['_remindproof_kuendigung_nonce'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			self::$result = array( 'error' => __( 'The form had expired. Please reload the page and send it again.', 'remindproof' ) );
			return;
		}
		if ( '' === $in['contract'] || '' === $in['name'] || ! is_email( $in['email'] ) || ( '' !== $in['date'] && 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $in['date'] ) ) ) {
			self::$result = array( 'error' => __( 'Please fill in your name, the contract number and a valid email address.', 'remindproof' ) );
			return;
		}
		if ( self::over_limit( self::ip(), $in['contract'] ) ) {
			self::$result = array( 'error' => __( 'Too many attempts. Please try again in an hour.', 'remindproof' ) );
			return;
		}
		self::$result = array(
			'in'       => $in,
			'received' => time(),
		);
		self::process( $in );
	}

	/**
	 * Count this attempt; true when the address or the contract number has had too many
	 * in the last hour. Counted whether or not the contract exists, so the limit says nothing.
	 */
	public static function over_limit( string $ip, string $contract ): bool {
		$over = false;
		foreach ( array(
			'ip'       => array( $ip, self::LIMIT_PER_IP ),
			'contract' => array( $contract, self::LIMIT_PER_CONTRACT ),
		) as $kind => $pair ) {
			$key   = 'remindproof_rl_' . $kind . '_' . substr( hash( 'sha256', wp_salt() . $pair[0] ), 0, 24 );
			$count = (int) get_transient( $key ) + 1;
			set_transient( $key, $count, HOUR_IN_SECONDS );
			$over = $over || $count > $pair[1];
		}

		return $over;
	}

	/** The contract named, if the email matches it, or the visitor is its logged-in owner. */
	public static function find( string $contract, string $email ): ?WC_Subscription {
		$subscription = wcs_get_subscription( (int) $contract );
		if ( ! $subscription instanceof WC_Subscription ) {
			return null;
		}
		$owner = is_user_logged_in() && (int) $subscription->get_customer_id() === get_current_user_id();
		$match = '' !== $email && 0 === strcasecmp( trim( (string) $subscription->get_billing_email() ), trim( $email ) );

		return $owner || $match ? $subscription : null;
	}

	/**
	 * Carry out the declaration. A date after the earliest possible end sets the contract's
	 * end to that date; otherwise it ends at the earliest date, through WooCommerce
	 * Subscriptions' customer handler. Either way it is confirmed by email and logged.
	 *
	 * @param array{type:string,reason:string,name:string,contract:string,date:string,email:string} $in
	 */
	private static function process( array $in ): void {
		$subscription = self::find( $in['contract'], $in['email'] );
		if ( null === $subscription || ! $subscription->has_status( array( 'active', 'on-hold' ) ) ) {
			return;
		}
		$declaration = array(
			'type'     => $in['type'],
			'reason'   => $in['reason'],
			'name'     => $in['name'],
			'contract' => $in['contract'],
			'date'     => $in['date'],
		);
		$prepaid     = $subscription->calculate_date( 'end_of_prepaid_term' );
		$wanted      = '' === $in['date'] ? 0 : ( new DateTimeImmutable( $in['date'], wp_timezone() ) )->getTimestamp();
		if ( $wanted > 0 && $prepaid && $wanted > (int) strtotime( $prepaid . ' UTC' ) ) {
			try {
				$subscription->update_dates( array( 'end' => gmdate( 'Y-m-d H:i:s', $wanted ) ) );
				$result            = array(
					'status'      => $subscription->get_status(),
					'received'    => time(),
					'end'         => $wanted,
					'declaration' => $declaration,
				);
				$result['emailed'] = Remindproof_Cancel::confirm( $subscription, $result, true );
				Remindproof_Cancel::log( $subscription, 'de_button', $result );
				return;
			} catch ( Exception $e ) {
				// WooCommerce Subscriptions refused the date: end at the earliest date instead, as Abs. 5 allows.
				unset( $e );
			}
		}
		Remindproof_Cancel::cancel( $subscription, 'de_button', $declaration );
	}

	/** The page after button two: the same words whether or not the contract was found. */
	private static function received( array $r ): string {
		if ( isset( $r['error'] ) ) {
			return '<p class="remindproof-kuendigung__error">' . esc_html( $r['error'] ) . '</p>';
		}
		$in    = $r['in'];
		$lines = array(
			/* translators: %s: date and time. */
			sprintf( __( 'We received your termination on %s.', 'remindproof' ), wp_date( wc_date_format() . ' ' . wc_time_format(), $r['received'] ) ),
			/* translators: %s: contract number. */
			sprintf( __( 'Contract number: %s', 'remindproof' ), $in['contract'] ),
			/* translators: %s: name. */
			sprintf( __( 'Name: %s', 'remindproof' ), $in['name'] ),
			'extraordinary' === $in['type'] ? __( 'Type: extraordinary termination', 'remindproof' ) : __( 'Type: ordinary termination', 'remindproof' ),
		);
		if ( '' !== $in['reason'] ) {
			/* translators: %s: the reason given. */
			$lines[] = sprintf( __( 'Reason: %s', 'remindproof' ), $in['reason'] );
		}
		$lines[] = '' === $in['date']
			? __( 'Termination date: the earliest possible date', 'remindproof' )
			/* translators: %s: date. */
			: sprintf( __( 'Termination date: %s', 'remindproof' ), wp_date( wc_date_format(), ( new DateTimeImmutable( $in['date'], wp_timezone() ) )->getTimestamp() ) );
		/* translators: %s: email address. */
		$lines[] = sprintf( __( 'If the contract number and email address match a contract, the confirmation with the date your contract ends has been sent to %s.', 'remindproof' ), $in['email'] );
		$lines[] = __( 'Please save or print this page for your records.', 'remindproof' );

		return '<div class="remindproof-kuendigung__received"><p>' . implode( '</p><p>', array_map( 'esc_html', $lines ) ) . '</p></div>';
	}

	private static function ip(): string {
		// The connecting address only: a forwarded header is the visitor's to set.
		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}
}
