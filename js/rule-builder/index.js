/**
 * The rule builder on its own, for the add-on's Conditions screen (decisions 0037, 0053).
 *
 * Saved conditions are the add-on's, and so is the screen that manages them: it moved
 * there with its site definitions, so the WordPress.org plugin no longer ships it. What
 * that screen builds rules with is this plugin's rule builder, the same one the campaign
 * editor uses. The add-on cannot import from this plugin, so the builder is put on the
 * page beside the editor's helpers, as references and nothing else. Add rather than
 * rename: renaming breaks an installed add-on.
 */
import { ConditionBuilder, SiteContent } from '../editor/conditions';
import { HelpTip } from '../editor/ui';
import '../editor/editor.css';

window.campaignBandit = window.campaignBandit || {};
window.campaignBandit.rules = { ConditionBuilder, SiteContent, HelpTip };
