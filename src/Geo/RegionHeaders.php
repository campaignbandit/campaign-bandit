<?php
/**
 * The visitor's region — a state, province or equivalent — from a header the CDN sends
 * (BR-04a).
 *
 * Only Cloudflare sends one, and only when the site owner turns on the "Add visitor
 * location headers" managed transform, which is off by default. There is no fallback:
 * the country database is country-level, and a lookup service is forbidden (05 §7). A
 * site without that header has no region at all, which is why the hub reports which
 * sites can resolve one rather than leaving a rule to match nobody in silence.
 *
 * The raw IP address is never read or stored here.
 *
 * WordPress-free, so the rules are unit-tested.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Geo;

/**
 * Region headers.
 */
final class RegionHeaders {

	/**
	 * Headers carrying a subdivision code, as PHP names them in $_SERVER. First match
	 * wins.
	 *
	 * Cloudflare's `cf-region-code` is the ISO 3166-2 subdivision part ("FL"), and
	 * `cf-region` is its name ("Florida"). The code is what a rule stores, because a
	 * name varies with the language the visitor asked for.
	 */
	public const HEADERS = array( 'HTTP_CF_REGION_CODE' );

	/**
	 * The region a request's headers give, or '' when none does.
	 *
	 * @param array<string, mixed> $server Request variables ($_SERVER).
	 */
	public static function from( array $server ): string {
		foreach ( self::HEADERS as $name ) {
			$code = self::code( $server[ $name ] ?? null );
			if ( '' !== $code ) {
				return $code;
			}
		}
		return '';
	}

	/**
	 * A header value as a subdivision code, or '' when it is not one.
	 *
	 * Subdivision codes are one to three characters, letters or digits: "FL", "ON",
	 * "NSW", "01". Anything else -- a name, an empty string, a placeholder -- is not a
	 * code and is treated as no answer rather than guessed at.
	 *
	 * @param mixed $value Header value.
	 */
	public static function code( $value ): string {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$code = strtoupper( trim( $value ) );
		return 1 === preg_match( '/^[A-Z0-9]{1,3}$/', $code ) ? $code : '';
	}

	/**
	 * A country and a region as the one code a rule stores, or '' without both.
	 *
	 * A subdivision code only means something inside its country: "CA" is California in
	 * the United States and a whole country elsewhere. ISO 3166-2 joins the two, and so
	 * does a rule.
	 *
	 * @param string $country Two-letter country code, or ''.
	 * @param string $region  Subdivision code, or ''.
	 */
	public static function join( string $country, string $region ): string {
		$country = strtoupper( trim( $country ) );
		$region  = self::code( $region );
		if ( '' === $region || 1 !== preg_match( '/^[A-Z]{2}$/', $country ) ) {
			return '';
		}
		return $country . '-' . $region;
	}
}
