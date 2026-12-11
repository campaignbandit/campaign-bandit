<?php
/**
 * What a publish is replacing, per site, so it can be put back (decision 0049).
 *
 * BR-73 gives autopilot a one-click Undo that restores the previous version and settings
 * on the affected sites. `SitePublishing::rollback()` is a restore primitive rather than a
 * record of what to restore: it takes one version number for a list of sites that need not
 * agree, `DeploymentRepository::deploy()` overwrites the number, and the audit row kept
 * only the new one. So after the request nothing said what each site had been showing.
 *
 * This is that memory, and it rides in the audit entry's `details` rather than a table of
 * its own: the entry is where BR-73 puts the Undo control, and its retention is already
 * the 365 days BR-71 asks for. An undo that outlived the entry it hangs on would have
 * nothing to hang on.
 *
 * Written by every publish, from a screen or an ability (decision 0049), and before the
 * reader exists, because it cannot recover a publish that already happened.
 *
 * WordPress-free, so the shape is unit-tested.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Publishing;

/**
 * The before-state an audit entry carries.
 */
final class BeforeState {

	/**
	 * Key the before-state is stored under in an audit entry's details.
	 *
	 * The writers are `PublishingService::publish()` and `SitePublishing::publish()`; the
	 * reader is the Undo this exists for. They agree here rather than on a literal.
	 */
	public const KEY = 'before';

	/**
	 * One site's state before the publish.
	 *
	 * A null version means the campaign was not live on that site, and undo of that site
	 * is taking the campaign off it rather than rolling it back -- which `rollback()`
	 * cannot express, because it requires a number. Publishing somewhere for the first
	 * time is the commonest change there is, so that is the ordinary case, not an edge.
	 *
	 * @param int                       $site_id   Site, 0 for this site.
	 * @param int|null                  $version   Version that was live, or null.
	 * @param array<string, mixed>|null $overrides Overrides as stored, or null for none.
	 * @return array<string, mixed>
	 */
	public static function site( int $site_id, ?int $version, ?array $overrides = null ): array {
		return array(
			'site_id'   => $site_id,
			'version'   => $version,
			'overrides' => array() === $overrides ? null : $overrides,
		);
	}

	/**
	 * Whether a recorded site has a version to go back to.
	 *
	 * @param array<string, mixed> $site One entry from a before-state.
	 */
	public static function was_live( array $site ): bool {
		return null !== ( $site['version'] ?? null );
	}
}
