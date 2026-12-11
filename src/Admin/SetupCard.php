<?php
/**
 * Campaign settings on Campaign detail (S12, the spec's Setup card): triggers, display
 * conditions, date and time, frequency and destinations as plain sentences. Changes are
 * made in the editor (the Edit campaign button). The sentences follow the editor's
 * summary (js/editor/summary.js).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

use CampaignBandit\Campaign\Schedules;

use CampaignBandit\Site\ModeStore;
use CampaignBandit\Site\SiteMode;
use CampaignBandit\Campaign\Campaign;
use CampaignBandit\Campaign\CampaignSettings;

/**
 * Setup card.
 */
final class SetupCard {

	/**
	 * Render the card.
	 *
	 * @param Campaign         $campaign Campaign.
	 * @param CampaignSettings $settings The draft's settings.
	 */
	public static function render( Campaign $campaign, CampaignSettings $settings ): void {
		$s = $settings->to_array();
		// This card reports what the campaign is set to, and nothing else
		// (decision 0037).
		/**
		 * Filters sentences under the Display conditions row. On a hub, the add-on names
		 * the sites that run a site definition of a saved condition in place of its
		 * shared rules (decision 0053).
		 *
		 * @param string[]             $notes     Sentences as HTML; links (a href) are kept, other markup is not.
		 * @param string               $uid       Campaign ULID.
		 * @param array<string, mixed> $condition The condition this card describes.
		 */
		$notes = (array) apply_filters( 'campaignbandit_condition_notes', array(), $campaign->uid, (array) ( $s['condition'] ?? array() ) );
		$rows  = array(
			array( __( 'Triggers', 'campaign-bandit' ), self::triggers( $s ), array() ),
			array( __( 'Display conditions', 'campaign-bandit' ), self::conditions( $s ), $notes ),
			array( __( 'Date & time', 'campaign-bandit' ), self::schedule( $s ), array() ),
			array( __( 'Frequency', 'campaign-bandit' ), self::frequency( $s ), array() ),
			array( __( 'Destinations', 'campaign-bandit' ), self::destinations( $s ), array() ),
		);
		?>
		<aside class="cbandit-card cbandit-setup" aria-labelledby="cbandit-setup-title">
			<h2 id="cbandit-setup-title"><?php esc_html_e( 'Campaign settings', 'campaign-bandit' ); ?></h2>
			<?php foreach ( $rows as [ $title, $text, $more ] ) : ?>
				<div class="cbandit-setup__row">
					<div class="cbandit-setup__head">
						<span class="cbandit-setup__title"><?php echo esc_html( $title ); ?></span>
					</div>
					<p><?php echo esc_html( $text ); ?></p>
					<?php foreach ( $more as $note ) : ?>
						<p class="cbandit-muted"><?php echo wp_kses( (string) $note, array( 'a' => array( 'href' => true ) ) ); ?></p>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
			<?php if ( SiteMode::Hub === ModeStore::current() ) : ?>
				<p class="cbandit-muted cbandit-setup__note"><?php esc_html_e( 'Each site can override trigger timing, page and URL rules, priority and destinations in its site settings.', 'campaign-bandit' ); ?></p>
			<?php endif; ?>
		</aside>
		<?php
	}

	/**
	 * How it opens.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	public static function triggers( array $s ): string {
		if ( 'inline' === $s['format'] ) {
			return __( 'Shows where it is placed, with the block or shortcode.', 'campaign-bandit' );
		}
		$t     = $s['triggers'];
		$parts = array();
		if ( null !== $t['delay_seconds'] ) {
			/* translators: %d: seconds. */
			$parts[] = sprintf( _n( 'after %d second', 'after %d seconds', (int) $t['delay_seconds'], 'campaign-bandit' ), (int) $t['delay_seconds'] );
		}
		if ( $t['click'] ) {
			$parts[] = __( 'on click', 'campaign-bandit' );
		}
		if ( null !== $t['scroll_percent'] ) {
			/* translators: %d: percent of the page. */
			$parts[] = sprintf( __( 'at %d%% scrolled', 'campaign-bandit' ), (int) $t['scroll_percent'] );
		}
		if ( $t['exit_intent'] ) {
			$parts[] = __( 'on exit intent', 'campaign-bandit' );
		}
		if ( $t['hover'] ) {
			$parts[] = __( 'on hover', 'campaign-bandit' );
		}
		if ( '' !== $t['custom_event'] ) {
			/* translators: %s: event name. */
			$parts[] = sprintf( __( 'on the “%s” event', 'campaign-bandit' ), $t['custom_event'] );
		}
		return array() === $parts
			? __( 'No trigger yet: choose one in the editor.', 'campaign-bandit' )
			: ucfirst( implode( ' ' . __( 'or', 'campaign-bandit' ) . ' ', $parts ) );
	}

	/**
	 * Who sees it, where.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	public static function conditions( array $s ): string {
		$count = 0;
		foreach ( (array) ( $s['condition']['groups'] ?? array() ) as $group ) {
			$count += count( array_filter( (array) ( $group['rules'] ?? array() ), static fn ( $rule ): bool => ! empty( $rule['type'] ) ) );
		}
		if ( 0 === $count ) {
			return __( 'Everyone, on every page.', 'campaign-bandit' );
		}
		/* translators: %d: number of rules. */
		$phrase = sprintf( _n( 'Visitors matching %d rule.', 'Visitors matching %d rules.', $count, 'campaign-bandit' ), $count );
		/* translators: %s: "visitors matching 2 rules". */
		return ! empty( $s['condition']['invert'] ) ? sprintf( __( 'Everyone except %s', 'campaign-bandit' ), lcfirst( $phrase ) ) : $phrase;
	}

	/**
	 * When.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	public static function schedule( array $s ): string {
		$schedules = (array) $s['rules']['schedules'];
		$count     = count( $schedules );
		if ( 0 === $count ) {
			return __( 'Any time.', 'campaign-bandit' );
		}
		$hide   = (bool) $s['rules']['hide_during_schedules'];
		$window = Schedules::window( $schedules );
		$said   = 1 === $count
			? self::span( $window['start'], $window['end'], $hide )
			: (
				$hide
					/* translators: %d: number of schedules. */
					? sprintf( _n( 'Any time except during %d schedule.', 'Any time except during %d schedules.', $count, 'campaign-bandit' ), $count )
					/* translators: %d: number of schedules. */
					: sprintf( _n( 'During %d schedule.', 'During %d schedules.', $count, 'campaign-bandit' ), $count )
			);

		// A window that has closed is the reason a live campaign shows to nobody, so it
		// is said here rather than left to be worked out from the dates.
		$state = Schedules::state( $schedules, $hide, wp_date( 'Y-m-d H:i' ) );
		if ( Schedules::ENDED === $state ) {
			/* translators: %s: when the campaign was scheduled for. */
			return sprintf( __( '%s This has passed, so it shows to nobody.', 'campaign-bandit' ), $said );
		}
		if ( Schedules::WAITING === $state ) {
			/* translators: %s: when the campaign is scheduled for. */
			return sprintf( __( '%s Not started yet.', 'campaign-bandit' ), $said );
		}
		return $said;
	}

	/**
	 * One schedule as a sentence: "From 20 Nov", "Until 1 Dec", or both.
	 *
	 * @param string|null $start Local "Y-m-d H:i", or null for "whenever it went live".
	 * @param string|null $end   Local "Y-m-d H:i", or null for "forever".
	 * @param bool        $hide  Whether the schedule is a blackout.
	 */
	private static function span( ?string $start, ?string $end, bool $hide ): string {
		$when = static function ( ?string $local ): string {
			if ( null === $local ) {
				return '';
			}
			$at = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $local, wp_timezone() );
			return false === $at ? $local : wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at->getTimestamp() );
		};
		$from = $when( $start );
		$to   = $when( $end );

		if ( '' !== $from && '' !== $to ) {
			$said = $hide
				/* translators: 1: a date and time, 2: a date and time. */
				? sprintf( __( 'Any time except %1$s to %2$s.', 'campaign-bandit' ), $from, $to )
				/* translators: 1: a date and time, 2: a date and time. */
				: sprintf( __( '%1$s to %2$s.', 'campaign-bandit' ), $from, $to );
			return $said;
		}
		if ( '' !== $to ) {
			return $hide
				/* translators: %s: a date and time. */
				? sprintf( __( 'Any time except until %s.', 'campaign-bandit' ), $to )
				/* translators: %s: a date and time. */
				: sprintf( __( 'Until %s.', 'campaign-bandit' ), $to );
		}
		if ( '' !== $from ) {
			return $hide
				/* translators: %s: a date and time. */
				? sprintf( __( 'Any time except from %s.', 'campaign-bandit' ), $from )
				/* translators: %s: a date and time. */
				: sprintf( __( 'From %s.', 'campaign-bandit' ), $from );
		}
		// A schedule with neither end limits only the days of the week.
		return $hide ? __( 'Any time except on chosen days.', 'campaign-bandit' ) : __( 'On chosen days.', 'campaign-bandit' );
	}

	/**
	 * How often.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	public static function frequency( array $s ): string {
		$f = $s['frequency'];
		if ( 'every_view' === $f['type'] ) {
			return __( 'On every page view.', 'campaign-bandit' );
		}
		if ( 'once_per_visit' === $f['type'] ) {
			return __( 'At most once per visit.', 'campaign-bandit' );
		}
		$days = (int) $f['days'];
		return 1 === $days
			? __( 'At most once a day.', 'campaign-bandit' )
			/* translators: %d: number of days. */
			: sprintf( _n( 'At most once every %d day.', 'At most once every %d days.', $days, 'campaign-bandit' ), $days );
	}

	/**
	 * Where leads go.
	 *
	 * @param array<string, mixed> $s Settings.
	 */
	public static function destinations( array $s ): string {
		/**
		 * Filters the destination names for a campaign's destinations (the add-on knows them).
		 *
		 * @param string[] $names Names.
		 * @param string[] $uids  Destination ULIDs.
		 */
		$names = (array) apply_filters( 'campaignbandit_destination_names', array(), (array) $s['destinations'] );
		return array() === $names
			? __( 'Stored on this site.', 'campaign-bandit' )
			/* translators: %s: destination names. */
			: sprintf( __( 'Stored on this site, then sent to %s.', 'campaign-bandit' ), implode( ', ', $names ) );
	}
}
