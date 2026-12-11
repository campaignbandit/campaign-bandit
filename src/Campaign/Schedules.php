<?php
/**
 * What a campaign's schedules add up to (BR-08).
 *
 * The runtime decides, visit by visit, whether a schedule applies right now. This
 * answers a coarser question the admin needs: is this campaign past its last schedule,
 * or still waiting for its first? A campaign whose window has closed is deployed and
 * live and cannot show to anybody, and until Dec 2, 2026 every screen said "Live" and
 * left it at that.
 *
 * WordPress-free, so the rules are unit-tested. Times are the local "Y-m-d H:i" strings
 * the settings store, which compare correctly as text.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

/**
 * The shape of a campaign's schedules.
 */
final class Schedules {

	/** Past its last schedule. */
	public const ENDED = 'ended';

	/** Before its first. */
	public const WAITING = 'waiting';

	/** Able to show now, as far as schedules are concerned. */
	public const OPEN = '';

	/**
	 * The span the schedules cover: the earliest start and the latest end.
	 *
	 * A schedule with no start begins whenever the campaign went live, and one with no
	 * end never finishes; either makes that half of the span unbounded, which is null
	 * here rather than a date somebody might read as real.
	 *
	 * @param array<int, array{start: string|null, end: string|null, days: int[]}> $schedules Schedules.
	 * @return array{start: string|null, end: string|null}
	 */
	public static function window( array $schedules ): array {
		$starts   = array();
		$ends     = array();
		$from_any = false;
		$to_ever  = false;
		foreach ( $schedules as $schedule ) {
			$from = (string) ( $schedule['start'] ?? '' );
			$to   = (string) ( $schedule['end'] ?? '' );
			if ( '' === $from ) {
				$from_any = true;
			} else {
				$starts[] = $from;
			}
			if ( '' === $to ) {
				$to_ever = true;
			} else {
				$ends[] = $to;
			}
		}
		return array(
			'start' => $from_any || array() === $starts ? null : min( $starts ),
			'end'   => $to_ever || array() === $ends ? null : max( $ends ),
		);
	}

	/**
	 * Whether the schedules can let the campaign show at all at this moment.
	 *
	 * Only the ends and starts are read, not the days of the week: a campaign that runs
	 * on Mondays is not "ended" on a Tuesday, it is simply not showing today, and a
	 * label saying otherwise would be worse than none.
	 *
	 * Blackout schedules ("hide when schedules apply") are always OPEN. A blackout that
	 * has passed means the campaign shows again, which is the opposite of a problem.
	 *
	 * @param array<int, array{start: string|null, end: string|null, days: int[]}> $schedules Schedules.
	 * @param bool                                                                 $hide      Hide when schedules apply.
	 * @param string                                                               $now       Local "Y-m-d H:i".
	 */
	public static function state( array $schedules, bool $hide, string $now ): string {
		if ( array() === $schedules || $hide ) {
			return self::OPEN;
		}
		$window = self::window( $schedules );
		if ( null !== $window['end'] && $window['end'] < $now ) {
			return self::ENDED;
		}
		if ( null !== $window['start'] && $window['start'] > $now ) {
			return self::WAITING;
		}
		return self::OPEN;
	}
}
