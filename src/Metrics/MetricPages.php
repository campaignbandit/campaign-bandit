<?php
/**
 * Views and conversions at the grain they were recorded: page group and device.
 *
 * `MetricTotals` sums -- by site, by version, by campaign -- which is what the Sites and
 * Versions tabs and the Overview need. None of its answers can say *where* on a site a
 * campaign is being seen, because every one of them groups the page group away.
 *
 * Decision 0010 asks for the thing that needs it: an assistant that reads results, notices
 * campaigns competing on the same pages, and only then suggests a change. Competing on the
 * same pages is not a number, it is two campaigns with views under one page group, so the
 * grain is the answer and a total is not.
 *
 * This is a read and nothing more. No weights, no learned selection, nothing written back
 * (BR-74 is a separate item and is not this).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Metrics;

use CampaignBandit\Database\Schema;

/**
 * Metrics by page group and device.
 */
final class MetricPages {

	/**
	 * One campaign's views and conversions, per site, version, device and page group.
	 *
	 * **One query, whatever the number of sites.** A hub asks this for a campaign that may
	 * run on fifty of them, and asking per site is how `SiteConditions::resolve()` came to
	 * make 801 of them (`docs/performance.md`). The site IDs go in an `IN` list instead.
	 *
	 * @param string $uid      Campaign ULID.
	 * @param int[]  $site_ids Sites to include. `0` is this install.
	 * @param string $first    First day, Y-m-d.
	 * @param string $last     Last day, Y-m-d.
	 * @return array<int, array{site_id: int, version_number: int, device: string, page_group: string, views: int, conversions: int}>
	 */
	public static function by_page( string $uid, array $site_ids, string $first, string $last ): array {
		if ( array() === $site_ids ) {
			return array();
		}
		global $wpdb;
		$in   = implode( ',', array_map( 'intval', $site_ids ) );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				// The SQL is one line because the `$in` list is interpolated, and the sniff
				// that allows it can only be silenced on the line it reads -- which cannot
				// be done inside a string that spans several. `MetricTotals` is the same.
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is integers.
				"SELECT site_id, version_number, device, page_group, SUM(views) AS views, SUM(conversions) AS conversions FROM %i WHERE campaign_uid = %s AND site_id IN ({$in}) AND day >= %s AND day <= %s GROUP BY site_id, version_number, device, page_group ORDER BY views DESC, page_group ASC",
				$wpdb->prefix . Schema::METRICS,
				$uid,
				$first,
				$last
			),
			ARRAY_A
		);
		return self::shape( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Rows as integers and strings rather than whatever the driver returned.
	 *
	 * `$wpdb` hands back strings, including for `SUM()`, so a caller comparing a view count
	 * to a number would be comparing it to `"3"`. WordPress-free, so it is unit-tested.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from the query.
	 * @return array<int, array{site_id: int, version_number: int, device: string, page_group: string, views: int, conversions: int}>
	 */
	public static function shape( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'site_id'        => (int) ( $row['site_id'] ?? 0 ),
				'version_number' => (int) ( $row['version_number'] ?? 0 ),
				// Recorded empty when the visitor's device was not reported.
				'device'         => (string) ( $row['device'] ?? '' ),
				'page_group'     => (string) ( $row['page_group'] ?? '/' ),
				'views'          => (int) ( $row['views'] ?? 0 ),
				'conversions'    => (int) ( $row['conversions'] ?? 0 ),
			);
		}
		return $out;
	}

	/**
	 * Page groups where more than one campaign has been seen, from rows for several.
	 *
	 * This is the question decision 0010 names. It is arithmetic over rows already read:
	 * one read per campaign, and that read does not grow with the number of sites.
	 *
	 * The key is the site and the page group together. The same path on two sites is two
	 * pages, not one clash.
	 *
	 * A row with no site is this install (site 0). A row with no views is not a sighting.
	 *
	 * @param array<string, array<int, array{site_id?: int, page_group?: string, views?: int}>> $by_campaign Rows keyed by campaign ULID.
	 * @return array<int, array{site_id: int, page_group: string, campaigns: string[]}>
	 */
	public static function competing( array $by_campaign ): array {
		$seen = array();
		foreach ( $by_campaign as $uid => $rows ) {
			foreach ( $rows as $row ) {
				if ( (int) ( $row['views'] ?? 0 ) <= 0 ) {
					continue;
				}
				$site                                     = (int) ( $row['site_id'] ?? 0 );
				$group                                    = (string) ( $row['page_group'] ?? '/' );
				$seen[ $site ][ $group ][ (string) $uid ] = true;
			}
		}
		$out = array();
		foreach ( $seen as $site => $groups ) {
			foreach ( $groups as $group => $uids ) {
				if ( count( $uids ) < 2 ) {
					continue;
				}
				$campaigns = array_keys( $uids );
				sort( $campaigns );
				$out[] = array(
					'site_id'    => (int) $site,
					'page_group' => (string) $group,
					'campaigns'  => $campaigns,
				);
			}
		}
		usort(
			$out,
			static fn ( array $one, array $other ): int => array( $one['site_id'], $one['page_group'] ) <=> array( $other['site_id'], $other['page_group'] )
		);
		return $out;
	}
}
