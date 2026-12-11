/**
 * Page rules that carry across sites (decision 0021). No WordPress dependencies, so
 * the rules are unit-tested.
 */

/** The roles every WordPress site has. */
const BUILT_IN_ROLES = [
	'administrator',
	'editor',
	'author',
	'contributor',
	'subscriber',
];

/**
 * Whether a rule names content a client site may not have: a parent page, a category
 * or tag, a custom post type, or a URL path. Front page, search, Page, Post and the
 * like work on every site.
 *
 * @param {Object} rule Rule.
 * @return {boolean} Whether to mark it on a hub.
 */
export function dependsOnSite( rule ) {
	if ( rule.type === 'path' ) {
		return true;
	}
	// A Visitor rule (BR-76) matches a role by its key. WordPress's own five exist on
	// every site; a role a plugin made may not, and a key the site lacks never matches
	// and says nothing — the silent failure requirements/08 exists to remove.
	if ( rule.type === 'visitor' ) {
		return ( rule.value || [] ).some(
			( role ) => ! BUILT_IN_ROLES.includes( String( role ) )
		);
	}
	if ( rule.type !== 'page' ) {
		return false;
	}
	return ( rule.value || [] ).some( ( value ) => {
		const [ kind, type ] = String( value ).split( ':' );
		return (
			kind === 'term' ||
			kind === 'child_of' ||
			( kind === 'singular' &&
				!! type &&
				! [ 'post', 'page' ].includes( type ) )
		);
	} );
}

/**
 * A page's path from its link, relative to the site's home, lowercased, without a
 * trailing slash: `/services`. The same path a site reports for the page.
 *
 * @param {string|undefined} link     Page link.
 * @param {string}           homePath The site's home path, such as `/shop`, or ''.
 * @return {string} Path, or '' without a link.
 */
export function pagePath( link, homePath = '' ) {
	if ( ! link ) {
		return '';
	}
	try {
		const home = homePath.toLowerCase();
		let path = new URL( link ).pathname.toLowerCase().replace( /\/+$/, '' );
		if ( home && path.startsWith( home ) ) {
			path = path.slice( home.length );
		}
		return path || '/';
	} catch {
		return '';
	}
}
