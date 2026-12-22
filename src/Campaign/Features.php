<?php
/**
 * What this build of the plugin can run (decision 0069, BR-32).
 *
 * WordPress-free. A version can hold something an older build does not understand. The
 * version number does not say so, because it does not move between builds. So the plugin
 * says it here, a connected site reports it to its hub, and the add-on asks it about the
 * install it is on.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

/**
 * The campaign features that need a build new enough to run them.
 */
final class Features {

	/** Choice options stored as objects (BR-88). */
	public const OPTIONS = 'options';

	/** Answer conditions on blocks (BR-87). */
	public const CONDITIONS = 'conditions';

	/** Field tokens, {{field:name}} (BR-89). */
	public const TOKENS = 'tokens';

	/**
	 * Every feature, and whether this build runs it. Each is turned on in the change
	 * that makes it work, never before: a hub sends a site what the site says it runs.
	 *
	 * @return array<string, bool>
	 */
	public static function all(): array {
		return array(
			self::OPTIONS    => false,
			self::CONDITIONS => false,
			self::TOKENS     => false,
		);
	}

	/**
	 * Whether this build runs a feature. A name it does not know is one it does not run.
	 *
	 * @param string $feature One of the constants above.
	 */
	public static function runs( string $feature ): bool {
		return self::all()[ $feature ] ?? false;
	}

	/**
	 * The features that are on, as one string for the sync report: "options,tokens", or
	 * '' when there are none. One value, because the hub keeps simple values only, and at
	 * most 20 of them.
	 *
	 * @param array<string, bool>|null $features Features by name; null for this build's.
	 */
	public static function report( ?array $features = null ): string {
		return implode( ',', array_keys( array_filter( $features ?? self::all() ) ) );
	}
}
