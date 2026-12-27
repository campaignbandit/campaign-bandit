=== Campaign Bandit ===
Contributors: dragcampaignbandit
Tags: popup, lead generation, forms, block editor, campaigns
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Build popups and inline forms with the block editor, target them by page and device, and keep every lead in your own WordPress.

== Description ==

**Campaign Bandit asks you to use the editor you already know.**

A campaign is a popup or an inline block, built in the WordPress block editor with the same groups, headings, images, buttons and columns you use on every page. No separate designer, no shortcode soup, no second interface with its own idea of what a column is. If you can build a page, you can build a popup — and it will look like the rest of your site, because it is made of the same things.

Leads go into your own database. Not ours, not anybody's. There is no account to create, no API key to paste, and no service to sign up for.

= Ready to get started? =

* [campaignbandit.com](https://campaignbandit.com/?utm_source=wordpress-org&utm_medium=readme&utm_campaign=description) – what it does, and who it is for
* [Documentation](https://campaignbandit.com/docs/?utm_source=wordpress-org&utm_medium=readme&utm_campaign=description) – setup, targeting, forms and delivery
* [How it works](https://campaignbandit.com/how-it-works/?utm_source=wordpress-org&utm_medium=readme&utm_campaign=description) – the short version, with pictures
* [Pricing](https://campaignbandit.com/pricing/?utm_source=wordpress-org&utm_medium=readme&utm_campaign=description) – what the paid add-on costs, if you ever want it

= Design it with blocks, not with a form builder =

Open a campaign and you are in Gutenberg. Use core blocks for the layout and Campaign Bandit's own blocks for the parts a form needs: email, text, long text, phone, date, choice and consent fields. Design a thank-you screen that replaces the form once somebody sends it, so the moment after conversion is designed rather than default.

Eight starter patterns ship with the plugin — four image-led, four type-only — so the first campaign is a few edits rather than a blank canvas.

= Say exactly where and when it shows =

* **Page rules** – the front page, a single post or page, a child of a chosen page, or a URL path with wildcards
* **Device rules** – mobile, tablet or desktop
* **Triggers** – after a number of seconds, or when somebody clicks a link or button you choose
* **Frequency** – the same visitor sees a campaign at most once every seven days
* **Page exclusions** – the login and admin pages are left alone unless you say otherwise, and the cart and checkout too when WooCommerce is running

Rules that depend on the visitor are decided in the browser, so a cached page cannot freeze one visitor's campaign for everyone else. Rules that depend on the page are decided on the server, so a page that can never match renders nothing at all.

= Keep every lead, and prove where it came from =

Leads land in **Campaign Bandit › Leads** with the campaign and version that produced them. Filter by campaign or date, search by name or email, export the lot as CSV. Each lead carries the consent text that was on screen when it was submitted, so you can show what somebody actually agreed to.

= Your visitors' data stays on your site =

This is the part most popup plugins cannot say plainly, so here it is in full:

* Campaign Bandit calls **no external service** of its own beyond checking for its own updates, which names only the plugin and its version and sends nothing about your site or your visitors. Nothing about your visitors leaves your site unless you connect it to a hub yourself (see **External services** below)
* **No account**, no API key, no sign-up
* IP addresses are **never stored**
* Visitor state — which campaigns somebody has seen or dismissed — lives in their own browser, not on your server, and holds no personal data
* Leads are included in WordPress's own personal data **export and erase** tools
* Leads are deleted automatically after a retention period you choose
* If your site uses a consent tool, Campaign Bandit reads it: the WP Consent API, Complianz, CookieYes and Cookiebot. Campaigns still show, because showing a campaign needs no consent — what waits is recording where a lead came from

Two optional things reach outside your site, both described under **External services** below, and both are off until you turn them on: a country database download, and a connection to a hub. The update check described there is on, like WordPress's own.

= Everything above is in the free plugin =

No trial, no expiry, no feature locked behind a key, no nag to upgrade before you can finish what you started. The free plugin is the whole product for one site.

= Campaign Bandit Pro, if you outgrow it =

A separate add-on, sold at [campaignbandit.com](https://campaignbandit.com/pricing/?utm_source=wordpress-org&utm_medium=readme&utm_campaign=pro) and not required for anything above. It adds:

* **Slide-ins and sticky bars** alongside popups and inline campaigns
* **Scroll, exit intent, hover and custom event triggers**
* **Scheduling, URL parameter and country rules**, several rule sets, and saved conditions you reuse across campaigns
* **Webhook delivery** to your CRM, Zapier or Make, with retries and a delivery log that shows every attempt
* **Configurable frequency**, priority between campaigns, and suppression after a dismissal or a conversion

For agencies, the Agency plans add a hub that runs campaigns across client sites from one WordPress — publishing to chosen sites, per-site settings, and every lead from every site in one place. That is what [campaignbandit.com/for-agencies](https://campaignbandit.com/for-agencies/?utm_source=wordpress-org&utm_medium=readme&utm_campaign=agencies) is about.

== Installation ==

1. Upload the ZIP under **Plugins › Add New › Upload Plugin**, then activate it. Updates arrive in the usual place, from the plugin's own releases at github.com/campaignbandit/campaign-bandit/releases.
2. Go to **Campaign Bandit › Campaigns** and choose **New campaign**.
3. Start blank or pick a starter pattern, then design it in the block editor.
4. Set where it shows under **Display conditions**, and when under **Triggers**.
5. Publish. The campaign goes live on your site.

Leads arrive under **Campaign Bandit › Leads**. There is nothing else to configure and nothing to connect.

== Frequently Asked Questions ==

= Do I need an account anywhere? =

No. The plugin works entirely on your own site and never asks you to register for anything.

= Where are leads stored? =

In your own WordPress database, in the plugin's own table. Export them as CSV whenever you like. They are included in WordPress's personal data export and erase tools, and deleted automatically after a retention period you choose.

= Does it slow my site down? =

The front-end script is about 15 KB gzipped, and it loads once you have published a campaign, connected the site to a hub, or opened a preview link. A site that has done none of those loads nothing at all. A campaign with blocks that show only for certain answers, or with an answer repeated on its thank-you screen, loads about 1.6 KB more. Inline campaigns go further: a page whose rules can never match renders no markup for it.

It keeps loading after you pause a campaign, and that is deliberate. On a site with page caching, a page cached while nothing was live would otherwise have no way to learn that you have published something since, and would go on showing the old state until the cache expired.

= Does it work with caching? =

Yes. Rules that depend on the visitor are decided in the browser, so a cached page cannot freeze one visitor's campaign for everybody else.

= Will it respect my cookie consent tool? =

Yes. Campaign Bandit reads the WP Consent API and several consent plugins directly. Campaigns still show, because showing a campaign needs no consent; what waits is recording which campaign and which source a lead came from.

= Can I style the popup to match my theme? =

It is built from your theme's own blocks, so it inherits your theme's styles by default, and you change anything you like in the block editor as you would on a page.

= Which formats does the free plugin have? =

Popups (modal) and inline campaigns. Slide-ins and sticky bars are in the paid add-on.

= Can I send leads to my CRM or to Zapier? =

Not with the free plugin, which stores leads on your site and exports CSV. Webhook delivery, with retries and a delivery log, is in the paid add-on.

= I run sites for clients. Can I manage all of them from one place? =

That is what the Agency plans are for: one WordPress acts as a hub and publishes campaigns to connected client sites, which run this free plugin. See [campaignbandit.com/for-agencies](https://campaignbandit.com/for-agencies/?utm_source=wordpress-org&utm_medium=readme&utm_campaign=faq).

= Where do I report a bug or ask for a feature? =

The free plugin's source is at [github.com/campaignbandit/campaign-bandit](https://github.com/campaignbandit/campaign-bandit), and issues there are read.

== Screenshots ==

1. A campaign is built in the block editor, with the same blocks you use on every page. The sidebar holds everything that decides how it behaves.
2. Display conditions: say where a campaign shows, and leave the login and admin pages alone — and the cart and checkout too, when WooCommerce is running.
3. Leads land in your own WordPress, with the campaign and version that produced them. Filter by campaign or date, search by name or email, export as CSV.
4. The dashboard: live campaigns, views, conversions and leads over the last seven days.
5. Every campaign in one list, with its format, published version, status and how it is doing.

== External services ==

Out of the box Campaign Bandit sends nothing about your site or your visitors anywhere. It makes one request of its own, the update check below. Two optional features reach outside your site, and each is off until you turn it on.

= The update check =

The plugin is not on WordPress.org, so it checks the plugin's own releases for a newer version instead: at most twice a day, when WordPress checks for updates, it downloads a small public file that names the latest version, from the plugin's releases on GitHub (github.com/campaignbandit/campaign-bandit/releases). The request names only the plugin and its version. It carries nothing about your site, your visitors or your leads; GitHub sees your server's IP address, as with any download. A newer version is offered on the Plugins screen and is installed only when you, or WordPress's automatic updates if you turned them on for this plugin, choose to.

GitHub's terms of service: https://docs.github.com/site-policy/github-terms/github-terms-of-service
GitHub's privacy statement: https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement

= The country database =

Under Campaign Bandit › Settings › Visitors, at “Country comes from”, you can choose to use a country database, and only then does the site download one file from DB-IP:

* Service: DB-IP (https://db-ip.com), the free IP to Country Lite database.
* When: after you turn the setting on, and once a month after that, from your server on a scheduled task.
* What is sent: nothing but the request for the file itself. No visitor data, no site data, no identifiers.
* What is stored: the database is kept in your uploads folder and used on your own server to turn a visitor's IP address into a country code. The IP address itself is never stored.
* Turning the setting off deletes the downloaded database.
* Terms: https://db-ip.com/tos.php ; privacy policy: https://db-ip.com/privacy.php ; the database is used under the Creative Commons Attribution 4.0 licence (https://creativecommons.org/licenses/by/4.0/).

Without this setting, country targeting uses a country header when your host or CDN already sends one, and nothing is downloaded.

= A connection to a hub =

A hub is another WordPress site, run by you or by an agency you work with, that publishes campaigns to this one. It is not a service run by the authors of this plugin, and this plugin never contacts one on its own. The connection exists only after you pair the site yourself under Campaign Bandit › Settings › Connection, using a pairing key the hub's owner gives you and you paste in. The key contains the hub's address.

* Service: the hub whose pairing key you pasted, at the address in that key. Nothing else is contacted.
* When: about every five minutes while the site is connected, and shortly after a lead is submitted.
* What is sent about your site: its address, the plugin version, which campaign features that version can run, the PHP and WordPress versions, its timezone, whether a page cache is on, which cookie consent tool it runs, whether your host sends a country header, and counts of leads waiting to be sent. Also its public structure, so campaigns can be targeted: the names of public post types, of public taxonomies and their terms, and the titles and addresses of published pages. No drafts, no private content, no users.
* What is sent about your visitors: **every lead submitted on this site**, in full. That is the form fields (which usually include a name and an email address), the consent text and choices, the page it was submitted on, UTM values and where the visit came from, and which campaign showed and why. Daily totals of views and conversions for each campaign are sent too; those are counts and identify nobody. IP addresses are not sent, because they are never stored.
* What is received: campaigns, their settings and their images. Images are downloaded once from the hub into your uploads folder, so visitors never load anything from the hub.
* Disconnecting, under Campaign Bandit › Settings › Connection, stops all of it at once.
* Terms and privacy: a hub is operated by whoever gave you the pairing key, so their terms and privacy policy apply to what it receives. If your visitors' leads go to a hub, say so in your own privacy policy. The software a hub runs is described at https://campaignbandit.com/for-agencies/ ; its publisher's terms are at https://campaignbandit.com/terms/ and privacy policy at https://campaignbandit.com/privacy/ .

== Development ==

The JavaScript in `build/` is compiled and minified. The source it is built from ships beside it, in `js/`, so every line of this plugin can be read as it was written:

* `js/runtime/` — the front-end runtime
* `js/editor/` — the campaign editor
* `js/blocks/` — the form blocks
* `js/rule-builder/` — the display conditions editor, on its own
* `js/explain/` — works out which campaign a page would show and why, using the runtime's own rule code. This plugin does not load it; it is built here because that is where the rule code lives

PHP is in `src/`, autoloaded by namespace, and is not minified or obfuscated anywhere. The source also lives at [github.com/campaignbandit/campaign-bandit](https://github.com/campaignbandit/campaign-bandit).

= Images =

The four photographs the starter patterns use, in `patterns/images/`, were generated for this plugin by its author with Claude, an AI tool. They contain no third-party material and are released under the same licence as the plugin, GPLv2 or later.

== Changelog ==

= 1.0.5 =
* Choice field: an option can have a description, an image and "Chosen by default". An option with an image shows as a card, and a dropdown shows labels only and opens on its default. Options you already have are not changed.
* A block can show only for certain answers, such as a field that appears when a visitor picks one option. A field that was not shown is not required and its value is not stored. This plugin shows and hides the blocks on its own; the control that sets which answers is in the paid add-on.
* The thank-you screen can repeat what the visitor answered: write {{field:name}} in its text, with the field's key. The Success screen block lists the tokens your form has.
* A Consent block that was not shown reads "Not shown" on the lead, in the CSV, in the new-lead email and in a personal data export.
* A new lead stores the consent words the visitor saw: the site's own words when it has them, with its copy variables filled in. Before, the lead, its email, the CSV and the webhook held the campaign's original text, with a copy variable as typed. Leads already stored are not changed.
* On sites connected to a hub, update this plugin on each site. Updating only the hub changes nothing for the leads its sites forward.
* Two changes can stop a publish that passed before. A Consent block that shows no text is refused, also when that is because its copy variable has no value. And {{field:...}} is refused anywhere but in the text of the thank-you screen, or when the form has no such field. Versions already published keep running.
* {{field:name}} is also refused when it names a Consent or a Hidden field, even in the text of the thank-you screen. A campaign that already has one can be published on 1.0.4. After this update its next publish is refused until the token is removed, and versions already published keep running.
* An answer is no longer dropped when the option's label holds a copy variable.
* A campaign with blocks for certain answers, or with {{field:name}}, loads a second small script, about 1.6 KB gzipped. On a page that was cached before this update, such a campaign stays off until that page's cache refreshes, or the page keeps showing the campaign's previous version. If the script cannot load, the campaign does not show.
* A connected site now tells its hub that it can run the new Choice options, blocks for certain answers and {{field:name}}. Update this plugin on every connected site: a hub keeps a campaign that uses one of them from a site on an older version.
* If you use the paid add-on, update it to 1.4.0 at the same time.

= 1.0.4 =
* A campaign can have only one form. A draft that holds a second Form block is refused at publish: "A campaign can have only one form. Keep one Form block and remove the others." Before, such a campaign published, and what visitors typed in the second form was lost. The editor never offered a second form; a draft could get one another way, such as from an assistant.
* Versions already published are not changed. A draft that holds two forms cannot be published again until one is removed.
* A connected site tells its hub which newer campaign features its version can run, so the hub never sends it a campaign it cannot show. This version reports none. "A connection to a hub", above, lists it.
* Not in this release: Choice options with a description and an image, blocks shown only for certain answers, and a visitor's own answer in the thank-you text. They are being built.
* If you use the paid add-on, update it to 1.3.0 at the same time.

= 1.0.3 =
* Connecting to a hub: a site that gets no answer from the hub in time keeps its pairing key, and Settings › Connection offers Try again, which sends the same pairing. Before, the key was spent and the site needed a new one from the hub.
* A site the hub has no seat for returns to standalone and says why. Try again works once a seat is free, until the key expires.
* "Check again" on Dashboard › Updates asks for the latest release. Before, a release published in the last 12 hours stayed hidden until the saved answer expired.
* A campaign's own CSS now outweighs the plugin's layout rules for a bar's panel and close button and for a form's fields with a single class.
* Each option of a Choice field has its text in an element of its own, `.cbandit-option__text`, so a campaign's CSS can style it apart from the box.
* Countdown: unit labels can be short (days, hrs, min, sec), and a colon can stand between the numbers. Both are chosen in the editor of the paid add-on, 1.2.0 or later. A countdown already live keeps its look. Each unit carries its name as `data-unit` on the part as well as on its number.
* The line under a form that says it is sending, or what went wrong, is smaller than the theme's paragraph text.
* The Success screen block's description says what it replaces: every block beside it in the same parent, and nothing outside that parent.

= 1.0.2 =
* Fix: a campaign created or edited by an assistant (through the paid add-on's AI access) kept every character it was sent. Before, each backslash was lost: a stylesheet written on several lines broke, one double quote in it reset every setting of the campaign to the defaults, and a campaign made from some starter patterns came out with broken class names. The editor was never affected.
* Do not undo an assistant edit until Campaign Bandit is updated to 1.0.2: on 1.0.1, Undo loses the backslashes of the draft it puts back. Once updated, Undo puts back intact a draft that was saved in the editor before the assistant changed it. What an assistant saved before this update stays as it was saved, and needs sending again.
* A second copy of the plugin in another folder no longer stops the site. It shows a notice naming both folders instead.

= 1.0.1 =
* Security: a copy variable placed in a link's address is now checked like any other address, so it cannot become a `javascript:` link. Content already published is written again once, on the update.
* Updates now come from the plugin's own releases on GitHub (github.com/campaignbandit/campaign-bandit/releases). The plugin is not on WordPress.org.
* The audit log words the actions the paid add-on records (Assistant changes, autopilot, stopping and resuming every campaign on a site, and assistant connections), and has an area for assistant connections.
* A person with no display name is named by their login in the audit log and wherever the add-on names them.
* Install this version together with add-on 1.0.5 or later. An older add-on fails on a hub's Site screen beside it.

= 1.0.0 =
* First release.
