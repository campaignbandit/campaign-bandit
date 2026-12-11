<?php
/**
 * Says so when the plugin's tables could not be created.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Lifecycle;

use CampaignBandit\Database\Migrator;
use CampaignBandit\Database\SchemaDefinition;

/**
 * An admin notice for a schema that is not in place.
 *
 * A database user that may not create tables is rare and is not something this plugin
 * can fix. What it can do is explain: name the tables, say it will try again, and say
 * who to ask. Shown to people who can act on it, on every admin screen, because the
 * plugin's own screens are not registered while its tables are missing.
 */
final class SchemaNotice {

	/**
	 * Show the notice for a schema while it has missing tables.
	 *
	 * @param SchemaDefinition $schema Schema.
	 */
	public static function register( SchemaDefinition $schema ): void {
		add_action(
			'admin_notices',
			static function () use ( $schema ): void {
				self::render( $schema );
			}
		);
	}

	/**
	 * Print the notice.
	 *
	 * @param SchemaDefinition $schema Schema.
	 */
	private static function render( SchemaDefinition $schema ): void {
		$missing = Migrator::missing_tables( $schema );
		if ( array() === $missing || Migrator::installed( $schema ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: a list of database table names. */
					__( 'Campaign Bandit could not create its database tables (%s), so it is not running yet. It will try again in a few minutes when you load an admin page. If this message stays, ask your host whether this site’s database user is allowed to create tables.', 'campaign-bandit' ),
					implode( ', ', $missing )
				)
			)
		);
	}
}
