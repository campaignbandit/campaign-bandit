<?php
/**
 * The look of a Choice option that holds an image or a description (BR-88, decision 0071).
 *
 * The runtime carries the form styles every campaign needs and is close to its size
 * limit, so these rules travel with the content of the campaigns that use them. One list
 * serves the package, an inline campaign, the editor's canvas and Compare with draft.
 *
 * WordPress-free.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Forms;

/**
 * Styles for Choice options that hold more than a label.
 */
final class ChoiceCss {

	/** The class on an option that holds an image or a description. */
	public const OPTION = 'cbandit-option--more';

	/** The class on an option that holds an image: a card with the picture on top. */
	public const CARD = 'cbandit-option--card';

	/**
	 * Selector => declarations. Every selector weighs one class, so a campaign's own CSS
	 * for the same class wins: it comes after these.
	 *
	 * A card is the picture, then the box and the label on one line, then the description
	 * under the label. A chip has no visible box, so its card has none either. The picture
	 * is as wide as its card, which has a width of its own, so it keeps its space before it
	 * loads (05 §3). An option without an image keeps its row, on a line of its own.
	 */
	private const RULES = array(
		'.cbandit-option__body'                            => 'display:flex;flex:1 1 auto;flex-direction:column;gap:4px;min-width:0',
		'.cbandit-option__description'                     => 'font-size:.875em;font-weight:400;line-height:1.4',
		'.cbandit-options--images'                         => 'display:grid;grid-template-columns:repeat(auto-fill,minmax(min(140px,100%),1fr));gap:12px',
		':where(.cbandit-options--images) .cbandit-option' => 'grid-column:1/-1;margin:0',
		':where(.cbandit-options--images) .cbandit-chip'   => 'justify-self:start',
		'.' . self::CARD                                   => 'position:relative;display:grid;grid-template-columns:auto minmax(0,1fr);grid-column:auto;align-content:start;align-items:baseline;justify-self:stretch;gap:10px 8px;box-sizing:border-box;max-width:300px;padding:0 12px 12px;border:1px solid #8c8f94;cursor:pointer',
		'.cbandit-option__image'                           => 'display:block;grid-column:1/-1;width:calc(100% + 24px);max-width:none;height:auto;margin:0 -12px',
		':where(.' . self::CARD . ') input'                => 'margin:0',
		':where(.' . self::CARD . '.cbandit-chip) input'   => 'position:absolute;inset:0;opacity:0',
		':where(.' . self::CARD . '.cbandit-chip) .cbandit-option__body' => 'grid-column:1/-1',
		'.' . self::CARD . ':where(:has(input:checked))'   => 'border-color:currentColor;box-shadow:0 0 0 1px currentColor',
	);

	/**
	 * The rules, kept inside one part of the page.
	 *
	 * @param string $scope Selector of that part.
	 */
	public static function rules( string $scope ): string {
		$css = '';
		foreach ( '' === $scope ? array() : self::RULES as $selector => $declarations ) {
			$css .= $scope . ' ' . $selector . '{' . $declarations . '}';
		}
		return $css;
	}

	/**
	 * The rules when this markup needs them, else nothing.
	 *
	 * @param string $markup Rendered content.
	 * @param string $scope  Selector of the part that holds it.
	 */
	public static function for_markup( string $markup, string $scope ): string {
		return str_contains( $markup, self::OPTION ) ? self::rules( $scope ) : '';
	}
}
