<?php
/**
 * A field token, `{{field:name}}`: the visitor's own answer in the text of the success
 * screen (FR-79, BR-89, decision 0077).
 *
 * WordPress-free. The one place in PHP that says what a token is. The browser's filler
 * (`js/answers/tokens.js`) and the add-on's `Hub\VersionNeeds` say the same, and one table
 * of samples, tests/fixtures/token-cases.json, holds the three together.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Forms;

/**
 * Finds tokens in text, and divides markup into text and tags.
 *
 * @phpstan-type Found array{key: string, token: bool, broken: bool}
 */
final class FieldToken {

	/**
	 * A token: braces, `field:`, a field key as BR-45 writes one. Spaces are allowed
	 * inside the braces and after the colon. The key is matched exactly as it is written.
	 * No line break: the form's own message gets a `<br>` there, which breaks a token up.
	 */
	private const TOKEN = '/^\{\{[ \t]*field:[ \t]*([A-Za-z][A-Za-z0-9_]{0,63})[ \t]*\}\}$/D';

	/**
	 * What looks like a token: `field:` and anything but a brace. The add-on's connector
	 * check has had this pattern since 1.3.0 (`VersionNeeds::TOKEN`), and every token
	 * matches it. The mark that loads the second script uses it too, because loading a
	 * script a campaign does not need is the safe mistake.
	 */
	private const LOOKS = '/\{\{\s*field:([^{}]*)\}\}/';

	/**
	 * A tag, with a `>` inside a quoted attribute left alone.
	 */
	private const TAG = '/<(?=[a-z\/!?])(?:[^>"\']++|"[^"]*"|\'[^\']*\')*+>/i';

	/**
	 * Whether some text holds what looks like a token.
	 *
	 * @param string $text Text or markup.
	 */
	public static function in( string $text ): bool {
		return str_contains( $text, '{{' ) && 1 === preg_match( self::LOOKS, $text );
	}

	/**
	 * Everything in some text that looks like a token, in order, repeats included. For a
	 * token, its field key. For the rest, what was typed after `field:`, so a check can
	 * name it. `broken` says that a line break is in it, which is never allowed (BR-89).
	 *
	 * @param string $text Text.
	 * @return array<int, Found>
	 */
	public static function found( string $text ): array {
		if ( ! str_contains( $text, '{{' ) || ! preg_match_all( self::LOOKS, $text, $matches, PREG_SET_ORDER ) ) {
			return array();
		}
		$out = array();
		foreach ( $matches as $match ) {
			$token = 1 === preg_match( self::TOKEN, $match[0], $key );
			$out[] = array(
				'key'    => $token ? $key[1] : trim( (string) preg_replace( '/\s+/', ' ', $match[1] ) ),
				'token'  => $token,
				'broken' => 1 === preg_match( '/[\r\n]/', $match[0] ),
			);
		}
		return $out;
	}

	/**
	 * Markup divided into what is between its tags and what is inside them. A token is
	 * filled only between tags: the browser's filler walks text and never an attribute.
	 * The pieces are kept apart, so a token that formatting breaks up is not one.
	 *
	 * @param string $markup Markup.
	 * @return array{text: string[], tags: string[]}
	 */
	public static function divide( string $markup ): array {
		$text = preg_split( self::TAG, $markup );
		preg_match_all( self::TAG, $markup, $tags );
		return array(
			'text' => false === $text ? array( $markup ) : $text,
			'tags' => $tags[0] ?? array(),
		);
	}
}
