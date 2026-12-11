<?php
/**
 * Plugin uninstall.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Lifecycle;

use CampaignBandit\Campaign\CampaignPostType;
use CampaignBandit\Database\Migrator;
use CampaignBandit\Database\Schema;
use CampaignBandit\Package\PackageWriter;
use CampaignBandit\Security\Roles;
use CampaignBandit\Settings\DataSettings;

/**
 * Applies the saved uninstall choice (FR-01): keep by default, or delete everything.
 */
final class Uninstaller {

	/**
	 * Run on uninstall.
	 */
	public static function uninstall(): void {
		// Scheduled jobs go either way: the code they would run is being deleted, even
		// when the data is kept.
		self::forget_scheduled_work();
		if ( ! DataSettings::delete_on_uninstall() ) {
			return;
		}

		// 'any' leaves out the trash and auto-drafts, which are campaigns too.
		foreach ( array( 'any', array( 'trash', 'auto-draft' ) ) as $statuses ) {
			$campaign_ids = get_posts(
				array(
					'post_type'      => CampaignPostType::POST_TYPE,
					'post_status'    => $statuses,
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
			foreach ( $campaign_ids as $post_id ) {
				wp_delete_post( (int) $post_id, true );
			}
		}

		Migrator::drop( new Schema() );
		Roles::uninstall();
		self::remove_files();
		// The rows-per-page choice each person may have saved on the Leads screen.
		delete_metadata( 'user', 0, 'campaignbandit_leads_per_page', '', true );

		global $wpdb;
		$keep = array( $wpdb->esc_like( 'campaignbandit_pro_' ) . '%' );
		if ( false !== get_option( 'campaignbandit_pro_db_version', false ) ) {
			// The add-on's data is still here; its own uninstall needs the choice.
			$keep[] = DataSettings::OPTION_DELETE_ON_UNINSTALL;
		}
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name <> %s",
				$wpdb->esc_like( 'campaignbandit_' ) . '%',
				$keep[0],
				$keep[1] ?? ''
			)
		);

		// Transients are options called `_transient_campaignbandit_…`, so the pattern
		// above never matched one. Left alone they expire on their own, but somebody
		// who asked for their data to be deleted did not ask for "in a few days".
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'_transient_' . $wpdb->esc_like( 'campaignbandit_' ) . '%',
				'_transient_timeout_' . $wpdb->esc_like( 'campaignbandit_' ) . '%'
			)
		);
	}

	/**
	 * Take this plugin's jobs off the schedule.
	 *
	 * Without this, WordPress keeps an entry for every one of them in its `cron`
	 * option, firing hooks nothing listens to any more.
	 */
	public static function forget_scheduled_work(): void {
		foreach ( array( 'campaignbandit_forward_leads', 'campaignbandit_nonce_cleanup', 'campaignbandit_hub_sync', 'campaignbandit_country_database', 'campaignbandit_daily_cleanup' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Delete what this plugin wrote into uploads: the campaign packages, the images a
	 * connected site copied from its hub, and the country database.
	 *
	 * The database held the leads, and dropping the tables was the visible half of
	 * "delete everything". This is the other half, and it is the half that stays on
	 * disk: tens of megabytes of country database, and every image of every campaign
	 * the site ever ran.
	 */
	private static function remove_files(): void {
		$uploads = wp_upload_dir( null, false );
		$base    = isset( $uploads['basedir'] ) ? (string) $uploads['basedir'] : '';
		if ( '' === $base || ! empty( $uploads['error'] ) ) {
			return;
		}
		$dir  = $base . '/' . PackageWriter::DIR;
		$real = realpath( $dir );
		// Only ever this plugin's own folder, inside uploads, and only if it is a real
		// directory rather than a link pointing somewhere else.
		if ( false === $real || ! is_dir( $real ) || is_link( $dir ) || ! str_starts_with( $real, (string) realpath( $base ) ) ) {
			return;
		}
		self::delete_tree( $real );
	}

	/**
	 * Delete a directory and everything in it.
	 *
	 * @param string $dir Directory, already checked.
	 */
	private static function delete_tree( string $dir ): void {
		$entries = scandir( $dir );
		if ( false === $entries ) {
			return;
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$path = $dir . '/' . $entry;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				self::delete_tree( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		// WP_Filesystem is not loaded during uninstall, and a folder somebody else left
		// a file in is not a failure worth a fatal.
		@rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged
	}
}
