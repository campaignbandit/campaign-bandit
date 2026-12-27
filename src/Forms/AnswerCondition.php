<?php
/**
 * A block's answer condition: reading its rules and judging them (BR-87, decisions 0066
 * and 0072).
 *
 * WordPress-free: works on a block's attributes in the parse_blocks() shape. It judges
 * whenever it is asked; whether this build runs conditions is `Campaign\Features`, and
 * the callers ask that.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Forms;

/**
 * Reads and judges answer rules.
 *
 * @phpstan-type Rule   array{field: string, operator: string, values: string[]}
 * @phpstan-type Answer array{type: string, value: string|array<int, string>|bool}
 */
final class AnswerCondition {

	/** The block attribute that holds one. The add-on's `Hub\VersionNeeds` looks for it. */
	public const ATTRIBUTE = 'cbanditAnswerCondition';

	/**
	 * The attribute on a block's outer element that holds its rules for the browser
	 * (`AnswerMarkup`, decision 0075). The content policy names it.
	 */
	public const ELEMENT = 'data-cbandit-when';

	public const IS          = 'is';
	public const IS_ANY_OF   = 'is_any_of';
	public const IS_ANSWERED = 'is_answered';

	/**
	 * The rules on a block, in one shape. A condition with no rules is no condition. One
	 * that is there and can't be read gives one empty rule, so the check before publish
	 * can say so (FR-32).
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return array<int, Rule>
	 */
	public static function rules( array $attrs ): array {
		$raw = $attrs[ self::ATTRIBUTE ] ?? null;
		if ( ! is_array( $raw ) || array() === $raw ) {
			return array();
		}
		$list = is_array( $raw['rules'] ?? null ) ? $raw['rules'] : array( null );
		return array_map( array( self::class, 'rule' ), array_values( $list ) );
	}

	/**
	 * Whether some block markup holds a condition. It reads the text and not the blocks,
	 * so it also says yes to a condition with no rules: the browser then loads a script it
	 * does not need, which is the safe mistake (decision 0075).
	 *
	 * @param string $content Block markup, as a version stores it.
	 */
	public static function in( string $content ): bool {
		return 1 === preg_match( '/"' . self::ATTRIBUTE . '"\s*:/', $content );
	}

	/**
	 * Whether every rule is met by the answers so far. A rule that can't be judged counts
	 * as met, and the others still apply: a mistake in a rule never waives a required
	 * field on its own (decision 0072).
	 *
	 * @param array<int, Rule>      $rules   Rules.
	 * @param array<string, Answer> $answers Fields judged so far, by key. One that was not shown has the empty value of its type.
	 */
	public static function met( array $rules, array $answers ): bool {
		foreach ( $rules as $rule ) {
			if ( false === self::judge( $rule, $answers ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether a field type can take an operator (BR-87).
	 *
	 * @param string $type     Field type, as in FormSchema::FIELD_BLOCKS.
	 * @param string $operator Operator.
	 */
	public static function takes( string $type, string $operator ): bool {
		return match ( $operator ) {
			self::IS, self::IS_ANY_OF => 'choice' === $type,
			self::IS_ANSWERED         => 'hidden' !== $type,
			default                   => false,
		};
	}

	/**
	 * Judge one rule: met, not met, or null when it can't be judged.
	 *
	 * @param array<string, mixed>  $rule    Rule.
	 * @param array<string, Answer> $answers Fields judged so far, by key.
	 * @phpstan-param Rule $rule
	 */
	private static function judge( array $rule, array $answers ): ?bool {
		$answer = $answers[ $rule['field'] ] ?? null;
		if ( null === $answer || ! self::takes( $answer['type'], $rule['operator'] ) ) {
			return null;
		}
		$value = $answer['value'];
		if ( self::IS_ANSWERED !== $rule['operator'] ) {
			// Labels, compared exactly. A value that is no option of the field is never met.
			return array() === $rule['values'] ? null : array() !== array_intersect( $rule['values'], (array) $value );
		}
		if ( is_string( $value ) ) {
			// Any character but a space of some kind, the no-break space included.
			return 1 === preg_match( '/[^\s\p{Z}\x{FEFF}]/u', $value );
		}
		return array() !== $value && false !== $value;
	}

	/**
	 * One stored rule. What is missing or of the wrong type reads as empty.
	 *
	 * @param mixed $raw Stored rule.
	 * @return Rule
	 */
	private static function rule( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$values = is_array( $raw['values'] ?? null ) ? $raw['values'] : array();
		return array(
			'field'    => is_string( $raw['field'] ?? null ) ? $raw['field'] : '',
			'operator' => is_string( $raw['operator'] ?? null ) ? $raw['operator'] : '',
			'values'   => array_values( array_filter( $values, static fn ( $value ): bool => is_string( $value ) && '' !== $value ) ),
		);
	}
}
