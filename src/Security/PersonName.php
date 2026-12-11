<?php
/**
 * The name a person is shown by.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Security;

use WP_User;

/**
 * A person's display name, or their login when the display name is empty.
 *
 * WordPress refills an empty display name from the login when an account is saved
 * through its own functions, but an account can still reach us without one (an import,
 * a direct write). Then a consent page said "You are signed in as ." and audit rows were
 * stored with no name (`docs/remote-matrix.md`, J2). Used where the product owner ruled on
 * Dec 10, 2026 (`docs/open-work.md` §12, "Before J3"): the audit trail, the consent page,
 * Approved by on AI access, and the person in a connection's audit details.
 */
final class PersonName {

	/**
	 * The rule: the trimmed display name, else the login, else nothing.
	 *
	 * Nothing is returned only when both are empty, which is nobody signed in; the audit
	 * screen has its own word for that.
	 *
	 * @param string $display_name The account's display name.
	 * @param string $login        The account's login.
	 */
	public static function from( string $display_name, string $login ): string {
		$display_name = trim( $display_name );
		return '' !== $display_name ? $display_name : trim( $login );
	}

	/**
	 * The rule, for an account.
	 *
	 * @param WP_User $user The account.
	 */
	public static function of( WP_User $user ): string {
		return self::from( (string) $user->display_name, (string) $user->user_login );
	}
}
