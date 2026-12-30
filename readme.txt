=== GetConzent CMP — Cookie Banner & Consent Management ===
Contributors: getonzent_cmp, conzent
Donate link: https://getconzent.com/
Tags: GDPR, CCPA, cookie consent, cookie banner, conzent
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.2.6
License: GPLv3
License URI: http://www.gnu.org/licenses/gpl-3.0.html

GDPR, CCPA & ePrivacy cookie banner with IAB TCF v2.4 and Google CMP support. Self-hosted (OCI) or Cloud.

== Description ==

GetConzent CMP is a WordPress cookie banner and cookie policy generator. IAB/TCF and Google CMP certified — comply with major data protection laws (GDPR, ePrivacy, CCPA, LGPD, etc.).

== 3rd Party Services ==

This plugin connects to an external service to load the consent banner, to verify your website key, and to fetch the website key automatically after activation.

**Conzent Cloud (default):**
By default, the plugin communicates with the Conzent Cloud application at https://app.getconzent.com
- Banner script loaded from: https://app.getconzent.com/c/consent.js
- Website verification API: https://app.getconzent.com/api/v1/verify
- Automatic setup API: https://app.getconzent.com/api/v1/plugin/claim
- Website: https://getconzent.com
- Terms of Service: https://getconzent.com/terms/
- Privacy Policy: https://getconzent.com/privacy/

**Automatic setup:**
When the plugin has no website key, it sends your site's domain, the plugin version and a random one-time token to the automatic setup API. Until setup completes, the site publishes that token at https://your-domain/?conzent_claim=1 so the Conzent server can confirm that the plugin runs on that domain. No personal data, user data or page content is sent. Automatic setup only works for a site that already exists in your Conzent account; it never creates anything. Define CONZENT_AUTO_SETUP as false in wp-config.php to switch it off.

**Self-Hosted (OCI):**
If you operate a self-hosted Conzent OCI instance, you can configure the Server URL in the plugin settings to point to your own server. In this case, all communication occurs with your own infrastructure.

== Key Features == 

– **Automatic scanning**: Single-click automatic scanning and categorization of cookies.

– **Cookie auto-blocking**: Automatically block non-essential cookies to ensure GDPR compliance.

– **Cookie list**: This lets you display the list of cookies neatly in a table on your Privacy & Cookies Policy page by using a shortcode. You can also add new cookies manually, edit existing ones (CookieID, Category, Description, Script URL Pattern), and delete cookies as needed.

– **Preference center**: Offer a second layer of control through a preference center within the banner. Allow site visitors to provide granular consent for specific cookie categories, giving them the choice to opt in or opt-out.

– **Revisit consent button**: Visitors can either permanently dismiss the cookie banner or access it later through a revisit consent button, which can be tailored in terms of color and position.

– **Google Consent Mode support**: Implement Google Consent Mode v2 easily to keep ads effective.

– **Auto-translation**: Auto-translate the banner in 30+ languages as per the user’s browser language.

– **Integration with Conzent Web App**: Free connection with the Conzent web app to access advanced features (cookie scan, consent log, etc.) and manage all settings from your web app account.


== The Conzent GDPR Cookie Consent Plugin Uses The Following Cookie Only ==

– "conzentConsent" – Conzent sets this cookie to remember users' consent preferences so that their preferences are respected on their subsequent visits to this site. It does not collect or store any personal information of the site visitors.


== Setup Guide ==

Our [WordPress cookie plugin user guide](https://conzent.net/installation-guide/#plugins "Help - Installation Guide") will help you set up the plugin on your website.


== Useful links ==

[Plugin FAQ](https://conzent.net/pricing/#faq)
[GDPR cookie consent](https://conzent.net/understanding-gdpr-in-a-nutshell/)
[Cookie Law](https://conzent.net/the-complete-guide-to-ccpa-compliance/)
[Cookie banner guide](https://conzent.net/the-complete-guide-to-cookie-banners/)

== Conzent Cookie banner plugin premium features ==

Access the following features by subscribing to a premium plan (Single, Pro, or Enterprise) on the Conzent web app account. [See all features and compare plans](https://conzent.net/pricing/)

&#9989; **Increased pageviews limit**: Increase your pageviews limit, extending from 100,000 to unlimited.
&#9989; **Enhanced scanning capacity**: Our tool can scan up to 8,000 pages in a single scan.
&#9989; **GDPR/US laws template**: Offer opt-in consent banner for GDPR and opt-out banner for US privacy laws such as CCPA/CPRA.
&#9989; **TCF v2.4 integration**: We seamlessly integrate with TCF v2.4 (and v2.2 / v2.3), the IAB Europe Consent Framework for Publishers. Our registered CMP ID is 446.
&#9989; **Advanced customization**: Customize your banner with advanced design options such as custom CSS to suit your brand's identity.
&#9989; **Popup layout**: Add a cookie notification in the form of a ‘Popup’. 
&#9989; **Geo-targeting banner**: Target your cookie banner based on location, including GDPR banner for Worldwide, EU & UK, and Other countries, as well as CCPA/CPRA banner for Worldwide, United States, and Other countries. 
&#9989; **Scheduled scans**: Set up scans on a schedule that works for you. 
&#9989; **Custom branding**: Add your brand logo to the cookie banner for a personalized touch. 

= NOTE: INSTALLING THIS PLUGIN ALONE DOES NOT MAKE YOUR SITE GDPR AND CCPA COMPLIANT. SINCE EACH SITE USES DIFFERENT COOKIES, YOU NEED TO ENSURE YOU HAVE THE NECESSARY CONFIGURATIONS IN PLACE WITH A SUPPORTING COOKIE NOTICE. = 


== Frequently Asked Questions ==

= The cookie notice header doesn’t work on my browser =
Please report a bug on the support forum. Make sure to include the following information:

* Your URL (We need it to help you!)
* WordPress version (found in the bottom right-hand corner of the dashboard)
* Browser where the issue is observed (e.g., Firefox, Chrome, IE)
* Describe the problem. The more information you provide, the faster we can respond.


= What does this plugin do? =
This WordPress cookie plugin will:

* Add a cookie banner to the top/bottom of all pages on your website, notifying visitors that you have a clearly defined privacy and cookie policy.
* Allow you to record which cookies your site uses and neatly display a list of these cookies. You can add this list to your Privacy Policy page or Cookie Policy page using a shortcode.
Note: If you connect your site to the Conzent web app, you have to replace the shortcode with an HTML code.

= What is a cookie notice? =
A cookie notice, also known as a cookie banner, is a message informing visitors about the site's use of cookies. It typically explains what cookies are, why they are used, and how they affect user privacy. It often includes options for users to consent to or manage cookie preferences, ensuring compliance with privacy laws like the GDPR and CCPA. The goal is to provide transparency and allow users to make informed decisions about their data.

= Do visitors now have to accept/refuse cookies in order to use websites? =
No. Only the ‘Necessary’ cookies will be loaded until the user gives consent.

= Does this plugin stop cookies from being stored? =
Visitors can reject the category of cookies they don't want to be installed. In such cases, all cookies in that category will be blocked for the user.

But if another plugin adds scripts or places a cookie, we have no control. We have no way of knowing what plugins you use or how they work, so blocking or deleting cookies on a WordPress website may break your site. Larger websites with substantial budgets may well invest in such technology, but this plugin aims to help you provide a certain level of compliance without taking drastic action.

= Does this plugin guarantee that I comply with GDPR? =
This plugin can be used to comply with the cookie consent requirements of major data privacy laws such as the GDPR. However, you need to assess your website's use of cookies to confirm that it aligns with GDPR guidelines. If you are seeking specialist legal advice regarding your website, we suggest that you consult a lawyer to understand how you can achieve full GDPR compliance.

= What is GDPR? =
GDPR, or the General Data Protection Regulation, is a comprehensive data protection law in the EU aimed at safeguarding EU individuals' privacy and regulating how organizations handle their personal data. It is also known as DatenSchutz-Grundverordnung or DSGVO in German.

= What is CCPA? =
CCPA is the California Consumer Privacy Act, a law granting California residents more control over their personal information held by businesses. Businesses must be transparent, offer opt-out options, and ensure data security.

= What is GDPR cookie consent? =
GDPR requires websites to obtain explicit consent from users before storing or accessing cookies on their devices. This is known as GDPR cookie consent.

GDPR mandates cookie consent because cookies allow websites to collect data and track users across multiple sessions. Since this impacts user privacy, consent is required before enabling cookies, especially non-essential cookies like analytics, advertisements, etc.

= What is CCPA compliance? =
CCPA Compliance refers to adherence to the California Consumer Privacy Act (CCPA), a law designed to protect the privacy rights of California residents. It mandates that businesses handling the personal information of California residents provide certain rights and protections to those individuals. Compliance involves ensuring that businesses meet the CCPA's requirements regarding data collection and processing.

= Does the plugin block cookies before consent? =
Non-essential cookies are automatically blocked until explicit consent is given by users. Essential or strictly necessary cookies are allowed by default to ensure site functionality.

= Can I export or log user consent as per GDPR requirements? =
Yes, you can export a log of all user cookie consent and preferences related to cookies. This helps meet GDPR compliance needs.

= Can the plugin help me generate a GDPR-compliant cookie policy? =
Yes, we provide an easy wizard to customize and generate a GDPR-compliant cookie policy based on your scanned site cookies.

= How does automatic setup work? =
After activation the plugin asks Conzent for the website key of your domain. To prove that the plugin really runs on your site, it publishes a random one-time token at https://your-domain/?conzent_claim=1 and the Conzent server reads it back before answering. The site must exist in your Conzent account, but the order does not matter: if it does not exist yet, the plugin keeps checking (every 5 minutes for the first hour, every 30 minutes for the rest of the day, then hourly) and configures itself once the site is there. A notice in WordPress admin tells you what it is waiting for. Installs that already hold a website key are never touched.

= Can I turn automatic setup off? =
Yes. Define CONZENT_AUTO_SETUP as false in wp-config.php, or enter a website key by hand on the settings page. Self-hosted installs can pin their server with CONZENT_SERVER_URL in wp-config.php so automatic setup talks to the right server from the first request.

== Installation ==

= Automatic installation =

– Go to **Plugins** from your WordPress dashboard and select **Add New Plugin**.

– Search for “Conzent Cookie Banner” and **Install Now**.

– Click **Activate** to enable the plugin.

= Manual installation =

– Download the Conzent Cookie Banner plugin zip file from the WordPress.org page.

– Go to **Plugins** from your WordPress dashboard and select **Add New Plugin**.

– Click **Upload Plugin** and choose the downloaded zip file.

– Click **Install Now** and after installation, click **Activate Plugin**.

Alternatively, you can upload the zip using the FTP application. Extract the zip file and upload the folder to your **/wp-content/plugins/** directory. Once uploaded, activate the plugin from your WordPress dashboard.

= To connect the plugin to the Conzent web app: =

– Create the site in your Conzent account first (General, then Sites).

– After activation the plugin asks Conzent for the website key of your domain. If the site exists in your account, nothing else is needed and the banner is live within minutes.

– Otherwise the plugin shows a notice and keeps checking on its own: create the site in Conzent and the plugin configures itself within minutes. Retry now on the settings page skips the wait, and you can always enter the website key by hand.

– Automation tools (MainWP, ManageWP, WP-CLI) can install and activate the plugin on many sites in one go; each site picks up its own key. Under WP-CLI, `wp plugin activate getconzent_wp` returns with the result, and `wp conzent status` shows the state.

= Plugin updates =

Every time we update the plugin, you will see a notification on the installed plugins page. You can directly update the plugin from the WordPress dashboard. We recommend keeping the plugin updated to benefit from new functionality and security features.


== Screenshots ==

1. Cookie consent banner web setting on the user-end


== Changelog ==

= 2.2.6 =
* Fixed: plugins that ask the WP Consent API got "yes" for every category on a page view without a click, also from a visitor who had refused or not yet chosen. The consent type is now set on every page view, and a stored choice is passed on again
* A visitor who is not shown the banner, and is therefore granted consent, is now reported as such to the WP Consent API

= 2.2.5 =
* Google's Consent Mode default ("denied") is now also set in the page itself, right before the consent script. When the consent script cannot be fetched (an outage, or a network that blocks it), Google's tags now start as denied instead of with no consent state at all. Other third-party scripts and embeds are not covered by this
* New filter `getconzent_cmp_data_layer` for sites that renamed their Google Tag Manager data layer
* With a strict Content-Security-Policy, the new inline script needs your nonce (WordPress filter `wp_inline_script_attributes`) or its hash. Without either the browser skips it and everything works as in 2.2.4
* The visitor's choice is passed on to the WP Consent API also when the consent script loads after the page's own scripts

= 2.2.4 =
* The loader tag now carries data-no-optimize, data-no-defer, data-cfasync="false" and nowprocket, so LiteSpeed Cache, WP Rocket and Cloudflare Rocket Loader leave it where it is. An optimizer that delayed, deferred or combined the loader set the Consent Mode defaults after the Google tags it exists to gate, and Google Tag Assistant reported "A tag read consent state before a default was set"
* Optimizers that still combine external scripts need an explicit exclusion for consent.js; Compliance → Diagnostics in the Conzent app now names the optimizer and the setting
* The loader tag carries data-plugin="wordpress/<version>", so Compliance → Diagnostics can tell whether the site runs the current plugin release

= 2.2.3 =
* Republished 2.2.2 so WordPress offers the update to every site. No code changes.

= 2.2.2 =
* Fixed: page builders work again. The consent script is no longer printed while you edit with Divi, Elementor, Beaver Builder, Bricks, Oxygen, Breakdance, WPBakery, Brizy, Thrive, Avada, Zion or SiteOrigin, nor in the Customizer preview. These builders edit on the front end, where the script used to load and hold the builder's own scripts
* The script is printed for visitors on the public site only: never in the dashboard, on the login page, in feeds, embeds, REST, AJAX or cron requests
* A builder address only switches the script off for someone logged in who may edit content, so a link with a builder parameter cannot turn consent management off for a visitor
* New filter `getconzent_cmp_should_load` to keep the script off a page of your own or to add a builder the plugin does not know

= 2.2.1 =
* Automatic setup never gives up: a site created in Conzent after the plugin was installed, or un-suspended later, is picked up on the next check without anyone clicking anything (every 5 minutes for the first hour, every 30 minutes for the rest of the day, then hourly)
* Clearing the website key on the settings page starts automatic setup again; only a key typed in by hand switches it off

= 2.2.0 =
* Automatic setup: a site that already exists in your Conzent account receives its website key after activation without anyone opening the settings page. The plugin proves it runs on the domain by publishing a one-time token that the Conzent server reads back
* Existing installs with a website key are not changed
* CONZENT_SERVER_URL in wp-config.php pins the server for self-hosted installs; CONZENT_AUTO_SETUP set to false switches automatic setup off
* WP-CLI commands `wp conzent claim` and `wp conzent status`
* The settings page shows when and how the site was configured and keeps the manual override
* Fixed: the activation check consumed the output buffer for every plugin's activation, not only this one

= 2.1.0 =
* The plugin now prints a single script tag instead of two. The Google Consent Mode defaults moved inside the loader, which sets them itself before any Google tag can initialise
* The loader is no longer async, so the IAB TCF API is available before ad tags ask for it. Ad tags that found no CMP previously fell back to non-personalised ads
* Consent Mode defaults now follow a renamed GTM dataLayer, which the previous inline block could not do

= 2.0.9 =
* WordPress 7.0+ compatibility
* Google Site kit Support

= 2.0.8 =
* Fixed Google Consent Mode defaults being ignored when another plugin or the theme loaded a Google tag first
* Consent Mode defaults are now set inline at the very top of <head>, before any other script

= 2.0.7 =
* Fixed Plugin URI to valid URL
* Fixed grammar and typos in readme
* Added plugin owner to Contributors list

= 2.0.6 =
* Fixed text domain to match plugin slug
* Prefixed all global functions and constants per WordPress coding standards
* Scripts now use wp_enqueue_script instead of direct output
* Reduced tags to 5, shortened short description

= 2.0.0 =
* Improved security: proper input sanitization on all fields
* Improved API verification with timeout handling
* WordPress 6.9.0 compatibility
* Requires PHP 7.4+

= 1.0.12 =
* WordPress 6.8.1 compatibility

= 1.0.11 =
* added WordPress Consent API support

= 1.0.10 =
* WordPress 6.7.2 compatibility
* Changed logo

= 1.0.9 =
* Removed Outbound calling

= 1.0.8 =
* Fixed WP security

= 1.0.7 =
* Fixed WP escaping

= 1.0.6 =
* Fixed encoding

= 1.0.5 =
* Edited the readme with clarification to the 3rd.party services

= 1.0.4 =
* manually get website info by website key
* removed auto fetch website info

= 1.0.3 =
* fixed url issue

= 1.0.2 =
[Compatibility] – Tested OK with WordPress version 6.6
* Improved design & appearance


= 1.0.0 =
* First public release.

== Upgrade Notice ==

= 2.2.6 =
Fixes the WP Consent API reporting consent for visitors who refused or had not chosen. Update if you use the WP Consent API or Site Kit, and clear your page cache.

= 2.2.5 =
Google's tags now start as "denied" even when the consent script cannot be fetched. Clear your page cache after the update.

= 2.2.4 =
Keeps LiteSpeed Cache, WP Rocket and Cloudflare Rocket Loader from delaying or combining the consent script, which made Google Tag Assistant report "A tag read consent state before a default was set". Update if you use a page optimizer.

= 2.2.3 =
Fixes page builders (Divi, Elementor and others) that stopped working while the consent script loaded in the editor. Same code as 2.2.2, which many sites were never offered.

= 2.2.2 =
Fixes page builders (Divi, Elementor and others) that stopped working while the consent script loaded in the editor. Update if you edit with a page builder.

= 2.2.1 =
Automatic setup keeps checking until the site exists in Conzent, so install first and create the site later works. Existing installs with a key are not changed.

= 2.2.0 =
Automatic setup: sites that already exist in Conzent receive their website key without visiting the settings page. Existing installs with a key are not changed.

= 2.0.7 =
Review feedback fixes: valid Plugin URI, grammar corrections, contributor list updated.

= 2.0.6 =
WordPress plugin check compliance fixes: prefixed globals, proper script enqueuing, text domain alignment.

= 2.0.0 =
Major security update. Improved input sanitization, API verification with timeout handling, and PHP 7.4+ requirement. All users should update.

= 1.0.2 =

[Compatibility] – Tested OK with WordPress version 6.6