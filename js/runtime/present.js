/**
 * Shows a campaign, with the second script when it holds an answer condition (BR-87,
 * decision 0075). Used for a live campaign and for a preview.
 */
import { show } from './render.js';

/**
 * Load the second script, once for a page.
 *
 * @param {Object}   config Runtime configuration.
 * @param {Document} doc    Document.
 * @return {Promise<Object>} What the script offers; rejects when it can't be loaded.
 */
function answers( config, doc ) {
	return ( config.loading ||= new Promise( ( resolve, reject ) => {
		const script = doc.createElement( 'script' );
		script.onload = () => {
			const api = doc.defaultView.campaignBanditAnswers;
			return api ? resolve( api ) : reject();
		};
		script.onerror = reject;
		script.src = config.answers;
		// A page cached before this release has no address for it.
		return config.answers ? doc.head.append( script ) : reject();
	} ) );
}

/**
 * Show a campaign. Without the script a popup, slide-in or bar does not open. An inline
 * campaign is in the page already, so it is shown as the server wrote it and hidden only
 * once the load has failed: a slow script is still loading.
 *
 * @param {Object}                 deployment Manifest entry.
 * @param {string|Promise<string>} html       Rendered content.
 * @param {Object}                 handlers   Callbacks for show().
 * @param {Element|null}           host       Inline placeholder to fill.
 * @param {Document}               doc        Document.
 * @param {Object}                 config     Runtime configuration.
 * @return {Promise<Object>} Handle from show().
 */
export async function present( deployment, html, handlers, host, doc, config ) {
	const ready = deployment.answers && answers( config, doc );
	const inline = deployment.format === 'inline';
	const [ content, api ] = await Promise.all( [ html, ! inline && ready ] );
	const handle = show( deployment, content, handlers, host, doc );
	const { element } = handle;
	if ( api ) {
		api.bind( element );
	} else if ( ready ) {
		ready
			.then( ( late ) => late.bind( element ) )
			.catch( () => {
				// A form already sent keeps its thank-you.
				element.hidden = ! element.cbanditSent;
			} );
	}
	return handle;
}
