<?php
/**
 * Rules (plan 3.2, 4.1): every row of the rule table with its place, what it
 * does, its window, the source and how well it was checked, and whether it is
 * on. An unverified row is off until the merchant ticks it and a box saying they
 * read why it is unverified.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Screen_Rules {

	public static function boot(): void {
		add_action( 'admin_post_remindproof_rules', array( self::class, 'handle' ) );
	}

	public static function grade_label( string $grade ): string {
		$labels = array(
			'V1' => __( 'Read in the statute', 'remindproof' ),
			'V2' => __( 'Read in a secondary copy', 'remindproof' ),
			'L'  => __( 'Read about only', 'remindproof' ),
			'U'  => __( 'Not verified', 'remindproof' ),
		);

		return $labels[ $grade ] ?? $grade;
	}

	public static function render(): void {
		$settings = Remindproof_Settings::get();
		$table    = Remindproof_Rules::table();
		$on       = $table->enabled( (array) $settings['rules'] );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="rp-card">';
		echo '<input type="hidden" name="action" value="remindproof_rules">';
		wp_nonce_field( 'remindproof_rules' );
		/**
		 * Extra fields above the rule table.
		 *
		 * @param array<string,mixed> $settings
		 */
		do_action( 'remindproof_rules_form', $settings );

		echo '<div class="rp-scroll"><table class="widefat striped rp-table"><thead><tr>';
		foreach ( array( __( 'On', 'remindproof' ), __( 'Where', 'remindproof' ), __( 'What', 'remindproof' ), __( 'When', 'remindproof' ), __( 'Source', 'remindproof' ), __( 'Checked', 'remindproof' ), __( 'Note', 'remindproof' ) ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $table->all() as $id => $rule ) {
			$checked = isset( $on[ $id ] );
			echo '<tr><td><input type="checkbox" name="on[' . esc_attr( $id ) . ']" value="1"' . checked( $checked, true, false ) . ' aria-label="' . esc_attr( $id ) . '"></td>';
			echo '<td>' . esc_html( $rule->jurisdiction ) . '</td>';
			echo '<td>' . esc_html( $rule->kind ) . '<br><code>' . esc_html( $id ) . '</code></td>';
			echo '<td>' . esc_html( self::when( $rule ) ) . '</td>';
			echo '<td>' . esc_html( $rule->cite ) . '</td>';
			echo '<td>' . esc_html( self::grade_label( $rule->source_grade ) . ', ' . $rule->verified_on ) . '</td>';
			echo '<td>' . esc_html( $rule->note_for_merchant );
			if ( $rule->needs_offline ) {
				echo '<br><strong>' . esc_html__( 'Also expects phone or mail handling, which this plugin cannot provide.', 'remindproof' ) . '</strong>';
			}
			if ( ! $rule->is_verified() ) {
				echo '<br><span class="rp-bad">' . esc_html__( 'Not verified: the source text could not be read, so the dates and conditions may be wrong.', 'remindproof' ) . '</span><br><label><input type="checkbox" name="confirm[' . esc_attr( $id ) . ']" value="1"' . checked( $checked, true, false ) . '> ' . esc_html__( 'I have read why this rule is unverified and want it on.', 'remindproof' ) . '</label>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table></div>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save rules', 'remindproof' ) . '</button> <span class="rp-muted">' . esc_html__( 'Saving replans every subscription\'s reminders and tells WooCommerce Subscriptions which ones it sends.', 'remindproof' ) . '</span></p></form>';
	}

	/**
	 * Save the rule choices.
	 *
	 * @param array<string,mixed> $post
	 * @return array{0:string,1:string} Notice type and text.
	 */
	public static function save( array $post ): array {
		$r                 = Remindproof_Settings::sanitize_rules( Remindproof_Rules::table(), (array) ( $post['on'] ?? array() ), (array) ( $post['confirm'] ?? array() ) );
		$settings          = Remindproof_Settings::get();
		$settings['rules'] = $r['rules'];
		/**
		 * The settings about to be saved from the Rules form.
		 *
		 * @param array<string,mixed> $settings
		 * @param array<string,mixed> $post
		 */
		$settings = apply_filters( 'remindproof_rules_save', $settings, $post );
		update_option( Remindproof_Settings::OPTION, $settings );

		return array() === $r['errors'] ? array( 'success', __( 'Rules saved.', 'remindproof' ) ) : array( 'warning', implode( ' ', $r['errors'] ) );
	}

	public static function handle(): void {
		Remindproof_Admin::authorize( 'remindproof_rules' );
		Remindproof_Admin::back( 'rules', self::save( wp_unslash( $_POST ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- the nonce is checked in authorize(); only rule ids from the table and booleans are kept.
	}

	private static function when( Remindproof_Rule $rule ): string {
		if ( null !== $rule->window ) {
			/* translators: 1: earliest days before, 2: latest days before, 3: the day used. */
			return sprintf( __( '%2$d to %1$d days before; sent %3$d days before', 'remindproof' ), $rule->window->min_days, $rule->window->max_days, (int) $rule->target_days );
		}
		if ( 'annual_reminder' === $rule->kind ) {
			/* translators: %d: days. */
			return sprintf( __( 'Yearly; sent %d days before the anniversary', 'remindproof' ), (int) $rule->target_days );
		}

		return '';
	}
}
