<?php
/**
 * Settings (plan 3.3 to 3.6): how to cancel, the business contact, the phone or
 * mail instruction, the refund policy, IP handling, retention, the wallet policy,
 * the takeover of WooCommerce Subscriptions' reminders, and the German button.
 * Each field says what it changes. Refused values are named and not saved.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Screen_Settings {

	public static function boot(): void {
		add_action( 'admin_post_remindproof_settings', array( self::class, 'handle' ) );
	}

	public static function render(): void {
		$s = Remindproof_Settings::get();
		echo '<div class="rp-card"><h2>' . esc_html__( 'Where customers cancel', 'remindproof' ) . '</h2>';
		echo '<p>' . esc_html__( 'The Cancel button on a customer\'s subscription page, the "your agreement" panel and every reminder email lead to a page with one button that cancels.', 'remindproof' ) . '</p>';
		if ( class_exists( 'Remindproof_Kuendigung' ) && Remindproof_Kuendigung::enabled() ) {
			/* translators: %s: the page's address. */
			echo '<p>' . esc_html( sprintf( __( 'The German cancellation button is on, in the footer of every page and on the account page. Its confirmation page: %s', 'remindproof' ), Remindproof_Kuendigung::url() ) ) . '</p>';
		}
		echo '</div>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="rp-card rp-form">';
		echo '<input type="hidden" name="action" value="remindproof_settings">';
		wp_nonce_field( 'remindproof_settings' );
		echo '<table class="form-table">';

		self::text( 'cancel_how', __( 'How to cancel', 'remindproof' ), (string) $s['cancel_how'], __( 'Shown in the checkout text where it says {cancel_how}.', 'remindproof' ) );
		self::text( 'business_contact', __( 'How to reach you', 'remindproof' ), (string) $s['business_contact'], __( 'An email address or phone number every reminder carries. Empty: the "From" address under WooCommerce, Settings, Emails.', 'remindproof' ) );
		self::text( 'offline_instruction', __( 'Cancelling by phone or mail', 'remindproof' ), (string) $s['offline_instruction'], __( 'Added to reminders under rules that expect phone or mail handling. This plugin cannot take those cancellations; say how you do.', 'remindproof' ) );
		self::text( 'refund_policy', __( 'Refund policy', 'remindproof' ), (string) $s['refund_policy'], __( 'For texts that use {refund_policy} (Maine, for online services and health clubs).', 'remindproof' ) );

		self::choice(
			'ip_mode',
			__( 'IP address at consent', 'remindproof' ),
			(string) $s['ip_mode'],
			array(
				'by_country' => __( 'By country: full outside Europe, shortened in the EEA, UK and Switzerland', 'remindproof' ),
				'full'       => __( 'Full address', 'remindproof' ),
				'anonymised' => __( 'Shortened address', 'remindproof' ),
				'none'       => __( 'Not stored', 'remindproof' ),
			)
		);
		echo '<tr><th><label for="rp-retention">' . esc_html__( 'Keep consent records', 'remindproof' ) . '</label></th><td><input id="rp-retention" type="number" min="' . (int) Remindproof_Retention::MIN_YEARS_FROM_CONSENT . '" max="20" name="retention_years" value="' . (int) $s['retention_years'] . '"> ' . esc_html__( 'years from consent, and at least one year after the subscription ends. Never less than three.', 'remindproof' ) . '</td></tr>';

		self::switch_row( 'require_consent', __( 'Refuse subscription orders without the box ticked', 'remindproof' ), (bool) $s['require_consent'], __( 'Off: an express wallet order, which never shows the box, is placed and recorded as missing. On: those orders are refused, so wallet buttons stop working for subscriptions.', 'remindproof' ) );
		self::switch_row( 'takeover', __( 'Send renewal and trial reminders in place of WooCommerce Subscriptions', 'remindproof' ), (bool) $s['takeover'], __( 'On: where a state rule applies, Remindproof sends the reminder and WooCommerce Subscriptions does not, so a customer never gets both. Off: WooCommerce Subscriptions sends them as you set it, and Remindproof sends only the yearly notice.', 'remindproof' ) );

		self::choice(
			'de_button',
			__( 'German cancellation button', 'remindproof' ),
			(string) $s['de_button'],
			array(
				'auto' => __( 'On if your store is based in Germany', 'remindproof' ),
				'on'   => __( 'On', 'remindproof' ),
				'off'  => __( 'Off', 'remindproof' ),
			)
		);
		echo '</table><p><button class="button button-primary">' . esc_html__( 'Save settings', 'remindproof' ) . '</button></p></form>';
	}

	/**
	 * @param array<string,mixed> $post
	 * @return array{0:string,1:string}
	 */
	public static function save( array $post ): array {
		$r = Remindproof_Settings::sanitize( $post );
		update_option( Remindproof_Settings::OPTION, $r['settings'] );

		return array() === $r['errors'] ? array( 'success', __( 'Settings saved.', 'remindproof' ) ) : array( 'warning', __( 'Settings saved, except:', 'remindproof' ) . ' ' . implode( ' ', $r['errors'] ) );
	}

	public static function handle(): void {
		Remindproof_Admin::authorize( 'remindproof_settings' );
		Remindproof_Admin::back( 'settings', self::save( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- the nonce is checked in authorize(); Remindproof_Settings::sanitize() checks every field it keeps.
	}

	private static function text( string $name, string $label, string $value, string $help ): void {
		echo '<tr><th><label for="rp-' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td><textarea id="rp-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="2" class="large-text">' . esc_textarea( $value ) . '</textarea><p class="description">' . esc_html( $help ) . '</p></td></tr>';
	}

	private static function choice( string $name, string $label, string $current, array $options ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td>';
		foreach ( $options as $value => $text ) {
			echo '<label class="rp-check"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $current, $value, false ) . '> ' . esc_html( $text ) . '</label>';
		}
		echo '</td></tr>';
	}

	private static function switch_row( string $name, string $label, bool $on, string $help ): void {
		echo '<tr><th>' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $on, true, false ) . '> ' . esc_html__( 'On', 'remindproof' ) . '</label><p class="description">' . esc_html( $help ) . '</p></td></tr>';
	}
}
