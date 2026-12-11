<?php
/**
 * Plugin deactivation.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Lifecycle;

/**
 * Deactivation deletes nothing (FR-01). Visitor output stops because the plugin no longer loads.
 */
final class Deactivator {

	/**
	 * Run on deactivation.
	 */
	public static function deactivate(): void {
		// Every job this plugin schedules, taken off here by name: a listener on the
		// action below is only registered once the plugin has booted, and a plugin
		// whose tables are missing never gets that far.
		Uninstaller::forget_scheduled_work();

		/**
		 * Fires when Campaign Bandit is deactivated, so scheduled work can be unscheduled.
		 */
		do_action( 'campaignbandit_deactivated' );
	}
}
