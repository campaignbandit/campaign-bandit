<?php
/**
 * Writes the campaign package to uploads/campaign-bandit/ whenever deployments change (decision 0009).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Package;

use CampaignBandit\Blocks\Countdown;
use CampaignBandit\Campaign\CampaignCss;
use CampaignBandit\Campaign\CopyVariables;
use CampaignBandit\Campaign\VisitLimit;
use CampaignBandit\Campaign\LanguageCopy;
use CampaignBandit\Connect\Connection;
use CampaignBandit\Connect\PackageApplier;
use CampaignBandit\Forms\AnswerCondition;
use CampaignBandit\Forms\AnswerMarkup;
use CampaignBandit\Forms\ChoiceCss;
use CampaignBandit\Forms\FormBlocks;
use CampaignBandit\Plugin;
use CampaignBandit\Publishing\DeploymentRepository;
use CampaignBandit\Publishing\KeptVersion;
use CampaignBandit\Publishing\PublishingService;
use CampaignBandit\Publishing\Version;
use CampaignBandit\Publishing\VersionRepository;
use CampaignBandit\Site\ModeStore;
use CampaignBandit\Site\SiteMode;

/**
 * Builds the manifest and content files and keeps the "is anything live" flag
 * the front end checks before enqueueing the runtime (FR-01).
 */
final class PackageWriter {

	public const DIR             = 'campaign-bandit';
	public const OPTION_HAS_LIVE = 'campaignbandit_has_live';

	/**
	 * Whether this site has ever had a campaign live (decision 0036).
	 *
	 * Sticky, where OPTION_HAS_LIVE is not, and it is what decides whether the runtime
	 * loads. A page cached while nothing was live has to carry the runtime, or it can
	 * never learn that something has been published since -- which is how a page cache
	 * froze campaigns until this existed.
	 *
	 * Cleared only when no campaigns remain at all: there is then nothing to correct.
	 */
	public const OPTION_EVER_LIVE = 'campaignbandit_ever_live';

	/**
	 * Core blocks used by live campaigns, whose styles load with the runtime.
	 */
	public const OPTION_BLOCKS   = 'campaignbandit_blocks_used';
	public const OPTION_DELIVERY = 'campaignbandit_package_delivery';
	public const OPTION_DEFAULTS = 'campaignbandit_default_excludes';

	/** This site's own visit-wide limit (BR-77), when it is not a connected site. */
	public const OPTION_VISIT_LIMIT = 'campaignbandit_visit_limit';

	public const DELIVERY_FILES = 'files';
	public const DELIVERY_REST  = 'rest';

	/**
	 * Options whose values travel in the manifest's `site` block (decision 0046).
	 *
	 * The manifest is otherwise written only when deployments change, so a setting that
	 * rides it was stale until somebody next published -- on a settled site, weeks, or
	 * never. Saving one of these rewrites the package instead.
	 *
	 * It is the whole `site` block, deliberately, rather than the one setting that was
	 * reported. BR-77's visit limit had already been fixed this way on its own; the
	 * exclusions had the same fault and nobody had looked at the other two.
	 *
	 * - The visit-wide limit (BR-77).
	 * - "Never show on" (BR-01): the list every campaign honours unless it opts out. The
	 *   stale direction is the unsafe one -- a campaign kept showing on a page the owner
	 *   had just excluded, while the settings screen, which reads the option live,
	 *   confirmed the change.
	 * - WordPress's own timezone, both halves of it. Days of the week in a schedule are
	 *   judged in the site's timezone (BR-08), and `utcOffset` is the offset at the
	 *   moment the manifest was written, so a site that changed timezone kept judging
	 *   schedules by the old one.
	 *
	 * A single save can touch two of these -- WordPress writes `timezone_string` and
	 * `gmt_offset` together -- and the package is then written twice. That is accepted:
	 * `write()` is idempotent, content files are written once and skipped thereafter, and
	 * a flag to collapse them would have to know not to swallow a publish in the same
	 * request.
	 */
	public const SITE_BLOCK_OPTIONS = array(
		self::OPTION_VISIT_LIMIT,
		self::OPTION_DEFAULTS,
		'timezone_string',
		'gmt_offset',
	);

	/**
	 * Create the writer.
	 *
	 * @param DeploymentRepository $deployments Deployments.
	 * @param VersionRepository    $versions    Versions.
	 */
	public function __construct(
		private readonly DeploymentRepository $deployments,
		private readonly VersionRepository $versions,
	) {}

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		add_action( PublishingService::CHANGED_ACTION, static fn () => Plugin::package_writer()->write() );
		foreach ( self::SITE_BLOCK_OPTIONS as $option ) {
			// Deleting one is a change too, and WordPress fires none of the other two
			// for it. `delete_option_{$option}` runs after the row has gone, so the
			// package is written from the value that now applies -- the default, for
			// the exclusions, rather than the list somebody just removed.
			foreach ( array( 'update_option_', 'add_option_', 'delete_option_' ) as $when ) {
				add_action( $when . $option, static fn () => Plugin::package_writer()->write() );
			}
		}
	}

	/**
	 * Live deployments with their versions and campaign names.
	 *
	 * @return array<int, array{deployment: \CampaignBandit\Publishing\Deployment, version: Version, name: string}>
	 */
	public function live_entries(): array {
		$entries = array();
		foreach ( $this->deployments->live( 0 ) as $deployment ) {
			$version = $this->versions->find( $deployment->version_id );
			if ( null === $version ) {
				continue;
			}
			$campaign  = Plugin::campaigns()->get( $deployment->campaign_uid );
			$entries[] = array(
				'deployment' => $deployment,
				'version'    => $version,
				'name'       => null === $campaign ? PackageApplier::name( $deployment->campaign_uid ) : $campaign->name,
			);
		}
		return $entries;
	}

	/**
	 * Live entries any visitor may load. On a staging connection, hub campaigns are
	 * left out: they show only to logged-in editors (BR-33, see editor_preview()).
	 *
	 * @return array<int, array{deployment: \CampaignBandit\Publishing\Deployment, version: Version, name: string}>
	 */
	public function public_entries(): array {
		return array_values( array_filter( $this->live_entries(), static fn ( array $entry ): bool => ! self::staging_only( $entry['version']->campaign_uid ) ) );
	}

	/**
	 * Whether a campaign shows only to logged-in editors: a hub campaign on a site
	 * connected as staging (BR-33).
	 *
	 * @param string $campaign_uid Campaign ULID.
	 */
	public static function staging_only( string $campaign_uid ): bool {
		return Connection::is_staging() && PackageApplier::is_hub_campaign( $campaign_uid );
	}

	/**
	 * On a staging connection, the hub campaigns for a logged-in editor: their manifest
	 * entries and content, sent inline with the page so they never sit in a public
	 * file. Null when there are none.
	 *
	 * @return array{deployments: array<int, array<string, mixed>>, content: array<string, string>}|null
	 */
	public function editor_preview(): ?array {
		if ( ! Connection::is_staging() ) {
			return null;
		}
		$entries = array_values( array_filter( $this->live_entries(), static fn ( array $entry ): bool => self::staging_only( $entry['version']->campaign_uid ) ) );
		if ( array() === $entries ) {
			return null;
		}
		$content = array();
		foreach ( $entries as $entry ) {
			$content[ ManifestBuilder::content_path( $entry['version'] ) ] = self::content_html( $entry['version'] );
		}
		return array(
			'deployments' => $this->manifest( $entries )['deployments'],
			'content'     => $content,
		);
	}

	/**
	 * Build the manifest for this install.
	 *
	 * @param array<int, array{deployment: \CampaignBandit\Publishing\Deployment, version: Version, name: string}>|null $entries Entries, or null to load them.
	 * @return array<string, mixed>
	 */
	public function manifest( ?array $entries = null ): array {
		$builder = new ManifestBuilder( wp_timezone(), self::default_excludes(), self::visit_limit() );
		return $builder->build( $entries ?? $this->public_entries(), (int) floor( microtime( true ) * 1000 ) );
	}

	/**
	 * The manifest a visitor's browser fetches: the file, and the REST answer where
	 * uploads can't be written. A deployment that holds an answer condition is listed
	 * apart in it, so a runtime from before conditions never sees one (decision 0075).
	 * Everything else that reads a manifest takes `manifest()`, which is one list.
	 *
	 * @param array<int, array{deployment: \CampaignBandit\Publishing\Deployment, version: Version, name: string}>|null $entries Entries, or null to load them.
	 * @return array<string, mixed>
	 */
	public function visitor_manifest( ?array $entries = null ): array {
		$entries ??= $this->public_entries();
		return ManifestBuilder::for_visitors( $this->manifest( $entries ), $this->manifest( $this->kept_entries( $entries ) )['deployments'] );
	}

	/**
	 * The versions that pages cached before this release keep, for the campaigns whose
	 * live version their runtime cannot run (decision 0079).
	 *
	 * @param array<int, array{deployment: \CampaignBandit\Publishing\Deployment, version: Version, name: string}> $entries Live entries.
	 * @return array<int, array{deployment: \CampaignBandit\Publishing\Deployment, version: Version, name: string}>
	 */
	public function kept_entries( array $entries ): array {
		$out = array();
		foreach ( $entries as $entry ) {
			$kept = KeptVersion::of( $entry['deployment'], $entry['version'], $this->versions );
			if ( null !== $kept ) {
				$out[] = array( 'version' => $kept ) + $entry;
			}
		}
		return $out;
	}

	/**
	 * Content file for one version: its blocks rendered on this site.
	 *
	 * @param Version $version Version.
	 * @return array{campaign: string, version: int, html: string}
	 */
	public static function content( Version $version ): array {
		return array(
			'campaign' => $version->campaign_uid,
			'version'  => $version->number,
			'html'     => self::content_html( $version ),
		);
	}

	/**
	 * A version's blocks rendered on this site. Content is filtered before display,
	 * because on connected sites it comes from the hub (05 §8).
	 *
	 * @param Version $version Version.
	 */
	public static function content_html( Version $version ): string {
		$markup = self::content_markup( $version );
		$css    = self::all_css( $version, $markup );
		return '' === $css ? $markup : $markup . '<style>' . $css . '</style>';
	}

	/**
	 * The block-support CSS this content needs, then the look of its Choice options when
	 * they hold an image or a description, then the campaign's own (decisions 0047, 0071).
	 *
	 * In that order, so a campaign's CSS can answer what comes before it.
	 *
	 * @param Version $version Version.
	 * @param string  $markup  Rendered content.
	 */
	private static function all_css( Version $version, string $markup ): string {
		return self::supports_css( $markup )
			. ChoiceCss::for_markup( $markup, CampaignCss::scope( $version->campaign_uid ) )
			. CampaignCss::scoped( $version->settings->get( 'css' ), $version->campaign_uid );
	}

	/**
	 * The markup alone, without the block-support CSS.
	 *
	 * Where this content is rendered into a page by PHP -- the inline slot on the front
	 * end, the version comparison in the admin -- the CSS has to be enqueued rather than
	 * printed as an element, which is what WordPress.org asks for and what
	 * `content_css()` is for. `content_html()` keeps the two together because its callers
	 * are not pages: they write the campaign package that the runtime fetches and injects
	 * itself, where there is no enqueue to join and no page to enqueue onto. Changing
	 * that shape would also change a package format that connected sites already read.
	 *
	 * A block that holds an answer condition carries its rules, and is written as hidden
	 * when they are not met as the campaign starts (BR-87, `AnswerMarkup`). That is for a
	 * visitor and for a preview. Compare with draft asks for every block, as the editor
	 * shows them, so a changed block is never missing from the comparison (S12).
	 *
	 * @param Version $version     Version.
	 * @param bool    $every_block Whether to show every block, whatever its answer condition.
	 */
	public static function content_markup( Version $version, bool $every_block = false ): string {
		$values = CopyVariables::resolve( (array) $version->settings->get( 'variables' ) );
		$blocks = self::with_site_deadline( self::with_site_text( $version ), $version );
		$words  = LanguageCopy::normalise( $version->settings->get( 'text' ) );
		$render = static fn ( string $markup ): string => FormBlocks::with_words( $words, static fn (): string => do_blocks( $markup ) );
		if ( $every_block || ! AnswerCondition::in( $blocks ) ) {
			return self::filtered( $render( $blocks ), $values );
		}
		$marked = serialize_blocks( AnswerMarkup::marked( parse_blocks( $blocks ) ) );
		// Only around this render: the page's own blocks are not a campaign's.
		add_filter( 'render_block', array( AnswerMarkup::class, 'render' ), 10, 2 );
		try {
			return self::filtered( $render( $marked ), $values );
		} finally {
			remove_filter( 'render_block', array( AnswerMarkup::class, 'render' ), 10 );
		}
	}

	/**
	 * Rendered content with its copy variables in place, then through the content policy
	 * (FR-26, decision 0028, amended Dec 11, 2026).
	 *
	 * In that order on purpose. Each value is escaped as text first, so it cannot add a
	 * tag; the policy then runs over the whole result, so a value placed in an address is
	 * checked like any other address and a `javascript:` one is removed. Substituting
	 * after the policy, as this did before, let a value carry such an address past it.
	 * On a connected site the values are that site's own: the hub writes them over the
	 * defaults when it resolves the site's settings (BR-21).
	 *
	 * @param string                $html   Rendered content.
	 * @param array<string, string> $values Variable name => value, not yet escaped.
	 */
	public static function filtered( string $html, array $values ): string {
		return wp_kses( CopyVariables::render( $html, array_map( 'esc_html', $values ) ), ContentPolicy::allowed_html() );
	}

	/**
	 * This version's block markup with a site's own end date on its countdowns (BR-78).
	 *
	 * The date is a block attribute, and content is the same everywhere, so a site's own
	 * date arrives in its settings instead and is written into the blocks here, just
	 * before they are rendered -- the same move `with_site_text()` makes for a site's own
	 * words. On the hub, and on a site that has been given no date, the markup is
	 * returned untouched and the campaign's own date stands.
	 *
	 * @param string  $markup  Block markup, already carrying any site text.
	 * @param Version $version Version.
	 */
	private static function with_site_deadline( string $markup, Version $version ): string {
		$deadline = Countdown::clean_deadline( $version->settings->get( 'countdown_deadline' ) );
		if ( '' === $deadline ) {
			return $markup;
		}
		return serialize_blocks( self::countdowns_ending( parse_blocks( $markup ), $deadline ) );
	}

	/**
	 * Every Countdown block in a tree, given one date.
	 *
	 * @param array<int, array<string, mixed>> $blocks   Parsed blocks.
	 * @param string                           $deadline The site's date.
	 * @return array<int, array<string, mixed>>
	 */
	private static function countdowns_ending( array $blocks, string $deadline ): array {
		foreach ( $blocks as $i => $block ) {
			if ( Countdown::NAME === ( $block['blockName'] ?? '' ) ) {
				$blocks[ $i ]['attrs']['deadline'] = $deadline;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$blocks[ $i ]['innerBlocks'] = self::countdowns_ending( $block['innerBlocks'], $deadline );
			}
		}
		return $blocks;
	}

	/**
	 * The block-support CSS this version's markup needs, for enqueueing.
	 *
	 * @param Version $version Version.
	 */
	public static function content_css( Version $version ): string {
		return self::all_css( $version, self::content_markup( $version ) );
	}

	/**
	 * This version's block markup with a site's own words in place of the campaign's
	 * (BR-21, decision 0029). On the hub's own install, and on a site that has set no
	 * language copy, the content is returned untouched.
	 *
	 * @param Version $version Version.
	 */
	private static function with_site_text( Version $version ): string {
		$replacements = LanguageCopy::normalise( $version->settings->get( 'text' ) );
		if ( array() === $replacements ) {
			return $version->content;
		}
		return serialize_blocks( LanguageCopy::apply( parse_blocks( $version->content ), $replacements ) );
	}

	/**
	 * The CSS WordPress generated for this content's layout and element settings
	 * (gaps, flex rows, alignment, link colours). On a normal page WordPress prints it
	 * in the page head; campaign HTML is fetched on its own, so it travels with it.
	 * Only rules for classes that appear in the content are kept.
	 *
	 * @param string $html Rendered content.
	 */
	private static function supports_css( string $html ): string {
		if ( ! class_exists( 'WP_Style_Engine_CSS_Rules_Store' ) ) {
			return '';
		}
		$css = '';
		foreach ( \WP_Style_Engine_CSS_Rules_Store::get_store( 'block-supports' )->get_all_rules() as $selector => $rule ) {
			preg_match_all( '/\.(wp-(?:container|elements)-[A-Za-z0-9_-]+)/', (string) $selector, $classes );
			foreach ( array_unique( $classes[1] ) as $class ) {
				if ( str_contains( $html, $class ) ) {
					$css .= $rule->get_css();
					break;
				}
			}
		}
		// It is generated, but it ends up inside a style element: no tags.
		return str_replace( '<', '', $css );
	}

	/**
	 * The core blocks live campaigns use. WordPress loads a core block's stylesheet only
	 * on pages whose own content uses it; campaign HTML arrives separately, so the
	 * runtime loads these with it.
	 *
	 * @param array<int, array{version: Version}> $entries Live entries.
	 * @return string[] Block names without "core/", such as "cover".
	 */
	public static function blocks_used( array $entries ): array {
		$names = array();
		foreach ( $entries as $entry ) {
			preg_match_all( '/<!-- wp:([a-z][a-z0-9-]*)(?=\s)/', $entry['version']->content, $m );
			$names = array_merge( $names, $m[1] );
		}
		$names = array_values( array_unique( $names ) );
		sort( $names );
		return $names;
	}

	/**
	 * Write manifest and content files, or fall back to REST delivery when uploads aren't writable.
	 */
	public function write(): void {
		// The runtime loads when anything is live, including staging-only campaigns for editors.
		$live = $this->live_entries();
		update_option( self::OPTION_HAS_LIVE, array() !== $live );
		if ( array() !== $live ) {
			update_option( self::OPTION_EVER_LIVE, true );
		}
		update_option( self::OPTION_BLOCKS, self::blocks_used( $live ), true );
		$entries = $this->public_entries();

		$dir = self::directory();
		if ( null === $dir || ! wp_mkdir_p( $dir . '/c' ) || ! wp_is_writable( $dir ) ) {
			update_option( self::OPTION_DELIVERY, self::DELIVERY_REST );
			return;
		}

		$keep = array();
		foreach ( array( ...$entries, ...$this->kept_entries( $entries ) ) as $entry ) {
			$relative = ManifestBuilder::content_path( $entry['version'] );
			$keep[]   = basename( $relative );
			$file     = $dir . '/' . $relative;
			// Content files never change once written; write each version once.
			if ( ! file_exists( $file ) ) {
				self::write_json( $file, self::content( $entry['version'] ) );
			}
		}

		self::write_json( $dir . '/manifest.json', $this->visitor_manifest( $entries ) );
		self::remove_unused( $dir . '/c', $keep );
		update_option( self::OPTION_DELIVERY, self::DELIVERY_FILES );
	}

	/**
	 * Write the content files that already exist again, from the code now installed.
	 *
	 * Content files are written once and never change (decision 0009), so a fix to how
	 * content is rendered would otherwise reach only versions published after it. This
	 * runs once, on the upgrade from a build that stored no version
	 * (`Lifecycle\Upgrader`), and only where the package is files: REST delivery renders
	 * on request. It replaces files in place and writes no new ones; `write()` keeps its
	 * rule. A browser that cached the old file keeps it until that cache expires, since
	 * the address does not change (decision 0028).
	 */
	public function rewrite_content(): void {
		$dir = self::directory();
		if ( null === $dir || self::DELIVERY_FILES !== get_option( self::OPTION_DELIVERY, self::DELIVERY_FILES ) ) {
			return;
		}
		foreach ( $this->public_entries() as $entry ) {
			$file = $dir . '/' . ManifestBuilder::content_path( $entry['version'] );
			if ( file_exists( $file ) ) {
				self::write_json( $file, self::content( $entry['version'] ) );
			}
		}
	}

	/**
	 * Public base URL of the package, with trailing slash.
	 */
	public static function base_url(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( set_url_scheme( $uploads['baseurl'] ) ) . self::DIR . '/';
	}

	/**
	 * The visit-wide limit this site runs under (BR-77).
	 *
	 * A connected site uses what its hub sent, which is kept with the connection and so
	 * goes when the connection does. Any other site uses its own setting.
	 */
	public static function visit_limit(): VisitLimit {
		$from_hub = SiteMode::Connected === ModeStore::current()
			? ( Connection::get()['visit_limit'] ?? null )
			: null;
		return VisitLimit::from( null !== $from_hub ? $from_hub : get_option( self::OPTION_VISIT_LIMIT, null ) );
	}

	/**
	 * Site default exclusions (BR-01): login, admin, and the shop's cart and checkout. [confirm]
	 *
	 * @return string[]
	 */
	public static function default_excludes(): array {
		$saved = get_option( self::OPTION_DEFAULTS, null );
		if ( is_array( $saved ) ) {
			return array_values( array_filter( $saved, 'is_string' ) );
		}

		$defaults = array( '/wp-login.php', '/wp-admin*' );
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout' ) as $page ) {
				$id = (int) wc_get_page_id( $page );
				if ( $id > 0 ) {
					$path = wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH );
					if ( is_string( $path ) && '' !== $path ) {
						$defaults[] = untrailingslashit( $path ) . '*';
					}
				}
			}
		}
		return $defaults;
	}

	/**
	 * Absolute package directory, or null when uploads are unavailable.
	 */
	private static function directory(): ?string {
		$uploads = wp_upload_dir( null, false );
		return empty( $uploads['error'] ) ? $uploads['basedir'] . '/' . self::DIR : null;
	}

	/**
	 * Write JSON atomically: to a temporary file, then rename over the target.
	 *
	 * @param string               $file Target file.
	 * @param array<string, mixed> $data Data.
	 */
	private static function write_json( string $file, array $data ): void {
		$tmp = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
		if ( false !== file_put_contents( $tmp, (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			rename( $tmp, $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		}
	}

	/**
	 * Delete content files no live deployment uses any more.
	 *
	 * @param string   $dir  Content directory.
	 * @param string[] $keep File names to keep.
	 */
	private static function remove_unused( string $dir, array $keep ): void {
		foreach ( (array) glob( $dir . '/*.json' ) as $file ) {
			if ( is_string( $file ) && ! in_array( basename( $file ), $keep, true ) ) {
				wp_delete_file( $file );
			}
		}
	}
}
