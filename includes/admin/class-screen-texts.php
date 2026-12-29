<?php
/**
 * Texts (plan 3.3): the checkout disclosure and the three reminder texts, each
 * with the lawyer note, the fields it may and must use, the active version and
 * its history. A text missing a required field, or using a field that does not
 * exist, is refused and not saved, because the newest saved version is the one
 * in use; the words typed come back in the form so nothing is lost. Every save
 * is a new version (Remindproof_Text_Repo is append-only), so a consent record
 * always points at the exact words shown.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Screen_Texts {

	public const HISTORY = 10;

	public static function boot(): void {
		add_action( 'admin_post_remindproof_text', array( self::class, 'handle' ) );
	}

	public static function kind_label( string $kind ): string {
		$labels = array(
			'disclosure'       => __( 'Checkout: automatic renewal terms', 'remindproof' ),
			'renewal_reminder' => __( 'Email: renewal reminder', 'remindproof' ),
			'trial_reminder'   => __( 'Email: trial reminder', 'remindproof' ),
			'annual_reminder'  => __( 'Email: yearly notice', 'remindproof' ),
		);

		return $labels[ $kind ] ?? $kind;
	}

	public static function render(): void {
		$draft = get_transient( self::draft_key() );
		delete_transient( self::draft_key() );
		foreach ( array_keys( Remindproof_Text_Template::REQUIRED ) as $kind ) {
			$active = Remindproof_Texts::peek( $kind );
			$body   = is_array( $draft ) && ( $draft['kind'] ?? '' ) === $kind ? (string) $draft['body'] : $active['template']->body;
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="rp-card" id="rp-text-' . esc_attr( $kind ) . '">';
			echo '<input type="hidden" name="action" value="remindproof_text"><input type="hidden" name="kind" value="' . esc_attr( $kind ) . '">';
			wp_nonce_field( 'remindproof_text' );
			echo '<h2>' . esc_html( self::kind_label( $kind ) ) . '</h2>';
			echo '<p class="rp-warn">' . esc_html__( 'Have your lawyer read this before you turn it on.', 'remindproof' ) . '</p>';
			echo '<p class="rp-muted">' . esc_html(
				0 === $active['version']
					? __( 'In use: the text Remindproof ships (not saved yet).', 'remindproof' )
					/* translators: %d: version number. */
					: sprintf( __( 'In use: version %d.', 'remindproof' ), $active['version'] )
			) . '</p>';
			echo '<textarea name="body" rows="5" class="large-text code">' . esc_textarea( $body ) . '</textarea>';
			/* translators: 1: required fields, 2: all fields. */
			echo '<p class="description">' . esc_html( sprintf( __( 'Must use: %1$s. May use: %2$s.', 'remindproof' ), self::fields( Remindproof_Text_Template::REQUIRED[ $kind ] ), self::fields( Remindproof_Text_Template::FIELDS ) ) ) . '</p>';
			echo '<p><button class="button button-primary" name="do" value="save">' . esc_html__( 'Save as a new version', 'remindproof' ) . '</button> ';
			echo '<button class="button" name="do" value="default">' . esc_html__( 'Use the text Remindproof ships', 'remindproof' ) . '</button></p>';
			$versions = Remindproof_Text_Repo::versions( $kind, self::HISTORY );
			if ( count( $versions ) > 1 ) {
				echo '<details><summary>' . esc_html__( 'Earlier versions', 'remindproof' ) . '</summary><ol reversed class="rp-versions">';
				foreach ( array_slice( $versions, 1 ) as $v ) {
					/* translators: 1: version, 2: date. */
					echo '<li><strong>' . esc_html( sprintf( __( 'Version %1$d, %2$s', 'remindproof' ), $v['version'], get_date_from_gmt( $v['created_at'], 'Y-m-d H:i' ) ) ) . '</strong><pre class="rp-email">' . esc_html( $v['body'] ) . '</pre></li>';
				}
				echo '</ol></details>';
			}
			echo '</form>';
		}
	}

	/**
	 * Save a text as a new version, or the shipped one.
	 *
	 * @return array{0:string,1:string,version?:int}
	 */
	public static function save( string $kind, string $body, bool $use_default, int $user_id ): array {
		if ( ! isset( Remindproof_Text_Template::REQUIRED[ $kind ] ) ) {
			return array( 'error', __( 'Unknown text.', 'remindproof' ) );
		}
		$template = $use_default ? Remindproof_Texts::shipped( $kind ) : Remindproof_Text_Template::of( $kind, str_replace( "\r\n", "\n", trim( $body ) ) );
		$problems = $template->problems();
		if ( array() !== $problems ) {
			return array( 'error', __( 'Not saved:', 'remindproof' ) . ' ' . implode( ' ', $problems ) );
		}
		$saved = Remindproof_Text_Repo::save( $template, $user_id );
		Remindproof_Texts::reset();
		if ( ! $saved['created'] ) {
			return array(
				'info',
				__( 'The text is unchanged; no new version was made.', 'remindproof' ),
				'version' => $saved['version'],
			);
		}
		/* translators: %d: version number. */
		$notice = sprintf( __( 'Saved as version %d. It is in use from now on.', 'remindproof' ), $saved['version'] );
		$claims = Remindproof_Claims_Guard::violations( $template->body );
		if ( array() !== $claims ) {
			/* translators: %s: phrases. */
			$notice .= ' ' . sprintf( __( 'Your text says %s. Remindproof does not make a store compliant; ask your lawyer whether the wording is right.', 'remindproof' ), '"' . implode( '", "', $claims ) . '"' );
		}

		return array(
			array() === $claims ? 'success' : 'warning',
			$notice,
			'version' => $saved['version'],
		);
	}

	public static function handle(): void {
		Remindproof_Admin::authorize( 'remindproof_text' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in authorize().
		$kind = sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) );
		// The merchant's own words, stored as typed and escaped wherever they are shown.
		$body = (string) wp_unslash( $_POST['body'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$do   = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		$r    = self::save( $kind, $body, 'default' === $do, get_current_user_id() );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( 'error' === $r[0] ) {
			set_transient(
				self::draft_key(),
				array(
					'kind' => $kind,
					'body' => $body,
				),
				HOUR_IN_SECONDS
			);
		}
		Remindproof_Admin::back( 'texts', array( $r[0], $r[1] ) );
	}

	private static function fields( array $names ): string {
		return implode( ', ', array_map( static fn( string $f ): string => '{' . $f . '}', $names ) );
	}

	private static function draft_key(): string {
		return 'remindproof_text_draft_' . get_current_user_id();
	}
}
