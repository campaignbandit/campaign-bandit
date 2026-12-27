<?php
/**
 * The Leads screen (S6, FR-54): list, detail panel, CSV export and delete.
 *
 * Standalone and Free sites show the list and detail; the delivery log comes with
 * webhook delivery (M2). A lead's display explanation shows when it has one (FR-50).
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

use CampaignBandit\Audit\AuditLog;
use CampaignBandit\Campaign\CampaignPostType;
use CampaignBandit\Leads\Consents;
use CampaignBandit\Leads\LeadCsv;
use CampaignBandit\Leads\LeadFilter;
use CampaignBandit\Leads\LeadManager;
use CampaignBandit\Leads\LeadSource;
use CampaignBandit\Plugin;
use CampaignBandit\Security\Capabilities;
use CampaignBandit\Settings\DataSettings;
use CampaignBandit\Support\Ulid;

/**
 * Leads admin screen.
 */
final class LeadsScreen {

	public const SLUG = 'campaign-bandit-leads';

	private const EXPORT_ACTION = 'campaignbandit_export_leads';
	private const DELETE_ACTION = 'campaignbandit_delete_lead';

	/**
	 * Whose leads these are, when they are one client's.
	 *
	 * The dropdown below says which client is chosen, and a dropdown is a control rather
	 * than an answer: arriving here from a client's page, the list looked like every
	 * lead on the hub. This says what is being shown, and offers the two ways out --
	 * back to the client, or widen to all of them.
	 *
	 * @param LeadFilter $filter The list filter.
	 */
	private static function render_scope( LeadFilter $filter ): void {
		if ( null === $filter->client ) {
			return;
		}
		$name = self::clients()[ $filter->client ] ?? '';
		if ( '' === $name ) {
			return;
		}
		/**
		 * Filters the link back to a client's own page (S6, hub). The add-on answers
		 * with its Clients screen; a site that is not a hub has no such page.
		 *
		 * @param string $url    URL, or '' for none.
		 * @param int    $client Client (workspace) ID.
		 */
		$back  = (string) apply_filters( 'campaignbandit_lead_client_link', '', $filter->client );
		$every = $filter->to_query_args();
		unset( $every['client'] );
		$all = self::url( $every );
		?>
		<p class="cbandit-leads-scope">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: a client's name. */
					__( 'Showing leads from the sites of %s.', 'campaign-bandit' ),
					$name
				)
			);
			?>
			<?php if ( '' !== $back ) : ?>
				<a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Open this client', 'campaign-bandit' ); ?></a>
			<?php endif; ?>
			<a href="<?php echo esc_url( $all ); ?>"><?php esc_html_e( 'Show every client', 'campaign-bandit' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( self::class, 'handle_export' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( self::class, 'handle_delete' ) );
	}

	/**
	 * Add Leads under the Campaign Bandit menu.
	 */
	public static function menu(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . CampaignPostType::POST_TYPE,
			__( 'Leads', 'campaign-bandit' ),
			__( 'Leads', 'campaign-bandit' ),
			Capabilities::VIEW_LEADS,
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( false === $hook ) {
			return;
		}
		add_action( 'load-' . $hook, array( self::class, 'load' ) );
	}

	/**
	 * Before output: screen options, bulk delete, styles.
	 */
	public static function load(): void {
		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Leads per page', 'campaign-bandit' ),
				'default' => 20,
				'option'  => 'campaignbandit_leads_per_page',
			)
		);
		add_filter( 'set_screen_option_campaignbandit_leads_per_page', static fn ( $keep, $option, $value ) => min( 200, max( 1, (int) $value ) ), 10, 3 );

		self::handle_bulk();

		AdminStyle::enqueue();
	}

	/**
	 * The screen URL with query values.
	 *
	 * @param array<string, string> $args Query values.
	 */
	public static function url( array $args = array() ): string {
		// A filter is view state and carries its nonce. The open lead alone does not:
		// that is what an email links to (see ViewState).
		if ( array() !== array_diff_key( $args, array( 'lead' => '' ) ) ) {
			$args = ViewState::args( $args );
		}
		return add_query_arg(
			array_merge(
				array(
					'post_type' => CampaignPostType::POST_TYPE,
					'page'      => self::SLUG,
				),
				array_map( 'rawurlencode', $args )
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * A nonce-protected CSV export URL for a filter.
	 *
	 * @param LeadFilter $filter Filter (with a lead ID: one lead).
	 */
	public static function export_url( LeadFilter $filter ): string {
		return wp_nonce_url(
			add_query_arg(
				array_merge( array( 'action' => self::EXPORT_ACTION ), array_map( 'rawurlencode', ViewState::args( $filter->to_query_args() ) ) ),
				admin_url( 'admin-post.php' )
			),
			self::EXPORT_ACTION
		);
	}

	/**
	 * The lead open in the detail panel, or ''.
	 */
	public static function open_lead(): string {
		// No nonce: a new-lead email links here, and an email cannot carry one. The value
		// only chooses which lead to open, it must be a valid ID, and the screen checks
		// the leads capability before it shows anything.
		$uid = isset( $_GET['lead'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['lead'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
		return Ulid::is_valid( $uid ) ? $uid : '';
	}

	/**
	 * Narrow the list to one client's sites (S6, hub). Nothing on a single site.
	 *
	 * @param LeadFilter $filter The current filter.
	 */
	private static function client_filter( LeadFilter $filter ): void {
		$clients = self::clients();
		if ( array() === $clients ) {
			return;
		}
		?>
		<div class="cbandit-leads-client">
			<label class="screen-reader-text" for="cbandit-lead-client"><?php esc_html_e( 'Client', 'campaign-bandit' ); ?></label>
			<select name="client" id="cbandit-lead-client">
				<option value=""><?php esc_html_e( 'All clients', 'campaign-bandit' ); ?></option>
				<?php foreach ( $clients as $id => $name ) : ?>
					<option value="<?php echo esc_attr( (string) $id ); ?>" <?php selected( $filter->client, (int) $id ); ?>><?php echo esc_html( $name ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'campaign-bandit' ); ?></button>
		</div>
		<?php
	}

	/**
	 * The list filter from the request. The open lead is not a list filter.
	 */
	private static function list_filter(): LeadFilter {
		return self::within_client( LeadFilter::from_request( self::filter_query( false ) ) );
	}

	/**
	 * The filter values in the address, each read by name and sanitized as it is read.
	 *
	 * The one reader for the list and the export, so the two cannot disagree about what
	 * a value is, and what the export writes to the audit trail is what was sanitized
	 * here. `LeadFilter::from_request()` then validates each value for what it has to
	 * be: a known status, a real date, a valid ID.
	 *
	 * @param bool $with_lead Whether to read the one-lead filter, which an export uses.
	 * @return array<string, string>
	 */
	private static function filter_query( bool $with_lead ): array {
		$query = array();
		foreach ( array( 'status', 's', 'campaign', 'from', 'to', 'site', 'client' ) as $key ) {
			$query[ $key ] = ViewState::text( $key );
		}
		if ( $with_lead ) {
			$query['lead'] = ViewState::text( 'lead' );
		}
		return $query;
	}

	/**
	 * A filter naming a client, narrowed to that client's sites.
	 *
	 * Every way of reading leads has to go through here, because a client filter means
	 * nothing to the query until it has been turned into sites.
	 *
	 * @param LeadFilter $filter The filter as asked for.
	 */
	private static function within_client( LeadFilter $filter ): LeadFilter {
		if ( null === $filter->client ) {
			return $filter;
		}

		/**
		 * Filters the sites a client's leads can come from (S6, hub). The hub answers
		 * with that client's site IDs; an empty list narrows to nothing.
		 *
		 * @param int[] $sites  Site IDs.
		 * @param int   $client Client (workspace) ID.
		 */
		return $filter->within_sites( (array) apply_filters( 'campaignbandit_lead_client_sites', array(), $filter->client ) );
	}

	/**
	 * The clients leads can be filtered by, on a hub (S6); none on a single site.
	 *
	 * @return array<int, string> Client ID => name.
	 */
	public static function clients(): array {
		/**
		 * Filters the clients shown in the Leads client filter. The hub adds its own.
		 *
		 * @param array<int, string> $clients Client ID => name.
		 */
		return (array) apply_filters( 'campaignbandit_lead_clients', array() );
	}

	/**
	 * What became of a lead, as one tinted label with a dot (look rules: never colour
	 * alone).
	 *
	 * One label, never two. Where a lead has destinations, they are the answer and the
	 * notification email is detail for the panel. Where it has none, the email is the
	 * only thing that happened to the lead, so it is what the label says — otherwise a
	 * site with no webhook reads "Stored only" on every row while its owner is in fact
	 * emailed each one.
	 *
	 * The stored status is unchanged either way (BR-117): this reads `notified` for the
	 * wording only, and the filters still count by status alone.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 */
	public static function status_label( array $lead ): string {
		[ $label, $tone ] = ! empty( $lead['is_test'] )
			? array( __( 'Test (staging)', 'campaign-bandit' ), 'neutral' )
			: match ( (string) $lead['status'] ) {
				'delivered' => array( __( 'Delivered', 'campaign-bandit' ), 'good' ),
				'sending'   => array( __( 'Sending', 'campaign-bandit' ), 'neutral' ),
				'retrying'  => array( __( 'Retrying', 'campaign-bandit' ), 'attention' ),
				'failed'    => array( __( 'Failed', 'campaign-bandit' ), 'bad' ),
				default     => self::stored_label( $lead ),
			};
		if ( ! empty( $lead['delivered_by_site'] ) && empty( $lead['is_test'] ) ) {
			/* translators: %s: delivery status the site reported, such as "Delivered". */
			$label = sprintf( __( 'Delivered by site · %s', 'campaign-bandit' ), $label );
		}
		return sprintf( '<span class="cbandit-status cbandit-status--%1$s">%2$s</span>', esc_attr( $tone ), esc_html( $label ) );
	}

	/**
	 * The label for a lead that reached no destination: what happened to it instead.
	 *
	 * "Stored only" is the truth when nothing else was done with the lead, and only
	 * then. A lead whose notification email went out was not merely stored, and saying
	 * so is the whole point of this (`docs/product-backlog.md` §1).
	 *
	 * A lead a connected site delivered keeps the status that site reported: the email
	 * here is the hub's, and "Delivered by site · Emailed" would say nothing true about
	 * either end.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 * @return array{0: string, 1: string} Label and tone.
	 */
	private static function stored_label( array $lead ): array {
		$stored = array( __( 'Stored only', 'campaign-bandit' ), 'neutral' );
		if ( ! empty( $lead['delivered_by_site'] ) ) {
			return $stored;
		}
		return match ( (string) ( $lead['notified'] ?? '' ) ) {
			// Neutral, not good: the lead reached an inbox, but BR-117 does not count it
			// as having reached a destination, and green here would claim that it did.
			'sent'   => array( __( 'Emailed', 'campaign-bandit' ), 'neutral' ),
			'failed' => array( __( 'Email failed', 'campaign-bandit' ), 'bad' ),
			default => $stored,
		};
	}

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( Capabilities::VIEW_LEADS ) ) {
			wp_die( esc_html__( 'You are not allowed to view leads.', 'campaign-bandit' ), 403 );
		}

		$manager = Plugin::lead_manager();
		$filter  = self::list_filter();
		$table   = new LeadsListTable( $manager, $filter );
		$table->prepare_items();

		$open = self::open_lead();
		$lead = '' !== $open ? $manager->get( $open ) : null;
		?>
		<div class="wrap cbandit-leads">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Leads', 'campaign-bandit' ); ?></h1>
			<?php
			if ( 'retrying' === $filter->status ) {
				/**
				 * Fires beside the Leads title on the Retrying view. The add-on adds
				 * "Retry all retrying now" (S6).
				 */
				do_action( 'campaignbandit_leads_toolbar' );
			}
			?>
			<hr class="wp-header-end" />
			<?php self::notices(); ?>
			<?php self::render_scope( $filter ); ?>
			<div class="cbandit-leads-layout">
				<div class="cbandit-leads-list">
					<?php $table->views(); ?>
					<form method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>" data-confirm-delete="<?php echo esc_attr( __( 'Permanently delete the selected leads? This can’t be undone.', 'campaign-bandit' ) ); ?>">
						<input type="hidden" name="post_type" value="<?php echo esc_attr( CampaignPostType::POST_TYPE ); ?>" />
						<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
						<?php ViewState::field(); ?>
						<?php if ( '' !== $filter->status ) : ?>
							<input type="hidden" name="status" value="<?php echo esc_attr( $filter->status ); ?>" />
						<?php endif; ?>
						<?php self::client_filter( $filter ); ?>
						<?php
						$table->search_box( __( 'Search name or email', 'campaign-bandit' ), 'cbandit-lead-search' );
						$table->display();
						?>
					</form>
					<?php self::retention_notice(); ?>
				</div>
				<?php
				// The detail column is always there, so the list keeps its width when a lead opens.
				if ( null !== $lead ) {
					self::render_detail( $manager, $lead, $filter );
				} else {
					$message = '' !== $open
						? __( 'This lead no longer exists.', 'campaign-bandit' )
						: __( 'Select a lead to see its fields, consent and where it came from.', 'campaign-bandit' );
					echo '<div class="cbandit-lead-detail cbandit-lead-detail--empty"><p>' . esc_html( $message ) . '</p></div>';
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Consent by purpose, each with its exact text (FR-23, BR-44).
	 *
	 * @param array<string, mixed> $lead Lead row.
	 */
	private static function render_consents( array $lead ): void {
		$consents = Consents::for_lead( $lead );
		if ( array() === $consents ) {
			return;
		}
		$names = array(
			'contact' => __( 'Contact about this request', 'campaign-bandit' ),
			'email'   => __( 'Email marketing', 'campaign-bandit' ),
			'sms'     => __( 'Text messages', 'campaign-bandit' ),
		);
		?>
		<h3><?php esc_html_e( 'Consent', 'campaign-bandit' ); ?></h3>
		<ul class="cbandit-consents">
			<?php foreach ( $consents as $purpose => $consent ) : ?>
				<li>
					<span class="cbandit-consents__name"><?php echo esc_html( $names[ $purpose ] ?? $purpose ); ?></span>
					<?php $reading = Consents::reading( $consent['given'], $consent['text'] ); ?>
					<?php if ( Consents::GIVEN === $reading ) : ?>
						<span class="cbandit-status cbandit-status--good"><?php esc_html_e( 'Given', 'campaign-bandit' ); ?></span>
					<?php elseif ( Consents::NOT_SHOWN === $reading ) : ?>
						<span class="cbandit-status cbandit-status--neutral"><?php esc_html_e( 'Not shown', 'campaign-bandit' ); ?></span>
					<?php else : ?>
						<span class="cbandit-status cbandit-status--neutral"><?php esc_html_e( 'Not given', 'campaign-bandit' ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $consent['text'] ) : ?>
						<p class="cbandit-consent"><?php echo esc_html( $consent['text'] ); ?></p>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Where the lead came from (BR-47): first visit, this visit, click IDs, visits, pages.
	 *
	 * @param array<string, mixed> $source Cleaned source.
	 */
	private static function render_source( array $source ): void {
		$same   = $source['first'] === $source['last'];
		$visits = array( 'last' => __( 'This visit', 'campaign-bandit' ) );
		if ( ! $same ) {
			$visits = array( 'first' => __( 'First visit', 'campaign-bandit' ) ) + $visits;
		}
		$parts = array(
			'source'   => __( 'Source', 'campaign-bandit' ),
			'medium'   => __( 'Medium', 'campaign-bandit' ),
			'campaign' => __( 'Campaign', 'campaign-bandit' ),
			'term'     => __( 'Term', 'campaign-bandit' ),
			'content'  => __( 'Content', 'campaign-bandit' ),
		);
		?>
		<h3><?php esc_html_e( 'Source', 'campaign-bandit' ); ?></h3>
		<div class="cbandit-source">
			<?php foreach ( $visits as $key => $title ) : ?>
				<?php $visit = $source[ $key ]; ?>
				<div class="cbandit-source__visit">
					<h4>
						<?php echo esc_html( $title ); ?>
						<?php if ( '' !== $visit['at'] ) : ?>
							<span class="cbandit-muted">· <?php echo esc_html( wp_date( (string) get_option( 'date_format' ), (int) strtotime( $visit['at'] ) ) ); ?></span>
						<?php endif; ?>
					</h4>
					<dl class="cbandit-dl">
						<?php if ( array() === $visit['utm'] && '' === $visit['referrer'] ) : ?>
							<dt><?php esc_html_e( 'Source', 'campaign-bandit' ); ?></dt>
							<dd><?php esc_html_e( '(direct)', 'campaign-bandit' ); ?></dd>
						<?php endif; ?>
						<?php foreach ( $visit['utm'] as $part => $value ) : ?>
							<dt><?php echo esc_html( $parts[ $part ] ?? $part ); ?></dt>
							<dd><?php echo esc_html( $value ); ?></dd>
						<?php endforeach; ?>
						<?php if ( '' !== $visit['referrer'] ) : ?>
							<dt><?php esc_html_e( 'Referrer', 'campaign-bandit' ); ?></dt>
							<dd><?php echo esc_html( $visit['referrer'] ); ?></dd>
						<?php endif; ?>
						<dt><?php esc_html_e( 'Landing page', 'campaign-bandit' ); ?></dt>
						<dd><?php echo esc_html( $visit['landing_page'] ); ?></dd>
					</dl>
				</div>
			<?php endforeach; ?>
		</div>
		<dl class="cbandit-dl">
			<dt><?php esc_html_e( 'Click IDs', 'campaign-bandit' ); ?></dt>
			<dd>
				<?php if ( array() === $source['click_ids'] ) : ?>
					<?php esc_html_e( 'None found', 'campaign-bandit' ); ?>
				<?php else : ?>
					<?php foreach ( $source['click_ids'] as $name => $value ) : ?>
						<span class="cbandit-source__id"><?php echo esc_html( $name ); ?> <code><?php echo esc_html( $value ); ?></code></span>
					<?php endforeach; ?>
				<?php endif; ?>
			</dd>
			<dt><?php esc_html_e( 'Visits', 'campaign-bandit' ); ?></dt>
			<dd><?php echo esc_html( number_format_i18n( (int) $source['visits'] ) ); ?></dd>
			<?php if ( array() !== $source['pages'] ) : ?>
				<dt><?php esc_html_e( 'Pages viewed', 'campaign-bandit' ); ?></dt>
				<dd>
					<ol class="cbandit-source__pages">
						<?php foreach ( $source['pages'] as $page ) : ?>
							<li><?php echo esc_html( $page ); ?></li>
						<?php endforeach; ?>
					</ol>
				</dd>
			<?php endif; ?>
		</dl>
		<p class="cbandit-muted cbandit-source__note"><?php esc_html_e( 'Recorded in the visitor\'s browser on this site only. Click IDs can be missing when browsers remove them.', 'campaign-bandit' ); ?></p>
		<?php
	}

	/**
	 * The detail panel for one lead (S6).
	 *
	 * @param LeadManager          $manager Lead records.
	 * @param array<string, mixed> $lead    Lead row.
	 * @param LeadFilter           $filter  Current list filter, to return to.
	 */
	private static function render_detail( LeadManager $manager, array $lead, LeadFilter $filter ): void {
		$uid    = (string) $lead['uid'];
		$fields = json_decode( (string) $lead['fields'], true );
		$utm    = array_filter( (array) json_decode( (string) ( $lead['utm'] ?? '' ), true ) );
		$labels = $manager->field_labels( $lead );
		// Consent answers have their own section below, with the purpose and the text.
		$consents = $manager->consent_keys( $lead );
		$campaign = $manager->campaign_name( (string) $lead['campaign_uid'] );
		$received = LeadCsv::site_time( (string) $lead['submitted_at'], wp_timezone() );
		$close    = self::url( $filter->to_query_args() );
		?>
		<aside class="cbandit-lead-detail" aria-labelledby="cbandit-lead-title">
			<div class="cbandit-lead-detail__head">
				<h2 id="cbandit-lead-title"><?php echo esc_html( '' !== (string) $lead['name'] ? (string) $lead['name'] : ( (string) $lead['email'] ) ); ?></h2>
				<a class="cbandit-close" href="<?php echo esc_url( $close ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Close lead', 'campaign-bandit' ); ?></span><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></a>
			</div>
			<?php echo self::status_label( $lead ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_label(). ?>

			<dl class="cbandit-dl">
				<dt><?php esc_html_e( 'Received', 'campaign-bandit' ); ?></dt>
				<dd><?php echo esc_html( '' !== $received ? mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $received ) : '' ); ?></dd>
				<dt><?php esc_html_e( 'Campaign', 'campaign-bandit' ); ?></dt>
				<dd><?php echo esc_html( sprintf( '%s · v%d', '' !== $campaign ? $campaign : __( '(deleted campaign)', 'campaign-bandit' ), (int) $lead['version_number'] ) ); ?></dd>
				<?php if ( '' !== (string) $lead['page_url'] ) : ?>
					<dt><?php esc_html_e( 'Page', 'campaign-bandit' ); ?></dt>
					<dd><a href="<?php echo esc_url( (string) $lead['page_url'] ); ?>"><?php echo esc_html( (string) wp_parse_url( (string) $lead['page_url'], PHP_URL_PATH ) ); ?></a></dd>
				<?php endif; ?>
				<dt><?php esc_html_e( 'Lead ID', 'campaign-bandit' ); ?></dt>
				<dd><code><?php echo esc_html( $uid ); ?></code></dd>
				<?php if ( ! empty( $lead['notified'] ) ) : ?>
					<dt><?php esc_html_e( 'Email', 'campaign-bandit' ); ?></dt>
					<dd>
						<?php if ( 'sent' === $lead['notified'] ) : ?>
							<?php esc_html_e( 'Sent', 'campaign-bandit' ); ?>
						<?php else : ?>
							<span class="cbandit-status cbandit-status--bad"><?php esc_html_e( 'Email failed', 'campaign-bandit' ); ?></span>
						<?php endif; ?>
					</dd>
				<?php endif; ?>
			</dl>

			<h3><?php esc_html_e( 'Fields', 'campaign-bandit' ); ?></h3>
			<dl class="cbandit-dl">
				<?php foreach ( is_array( $fields ) ? $fields : array() as $key => $value ) : ?>
					<?php if ( in_array( (string) $key, $consents, true ) ) : ?>
						<?php continue; ?>
					<?php endif; ?>
					<dt><?php echo esc_html( $labels[ $key ] ?? (string) $key ); ?></dt>
					<dd><?php echo esc_html( '' !== LeadCsv::value( $value ) ? LeadCsv::value( $value ) : '—' ); ?></dd>
				<?php endforeach; ?>
			</dl>

			<?php self::render_consents( $lead ); ?>

			<?php $source = LeadSource::from_json( $lead['source'] ?? null ); ?>
			<?php if ( array() !== $source ) : ?>
				<?php self::render_source( $source ); ?>
			<?php elseif ( array() !== $utm ) : ?>
				<h3><?php esc_html_e( 'Campaign tracking (UTM)', 'campaign-bandit' ); ?></h3>
				<dl class="cbandit-dl">
					<?php foreach ( $utm as $part => $value ) : ?>
						<dt><?php echo esc_html( 'utm_' . $part ); ?></dt>
						<dd><?php echo esc_html( LeadCsv::value( $value ) ); ?></dd>
					<?php endforeach; ?>
				</dl>
			<?php endif; ?>

			<?php self::render_explanation( $lead ); ?>

			<?php
			/**
			 * Fires in the lead detail panel after "Why it showed". The add-on adds the
			 * delivery log and replay actions here (S6).
			 *
			 * @param array<string, mixed> $lead Lead row.
			 */
			do_action( 'campaignbandit_lead_detail', $lead );
			?>

			<?php if ( current_user_can( Capabilities::MANAGE_LEADS ) ) : ?>
				<div class="cbandit-lead-actions">
					<a class="button" href="<?php echo esc_url( self::export_url( new LeadFilter( lead: $uid ) ) ); ?>"><?php esc_html_e( 'Export lead', 'campaign-bandit' ); ?></a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cbandit-confirm="<?php esc_attr_e( 'Permanently delete this lead? This can’t be undone.', 'campaign-bandit' ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>" />
						<input type="hidden" name="lead" value="<?php echo esc_attr( $uid ); ?>" />
						<input type="hidden" name="return" value="<?php echo esc_attr( $close ); ?>" />
						<?php wp_nonce_field( self::DELETE_ACTION . '_' . $uid ); ?>
						<button type="submit" class="button cbandit-button-delete"><?php esc_html_e( 'Delete lead', 'campaign-bandit' ); ?></button>
					</form>
				</div>
			<?php endif; ?>
		</aside>
		<?php
	}

	/**
	 * Why the campaign showed (BR-14), when the lead recorded it.
	 *
	 * @param array<string, mixed> $lead Lead row.
	 */
	private static function render_explanation( array $lead ): void {
		// The explanation is recorded by whatever produced it; if there is none,
		// there is nothing to show (decision 0037).
		$explanation = json_decode( (string) ( $lead['explanation'] ?? '' ), true );
		?>
		<h3><?php esc_html_e( 'Why it showed', 'campaign-bandit' ); ?></h3>
		<?php if ( ! is_array( $explanation ) ) : ?>
			<p class="cbandit-muted"><?php esc_html_e( 'Explanation not available.', 'campaign-bandit' ); ?></p>
			<?php
			return;
		endif;
		?>
		<ul class="cbandit-explanation">
			<?php foreach ( (array) ( $explanation['checks'] ?? array() ) as $check ) : ?>
				<li><span class="dashicons dashicons-yes" aria-hidden="true"></span><?php echo esc_html( sprintf( '%s: %s', (string) ( $check['check'] ?? '' ), (string) ( $check['detail'] ?? '' ) ) ); ?></li>
			<?php endforeach; ?>
			<?php if ( ! empty( $explanation['trigger']['label'] ) ) : ?>
				<li><span class="dashicons dashicons-controls-play" aria-hidden="true"></span><?php echo esc_html( sprintf( /* translators: %s: trigger, such as "scroll". */ __( 'Trigger: %s', 'campaign-bandit' ), (string) $explanation['trigger']['label'] ) ); ?></li>
			<?php endif; ?>
			<?php foreach ( (array) ( $explanation['outranked'] ?? array() ) as $other ) : ?>
				<li><span class="dashicons dashicons-arrow-down-alt" aria-hidden="true"></span><?php echo esc_html( sprintf( /* translators: %s: campaign name. */ __( 'Outranked %s', 'campaign-bandit' ), (string) ( $other['name'] ?? '' ) ) ); ?></li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * The retention notice at the foot of the list (S6, BR-50).
	 */
	private static function retention_notice(): void {
		$days = DataSettings::retention_days();
		$text = 0 === $days
			? __( 'Leads are kept until you delete them.', 'campaign-bandit' )
			/* translators: %d: number of days. */
			: sprintf( _n( 'Leads are deleted automatically %d day after they arrive.', 'Leads are deleted automatically %d days after they arrive.', $days, 'campaign-bandit' ), $days );
		echo '<p class="cbandit-retention">' . esc_html( $text );
		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			echo ' <a href="' . esc_url( SettingsScreen::url() ) . '">' . esc_html__( 'Change in Settings', 'campaign-bandit' ) . '</a>';
		}
		echo '</p>';
	}

	/**
	 * Result notices after an action.
	 */
	private static function notices(): void {
		$name    = 'cbandit_leads_notice_' . get_current_user_id();
		$message = ViewState::has( 'done' ) ? get_transient( $name ) : false;
		if ( is_string( $message ) ) {
			delete_transient( $name );
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
		$deleted = ViewState::has( 'deleted' ) ? ViewState::int( 'deleted' ) : null;
		if ( null === $deleted ) {
			return;
		}
		$message = sprintf(
			/* translators: %s: number of leads. */
			_n( '%s lead deleted.', '%s leads deleted.', $deleted, 'campaign-bandit' ),
			number_format_i18n( $deleted )
		);
		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
	}

	/**
	 * What to call the file an export hands over.
	 *
	 * It was `leads-2026-12-02.csv` whoever and whatever it held, so a folder of them
	 * said nothing about which was which. Now it carries the client it was filtered to
	 * and the range it covers, which is what somebody looking at the file later wants to
	 * know. One lead keeps its own name.
	 *
	 * @param LeadFilter $filter The filter being exported.
	 * @param string     $today  Today, as the site reckons it ("Y-m-d").
	 */
	public static function export_name( LeadFilter $filter, string $today ): string {
		if ( '' !== $filter->lead ) {
			return 'lead-' . strtolower( $filter->lead );
		}
		$parts = array( 'leads' );
		$name  = null === $filter->client ? '' : ( self::clients()[ $filter->client ] ?? '' );
		if ( '' !== $name ) {
			$parts[] = sanitize_title( $name );
		}
		if ( null !== $filter->from && null !== $filter->to ) {
			$parts[] = (string) $filter->from;
			$parts[] = 'to';
			$parts[] = (string) $filter->to;
		} elseif ( null !== $filter->from ) {
			$parts[] = 'from';
			$parts[] = (string) $filter->from;
		} elseif ( null !== $filter->to ) {
			$parts[] = 'to';
			$parts[] = (string) $filter->to;
		} else {
			$parts[] = $today;
		}
		return sanitize_file_name( implode( '-', array_filter( $parts ) ) );
	}

	/**
	 * Exactly what an export of these query arguments would hand over.
	 *
	 * The export built its filter straight from the request while the list built its own
	 * and narrowed it to the named client's sites. A client filter that has not been
	 * narrowed matches no site at all -- `LeadFilter` fails closed there rather than
	 * open, which is the right way round -- so the export of a client came back as a CSV
	 * with nothing but its header, on a hub where that client plainly had leads.
	 *
	 * This is the one entry point now, and the integration check asks it rather than a
	 * helper beside it, so an export that stops narrowing fails the check.
	 *
	 * @param array<string, mixed> $query Query arguments, already unslashed and sanitized.
	 */
	public static function export_filter( array $query ): LeadFilter {
		return self::within_client( LeadFilter::from_request( $query ) );
	}

	/**
	 * Stream a CSV of the filtered list, or one lead.
	 */
	public static function handle_export(): void {
		check_admin_referer( self::EXPORT_ACTION );
		if ( ! current_user_can( Capabilities::MANAGE_LEADS ) ) {
			wp_die( esc_html__( 'You are not allowed to export leads.', 'campaign-bandit' ), 403 );
		}

		$filter = self::export_filter( self::filter_query( true ) );
		$name   = self::export_name( $filter, wp_date( 'Y-m-d' ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );

		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- streaming the download.
		if ( false !== $out ) {
			Plugin::lead_manager()->export( $filter, $out, AuditLog::CHANNEL_SCREEN );
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		exit;
	}

	/**
	 * Delete one lead from the detail panel.
	 */
	public static function handle_delete(): void {
		$uid = isset( $_POST['lead'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['lead'] ) ) ) : '';
		check_admin_referer( self::DELETE_ACTION . '_' . $uid );
		if ( ! current_user_can( Capabilities::MANAGE_LEADS ) ) {
			wp_die( esc_html__( 'You are not allowed to delete leads.', 'campaign-bandit' ), 403 );
		}

		$deleted = Ulid::is_valid( $uid ) && Plugin::lead_manager()->delete( $uid, AuditLog::CHANNEL_SCREEN ) ? 1 : 0;
		$return  = isset( $_POST['return'] ) ? esc_url_raw( wp_unslash( $_POST['return'] ) ) : self::url();
		wp_safe_redirect( add_query_arg( ViewState::args( array( 'deleted' => $deleted ) ), wp_validate_redirect( $return, self::url() ) ) );
		exit;
	}

	/**
	 * Bulk actions from the list: delete, and the add-on's (runs before output, on the screen's load hook).
	 */
	private static function handle_bulk(): void {
		// Nothing was ticked, or this is not the list's own form: not a bulk action.
		if ( ! isset( $_GET['_wpnonce'], $_GET['lead_ids'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-leads' );
		$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';
		if ( '-1' === $action || '' === $action ) {
			$action = isset( $_GET['action2'] ) ? sanitize_key( $_GET['action2'] ) : '';
		}
		if ( '' === $action || '-1' === $action ) {
			return;
		}
		if ( ! current_user_can( Capabilities::MANAGE_LEADS ) ) {
			wp_die( esc_html__( 'You are not allowed to change leads.', 'campaign-bandit' ), 403 );
		}
		if ( 'delete' !== $action ) {
			$ids  = array_map( 'sanitize_text_field', (array) wp_unslash( $_GET['lead_ids'] ) );
			$uids = array_values( array_filter( array_map( 'strtoupper', $ids ), array( Ulid::class, 'is_valid' ) ) );
			/**
			 * Handles an extra bulk action (see `campaignbandit_lead_bulk_actions`).
			 *
			 * @param string|null $message Notice to show afterwards, or null when not handled.
			 * @param string[]    $uids    Chosen lead ULIDs.
			 */
			$message = apply_filters( 'campaignbandit_leads_bulk_' . $action, null, $uids );
			if ( is_string( $message ) ) {
				set_transient( 'cbandit_leads_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
				wp_safe_redirect( add_query_arg( ViewState::args( array( 'done' => '1' ) ), self::url( self::list_filter()->to_query_args() ) ) );
				exit;
			}
			return;
		}

		$manager = Plugin::lead_manager();
		$deleted = 0;
		$ids     = array_map( 'sanitize_text_field', (array) wp_unslash( $_GET['lead_ids'] ) );
		foreach ( $ids as $raw ) {
			$uid = strtoupper( (string) $raw );
			if ( Ulid::is_valid( $uid ) && $manager->delete( $uid, AuditLog::CHANNEL_SCREEN ) ) {
				++$deleted;
			}
		}
		wp_safe_redirect( add_query_arg( ViewState::args( array( 'deleted' => $deleted ) ), self::url( self::list_filter()->to_query_args() ) ) );
		exit;
	}
}
