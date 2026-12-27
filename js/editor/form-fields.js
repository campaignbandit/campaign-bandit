/**
 * The campaign's form in the editor: its fields, in order (BR-87, "Where it reads the
 * form"). The editor's only reader of the form, and the twin of FormSchema in PHP: one
 * table of cases, tests/fixtures/form-fields.json, holds the two together.
 */
import { readOption } from '../blocks/choice/options';
import { readRules } from './answer-condition';

const FORM = 'campaign-bandit/form';
const SUCCESS = 'campaign-bandit/success';

/** Field types by block name, as in FormSchema::FIELD_BLOCKS. */
const FIELD_BLOCKS = {
	'campaign-bandit/text': 'text',
	'campaign-bandit/long-text': 'long_text',
	'campaign-bandit/email': 'email',
	'campaign-bandit/phone': 'phone',
	'campaign-bandit/date': 'date',
	'campaign-bandit/choice': 'choice',
	'campaign-bandit/consent': 'consent',
	'campaign-bandit/hidden': 'hidden',
};

const text = ( value ) => ( typeof value === 'string' ? value : '' );

/**
 * The first Form block, searching nested blocks.
 *
 * @param {Array<Object>} blocks Blocks.
 * @return {Object|null} Form block.
 */
function findForm( blocks ) {
	for ( const block of blocks ) {
		const found =
			block.name === FORM ? block : findForm( block.innerBlocks || [] );
		if ( found ) {
			return found;
		}
	}
	return null;
}

/**
 * The fields among some blocks, with the rules of the blocks around them.
 *
 * @param {Array<Object>} blocks Blocks inside the form.
 * @param {Array<Object>} around Rules of the blocks around these.
 * @return {Array<Object>} Fields.
 */
function read( blocks, around ) {
	return blocks.flatMap( ( { name, attributes = {}, innerBlocks = [] } ) => {
		const type = FIELD_BLOCKS[ name ];
		const rules = [ ...around, ...readRules( attributes ) ];
		const field = {
			key: text( attributes.fieldKey ),
			type,
			label: text( attributes.label ),
			// Consent is required unless the editor turns that off.
			required:
				type === 'consent'
					? attributes.required !== false
					: attributes.required === true,
			// The labels are the values (BR-88).
			options: ( Array.isArray( attributes.options )
				? attributes.options
				: []
			)
				.map( ( option ) => readOption( option ).label )
				.filter( Boolean ),
			multiple: attributes.multiple === true,
			rules,
		};
		return [ ...( type ? [ field ] : [] ), ...read( innerBlocks, rules ) ];
	} );
}

/**
 * The fields of the campaign's form: key, type, label, required, options, whether several
 * can be chosen, and every rule that has to be met for the field to be shown.
 *
 * @param {Array<Object>} blocks The campaign's blocks, from the block editor.
 * @return {Array<Object>} Fields in form order; empty when there is no form.
 */
export const formFields = ( blocks ) =>
	read( findForm( blocks )?.innerBlocks || [], [] );

/**
 * Where a block sits, for an answer condition on it (BR-87). As FormSchema works it out:
 * `place` says why the block can't have a condition ("form" for a Form block,
 * "around_form" for a block that contains one, "success" for the Success screen block), or
 * is empty when it can. `field` is true for a field of the campaign's form and for a block
 * that holds one. `before` has the key of every field of the form that comes before it.
 *
 * Nothing in this plugin asks. It is here because this file is the editor's only reader of
 * the form, and the add-on's control needs the answer (decision 0078).
 *
 * @param {Array<Object>} blocks   The campaign's blocks, from the block editor.
 * @param {string}        clientId The block.
 * @return {{place: string, field: boolean, before: string[]}|null} Null when it is not there.
 */
export function conditionPlace( blocks, clientId ) {
	const form = findForm( blocks );
	const before = [];
	let found = null;

	const walk = ( list, inside ) => {
		const holds = { form: false, field: false };
		for ( const block of list ) {
			const isForm = block.name === FORM;
			const isField = inside && !! FIELD_BLOCKS[ block.name ];
			const earlier = [ ...before ];
			if ( isField ) {
				before.push( text( block.attributes?.fieldKey ) );
			}
			const inner = walk(
				block.innerBlocks || [],
				inside || block === form
			);
			const field = isField || inner.field;
			if ( ! found && block.clientId === clientId ) {
				let place = '';
				if ( isForm ) {
					place = 'form';
				} else if ( inner.form ) {
					place = 'around_form';
				} else if ( block.name === SUCCESS ) {
					place = 'success';
				}
				found = { place, field, before: earlier };
			}
			holds.form = holds.form || isForm || inner.form;
			holds.field = holds.field || field;
		}
		return holds;
	};

	walk( blocks, false );
	return found;
}
