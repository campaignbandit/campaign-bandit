<?php
/**
 * The geography headers of the current request, and nothing else from it.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Geo;

/**
 * Reads the headers CountryHeaders and RegionHeaders know about.
 *
 * Those two classes are WordPress-free and take an array, so they can be tested with
 * one. This is the one place that array is built from the real request: each header is
 * read by name and sanitized as it is read, so the whole of `$_SERVER` is never handed
 * to anything.
 */
final class RequestHeaders {

	/** Akamai's header of key=value pairs, which CountryHeaders reads a country from. */
	private const EDGESCAPE = 'HTTP_X_AKAMAI_EDGESCAPE';

	/**
	 * The geography headers this request carries, by their `$_SERVER` name.
	 *
	 * @return array<string, string>
	 */
	public static function current(): array {
		$found = array();
		foreach ( array_merge( CountryHeaders::HEADERS, RegionHeaders::HEADERS, array( self::EDGESCAPE ) ) as $name ) {
			if ( isset( $_SERVER[ $name ] ) && is_string( $_SERVER[ $name ] ) ) {
				$found[ $name ] = sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) );
			}
		}
		return $found;
	}
}
