<?php
/**
 * The one place a campaign's status becomes words (backlog item 11).
 *
 * Every screen used to write its own sentence from the deployment counts, which is why
 * four of them could disagree about the same campaign at the same moment and nothing
 * was obviously broken anywhere. There is one renderer now: a screen asks for the chip
 * and gets whatever the others got. A new screen is right by default, and making one
 * disagree again takes deliberate effort.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

use CampaignBandit\Campaign\RunningState;

/**
 * A campaign's status, as a tinted label with a dot (05 §4: never colour alone).
 */
final class StatusChip {

	/**
	 * The chip, ready to echo.
	 *
	 * @param string                                           $state  A RunningState constant.
	 * @param array{live?: int, paused?: int, scheduled?: int} $counts Deployments by state.
	 * @param bool                                             $hub    Whether this install is a hub.
	 */
	public static function html( string $state, array $counts = array(), bool $hub = false ): string {
		[ $label, $tone ] = self::words( $state, $counts, $hub );
		return sprintf( '<span class="cbandit-status cbandit-status--%1$s">%2$s</span>', esc_attr( $tone ), esc_html( $label ) );
	}

	/**
	 * The label and its tone.
	 *
	 * Only Running counts sites. "Live on 5 sites" is worth saying because it is the
	 * question somebody has on a hub; "Ended on 5 sites" is not, because the schedule
	 * belongs to the campaign and ended everywhere at once. Where a state does differ by
	 * site, the Sites tab is where that belongs.
	 *
	 * @param string                                           $state  A RunningState constant.
	 * @param array{live?: int, paused?: int, scheduled?: int} $counts Deployments by state.
	 * @param bool                                             $hub    Whether this install is a hub.
	 * @return array{0: string, 1: string}
	 */
	public static function words( string $state, array $counts = array(), bool $hub = false ): array {
		$live   = (int) ( $counts['live'] ?? 0 );
		$paused = (int) ( $counts['paused'] ?? 0 );

		switch ( $state ) {
			case RunningState::RUNNING:
				/* translators: %d: number of sites. */
				$label = $hub ? sprintf( _n( 'Live on %d site', 'Live on %d sites', $live, 'campaign-bandit' ), $live ) : __( 'Live', 'campaign-bandit' );
				if ( $hub && $paused > 0 ) {
					/* translators: %d: number of sites. */
					$label .= ' · ' . sprintf( __( 'paused on %d', 'campaign-bandit' ), $paused );
				}
				return array( $label, 'good' );

			case RunningState::ENDED:
				// Deployed, and its last schedule has passed. Amber rather than red: a
				// campaign that finished on time did nothing wrong.
				return array( __( 'Ended', 'campaign-bandit' ), 'attention' );

			case RunningState::WAITING:
				return array( __( 'Not started', 'campaign-bandit' ), 'neutral' );

			case RunningState::PAUSED:
				return array( $hub ? __( 'Paused', 'campaign-bandit' ) : __( 'Switched off', 'campaign-bandit' ), 'attention' );

			case RunningState::PUBLISH_SCHEDULED:
				return array( __( 'Publish scheduled', 'campaign-bandit' ), 'neutral' );

			case RunningState::ARCHIVED:
				return array( _x( 'Archived', 'campaign status', 'campaign-bandit' ), 'neutral' );

			default:
				return array( __( 'Not published', 'campaign-bandit' ), 'neutral' );
		}//end switch
	}
}
