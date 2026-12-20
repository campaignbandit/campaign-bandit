<?php
/**
 * The Countdown block (BR-78): a fixed deadline, counted down in the site's timezone.
 *
 * The block is **registered and rendered here**, in the free plugin, because every
 * connected site renders a hub's campaign content itself: `PackageWriter` runs
 * `do_blocks()` on the markup the hub published, so a site with only the connector has
 * to know how to draw a countdown. The editor side of the block is the add-on's, and
 * this plugin ships no editor script for it (decision 0037): it renders a countdown it
 * receives, and holds no control for making one.
 *
 * The deadline is wall-clock time, resolved against the timezone of whichever site is
 * rendering: five o'clock means five o'clock where that site lives, which is how
 * schedules already behave (BR-08).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Blocks;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Server rendering for the Countdown block.
 */
final class Countdown {

	public const NAME = 'campaign-bandit/countdown';

	/** A wall-clock deadline, with the seconds optional. */
	private const DEADLINE = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/';

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
	}

	/**
	 * Register from the built metadata.
	 */
	public static function register_block(): void {
		$dir = CAMPAIGNBANDIT_DIR . '/build/blocks/countdown';
		if ( file_exists( $dir . '/block.json' ) ) {
			register_block_type( $dir, array( 'render_callback' => array( self::class, 'render' ) ) );
		}
	}

	/**
	 * A deadline as it is stored, or '' when it is not one.
	 *
	 * Wall-clock, to the minute: the timezone belongs to the site that renders it, not
	 * to the value.
	 *
	 * @param mixed $raw Candidate.
	 */
	public static function clean_deadline( $raw ): string {
		$value = is_string( $raw ) ? trim( $raw ) : '';
		return 1 === preg_match( self::DEADLINE, $value ) ? substr( str_replace( ' ', 'T', $value ), 0, 16 ) : '';
	}

	/**
	 * The deadline as a UTC timestamp, or null when it is unusable.
	 *
	 * @param string       $deadline Wall-clock deadline, `Y-m-d\TH:i`.
	 * @param DateTimeZone $zone     The rendering site's timezone.
	 */
	public static function deadline_at( string $deadline, DateTimeZone $zone ): ?int {
		$deadline = trim( $deadline );
		if ( 1 !== preg_match( self::DEADLINE, $deadline ) ) {
			return null;
		}
		try {
			$at = new DateTimeImmutable( $deadline, $zone );
		} catch ( Exception $e ) {
			return null;
		}
		return $at->getTimestamp();
	}

	/**
	 * Render the countdown.
	 *
	 * The server draws the time left as text, so the first paint is right and a visitor
	 * whose JavaScript never runs still sees how long is left rather than an empty box.
	 * The runtime takes over from there.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render( array $attributes ): string {
		$at = self::deadline_at( (string) ( $attributes['deadline'] ?? '' ), wp_timezone() );
		if ( null === $at ) {
			return '';
		}
		$left    = max( 0, $at - time() );
		$at_zero = 'end' === ( $attributes['atZero'] ?? 'hide' ) ? 'end' : 'hide';
		$label   = trim( (string) ( $attributes['label'] ?? '' ) );
		$short   = 'short' === ( $attributes['unitLabels'] ?? 'long' );
		$colon   = 'colon' === ( $attributes['separator'] ?? 'none' );
		$classes = 'cbandit-countdown'
			. ( empty( $attributes['boxed'] ) ? '' : ' cbandit-countdown--boxed' )
			. ( $short ? ' cbandit-countdown--short' : '' )
			. ( $colon ? ' cbandit-countdown--colon' : '' );

		// `data-unit` is on the part as well as on its value, so a campaign's CSS can
		// reach one unit whole: hide the days, or style the seconds, with one selector.
		$parts = array();
		foreach ( self::units( $left ) as $unit => $value ) {
			$parts[] = sprintf(
				'<span class="cbandit-countdown__part" data-unit="%1$s"><span class="cbandit-countdown__value" data-unit="%1$s">%2$s</span><span class="cbandit-countdown__unit">%3$s</span></span>',
				esc_attr( $unit ),
				esc_html( str_pad( (string) $value, 2, '0', STR_PAD_LEFT ) ),
				esc_html( self::unit_label( $unit, $short ) )
			);
		}
		// A real element between the parts, not a pseudo-element, so it can be styled
		// and so it sits on the number's line. The whole row is hidden from assistive
		// technology already; the time left is spoken from the live region.
		$parts = implode( $colon ? '<span class="cbandit-countdown__separator">:</span>' : '', $parts );

		return sprintf(
			'<div %1$s data-deadline="%2$d" data-at-zero="%3$s"%7$s>%4$s<span class="cbandit-countdown__parts" aria-hidden="true">%5$s</span><span class="cbandit-countdown__spoken cbandit-sr" role="status">%6$s</span></div>',
			get_block_wrapper_attributes( array( 'class' => $classes ) ),
			$at,
			esc_attr( $at_zero ),
			'' === $label ? '' : '<span class="cbandit-countdown__label">' . esc_html( $label ) . '</span>',
			$parts,
			esc_html( self::spoken( $left ) ),
			self::spoken_templates()
		);
	}

	/**
	 * The spoken sentences, as attributes on the element.
	 *
	 * The runtime rewrites this text as the countdown runs and has to say it in the
	 * site's language. Printing the sentences here keeps the translation on the server,
	 * where every other string in a campaign is translated, rather than adding a second
	 * route for four sentences. `%1` and `%2` stand for the two numbers.
	 */
	private static function spoken_templates(): string {
		$words = array(
			// Two forms for each sentence with a leading number, because a countdown
			// passes through one of whatever it is counting and "1 days left" is not
			// something to say to anybody. The runtime chooses on the number alone,
			// which is right for English and for every language whose singular is 1;
			// languages with more plural forms get the nearest of the two.
			//
			// Each call is written out with its own literal strings, because the tool
			// that collects strings for translators reads the code without running it.
			/* translators: 1: days left, 2: hours left. */
			'days'        => self::placeholders( _n( '%1$d day and %2$d hours left.', '%1$d days and %2$d hours left.', 2, 'campaign-bandit' ) ),
			/* translators: 1: days left, 2: hours left. */
			'days-one'    => self::placeholders( _n( '%1$d day and %2$d hours left.', '%1$d days and %2$d hours left.', 1, 'campaign-bandit' ) ),
			/* translators: 1: hours left, 2: minutes left. */
			'hours'       => self::placeholders( _n( '%1$d hour and %2$d minutes left.', '%1$d hours and %2$d minutes left.', 2, 'campaign-bandit' ) ),
			/* translators: 1: hours left, 2: minutes left. */
			'hours-one'   => self::placeholders( _n( '%1$d hour and %2$d minutes left.', '%1$d hours and %2$d minutes left.', 1, 'campaign-bandit' ) ),
			/* translators: %d: minutes left. */
			'minutes'     => self::placeholders( _n( '%d minute left.', '%d minutes left.', 2, 'campaign-bandit' ) ),
			/* translators: %d: minutes left. */
			'minutes-one' => self::placeholders( _n( '%d minute left.', '%d minutes left.', 1, 'campaign-bandit' ) ),
			'soon'        => __( 'Less than a minute left.', 'campaign-bandit' ),
			'ended'       => __( 'This offer has ended.', 'campaign-bandit' ),
		);
		$out   = '';
		foreach ( $words as $key => $text ) {
			$out .= sprintf( ' data-words-%1$s="%2$s"', esc_attr( $key ), esc_attr( $text ) );
		}
		return $out;
	}

	/**
	 * A translated sentence with its number slots left open for the runtime.
	 *
	 * `sprintf` would read `%1$d` as "put an integer here" and turn the placeholder
	 * into a nought, which is what it did until somebody looked at the markup. These
	 * are templates, not sentences: the numbers go in later, in the browser.
	 *
	 * @param string $template A translated sentence using `%1$d`, `%2$d` or `%d`.
	 */
	private static function placeholders( string $template ): string {
		return str_replace(
			array( '%1$d', '%2$d', '%d' ),
			array( '%1', '%2', '%1' ),
			$template
		);
	}

	/**
	 * Days, hours, minutes and seconds left.
	 *
	 * @param int $seconds Seconds left.
	 * @return array<string, int>
	 */
	public static function units( int $seconds ): array {
		$seconds = max( 0, $seconds );
		return array(
			'days'    => intdiv( $seconds, DAY_IN_SECONDS ),
			'hours'   => intdiv( $seconds % DAY_IN_SECONDS, HOUR_IN_SECONDS ),
			'minutes' => intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ),
			'seconds' => $seconds % MINUTE_IN_SECONDS,
		);
	}

	/**
	 * One unit's label: the word, or its short form (BR-78). Both are the site's own
	 * translation, since the site that renders the countdown is the one whose language
	 * the visitor reads. Capitals are left to the campaign's CSS.
	 *
	 * @param string $unit  days, hours, minutes or seconds.
	 * @param bool   $short The short form: days, hrs, min, sec.
	 */
	public static function unit_label( string $unit, bool $short = false ): string {
		if ( $short ) {
			return match ( $unit ) {
				'days'    => _x( 'days', 'countdown unit, short', 'campaign-bandit' ),
				'hours'   => _x( 'hrs', 'countdown unit, short', 'campaign-bandit' ),
				'minutes' => _x( 'min', 'countdown unit, short', 'campaign-bandit' ),
				default   => _x( 'sec', 'countdown unit, short', 'campaign-bandit' ),
			};
		}
		return match ( $unit ) {
			'days'    => __( 'days', 'campaign-bandit' ),
			'hours'   => __( 'hours', 'campaign-bandit' ),
			'minutes' => __( 'minutes', 'campaign-bandit' ),
			default   => __( 'seconds', 'campaign-bandit' ),
		};
	}

	/**
	 * What a screen reader hears: the time left in words, coarse enough that it is not
	 * announced again every second (05 §6). The digits beside it are hidden from
	 * assistive technology, so the two never read out together.
	 *
	 * @param int $seconds Seconds left.
	 */
	public static function spoken( int $seconds ): string {
		if ( $seconds <= 0 ) {
			return __( 'This offer has ended.', 'campaign-bandit' );
		}
		$units = self::units( $seconds );
		if ( $units['days'] > 0 ) {
			/* translators: 1: whole days left, 2: hours left after those days. */
			return sprintf( _n( '%1$d day and %2$d hours left.', '%1$d days and %2$d hours left.', $units['days'], 'campaign-bandit' ), $units['days'], $units['hours'] );
		}
		if ( $units['hours'] > 0 ) {
			/* translators: 1: whole hours left, 2: minutes left after those hours. */
			return sprintf( _n( '%1$d hour and %2$d minutes left.', '%1$d hours and %2$d minutes left.', $units['hours'], 'campaign-bandit' ), $units['hours'], $units['minutes'] );
		}
		if ( $units['minutes'] > 0 ) {
			/* translators: %d: minutes left. */
			return sprintf( _n( '%d minute left.', '%d minutes left.', $units['minutes'], 'campaign-bandit' ), $units['minutes'] );
		}
		return __( 'Less than a minute left.', 'campaign-bandit' );
	}
}
