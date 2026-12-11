<?php
/**
 * The audit log (S14, BR-71, decision 0054).
 *
 * Its own screen, opened by anyone who can edit campaigns. The query still
 * decides which rows appear. The slug contains `campaign-bandit` so the
 * autopilot notice, which recognises screens by that text, shows here too.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

use CampaignBandit\Campaign\CampaignPostType;
use CampaignBandit\Security\Capabilities;

/**
 * Audit log admin screen.
 */
final class AuditLogScreen {

	public const SLUG = 'campaign-bandit-audit';

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		// Just before Settings, which takes priority 20 so it stays last.
		add_action( 'admin_menu', array( self::class, 'menu' ), 19 );
		add_action( 'admin_page_access_denied', array( self::class, 'redirect_denied' ) );
	}

	/**
	 * Add the screen under Campaign Bandit.
	 */
	public static function menu(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . CampaignPostType::POST_TYPE,
			__( 'Audit log', 'campaign-bandit' ),
			__( 'Audit log', 'campaign-bandit' ),
			Capabilities::EDIT_CAMPAIGNS,
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( false !== $hook ) {
			add_action(
				'load-' . $hook,
				static fn () => AdminStyle::enqueue()
			);
		}
	}

	/**
	 * The screen URL, with any of the filters the list understands.
	 *
	 * @param array<string, string> $args Query arguments to keep, such as area or a confirmation.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg(
			array_merge(
				array(
					'post_type' => CampaignPostType::POST_TYPE,
					'page'      => self::SLUG,
				),
				// A filter, a page number or a result to report is view state.
				ViewState::args( $args )
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( Capabilities::EDIT_CAMPAIGNS ) ) {
			wp_die( esc_html__( 'You are not allowed to view the audit log.', 'campaign-bandit' ), 403 );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Audit log', 'campaign-bandit' ); ?></h1>
			<?php self::notice(); ?>
			<?php AuditLogView::render(); ?>
		</div>
		<?php
	}

	/**
	 * What an Undo, or any other return to this screen, has to say (S14).
	 */
	private static function notice(): void {
		$notice = ViewState::text( 'cbandit_message' );
		if ( '' === $notice ) {
			return;
		}
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $notice ) . '</p></div>';
	}

	/**
	 * An old Settings › Audit log address, including one already sent by email.
	 *
	 * WordPress refuses Settings before its own callback for anyone who cannot
	 * change it, so a Manager never reaches a redirect written there. This runs
	 * on that refusal and sends them to the screen they can open.
	 */
	public static function redirect_denied(): void {
		if ( ! self::is_old_url() || ! current_user_can( Capabilities::EDIT_CAMPAIGNS ) ) {
			return;
		}
		wp_safe_redirect( self::url( self::carried() ) );
		exit;
	}

	/**
	 * Whether this request is the old audit tab.
	 */
	public static function is_old_url(): bool {
		// No nonce: this recognises an address that was sent by email before the screen
		// moved. The two values are only compared with fixed strings.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- see above.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return SettingsScreen::SLUG === $page && 'audit' === $tab;
	}

	/**
	 * Filters and a confirmation to keep across the redirect.
	 *
	 * @return array<string, string>
	 */
	public static function carried(): array {
		$out = array();
		if ( '' !== ViewState::key( 'area' ) ) {
			$out['area'] = ViewState::key( 'area' );
		}
		foreach ( array( 'person', 'days', 'paged' ) as $key ) {
			if ( ViewState::has( $key ) ) {
				$out[ $key ] = (string) ViewState::int( $key );
			}
		}
		if ( '' !== ViewState::text( 'cbandit_message' ) ) {
			$out['cbandit_message'] = ViewState::text( 'cbandit_message' );
		}
		return $out;
	}
}
