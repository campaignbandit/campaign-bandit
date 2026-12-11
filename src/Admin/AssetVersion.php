<?php
/**
 * The version a stylesheet or script is served under.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

/**
 * A version that changes when the file does.
 *
 * Assets were served at the plugin's own version, and that version is for the people
 * installing the plugin: a fix can be packaged many times over while it stays 1.0.0. A
 * browser that has `admin.css?ver=1.0.0` keeps the copy it has, so a rebuilt plugin
 * loads its new markup with the old stylesheet behind it -- which on Dec 2, 2026 made a
 * redesigned screen look half-finished on a site where it was in fact installed
 * correctly, and took a while to recognise as a caching matter rather than a CSS one.
 *
 * So: a packaged plugin serves its assets under the build it was made from, and a
 * checkout under the file's own modified time, which is what the frontend runtime has
 * always done.
 */
final class AssetVersion {

	/**
	 * The build each plugin file was packaged from, once looked up.
	 *
	 * @var array<string, string>
	 */
	private static array $builds = array();

	/**
	 * What to serve an asset as.
	 *
	 * @param string $plugin_file The plugin's main file, which carries the build.
	 * @param string $asset_file  The asset's own path, for a checkout.
	 * @param string $version     The plugin version, as a last resort.
	 */
	public static function of( string $plugin_file, string $asset_file, string $version ): string {
		if ( ! isset( self::$builds[ $plugin_file ] ) ) {
			$stamp                        = BuildStamp::of( $plugin_file );
			self::$builds[ $plugin_file ] = '' === $stamp ? '' : (string) strtok( $stamp, ' ' );
		}
		if ( '' !== self::$builds[ $plugin_file ] ) {
			return $version . '+' . self::$builds[ $plugin_file ];
		}
		// A checkout: the packaging step normalises file times, so this only ever
		// answers for a working copy, where it is exactly what is wanted.
		$time = file_exists( $asset_file ) ? filemtime( $asset_file ) : false;
		return false === $time ? $version : $version . '+' . $time;
	}
}
