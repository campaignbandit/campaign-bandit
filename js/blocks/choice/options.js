/**
 * Choice options in the editor (BR-88, decision 0067). Mirrors ChoiceOptions in PHP.
 *
 * An option is stored as a string when it holds only a label, and as an object when it
 * holds a description, an image or "chosen by default". Both shapes are read. An option
 * nobody edited keeps the shape it has: every function here returns the other options
 * untouched.
 */

/** Longest a description can be. */
export const MAX_DESCRIPTION = 200;

/**
 * Read a stored option. A string is an option with that label and nothing else.
 *
 * @param {string|Object} raw Stored option.
 * @return {{label: string, description: string, image: Object|null, chosen: boolean}} Option.
 */
export function readOption( raw ) {
	const option = raw && typeof raw === 'object' ? raw : { label: raw };
	const text = ( value ) => ( typeof value === 'string' ? value : '' );
	const image = option.image;
	return {
		label: text( option.label ),
		description: text( option.description ),
		image: image && text( image.url ).trim() ? image : null,
		chosen: option.default === true,
	};
}

/**
 * One option with some of it changed, in the shape to store: a string when only the
 * label is left, else an object.
 *
 * @param {string|Object} raw     Stored option.
 * @param {Object}        changes Any of label, description, image and default.
 * @return {string|Object} Option to store.
 */
export function changeOption( raw, changes ) {
	const next = {
		...( raw && typeof raw === 'object' ? raw : { label: raw } ),
		...changes,
	};
	const read = readOption( next );
	next.label = read.label;
	if ( ! read.description.trim() ) {
		delete next.description;
	}
	if ( ! read.image ) {
		delete next.image;
	}
	if ( ! read.chosen ) {
		delete next.default;
	}
	return next.description || next.image || next.default ? next : read.label;
}

/**
 * The options with one of them changed. Choosing one by default in a single choice
 * takes that mark off the others.
 *
 * @param {Array<string|Object>} options  Stored options.
 * @param {number}               index    Which one.
 * @param {Object}               changes  Changes, as for changeOption().
 * @param {boolean}              multiple Whether visitors can choose several.
 * @return {Array<string|Object>} Options.
 */
export function updateOption( options, index, changes, multiple = false ) {
	return options.map( ( option, i ) => {
		if ( i === index ) {
			return changeOption( option, changes );
		}
		return changes.default && ! multiple && readOption( option ).chosen
			? changeOption( option, { default: false } )
			: option;
	} );
}

/**
 * The options with some added after a row.
 *
 * @param {Array<string|Object>} options Stored options.
 * @param {number}               index   Row they go after.
 * @param {string[]}             labels  Labels to add.
 * @return {Array<string|Object>} Options.
 */
export const insertOptions = ( options, index, labels ) => [
	...options.slice( 0, index + 1 ),
	...labels,
	...options.slice( index + 1 ),
];

/**
 * The options without one of them.
 *
 * @param {Array<string|Object>} options Stored options.
 * @param {number}               index   Which one.
 * @return {Array<string|Object>} Options.
 */
export const removeOption = ( options, index ) =>
	options.filter( ( option, i ) => i !== index );

/**
 * The options with one of them moved. Out of range changes nothing.
 *
 * @param {Array<string|Object>} options Stored options.
 * @param {number}               from    Its place now.
 * @param {number}               to      Its new place.
 * @return {Array<string|Object>} Options.
 */
export function moveOption( options, from, to ) {
	if ( to < 0 || to >= options.length ) {
		return options;
	}
	const next = removeOption( options, from );
	next.splice( to, 0, options[ from ] );
	return next;
}

/**
 * The labels in pasted text, one per line.
 *
 * @param {string} text Text.
 * @return {string[]} Labels.
 */
export const linesOf = ( text ) =>
	text
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean );

/**
 * Which options are chosen when the campaign is shown: the first marked one in a single
 * choice, every marked one when visitors can choose several.
 *
 * @param {Array<string|Object>} options  Stored options.
 * @param {boolean}              multiple Whether visitors can choose several.
 * @return {number[]} Places in the list.
 */
export function chosenOptions( options, multiple ) {
	const chosen = options
		.map( ( option, i ) => {
			const read = readOption( option );
			return read.chosen && read.label ? i : -1;
		} )
		.filter( ( i ) => i >= 0 );
	return multiple ? chosen : chosen.slice( 0, 1 );
}

/**
 * The image to store for a library item: its Medium size, or the full file when the
 * library has no Medium (decision 0071). The numbers are those of that file.
 *
 * @param {Object} item Attachment from the REST API.
 * @return {{url: string, id: number, width: number, height: number}|null} Image, or null when it can't be read.
 */
export function imageOf( item ) {
	const details = item?.media_details || {};
	const medium = details.sizes?.medium;
	const file = medium?.source_url
		? medium
		: { ...details, source_url: item?.source_url };
	const width = Number( file.width ) || 0;
	const height = Number( file.height ) || 0;
	return file.source_url && width && height
		? { url: file.source_url, id: item.id, width, height }
		: null;
}
