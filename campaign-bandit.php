<?php
/**
 * Plugin Name:       Campaign Bandit
 * Plugin URI:        https://github.com/campaignbandit/campaign-bandit
 * Description:       Conversion campaigns (popups and inline forms) built in the block editor, with leads stored in WordPress.
 * Version:           1.0.4
 * Build:             b9570c8 2026-12-22
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Author:            Campaign Bandit
 * Author URI:        https://campaignbandit.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       campaign-bandit
 * Update URI:        https://campaignbandit.com
 *
 * @package CampaignBandit
 */

defined( 'ABSPATH' ) || exit;

// A second copy of the plugin in another folder (GitHub's source ZIP beside the release,
// say) stops here, before it registers or declares anything: past this line it would die
// redeclaring the autoloader. It only says so.
if ( defined( 'CAMPAIGNBANDIT_FILE' ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: 1: the folder of the copy that runs, 2: the folder of the copy that does not. */
						__( 'Two copies of Campaign Bandit are active, in the %1$s and %2$s folders. Only the one in %1$s runs. Keep one, deactivate the other, and remove its folder.', 'campaign-bandit' ),
						dirname( plugin_basename( CAMPAIGNBANDIT_FILE ) ),
						basename( __DIR__ )
					)
				)
			);
		}
	);
	return;
}//end if

define( 'CAMPAIGNBANDIT_VERSION', '1.0.4' );
define( 'CAMPAIGNBANDIT_FILE', __FILE__ );
define( 'CAMPAIGNBANDIT_DIR', __DIR__ );

require_once __DIR__ . '/src/Autoloader.php';
\CampaignBandit\Autoloader::register( 'CampaignBandit\\', __DIR__ . '/src/' );

// Updates come from this plugin's own releases, not WordPress.org (decision 0059).
// Before boot, so a site that stands the rest down can still take the fix.
\CampaignBandit\Updates\Updater::register();

register_activation_hook( __FILE__, array( \CampaignBandit\Lifecycle\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \CampaignBandit\Lifecycle\Deactivator::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( \CampaignBandit\Plugin::class, 'boot' ), 5 );
