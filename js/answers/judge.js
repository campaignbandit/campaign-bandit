/**
 * Judging answer rules in the browser (BR-87, decisions 0072 and 0075). The twin of
 * AnswerCondition in PHP: one table of cases, tests/fixtures/answer-cases.json, holds the
 * two together. No DOM here.
 */

/** Any character but a space of some kind, the no-break space included. */
const SOMETHING = /[^\s\p{Z}\uFEFF]/u;

/**
 * One rule: met, not met, or null when it can't be judged.
 *
 * @param {{field: string, operator: string, values: string[]}}            rule    Rule.
 * @param {Object<string, {type: string, value: string|string[]|boolean}>} answers Answers by field key.
 * @return {boolean|null} Judgment.
 */
function judge( rule, answers ) {
	// A field key can be any word, "constructor" too.
	const answer = Object.prototype.hasOwnProperty.call( answers, rule.field )
		? answers[ rule.field ]
		: null;
	// No rule reads a Hidden field, which has no element in the page either.
	if ( ! answer || answer.type === 'hidden' ) {
		return null;
	}
	const { type, value } = answer;
	if ( rule.operator === 'is' || rule.operator === 'is_any_of' ) {
		if ( type !== 'choice' || ! rule.values.length ) {
			return null;
		}
		// Labels, compared exactly. A value that is no option of the field is never met.
		return [].concat( value ).some( ( v ) => rule.values.includes( v ) );
	}
	if ( rule.operator !== 'is_answered' ) {
		return null;
	}
	return typeof value === 'string'
		? SOMETHING.test( value )
		: value === true || value.length > 0;
}

/**
 * Whether every rule is met. A rule that can't be judged counts as met, and the others
 * still apply (decision 0072).
 *
 * @param {Array<Object>} rules   Rules.
 * @param {Object}        answers Answers by field key.
 * @return {boolean} Met.
 */
export const met = ( rules, answers ) =>
	rules.every( ( rule ) => judge( rule, answers ) !== false );

/**
 * The empty value of an answer's type: what a field that is not shown counts as.
 *
 * @param {string|string[]|boolean} value Value.
 * @return {string|string[]|boolean} Empty value.
 */
export function blank( value ) {
	if ( Array.isArray( value ) ) {
		return [];
	}
	return typeof value === 'boolean' ? false : '';
}
