<?php
/**
 * What the separate add-on adds (S8 sidebar, S10). Not shown on a hub, nor on a client
 * site connected to one, where the agency runs Campaign Bandit. Information only:
 * nothing depends on it, and it never interrupts (05 §9).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

use CampaignBandit\Site\ModeStore;
use CampaignBandit\Site\SiteMode;
use CampaignBandit\Connect\Connection;

/**
 * The upgrade panel.
 */
final class UpgradePanel {

	/**
	 * Whether there is a panel to show here.
	 *
	 * A site that is a hub, or connected to one, is already being run from somewhere:
	 * it is not the place to read about a separate plugin.
	 */
	public static function shown(): bool {
		return SiteMode::Hub !== ModeStore::current() && null === Connection::get();
	}

	/**
	 * Show it, when there is something to say.
	 *
	 * This plugin says one thing here: what the separate add-on adds. It is the same
	 * list on every site, because nothing in this plugin knows more than that
	 * (decision 0037). The add-on filters it once it is installed.
	 */
	public static function render(): void {
		if ( ! self::shown() ) {
			return;
		}

		$panel = array(
			'title' => __( 'Campaign Bandit Pro adds', 'campaign-bandit' ),
			'items' => array(
				__( 'Webhook destinations with retries and a delivery log: send leads to your CRM, Zapier or Make', 'campaign-bandit' ),
				__( 'Slide-ins and sticky bars', 'campaign-bandit' ),
				__( 'Scroll, exit intent, hover and custom event triggers', 'campaign-bandit' ),
				__( 'Schedules, URL parameters, country and rule sets', 'campaign-bandit' ),
				__( 'Frequency, priority and suppression settings', 'campaign-bandit' ),
			),
		);

		/**
		 * Filters what this panel says, or null to show nothing at all.
		 *
		 * @param array{title: string, items: string[]}|null $panel The panel.
		 */
		$panel = apply_filters( 'campaignbandit_upgrade_panel', $panel );
		if ( ! is_array( $panel ) || array() === ( $panel['items'] ?? array() ) ) {
			return;
		}

		/**
		 * Filters the "See plans" link. Empty hides the link.
		 *
		 * @param string $url Plans page URL.
		 */
		$url = (string) apply_filters( 'campaignbandit_upgrade_url', '' );
		?>
		<section class="cbandit-card cbandit-upgrade" aria-labelledby="cbandit-upgrade-title">
			<h2 id="cbandit-upgrade-title"><?php echo esc_html( (string) $panel['title'] ); ?></h2>
			<ul>
				<?php foreach ( (array) $panel['items'] as $item ) : ?>
					<li><?php echo esc_html( (string) $item ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( '' !== $url ) : ?>
				<p><a class="button" href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'See plans', 'campaign-bandit' ); ?></a></p>
			<?php endif; ?>
		</section>
		<?php
	}
}
