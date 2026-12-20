<?php
/**
 * Settings › Connection (S9): paste a pairing key to connect to a hub, or see the
 * connection and disconnect.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

use CampaignBandit\Connect\Connection;
use CampaignBandit\Connect\WhiteLabel;
use CampaignBandit\Connect\Connector;
use CampaignBandit\Connect\PackageApplier;
use CampaignBandit\Connect\PendingPairing;
use CampaignBandit\Security\Capabilities;
use CampaignBandit\Site\ModeStore;
use CampaignBandit\Site\SiteMode;

/**
 * The Connection section at the top of Settings.
 */
final class ConnectionSection {

	private const ACTION = 'campaignbandit_connection';

	/**
	 * The error this request has already shown, so Try again does not repeat it.
	 *
	 * @var string
	 */
	private static string $told = '';

	/**
	 * Hook into WordPress.
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
	}

	/**
	 * Render the section.
	 */
	public static function render(): void {
		$mode = ModeStore::current();
		?>
		<div class="cbandit-connection">
			<h2><?php esc_html_e( 'Connection', 'campaign-bandit' ); ?></h2>
			<?php self::notice(); ?>
			<?php
			if ( SiteMode::Hub === $mode ) {
				echo '<p>' . esc_html__( 'This site is a hub. Connect client sites on the Sites screen.', 'campaign-bandit' ) . '</p>';
			} elseif ( SiteMode::Connected === $mode ) {
				self::render_connected();
			} else {
				self::render_connect();
			}
			?>
		</div>
		<?php
	}

	/**
	 * The pairing key field.
	 */
	private static function render_connect(): void {
		self::render_try_again();
		?>
		<p><?php esc_html_e( 'Let an agency hub manage campaigns on this site. Its campaigns run alongside your own, and leads go to the hub too.', 'campaign-bandit' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<input type="hidden" name="op" value="pair" />
			<?php wp_nonce_field( self::ACTION . '_pair' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cbandit-pairing-key"><?php esc_html_e( 'Pairing key', 'campaign-bandit' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" name="pairing_key" id="cbandit-pairing-key" autocomplete="off" spellcheck="false" aria-describedby="cbandit-pairing-help" />
						<p class="description" id="cbandit-pairing-help"><?php esc_html_e( 'Copy it from the hub’s Sites screen › Connect a site. Each key works once, for 24 hours.', 'campaign-bandit' ); ?></p>
					</td>
				</tr>
			</table>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Connect to hub', 'campaign-bandit' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * A pairing that was sent and did not connect this site (BR-36): why, and Try
	 * again, which sends the same pairing. The hub may have accepted it after this
	 * site stopped waiting, or may have had no free seat for it.
	 */
	private static function render_try_again(): void {
		$pending = PendingPairing::get();
		if ( null === $pending ) {
			return;
		}
		$why = '' !== $pending['error'] ? $pending['error'] : __( 'The hub has not connected this site yet.', 'campaign-bandit' );
		?>
		<div class="notice notice-warning inline cbandit-try-again">
			<?php
			// Not twice: the error above this is the same sentence right after an attempt.
			if ( $why !== self::$told ) :
				?>
				<p><?php echo esc_html( $why ); ?></p>
			<?php endif; ?>
			<p><?php esc_html_e( 'This site kept the pairing key. Try again sends the same pairing to the hub; there is no need to paste the key.', 'campaign-bandit' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
				<input type="hidden" name="op" value="retry" />
				<?php wp_nonce_field( self::ACTION . '_retry' ); ?>
				<p><button type="submit" class="button"><?php esc_html_e( 'Try again', 'campaign-bandit' ); ?></button></p>
			</form>
		</div>
		<?php
	}

	/**
	 * The connection and Disconnect.
	 */
	private static function render_connected(): void {
		$connection = Connection::get();
		if ( null === $connection ) {
			echo '<p>' . esc_html__( 'The connection details can’t be read, for example after the site’s security keys changed. Disconnect, then pair again with a new key.', 'campaign-bandit' ) . '</p>';
			self::disconnect_button();
			return;
		}
		$moved = Connection::current_url() !== $connection['paired_url'];
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html( WhiteLabel::active() ? __( 'Managed by', 'campaign-bandit' ) : __( 'Hub', 'campaign-bandit' ) ); ?></th>
				<td>
					<?php if ( WhiteLabel::active() ) : ?>
						<?php
						// White label (FR-72): the agency's name and logo, and no hub address.
						?>
						<?php if ( '' !== WhiteLabel::logo() ) : ?>
							<img class="cbandit-white-label__logo" src="<?php echo esc_url( WhiteLabel::logo() ); ?>" alt="<?php echo esc_attr( WhiteLabel::name() ); ?>" />
						<?php else : ?>
							<?php echo esc_html( WhiteLabel::name() ); ?>
						<?php endif; ?>
						<?php if ( '' !== WhiteLabel::support_url() ) : ?>
							<br /><a href="<?php echo esc_url( WhiteLabel::support_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get support', 'campaign-bandit' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'campaign-bandit' ); ?></span></a>
						<?php endif; ?>
					<?php else : ?>
						<?php echo esc_html( '' !== $connection['hub_name'] ? $connection['hub_name'] : $connection['hub_url'] ); ?>
						<?php if ( '' !== $connection['hub_name'] ) : ?>
							<br /><span class="cbandit-muted"><?php echo esc_html( $connection['hub_url'] ); ?></span>
						<?php endif; ?>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'campaign-bandit' ); ?></th>
				<td>
					<?php if ( $moved ) : ?>
						<span class="cbandit-status cbandit-status--bad"><?php esc_html_e( 'Site address changed', 'campaign-bandit' ); ?></span>
						<p class="description"><?php esc_html_e( 'Hub campaigns are paused and leads are held on this site until the agency confirms the move on the hub.', 'campaign-bandit' ); ?></p>
					<?php else : ?>
						<span class="cbandit-status cbandit-status--good"><?php echo esc_html( 'staging' === $connection['connection'] ? __( 'Connected as staging', 'campaign-bandit' ) : __( 'Connected', 'campaign-bandit' ) ); ?></span>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Last sync', 'campaign-bandit' ); ?></th>
				<td>
					<?php
					echo esc_html(
						null === $connection['last_sync_at']
							? __( 'Not yet', 'campaign-bandit' )
							/* translators: %s: time span, such as "2 minutes". */
							: sprintf( __( '%s ago', 'campaign-bandit' ), human_time_diff( $connection['last_sync_at'] ) )
					);
					?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Connector version', 'campaign-bandit' ); ?></th>
				<td><?php echo esc_html( CAMPAIGNBANDIT_VERSION ); ?></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Hub campaigns', 'campaign-bandit' ); ?></th>
				<td>
					<?php $hub_campaigns = PackageApplier::known(); ?>
					<?php if ( array() === $hub_campaigns ) : ?>
						<span class="cbandit-muted"><?php esc_html_e( 'None yet. Campaigns the hub publishes to this site appear here.', 'campaign-bandit' ); ?></span>
					<?php else : ?>
						<ul class="cbandit-hub-campaigns">
							<?php foreach ( $hub_campaigns as $hub_campaign ) : ?>
								<li>
									<?php
									echo esc_html(
										sprintf(
											/* translators: 1: campaign name, 2: version number. */
											__( '%1$s · version %2$d', 'campaign-bandit' ),
											'' !== $hub_campaign['name'] ? $hub_campaign['name'] : __( '(no name)', 'campaign-bandit' ),
											$hub_campaign['version']
										)
									);
									?>
									<span class="cbandit-status cbandit-status--<?php echo esc_attr( 'live' === $hub_campaign['state'] ? 'good' : 'neutral' ); ?>"><?php echo esc_html( 'live' === $hub_campaign['state'] ? __( 'Live', 'campaign-bandit' ) : __( 'Paused', 'campaign-bandit' ) ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
						<p class="description"><?php esc_html_e( 'Managed on the hub: they can’t be edited here. Your own campaigns keep running alongside them.', 'campaign-bandit' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
		$stored = get_option( Connection::OPTION );
		if ( is_array( $stored ) && is_string( $stored['last_error'] ?? null ) && '' !== $stored['last_error'] ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				/* translators: %s: error message. */
				esc_html( sprintf( __( 'Last sync failed: %s The site keeps showing the campaigns it has.', 'campaign-bandit' ), $stored['last_error'] ) )
			);
		}
		self::disconnect_button();
	}

	/**
	 * Disconnect, with a confirmation.
	 */
	private static function disconnect_button(): void {
		$confirm = __( 'Disconnect from the hub? Hub campaigns stop showing on this site. Your own campaigns keep running.', 'campaign-bandit' );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-cbandit-confirm="<?php echo esc_attr( $confirm ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<input type="hidden" name="op" value="disconnect" />
			<?php wp_nonce_field( self::ACTION . '_disconnect' ); ?>
			<p><button type="submit" class="button cbandit-button-delete"><?php esc_html_e( 'Disconnect', 'campaign-bandit' ); ?></button></p>
		</form>
		<?php
	}

	/**
	 * Handle pairing and disconnecting.
	 */
	public static function handle(): void {
		$op = isset( $_POST['op'] ) ? sanitize_key( $_POST['op'] ) : '';
		check_admin_referer( self::ACTION . '_' . $op );
		if ( ! current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			wp_die( esc_html__( 'You are not allowed to change Campaign Bandit settings.', 'campaign-bandit' ), 403 );
		}
		$result = true;
		if ( 'pair' === $op ) {
			// A pairing key is one line of URL-safe characters, so cleaning it as a line
			// of text changes no real key. PairingKey::parse() then accepts only the key
			// alphabet.
			$key    = isset( $_POST['pairing_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['pairing_key'] ) ) ) : '';
			$result = Connector::pair( $key );
		} elseif ( 'retry' === $op ) {
			// Try again (BR-36): the same key, and the key pair kept with it.
			$pending = PendingPairing::get();
			$result  = null === $pending
				? new \WP_Error( 'campaignbandit_key', __( 'The pairing key this site kept has expired. Paste a new key from the hub.', 'campaign-bandit' ) )
				: Connector::pair( $pending['key'] );
		} elseif ( 'disconnect' === $op ) {
			Connector::disconnect();
		}
		$done = 'retry' === $op ? 'paired' : $op . 'ed';
		if ( is_wp_error( $result ) ) {
			$done = 'error';
			set_transient( 'cbandit_connection_error_' . get_current_user_id(), $result->get_error_message(), MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( SettingsScreen::url( array( 'connection' => $done ) ) );
		exit;
	}

	/**
	 * Result of the last action.
	 */
	private static function notice(): void {
		$done = ViewState::key( 'connection' );
		if ( 'error' === $done ) {
			$name    = 'cbandit_connection_error_' . get_current_user_id();
			$message = get_transient( $name );
			delete_transient( $name );
			if ( is_string( $message ) ) {
				self::$told = $message;
				printf( '<div class="notice notice-error inline"><p>%s</p></div>', esc_html( $message ) );
			}
		} elseif ( 'paired' === $done ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Connected. The hub can now publish campaigns to this site.', 'campaign-bandit' ) . '</p></div>';
		} elseif ( 'disconnected' === $done ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Disconnected. This site is standalone again.', 'campaign-bandit' ) . '</p></div>';
		}
	}
}
