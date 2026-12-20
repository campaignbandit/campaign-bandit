<?php
/**
 * Offers this plugin's updates from its own releases (decision 0059).
 *
 * WordPress asks `update_plugins_{host}` about every plugin whose `Update URI` names that
 * host. The host is campaignbandit.com, so no other plugin should be asked here; this still
 * answers only for this plugin's own file and leaves anything else as it was. The update file is fetched at most every twelve hours, and a failed
 * fetch is remembered for an hour so a broken network does not slow every update check.
 *
 * Registered from the main file, before boot: a site whose tables are missing stands the
 * rest of the plugin down, and still has to be able to take the release that fixes it.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Updates;

/**
 * The update filter.
 */
final class Updater {

	/**
	 * The fetched update, or a failure, kept between checks.
	 */
	public const TRANSIENT = 'campaignbandit_update_feed';

	/**
	 * Hook in.
	 */
	public static function register(): void {
		add_filter( 'update_plugins_' . ReleaseInfo::HOST, array( self::class, 'offer' ), 10, 3 );
		// Before WordPress's own plugin check on the same screen, which runs at 10.
		add_action( 'load-update-core.php', array( self::class, 'forget_on_force_check' ), 9 );
	}

	/**
	 * "Check again" on Dashboard › Updates forgets the cached update file.
	 *
	 * The answer from the release feed is kept for 12 hours, and WordPress's "Check
	 * again" does not reach that cache, so a release published since the last check
	 * stayed hidden until it expired (found Dec 15, 2026, the day free 1.0.2 shipped).
	 * WordPress checks plugins on this same screen, so forgetting the cache first makes
	 * that check fetch the feed again.
	 */
	public static function forget_on_force_check(): void {
		// The link WordPress prints carries no nonce, and this only forgets a cached answer.
		$query = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( self::forgets( $query, current_user_can( 'update_plugins' ) ) ) {
			delete_transient( self::TRANSIENT );
		}
	}

	/**
	 * Whether this request asks to check again, from someone who may update plugins.
	 *
	 * @param array<string, mixed> $query      The request's query arguments.
	 * @param bool                 $may_update Whether the person may update plugins.
	 */
	public static function forgets( array $query, bool $may_update ): bool {
		return $may_update && ! empty( $query['force-check'] );
	}

	/**
	 * What WordPress should offer for a plugin file.
	 *
	 * @param mixed                $update      What another filter answered, or false.
	 * @param array<string, mixed> $plugin_data The plugin's header.
	 * @param string               $plugin_file The plugin's file, relative to the plugins folder.
	 * @return mixed
	 */
	public static function offer( $update, $plugin_data, $plugin_file ) {
		unset( $plugin_data );
		if ( plugin_basename( CAMPAIGNBANDIT_FILE ) !== $plugin_file ) {
			return $update;
		}
		$latest = self::latest();
		return null === $latest ? $update : $latest;
	}

	/**
	 * What the update check calls itself: the plugin and its version, and no site address.
	 */
	public static function user_agent(): string {
		return 'Campaign Bandit/' . CAMPAIGNBANDIT_VERSION;
	}

	/**
	 * The latest release, as WordPress wants it, or null.
	 *
	 * @return array<string, string>|null
	 */
	private static function latest(): ?array {
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return isset( $cached['version'] ) ? $cached : null;
		}
		$response = wp_safe_remote_get(
			ReleaseInfo::feed_url(),
			array(
				'timeout'             => 10,
				'redirection'         => 3,
				'limit_response_size' => ReleaseInfo::MAX_BYTES,
				'headers'             => array( 'Accept' => 'application/json' ),
				// WordPress's own user agent ends with this site's address. The readme
				// promises the update check carries nothing about the site, so it names
				// only the plugin and its version.
				'user-agent'          => self::user_agent(),
			)
		);
		$info = 200 === wp_remote_retrieve_response_code( $response )
			? ReleaseInfo::parse( (string) wp_remote_retrieve_body( $response ), dirname( plugin_basename( CAMPAIGNBANDIT_FILE ) ) )
			: null;
		set_transient( self::TRANSIENT, $info ?? array( 'failed' => time() ), null === $info ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		return $info;
	}
}
