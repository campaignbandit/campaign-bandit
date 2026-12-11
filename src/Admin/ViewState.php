<?php
/**
 * What a screen is showing: a filter, a tab, a date range, a page number, or the
 * result of something just done.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Admin;

/**
 * Reads view state from the address, and only from an address this plugin wrote.
 *
 * These values change nothing, but they still come from outside, so every link, form
 * and redirect that carries one also carries a nonce, and a value is read only when
 * that nonce is valid for the person looking. Without it the value is ignored and the
 * screen shows its default: a link somebody else crafted cannot choose what a signed-in
 * person sees, and a notice cannot be put on their screen by a URL.
 *
 * It never decides what somebody may see. Each screen checks capabilities on its own.
 *
 * What says *which* thing to open (a campaign, a lead) is not view state and is not read
 * here: emails link to those, and an email cannot carry a nonce. Those are validated as
 * IDs and capability-checked where they are read.
 */
final class ViewState {

	public const PARAM = 'cbandit_view';

	private const ACTION = 'campaignbandit_view';

	/**
	 * Query arguments, with the nonce that lets them be read back.
	 *
	 * @param array<string, mixed> $args View state to carry.
	 * @return array<string, mixed>
	 */
	public static function args( array $args ): array {
		return array() === $args ? $args : $args + array( self::PARAM => wp_create_nonce( self::ACTION ) );
	}

	/**
	 * The nonce as a hidden field, for a form that submits view state with GET.
	 */
	public static function field(): void {
		printf( '<input type="hidden" name="%1$s" value="%2$s" />', esc_attr( self::PARAM ), esc_attr( wp_create_nonce( self::ACTION ) ) );
	}

	/**
	 * A value as plain text, or '' when it is absent or did not come from this plugin.
	 *
	 * @param string $key Query argument.
	 */
	public static function text( string $key ): string {
		if ( ! isset( $_GET[ self::PARAM ] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ), self::ACTION ) ) {
			return '';
		}
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
	}

	/**
	 * A value as a key (lowercase letters, digits, dashes and underscores), or ''.
	 *
	 * @param string $key Query argument.
	 */
	public static function key( string $key ): string {
		return sanitize_key( self::text( $key ) );
	}

	/**
	 * A value as a whole number that is not negative, or the fallback when it is absent.
	 *
	 * @param string $key      Query argument.
	 * @param int    $fallback Value when there is none.
	 */
	public static function int( string $key, int $fallback = 0 ): int {
		$value = self::text( $key );
		return '' === $value ? $fallback : absint( $value );
	}

	/**
	 * Whether a value is present and came from this plugin.
	 *
	 * @param string $key Query argument.
	 */
	public static function has( string $key ): bool {
		return '' !== self::text( $key );
	}
}
