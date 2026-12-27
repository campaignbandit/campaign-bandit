<?php
/**
 * Visitor-facing output: the runtime script and inline placements.
 *
 * Nothing is added to any page until a campaign is live (FR-01).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Frontend;

use CampaignBandit\Campaign\PageDecision;
use CampaignBandit\Package\PackageWriter;
use CampaignBandit\Connect\Connection;
use CampaignBandit\Forms\AnswerCondition;
use CampaignBandit\Settings\AnalyticsSettings;
use CampaignBandit\Settings\ConsentSettings;
use CampaignBandit\Privacy\ConsentTools;
use CampaignBandit\Plugin;
use CampaignBandit\Rest\RestController;
use CampaignBandit\Support\Ulid;

/**
 * Enqueues the runtime and renders the inline placement shortcode.
 */
final class Frontend {

	public const HANDLE = 'campaign-bandit-runtime';

	/**
	 * Style handle the campaigns' block-support CSS is attached to. Registered with no
	 * stylesheet of its own: it exists so generated CSS can be enqueued rather than
	 * printed inline.
	 */
	public const STYLE_HANDLE = 'campaign-bandit-campaign';
	public const SHORTCODE    = 'campaign_bandit';

	/**
	 * Style handle of the one rule every page with the runtime has: a block whose answer
	 * condition is not met stays out of the layout (BR-87, decision 0075).
	 */
	public const HIDDEN_HANDLE = 'campaign-bandit-hidden';

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * Whether a visitor's page carries the runtime (decisions 0036, 0045).
	 *
	 * Three reasons, and they are separate facts rather than one overloaded flag.
	 *
	 * **This site has published before.** A page cached while nothing was live carries no
	 * runtime, so publishing could not reach it and it went on showing the quiet state
	 * until the cache expired -- hours, against BR-30's sixty seconds. The runtime is what
	 * lets a stale page correct itself.
	 *
	 * **This site is connected to a hub.** Pairing, not the first publish, is when a site
	 * becomes one that campaigns are coming to, and the gap between the two is where this
	 * broke. A client site's own pages sit in its page cache from before it was paired; if
	 * the runtime only arrives with the first publish, those pages never get it, and on a
	 * host whose cache nothing purges the first campaign shows to nobody until the entry
	 * expires. Two of two xCloud sites failed exactly that on Nov 30, 2026
	 * (`docs/remote-matrix.md`). Purging was the obvious answer and would not have worked:
	 * a server-level cache listens to none of the actions a plugin can fire. Loading from
	 * pairing closes the window instead of chasing it, and costs a deferred 15 KB on a
	 * site the agency paired because campaigns are coming. 05 §3 caps that script at
	 * 15 KB compressed for a page with no eligible campaign; it does not ask for none.
	 *
	 * **A preview link** (FR-28) needs it where nothing is live yet.
	 */
	private static function wanted(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides whether to load the script; the token is checked by the REST route.
		if ( isset( $_GET[ \CampaignBandit\Preview\PreviewService::PARAM ] ) ) {
			return true;
		}
		return (bool) get_option( PackageWriter::OPTION_EVER_LIVE ) || null !== Connection::get();
	}

	/**
	 * Enqueue the runtime, deferred so it never blocks rendering (05 §3).
	 */
	public static function enqueue(): void {
		$file = CAMPAIGNBANDIT_DIR . '/build/runtime.js';
		if ( ! self::wanted() || ! file_exists( $file ) ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'build/runtime.js', CAMPAIGNBANDIT_FILE ),
			array(),
			(string) filemtime( $file ),
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.campaignBanditConfig=' . wp_json_encode( self::config() ) . ';window.campaignBanditPage=' . wp_json_encode( self::page_facts() ) . ';window.campaignBanditVisitor=' . wp_json_encode( self::visitor_facts() ) . ';',
			'before'
		);
		// In the head, before any campaign is painted. `hidden` alone loses to any
		// `display` rule, the runtime's own stylesheet arrives with the script, and on a
		// classic theme an inline campaign's CSS is printed after its markup.
		wp_register_style( self::HIDDEN_HANDLE, false, array(), CAMPAIGNBANDIT_VERSION );
		wp_enqueue_style( self::HIDDEN_HANDLE );
		wp_add_inline_style( self::HIDDEN_HANDLE, '[' . AnswerCondition::ELEMENT . '][hidden]{display:none!important}' );
		// Styles of the core blocks campaigns use (cover, columns, buttons…), which this
		// page may not load on its own.
		foreach ( (array) get_option( PackageWriter::OPTION_BLOCKS, array() ) as $name ) {
			if ( is_string( $name ) && wp_style_is( 'wp-block-' . $name, 'registered' ) ) {
				wp_enqueue_style( 'wp-block-' . $name );
			}
		}
	}

	/**
	 * Add one campaign's block-support CSS to the style queue.
	 *
	 * The handle carries no stylesheet of its own; it exists to hang inline styles on,
	 * which is the documented way to enqueue CSS a plugin generates. Several inline
	 * campaigns on one page each add their own, and WordPress concatenates them.
	 *
	 * @param string $css The CSS, or '' when the version needs none.
	 */
	public static function enqueue_campaign_css( string $css ): void {
		if ( '' === $css ) {
			return;
		}
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style( self::STYLE_HANDLE, false, array(), CAMPAIGNBANDIT_VERSION );
		}
		wp_enqueue_style( self::STYLE_HANDLE );
		wp_add_inline_style( self::STYLE_HANDLE, $css );
	}

	/**
	 * What this page is, for page rules (BR-01, decision 0011). Built from the main query,
	 * so it is the same for every visitor of this URL and safe in cached pages.
	 *
	 * @return array<string, mixed>
	 */
	public static function page_facts(): array {
		$facts = array(
			'front'         => is_front_page(),
			'postsPage'     => is_home(),
			'singular'      => is_singular(),
			'postType'      => is_singular() ? (string) get_post_type() : '',
			'terms'         => array(),
			'ancestors'     => array(),
			// Ancestor paths, so "child of" works by path across sites (decision 0021).
			'ancestorPaths' => array(),
			'archive'       => is_archive(),
			'search'        => is_search(),
			'notFound'      => is_404(),
		);

		$object = get_queried_object();
		if ( is_singular() && $object instanceof \WP_Post ) {
			foreach ( get_object_taxonomies( $object->post_type ) as $taxonomy ) {
				$terms = get_the_terms( $object, $taxonomy );
				foreach ( is_array( $terms ) ? $terms : array() as $term ) {
					$facts['terms'][] = $taxonomy . ':' . $term->slug;
				}
			}
			$facts['ancestors']     = array_map( 'intval', get_post_ancestors( $object ) );
			$facts['ancestorPaths'] = array_map( array( \CampaignBandit\Connect\StructureCollector::class, 'page_path' ), $facts['ancestors'] );
		} elseif ( $object instanceof \WP_Term ) {
			$facts['terms'][] = $object->taxonomy . ':' . $object->slug;
		}

		return $facts;
	}

	/**
	 * Who is looking, for the Visitor rule (B1 in requirements/07).
	 *
	 * Unlike `page_facts()`, this is **not** the same for every visitor, and it is kept
	 * separate for that reason rather than folded in there. It is safe in a cached page
	 * because a page cache does not serve a logged-in visitor's page to a logged-out
	 * one: WordPress sets a `wordpress_logged_in_` cookie, and every cache plugin and
	 * CDN in `docs/environment-matrix.md` bypasses the cache when it is present. A cache
	 * that did not would already be serving the admin bar and other people's nonces,
	 * which is a broken cache rather than a case to design around.
	 *
	 * Roles are the keys WordPress stores, not display names, so a rule written on a hub
	 * matches on a client site as long as the role key exists there.
	 *
	 * @return array{loggedIn: bool, roles: string[]}
	 */
	public static function visitor_facts(): array {
		$user = wp_get_current_user();
		return array(
			'loggedIn' => is_user_logged_in(),
			'roles'    => array_values( array_map( 'strval', (array) $user->roles ) ),
		);
	}

	/**
	 * Runtime configuration. The same for every visitor, so cached pages stay correct.
	 *
	 * @return array{base: string, rest: string, delivery: string, answers: string, lang: string, messages: array<string, string>}
	 */
	public static function config(): array {
		$answers = CAMPAIGNBANDIT_DIR . '/build/answers.js';
		$config  = array(
			'base'      => PackageWriter::base_url(),
			'rest'      => trailingslashit( rest_url( RestController::NAMESPACE ) ),
			'delivery'  => (string) get_option( PackageWriter::OPTION_DELIVERY, PackageWriter::DELIVERY_FILES ),
			// The second script, which the runtime loads only with a campaign that holds an
			// answer condition or a field token (decisions 0075 and 0077). Its address is built like the runtime's own,
			// so an update moves both.
			'answers'   => file_exists( $answers ) ? add_query_arg( 'ver', (string) filemtime( $answers ), plugins_url( 'build/answers.js', CAMPAIGNBANDIT_FILE ) ) : '',
			// The page's language, for a date that a field token prints (BR-89).
			'lang'      => (string) get_bloginfo( 'language' ),
			// Cookie consent (BR-48): the setting and the consent tool this site has.
			'consent'   => array(
				'mode' => ConsentSettings::mode(),
				'tool' => ConsentTools::detect(),
			),
			// Analytics events (FR-62); a staging site sends none.
			'analytics' => Connection::is_staging() ? AnalyticsSettings::OFF : AnalyticsSettings::mode(),
			'messages'  => array(
				'required'    => __( 'This field is required.', 'campaign-bandit' ),
				'email'       => __( 'Enter a valid email address.', 'campaign-bandit' ),
				'phone'       => __( 'Enter a valid phone number.', 'campaign-bandit' ),
				'date'        => __( 'Enter a valid date.', 'campaign-bandit' ),
				'date_range'  => __( 'Choose a date in the range allowed.', 'campaign-bandit' ),
				'check'       => __( 'Please check the highlighted fields.', 'campaign-bandit' ),
				'failed'      => __( 'Your details could not be sent. Please try again.', 'campaign-bandit' ),
				'sending'     => __( 'Sending…', 'campaign-bandit' ),
				/* translators: %s: campaign name. */
				'preview'     => __( 'Preview of “%s”. Only you see it, and nothing is sent or counted.', 'campaign-bandit' ),
				'previewExit' => __( 'Exit preview', 'campaign-bandit' ),
				/* translators: %s: DB-IP, as a link. */
				'dbip'        => __( 'IP geolocation by %s', 'campaign-bandit' ),
			),
		);
		// A staging site shows hub campaigns to logged-in editors only (BR-33).
		$preview = current_user_can( 'edit_posts' ) ? Plugin::package_writer()->editor_preview() : null;
		if ( null !== $preview ) {
			$config['preview'] = $preview;
		}
		return $config;
	}

	/**
	 * This request's path from the site's home, as the runtime computes it in the
	 * browser from `window.location`. A property of the URL, so it is the same for
	 * every visitor and safe to use behind a page cache (decision 0032).
	 */
	public static function current_path(): string {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) ( wp_parse_url( $uri, PHP_URL_PATH ) ?? '/' );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		// A site in a folder: rules are written against the path from home.
		if ( '' !== $home && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		return '/' . ltrim( (string) preg_replace( '#/+#', '/', $path ), '/' );
	}

	/**
	 * `[campaign_bandit id="…"]`: where an inline campaign goes (FR-22). The runtime
	 * fills it if the campaign qualifies for this visitor and hides it otherwise.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		$atts = shortcode_atts( array( 'id' => '' ), (array) $atts, self::SHORTCODE );
		$uid  = strtoupper( trim( $atts['id'] ) );
		if ( ! Ulid::is_valid( $uid ) ) {
			return '';
		}
		// Render the live version here, so the space is reserved before the runtime runs (05 §3).
		$version = Plugin::live_version( $uid );
		if ( null === $version ) {
			// An empty slot rather than nothing at all (decision 0036). A page cached
			// while this campaign was switched off still has somewhere for the runtime
			// to put it when it comes back; version 0 never matches a real one, so the
			// runtime always fetches the content rather than trusting what is there.
			return sprintf(
				'<div class="cbandit-slot" data-cbandit-campaign="%s" data-cbandit-version="0"></div>',
				esc_attr( $uid )
			);
		}
		// ...but not on a page this campaign can never show on, whoever the visitor is
		// (decision 0032). Page and path rules depend only on the URL, so the answer is
		// the same for every visitor and a cache can hold it. Without this the slot is
		// painted and then hidden a moment later, which is what a visitor sees as a
		// flash. Anything about the visitor is still decided in the browser.
		if ( PageDecision::never_here( $version->settings->get( 'condition' ), self::page_facts(), self::current_path() ) ) {
			return '';
		}
		// The block-support CSS is enqueued, not printed as an element beside the
		// markup: WordPress.org asks that a plugin's styles go through the style queue,
		// and a late enqueue still reaches the page through print_late_styles().
		self::enqueue_campaign_css( PackageWriter::content_css( $version ) );
		return sprintf(
			'<div class="cbandit-slot" data-cbandit-campaign="%s" data-cbandit-version="%d">%s</div>',
			esc_attr( $uid ),
			$version->number,
			PackageWriter::content_markup( $version )
		);
	}
}
