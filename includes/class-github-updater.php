<?php
/**
 * Updates for the free edition, from its GitHub releases.
 *
 * The free edition is not on WordPress.org (Allan, 2026-12-28), so nothing
 * would ever offer it an update. This reads the latest release of
 * allanninal/remindproof-free and, when it is newer, puts it in WordPress's own
 * plugin updates, so it appears under Dashboard › Updates like any other.
 *
 * Booted only in the free build. The paid edition updates from Freemius; were
 * this to run there, it would offer a paying store the free zip.
 *
 * Only a release asset named remindproof-<version>.zip, downloaded from this
 * repository's own release URL, is ever offered. GitHub's "Source code" zip is
 * not: its folder name differs, and WordPress would install a second plugin.
 *
 * @package Remindproof
 */

defined( 'ABSPATH' ) || exit;

class Remindproof_GitHub_Updater {

	public const REPO       = 'allanninal/remindproof-free';
	private const SLUG      = 'remindproof';
	private const CACHE     = 'remindproof_free_release';
	private const CACHE_TTL = 12 * HOUR_IN_SECONDS;

	private string $file;
	private string $version;

	public function __construct( string $file, string $version ) {
		$this->file    = $file;
		$this->version = $version;
	}

	public function boot(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'offer_update' ) );
		add_filter( 'plugins_api', array( $this, 'details' ), 10, 3 );
	}

	/**
	 * The latest release: version, zip and page, cached for 12 hours. An empty
	 * array when there is none or GitHub could not be reached, cached too, so
	 * an outage costs one request per twelve hours rather than one per page.
	 *
	 * @return array{version?:string,package?:string,url?:string}
	 */
	public function latest_release(): array {
		$cached = get_transient( self::CACHE );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$release  = array();
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);

		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$release = self::parse( (string) wp_remote_retrieve_body( $response ) );
		}

		set_transient( self::CACHE, $release, self::CACHE_TTL );

		return $release;
	}

	/**
	 * Pure: a GitHub "latest release" body to what we offer, or nothing.
	 *
	 * @return array{version?:string,package?:string,url?:string}
	 */
	public static function parse( string $json ): array {
		$body = json_decode( $json, true );

		if ( ! is_array( $body ) ) {
			return array();
		}

		$version = isset( $body['tag_name'] ) ? ltrim( (string) $body['tag_name'], 'v' ) : '';

		if ( ! preg_match( '/^[0-9]+(\.[0-9]+)*$/', $version ) ) {
			return array();
		}

		$prefix = 'https://github.com/' . self::REPO . '/releases/download/';
		$assets = isset( $body['assets'] ) && is_array( $body['assets'] ) ? $body['assets'] : array();

		foreach ( $assets as $asset ) {
			$name = isset( $asset['name'] ) ? (string) $asset['name'] : '';
			$url  = isset( $asset['browser_download_url'] ) ? (string) $asset['browser_download_url'] : '';

			if ( self::SLUG . '-' . $version . '.zip' === $name && str_starts_with( $url, $prefix ) ) {
				return array(
					'version' => $version,
					'package' => $url,
					'url'     => isset( $body['html_url'] ) ? (string) $body['html_url'] : 'https://github.com/' . self::REPO . '/releases',
				);
			}
		}

		return array();
	}

	/**
	 * @param mixed $transient The update_plugins transient.
	 * @return mixed
	 */
	public function offer_update( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$release = $this->latest_release();

		if ( empty( $release['version'] ) || ! version_compare( $release['version'], $this->version, '>' ) ) {
			return $transient;
		}

		$basename = plugin_basename( $this->file );

		$transient->response[ $basename ] = (object) array(
			'slug'         => self::SLUG,
			'plugin'       => $basename,
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires'     => '6.5',
			'requires_php' => '8.1',
		);

		return $transient;
	}

	/**
	 * The "View details" box for the update, so it does not ask WordPress.org
	 * about a plugin that is not there.
	 *
	 * @param mixed  $result
	 * @param string $action
	 * @param object $args
	 * @return mixed
	 */
	public function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || self::SLUG !== ( $args->slug ?? '' ) ) {
			return $result;
		}

		$release = $this->latest_release();

		if ( empty( $release['version'] ) ) {
			return $result;
		}

		return (object) array(
			'name'          => 'Remindproof',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => '<a href="https://www.allanninal.dev/">Allan Niñal</a>',
			'homepage'      => 'https://www.allanninal.dev/remindproof/',
			'download_link' => $release['package'],
			'requires'      => '6.5',
			'requires_php'  => '8.1',
			'sections'      => array(
				'changelog' => sprintf(
					'<p><a href="%s">%s</a></p>',
					esc_url( $release['url'] ),
					esc_html__( 'Release notes on GitHub', 'remindproof' )
				),
			),
		);
	}
}
