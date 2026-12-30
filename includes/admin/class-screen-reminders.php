<?php
/**
 * Reminders (plan 3.2, 3.4): the dry-run calendar, day by day, with who sends
 * each reminder, under which rules, whether it is queued and what would stop it;
 * the windows already closed; and the latest steps of the reminder log, in words.
 * Nothing here sends, queues or saves (Remindproof_Calendar).
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Screen_Reminders {

	public const LOG_ROWS = 100;

	/** The reminder steps the log shows. */
	public const LOG_KINDS = array( 'scheduled', 'unscheduled', 'sent', 'failed', 'skipped', 'skipped_too_late', 'skipped_window_closed', 'wcs_unscheduled', 'wcs_suppressed', 'left_to_wcs', 'sent_by_hand', 'failed_by_hand', 'skipped_by_hand' );

	public static function boot(): void {}

	public static function kind_label( string $kind ): string {
		$labels = array(
			'renewal_reminder' => __( 'Renewal reminder', 'remindproof' ),
			'trial_reminder'   => __( 'Trial reminder', 'remindproof' ),
			'annual_reminder'  => __( 'Yearly notice', 'remindproof' ),
			'expiration'       => __( 'Ending notice', 'remindproof' ),
		);

		return $labels[ $kind ] ?? $kind;
	}

	public static function render(): void {
		// Display state only, behind the capability check in Remindproof_Admin::render().
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$asked   = (int) ( $_GET['days'] ?? 60 );
		$days    = in_array( $asked, array( 30, 60, 120, 400 ), true ) ? $asked : 60;
		$preview = ! empty( $_GET['preview'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$cal = Remindproof_Calendar::build( $days, 2000, $preview );
		$sum = Remindproof_Calendar_View::summary( $cal['rows'] );

		echo '<div class="rp-card"><h2>' . esc_html__( 'What will be sent', 'remindproof' ) . '</h2>';
		echo '<p class="rp-muted">' . esc_html__( 'A dry run: nothing on this page sends, schedules or saves anything.', 'remindproof' ) . ' ';
		foreach ( array( 30, 60, 120, 400 ) as $d ) {
			/* translators: %d: days. */
			$label = sprintf( __( '%d days', 'remindproof' ), $d );
			echo $d === $days ? '<strong>' . esc_html( $label ) . '</strong> ' : '<a href="' . esc_url(
				Remindproof_Admin::url(
					'reminders',
					array(
						'days'    => $d,
						'preview' => $preview ? 1 : null,
					)
				)
			) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '<a href="' . esc_url(
			Remindproof_Admin::url(
				'reminders',
				array(
					'days'    => $days,
					'preview' => $preview ? null : 1,
				)
			)
		) . '">' . esc_html( $preview ? __( 'Hide the emails', 'remindproof' ) : __( 'Show each email', 'remindproof' ) ) . '</a></p>';
		if ( ! $cal['production'] ) {
			echo '<p class="rp-warn">' . esc_html__( 'This is not your live site: these are the reminders your live site would send. Nothing is sent from here.', 'remindproof' ) . '</p>';
		}
		if ( $cal['truncated'] ) {
			/* translators: %d: subscriptions read. */
			echo '<p class="rp-warn">' . esc_html( sprintf( __( 'Only the first %d active subscriptions were read.', 'remindproof' ), $cal['scanned'] ) ) . '</p>';
		}
		if ( $sum['not_queued'] ) {
			/* translators: %d: reminders. */
			echo '<p class="rp-warn">' . esc_html( sprintf( _n( '%d planned reminder is not in the queue; the daily check puts it back.', '%d planned reminders are not in the queue; the daily check puts them back.', $sum['not_queued'], 'remindproof' ), $sum['not_queued'] ) ) . '</p>';
		}

		$by_day = Remindproof_Calendar_View::by_day( $cal['rows'] );
		if ( array() === $by_day ) {
			echo '<p class="rp-empty">' . esc_html__( 'No reminder is due in this period.', 'remindproof' ) . '</p></div>';
		} else {
			echo '<div class="rp-scroll"><table class="widefat rp-table"><thead><tr>';
			foreach ( array( __( 'Day', 'remindproof' ), __( 'Subscription', 'remindproof' ), __( 'Reminder', 'remindproof' ), __( 'Sent by', 'remindproof' ), __( 'Rules', 'remindproof' ), __( 'State', 'remindproof' ) ) as $h ) {
				echo '<th>' . esc_html( $h ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $by_day as $day => $rows ) {
				foreach ( $rows as $i => $r ) {
					echo '<tr class="rp-cal-' . esc_attr( (string) $r['status'] ) . '">';
					echo '<td>' . ( 0 === $i ? esc_html( (string) $day ) : '' ) . '</td>';
					echo '<td>' . Remindproof_Admin::subscription_link( (int) $r['subscription_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in subscription_link().
					echo '<td>' . esc_html( self::kind_label( (string) $r['kind'] ) );
					if ( ! empty( $r['subject'] ) ) {
						echo '<details><summary>' . esc_html( (string) $r['subject'] ) . '</summary><pre class="rp-email">' . esc_html( (string) ( $r['text'] ?? '' ) ) . '</pre></details>';
					}
					echo '</td><td>' . esc_html( 'wcs' === $r['sender'] ? __( 'WooCommerce Subscriptions', 'remindproof' ) : __( 'Remindproof', 'remindproof' ) ) . '</td>';
					echo '<td>' . esc_html( implode( ', ', (array) $r['rules'] ) ) . '</td>';
					echo '<td>' . self::state_html( $r ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- state_html() escapes.
				}
			}
			echo '</tbody></table></div></div>';
		}

		echo '<div class="rp-card"><h2>' . esc_html__( 'Reminder log', 'remindproof' ) . '</h2>';
		$log = Remindproof_Event_Repo::recent( self::LOG_KINDS, self::LOG_ROWS );
		if ( array() === $log ) {
			echo '<p class="rp-empty">' . esc_html__( 'Nothing logged yet.', 'remindproof' ) . '</p></div>';
			return;
		}
		echo '<div class="rp-scroll"><table class="widefat striped rp-table"><thead><tr>';
		foreach ( array( __( 'When', 'remindproof' ), __( 'Subscription', 'remindproof' ), __( 'Reminder', 'remindproof' ), __( 'For', 'remindproof' ), __( 'What happened', 'remindproof' ) ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $log as $e ) {
			echo '<tr><td>' . esc_html( get_date_from_gmt( (string) $e['logged_at'], 'Y-m-d H:i' ) ) . '</td>';
			echo '<td>' . Remindproof_Admin::subscription_link( (int) $e['subscription_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in subscription_link().
			echo '<td>' . esc_html( self::kind_label( (string) $e['reminder'] ) ) . '</td>';
			echo '<td>' . esc_html( (string) $e['planned_for'] ) . '</td>';
			echo '<td>' . esc_html( self::outcome( $e ) ) . '</td></tr>';
		}
		echo '</tbody></table></div></div>';
	}

	/** One log row in words (Remindproof_Reminder_Outcomes). */
	public static function outcome( array $e ): string {
		$d    = json_decode( (string) $e['detail'], true );
		$text = Remindproof_Reminder_Outcomes::KINDS[ $e['kind'] ] ?? (string) $e['kind'];
		if ( 'sent' === $e['kind'] && 'hand' === ( $d['by'] ?? '' ) ) {
			$text = 'Sent by hand. ' . $text;
		}
		if ( 'unscheduled' === $e['kind'] && 'by_hand' === ( $d['why'] ?? '' ) ) {
			$text = 'Removed from the schedule: it was sent by hand.';
		}
		if ( in_array( $e['kind'], array( 'skipped', 'skipped_by_hand' ), true ) && isset( $d['reason'] ) ) {
			$text .= ' ' . ( Remindproof_Reminder_Outcomes::REASONS[ $d['reason'] ] ?? (string) $d['reason'] );
			if ( ! empty( $d['fields'] ) ) {
				$text .= ' (' . implode( ', ', (array) $d['fields'] ) . ')';
			}
		}
		if ( 'skipped_window_closed' === $e['kind'] && isset( $d['after'] ) ) {
			$text .= ' ' . ( Remindproof_Reminder_Outcomes::CLOSED_AFTER[ $d['after'] ] ?? '' );
		}

		return trim( $text );
	}

	private static function state_html( array $r ): string {
		$pill = static fn( string $tone, string $text ): string => '<span class="rp-pill rp-pill--' . esc_attr( $tone ) . '">' . esc_html( $text ) . '</span>';
		if ( 'too_late' === $r['status'] ) {
			return $pill( 'bad', __( 'Window closed before it could be planned', 'remindproof' ) );
		}
		if ( 'closed' === $r['status'] ) {
			return $pill( 'bad', __( 'Not sent: retries ran out', 'remindproof' ) );
		}
		$out = ( $r['queued'] ?? false ) ? $pill( 'ok', __( 'Queued', 'remindproof' ) ) : $pill( 'warn', __( 'Not queued', 'remindproof' ) );
		foreach ( (array) ( $r['problems'] ?? array() ) as $p ) {
			$out .= ' ' . $pill( 'bad', Remindproof_Reminder_Outcomes::REASONS[ $p ] ?? $p );
		}

		return $out;
	}
}
