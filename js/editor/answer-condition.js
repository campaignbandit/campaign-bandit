/**
 * Answer conditions in the editor (BR-87, decisions 0066 and 0072): the attribute that
 * holds one, and how its rules are read and written. Mirrors AnswerCondition in PHP.
 *
 * The free editor registers the attribute and shows no control for it. Without that the
 * block editor would drop a condition from every campaign it opens and saves. The control
 * is the add-on's.
 */
import { addFilter } from '@wordpress/hooks';

export const ATTRIBUTE = 'cbanditAnswerCondition';

const text = ( value ) => ( typeof value === 'string' ? value : '' );
const isObject = ( value ) => !! value && typeof value === 'object';

/**
 * A block type's settings with the attribute, when a campaign may use the block.
 *
 * @param {Object}   settings Block type settings.
 * @param {string}   name     Block name.
 * @param {string[]} allowed  Blocks a campaign may use.
 * @return {Object} Settings.
 */
export function withAttribute( settings, name, allowed ) {
	if ( ! allowed.includes( name ) ) {
		return settings;
	}
	return {
		...settings,
		attributes: {
			...settings.attributes,
			[ ATTRIBUTE ]: { type: 'object' },
		},
	};
}

/**
 * The rules on a block, in one shape. A condition with no rules is no condition. One that
 * is there and can't be read gives one empty rule, which the check before publish names.
 *
 * @param {Object} attributes Block attributes.
 * @return {Array<{field: string, operator: string, values: string[]}>} Rules.
 */
export function readRules( attributes ) {
	const raw = attributes?.[ ATTRIBUTE ];
	if ( ! isObject( raw ) || ! Object.keys( raw ).length ) {
		return [];
	}
	const list = isObject( raw.rules ) ? Object.values( raw.rules ) : [ null ];
	return list.map( ( rule ) => ( {
		field: text( rule?.field ),
		operator: text( rule?.operator ),
		values: isObject( rule?.values )
			? Object.values( rule.values ).filter( text )
			: [],
	} ) );
}

/**
 * The attribute to set on a block for some rules. With none it is undefined, which takes
 * the attribute off the block: a site too old to run conditions is refused any block that
 * has one, an empty one too (decision 0070).
 *
 * @param {Array<Object>} rules Rules.
 * @return {Object} Attributes for setAttributes().
 */
export const ruleAttributes = ( rules ) => ( {
	[ ATTRIBUTE ]: rules.length ? { rules } : undefined,
} );

addFilter(
	'blocks.registerBlockType',
	'campaign-bandit/answer-condition',
	( settings, name ) =>
		withAttribute(
			settings,
			name,
			window.campaignBanditEditor?.campaignBlocks || []
		)
);
