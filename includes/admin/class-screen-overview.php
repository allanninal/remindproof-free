<?php
/**
 * The Overview (plan 4.3): consent coverage, reminders, WooCommerce
 * Subscriptions and the takeover, the rules, and every warning a merchant must
 * act on, in words: not the live site, an untested WooCommerce Subscriptions
 * version, states that expect phone or mail handling, another plugin changing
 * the subscription's buttons (it can hide the cancel button), and extraordinary
 * German terminations to review.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Screen_Overview {

	public static function boot(): void {}

	/**
	 * Everything the screen shows, computed, so the integration suite reads it directly.
	 *
	 * @return array<string,mixed>
	 */
	public static function data(): array {
		$since    = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$settings = Remindproof_Settings::get();
		$enabled  = Remindproof_Rules::table()->enabled( (array) $settings['rules'] );
		$all      = Remindproof_Rules::table()->all();
		$offline  = array_values( array_unique( array_map( static fn( Remindproof_Rule $r ): string => $r->jurisdiction, array_filter( $enabled, static fn( Remindproof_Rule $r ): bool => $r->needs_offline ) ) ) );
		sort( $offline );

		$queued = 0;
		if ( class_exists( 'ActionScheduler_Store' ) ) {
			$queued = (int) ActionScheduler_Store::instance()->query_actions(
				array(
					'hook'   => Remindproof_Scheduler::HOOK,
					'status' => ActionScheduler_Store::STATUS_PENDING,
				),
				'count'
			);
		}

		$extraordinary = array();
		foreach ( Remindproof_Event_Repo::latest( 'cancelled', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), 200 ) as $e ) {
			$d = json_decode( (string) $e['detail'], true );
			if ( 'extraordinary' === ( $d['type'] ?? '' ) ) {
				$extraordinary[] = array(
					'subscription_id' => (int) $e['subscription_id'],
					'received'        => (string) ( $d['received'] ?? $e['logged_at'] ),
				);
			}
		}

		return array(
			'production'    => Remindproof_Scheduler::is_production(),
			'coverage'      => Remindproof_Coverage::summary(),
			'queued'        => $queued,
			'events'        => Remindproof_Event_Repo::counts_since( $since, array( 'sent', 'sent_by_hand', 'failed', 'failed_by_hand', 'skipped', 'skipped_too_late', 'skipped_window_closed', 'cancelled', 'offers_shown', 'paused_by_offer' ) ),
			'wcs_version'   => Remindproof_Takeover::wcs_version(),
			'wcs_tested'    => Remindproof_Takeover::version_tested( Remindproof_Takeover::wcs_version() ),
			'takeover'      => Remindproof_Takeover::enabled(),
			'takeover_set'  => (bool) $settings['takeover'],
			'wcs_reminders' => is_callable( array( 'WC_Subscriptions_Email_Notifications', 'notifications_globally_enabled' ) ) && WC_Subscriptions_Email_Notifications::notifications_globally_enabled(),
			'rules'         => array(
				'enabled'        => count( $enabled ),
				'total'          => count( $all ),
				'unverified_off' => count( array_filter( $all, static fn( Remindproof_Rule $r ): bool => ! $r->is_verified() && ! isset( $enabled[ $r->id ] ) ) ),
			),
			'offline'       => $offline,
			'offline_note'  => '' !== trim( (string) $settings['offline_instruction'] ),
			'button_hooks'  => self::foreign_callbacks( 'wcs_view_subscription_actions' ),
			'extraordinary' => $extraordinary,
		);
	}

	public static function render(): void {
		$d = self::data();
		$c = $d['coverage'];
		$e = $d['events'];

		foreach ( self::warnings( $d ) as $w ) {
			echo '<div class="rp-card rp-card--warn"><p>' . esc_html( $w ) . '</p></div>';
		}
		if ( $d['extraordinary'] ) {
			echo '<div class="rp-card rp-card--warn"><h2>' . esc_html__( 'Extraordinary terminations to review', 'remindproof' ) . '</h2><p>' . esc_html__( 'Customers gave a reason for ending at once. Remindproof ended these at the earliest ordinary date; whether the reason allows an earlier end is your decision.', 'remindproof' ) . '</p><ul>';
			foreach ( $d['extraordinary'] as $x ) {
				echo '<li>' . Remindproof_Admin::subscription_link( $x['subscription_id'] ) . ' ' . esc_html( get_date_from_gmt( $x['received'], 'Y-m-d H:i' ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in subscription_link().
			}
			echo '</ul></div>';
		}

		echo '<div class="rp-card"><h2>' . esc_html__( 'Consent at checkout', 'remindproof' ) . '</h2><div class="rp-stats">';
		Remindproof_Admin::stat( __( 'Live subscriptions', 'remindproof' ), (string) $c['live'] );
		Remindproof_Admin::stat( __( 'Agreed', 'remindproof' ), (string) $c['given'], 'ok' );
		Remindproof_Admin::stat( __( 'Missing', 'remindproof' ), (string) $c['missing'], $c['missing'] ? 'bad' : '' );
		Remindproof_Admin::stat( __( 'No record', 'remindproof' ), (string) $c['none'], $c['none'] ? 'warn' : '' );
		echo '</div>';
		if ( $c['missing'] ) {
			$by = array();
			foreach ( $c['missing_by_channel'] as $channel => $n ) {
				$by[] = $channel . ': ' . $n;
			}
			/* translators: %s: counts by checkout, like "block: 2". */
			echo '<p>' . esc_html( sprintf( __( 'Missing means the customer reached checkout without ticking the box, usually through an express wallet button. By checkout: %s.', 'remindproof' ), implode( ', ', $by ) ) ) . '</p>';
		}
		if ( $c['none'] ) {
			echo '<p class="rp-muted">' . esc_html__( 'No record means the subscription was made in the admin, imported, or bought before Remindproof was installed.', 'remindproof' ) . '</p>';
		}
		echo '<p><a href="' . esc_url( Remindproof_Admin::url( 'records' ) ) . '">' . esc_html__( 'Consent records', 'remindproof' ) . '</a></p></div>';

		echo '<div class="rp-card"><h2>' . esc_html__( 'Reminders, last 30 days', 'remindproof' ) . '</h2><div class="rp-stats">';
		Remindproof_Admin::stat( __( 'Queued', 'remindproof' ), (string) $d['queued'] );
		Remindproof_Admin::stat( __( 'Sent', 'remindproof' ), (string) ( $e['sent'] + $e['sent_by_hand'] ), 'ok' );
		Remindproof_Admin::stat( __( 'Not sent', 'remindproof' ), (string) ( $e['skipped'] + $e['skipped_too_late'] + $e['skipped_window_closed'] ), ( $e['skipped_too_late'] + $e['skipped_window_closed'] ) ? 'warn' : '' );
		Remindproof_Admin::stat( __( 'Failed', 'remindproof' ), (string) ( $e['failed'] + $e['failed_by_hand'] ), $e['failed'] + $e['failed_by_hand'] ? 'bad' : '' );
		echo '</div><p class="rp-muted">' . esc_html__( 'Sent means handed to your site\'s mail function. It is not proof the email was delivered.', 'remindproof' ) . '</p>';
		echo '<p><a href="' . esc_url( Remindproof_Admin::url( 'reminders' ) ) . '">' . esc_html__( 'What will be sent, and the log', 'remindproof' ) . '</a></p></div>';

		echo '<div class="rp-card"><h2>' . esc_html__( 'WooCommerce Subscriptions', 'remindproof' ) . '</h2>';
		/* translators: %s: version. */
		echo '<p>' . esc_html( sprintf( __( 'Version %s.', 'remindproof' ), $d['wcs_version'] ) ) . ' ';
		echo esc_html(
			$d['takeover']
				? __( 'Where a state rule covers a renewal or trial reminder, Remindproof sends it in place of WooCommerce Subscriptions\' own, so a customer never gets both.', 'remindproof' )
				: ( $d['takeover_set']
					? __( 'This version has not been tested with Remindproof, so it does not take over WooCommerce Subscriptions\' reminders. Remindproof still sends its own.', 'remindproof' )
					: __( 'You chose to leave renewal and trial reminders to WooCommerce Subscriptions. Remindproof sends only the yearly notice.', 'remindproof' ) )
		) . '</p>';
		echo '<p>' . esc_html( $d['wcs_reminders'] ? __( 'WooCommerce Subscriptions\' own customer reminders are on.', 'remindproof' ) : __( 'WooCommerce Subscriptions\' own customer reminders are off.', 'remindproof' ) ) . '</p></div>';

		echo '<div class="rp-card"><h2>' . esc_html__( 'Cancellations, last 30 days', 'remindproof' ) . '</h2><div class="rp-stats">';
		Remindproof_Admin::stat( __( 'Cancelled online', 'remindproof' ), (string) $e['cancelled'] );
		/**
		 * More tiles on the cancellations card.
		 *
		 * @param array<string,int> $e Event counts by kind.
		 */
		do_action( 'remindproof_overview_cancellations', $e );
		echo '</div></div>';

		echo '<div class="rp-card"><h2>' . esc_html__( 'Rules', 'remindproof' ) . '</h2>';
		/* translators: 1: enabled rules, 2: all rules, 3: unverified rules that are off. */
		echo '<p>' . esc_html( sprintf( __( '%1$d of %2$d rules are on. %3$d unverified rules are off until you turn them on.', 'remindproof' ), $d['rules']['enabled'], $d['rules']['total'], $d['rules']['unverified_off'] ) ) . ' <a href="' . esc_url( Remindproof_Admin::url( 'rules' ) ) . '">' . esc_html__( 'Rules', 'remindproof' ) . '</a></p></div>';
	}

	/**
	 * The warnings, in the words shown.
	 *
	 * @param array<string,mixed> $d data()
	 * @return array<string,string> By kind: not_live, version, offline, buttons.
	 */
	public static function warnings( array $d ): array {
		$out = array();
		if ( ! $d['production'] ) {
			$out['not_live'] = __( 'This is not your live site (a staging copy, or not a production environment). Remindproof schedules and sends no reminders here, so a copy of your store never emails your customers.', 'remindproof' );
		}
		if ( ! $d['wcs_tested'] && $d['takeover_set'] ) {
			/* translators: 1: version, 2: lowest tested, 3: first untested. */
			$out['version'] = sprintf( __( 'WooCommerce Subscriptions %1$s has not been tested with Remindproof (tested from %2$s, below %3$s). Remindproof does not take over its reminders on this version; if they are on, a customer may get both.', 'remindproof' ), $d['wcs_version'], Remindproof_Takeover::TESTED_MIN, Remindproof_Takeover::TESTED_BELOW );
		}
		if ( $d['offline'] ) {
			/* translators: %s: jurisdictions, like "US-CT, US-MD". */
			$text = sprintf( __( 'Rules for %s also expect cancellation by phone or mail when you enrol customers that way or publish a number. This plugin cannot provide that. You must.', 'remindproof' ), implode( ', ', $d['offline'] ) );
			if ( ! $d['offline_note'] ) {
				$text .= ' ' . __( 'Add how to reach you by phone or mail under Settings, so the reminders for those states include it.', 'remindproof' );
			}
			$out['offline'] = $text;
		}
		if ( $d['button_hooks'] ) {
			/* translators: %s: callback names. */
			$out['buttons'] = sprintf( __( 'Another plugin changes the buttons on your customers\' subscription pages (%s). Check that the Cancel button is still there: several states require that customers can cancel online.', 'remindproof' ), implode( ', ', $d['button_hooks'] ) );
		}

		return $out;
	}

	/**
	 * Callbacks on a hook that are neither Remindproof's nor WooCommerce Subscriptions'.
	 *
	 * @return list<string>
	 */
	public static function foreign_callbacks( string $hook ): array {
		global $wp_filter;

		$out = array();
		if ( ! isset( $wp_filter[ $hook ] ) ) {
			return $out;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				$f    = $cb['function'];
				$name = match ( true ) {
					is_string( $f )                                => $f,
					is_array( $f ) && is_object( $f[0] )           => get_class( $f[0] ) . '::' . $f[1],
					is_array( $f )                                 => $f[0] . '::' . $f[1],
					default                                        => __( 'an unnamed function', 'remindproof' ),
				};
				// WCSG_ is WooCommerce Subscriptions' own gifting module.
				if ( 1 !== preg_match( '/^(Remindproof_|WCS_|WCSG_|WC_Subscriptions|wcs_)/', $name ) ) {
					$out[] = $name;
				}
			}
		}

		return array_values( array_unique( $out ) );
	}
}
