<?php
/**
 * Consent records (plan 3.3, 4.1): every record, newest first, filtered by
 * status, checkout and subscription; whether each still matches its hash; how
 * long it is kept; one record as a printable page; and the filtered records as
 * CSV or JSON. Free, like every screen but the offers.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Screen_Records {

	public const PER_PAGE = 50;

	public static function boot(): void {
		add_action( 'admin_post_remindproof_records_export', array( self::class, 'handle_export' ) );
		add_action( 'admin_post_remindproof_record_view', array( self::class, 'handle_view' ) );
	}

	/** @return array{status:string,channel:string,subscription:int} */
	public static function filter_from( array $in ): array {
		return array(
			'status'       => in_array( $in['status'] ?? '', Remindproof_Consent_Record::STATUSES, true ) ? (string) $in['status'] : '',
			'channel'      => in_array( $in['channel'] ?? '', Remindproof_Consent_Record::CHANNELS, true ) ? (string) $in['channel'] : '',
			'subscription' => absint( $in['subscription'] ?? 0 ),
		);
	}

	public static function render(): void {
		// Display state only, behind the capability check in Remindproof_Admin::render().
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filter = self::filter_from( wp_unslash( $_GET ) );
		$paged  = max( 1, absint( $_GET['paged'] ?? 1 ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$page = Remindproof_Consent_Repo::page( $filter, self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE );

		echo '<div class="rp-card">';
		echo '<form method="get" class="rp-filters"><input type="hidden" name="page" value="' . esc_attr( Remindproof_Admin::SLUG ) . '"><input type="hidden" name="tab" value="records">';
		self::select(
			'status',
			__( 'Any status', 'remindproof' ),
			array(
				'given'   => __( 'Agreed', 'remindproof' ),
				'missing' => __( 'Missing', 'remindproof' ),
			),
			$filter['status']
		);
		self::select( 'channel', __( 'Any checkout', 'remindproof' ), array_combine( Remindproof_Consent_Record::CHANNELS, Remindproof_Consent_Record::CHANNELS ), $filter['channel'] );
		echo '<input type="number" min="1" name="subscription" placeholder="' . esc_attr__( 'Subscription #', 'remindproof' ) . '" value="' . esc_attr( $filter['subscription'] ? (string) $filter['subscription'] : '' ) . '"> ';
		echo '<button class="button">' . esc_html__( 'Filter', 'remindproof' ) . '</button></form>';

		/* translators: %d: number of records. */
		echo '<p>' . esc_html( sprintf( _n( '%d record.', '%d records.', $page['total'], 'remindproof' ), $page['total'] ) ) . ' ';
		foreach ( array(
			'csv'  => __( 'Export CSV', 'remindproof' ),
			'json' => __( 'Export JSON', 'remindproof' ),
		) as $format => $label ) {
			printf( '<a class="button" href="%s">%s</a> ', esc_url( self::action_url( 'remindproof_records_export', array_merge( $filter, array( 'format' => $format ) ) ) ), esc_html( $label ) );
		}
		echo '</p>';

		if ( array() === $page['rows'] ) {
			echo '<p class="rp-empty">' . esc_html__( 'No consent records yet. One is written for each subscription bought at checkout.', 'remindproof' ) . '</p></div>';
			return;
		}
		echo '<div class="rp-scroll"><table class="widefat striped rp-table"><thead><tr>';
		foreach ( array( __( 'Recorded', 'remindproof' ), __( 'Subscription', 'remindproof' ), __( 'Status', 'remindproof' ), __( 'Checkout', 'remindproof' ), __( 'Where', 'remindproof' ), __( 'Amount', 'remindproof' ), __( 'Text version', 'remindproof' ), __( 'Record', 'remindproof' ), __( 'Kept until', 'remindproof' ), '' ) as $h ) {
			echo '<th>' . esc_html( $h ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $page['rows'] as $r ) {
			$given = 'given' === $r['status'];
			$keep  = Remindproof_Privacy::keep_until( $r );
			echo '<tr>';
			echo '<td>' . esc_html( get_date_from_gmt( (string) $r['consented_at'], 'Y-m-d H:i' ) ) . '</td>';
			echo '<td>' . Remindproof_Admin::subscription_link( (int) $r['subscription_id'] ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in subscription_link().
			echo '<td><span class="rp-pill rp-pill--' . ( $given ? 'ok' : 'bad' ) . '">' . esc_html( $given ? __( 'Agreed', 'remindproof' ) : __( 'Missing', 'remindproof' ) ) . '</span></td>';
			echo '<td>' . esc_html( (string) $r['channel'] ) . '</td>';
			echo '<td>' . esc_html( trim( $r['country'] . ' ' . $r['state'] ) ) . '</td>';
			echo '<td class="rp-num">' . esc_html( self::money( (int) $r['recurring_amount'], (string) $r['currency'] ) ) . '</td>';
			echo '<td class="rp-num">' . esc_html( (string) $r['text_version'] ) . '</td>';
			echo '<td>' . ( Remindproof_Consent_Record::verify( $r ) ? '<span class="rp-ok">' . esc_html__( 'Matches its hash', 'remindproof' ) . '</span>' : '<span class="rp-bad">' . esc_html__( 'Changed since it was written', 'remindproof' ) . '</span>' ) . '</td>';
			echo '<td>' . esc_html( null === $keep ? __( 'While it runs', 'remindproof' ) : $keep->format( 'Y-m-d' ) ) . '</td>';
			echo '<td><a href="' . esc_url( self::action_url( 'remindproof_record_view', array( 'id' => (int) $r['id'] ) ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'remindproof' ) . '</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table></div>';

		$pages = (int) ceil( $page['total'] / self::PER_PAGE );
		if ( $pages > 1 ) {
			echo '<p class="rp-pages">';
			for ( $p = 1; $p <= $pages; $p++ ) {
				echo $p === $paged ? '<strong>' . (int) $p . '</strong> ' : '<a href="' . esc_url( Remindproof_Admin::url( 'records', array_merge( array_filter( $filter ), array( 'paged' => $p ) ) ) ) . '">' . (int) $p . '</a> ';
			}
			echo '</p>';
		}
		echo '</div>';
	}

	/**
	 * The filtered records as a download.
	 *
	 * @param array{status:string,channel:string,subscription:int} $filter
	 * @return array{filename:string,mime:string,body:string}
	 */
	public static function export( array $filter, string $format ): array {
		$rows   = array();
		$offset = 0;
		do {
			$page    = Remindproof_Consent_Repo::page( $filter, 500, $offset );
			$rows    = array_merge( $rows, $page['rows'] );
			$offset += 500;
		} while ( $offset < $page['total'] );
		$rows = array_reverse( $rows );
		$name = 'remindproof-consent-' . gmdate( 'Y-m-d' );

		return 'json' === $format
			? array(
				'filename' => $name . '.json',
				'mime'     => 'application/json',
				'body'     => Remindproof_Consent_Export::json( $rows ),
			)
			: array(
				'filename' => $name . '.csv',
				'mime'     => 'text/csv',
				'body'     => Remindproof_Consent_Export::csv( $rows ),
			);
	}

	/** One record as a printable page, or null. */
	public static function view( int $id ): ?string {
		$row = Remindproof_Consent_Repo::get( $id );

		return null === $row ? null : Remindproof_Consent_Export::html( array( $row ), html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) );
	}

	public static function handle_export(): void {
		Remindproof_Admin::authorize( 'remindproof_records_export' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in authorize().
		$file = self::export( self::filter_from( wp_unslash( $_GET ) ), sanitize_key( wp_unslash( $_GET['format'] ?? 'csv' ) ) );
		nocache_headers();
		header( 'Content-Type: ' . $file['mime'] . '; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $file['filename'] . '"' );
		echo $file['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a file download, built and escaped for its format by Remindproof_Consent_Export.
		exit;
	}

	public static function handle_view(): void {
		Remindproof_Admin::authorize( 'remindproof_record_view' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in authorize().
		$html = self::view( absint( $_GET['id'] ?? 0 ) );
		if ( null === $html ) {
			wp_die( esc_html__( 'That record does not exist.', 'remindproof' ) );
		}
		nocache_headers();
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a whole page, escaped by Remindproof_Consent_Export::html().
		exit;
	}

	private static function action_url( string $action, array $args ): string {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => $action ), $args ), admin_url( 'admin-post.php' ) ), $action );
	}

	private static function select( string $name, string $any, array $options, string $current ): void {
		echo '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $any ) . '</option>';
		foreach ( $options as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( (string) $value ), selected( $current, (string) $value, false ), esc_html( (string) $label ) );
		}
		echo '</select> ';
	}

	private static function money( int $minor, string $currency ): string {
		$decimals = wc_get_price_decimals();

		return html_entity_decode( wp_strip_all_tags( wc_price( $minor / ( 10 ** $decimals ), array( 'currency' => $currency ) ) ), ENT_QUOTES, 'UTF-8' );
	}
}
