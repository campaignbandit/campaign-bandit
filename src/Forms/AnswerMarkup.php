<?php
/**
 * Answer conditions in the rendered campaign: each block's rules and its starting state,
 * on the block's outer element (BR-87, decisions 0066 and 0075).
 *
 * A block whose condition is not met is out of the layout from the moment the campaign is
 * shown, so the renderer says so in the markup and no script has to run first. The rules
 * travel with it for the browser, which judges again whenever an answer changes.
 *
 * Everything but `render()` is WordPress-free and works on the parse_blocks() shape. The
 * form is read through `FormSchema` and nowhere else.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Forms;

/**
 * Marks blocks with their starting state, and writes it when they are rendered.
 *
 * @phpstan-import-type Rule from AnswerCondition
 * @phpstan-import-type Answer from AnswerCondition
 */
final class AnswerMarkup {

	/**
	 * Set on a block only while its campaign is rendered: whether it starts shown or
	 * hidden. Never stored, and one that arrives in content is taken off.
	 */
	public const STATE = 'cbanditAnswerState';

	public const SHOWN  = 'shown';
	public const HIDDEN = 'hidden';

	/**
	 * The answers a form has when the campaign is shown: nothing typed, nothing ticked,
	 * and each Choice with the options chosen by default (BR-88). A field that is not
	 * shown counts as not answered for the rules after it, as it does on the server.
	 *
	 * @param FormSchema $schema The campaign's form.
	 * @return array<string, Answer>
	 */
	public static function starting( FormSchema $schema ): array {
		$answers = array();
		foreach ( $schema->fields as $field ) {
			$value = SubmissionValidator::blank( $field );
			if ( 'choice' === $field['type'] && AnswerCondition::met( $field['rules'], $answers ) ) {
				$value = $field['multiple'] ? $field['chosen'] : ( $field['chosen'][0] ?? '' );
			}
			$answers[ $field['key'] ] = array(
				'type'  => $field['type'],
				'value' => $value,
			);
		}
		return $answers;
	}

	/**
	 * The same blocks, each one that holds a condition marked with its starting state.
	 *
	 * The Form block, a block around it and the Success screen block may not hold a
	 * condition (FR-78), so none is marked there and nothing is written for them. A
	 * block that holds a field is judged by the fields before it, as the server judges
	 * the field; any other block may read every field.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>>
	 */
	public static function marked( array $blocks ): array {
		$schema  = FormSchema::from_blocks( $blocks );
		$answers = self::starting( $schema );
		$states  = array();
		foreach ( $schema->conditions as $condition ) {
			if ( '' !== $condition['place'] ) {
				$states[] = null;
				continue;
			}
			$known    = $condition['field'] ? array_intersect_key( $answers, array_flip( $condition['before'] ) ) : $answers;
			$states[] = AnswerCondition::met( $condition['rules'], $known ) ? self::SHOWN : self::HIDDEN;
		}
		$next = 0;
		return self::mark( $blocks, $states, $next );
	}

	/**
	 * Mark one level of blocks, and what is inside them. `FormSchema` lists the
	 * conditions in the order the blocks are met here: a block before the blocks inside it.
	 *
	 * @param array<int, array<string, mixed>> $blocks Blocks.
	 * @param array<int, string|null>          $states Starting state by the condition's place in the list; null for none.
	 * @param int                              $next   The next condition's place.
	 * @return array<int, array<string, mixed>>
	 */
	private static function mark( array $blocks, array $states, int &$next ): array {
		foreach ( $blocks as $i => $block ) {
			$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
			unset( $attrs[ self::STATE ] );
			if ( array() !== AnswerCondition::rules( $attrs ) ) {
				if ( null !== ( $states[ $next ] ?? null ) ) {
					$attrs[ self::STATE ] = $states[ $next ];
				}
				++$next;
			}
			$blocks[ $i ]['attrs'] = $attrs;
			if ( is_array( $block['innerBlocks'] ?? null ) && array() !== $block['innerBlocks'] ) {
				$blocks[ $i ]['innerBlocks'] = self::mark( $block['innerBlocks'], $states, $next );
			}
		}
		return $blocks;
	}

	/**
	 * A block's rules as the value of its element's attribute: JSON the browser reads.
	 *
	 * Copy variables are filled in the whole rendered HTML, attributes included
	 * (`PackageWriter::filtered()`). A rule compares with an option's label as the version
	 * has it, so `{{` in a value is written another way and stays as typed, the way
	 * `FormBlocks::option_value()` keeps it in the option's own value. Two braces in a
	 * row are never JSON's own, so this touches only what is inside a string.
	 *
	 * @param array<int, Rule> $rules Rules.
	 */
	public static function attribute( array $rules ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress-free; the rules are strings in one shape.
		$json = json_encode( array_values( $rules ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
		return str_replace( '{{', '\u007b\u007b', false === $json ? '[]' : $json );
	}

	/**
	 * Write a marked block's rules and starting state on its outer element. A
	 * `render_block` filter, added only while a campaign is rendered for a visitor or a
	 * preview (`PackageWriter::content_markup()`): the editor and Compare with draft show
	 * every block.
	 *
	 * A block that renders nothing, such as a Hidden field, has no element to carry them
	 * and needs none: the server judges it, and no rule reads it.
	 *
	 * @param string               $html  Rendered block.
	 * @param array<string, mixed> $block Parsed block.
	 */
	public static function render( string $html, array $block ): string {
		$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
		$state = $attrs[ self::STATE ] ?? null;
		$rules = AnswerCondition::rules( $attrs );
		if ( ! in_array( $state, array( self::SHOWN, self::HIDDEN ), true ) || array() === $rules || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag() ) {
			return $html;
		}
		$tags->set_attribute( AnswerCondition::ELEMENT, self::attribute( $rules ) );
		if ( self::HIDDEN === $state ) {
			$tags->set_attribute( 'hidden', true );
		}
		return $tags->get_updated_html();
	}
}
