<?php
/**
 * Who may see an audit entry (BR-71, decision 0054).
 *
 * WordPress-free, so the map can be unit-tested. The free plugin names only the
 * actions it records. The add-on adds its own through `campaignbandit_audit_access`,
 * and that list is not trimmed against `AuditLog::AREAS`: trimming it would hide
 * the add-on's events from everyone except Administrators.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Audit;

use CampaignBandit\Security\Capabilities;

/**
 * The capability an audit action requires of its reader.
 */
final class AuditAccess {

	/**
	 * Actions the free plugin records, and the capability that shows each one.
	 *
	 * A visible row is an area the person can work in. Archive, restore and delete
	 * are campaign entries, so an Editor sees them, which is not the same as being
	 * allowed to do them.
	 *
	 * @return array<string, string> Action => capability.
	 */
	public static function free(): array {
		$edit     = Capabilities::EDIT_CAMPAIGNS;
		$leads    = Capabilities::MANAGE_LEADS;
		$settings = Capabilities::MANAGE_SETTINGS;
		$sites    = Capabilities::MANAGE_SITES;
		return array(
			'campaign.archived'          => $edit,
			'campaign.created'           => $edit,
			'campaign.deleted'           => $edit,
			'campaign.draft_restored'    => $edit,
			'campaign.draft_saved'       => $edit,
			'campaign.duplicated'        => $edit,
			'campaign.paused'            => $edit,
			'campaign.publish_requested' => $edit,
			'campaign.published'         => $edit,
			'campaign.resumed'           => $edit,
			'campaign.restored'          => $edit,
			'lead.deleted'               => $leads,
			'lead.exported'              => $leads,
			'lead.retention_deleted'     => $settings,
			'settings.retention_changed' => $settings,
			'settings.role_changed'      => $settings,
			'site.connected'             => $sites,
			'site.disconnected'          => $sites,
			'site.reidentified'          => $sites,
		);
	}

	/**
	 * The free map with extra actions added. A key the free plugin already names
	 * stays as the free plugin named it.
	 *
	 * @param array<mixed, mixed> $extra Action => capability, from the add-on.
	 * @return array<string, string>
	 */
	public static function map( array $extra = array() ): array {
		$added = array();
		foreach ( $extra as $action => $capability ) {
			if ( is_string( $action ) && is_string( $capability ) ) {
				$added[ $action ] = $capability;
			}
		}
		return self::free() + $added;
	}

	/**
	 * The capability that shows this entry.
	 *
	 * Object type `hub` wins, whatever the action: a client site's connection to
	 * its hub is the same `site.disconnected` a hub records against a site, and
	 * only Administrators see the connection.
	 *
	 * @param string              $action      For example `campaign.published`.
	 * @param string              $object_type For example `campaign`, or `hub`.
	 * @param array<mixed, mixed> $extra       Action => capability, from the add-on.
	 */
	public static function capability( string $action, string $object_type, array $extra = array() ): string {
		if ( 'hub' === $object_type ) {
			return Capabilities::MANAGE_SETTINGS;
		}
		$map = self::map( $extra );
		return $map[ $action ] ?? Capabilities::MANAGE_SETTINGS;
	}

	/**
	 * Actions a holder of these capabilities may see.
	 *
	 * An action with no entry is absent, so it stays visible only to someone who
	 * holds `MANAGE_SETTINGS` and therefore gets no clause at all.
	 *
	 * @param string[]            $caps  Capabilities the viewer holds.
	 * @param array<mixed, mixed> $extra Action => capability, from the add-on.
	 * @return string[]
	 */
	public static function actions_for( array $caps, array $extra = array() ): array {
		$out = array();
		foreach ( self::map( $extra ) as $action => $capability ) {
			if ( in_array( $capability, $caps, true ) ) {
				$out[] = $action;
			}
		}
		return $out;
	}
}
