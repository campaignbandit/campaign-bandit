<?php
/**
 * Which build of a plugin a site is running.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

/**
 * Shows the build a packaged plugin was made from, on the Plugins screen.
 *
 * Two plugins here are versioned for the people who install them, not for the people
 * who build them: a fix can be packaged many times over while the version stays 1.0.0,
 * and nothing on the site then says which of those copies is installed. That is fine
 * for a release and unhelpful for every build before it, so the packaging step writes
 * a `Build` header and this puts it where somebody looking at the Plugins screen will
 * see it. A checkout has no such header and shows nothing.
 */
final class BuildStamp {

	/**
	 * Plugin files to stamp, by their basename.
	 *
	 * @var array<string, string>
	 */
	private static array $files = array();

	/**
	 * Show the build of this plugin file, if it has one.
	 *
	 * @param string $plugin_file The plugin's main file.
	 */
	public static function register( string $plugin_file ): void {
		if ( array() === self::$files ) {
			add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
		}
		self::$files[ plugin_basename( $plugin_file ) ] = $plugin_file;
	}

	/**
	 * Add the build to a plugin's row on the Plugins screen.
	 *
	 * @param string[] $meta Row meta.
	 * @param string   $file Plugin basename for this row.
	 * @return string[]
	 */
	public static function row_meta( array $meta, string $file ): array {
		$build = isset( self::$files[ $file ] ) ? self::of( self::$files[ $file ] ) : '';
		if ( '' !== $build ) {
			/* translators: %s: a build identifier, such as a short commit hash and a date. */
			$meta[] = esc_html( sprintf( __( 'Build %s', 'campaign-bandit' ), $build ) );
		}
		return $meta;
	}

	/**
	 * The `Build` header of a plugin file, or '' in a checkout.
	 *
	 * @param string $plugin_file The plugin's main file.
	 */
	public static function of( string $plugin_file ): string {
		$data = get_file_data( $plugin_file, array( 'build' => 'Build' ) );
		return trim( (string) ( $data['build'] ?? '' ) );
	}
}
