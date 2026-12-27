<?php
/**
 * A Consent block's text as one site shows it (FR-23, BR-21, decision 0074).
 *
 * The page renders a site's own words and fills in its copy variables, so the version's
 * text is not always what the visitor agreed to. This says it the way the page does, from
 * the version and the site's settings and never from the browser.
 *
 * WordPress-free, so the rules are unit-tested.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Forms;

use CampaignBandit\Campaign\CopyVariables;
use CampaignBandit\Campaign\LanguageCopy;

/**
 * Puts a site's words into the Consent fields of a form.
 */
final class ConsentText {

	/**
	 * The form, with each Consent as a site shows it.
	 *
	 * Markup goes first and values second. The other way round, a value such as "ages <18"
	 * would lose everything after the sign. A site's own words hold no markup.
	 *
	 * @param FormSchema           $form     Form.
	 * @param array<string, mixed> $settings Settings as the site runs them: `text` and `variables`.
	 */
	public static function as_shown( FormSchema $form, array $settings ): FormSchema {
		$own    = LanguageCopy::normalise( $settings['text'] ?? null );
		$values = CopyVariables::resolve( is_array( $settings['variables'] ?? null ) ? $settings['variables'] : array() );
		$words  = array();
		foreach ( $form->fields as $i => $field ) {
			if ( 'consent' === $field['type'] ) {
				$plain       = $own[ LanguageCopy::key( $field['text'] ) ] ?? FormSchema::plain( $field['text'] );
				$words[ $i ] = trim( CopyVariables::render( $plain, $values ) );
			}
		}
		return $form->with_consent_words( $words );
	}

	/**
	 * Whether a Consent would show no text with these settings.
	 *
	 * @param FormSchema           $form     Form.
	 * @param array<string, mixed> $settings Settings as the site runs them.
	 */
	public static function is_empty( FormSchema $form, array $settings ): bool {
		return in_array( 'form_consent_no_text', array_column( self::as_shown( $form, $settings )->problems(), 'id' ), true );
	}
}
