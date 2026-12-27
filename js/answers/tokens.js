/**
 * Field tokens in the page (FR-79, BR-89, decision 0077): `{{field:name}}` in the text of
 * the success screen becomes the visitor's own answer once the form is sent.
 *
 * Answers go in as text, never as markup and never into an attribute. Nothing is stored
 * in the browser and nothing is sent.
 */
const FIELD = '[data-field-type]';

/** Where a token is filled: the Success screen block, and the form's own message. */
const PLACES = '[data-cbandit-after],[data-cbandit-success]';

/** Text in these is not text a visitor reads as such. */
const NOT_TEXT = 'textarea,style,script';

/**
 * What looks like a token, as FieldToken::LOOKS in PHP, but for one with a line break in
 * it: that is never allowed, is refused at publish, and stays as typed here. One table of
 * samples, tests/fixtures/token-cases.json, holds the two together. One that names no field
 * of the form prints nothing (BR-89): a site's own words can hold it, and no check has read
 * them.
 */
const TOKEN = /\{\{[ \t]*field:([^{}\r\n]*)\}\}/g;

/**
 * A date the long way in the site's language, or as it was sent when the browser can't
 * format in that language. It can refuse the language's very name: WordPress has
 * `pt_PT_ao90`.
 *
 * @param {string}           value Date, `YYYY-MM-DD`.
 * @param {string|undefined} lang  The site's language.
 * @return {string} Date for a person.
 */
export function longDate( value, lang ) {
	try {
		if ( Intl.DateTimeFormat.supportedLocalesOf( lang ).length ) {
			return new Intl.DateTimeFormat( lang, {
				dateStyle: 'long',
				timeZone: 'UTC',
			} ).format( new Date( value + 'T12:00:00Z' ) );
		}
	} catch {}
	return value;
}

/**
 * The words the visitor saw for an option. The value is the version's label; a site's own
 * words are in the text beside it (BR-88).
 *
 * @param {Element} el    The Choice field.
 * @param {string}  label The label that was sent.
 * @return {string} Words.
 */
function optionWords( el, label ) {
	const input = [ ...el.querySelectorAll( 'input,option' ) ].find(
		( one ) => one.value === label
	);
	const words = input?.matches( 'option' )
		? input
		: input?.closest( 'label' )?.querySelector( '.cbandit-option__text' );
	return words ? words.textContent.trim() : label;
}

/**
 * What a token prints for a field.
 *
 * @param {Element}                 el    The element with the field's type.
 * @param {string|string[]|boolean} value What was sent.
 * @param {string|undefined}        lang  The site's language.
 * @return {string} Text; '' for no answer, and for a Consent, which is none to show.
 */
function printed( el, value, lang ) {
	const type = el.getAttribute( 'data-field-type' );
	if ( type === 'consent' || ! value ) {
		return '';
	}
	if ( type === 'choice' ) {
		return []
			.concat( value )
			.map( ( label ) => optionWords( el, label ) )
			.join( ', ' );
	}
	return type === 'date' ? longDate( value, lang ) : String( value );
}

/**
 * Fill every token on a campaign's success screen, once. Everything is worked out before
 * anything is written: an answer that looks like a token is not filled in turn.
 *
 * @param {Element}          root Campaign element, holding the values sent as `cbanditSent`.
 * @param {string|undefined} lang The site's language.
 */
export function fill( root, lang ) {
	if ( root.cbanditFilled ) {
		return;
	}
	root.cbanditFilled = true;

	const answers = new Map();
	root.querySelectorAll( FIELD ).forEach( ( el ) => {
		const key = el.getAttribute( 'data-field-key' );
		// A field that was not shown was not sent.
		if ( Object.prototype.hasOwnProperty.call( root.cbanditSent, key ) ) {
			answers.set( key, printed( el, root.cbanditSent[ key ], lang ) );
		}
	} );

	const writes = [];
	root.querySelectorAll( PLACES ).forEach( ( place ) => {
		// 4 is NodeFilter.SHOW_TEXT.
		const walker = root.ownerDocument.createTreeWalker( place, 4 );
		for ( let node = walker.nextNode(); node; node = walker.nextNode() ) {
			const text = node.data.replace(
				TOKEN,
				( token, key ) => answers.get( key.trim() ) ?? ''
			);
			if (
				text !== node.data &&
				! node.parentElement.closest( NOT_TEXT )
			) {
				writes.push( [ node, text ] );
			}
		}
	} );
	writes.forEach( ( [ node, text ] ) => {
		node.data = text;
	} );
}
