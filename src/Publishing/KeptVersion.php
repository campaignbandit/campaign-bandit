<?php
/**
 * The version a page cached before release 2 keeps showing (decisions 0075 and 0079).
 *
 * A runtime from before release 2 never sees a campaign that needs the second script. On a
 * page cached with that runtime, an inline campaign stays as it was, with a visitor in
 * front of its form. That form has to send, and its lead has to be stored.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Publishing;

use CampaignBandit\Package\ManifestBuilder;

/**
 * Which version that is, on this install (site 0).
 */
final class KeptVersion {

	public const FORMAT = 'inline';

	/**
	 * The version cached pages keep while this one is live, or null when there is none: the
	 * live version runs on the old runtime too, or the one before it was not inline. A popup
	 * stays off on such a page (decision 0075).
	 *
	 * @param Deployment        $deployment The campaign's deployment here.
	 * @param Version           $live       The version it points at.
	 * @param VersionRepository $versions   Versions.
	 */
	public static function of( Deployment $deployment, Version $live, VersionRepository $versions ): ?Version {
		if ( Deployment::LIVE !== $deployment->state || null === $deployment->plain_version_id || $deployment->plain_version_id === $live->id || ! self::needs_answers( $live ) ) {
			return null;
		}
		$kept = $versions->find( $deployment->plain_version_id );
		// Read again rather than trusted: a connected site's own words can bring a field
		// token to a version that had none (decision 0077).
		return null === $kept || self::FORMAT !== $kept->settings->get( 'format' ) || self::needs_answers( $kept ) ? null : $kept;
	}

	/**
	 * The version a visitor's browser reports, when this install answers for it: the live
	 * one, or the one cached pages keep. Null for any other.
	 *
	 * @param Deployment        $deployment The campaign's deployment here.
	 * @param int               $number     Version number the browser sent.
	 * @param VersionRepository $versions   Versions.
	 */
	public static function answering( Deployment $deployment, int $number, VersionRepository $versions ): ?Version {
		$live = $versions->find( $deployment->version_id );
		if ( null === $live || $live->number === $number ) {
			return $live;
		}
		$kept = self::of( $deployment, $live, $versions );
		return null !== $kept && $kept->number === $number ? $kept : null;
	}

	/**
	 * What a deploy should remember of the version it replaces: its row ID when it ran here
	 * and needs no second script, else null, which leaves what is remembered as it is.
	 *
	 * @param Deployment $existing The deployment before the deploy.
	 * @param Version    $next     The version about to go live.
	 */
	public static function replaced( Deployment $existing, Version $next ): ?int {
		// A scheduled deployment has never run.
		if ( Deployment::SCHEDULED === $existing->state || $existing->version_id === $next->id ) {
			return null;
		}
		$was = ( new VersionRepository() )->find( $existing->version_id );
		return null === $was || self::needs_answers( $was ) ? null : $was->id;
	}

	/**
	 * Whether a version needs the second script on this site.
	 *
	 * @param Version $version Version.
	 */
	private static function needs_answers( Version $version ): bool {
		return ManifestBuilder::needs_answers( $version->content, $version->settings->to_array() );
	}
}
