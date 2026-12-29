<?php
/**
 * The rule table as shipped (includes/rules/*.json) with the merchant's
 * choices applied (plan 3.2): which enabled rules reach one subscription.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

final class Remindproof_Rules {

	private static ?Remindproof_Rule_Table $table = null;

	public static function table(): Remindproof_Rule_Table {
		if ( null === self::$table ) {
			$rows = array();
			foreach ( glob( REMINDPROOF_PATH . 'includes/rules/*.json' ) ?: array() as $file ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file in the plugin.
				$data = json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
				$rows = array_merge( $rows, $data['rows'] );
			}
			self::$table = Remindproof_Rule_Table::from_rows( $rows );
		}

		return self::$table;
	}

	/** @return array<string,Remindproof_Rule> The enabled rules for this subscription's jurisdictions. */
	public static function for_facts( Remindproof_Subscription_Facts $facts ): array {
		$settings = Remindproof_Settings::get();
		$us       = array_values(
			array_unique(
				array_filter(
					array_map( static fn( Remindproof_Rule $r ): string => $r->jurisdiction, self::table()->all() ),
					static fn( string $j ): bool => str_starts_with( $j, 'US-' )
				)
			)
		);
		// No New York City ZIP list ships yet (plan 3.2): its row is off by default and keys on one.
		/**
		 * The jurisdictions whose rules reach this subscription.
		 *
		 * @param list<string>                  $where Those of its billing and shipping addresses.
		 * @param Remindproof_Subscription_Facts $facts
		 * @param list<string>                  $us    Every US jurisdiction the rule table has.
		 */
		$where = (array) apply_filters( 'remindproof_jurisdictions', Remindproof_Jurisdiction::for_subscription( $facts ), $facts, $us );

		return self::table()->for_jurisdictions( $where, (array) $settings['rules'] );
	}
}
