<?php
/**
 * A panel on each subscription's edit screen (plan 3.1): its consent record,
 * the rules that apply and where, who sends which reminder, what is queued,
 * and the latest steps of its log in words. And a shorter one on each order's
 * edit screen: the consent recorded at that checkout, per subscription it made
 * (plan 5.3, "consent visible in the order and subscription"). Read only. Both
 * edit screens: the posts table and HPOS.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Metabox {

	public static function boot(): void {
		add_action( 'add_meta_boxes', array( self::class, 'register' ) );
	}

	public static function register(): void {
		$screens = array( 'shop_subscription' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop_subscription' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'remindproof',
				__( 'Remindproof', 'remindproof' ),
				static function ( $post_or_order ): void {
					$subscription = $post_or_order instanceof WC_Subscription ? $post_or_order : wcs_get_subscription( $post_or_order->ID ?? 0 );
					if ( $subscription instanceof WC_Subscription ) {
						echo self::html( $subscription ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes everything.
					}
				},
				$screen,
				'side'
			);
		}

		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box(
				'remindproof-order',
				__( 'Remindproof', 'remindproof' ),
				static function ( $post_or_order ): void {
					$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID ?? 0 );
					if ( $order instanceof WC_Order && ! $order instanceof WC_Subscription ) {
						echo self::order_html( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- order_html() escapes everything.
					}
				},
				$screen,
				'side'
			);
		}
	}

	/** The consent recorded at this order's checkout, one line per subscription it made. */
	public static function order_html( WC_Order $order ): string {
		$records = Remindproof_Consent_Repo::for_people( array(), array( $order->get_id() ) );
		if ( array() === $records ) {
			return '<p>' . esc_html__( 'Consent: no record for this order.', 'remindproof' ) . '</p>';
		}
		$html = '';
		foreach ( $records as $r ) {
			$given = 'given' === $r['status'];
			/* translators: 1: subscription number, 2: agreed or missing, 3: date, 4: checkout. */
			$html .= '<p>' . esc_html( sprintf( __( 'Subscription #%1$s: consent %2$s, %3$s, %4$s checkout.', 'remindproof' ), (string) $r['subscription_id'], $given ? __( 'agreed', 'remindproof' ) : __( 'missing', 'remindproof' ), get_date_from_gmt( (string) $r['consented_at'], 'Y-m-d H:i' ), (string) $r['channel'] ) );
			$html .= Remindproof_Consent_Record::verify( $r ) ? '' : ' <strong>' . esc_html__( 'The record has changed since it was written.', 'remindproof' ) . '</strong>';
			$html .= ' <a href="' . esc_url( Remindproof_Admin::url( 'records', array( 'subscription' => (int) $r['subscription_id'] ) ) ) . '">' . esc_html__( 'Records', 'remindproof' ) . '</a></p>';
		}

		return $html;
	}

	public static function html( WC_Subscription $subscription ): string {
		$id   = $subscription->get_id();
		$html = '';

		$records = Remindproof_Consent_Repo::for_subscription( $id );
		$latest  = $records ? $records[ count( $records ) - 1 ] : null;
		if ( null === $latest ) {
			$html .= '<p>' . esc_html__( 'Consent: no record (made in the admin, imported, or from before Remindproof).', 'remindproof' ) . '</p>';
		} else {
			$given = 'given' === $latest['status'];
			/* translators: 1: agreed or missing, 2: date, 3: checkout. */
			$html .= '<p>' . esc_html( sprintf( __( 'Consent: %1$s, %2$s, %3$s checkout.', 'remindproof' ), $given ? __( 'agreed', 'remindproof' ) : __( 'missing', 'remindproof' ), get_date_from_gmt( (string) $latest['consented_at'], 'Y-m-d H:i' ), (string) $latest['channel'] ) );
			$html .= Remindproof_Consent_Record::verify( $latest ) ? '' : ' <strong>' . esc_html__( 'The record has changed since it was written.', 'remindproof' ) . '</strong>';
			$html .= ' <a href="' . esc_url( Remindproof_Admin::url( 'records', array( 'subscription' => $id ) ) ) . '">' . esc_html__( 'Records', 'remindproof' ) . '</a></p>';
		}

		$facts = Remindproof_Facts::of( $subscription );
		if ( null !== $facts ) {
			$where = Remindproof_Jurisdiction::for_subscription( $facts );
			$rules = array_keys( array_filter( Remindproof_Rules::for_facts( $facts ), static fn( Remindproof_Rule $r ): bool => $r->is_reminder() && Remindproof_Applicability::applies( $r, $facts ) ) );
			/* translators: 1: places, 2: rule ids. */
			$html .= '<p>' . esc_html( sprintf( __( 'Where: %1$s. Reminder rules: %2$s.', 'remindproof' ), $where ? implode( ', ', $where ) : __( 'no state on file', 'remindproof' ), $rules ? implode( ', ', $rules ) : __( 'none', 'remindproof' ) ) ) . '</p>';
			$owned = Remindproof_Takeover::enabled() ? Remindproof_Takeover::owned_types( $subscription ) : array();
			$html .= '<p>' . esc_html(
				$owned
					/* translators: %s: notification types. */
					? sprintf( __( 'Remindproof sends its %s reminder; WooCommerce Subscriptions does not.', 'remindproof' ), implode( ', ', array_map( static fn( string $t ): string => 'next_payment' === $t ? __( 'renewal', 'remindproof' ) : __( 'trial', 'remindproof' ), $owned ) ) )
					: __( 'WooCommerce Subscriptions\' own reminders work as you set them.', 'remindproof' )
			) . '</p>';
		}

		$queued = Remindproof_Scheduler::queued( $id );
		if ( $queued ) {
			$html .= '<p><strong>' . esc_html__( 'Queued', 'remindproof' ) . '</strong></p><ul>';
			foreach ( $queued as $q ) {
				/* translators: 1: reminder, 2: send day, 3: event day. */
				$html .= '<li>' . esc_html( sprintf( __( '%1$s on %2$s, for %3$s', 'remindproof' ), Remindproof_Screen_Reminders::kind_label( (string) $q['kind'] ), (string) $q['planned_for'], (string) $q['event'] ) ) . '</li>';
			}
			$html .= '</ul>';
		}

		$events = array_slice( array_reverse( Remindproof_Event_Repo::for_subscription( $id ) ), 0, 8 );
		if ( $events ) {
			$html .= '<p><strong>' . esc_html__( 'Latest', 'remindproof' ) . '</strong></p><ul>';
			foreach ( $events as $e ) {
				$words = in_array( $e['kind'], Remindproof_Screen_Reminders::LOG_KINDS, true ) ? Remindproof_Screen_Reminders::outcome( $e ) : self::other( $e );
				$html .= '<li>' . esc_html( get_date_from_gmt( (string) $e['logged_at'], 'Y-m-d' ) . ' ' . ( '' !== (string) $e['reminder'] ? Remindproof_Screen_Reminders::kind_label( (string) $e['reminder'] ) . ': ' : '' ) . $words ) . '</li>';
			}
			$html .= '</ul>';
		}

		return $html;
	}

	private static function other( array $e ): string {
		$words = array(
			'cancelled'          => __( 'Cancelled by the customer online.', 'remindproof' ),
			'offers_shown'       => __( 'Save offers shown on the cancel page.', 'remindproof' ),
			'paused_by_offer'    => __( 'Paused from a save offer.', 'remindproof' ),
			'consent_anonymised' => __( 'Consent record anonymised on request.', 'remindproof' ),
			'consent_purged'     => __( 'Consent record deleted after its retention.', 'remindproof' ),
		);

		return $words[ $e['kind'] ] ?? (string) $e['kind'];
	}
}
