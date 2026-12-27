/**
 * The second script's entry point (decision 0075). The runtime loads it only with a
 * campaign that holds an answer condition or a field token, and calls it through this one
 * object. The site's language, for a date, is in the page's configuration (decision 0077).
 */
import { bind, sent } from './answers.js';

const lang = () => window.campaignBanditConfig?.lang;

window.campaignBanditAnswers = {
	bind: ( root ) => bind( root, lang() ),
	sent: ( root ) => sent( root, lang() ),
};
