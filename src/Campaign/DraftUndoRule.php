<?php
/**
 * When an undo of a draft edit must refuse, before anything is written.
 *
 * WordPress-free so the order of the refusals can be tested on its own. The
 * sentences live with the reader that shows them.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

/**
 * The refusals for putting a draft edit back.
 */
final class DraftUndoRule {

	public const SUPERSEDED = 'campaignbandit_superseded';
	public const ALREADY    = 'campaignbandit_already_undone';
	public const ARCHIVED   = 'campaignbandit_archived';
	public const GONE       = 'campaignbandit_not_found';
	public const NOTHING    = 'campaignbandit_nothing_recorded';

	/**
	 * Why this edit cannot be undone, or null when it can.
	 *
	 * @param array<string, mixed>|null $before   The recorded name, content and settings.
	 * @param string                    $recorded Fingerprint of the draft after the edit.
	 * @param string                    $current  Fingerprint of the draft now.
	 * @param bool                      $already  Whether this entry was already undone.
	 * @param bool                      $missing  Whether the campaign is gone.
	 * @param bool                      $archived Whether the campaign is archived.
	 */
	public static function refusal( ?array $before, string $recorded, string $current, bool $already, bool $missing, bool $archived ): ?string {
		if ( $missing ) {
			return self::GONE;
		}
		if ( $archived ) {
			return self::ARCHIVED;
		}
		if ( ! is_array( $before ) || ! isset( $before['name'], $before['content'], $before['settings'] ) || ! is_string( $before['name'] ) || ! is_string( $before['content'] ) || ! is_string( $before['settings'] ) ) {
			return self::NOTHING;
		}
		if ( $already ) {
			return self::ALREADY;
		}
		if ( '' === $recorded || ! hash_equals( $recorded, $current ) ) {
			return self::SUPERSEDED;
		}
		return null;
	}
}
