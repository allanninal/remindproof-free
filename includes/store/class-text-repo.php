<?php
/**
 * Saved versions of the editable texts (plan 3.3): append-only.
 *
 * save() writes a new version only when the words changed; there is no update
 * or delete, because a consent row points at a version and must always be able
 * to show the exact words the customer saw.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

/*
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own table; WordPress has no API for it.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- versions are read once per request where used.
 */

final class Remindproof_Text_Repo {

	/**
	 * Store the body as the kind's next version, unless it is the same as the latest.
	 * A template that cannot be activated is stored too (a draft must not be lost),
	 * but activation is the caller's separate decision, made on problems().
	 *
	 * @return array{version:int,sha256:string,created:bool}
	 * @throws RuntimeException When the write fails.
	 */
	public static function save( Remindproof_Text_Template $template, int $user_id ): array {
		global $wpdb;

		$latest = self::latest( $template->kind );
		if ( null !== $latest && $latest['sha256'] === $template->sha256() ) {
			return array(
				'version' => $latest['version'],
				'sha256'  => $latest['sha256'],
				'created' => false,
			);
		}

		$version = null === $latest ? 1 : $latest['version'] + 1;
		$ok      = $wpdb->insert(
			Remindproof_Schema::table( 'texts' ),
			array(
				'kind'       => $template->kind,
				'version'    => $version,
				'sha256'     => $template->sha256(),
				'body'       => $template->body,
				'created_by' => $user_id,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%d', '%s', '%s', '%d', '%s' )
		);
		if ( 1 !== $ok ) {
			// Two saves at once both computed the same next version; the unique key let one through.
			throw new RuntimeException( "Could not save version {$version} of the {$template->kind} text." );
		}

		return array(
			'version' => $version,
			'sha256'  => $template->sha256(),
			'created' => true,
		);
	}

	/** @return array{version:int,sha256:string,body:string,created_by:int,created_at:string}|null */
	public static function latest( string $kind ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT version, sha256, body, created_by, created_at FROM %i WHERE kind = %s ORDER BY version DESC LIMIT 1', Remindproof_Schema::table( 'texts' ), $kind ), ARRAY_A );

		return $row ? self::typed( $row ) : null;
	}

	/** @return array{version:int,sha256:string,body:string,created_by:int,created_at:string}|null */
	public static function get( string $kind, int $version ): ?array {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT version, sha256, body, created_by, created_at FROM %i WHERE kind = %s AND version = %d', Remindproof_Schema::table( 'texts' ), $kind, $version ), ARRAY_A );

		return $row ? self::typed( $row ) : null;
	}

	/** @return list<array{version:int,sha256:string,body:string,created_by:int,created_at:string}> Newest first. */
	public static function versions( string $kind, int $limit ): array {
		global $wpdb;

		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT version, sha256, body, created_by, created_at FROM %i WHERE kind = %s ORDER BY version DESC LIMIT %d', Remindproof_Schema::table( 'texts' ), $kind, $limit ), ARRAY_A );

		return array_map( array( self::class, 'typed' ), $rows );
	}

	private static function typed( array $row ): array {
		return array(
			'version'    => (int) $row['version'],
			'sha256'     => (string) $row['sha256'],
			'body'       => (string) $row['body'],
			'created_by' => (int) $row['created_by'],
			'created_at' => (string) $row['created_at'],
		);
	}
}
