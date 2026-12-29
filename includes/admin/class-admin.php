<?php
/**
 * WooCommerce → Remindproof (plan 3.1, 4.3).
 *
 * The siblings' shape: no build step and no bundled JavaScript, plain forms
 * posting to admin-post.php, each handler checking the capability and its own
 * nonce first, and the work behind each handler a public static method that the
 * integration suite runs without a redirect.
 *
 * Every screen opens with the standing words (plan 4.4). Every screen here is
 * free; the paid edition adds its own tab through remindproof_admin_screens.
 * Without a licence one quiet line under the page says what paid adds.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Admin {

	public const SLUG = 'remindproof';
	public const CAP  = 'manage_woocommerce';

	/** Tab => screen class. */
	private const SCREENS = array(
		'overview'  => 'Remindproof_Screen_Overview',
		'reminders' => 'Remindproof_Screen_Reminders',
		'records'   => 'Remindproof_Screen_Records',
		'rules'     => 'Remindproof_Screen_Rules',
		'texts'     => 'Remindproof_Screen_Texts',
		'settings'  => 'Remindproof_Screen_Settings',
	);

	private static bool $licensed = false;

	public static function boot( bool $licensed ): void {
		self::$licensed = $licensed;
		add_action( 'admin_menu', array( self::class, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		// The constant, not screens(): its labels are translated, and this runs before init.
		foreach ( self::SCREENS as $class ) {
			$class::boot();
		}
		Remindproof_Metabox::boot();
	}

	/** @return array<string,array{0:string,1:string}> Tab => screen class and label. */
	private static function screens(): array {
		$labels = array(
			'overview'  => __( 'Overview', 'remindproof' ),
			'reminders' => __( 'Reminders', 'remindproof' ),
			'records'   => __( 'Consent records', 'remindproof' ),
			'rules'     => __( 'Rules', 'remindproof' ),
			'texts'     => __( 'Texts', 'remindproof' ),
			'settings'  => __( 'Settings', 'remindproof' ),
		);
		$out    = array();
		foreach ( self::SCREENS as $tab => $class ) {
			$out[ $tab ] = array( $class, $labels[ $tab ] );
		}

		/**
		 * The tabs, in order.
		 *
		 * @param array<string,array{0:string,1:string}> $out Tab => screen class and label.
		 */
		return apply_filters( 'remindproof_admin_screens', $out );
	}

	public static function menu(): void {
		add_submenu_page( 'woocommerce', __( 'Remindproof', 'remindproof' ), __( 'Remindproof', 'remindproof' ), self::CAP, self::SLUG, array( self::class, 'render' ) );
	}

	public static function enqueue( string $hook ): void {
		if ( str_ends_with( $hook, '_page_' . self::SLUG ) ) {
			wp_enqueue_style( 'remindproof-admin', plugins_url( 'assets/admin.css', REMINDPROOF_FILE ), array(), REMINDPROOF_VERSION );
		}
	}

	/** @return list<string> */
	public static function tabs(): array {
		return array_keys( self::screens() );
	}

	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to view this.', 'remindproof' ) );
		}
		$screens = self::screens();
		$tabs    = array_keys( $screens );
		// Display state only, behind the capability check; nothing here writes.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $tabs[0];
		$tab = in_array( $tab, $tabs, true ) ? $tab : $tabs[0];

		echo '<div class="wrap rp-wrap">';
		echo '<h1>' . esc_html__( 'Remindproof', 'remindproof' ) . '</h1>';
		self::banner();
		self::flash();
		self::nav( $screens, $tab );
		( $screens[ $tab ][0] )::render();
		if ( ! self::$licensed ) {
			self::paid_line();
		}
		echo '</div>';
	}

	/** The standing words (plan 4.4), on every screen. */
	public static function banner(): void {
		echo '<div class="rp-banner">';
		foreach ( Remindproof_Claims_Guard::STANDING as $sentence ) {
			echo '<p>' . esc_html( $sentence ) . '</p>';
		}
		echo '</div>';
	}

	/** One line on what the paid edition adds. Nothing on the page is locked. */
	private static function paid_line(): void {
		echo '<p class="rp-muted rp-paid">' . esc_html__( 'The paid edition adds save offers on the cancel page, one switch that applies every US rule to every US customer, and WP-CLI commands.', 'remindproof' );
		$fs = function_exists( 'remindproof_fs' ) ? remindproof_fs() : null;
		if ( $fs ) {
			if ( ! $fs->is_trial_utilized() ) {
				printf( ' <a href="%s">%s</a>', esc_url( $fs->get_trial_url() ), esc_html__( 'Start the 14-day trial', 'remindproof' ) );
			}
			printf( ' <a href="%s">%s</a>', esc_url( $fs->get_upgrade_url() ), esc_html__( 'See plans', 'remindproof' ) );
		}
		echo '</p>';
	}

	private static function nav( array $screens, string $current ): void {
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $screens as $slug => list( , $label ) ) {
			printf( '<a href="%s" class="nav-tab%s">%s</a>', esc_url( self::url( $slug ) ), $slug === $current ? ' nav-tab-active' : '', esc_html( $label ) );
		}
		echo '</nav>';
	}

	private static function flash(): void {
		$flash = get_transient( self::flash_key() );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_transient( self::flash_key() );
		printf( '<div class="notice notice-%s"><p>%s</p></div>', esc_attr( $flash[0] ), esc_html( $flash[1] ) );
	}

	public static function url( string $tab = 'overview', array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/** The capability, then the action's own nonce. */
	public static function authorize( string $action ): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'remindproof' ) );
		}
		check_admin_referer( $action );
	}

	public static function back( string $tab, array $flash, array $args = array() ): void {
		set_transient( self::flash_key(), $flash, MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( $tab, $args ) );
		exit;
	}

	private static function flash_key(): string {
		return 'remindproof_flash_' . get_current_user_id();
	}

	public static function stat( string $label, string $value, string $tone = '' ): void {
		printf( '<div class="rp-stat"><span class="rp-stat-label">%s</span><span class="rp-stat-value%s">%s</span></div>', esc_html( $label ), '' === $tone ? '' : ' rp-' . esc_attr( $tone ), esc_html( $value ) );
	}

	/** A link to a subscription's edit screen, posts or HPOS. */
	public static function subscription_link( int $id ): string {
		$url = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ? \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_edit_url( $id ) : admin_url( 'post.php?post=' . $id . '&action=edit' );

		return '<a href="' . esc_url( $url ) . '">#' . esc_html( (string) $id ) . '</a>';
	}
}
