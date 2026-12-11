<?php
/**
 * What a campaign is doing, as opposed to what was done to it (backlog item 11).
 *
 * `Deployment::LIVE` says a version is deployed to a site and not paused. That is a
 * fact about what the hub was told to do, and it stays true when the campaign cannot
 * show to anybody -- which is how, on Dec 2, 2026, four screens described one campaign
 * four different ways and three of them said "Live" about something that had finished.
 *
 * So there are two facts and they are named separately. The deployment state is
 * untouched: publishing, rollback and the audit trail are built on it, and redefining
 * it to mean something friendlier is how a model acquires a lie. This is derived from
 * it, never stored, so it cannot drift from the deployment or go stale.
 *
 * WordPress-free, so the rules are unit-tested.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

/**
 * The state a reader should be told about.
 */
final class RunningState {

	/** Deployed, and able to show. */
	public const RUNNING = 'running';

	/** Deployed, and past its last schedule (BR-08). */
	public const ENDED = 'ended';

	/** Deployed, and its first schedule has not opened yet. */
	public const WAITING = 'waiting';

	/** Deployed and paused by somebody. */
	public const PAUSED = 'paused';

	/**
	 * A publish is scheduled but has not run.
	 *
	 * Not called "scheduled" without a qualifier anywhere a reader can see, because a
	 * campaign also has date-and-time schedules (BR-08) and the two have nothing to do
	 * with each other. `Deployment::SCHEDULED` already owns the short word.
	 */
	public const PUBLISH_SCHEDULED = 'publish_scheduled';

	/** Never published, or published and then taken off every site. */
	public const UNPUBLISHED = 'unpublished';

	/** Archived (BR-21). */
	public const ARCHIVED = 'archived';

	/**
	 * What this campaign is doing.
	 *
	 * Order matters. Archived outranks everything, because an archived campaign is not
	 * running whatever its deployments say. A live deployment then decides between
	 * running, ended and waiting. Paused outranks a scheduled publish, because somebody
	 * chose it and the schedule is only waiting to happen.
	 *
	 * @param array{live?: int, paused?: int, scheduled?: int} $counts   Deployments by state.
	 * @param string                                           $schedule What `Schedules::state()` said.
	 * @param bool                                             $archived Archived.
	 */
	public static function of( array $counts, string $schedule, bool $archived = false ): string {
		if ( $archived ) {
			return self::ARCHIVED;
		}
		if ( (int) ( $counts['live'] ?? 0 ) > 0 ) {
			if ( Schedules::ENDED === $schedule ) {
				return self::ENDED;
			}
			return Schedules::WAITING === $schedule ? self::WAITING : self::RUNNING;
		}
		if ( (int) ( $counts['paused'] ?? 0 ) > 0 ) {
			return self::PAUSED;
		}
		return (int) ( $counts['scheduled'] ?? 0 ) > 0 ? self::PUBLISH_SCHEDULED : self::UNPUBLISHED;
	}

	/**
	 * Whether a campaign in this state is one a figure called "live campaigns" should
	 * count.
	 *
	 * The counts are the reason this class exists rather than a few better labels. A
	 * screen that says "2 live campaigns" and lists one of them as finished is telling
	 * somebody two things in the same breath, and they will believe the number.
	 *
	 * @param string $state One of the constants above.
	 */
	public static function counts_as_live( string $state ): bool {
		return self::RUNNING === $state;
	}
}
