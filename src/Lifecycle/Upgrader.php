<?php
/**
 * What this install last ran, and the one step an upgrade owes.
 *
 * The plugin stored only its schema version until 1.0.1, so an install with no
 * `campaignbandit_version` is one that came from a build before it. That upgrade writes
 * the existing content files again, because 1.0.1 changed how copy variables reach them
 * (decision 0028, amended Dec 11, 2026). It happens once: later releases update the
 * marker and leave the files alone, which is the write-once rule of decision 0009.
 *
 * The marker stays when the plugin is uninstalled with its data kept, so a reinstall does
 * not rewrite the files again. Uninstall with data deletion removes it with the rest of
 * the `campaignbandit_` options.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Lifecycle;

use CampaignBandit\Plugin;

/**
 * Keeps the version marker, and runs the content rewrite on the upgrade that owes it.
 */
final class Upgrader {

	/**
	 * The version this install last ran. Autoloaded: it is read on every request.
	 */
	public const OPTION = 'campaignbandit_version';

	/**
	 * Hook in. On `init`, late, because rendering content needs its blocks registered.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'run' ), 99 );
	}

	/**
	 * Compare the marker with the running version, and act on the difference.
	 */
	public static function run(): void {
		$stored = get_option( self::OPTION, false );
		if ( self::rewrite_due( $stored ) ) {
			Plugin::package_writer()->rewrite_content();
		}
		if ( CAMPAIGNBANDIT_VERSION !== $stored ) {
			update_option( self::OPTION, CAMPAIGNBANDIT_VERSION, true );
		}
	}

	/**
	 * Whether the content files are owed a rewrite: only when no marker was ever stored.
	 *
	 * @param mixed $stored The stored marker, or false when there is none.
	 */
	public static function rewrite_due( $stored ): bool {
		return false === $stored;
	}
}
