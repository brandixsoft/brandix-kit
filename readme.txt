=== Brandix PowerKit - Enterprise Agency Engine ===
Contributors: brandixsoft
Tags: sticky buttons, redirects, cookie consent, smtp, image optimization
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 11.42
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Agency toolkit by Brandix Soft: sticky contact buttons, mobile bottom menu, redirects, custom 404 page, cookie consent, email delivery and more.

== Description ==

Brandix PowerKit bundles the tools Brandix Soft uses on client websites into one plugin. Every module can be switched on or off from Brandix Kit → Modules.

* Sticky contact buttons with a launcher, shapes and animations
* Mobile bottom navigation menu
* Redirect manager and 404 log, with optional 404 → home redirect
* Custom 404 page
* Cookie consent banner with consent log
* Outgoing email via SMTP, Google, Outlook or SMTP2GO, with email logs
* Image optimisation on upload (resize, compress, WebP)
* Text and link replacement, phone number validation for Elementor forms
* Login and activity logs
* String Locator: find text in theme, plugin and core files and in the database (search only)

Updates are delivered from the Brandix Soft GitHub repository.

== Third-party libraries ==

* intl-tel-input 17.0.8 (MIT licence) — https://github.com/jackocnr/intl-tel-input — bundled in assets/intl-tel-input for phone number validation.

== Changelog ==

= 11.42 =
* Restored: Trailing Slash Remover (Brandix Kit → Modules → SEO & URLs). Existing settings are kept.

= 11.36 =
* New dashboard design with an Overview tab: greeting, daily quote, charts for visitors, form entries, emails and blocked IP addresses.
* New: module cards with search and Active / Inactive filters; unsaved changes bar.
* New: cookie-free visitor counter (can be switched off in Modules).
* New: unblock a single IP address from the dashboard.
* Removed: Disable Comments.
* Core File Lockdown now works even when wp-config.php or the host sets DISALLOW_FILE_MODS / DISALLOW_FILE_EDIT to false.

= 11.40 =
* New: Login protection (attempt limit, IP block, failed login log).
* New: Cloudflare Turnstile spam protection for the Brandix Form.
* New: Email failure alert in wp-admin.
* New: Form Submissions CSV export and "Send email again"; separate on/off switch under Logs & Activity.
* New: Header / body / footer code box with cookie consent support.
* New: Local Business schema, safe SVG upload.
* New: Brandix Kit → Tools: settings export / import, compress existing images with backup and restore.
* New: String Locator (search files and database).
* New: Phone validation region setting; recent upload results with Clear Log on the Images tab.
* Fixed: [field id="..."] tags in form emails and auto-replies; auto-reply abuse limits.
* Fixed: Image optimizer not replacing files on hosts that require FTP details.
* Fixed: redirect prompt showing the old URL; Search & Replace removing URL encoding.
* Fixed: sticky button position with the bottom menu and cookie bar.
* Fixed: Form Submissions limited to Editors and Administrators; rejected uploads are deleted; uninstall removes remaining settings.

Note: uploading these files changes the version, so the settings and database check runs once.

= 11.39 =
* Brandix Form: multi-step forms (Step field, progress indicator: numbers / bar / text, Next & Back buttons, per-step validation).
* Brandix Form: HTML field, File Upload field (types, size and count limits, attached to the email), Number min/max, default values.
* Brandix Form: conditional logic (show a field only if another field is / is not / contains / is filled / is empty).
* Brandix Form: Field IDs and [field id="name"] merge tags in subject, message and auto-reply; Cc/Bcc; auto-reply email to the visitor; webhook (Zapier / Make / CRM); hide form after success.
* Brandix Form: hidden fields can capture page URL, page title, referrer, UTM tags, gclid and fbclid (remembered from the landing page).
* Regional phone validation now works on the Brandix Form as well as the Elementor Pro form (browser and server check).
* Elementor Pro form entries can also be saved in Brandix Kit → Form Submissions (Site Builder → Forms).

= 11.38 =
* Site Builder: dynamic tags for free Elementor — Internal Link (pick a page), Site URL + Path, Open Popup, Contact Link (phone/email/WhatsApp), Site Info text (site title, current year, phone…), Site Logo. Links follow the site address, so nothing breaks when moving from staging to live.
* Site Builder: Business Details settings (phone, WhatsApp, email, address) used by the dynamic tags.
* Fixed: Brandix Kit menu opens the main settings again (Site Templates no longer takes the first menu slot).

= 11.37 =
* New Site Builder module (turn on in Modules): header & footer builder with display conditions, sticky/transparent header, popups (click, delay, scroll, exit intent), Brandix Form widget with email + saved submissions, Brandix Nav Menu widget with mobile hamburger, Custom CSS on every Elementor element, site-wide Custom CSS and reusable sections via [bx_template] shortcode. Lets sites run on free Elementor + Hello theme.

= 11.35 =
* Removed the Updates tab from the Brandix Kit dashboard. Updates always come from brandixsoft/brandix-kit and appear on the normal Plugins screen.

= 11.34 =
* Email test failures now show the provider's exact reason (for example SMTP2GO's failure message).

= 11.33 =
* Updates now come from the company repository brandixsoft/brandix-kit (sites still set to the old repo are switched automatically).
* Clearer update errors: shows GitHub's real reason and waits out GitHub rate limits instead of retrying.
* Optional BX_POWERKIT_GH_TOKEN constant for a higher GitHub API limit.

= 11.31 =
* Security and code-quality fixes from a WordPress Plugin Check audit (output escaping, prepared SQL, WordPress file functions).
* Phone validation library is now bundled with the plugin instead of loading from a CDN.
* Maintenance page no longer loads Google Fonts.
* Requires WordPress 6.2 or newer.
