<?php
/**
 * The visit-wide limit on interruptive campaigns (BR-77).
 *
 * A cap on how many different interruptive campaigns one visitor may be shown on this
 * site within a window, on top of each campaign's own cap (BR-11). It belongs to the
 * site rather than to any campaign, so it lives here and travels in the package's site
 * block.
 *
 * The free plugin stores and enforces it and asks no questions about where it came
 * from: a standalone site sets it in its own settings, and a connected site receives it
 * from its hub. The controls that set it are the add-on's (decision 0037); honouring one
 * is the connector working, exactly as it runs formats it cannot author.
 *
 * WordPress-free, so the shape and its bounds are unit-tested.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

/**
 * A visit-wide limit, or the absence of one.
 */
final class VisitLimit {

	/** Most campaigns a cap may allow. Beyond this it stops being a limit. */
	public const MAX_CAMPAIGNS = 20;

	/** Longest window, in days. */
	public const MAX_DAYS = 365;

	/**
	 * A limit, or none when `$max` is zero.
	 *
	 * @param int $max  Campaigns allowed in the window; 0 means no limit.
	 * @param int $days Window in days.
	 */
	private function __construct(
		public readonly int $max,
		public readonly int $days
	) {}

	/**
	 * No limit.
	 */
	public static function none(): self {
		return new self( 0, 7 );
	}

	/**
	 * A limit from a stored or received value. Anything unusable is no limit, because a
	 * cap nobody can read should not silently block campaigns.
	 *
	 * @param mixed $raw Candidate: array, JSON string, or null.
	 */
	public static function from( $raw ): self {
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : null;
		}
		if ( ! is_array( $raw ) || true !== ( $raw['enabled'] ?? false ) ) {
			return self::none();
		}
		$max  = (int) ( $raw['max'] ?? 0 );
		$days = (int) ( $raw['days'] ?? 7 );
		if ( $max < 1 ) {
			return self::none();
		}
		return new self(
			min( $max, self::MAX_CAMPAIGNS ),
			max( 1, min( $days, self::MAX_DAYS ) )
		);
	}

	/**
	 * Whether this limits anything.
	 */
	public function applies(): bool {
		return $this->max > 0;
	}

	/**
	 * How it is stored and sent.
	 *
	 * @return array{enabled: bool, max: int, days: int}
	 */
	public function to_array(): array {
		return array(
			'enabled' => $this->applies(),
			'max'     => $this->max,
			'days'    => $this->days,
		);
	}

	/**
	 * What the package's site block carries: the limit, or null when there is none, so
	 * a runtime older than this simply ignores it and a newer one sees nothing to apply.
	 *
	 * @return array{max: int, days: int}|null
	 */
	public function for_package(): ?array {
		return $this->applies() ? array(
			'max'  => $this->max,
			'days' => $this->days,
		) : null;
	}
}
