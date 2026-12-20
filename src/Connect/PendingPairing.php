<?php
/**
 * A pairing this site has sent and may need to send again (BR-36).
 *
 * The hub can accept a pairing after the site has stopped waiting for its answer, and
 * it can refuse to connect the site for want of a seat after answering. In both cases
 * "Try again" has to send the same pairing: the same key, and the key pair made for
 * it. So both are kept here, sealed, until the first sync succeeds. A connected site
 * holds neither.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Connect;

/**
 * Reads and writes the pending pairing option.
 *
 * @phpstan-type Pending array{key: string, public: string, secret: string, at: int, error: string}
 */
final class PendingPairing {

	public const OPTION = 'campaignbandit_pending_pairing';

	/**
	 * Whether a stored pairing can still be sent: a pairing key lasts 24 hours, so one
	 * first sent longer ago than that can no longer work.
	 *
	 * @param int $at  When it was first sent.
	 * @param int $now Current Unix time.
	 */
	public static function fresh( int $at, int $now ): bool {
		return $at > 0 && $now < $at + PairingKey::LIFETIME;
	}

	/**
	 * Whether the pairing being sent is the one already kept, so its key pair is used
	 * again and the hub sees the same site.
	 *
	 * @param array{key: string}|null $pending Kept pairing.
	 * @param string                  $key     Pairing key being sent.
	 */
	public static function same( ?array $pending, string $key ): bool {
		return null !== $pending && '' !== $key && hash_equals( $pending['key'], $key );
	}

	/**
	 * The kept pairing, opened, or null when there is none worth keeping.
	 *
	 * @param int|null $now Current Unix time.
	 * @return Pending|null
	 */
	public static function get( ?int $now = null ): ?array {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || ! is_string( $stored['key'] ?? null ) || ! is_string( $stored['secret'] ?? null ) || ! is_string( $stored['public'] ?? null ) ) {
			return null;
		}
		$at = (int) ( $stored['at'] ?? 0 );
		if ( ! self::fresh( $at, $now ?? time() ) ) {
			self::clear();
			return null;
		}
		$box    = Connection::box();
		$key    = $box->open( $stored['key'] );
		$secret = $box->open( $stored['secret'] );
		if ( null === $key || null === $secret ) {
			// The site's security keys changed: what was kept can't be read.
			self::clear();
			return null;
		}
		return array(
			'key'    => $key,
			'public' => $stored['public'],
			'secret' => $secret,
			'at'     => $at,
			'error'  => is_string( $stored['error'] ?? null ) ? $stored['error'] : '',
		);
	}

	/**
	 * The key pair for a pairing about to be sent: the kept one when this is the same
	 * pairing key again, otherwise a new pair, kept from now.
	 *
	 * @param string $key Pasted pairing key.
	 * @param int    $now Current Unix time.
	 * @return array{public: string, secret: string}
	 */
	public static function begin( string $key, int $now ): array {
		$pending = self::get( $now );
		if ( self::same( $pending, $key ) && null !== $pending ) {
			return array(
				'public' => $pending['public'],
				'secret' => $pending['secret'],
			);
		}
		$keys = KeyPair::generate();
		$box  = Connection::box();
		update_option(
			self::OPTION,
			array(
				'key'    => $box->seal( $key ),
				'public' => $keys['public'],
				'secret' => $box->seal( $keys['secret'] ),
				'at'     => $now,
				'error'  => '',
			),
			false
		);
		return $keys;
	}

	/**
	 * Record why the kept pairing has not connected the site, for the Connection screen.
	 *
	 * @param string $error Message, or '' to clear it.
	 */
	public static function note( string $error ): void {
		$stored = get_option( self::OPTION );
		if ( is_array( $stored ) ) {
			$stored['error'] = $error;
			update_option( self::OPTION, $stored, false );
		}
	}

	/**
	 * Forget the kept pairing: the site is connected, the key can't work, or the site's
	 * admin disconnected.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
