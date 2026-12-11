<?php
/**
 * Where this plugin's updates come from, and what an update file has to say (decision
 * 0059).
 *
 * The plugin is not on WordPress.org, so WordPress asks the filter named by the host in its
 * `Update URI` header, `https://campaignbandit.com`: `update_plugins_campaignbandit.com`,
 * which no other plugin answers. The header only names that hook; nothing is fetched from
 * campaignbandit.com. Updates are the releases of a public repository: an `update.json`
 * beside each release's ZIP, found through GitHub's address for the latest release, in the
 * repository decision 0059 confirmed. WordPress checks no signature on an update, so whoever can write those
 * releases ships code to every site running this plugin; that is why it is not a
 * WordPress site.
 *
 * WordPress-free, so the rules are unit-tested.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Updates;

/**
 * The update source, and the parsing of its update file.
 */
final class ReleaseInfo {

	/**
	 * The public repository whose releases are this plugin's updates (decision 0059).
	 * `bin/build-release.mjs` reads it from here.
	 */
	public const REPOSITORY = 'https://github.com/campaignbandit/campaign-bandit';

	/**
	 * The host of the plugin's `Update URI`, which names the filter WordPress asks. Not
	 * where anything is fetched from.
	 */
	public const HOST = 'campaignbandit.com';

	/**
	 * Largest update file read, in bytes. A real one is a few hundred.
	 */
	public const MAX_BYTES = 16384;

	/**
	 * The update file of the latest release.
	 */
	public static function feed_url(): string {
		return self::REPOSITORY . '/releases/latest/download/update.json';
	}

	/**
	 * Every package address has to start with this: a release of the same repository.
	 */
	public static function package_prefix(): string {
		return self::REPOSITORY . '/releases/download/';
	}

	/**
	 * The update WordPress should offer, from an update file, or null when the file is
	 * not one this plugin trusts the shape of.
	 *
	 * Refused: anything that is not a JSON object, a version that is not dotted numbers,
	 * and a package anywhere but this repository's releases.
	 *
	 * @param string $body The update file.
	 * @param string $slug This plugin's slug.
	 * @return array{id: string, slug: string, version: string, url: string, package: string, tested: string, requires: string, requires_php: string}|null
	 */
	public static function parse( string $body, string $slug ): ?array {
		if ( strlen( $body ) > self::MAX_BYTES ) {
			return null;
		}
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$version = is_string( $data['version'] ?? null ) ? $data['version'] : '';
		$package = is_string( $data['package'] ?? null ) ? $data['package'] : '';
		if ( 1 !== preg_match( '/^\d+(\.\d+){1,3}$/', $version ) || ! self::is_package( $package ) ) {
			return null;
		}
		return array(
			'id'           => self::REPOSITORY,
			'slug'         => $slug,
			'version'      => $version,
			'url'          => self::REPOSITORY,
			'package'      => $package,
			'tested'       => self::text( $data['tested'] ?? '' ),
			'requires'     => self::text( $data['requires'] ?? '' ),
			'requires_php' => self::text( $data['requires_php'] ?? '' ),
		);
	}

	/**
	 * Whether an address is a ZIP in this repository's releases, with nothing that could
	 * walk out of that path.
	 *
	 * @param string $package Candidate address.
	 */
	public static function is_package( string $package ): bool {
		$prefix = self::package_prefix();
		if ( ! str_starts_with( $package, $prefix ) || ! str_ends_with( $package, '.zip' ) ) {
			return false;
		}
		return 1 === preg_match( '#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+\.zip$#', substr( $package, strlen( $prefix ) ) )
			&& ! str_contains( $package, '..' );
	}

	/**
	 * A short version string, or ''.
	 *
	 * @param mixed $value Candidate.
	 */
	private static function text( $value ): string {
		return is_string( $value ) && 1 === preg_match( '/^[0-9.]{1,20}$/', $value ) ? $value : '';
	}
}
