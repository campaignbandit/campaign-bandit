<?php
/**
 * Campaign operations shared by admin screens, REST and abilities (decision 0004).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

use CampaignBandit\Audit\AuditLog;
use CampaignBandit\Patterns\StarterPatterns;
use WP_Error;
use WP_Post;
use WP_Query;

/**
 * Reads campaigns, and creates and edits their drafts. Publishing is a separate
 * operation: see PublishingService (BR-30).
 */
final class CampaignService {

	public const MAX_PER_PAGE = 100;

	/**
	 * List campaigns that are not archived, most recently edited first.
	 *
	 * @param int $page     Page number, from 1.
	 * @param int $per_page Campaigns per page, 1 to 100.
	 * @return Campaign[]
	 */
	public function list( int $page = 1, int $per_page = 20 ): array {
		$query = new WP_Query(
			array(
				'post_type'      => CampaignPostType::POST_TYPE,
				'post_status'    => array( 'draft', 'pending', 'publish', 'private', 'future' ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'paged'          => max( 1, $page ),
				'posts_per_page' => min( self::MAX_PER_PAGE, max( 1, $per_page ) ),
				'no_found_rows'  => true,
			)
		);

		$campaigns = array();
		foreach ( $query->posts as $post ) {
			if ( $post instanceof WP_Post ) {
				$campaign = $this->from_post( $post );
				if ( null !== $campaign ) {
					$campaigns[] = $campaign;
				}
			}
		}
		return $campaigns;
	}

	/**
	 * Find one campaign by its ULID.
	 *
	 * @param string $uid Campaign ULID.
	 */
	public function get( string $uid ): ?Campaign {
		$posts = get_posts(
			array(
				'post_type'      => CampaignPostType::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'meta_key'       => CampaignPostType::META_UID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $uid, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return isset( $posts[0] ) && $posts[0] instanceof WP_Post ? $this->from_post( $posts[0] ) : null;
	}

	/**
	 * Create a campaign, as a draft.
	 *
	 * A campaign never starts live: going live is publishing a version to chosen sites
	 * (BR-30), not a post status. Callers that mean "make this live" create it here and
	 * then publish it.
	 *
	 * @param string                $name     Campaign name.
	 * @param string                $content  Block markup for what the campaign shows.
	 * @param CampaignSettings|null $settings Settings, or null for the defaults.
	 * @param string                $channel  Audit channel.
	 * @param array<string, mixed>  $mark     Extra audit details, such as an unattended change.
	 * @return Campaign|WP_Error The new campaign.
	 */
	public function create( string $name, string $content = '', ?CampaignSettings $settings = null, string $channel = AuditLog::CHANNEL_SCREEN, array $mark = array() ) {
		$name = trim( $name );
		if ( '' === $name ) {
			return new WP_Error( 'campaignbandit_missing_name', __( 'A campaign needs a name.', 'campaign-bandit' ) );
		}
		// Every write in this class is slashed: wp_insert_post(), wp_update_post() and
		// update_post_meta() all unslash what they are given, so unslashed input loses
		// every backslash -- a newline in CSS, a `"` in a block attribute, and with a
		// quote, the whole settings JSON (FINDINGS 03, fixed in 1.0.2). The editor never
		// came here; it saves through core REST, which slashes on its own.
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => CampaignPostType::POST_TYPE,
					'post_status'  => 'draft',
					'post_title'   => $name,
					'post_content' => $content,
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		if ( null !== $settings ) {
			update_post_meta( (int) $post_id, CampaignPostType::META_SETTINGS, wp_slash( $settings->to_json() ) );
		}
		$uid = (string) get_post_meta( (int) $post_id, CampaignPostType::META_UID, true );
		if ( '' === $uid ) {
			// Saving assigns one; this only matters if that hook was removed.
			return new WP_Error( 'campaignbandit_not_initialized', __( 'The campaign was saved without an ID.', 'campaign-bandit' ) );
		}
		( new AuditLog() )->record( 'campaign.created', 'campaign', $uid, $channel, array_merge( array( 'name' => $name ), $mark ) );
		$campaign = $this->get( $uid );
		return null === $campaign
			? new WP_Error( 'campaignbandit_not_found', __( 'The campaign was saved but could not be read back.', 'campaign-bandit' ) )
			: $campaign;
	}

	/**
	 * Create a draft from a starter pattern.
	 *
	 * The content is the pattern's block markup. The settings are the pattern's own, with
	 * its slug recorded. That is the patch the editor applies once when a pattern is
	 * inserted, so the screen and an ability make the same draft.
	 *
	 * @param string               $name    Campaign name.
	 * @param string               $slug    Pattern slug.
	 * @param string               $channel Audit channel.
	 * @param array<string, mixed> $mark    Extra audit details, such as an unattended change.
	 * @return Campaign|WP_Error
	 */
	public function create_from_pattern( string $name, string $slug, string $channel = AuditLog::CHANNEL_SCREEN, array $mark = array() ) {
		$found = StarterPatterns::patterns()[ $slug ] ?? null;
		if ( ! is_array( $found ) ) {
			return new WP_Error( 'campaignbandit_unknown_pattern', __( 'No starter pattern has that slug.', 'campaign-bandit' ) );
		}
		$settings = is_array( $found['settings'] ?? null ) ? $found['settings'] : array();
		return $this->create(
			$name,
			(string) ( $found['content'] ?? '' ),
			new CampaignSettings( array_merge( $settings, array( 'pattern' => $slug ) ) ),
			$channel,
			$mark
		);
	}

	/**
	 * Save changes to a campaign's draft.
	 *
	 * This changes the draft and nothing else. What visitors see is the published
	 * version, and it keeps running untouched until somebody publishes again (BR-30).
	 * Only the values given are changed; null leaves a field alone.
	 *
	 * @param string                $uid      Campaign ULID.
	 * @param string|null           $name     New name, or null to keep it.
	 * @param string|null           $content  New block markup, or null to keep it.
	 * @param CampaignSettings|null $settings New settings, or null to keep them.
	 * @param string                $channel  Audit channel.
	 * @param array<string, mixed>  $mark     Extra audit details, such as an unattended change.
	 * @return Campaign|WP_Error The campaign as it now stands.
	 */
	public function update_draft( string $uid, ?string $name = null, ?string $content = null, ?CampaignSettings $settings = null, string $channel = AuditLog::CHANNEL_SCREEN, array $mark = array() ) {
		$campaign = $this->get( $uid );
		if ( null === $campaign ) {
			return new WP_Error( 'campaignbandit_not_found', __( 'No campaign has that ID.', 'campaign-bandit' ) );
		}
		if ( $campaign->archived ) {
			return new WP_Error( 'campaignbandit_archived', __( 'This campaign is archived. Restore it before editing it.', 'campaign-bandit' ) );
		}
		$before  = AuditLog::CHANNEL_MCP === $channel ? $this->draft_record( $uid ) : null;
		$changed = array();
		$update  = array( 'ID' => $campaign->post_id );
		if ( null !== $name ) {
			$name = trim( $name );
			if ( '' === $name ) {
				return new WP_Error( 'campaignbandit_missing_name', __( 'A campaign needs a name.', 'campaign-bandit' ) );
			}
			$update['post_title'] = $name;
			$changed[]            = 'name';
		}
		if ( null !== $content ) {
			$update['post_content'] = $content;
			$changed[]              = 'content';
		}
		if ( array( 'ID' => $campaign->post_id ) !== $update ) {
			$saved = wp_update_post( wp_slash( $update ), true );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}
		if ( null !== $settings ) {
			update_post_meta( $campaign->post_id, CampaignPostType::META_SETTINGS, wp_slash( $settings->to_json() ) );
			$changed[] = 'settings';
		}
		if ( array() === $changed ) {
			return $campaign;
		}
		$details = array( 'changed' => implode( ', ', $changed ) );
		// Ability edits remember the draft they replaced, raw, so Undo can write it
		// back without normalising it. A screen save is not one of those edits.
		if ( AuditLog::CHANNEL_MCP === $channel && is_array( $before ) ) {
			$after             = $this->draft_record( $uid );
			$details['before'] = $before;
			$details['after']  = is_array( $after ) ? DraftFingerprint::of( $after['name'], $after['content'], $after['settings'] ) : '';
		}
		( new AuditLog() )->record( 'campaign.draft_saved', 'campaign', $uid, $channel, array_merge( $details, $mark ) );
		return $this->get( $uid ) ?? $campaign;
	}

	/**
	 * The draft's name, content and raw settings.
	 *
	 * Read from the same post `get()` uses, so a fingerprint taken after a save
	 * matches one taken later when nothing else has written.
	 *
	 * @param string $uid Campaign ULID.
	 * @return array{name: string, content: string, settings: string}|null
	 */
	public function draft_record( string $uid ): ?array {
		$campaign = $this->get( $uid );
		if ( null === $campaign ) {
			return null;
		}
		$post = get_post( $campaign->post_id );
		if ( ! $post instanceof WP_Post ) {
			return null;
		}
		return array(
			'name'     => (string) $post->post_title,
			'content'  => (string) $post->post_content,
			'settings' => (string) get_post_meta( $campaign->post_id, CampaignPostType::META_SETTINGS, true ),
		);
	}

	/**
	 * Write a draft's name, content and settings back together, raw.
	 *
	 * Not `update_draft()`: that takes a `CampaignSettings` and writes `to_json()`,
	 * which normalises the settings. The stored JSON goes back as it was.
	 *
	 * @param string $uid      Campaign ULID.
	 * @param string $name     Name to restore.
	 * @param string $content  Block markup to restore.
	 * @param string $settings Raw settings JSON to restore.
	 * @param string $channel  Audit channel.
	 * @param int    $undid    The audit entry this restores, or 0.
	 * @return Campaign|WP_Error
	 */
	public function restore_draft( string $uid, string $name, string $content, string $settings, string $channel, int $undid = 0 ) {
		$campaign = $this->get( $uid );
		if ( null === $campaign ) {
			return new WP_Error( 'campaignbandit_not_found', __( 'No campaign has that ID.', 'campaign-bandit' ) );
		}
		if ( $campaign->archived ) {
			return new WP_Error( 'campaignbandit_archived', __( 'This campaign is archived. Restore it before editing it.', 'campaign-bandit' ) );
		}
		$saved = wp_update_post(
			wp_slash(
				array(
					'ID'           => $campaign->post_id,
					'post_title'   => $name,
					'post_content' => $content,
				)
			),
			true
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		update_post_meta( $campaign->post_id, CampaignPostType::META_SETTINGS, wp_slash( $settings ) );
		$details = array( 'name' => $name );
		if ( $undid > 0 ) {
			$details['undid'] = $undid;
		}
		( new AuditLog() )->record( 'campaign.draft_restored', 'campaign', $uid, $channel, $details );
		return $this->get( $uid ) ?? $campaign;
	}

	/**
	 * Build the read model from a post. Campaigns not yet saved once have no ULID and are skipped.
	 *
	 * @param WP_Post $post Campaign post.
	 */
	private function from_post( WP_Post $post ): ?Campaign {
		$uid = (string) get_post_meta( $post->ID, CampaignPostType::META_UID, true );
		if ( '' === $uid ) {
			return null;
		}
		return new Campaign(
			$uid,
			$post->ID,
			$post->post_title,
			// Campaign posts are drafts, whose GMT dates can be empty; this falls back to the local date.
			gmdate( DATE_RFC3339, (int) get_post_timestamp( $post, 'modified' ) ),
			CampaignPostType::ARCHIVED === $post->post_status,
		);
	}
}
