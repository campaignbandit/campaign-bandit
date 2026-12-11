<?php
/**
 * The audit trail (BR-71): who did what, to which object, when, and through which channel.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Audit;

use CampaignBandit\Database\Schema;
use CampaignBandit\Security\Capabilities;
use CampaignBandit\Security\PersonName;
use WP_User;

/**
 * Records audit events. Retention (365 days) runs with the other cleanup jobs.
 */
final class AuditLog {

	public const CHANNEL_SCREEN = 'screen';
	public const CHANNEL_REST   = 'rest';
	public const CHANNEL_MCP    = 'mcp';
	public const CHANNEL_SYSTEM = 'system';

	/**
	 * Record one event as the current user.
	 *
	 * @param string               $action      For example `campaign.published`.
	 * @param string               $object_type For example `campaign`.
	 * @param string               $object_id   Object ID (a ULID for campaigns).
	 * @param string               $channel     One of the channel constants.
	 * Returns the new entry's id, so a caller can refer to what it recorded -- an undo
	 * names the entry it undid (decision 0049), and an entry nobody can name cannot be
	 * undone once rather than twice.
	 *
	 * @param array<string, mixed> $details     Extra facts, such as the version number.
	 * @return int The entry's id, or 0 if the insert failed.
	 */
	public function record( string $action, string $object_type, string $object_id, string $channel, array $details = array() ): int {
		global $wpdb;
		$user = wp_get_current_user();

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->prefix . Schema::AUDIT,
			array(
				'occurred_at' => gmdate( 'Y-m-d H:i:s' ),
				'user_id'     => $user->ID,
				'user_name'   => PersonName::of( $user ),
				'action'      => $action,
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'channel'     => $channel,
				'details'     => array() === $details ? null : wp_json_encode( $details ),
			),
			// Explicit formats: WordPress treats any column named object_id as an integer by default.
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * How long events are kept (BR-71).
	 */
	public const KEEP_DAYS = 365;

	/**
	 * Areas for the audit log filter (S8): object types.
	 */
	public const AREAS = array( 'campaign', 'site', 'condition', 'destination', 'lead', 'setting', 'pairing_key', 'hub', 'connection' );

	/**
	 * Events matching a filter, newest first, a page at a time (S14).
	 *
	 * The count uses the same WHERE as the page, including what this viewer may see.
	 *
	 * @param array{area?: string, user?: int, days?: int} $filter    Area (object type), person, last n days.
	 * @param int                                          $page      Page, from 1.
	 * @param int                                          $per_page  Events per page.
	 * @param WP_User|null                                 $viewer    Whose trail this is. The current user when omitted. A caller with no logged-in user, such as cron, passes one or gets an empty trail.
	 * @return array{events: array<int, array{occurred_at: string, user_name: string, action: string, object_type: string, object_id: string, channel: string, details: array<string, mixed>}>, total: int}
	 */
	public function query( array $filter, int $page = 1, int $per_page = 50, ?WP_User $viewer = null ): array {
		global $wpdb;
		$where = array( '1 = 1' );
		$args  = array( $wpdb->prefix . Schema::AUDIT );
		if ( in_array( $filter['area'] ?? '', self::AREAS, true ) ) {
			$where[] = 'object_type = %s';
			$args[]  = $filter['area'];
		}
		if ( ( $filter['user'] ?? 0 ) > 0 ) {
			$where[] = 'user_id = %d';
			$args[]  = (int) $filter['user'];
		}
		if ( ( $filter['days'] ?? 0 ) > 0 ) {
			$where[] = 'occurred_at >= %s';
			$args[]  = gmdate( 'Y-m-d H:i:s', time() - (int) $filter['days'] * DAY_IN_SECONDS );
		}
		$this->restrict( $where, $args, $viewer );
		$sql   = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$sql}", ...$args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is fixed fragments joined with AND; every value in it is a placeholder filled by prepare().
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- as above.
			$wpdb->prepare( "SELECT id, occurred_at, user_name, action, object_type, object_id, channel, details FROM %i WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", ...array_merge( $args, array( $per_page, max( 0, $page - 1 ) * $per_page ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- as above; the arguments are spread.
			ARRAY_A
		);
		return array(
			'events' => array_map(
				static function ( array $row ): array {
					$details = json_decode( (string) $row['details'], true );
					return array(
						'id'          => (int) $row['id'],
						'occurred_at' => (string) $row['occurred_at'],
						'user_name'   => (string) $row['user_name'],
						'action'      => (string) $row['action'],
						'object_type' => (string) $row['object_type'],
						'object_id'   => (string) $row['object_id'],
						'channel'     => (string) $row['channel'],
						'details'     => is_array( $details ) ? $details : array(),
					);
				},
				is_array( $rows ) ? $rows : array()
			),
			'total'  => $total,
		);
	}

	/**
	 * The areas (object types) that have rows this viewer may see, for the filter.
	 *
	 * @param WP_User|null $viewer Whose trail this is. The current user when omitted.
	 * @return string[]
	 */
	public function areas( ?WP_User $viewer = null ): array {
		global $wpdb;
		$where = array( '1 = 1' );
		$args  = array( $wpdb->prefix . Schema::AUDIT );
		$this->restrict( $where, $args, $viewer );
		$sql  = implode( ' AND ', $where );
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $sql is fixed fragments joined with AND; every value in it is a placeholder filled by prepare().
			$wpdb->prepare( "SELECT DISTINCT object_type FROM %i WHERE {$sql}", ...$args ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the WHERE is built from fixed fragments with placeholders.
		);
		return array_values( array_intersect( self::AREAS, array_map( 'strval', is_array( $rows ) ? $rows : array() ) ) );
	}

	/**
	 * People who appear in the rows this viewer may see, for the filter.
	 *
	 * @param WP_User|null $viewer Whose trail this is. The current user when omitted.
	 * @return array<int, string> User ID => name.
	 */
	public function people( ?WP_User $viewer = null ): array {
		global $wpdb;
		$where = array( 'user_id > 0' );
		$args  = array( $wpdb->prefix . Schema::AUDIT );
		$this->restrict( $where, $args, $viewer );
		$sql  = implode( ' AND ', $where );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT user_id, MAX(user_name) AS user_name FROM %i WHERE {$sql} GROUP BY user_id ORDER BY user_name ASC", ...$args ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the WHERE is built from fixed fragments with placeholders.
			ARRAY_A
		);
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (int) $row['user_id'] ] = (string) $row['user_name'];
		}
		return $out;
	}

	/**
	 * Forget events older than 365 days (BR-71).
	 *
	 * @param int $now Current Unix time.
	 * @return int Events removed.
	 */
	public function prune( int $now ): int {
		global $wpdb;
		return (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'DELETE FROM %i WHERE occurred_at < %s', $wpdb->prefix . Schema::AUDIT, gmdate( 'Y-m-d H:i:s', $now - self::KEEP_DAYS * DAY_IN_SECONDS ) )
		);
	}

	/**
	 * The newest events this viewer may see (S1 Recent activity).
	 *
	 * @param int          $limit  Most events to return.
	 * @param WP_User|null $viewer Whose trail this is. The current user when omitted.
	 * @return array<int, array{occurred_at: string, user_name: string, action: string, object_type: string, object_id: string, details: array<string, mixed>}>
	 */
	public function recent( int $limit = 10, ?WP_User $viewer = null ): array {
		global $wpdb;
		$where = array( '1 = 1' );
		$args  = array( $wpdb->prefix . Schema::AUDIT );
		$this->restrict( $where, $args, $viewer );
		$sql  = implode( ' AND ', $where );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT occurred_at, user_name, action, object_type, object_id, details FROM %i WHERE {$sql} ORDER BY id DESC LIMIT %d", ...array_merge( $args, array( $limit ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the WHERE is fixed fragments; the arguments are spread.
			ARRAY_A
		);
		return array_map(
			static function ( array $row ): array {
				$details = json_decode( (string) $row['details'], true );
				return array(
					'occurred_at' => (string) $row['occurred_at'],
					'user_name'   => (string) $row['user_name'],
					'action'      => (string) $row['action'],
					'object_type' => (string) $row['object_type'],
					'object_id'   => (string) $row['object_id'],
					'details'     => is_array( $details ) ? $details : array(),
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Events for one object, newest first (S12 Activity).
	 *
	 * @param string       $object_type Object type, such as campaign.
	 * @param string       $object_id   Object ID.
	 * @param int          $limit       Most events to return.
	 * @param WP_User|null $viewer      Whose trail this is. The current user when omitted.
	 * @return array<int, array{occurred_at: string, user_name: string, action: string, channel: string, details: array<string, mixed>}>
	 */
	public function for_object( string $object_type, string $object_id, int $limit = 50, ?WP_User $viewer = null ): array {
		global $wpdb;
		$where = array( 'object_type = %s', 'object_id = %s' );
		$args  = array( $wpdb->prefix . Schema::AUDIT, $object_type, $object_id );
		$this->restrict( $where, $args, $viewer );
		$sql  = implode( ' AND ', $where );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT occurred_at, user_name, action, channel, details FROM %i WHERE {$sql} ORDER BY id DESC LIMIT %d", ...array_merge( $args, array( $limit ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- as above.
			ARRAY_A
		);
		return array_map(
			static function ( array $row ): array {
				$details = json_decode( (string) $row['details'], true );
				return array(
					'occurred_at' => (string) $row['occurred_at'],
					'user_name'   => (string) $row['user_name'],
					'action'      => (string) $row['action'],
					'channel'     => (string) $row['channel'],
					'details'     => is_array( $details ) ? $details : array(),
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Events for one object, plus events of another type whose details contain a text,
	 * newest first. Site detail (S13) uses it for the site's own events and the campaign
	 * events that name the site; the caller checks each match exactly.
	 *
	 * @param string       $object_type  Object type, such as site.
	 * @param string       $object_id    Object ID.
	 * @param string       $mention_type Type of the other events, such as campaign.
	 * @param string       $needle       Text their details must contain.
	 * @param int          $limit        Most events to return.
	 * @param WP_User|null $viewer       Whose trail this is. The current user when omitted.
	 * @return array<int, array{object_type: string, object_id: string, occurred_at: string, user_name: string, action: string, channel: string, details: array<string, mixed>}>
	 */
	public function for_object_or_mentioning( string $object_type, string $object_id, string $mention_type, string $needle, int $limit = 50, ?WP_User $viewer = null ): array {
		global $wpdb;
		$where = array( '1 = 1' );
		$args  = array( $wpdb->prefix . Schema::AUDIT );
		$this->restrict( $where, $args, $viewer );
		$limit_sql = implode( ' AND ', $where );
		$rows      = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the arguments are spread.
				"SELECT object_type, object_id, occurred_at, user_name, action, channel, details FROM %i WHERE {$limit_sql} AND ( ( object_type = %s AND object_id = %s ) OR ( object_type = %s AND details LIKE %s ) ) ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the WHERE is built from fixed fragments with placeholders.
				...array_merge(
					$args,
					array(
						$object_type,
						$object_id,
						$mention_type,
						'%' . $wpdb->esc_like( $needle ) . '%',
						$limit,
					)
				)
			),
			ARRAY_A
		);
		return array_map(
			static function ( array $row ): array {
				$details = json_decode( (string) $row['details'], true );
				return array(
					'object_type' => (string) $row['object_type'],
					'object_id'   => (string) $row['object_id'],
					'occurred_at' => (string) $row['occurred_at'],
					'user_name'   => (string) $row['user_name'],
					'action'      => (string) $row['action'],
					'channel'     => (string) $row['channel'],
					'details'     => is_array( $details ) ? $details : array(),
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Limit a query to the entries this viewer may see (decision 0054).
	 *
	 * An Administrator gets no extra clause, which is how an unmapped action stays
	 * visible to them and hidden from everyone else. Anyone else is limited to the
	 * actions their capabilities show, and never sees a row stored against the hub
	 * connection. An empty list is `0 = 1`: an `IN ()` is not SQL.
	 *
	 * @param string[]     $where  Fragments joined with AND. Appended to.
	 * @param array<mixed> $args   Values for those fragments, after the table name. Appended to.
	 * @param WP_User|null $viewer Whose trail this is. The current user when omitted.
	 */
	private function restrict( array &$where, array &$args, ?WP_User $viewer ): void {
		$viewer = $viewer ?? wp_get_current_user();
		if ( user_can( $viewer, Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}
		$extra   = apply_filters( 'campaignbandit_audit_access', array() );
		$actions = AuditAccess::actions_for( $this->held( $viewer ), is_array( $extra ) ? $extra : array() );
		if ( array() === $actions ) {
			$where[] = '0 = 1';
			return;
		}
		$where[] = 'action IN (' . implode( ', ', array_fill( 0, count( $actions ), '%s' ) ) . ')';
		$where[] = 'object_type <> %s';
		foreach ( $actions as $action ) {
			$args[] = $action;
		}
		$args[] = 'hub';
	}

	/**
	 * Campaign Bandit capabilities this viewer holds.
	 *
	 * @param WP_User $viewer Viewer.
	 * @return string[]
	 */
	private function held( WP_User $viewer ): array {
		$held = array();
		foreach ( Capabilities::all() as $capability ) {
			if ( user_can( $viewer, $capability ) ) {
				$held[] = $capability;
			}
		}
		return $held;
	}
}
