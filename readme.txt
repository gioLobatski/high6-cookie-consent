=== High6 Cookie Consent ===
Contributors: high6-gio
Tags: cookie consent, gdpr, cookie banner, consent mode, cookie notice
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Free, self-contained GDPR cookie consent. Banner, preference center, script auto-blocking, first-party cookies, consent logging — no cloud, no paywall.

== Description ==

High6 Cookie Consent is a complete GDPR/ePrivacy consent solution that runs 100% on your own server. Every feature works out of the box — there is no account to connect, no cloud dashboard, and no premium tier.

= Features =

* **Consent banner + preference center** — Accept All / Reject All / Customize with equal prominence (ICO-compliant), 4 banner positions, fully customizable texts and colors.
* **Generates its own first-party cookies** — no third-party consent domains:
    * `h6cc_consent` — JSON payload with consent version, timestamp, anonymous ID, and per-category choices.
    * `h6cc_consent_{category}` — simple `yes`/`no` cookies per category (readable by caches, Varnish, or server code).
    * `h6cc_consent_id` — anonymous UUID v4 identifying the consent record.
* **5 consent categories** — Necessary, Preferences, Analytics, Marketing, Embedded Content. Enable/disable and edit each one.
* **Automatic script & iframe blocking** — known trackers (Google Analytics, GTM, Meta Pixel, TikTok, Hotjar, Clarity…) and embeds (YouTube, Vimeo, Google Maps, Spotify…) are neutralized until consent. Add your own `pattern|category` rules in the admin.
* **Embed placeholders** — blocked iframes show an "Accept & show content" placeholder, so visitors can grant just that category inline.
* **Google Consent Mode v2** — default-denied signals before gtag/GTM load, updated instantly on user choice.
* **Local consent logging** — anonymized proof of consent (salted IP hash, consent ID, choices, version) stored in your own database, with CSV export. No data ever leaves your server.
* **Consent versioning & expiry** — bump the consent version to re-ask every visitor after a policy change; consent auto-expires (default 365 days).
* **Shortcodes** — `[h6cc_cookie_policy]`, `[h6cc_settings_link]`, `[h6cc_consent_status]`.
* **Developer API** — PHP: `h6cc_has_consent( 'analytics' )`. JS: `window.h6ccConsent.has('analytics')`, `.openPreferences()`, `.withdraw()`, plus a `h6cc:consent` DOM event.

= Manual script blocking =

Wrap any script yourself to gate it behind a category:

`<script type="text/plain" data-h6cc-category="analytics" src="https://example.com/tracker.js"></script>`

Exclude a tag from auto-blocking with `data-h6cc-ignore`.

= Conditional PHP loading =

`if ( h6cc_has_consent( 'marketing' ) ) { /* print pixel */ }`

== Installation ==

1. Upload the `high6-cookie-consent` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins screen.
3. Go to **Cookie Consent** in the admin menu to configure the banner, categories, and blocking rules.
4. (Optional) Add `[h6cc_cookie_policy]` to your cookie policy page and `[h6cc_settings_link]` to your footer.

== Frequently Asked Questions ==

= Does this send data to any external service? =

No. Consent is stored in first-party cookies in the visitor's browser and (optionally) logged to a table in your own WordPress database.

= How do I force everyone to re-consent? =

Bump the "Consent version" in General settings (e.g. 1.0 → 1.1). All stored consents with the old version are invalidated and the banner reappears.

= How do I read consent from my theme or another plugin? =

PHP: `h6cc_has_consent( 'analytics' )`. JavaScript: `window.h6ccConsent.has( 'analytics' )` or listen for the `h6cc:consent` event on `document`.

= Where is the consent log? =

Cookie Consent → Consent Log tab. You can export it as CSV. IPs are stored only as salted SHA-256 hashes.

== Changelog ==

= 1.0.0 =
* Initial release: banner, preference center, first-party consent cookies, script/iframe auto-blocking, embed placeholders, Google Consent Mode v2, local consent log with CSV export, shortcodes, PHP/JS API.
