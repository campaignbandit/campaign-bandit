<?php
/**
 * Builds the campaign manifest the visitor runtime reads (decision 0009).
 *
 * WordPress-free: given deployments, their versions and the site's timezone, it
 * produces the JSON-ready array. Only rules go in; never content, destinations or secrets.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Package;

use CampaignBandit\Campaign\CampaignSettings;
use CampaignBandit\Campaign\CampaignStyles;
use CampaignBandit\Campaign\CopyVariables;
use CampaignBandit\Campaign\VisitLimit;
use CampaignBandit\Forms\AnswerCondition;
use CampaignBandit\Forms\FieldToken;
use CampaignBandit\Publishing\Deployment;
use CampaignBandit\Publishing\Version;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Manifest shape is shared with `js/runtime`: keep both in step.
 */
final class ManifestBuilder {

	public const FORMAT_VERSION = 1;

	/**
	 * On a deployment: its campaign needs the second script, `build/answers.js`, because
	 * it holds an answer condition (BR-87, decision 0075) or a field token (BR-89, decision
	 * 0077). Left out otherwise.
	 */
	public const NEEDS_ANSWERS = 'answers';

	/**
	 * In the manifest a visitor's browser fetches: the deployments that need the second
	 * script, listed apart. A runtime from before release 2 reads `deployments`
	 * only, so it never opens a campaign it would show wrongly.
	 */
	public const APART = 'answerDeployments';

	/**
	 * On an entry in `deployments` that is there only for a runtime from before release 2,
	 * on a page cached with it: the version such a page keeps, or an entry that is never
	 * eligible (decision 0079). The runtime of today leaves these out.
	 */
	public const KEPT = 'kept';

	/**
	 * Create the builder.
	 *
	 * @param DateTimeZone $site_timezone   Site timezone, for schedules (FR-30).
	 * @param string[]     $default_exclude Site default exclusions (BR-01).
	 * @param VisitLimit   $visit_limit     Visit-wide limit on interruptive campaigns (BR-77).
	 */
	public function __construct(
		private readonly DateTimeZone $site_timezone,
		private readonly array $default_exclude,
		private readonly VisitLimit $visit_limit,
	) {}

	/**
	 * Build the manifest.
	 *
	 * @param array<int, array{deployment: Deployment, version: Version, name: string}> $entries Live deployments with their versions.
	 * @param int                                                                       $now_ms  Generation time (ms).
	 * @return array<string, mixed>
	 */
	public function build( array $entries, int $now_ms ): array {
		$deployments = array();
		foreach ( $entries as $entry ) {
			if ( Deployment::LIVE !== $entry['deployment']->state ) {
				continue;
			}
			$deployments[] = $this->entry( $entry['deployment'], $entry['version'], $entry['name'] );
		}

		return array(
			'format'      => self::FORMAT_VERSION,
			'generatedAt' => $now_ms,
			'site'        => array(
				'defaultExclude' => array_values( $this->default_exclude ),
				// Days of the week are judged in the site's timezone (BR-08): an IANA name
				// when the site has one, and the current offset as a fallback.
				'timezone'       => $this->site_timezone->getName(),
				'utcOffset'      => intdiv( $this->site_timezone->getOffset( new DateTimeImmutable( '@' . intdiv( $now_ms, 1000 ) ) ), 60 ),
				// The visit-wide limit (BR-77), or null when the site has none.
				'visitLimit'     => $this->visit_limit->for_package(),
			),
			'deployments' => $deployments,
		);
	}

	/**
	 * A manifest as a visitor's browser gets it: the deployments that need the second
	 * script are moved to a list of their own, which is left out when it is empty. The
	 * runtime reads both lists; Explain, a preview and the staging editor's preview take
	 * the manifest as `build()` gives it, one list, with the mark on each deployment.
	 *
	 * A runtime from before release 2 stops when `deployments` is empty, before it attaches
	 * to a form that a cached page still shows. So the versions such pages keep are listed
	 * there, marked `kept`. With none to list, one entry that is never eligible stands in:
	 * that runtime then hides the old campaign instead of leaving a form that cannot send
	 * (decision 0079).
	 *
	 * @param array<string, mixed>             $manifest Manifest from build().
	 * @param array<int, array<string, mixed>> $kept     Entries from build() for the versions cached pages keep.
	 * @return array<string, mixed>
	 */
	public static function for_visitors( array $manifest, array $kept = array() ): array {
		$apart = array();
		$rest  = array();
		foreach ( is_array( $manifest['deployments'] ?? null ) ? $manifest['deployments'] : array() as $deployment ) {
			if ( true === ( $deployment[ self::NEEDS_ANSWERS ] ?? false ) ) {
				$apart[] = $deployment;
			} else {
				$rest[] = $deployment;
			}
		}
		foreach ( $kept as $entry ) {
			$rest[] = array( self::KEPT => true ) + $entry;
		}
		if ( array() === $rest && array() !== $apart ) {
			$stand_in = array(
				self::KEPT  => true,
				'state'     => Deployment::PAUSED,
				// So that it costs no request for the visitor's country.
				'condition' => null,
			) + $apart[0];
			unset( $stand_in[ self::NEEDS_ANSWERS ] );
			$rest[] = $stand_in;
		}
		$manifest['deployments'] = $rest;
		if ( array() !== $apart ) {
			$manifest[ self::APART ] = $apart;
		}
		return $manifest;
	}

	/**
	 * Path of a version's content file, relative to the package folder.
	 *
	 * @param Version $version Version.
	 */
	public static function content_path( Version $version ): string {
		return 'c/' . strtolower( $version->campaign_uid ) . '-v' . $version->number . '.json';
	}

	/**
	 * One manifest entry.
	 *
	 * @param Deployment $deployment Deployment.
	 * @param Version    $version    Its version.
	 * @param string     $name       Campaign name (for explanations: "Outranked by <name>").
	 * @return array<string, mixed>
	 */
	private function entry( Deployment $deployment, Version $version, string $name ): array {
		$s     = $version->settings->to_array();
		$rules = $s['rules'];

		return ( self::needs_answers( $version->content, $s ) ? array( self::NEEDS_ANSWERS => true ) : array() ) + array(
			'campaign'                => $version->campaign_uid,
			'name'                    => $name,
			'version'                 => $version->number,
			'deployment'              => $deployment->id,
			'state'                   => $deployment->state,
			'format'                  => $s['format'],
			'corner'                  => $s['corner'],
			'barPosition'             => $s['bar_position'],
			'width'                   => $s['appearance']['width'],
			'backdrop'                => CampaignSettings::backdrop_css( $s['appearance'] ),
			'edge'                    => $s['appearance']['edge'],
			'position'                => $s['appearance']['position'],
			'animation'               => $s['appearance']['animation'],
			'scrollLock'              => $s['appearance']['scroll_lock'],
			'barOffset'               => $s['appearance']['bar_offset'],
			// Campaign styles (FR-27): CSS variables, or null to inherit the theme.
			'styles'                  => CampaignStyles::variables( $s['styles'] ),
			// A site's brand colour (BR-21, decision 0029): buttons and links, with or
			// without campaign styles. '' when the site sets none.
			'brand'                   => CampaignStyles::color( $s['brand'] ?? '' ),
			'backdropClose'           => $s['backdrop_close'],
			'goal'                    => $s['goal'],
			'offer'                   => $s['offer'],
			// A site's own number for Call and Text us buttons (BR-21); '' keeps the buttons'.
			'phone'                   => $s['phone'],
			'priority'                => $s['priority'],
			'publishedAt'             => self::utc_ms( $deployment->published_at ),
			'triggers'                => array(
				'click'         => $s['triggers']['click'],
				'delaySeconds'  => $s['triggers']['delay_seconds'],
				'scrollPercent' => $s['triggers']['scroll_percent'],
				'exitIntent'    => $s['triggers']['exit_intent'],
				'hover'         => $s['triggers']['hover'],
				'customEvent'   => $s['triggers']['custom_event'],
			),
			'rules'                   => array(
				'defaultExcludes'     => $rules['default_excludes'],
				'hideDuringSchedules' => $rules['hide_during_schedules'],
				'schedules'           => array_map(
					fn ( array $schedule ): array => array(
						'start' => $this->local_ms( $schedule['start'] ),
						'end'   => $this->local_ms( $schedule['end'] ),
						'days'  => $schedule['days'],
					),
					$rules['schedules']
				),
			),
			'condition'               => $s['condition'],
			'frequency'               => $s['frequency'],
			'dismissDays'             => $s['dismiss_days'],
			'suppressAfterConversion' => $s['suppress_after_conversion'],
			'hideAfterSameOffer'      => $s['hide_after_same_offer'],
			'showsResetAt'            => self::utc_ms( $deployment->shows_reset_at ),
			'content'                 => self::content_path( $version ),
		);
	}

	/**
	 * Whether a version needs the second script on this site. For a token it reads what
	 * this site shows: the content and the site's own words, with this site's copy-variable
	 * values in place. The checks before a publish read the campaign's own values instead,
	 * so on a connected site this can find a token that no check has seen (decision 0077).
	 *
	 * @param string               $content  Block markup, as the version stores it.
	 * @param array<string, mixed> $settings The version's settings on this site.
	 */
	public static function needs_answers( string $content, array $settings ): bool {
		if ( AnswerCondition::in( $content ) ) {
			return true;
		}
		$words = array_filter( (array) ( $settings['text'] ?? array() ), 'is_string' );
		return FieldToken::in( CopyVariables::render( implode( "\n", array( $content, ...array_values( $words ) ) ), CopyVariables::resolve( (array) ( $settings['variables'] ?? array() ) ) ) );
	}

	/**
	 * A site-local "Y-m-d H:i" as UTC milliseconds.
	 *
	 * @param string|null $local Local date and time.
	 */
	private function local_ms( ?string $local ): ?int {
		if ( null === $local ) {
			return null;
		}
		try {
			return ( new DateTimeImmutable( $local, $this->site_timezone ) )->getTimestamp() * 1000;
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * A UTC "Y-m-d H:i:s" as milliseconds.
	 *
	 * @param string|null $utc UTC date and time.
	 */
	private static function utc_ms( ?string $utc ): ?int {
		if ( null === $utc || '' === $utc ) {
			return null;
		}
		try {
			return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->getTimestamp() * 1000;
		} catch ( Exception $e ) {
			return null;
		}
	}
}
