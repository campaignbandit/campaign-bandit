<?php
/**
 * Whether this site is told where its visitors are (BR-04a).
 *
 * A region rule can only be answered on a site whose CDN sends a region header, and a
 * rule that matches nobody because the site never had the answer is worse than no rule
 * at all: nothing on the hub would say why the campaign did not show. So a site watches
 * its own traffic and reports what it sees, and the hub says which sites a region rule
 * will mean nothing on before anybody publishes to them.
 *
 * It has to be learned from a visitor's request. A sync runs server to server with no
 * visitor behind it, so the headers are absent then whatever the CDN does -- asking at
 * sync time would report "no region" for every site on earth.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Geo;

/**
 * What the CDN tells this site about its visitors.
 */
final class GeoCapability {

	public const OPTION = 'campaignbandit_geo_seen';

	/**
	 * How long between looks. One option write a day per site is the whole cost.
	 */
	private const EVERY = DAY_IN_SECONDS;

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		// A front-end page view, which is a real visitor with real headers.
		add_action( 'template_redirect', array( self::class, 'sample' ), 1 );
	}

	/**
	 * Look at this request, at most once a day.
	 */
	public static function sample(): void {
		if ( is_admin() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		self::seen( RequestHeaders::current() );
	}

	/**
	 * Record what this request's headers carry, if it is time to look again.
	 *
	 * @param array<string, mixed> $server Request variables.
	 */
	public static function seen( array $server ): void {
		$known = self::known();
		if ( (int) $known['checked_at'] + self::EVERY > time() ) {
			return;
		}
		$now = array(
			'country'    => '' !== CountryHeaders::from( $server ),
			'region'     => '' !== RegionHeaders::from( $server ),
			'checked_at' => time(),
		);
		// The day's grace above is what keeps this from writing on every page view; the
		// write itself happens whether or not the answer changed, because the date it
		// was last looked at is part of the answer.
		update_option( self::OPTION, $now, false );
	}

	/**
	 * What this site last saw.
	 *
	 * @return array{country: bool, region: bool, checked_at: int}
	 */
	public static function known(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'country'    => (bool) ( $stored['country'] ?? false ),
			'region'     => (bool) ( $stored['region'] ?? false ),
			'checked_at' => (int) ( $stored['checked_at'] ?? 0 ),
		);
	}

	/**
	 * What to tell the hub: what was seen, and whether anybody has looked yet.
	 *
	 * "Not seen" and "never looked" are different answers, and a hub that showed them
	 * the same way would tell an agency a brand new site cannot do something nobody has
	 * asked it about.
	 *
	 * @return array{country: bool, region: bool, checked: bool}
	 */
	public static function reported(): array {
		$known = self::known();
		return array(
			'country' => $known['country'],
			'region'  => $known['region'],
			'checked' => $known['checked_at'] > 0,
		);
	}
}
