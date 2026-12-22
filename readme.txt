=== Bugbottle ===
Contributors: mahope
Tags: bug report, feedback, screenshot, support, qa
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

In-app bug reports that arrive with the evidence attached: the page, the console errors, the element, and optionally a picture.

== Description ==

Error trackers catch what throws. They cannot catch what merely looks wrong, and they never tell you what the person was doing when it did. "The save button does nothing" is not a report anyone can act on.

Bugbottle puts a small report panel on your site and receives what it sends. Every report arrives with the page and the viewport, the console errors from just before, the element the reporter pointed at, a short timeline of what they did, and optionally a picture of what they were looking at. Reports are stored as a private post type in wp-admin and can be emailed on.

Nothing leaves your site. There is no vendor in the middle, no dashboard to log into and no account to create: reports are rows in your database and files in your uploads directory. The plugin makes no outbound HTTP requests of any kind, and the bundled JavaScript contacts nothing but your own site.

The panel speaks Danish, English, Swedish, Norwegian, German, Dutch, French and Spanish, and follows your site language by default. Colour, position, brand name and logo are on the settings screen.

= What a report contains =

* The URL, the page title and the viewport size.
* The browser and platform, from the user agent string.
* The browser language, the time zone, the screen size, the colour scheme, whether the browser thought it was online, and the connection type - each of them only when the browser had an answer.
* Console errors captured from just before the panel was opened, with up to ten stack frames on an uncaught error. A frame is a file and a position; no source text is ever read or sent.
* Requests that failed or were slow, as method, URL, status and duration. Never a body and never a header, in either direction.
* A CSS selector for the element the reporter pointed at.
* A short breadcrumb trail: clicks, navigations and form submits.
* Optionally, what the page cost - largest contentful paint, layout shift, interaction to next paint, time to first byte, the load events, long tasks and, in Chrome, the JavaScript heap.
* Optionally, the key names in localStorage and sessionStorage with the length of each value, and the names of the cookies. Names only, never values, and never a cookie value at all. Off unless you turn it on.
* The reporter's own description, and their name and email if they gave them.
* Optionally a contact line - how the reporter says you can reach them. Off unless you turn it on, and it is personal data you asked for: it is kept where the rest of the report is kept and it goes when the report goes.
* Optionally a picture of the page, when you have turned Screenshots on and the reporter leaves the box ticked. They see it first and can mark it before it is sent. Off unless you turn it on, and before version 0.4.1 the plugin could not take one at all.
* Notes the reporting library wrote about the report itself, never the reporter. There is one of them today: a report the browser had to keep while it was offline, and could not keep in full, is stored without its picture and says so. The report screen shows those lines above the evidence, so a reader who sees no picture is told why before they go looking for one.

None of the context facts says more about the person than the user agent already does, and nothing beyond that list is collected: no canvas fingerprint, no font enumeration, no device enumeration.

One thing the library can send is deliberately not kept: the session replay, an rrweb recording of the last seconds before the report. Post meta is the wrong place for a megabyte of nested JSON and nothing in wp-admin can play one back, so a report that arrives with one is stored without it and is never refused for carrying it.

= Screenshots and privacy =

A screenshot of your site contains whatever the reporter could see: somebody else's name, an order, a half-written message. That is why Screenshots is off until you turn it on - leaving it off is a complete answer, because the renderer is not even loaded and the panel does not offer a picture.

If you do turn it on: the plugin keeps screenshots out of the media library, writes them under a random name in `wp-content/uploads/bugbottle/` with an `.htaccess` deny rule, and serves them back only through a route that requires the `manage_options` capability.

The `.htaccess` rule only works on Apache. On nginx, add the deny yourself:

`location ~* /wp-content/uploads/bugbottle/ { deny all; }`

What was typed into a field is replaced with bullets before the picture is taken and put straight back afterwards. Mark anything else that must stay out of it with `data-bugbottle-mask` to bullet its text, or `data-bugbottle-block` to cover it entirely. Nothing else is hidden.

The panel tells the reporter what the picture may contain, next to the checkbox. If you reword it, keep it saying so.

The reporting library publishes a privacy checklist - the questions to answer before you turn screenshots on - at https://bugbottle.dev/docs/privacy-checklist/ and, in Danish, https://bugbottle.dev/da/privatliv/.

= For developers =

Four filters, `bugbottle_show_panel`, `bugbottle_panel_config`, `bugbottle_rate_limit` and `bugbottle_rate_window`, and one action, `bugbottle_report_stored`, fired after a report is saved. The REST route is `POST /wp-json/bugbottle/v1/report`.

= Source and licence =

This plugin is developed on GitHub at https://github.com/mahope/bugbottle-wordpress and is licensed GPL-2.0-or-later. See the panel itself at https://bugbottle.dev.

The bundled library is bugbottle 1.1.0.

It bundles the official build of the bugbottle library (https://github.com/mahope/bugbottle), unmodified, as `assets/bugbottle.js`. It also bundles `assets/bugbottle-screenshot.js`, which is that library's `bugbottle/html-to-image` entry built together with html-to-image (https://github.com/bubkoo/html-to-image, MIT, copyright W.Y.) by `bin/build-screenshot-bundle.sh`; it is loaded only when the Screenshots setting is on. Both files are MIT-licensed; the notice is in `assets/LICENSE-bugbottle.txt`. MIT is GPL-compatible, so the plugin as a whole is distributable under the GPL.

== Installation ==

1. In wp-admin, go to **Plugins -> Add New**, search for "Bugbottle", then install and activate.
2. Or upload the zip: **Plugins -> Add New -> Upload Plugin**, choose the file, install and activate.
3. Go to **Bug reports -> Settings** and set an email recipient, or plan to read the reports in wp-admin instead.

There is no build step and no Composer requirement. The plugin is PHP and three JavaScript files, one of which is only loaded when Screenshots is on.

Updating replaces the plugin directory. Reports and settings live in the database and survive it. Deleting the plugin removes them; see the FAQ.

== Frequently Asked Questions ==

= Does the plugin send anything to a third party? =

No. There is no outbound HTTP request anywhere in the plugin, no analytics, no telemetry, no phone-home and no account. The bundled `assets/bugbottle.js` posts reports to your own site's REST route and contacts nothing else, and `assets/bugbottle-screenshot.js` draws the page into a canvas in the browser and contacts nothing at all. Reports are rows in your database; screenshots are files in your uploads directory.

= Does the panel actually take a screenshot? =

Since 0.4.1, yes - if you turn it on. Tick **Screenshots** under **Bug reports -> Settings**. Versions 0.1.0 to 0.4.0 could not: the bundled panel build carries no renderer, so it hid the screenshot row and every report arrived without a picture, whatever the settings screen implied. Turning the setting on loads a second script, `assets/bugbottle-screenshot.js`, about 15 kB (6 kB over the wire), on every page the panel is on; leaving it off loads nothing extra.

= What are the four privacy rules for screenshots? =

The first answer is that they are off until you turn them on: with the setting off, the renderer is not loaded and no report can carry a picture at all. If you do turn them on, four things follow.

1. **Screenshots are kept out of the media library.** They are written to `wp-content/uploads/bugbottle/` under a random name, never registered as attachments, and the directory ships with an `.htaccess` deny rule. That rule only works on Apache; on nginx, add `location ~* /wp-content/uploads/bugbottle/ { deny all; }` yourself.
2. **They are served back only through an authenticated route.** `GET /wp-json/bugbottle/v1/screenshot/<id>` requires `manage_options`. The `<id>` is the report, and the file name is looked up from that row rather than taken from the request, so an id cannot be used to walk the directory.
3. **What was typed is hidden before the picture is taken.** Fields, textareas and `contenteditable` regions are bulleted for the length of one render and put straight back. Mark anything else with `data-bugbottle-mask` or `data-bugbottle-block`. Nothing else is hidden.
4. **Say so before the picture is taken.** The panel says it, in the note next to the checkbox, not in a policy nobody opens. If you reword that text, keep it saying it.

= Can the reporter tell me how to reach them? =

Yes, if you ask. **Contact field** under **Bug reports -> Settings** has three states: do not ask, ask, and ask but refuse to send without an answer. On, the panel puts one field under the message. Nothing checks what is typed - "ring me on 12345678" is a good answer to "how do we reach you" - and the line is stored with the report, shown on the report screen, and rendered as a Contact row in the Markdown summary.

When the line looks like an email address, the notification email is sent with it as `Reply-To`, so hitting reply answers the reporter. When it does not, the line is in the body and no header is set: `Reply-To` takes an address or nothing.

It is off by default for two reasons. Asking somebody for an address is a promise to answer, and that promise is yours to make; and what they type is personal data you asked for. It is kept where the rest of the report is kept, it goes when you delete the report, and everyone who can read a report can read it.

= What happens when I delete a report? =

The report is deleted with everything stored about it, contact line included, and its screenshot file is deleted from the server. There is no trash and it cannot be undone, so WordPress asks first. Delete one report with the link under its title, or several with the bulk action. If the server is not allowed to delete the file, the report stays and the screen says so.

Version 1.0.0 and earlier had no way to delete a report in wp-admin, and left the file behind when something else deleted one. Such files stay in `wp-content/uploads/bugbottle/` until you remove them or delete the plugin.

= Does it work with the WordPress tools for personal data? =

Yes. **Tools -> Export Personal Data** and **Tools -> Erase Personal Data** include the reports of the person with that email address: those they sent while logged in, and those with the address in the contact line. An address that is only mentioned in the message does not count. Erasing deletes the reports whole, with their screenshots. The export has everything stored about a report except the picture; it says when there is one.

= What happens when I delete the plugin? =

Deleting it from the Plugins screen removes everything it stored: the settings, all reports, and the folder `wp-content/uploads/bugbottle/` with the screenshots. On a multisite network that covers every site, except one where another copy of the plugin is active. If you have put files of your own in that folder, they are left there. Deactivating or updating the plugin removes nothing.

= How do I see what a report looks like before anybody has sent one? =

Press **Send a test report** under **Bug reports**. The button is there as long as there are no reports. It creates a sample report and, if reports are emailed as they arrive, emails it.

= Can visitors who are not logged in send reports? =

Not by default. Turn it on under **Bug reports -> Settings**; anonymous reports are then rate-limited to ten an hour per IP address. Requiring people to be signed in is worth considering: an anonymous screenshot is one nobody can be asked about later.

= Does it work with a page cache? =

Yes. A page for a visitor who is not logged in carries no nonce, so a report sent from a page the cache has kept for days is accepted. Version 1.0.0 and earlier put a nonce on those pages, and WordPress refused the report with a 403 once it had expired. Clear the page cache after updating, so the old pages are gone.

= Is there a limit for logged-in users? =

Yes, ten reports in ten minutes per user. After that the route answers 429 with a `Retry-After` header until the ten minutes are over. Developers can change it with the `bugbottle_rate_limit` and `bugbottle_rate_window` filters.

= Can I show the panel to some roles only? =

Yes. Tick them under **Roles** in **Bug reports -> Settings**. With none ticked, which is the default, every logged-in user sees it. People who do not see the panel do not load its scripts either. Visitors who are not logged in are covered by their own setting.

= Can I make the endpoint refuse reports that were not signed? =

Yes, but read what it is first. Put one or more keys in "Signing key(s)" under **Bug reports -> Settings** and the route then requires an `X-Bugbottle-Signature` header computed over the raw request body with one of them. **A key that is sent to the browser is public** - it is in the page source, so anyone who wants it has it. Signing raises the cost of posting junk from a script that has not read your page. It is spam deterrence beside the rate limit, it is not authentication, and it does not secure the endpoint.

One key per line is how a key is rotated: add the new one, wait for cached pages carrying the old one to expire, then remove the old one.

The bundled panel signs what it sends, so filling the setting in is all there is to it. Anything else that posts to the route - your own form, a script - has to compute the same digest or it is refused too.

The offline queue signs too. A report it kept through an outage is signed at the moment it is delivered rather than at the moment it was written, so its timestamp is inside the five-minute window the route allows and it is accepted rather than refused.

= What is the "Timings and storage snapshot" setting? =

Two things a report can carry, both off by default. The timings are the ones a Web Vitals report shows: largest contentful paint, cumulative layout shift, interaction to next paint, time to first byte, the load events, long tasks and, on Chrome, the JavaScript heap. Two of them are simplifications and the library says so: the layout shift is the sum of the shifts, and the interaction figure is the worst interaction rather than a percentile.

The storage snapshot is the part to read twice. It lists the **key names** in localStorage and sessionStorage with the **length** of each value, and the **names** of the cookies. It never records a value, and never a cookie value at all. That is still not nothing - a key called `impersonating_user` is a fact about the visit - so turn it on when you are debugging state and leave it off the rest of the time.

= Can people report by shaking their phone? =

Yes, with "Shake to report" turned on: three shakes inside a second open the panel, and there is a three-second pause afterwards so one gesture opens one panel. It is off by default.

On iPhone and iPad, Safari reports no motion until the visitor has agreed to it, and it will only ask from a button the visitor pressed. This plugin never puts that prompt up for you. If you want the gesture on iOS, call `window.bugbottle.requestShakePermission()` from a button of your own; everywhere else the gesture works as soon as you tick the box.

= Where do the emails come from? =

`wp_mail`, so whatever SMTP plugin the site already has handles delivery. The mail has a button that opens the report in wp-admin, and its plain-text part is the report as Markdown, ready to paste into an issue. It never links the screenshot itself: that route wants an administrator's session, so a link to it in an inbox would only answer 401.

= I get no emails. What do I do? =

Press **Send test mail** under **Bug reports -> Settings**. If WordPress cannot send it, a notice shows the reason. If it can and nothing arrives, look in the spam folder; an SMTP plugin usually fixes that. If the test mail arrives but reports do not, check that "Email on submit" is ticked, and that WP-Cron runs: on servers without PHP-FPM or LiteSpeed it sends the mail.

= Can I use my own button instead of the floating one? =

Yes. Put a CSS selector for it in "Trigger selector" on the settings screen. Leave it empty for the floating button.

= Does it need Composer or a build step? =

No. Composer is used only for the checks run while developing; the shipped plugin is PHP and three JavaScript files.

== Screenshots ==

1. The report panel on the front end, open, with the console errors and the element the reporter pointed at already collected.
2. The reports list in wp-admin, filtered by status.
3. A single report: the summary, the environment, the console errors and the screenshot.
4. The settings screen: language, colour, position, branding, the keyboard shortcut, the contact field, the evidence switches, screenshots, the timings and storage snapshot, shake to report, signing keys and the email recipient.

== Changelog ==

= Unreleased =

**Added**

* **A "Send test mail" button** on the settings screen.
* **A mail that fails shows a notice** with the reason, on the dashboard and on the plugin's screens. It used to fail without a word.
* **Reports can be deleted**, one at a time or several with a bulk action. The screenshot file goes with the report. Until now the readme said that contact details disappear with the report, but wp-admin had no way to delete one.
* **Export and Erase Personal Data** under Tools find reports by the reporter's email address.
* **Logged-in users have a rate limit**: ten reports in ten minutes per user, where there was none. The new filters `bugbottle_rate_limit` and `bugbottle_rate_window` change it, for visitors who are not logged in too.
* **New "Roles" setting** for which logged-in users see the panel. None ticked, the default, is all of them, as before.
* The empty reports list says where the panel is, links to the settings and can send a test report.
* A Settings link on the Plugins screen.

**Changed**

* **The notification is an HTML mail** with a button that opens the report, readable in light and dark mode. The Markdown it used to be is now its plain-text part.
* The notification is sent after the reporter has been answered, so a slow mail server no longer slows them down. On servers without PHP-FPM or LiteSpeed, WP-Cron sends it.
* **Deleting the plugin now removes what it stored**: the settings, all reports and the screenshot folder. Deactivating and updating remove nothing.
* The settings screen says "Settings saved." A value that cannot be used gets an error message of its own and the setting keeps its old value. Before, a mistyped colour became the default and a mistyped email address was emptied, without a word.
* A logo URL without `https://` in front is refused, where it used to be saved with `http://` added.
* A report over a limit is answered with 429 and a `Retry-After` header.
* The title is the first column in the reports list, so a phone shows it. It used to show only the type.
* The scripts load with `defer`, so they no longer hold up the page. The code that mounts the panel moved from the page into `assets/mount.js`. A theme with an inline script that uses `window.bugbottle` while the page loads has to wait for `DOMContentLoaded`.
* The bundled library is bugbottle 1.1.0. The panel stays inside a phone's screen with the picture editor open, text typed while a screenshot is being taken is no longer lost, and one unanswered request no longer blocks the offline queue. The confirmation names the report's number.

**Fixed**

* **A report lost what the browser recorded when any of it had a quotation mark or a backslash in it**, such as the console output. Backslashes in the message were lost too. Reports stored before the update stay as they are.
* A site name with an ampersand read `&amp;` in the mail.
* **Reports from visitors who are not logged in failed with a 403 on cached pages.** The page carried a nonce, and WordPress refuses an expired one even from somebody who needs none. Those pages carry no nonce now. Clear your page cache after updating.
* Visitors who are not logged in got five reports an hour, not the ten the settings screen promises, because each one was counted twice. The hour now runs from the first report rather than the latest.

= 1.0.0 =
* **Version 1.0.** The reporting library reached 1.0.0 today and this plugin goes with it. From here both follow semantic versioning as a promise rather than an intention: a setting, a filter, an action, the REST route or a stored field can only be removed or renamed in a major version, a new one of any of them is a minor version, and a patch changes behaviour only where the behaviour was a bug. Nothing on your site changes in this release - it is the version number saying what the next version number will mean.
* **Both bundled JavaScript files follow the library to bugbottle 1.0.0.** `assets/bugbottle.js` is 66,496 bytes (md5 `151824ddf1b75ac8079adcb26619b306`) and `assets/bugbottle-screenshot.js` 14,999 bytes (md5 `476f29c3791e20b0e3b69b34ef4310b5`). What the library's 1.0 removed is on its own server half, which this plugin does not use: the receiving end here is this plugin's own PHP.
* The offline queue is now handed the signer directly, instead of the wrapper the plugin used in 0.6.1 to work around the library not having one. Same behaviour - a queued report is still signed at the moment it is delivered, so its timestamp is inside the window the route allows - with fourteen fewer lines of JavaScript in the page.
* No setting changed and no report field changed. Existing reports are untouched.

= 0.6.1 =
* **Fixed: a report the offline queue kept through an outage was refused and thrown away**, on any site with "Signing key(s)" filled in. The queue delivers a stored report on a later page load with a request of its own, and it was not being given the signer, so the report arrived without the `X-Bugbottle-Signature` header, the route answered 401, and the queue - which treats a 4xx as final - deleted it. Exactly the reports the queue exists to save were the ones it lost. The queue now signs what it delivers, at the moment it delivers it, so the timestamp is inside the five-minute window the route allows. Present since signing arrived in 0.4.0.
* **Both bundled JavaScript files follow the library to bugbottle 0.15.0.** `assets/bugbottle.js` is 66,440 bytes (md5 `9f41d7ea9a01ac567f2738a114a26ebf`) and `assets/bugbottle-screenshot.js` 15,000 bytes (md5 `69e9fab0313dd32796ffc7fd1b864f3c`). Two library releases, and what reaches a WordPress page is two style rules in the panel: it survives Windows High Contrast now, and a visitor who asked their system for less motion gets every state change at once rather than over time. Everything else in those releases is server-side and this plugin has its own server.
* No setting changed and no report field changed. Existing reports are untouched.

= 0.6.0 =
* **Both bundled JavaScript files follow the library to bugbottle 0.13.0.** `assets/bugbottle.js` is 65,942 bytes (md5 `3d891eb27e30ff6c61ff989e1c5c7cc9`) and `assets/bugbottle-screenshot.js` 15,000 bytes (md5 `5c617d79e0fb52110ad116193dde7b52`).
* **A report the offline queue could not keep in full is no longer lost.** A browser that is offline keeps the report in localStorage until it can be sent, and until now a report with a picture on it that did not fit was gone on the next reload. bugbottle 0.13.0 stores it without the picture and leaves a line saying so; the plugin validates and stores those lines as `notes` and shows them on the report screen, above the evidence, and in the Markdown summary in the same place the library puts them. At most five, each clipped at 200 characters, validated like every other field.
* The Language setting was already an allow-list and could never have saved `__proto__` or `constructor` - the two names bugbottle 0.13.0 stopped treating as languages - and `tests/test-settings.php` is new and pins that, along with the position, contact-mode, colour and shortcut fallbacks.
* Danish for the two new strings on the report screen.
* No setting changed and no stored report changed. Reports from earlier versions simply carry no notes.

= 0.5.0 =
* **New "Contact field" setting, off by default.** Three states rather than a checkbox: do not ask, ask, or ask and refuse to send without an answer. On, the panel puts one field under the message asking how the reporter can be reached. Nothing checks what they type - a phone number or a name in your own chat is a good answer.
* The contact line is stored with the report, shown on the report screen (as a mailto link when it looks like an address), and rendered as a Contact row in the Markdown summary, directly under the type.
* **The notification email sets `Reply-To`** when the contact line looks like an email address, so replying answers the reporter rather than the site. A line that is not an address is left in the body and never becomes a header.
* The contact field is personal data you asked for, and the settings screen says so: it is kept where the rest of the report is kept, it goes when you delete the report, and everyone who can read a report sees it. Asking for an address is also a promise to answer, which is why the default is off.
* **Fixed: the notification email's link to the screenshot always answered 401.** It pointed at a route that wants an administrator's session plus a REST nonce, neither of which an inbox has, so the link was broken for every recipient and had been since 0.1.0. The email no longer carries it; a report with a picture says "attached, in admin" and the "In admin" link, which has always worked, is how it is reached.
* Both bundled JavaScript files follow the library to bugbottle 0.9.0. `assets/bugbottle.js` is 65,103 bytes (md5 `d081721b55b18de4b473ef40c4152820`) and `assets/bugbottle-screenshot.js` 14,999 bytes (md5 `9affad9a82bded0f0bddb5b5773f5a7a`).
* A session replay - the rrweb recording bugbottle 0.8.0 added - is dropped rather than stored: post meta is the wrong place for a megabyte of nested JSON, and nothing in wp-admin can play one back. A report that arrives with one is stored without it and is never refused for it.

= 0.4.1 =
* **The panel takes a screenshot now.** Versions 0.1.0 to 0.4.0 never did. The bundled one-script-tag build carries no renderer on purpose, and without one the panel hides the screenshot row, so every report arrived without a picture no matter what the settings screen and the readme said.
* New "Screenshots" setting, off by default. With it on, the plugin loads a second script - `assets/bugbottle-screenshot.js`, the library's renderer bundled with html-to-image, about 15 kB (6 kB over the wire) - only on the pages the panel is on, and the panel offers the picture. With it off nothing extra is loaded.
* The reporter can mark the picture before sending it: a rectangle, an arrow, and a blur that reads the region back out of the canvas so the original pixels leave with it. That came with the 0.4.0 bundle; there was simply never a picture to mark.
* Fixed: the screenshot on the report detail screen never loaded. An `<img>` carries no REST nonce, and WordPress treats a cookie request without one as anonymous, so the route refused it. The image URL now carries the nonce; the `manage_options` check is unchanged.
* The screenshot on the report detail screen has alt text.
* Corrected the readme and the settings screen, which described a picture the plugin could not take.
* Danish for every new string.

= 0.4.0 =
* Updated the bundled panel to bugbottle 0.7.0.
* New "Signing key(s)" setting, and the panel now signs. With a key set, `POST /wp-json/bugbottle/v1/report` requires the library's `X-Bugbottle-Signature` header - `t=<unix ms>,v1=<hmac-sha256 over "<t>.<raw body>">` - verified over the raw request body, within five minutes of the server clock in either direction, in constant time, and refused if the same digest has already been accepted inside that window. Missing, malformed, wrong, expired and replayed all answer `401 Bad signature` alike. One key per line, so a key can be rotated. A site with no key set is unaffected.
* A key that is sent to the browser is public. Signing is spam deterrence beside the rate limit and is not authentication; the settings screen says so beside the field.
* New "Timings and storage snapshot" setting, off by default. Records what the page cost, and lists the key names in localStorage and sessionStorage with the length of each value, plus the cookie names - names only, never values, and never a cookie value at all.
* New "Shake to report" setting, off by default: shaking the phone opens the panel. On iPhone and iPad the visitor has to agree first, and only a button on your own page can ask; the plugin enables the gesture and explains it, and never puts up the prompt itself.
* The report detail screen shows the timings and the storage snapshot as tables of their own, and both are stored with the report.
* The bundled panel carries the screenshot annotator - rectangle, arrow and a blur that really destroys what it covers - wherever there is a picture to mark. There was none until 0.4.1; see that entry.
* Danish for every new setting, label and screen.

= 0.3.0 =
* Updated the bundled panel to bugbottle 0.6.0. Reports now carry the browser language, time zone, screen size, colour scheme, online state and connection type; uncaught errors carry up to ten stack frames; and requests that failed or were slow are recorded as their own section. The PHP validator caps every one of them to the same limits the library does.
* New settings: a keyboard shortcut (`mod+shift+b`, empty for none), opening the panel by itself on an uncaught error (off), an offline queue that keeps a report the browser could not send (on), the network log (on) and breadcrumbs (on).
* The report detail screen shows the timeline and the requests as tables, next to the Markdown summary.
* Danish for every new setting and screen.

= 0.2.0 =
* Relicensed to GPL-2.0-or-later for the WordPress.org plugin directory. The bundled `assets/bugbottle.js` stays MIT; see `assets/LICENSE-bugbottle.txt`.
* The plugin directory is now `bugbottle`, matching the WordPress.org slug. If you installed 0.1.0 from a GitHub zip it landed in `bugbottle-wordpress`; delete that copy after installing this one, or your reports will be split across two entries in the plugin list.
* Passes the official Plugin Check with no errors: the inline mount script is no longer built with a heredoc, and `$_GET['paged']`, `$_GET['status']` and `$_SERVER['REMOTE_ADDR']` are unslashed before sanitising.
* Tested against WordPress 7.1.

= 0.1.0 =
* First release. REST endpoint, private `bugbottle_report` post type, admin list and detail screens, settings, email via `wp_mail`, screenshots behind an admin-only route, Danish and English.

== Upgrade Notice ==

= 1.0.0 =
Version 1.0: the same plugin, now under a semantic-versioning promise, with the bundled panel following the library to bugbottle 1.0.0. Nothing on your site changes; existing reports are untouched.

= 0.6.1 =
Fixes a report the offline queue kept through an outage being refused and deleted, on sites with signing keys. Updates the bundled panel to bugbottle 0.15.0. No settings changed; existing reports are untouched.

= 0.6.0 =
Updates the bundled panel to bugbottle 0.13.0. A report queued while the browser was offline is no longer lost when it will not fit in storage: the picture is dropped and a line saying so is stored and shown with the report. No settings changed; existing reports are untouched.

= 0.5.0 =
Adds an optional contact field, off by default, and fixes the screenshot link in the notification email. The contact line is personal data you asked for; read the setting before you turn it on. Existing reports are untouched.

= 0.4.1 =
The panel can take a screenshot for the first time. Versions 0.1.0 to 0.4.0 never took one, whatever the readme said. Turn on the new "Screenshots" setting - off by default - and read what it says beside the box first. Existing reports are untouched.

= 0.4.0 =
Updates the bundled panel to bugbottle 0.7.0. Signing works now, so the "Signing key(s)" setting can be used in earnest; two new settings, both off by default, add the page timings with a storage snapshot and shake-to-report. Existing reports are untouched.

= 0.3.0 =
Updates the bundled panel to bugbottle 0.6.0: stack frames, a wider page context, a network log and an offline queue, with settings for each. Existing reports are untouched.

= 0.2.0 =
Relicensed to GPL-2.0-or-later and renamed to the `bugbottle` directory. If you installed 0.1.0 from a GitHub zip, delete the old `bugbottle-wordpress` copy after updating.
