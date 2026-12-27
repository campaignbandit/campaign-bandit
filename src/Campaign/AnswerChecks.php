<?php
/**
 * The checks on answer conditions before a publish (FR-32, FR-78, BR-87).
 *
 * WordPress-free. Reads the conditions and fields FormSchema found, and never the blocks,
 * so there is one place that knows where the form is.
 *
 * @package CampaignBandit
 */

namespace CampaignBandit\Campaign;

use CampaignBandit\Forms\AnswerCondition;
use CampaignBandit\Forms\FormSchema;

/**
 * Finds the answer rules that can never work. All of them are errors.
 *
 * @phpstan-import-type Rule from AnswerCondition
 * @phpstan-import-type BlockCondition from FormSchema
 * @phpstan-type Problem array{id: string, severity: string, message: string, args: array<int, string>}
 */
final class AnswerChecks {

	/**
	 * Every problem, condition by condition, in and outside the form.
	 *
	 * @param FormSchema $form The campaign's form.
	 * @return array<int, Problem>
	 */
	public static function problems( FormSchema $form ): array {
		$fields = array_column( $form->fields, null, 'key' );
		$found  = array();
		foreach ( $form->conditions as $condition ) {
			$block = self::block( $condition );
			if ( '' !== $condition['place'] ) {
				// It has to go, so what its rules say does not matter.
				$found[] = self::problem( 'answer_place', 'The block “%s” can’t have an answer condition. The Form block, a block that contains it and the Success screen block always show. Remove the condition.', array( $block ) );
				continue;
			}
			foreach ( $condition['rules'] as $rule ) {
				$problem = self::rule_problem( $rule, $fields, $condition, $block );
				if ( null !== $problem ) {
					$found[] = $problem;
				}
			}
		}
		return $found;
	}

	/**
	 * The first thing wrong with a rule, or null.
	 *
	 * @param array<string, mixed>                $rule      Rule.
	 * @param array<string, array<string, mixed>> $fields    The form's fields by key.
	 * @param array<string, mixed>                $condition The condition it is in.
	 * @param string                              $block     The block's name.
	 * @phpstan-param Rule           $rule
	 * @phpstan-param BlockCondition $condition
	 * @return Problem|null
	 */
	private static function rule_problem( array $rule, array $fields, array $condition, string $block ): ?array {
		if ( '' === $rule['field'] ) {
			return self::problem( 'answer_empty', 'The answer condition on “%s” has a rule with no field. Choose a field, or remove the rule.', array( $block ) );
		}
		$field = $fields[ $rule['field'] ] ?? null;
		if ( null === $field ) {
			return self::problem( 'answer_missing_key', 'The answer condition on “%1$s” reads the field key “%2$s”, which the form does not have.', array( $block, $rule['field'] ) );
		}
		$name = FormSchema::name( $field );
		if ( ! AnswerCondition::takes( $field['type'], $rule['operator'] ) ) {
			return self::problem( 'answer_operator', 'The answer condition on “%1$s” asks something the field “%2$s” can’t answer. “Is” and “is any of” read a Choice field. “Is answered” reads any field but a Hidden one.', array( $block, $name ) );
		}
		if ( $condition['field'] && ! in_array( $rule['field'], $condition['before'], true ) ) {
			return self::problem( 'answer_order', 'The answer condition on “%1$s” reads the field “%2$s”, which does not come before it in the form. A field can depend only on fields before it.', array( $block, $name ) );
		}
		if ( AnswerCondition::IS_ANSWERED === $rule['operator'] ) {
			return null;
		}
		if ( array() === $rule['values'] ) {
			return self::problem( 'answer_empty', 'The answer condition on “%1$s” has a rule on the field “%2$s” with no value. Choose a value, or remove the rule.', array( $block, $name ) );
		}
		$unknown = array_values( array_diff( $rule['values'], $field['options'] ) );
		return array() === $unknown ? null : self::problem( 'answer_value', 'The answer condition on “%1$s” looks for “%2$s”, which is not an option of the field “%3$s”.', array( $block, implode( '”, “', $unknown ), $name ) );
	}

	/**
	 * A block's name for a person: a field's label, or the kind of block it is.
	 *
	 * @param array<string, mixed> $condition Condition.
	 * @phpstan-param BlockCondition $condition
	 */
	private static function block( array $condition ): string {
		if ( '' !== $condition['label'] ) {
			return $condition['label'];
		}
		return self::kind( $condition['block'] );
	}

	/**
	 * The kind of block for a person, such as "Heading".
	 *
	 * @param string $name Block name.
	 */
	public static function kind( string $name ): string {
		$kind = ucfirst( str_replace( '-', ' ', (string) substr( (string) strrchr( '/' . $name, '/' ), 1 ) ) );
		return match ( $kind ) {
			'Success' => 'Success screen',
			// Text outside any block, which WordPress shows as a Classic block.
			''        => 'Classic',
			default   => $kind,
		};
	}

	/**
	 * One problem.
	 *
	 * @param string             $id      Check ID.
	 * @param string             $message Message with placeholders.
	 * @param array<int, string> $args    What fills them.
	 * @return Problem
	 */
	private static function problem( string $id, string $message, array $args ): array {
		return array(
			'id'       => $id,
			'severity' => PrePublishChecks::ERROR,
			'message'  => vsprintf( $message, $args ),
			'args'     => $args,
		);
	}
}
