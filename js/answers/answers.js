/**
 * Answer conditions in the page (BR-87, decision 0075): blocks show and hide as the
 * visitor answers. The server has already written the starting state into the markup, so
 * nothing here runs before a campaign is seen.
 *
 * Answers stay in the page: nothing is stored in the browser and nothing is sent.
 */
import { fieldValue } from '../runtime/forms.js';
import { blank, met } from './judge.js';
import { fill } from './tokens.js';

const WHEN = 'data-cbandit-when';
const FIELD = '[data-field-type]';

/**
 * A block's rules, from its element.
 *
 * @param {Element} el Element.
 * @return {Array<Object>} Rules; none when they can't be read, which shows the block.
 */
function rulesOf( el ) {
	try {
		return JSON.parse( el.getAttribute( WHEN ) );
	} catch {
		return [];
	}
}

/**
 * Show or hide a block. One that hides drops the errors inside it, so a field does not
 * come back with an old one. What was typed stays.
 *
 * @param {HTMLElement} el   Element.
 * @param {boolean}     show Whether it is shown.
 */
function toggle( el, show ) {
	if ( ! show && ! el.hidden ) {
		el.querySelectorAll( '[aria-invalid]' ).forEach( ( control ) =>
			control.removeAttribute( 'aria-invalid' )
		);
		el.querySelectorAll( '.cbandit-error' ).forEach( ( error ) => {
			error.textContent = '';
			error.hidden = true;
		} );
	}
	el.hidden = ! show;
}

/**
 * Judge every condition in a campaign against what its form holds now, in one pass in
 * document order, as the server does: a block that holds a field reads the fields before
 * it, and a field that is not shown counts as not answered for the rules after it. Every
 * other block reads all of them.
 *
 * @param {Element} root Campaign element.
 */
export function judgeAll( root ) {
	const answers = {};
	const out = new Map();
	const later = [];
	root.querySelectorAll( `[${ WHEN }],${ FIELD }` ).forEach( ( el ) => {
		const isField = el.matches( FIELD );
		if ( el.hasAttribute( WHEN ) ) {
			if ( isField || el.querySelector( FIELD ) ) {
				out.set( el, met( rulesOf( el ), answers ) );
			} else {
				later.push( el );
			}
		}
		if ( isField ) {
			const type = el.getAttribute( 'data-field-type' );
			let value = fieldValue( el, type );
			for ( let at = el; at && at !== root; at = at.parentElement ) {
				if ( out.get( at ) === false ) {
					value = blank( value );
				}
			}
			answers[ el.getAttribute( 'data-field-key' ) ] = { type, value };
		}
	} );
	later.forEach( ( el ) => out.set( el, met( rulesOf( el ), answers ) ) );
	out.forEach( ( show, el ) => toggle( el, show ) );
}

/**
 * Judge the blocks inside the Success screen against the answers as they were sent. The
 * rest of the campaign stays as the send left it: the blocks beside the Success screen
 * are hidden by the send, with the same attribute, and must not come back.
 *
 * Then fill the field tokens (BR-89). The runtime shows the thank-you after this and
 * catches nothing, so whatever goes wrong while filling stops here: the lead is stored,
 * and a visitor who reads a token as typed still reads the thank-you (decision 0077).
 *
 * @param {Element} root   Campaign element, holding the values sent as `cbanditSent`.
 * @param {string}  [lang] The site's language.
 */
export function sent( root, lang ) {
	const answers = {};
	root.querySelectorAll( FIELD ).forEach( ( el ) => {
		const key = el.getAttribute( 'data-field-key' );
		const type = el.getAttribute( 'data-field-type' );
		// A field that was not shown was not sent.
		answers[ key ] = {
			type,
			value: root.cbanditSent[ key ] ?? blank( fieldValue( el, type ) ),
		};
	} );
	root.querySelectorAll( `[data-cbandit-after] [${ WHEN }]` ).forEach(
		( el ) => toggle( el, met( rulesOf( el ), answers ) )
	);
	try {
		fill( root, lang );
	} catch {}
}

/**
 * A bar pushes the page by its own height (FR-22), which changes with its blocks.
 *
 * @param {HTMLElement} root Campaign element.
 */
function pushPage( root ) {
	if ( root.classList.contains( 'cbandit-bar' ) && root.offsetHeight ) {
		root.ownerDocument.documentElement.style[
			root.classList.contains( 'cbandit-bar-top' )
				? 'paddingTop'
				: 'paddingBottom'
		] = root.offsetHeight + 'px';
	}
}

/**
 * Start judging a campaign that was just put in the page.
 *
 * @param {Element} root   Campaign element.
 * @param {string}  [lang] The site's language.
 */
export function bind( root, lang ) {
	// An inline campaign is shown while this script loads, so it can be sent by now.
	if ( root.cbanditSent ) {
		sent( root, lang );
		return;
	}
	const judge = () => {
		if ( ! root.cbanditSent ) {
			judgeAll( root );
			pushPage( root );
		}
	};
	// A typed field changes when the visitor leaves it, a Choice or a Consent at once.
	root.addEventListener( 'change', judge );
	// Leaving with Tab: the browser picks the next control before the field changes, so a
	// field that this answer shows would be passed over.
	root.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Tab' ) {
			judge();
		}
	} );
	// Before the runtime reads the form, which listens on the document.
	root.addEventListener( 'submit', judge );
	judge();
}
