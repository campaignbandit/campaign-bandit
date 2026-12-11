<?php
/**
 * A fingerprint of a campaign draft's name, content and settings.
 *
 * The hash is of the stored values, not of a settings object that has been
 * normalised. A save that writes the same bytes does not look like a change,
 * and a restore can require the draft to still be the one the edit left behind.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

/**
 * Hashing the three fields a draft edit replaces.
 */
final class DraftFingerprint {

	/**
	 * Hash the stored name, content and raw settings JSON.
	 *
	 * @param string $name     Campaign name.
	 * @param string $content  Block markup.
	 * @param string $settings Raw settings JSON, as stored.
	 */
	public static function of( string $name, string $content, string $settings ): string {
		return hash(
			'sha256',
			(string) json_encode( array( $name, $content, $settings ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress-free; these three strings are already plain text.
		);
	}
}
