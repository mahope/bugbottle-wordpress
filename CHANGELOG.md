# Changelog

All notable changes to this plugin are documented here and in `readme.txt`
(which is what wordpress.org shows). This file exists for anyone reading the
repository directly; keep the two in step.

## Unreleased

### Added

- **A "Send test mail" button** beside the email recipient (#12). It sends to
  the saved address and stores no report.
- **A notice when a mail fails** (#12), with the reason from `wp_mail_failed`,
  on the dashboard and the plugin's own screens. The return value of `wp_mail`
  was ignored, so a broken mail setup looked like a site without bugs. The
  notice goes away when a mail is sent or the settings change.
- `tests/test-mail-delivery.php` covers the real `wp_mail`, a failure and the
  button, without sending anything.
- **Reports can be deleted** (#11), with a row action and a bulk action. The
  post, its meta and its PNG go together. A report whose file the server will
  not let go of is kept, and the screen says so. A report deleted some other
  way, by wp-cli or another plugin, takes its picture with it too.
- **A personal data exporter and eraser** (#11) for the two screens under
  Tools. A report belongs to an address when that user sent it or when the
  address is in the contact line. Erasing deletes the report whole. The export
  has everything stored except the picture, all ten frames of a stack included.
- **`uninstall.php`** (#11) removes the settings, every report and
  `wp-content/uploads/bugbottle/`, on every site of a network. Files in that
  folder the plugin did not write are left, and the deny rule stays as long as
  any file does. Nothing happens on deactivation or update, or while another
  copy of the plugin is active, and a site of a network that runs another copy
  keeps its data.
- The empty reports list says where the panel is and who sees it, links to the
  settings, and has a "Send a test report" button (#11).
- A Settings link on the Plugins screen (#11).
- `tests/test-delete-privacy.php` covers deletion, the personal data tools, the
  test report and uninstall against a real WordPress, and
  `tests/test-uninstall-network.php` covers uninstall on a network.
- **Logged-in reports are rate-limited**, ten in ten minutes per user (#10).
  Any subscriber could send as many as they liked, each with a picture of up to
  2 MB. The filters `bugbottle_rate_limit` and `bugbottle_rate_window` change
  the number and the window, and cover anonymous reports too.
  Reports are counted under a database lock (`GET_LOCK`), so sending many at
  the same moment does not get past the limit.
- **A Roles setting** chooses which logged-in users see the panel (#10). None
  chosen, the default, is all of them, as before. Nobody else loads the
  scripts: with screenshots on that is 87,712 bytes, 32,689 gzipped, that a
  subscriber no longer downloads on a site where only administrators report.
- `tests/test-rest-access.php` covers the nonce, the roles, `defer` and the
  rate limits against a real WordPress.
- **CI on every push and pull request** (#13): PHPStan, WPCS, the PHP tests,
  the tests that need a real WordPress, and Plugin Check over the built zip.
  `tests/run-wordpress.sh` runs the WordPress half locally.
- `bin/sync-library.sh --seal` takes the sync markers out of released sections.

### Changed

- **The notification is an HTML mail** (#12) in the layout the library's mail
  sinks use, with dark mode, the message as the preview text and a button that
  opens the report. The Markdown it used to be is now its plain-text part.
- **The notification is sent after the reporter has been answered** (#12): on
  `shutdown` with PHP-FPM or LiteSpeed, otherwise as a single cron event. With a
  mail server that takes four seconds, a report took 4.2 seconds to send and now
  takes about one.
- **An invalid setting is refused with a message** (#11), one per field, and
  keeps its old value. A colour went back to the default and an email address
  was emptied, both silently. A logo URL has to start with `https://`,
  `http://` or `/`, with a host after the first two; WordPress put `http://` in
  front of anything else, and saved a bare `https://` as it was. Signing
  keys past the limits (10 keys, 200 characters each) are refused instead of
  cut, because a key cut short matches nothing.
- The title is the first column of the reports list (#11). A phone showed the
  type and nothing else.
- **The scripts load with `defer`** (#10). WordPress drops it from a script
  with an inline script after it, so the mount code moved from the page into
  `assets/mount.js`, and only the settings are printed inline, as
  `window.bugbottleConfig`. A theme with an inline script that uses
  `window.bugbottle` while the page loads has to wait for `DOMContentLoaded`.
- A report over a rate limit is answered with a `Retry-After` header beside
  the 429.
<!-- sync-library: replaced on every run; the prose around it is not -->
- **`assets/bugbottle.js` is bugbottle 1.1.0**, 72,713 bytes (md5
  `1dbc9b61f3d0f77fc5c9962584386416`), copied verbatim from that release's `dist/bugbottle.js`.
  `LIB_VERSION` is `1.1.0`, which is what busts the cache on both
  enqueued files.
- **`assets/bugbottle-screenshot.js` was rebuilt** against
  `bugbottle@1.1.0` with `bin/build-screenshot-bundle.sh`, whose
  `LIB_VERSION` is pinned to match: 14,999 bytes, md5 `4d0c5877cebf008ecce21f71d3e8d3e3`.
<!-- /sync-library -->

  Both lines were written by `bin/sync-library.sh v1.1.0`. What a site notices:
  the panel stays inside a phone's screen with the picture editor open, text
  typed while a screenshot is being taken is no longer lost, two pictures taken
  at once cannot leave a field showing bullets, and one unanswered request no
  longer blocks the offline queue. The confirmation now names the report's
  number in every language, "Reference: 6" in English: it is the id the REST
  route has always returned, which is the report's WordPress post id. The
  Danish confirmation is also reworded.
- No setting is added for the library's new area and element screenshots: the
  script-tag build does not carry `bugbottle/region`, so the panel here still
  offers the whole page, and no report carries a `screenshotRegion`.
- `src/report-core.ts` and `src/markdown.ts` moved, but the fixture in
  `tests/test-report-parity.php` gives the same Markdown and JSON through
  1.1.0, so its expectations were not regenerated. The timestamp clipping 1.1.0
  added was already in `includes/class-validator.php`.
- The PHP follows the WordPress coding standards, with the ruleset in
  `phpcs.xml.dist`. Docblocks and formatting; nothing behaves differently.

### Fixed

- **A report lost what the browser recorded when any of it had a `"` or a `\` in
  it** (#12). WordPress strips backslashes from what it stores, which left
  invalid JSON, so the console, the requests or the page details were missing
  in wp-admin and in the mail. Backslashes in the message and the contact line
  were lost too. Reports stored before the update stay as they are.
- A site name with an ampersand no longer reads `&amp;` in the mail (#12).
- Saving the settings showed no notice at all (#11).
- **Anonymous reports from a cached page failed with a 403** (#10). The page
  carried a nonce, and WordPress refuses an expired one even from somebody who
  needs none. Only logged-in users get a nonce now. Pages cached before the
  update still carry one, so clear the page cache.
- An anonymous address got five reports an hour, not ten. WordPress calls the
  permission callback again to build the `Allow` header, and the count was kept
  there. It is kept in the route's callback now, and the hour runs from the
  first report rather than the latest.
- **`bin/sync-library.sh` no longer rewrites a released changelog section**
  (#8). It replaced the first pair of its markers in the file, whichever
  section they were in; now it only looks under Unreleased.
  `tests/test-sync-library.sh` pins it. With no Unreleased section it stops
  before writing anything.
- `bin/sync-library.sh` runs the bundle script through `bash`, so it no longer
  stops halfway on Linux, where that script is not executable.

## 1.0.0 — 2026-09-08

The library reached **1.0.0** today, and this plugin goes with it. From here
both follow semantic versioning as a promise rather than an intention: a
setting, a filter, an action, the REST route's shape or a stored meta key can
only be removed or renamed in a major version, a new one of any of them is a
minor version, and a patch changes behaviour only where the behaviour was a
bug. Nothing in this release changes what a site sees. It is the version
number saying what the next version number will mean.

Nothing was removed here and no setting moved. A site updating from 0.6.1 gets
the same screen, the same reports and the same database.

### Changed

<!-- sync-library: replaced on every run; the prose around it is not -->
- **`assets/bugbottle.js` is bugbottle 1.0.0**, 66,496 bytes (md5
  `151824ddf1b75ac8079adcb26619b306`), copied verbatim from that release's `dist/bugbottle.js`.
  `LIB_VERSION` is `1.0.0`, which is what busts the cache on both
  enqueued files.
- **`assets/bugbottle-screenshot.js` was rebuilt** against
  `bugbottle@1.0.0` with `bin/build-screenshot-bundle.sh`, whose
  `LIB_VERSION` is pinned to match: 14,999 bytes, md5 `476f29c3791e20b0e3b69b34ef4310b5`.
<!-- /sync-library -->

  Both lines were written by `bin/sync-library.sh v1.0.0`. What the library's
  1.0 removed is seven aliases on its **server** half — `onFailure`,
  `maxItems`, thirteen `SLACK_MAX_*`/`DISCORD_MAX_*` constants, three
  `*Store` option keys, `SendReportWebhookOptions.url`, and the server
  validators and `toMarkdown` leaving the browser entry. This plugin uses none
  of them: the receiving end here is `includes/class-rest.php` and
  `includes/class-validator.php`, its own PHP, and the browser half of the
  library is all it loads. The wire format is unchanged, so a page still
  holding a cached 0.15 bundle posts something this version stores.
- **The offline queue is handed the signer rather than a `fetch` wrapper**
  (library #98). 0.6.1 fixed a queued report arriving unsigned by replacing
  the queue's request function with one that signed the body on its way out —
  the only seam `createQueue` had. bugbottle 1.0.0 gives it a real one:
  `createQueue({ endpoint, headers, sign })` takes the same signer
  `sendReport` takes and signs each delivery attempt's bytes as it makes them.
  The mount script now passes `sign` and the wrapper is gone, which is fourteen
  lines of the plugin's JavaScript deleted and the same behaviour: the
  signature is still computed at delivery, so its timestamp is inside the
  five minutes `Signature::is_fresh()` allows, and a retry after a backoff
  signs afresh. `tests/browser-queue-signature.mjs` is unchanged and still
  passes — it verifies the HMAC over the bytes that actually arrived, so it
  cannot tell which of the two ways computed it, which is the point.
- `src/report-core.ts` and `src/markdown.ts` are byte for byte identical at
  1.0.0 and at 0.15.0, so the expectations in `tests/test-report-parity.php`
  still describe the bundled library and were not regenerated. Fifty-one
  checks, none failing, unchanged.
- Every function the mount script calls — `mount`, `initConsoleBuffer`,
  `initBreadcrumbs`, `initNetwork`, `initPerf`, `createQueue`,
  `resolveLocale`, `scrubReport`, `createSigner`, `onShake` — is still on
  `window.bugbottle`: `src/global.ts` is unchanged between the two tags. No
  setting changed, so the settings screenshot in `.wordpress-org/` is
  unchanged. No translatable string changed either: a fresh
  `wp i18n make-pot` produces the same 151 `msgid`s the committed
  `languages/bugbottle.pot` already has, so the Danish `.po` and `.mo` are
  untouched.

### Added

- `README.md` links the library's **privacy checklist** —
  [English](https://bugbottle.dev/docs/privacy-checklist/),
  [dansk](https://bugbottle.dev/da/privatliv/) — beside the privacy section
  that was already here (library #92). It is the questions to answer before
  turning screenshots on, written once for everyone who receives bugbottle
  reports rather than a second time for WordPress.

## 0.6.1 — 2026-09-08

A bug fix worth having on any site that filled in **Signing key(s)**: reports
the offline queue kept through an outage were refused and thrown away. Also
follows the library to **bugbottle 0.15.0**, and puts the hour that used to
cost into a script.

### Changed

<!-- sync-library: replaced on every run; the prose around it is not -->
- **`assets/bugbottle.js` is bugbottle 0.15.0**, 66,440 bytes (md5
  `9f41d7ea9a01ac567f2738a114a26ebf`), copied verbatim from that release's `dist/bugbottle.js`.
  `LIB_VERSION` is `0.15.0`, which is what busts the cache on both
  enqueued files.
- **`assets/bugbottle-screenshot.js` was rebuilt** against
  `bugbottle@0.15.0` with `bin/build-screenshot-bundle.sh`, whose
  `LIB_VERSION` is pinned to match: 15,000 bytes, md5 `69e9fab0313dd32796ffc7fd1b864f3c`.
<!-- /sync-library -->

  Both lines above were written by `bin/sync-library.sh`, which is the point of
  it. Two library releases, and **neither needs anything from the script tag**.
  0.14.0 is `trustProxy`, `fileStore` retention and a privacy checklist — all
  of it in `handleReport`, the library's own server, which this plugin does not
  use: the REST route and `includes/class-validator.php` are the plugin's own.
  0.15.0 is `onDecision` and an OpenMetrics endpoint in an example, server-side
  for the same reason. What does reach a WordPress page is two CSS blocks in
  the panel, and both are free:
- **The panel survives Windows High Contrast** (bugbottle 0.14.0, #91). Under
  `forced-colors: active` the browser replaces every used colour, so `--bb-*`
  stops being read and anything that was only a colour vanished — the floating
  button and the send button lost the background that was their whole shape,
  and the selected report type, the active drawing tool and the armed element
  picker lost the accent that said which one they were. The bundled stylesheet
  now redraws those in system colours. Nothing to configure; a site that
  updates gets it.
- **`prefers-reduced-motion: reduce` is honoured more completely** (bugbottle
  0.15.0, #96). The rule named `*`, which matches neither the shadow host nor a
  pseudo-element, and said nothing about `scroll-behavior`. All three are named
  now. Every state change still happens; none of them takes time.
- `src/report-core.ts` and `src/markdown.ts` are byte for byte identical at
  0.15.0 and at 0.13.0, so the expectations in `tests/test-report-parity.php`
  still describe the bundled library and were not regenerated. Fifty-one
  checks, none failing, unchanged.
- Every function the mount script calls — `mount`, `initConsoleBuffer`,
  `initBreadcrumbs`, `initNetwork`, `initPerf`, `createQueue`, `resolveLocale`,
  `scrubReport`, `createSigner`, `onShake` — is still on `window.bugbottle` in
  0.15.0, and `createQueue`'s options are unchanged, `fetch` included. No
  setting changed, so the settings screenshot in `.wordpress-org/` is
  unchanged.

### Fixed

- **A queued report is signed when it is delivered** (#7). The mount script
  handed the offline queue only `X-WP-Nonce`, so on a site with signing keys a
  report the queue had kept through an outage was delivered without
  `X-Bugbottle-Signature` and `Signature::check()` refused it with 401 — and,
  because the queue treats a 4xx as final, threw it away. Exactly the reports
  the queue exists to save were the ones it lost. Pre-existing since signing
  landed in 0.4.0.

  The library does not fix this for you: `createQueue` has no `sign` seam at
  0.13.0 or at 0.15.0, and its own script tag (`src/global-shared.ts`) hands
  the queue nothing but an endpoint, so the library's auto-mount has the same
  gap. What it does have is `fetch`, the replacement request function the queue
  uses for delivery. The mount script now builds one signer and gives it to
  both the panel and the queue: the panel signs what it sends now, and the
  queue's `fetch` signs the bytes as they go on the wire. Computing it there
  rather than at enqueue is the point — a report that waited an hour would
  otherwise carry an hour-old timestamp, and `Signature::is_fresh()` allows
  five minutes in either direction.

### Added

- `tests/browser-queue-signature.mjs`, the round trip nothing else can see. It
  configures a scratch WordPress, serves it with a `php -S` of its own, drives
  a real Chrome through `puppeteer-core`, aborts every POST to the endpoint,
  writes a report through the panel's own shadow DOM, checks it was kept in
  `localStorage` rather than lost, puts the endpoint back, reloads, and then
  recomputes the HMAC over the exact bytes the queue delivered before checking
  the timestamp is from the delivery, the route answered `201` and the site
  stored one report. Fourteen checks. Against the mount script as it was before
  this fix it fails four of them — no header, a 401, and nothing stored — which
  is the bug in the issue, reproduced. It stops only the two processes it
  started.
- **`bin/sync-library.sh <tag>`: follow a library release in one command**
  (#6). It reads `dist/bugbottle.js` from the library at that tag — a local
  checkout or a git URL — copies it over `assets/bugbottle.js`, writes the
  version into `bugbottle.php` and into `bin/build-screenshot-bundle.sh`,
  rebuilds `assets/bugbottle-screenshot.js` against `bugbottle@<version>` so
  the two bundles cannot come from different releases, and writes both md5s
  into a `CHANGELOG.md` stub, the line in `readme.txt` and the version
  `README.md` names. It refuses on a dirty tree and is idempotent: the stub
  lives between two markers and is replaced rather than appended, so a second
  run against the same tag leaves a byte-identical tree — checked against
  v0.13.0, where the only thing that changed was the stub itself. Then it
  prints every `## x.y.z` section of the library's changelog between the
  bundled version and the new one, and stops. Whether a library release needs a
  setting, a validator, a meta key or nothing at all is a judgement about this
  plugin, and the script has no business making it; it prints a checklist of
  the questions instead. The 0.15.0 sync above is the first run in earnest.
  `README.md` has a "Following a library release" section.

## 0.6.0 — 2026-09-08

Follows the library from **bugbottle 0.9.0 to 0.13.0**. Four library releases,
and the one a WordPress site can feel is the smallest of them: a report the
browser wrote while it was offline is no longer lost when there is no room to
keep it.

### Added

- **`notes`: what the library had to do to the report, in its own words.**
  bugbottle 0.13.0's offline queue used to answer a refused `localStorage`
  write by going memory-only, which meant the report reached storage nowhere
  and was gone on the next reload — the reload an outage usually ends in. It
  now stores the report without its picture and adds a line saying the picture
  would not fit. The plugin validates that line the way it validates everything
  else, because it arrives from a browser like everything else:
  `Validator::notes()` is a port of `normaliseNotes` from
  `v0.13.0:src/report-core.ts`, with `MAX_NOTES` (5) and `MAX_NOTE_LENGTH`
  (200), dropping anything that is not a non-empty string.
- The notes are stored as `_bugbottle_notes`, absent rather than stored as an
  empty array — the distinction the `perf` and `storage` snapshots already
  make. A report from an earlier version simply carries none.
- **The report screen shows them**, as a `Notes` section above the screenshot
  and the evidence tables, with a line saying they were written by the library
  and not by the reporter. The Markdown summary renders them as block quotes in
  exactly the place `v0.13.0:src/markdown.ts` renders them: under the facts
  table, above the elements. Above the evidence rather than below it, because a
  note is about what is missing from the evidence, and a reader who sees no
  picture should be told why before they go looking for one.
- `tests/test-settings.php` is new: the settings sanitiser, and in particular
  that **Language** is an allow-list. bugbottle 0.13.0 fixed a crash in
  `resolveLocale()` where a tag of `__proto__` or `constructor` found an
  inherited property of the messages object rather than a language and threw at
  mount. The plugin never could send one — `in_array( $locale, self::LOCALES,
  true )` is the whole story — but a `<select>` is only a suggestion to whoever
  posts the form, so it is a test now rather than a property somebody has to
  notice. Twenty-six checks, including the position, contact-mode, colour and
  shortcut fallbacks.

### Changed

- **`assets/bugbottle.js` is bugbottle 0.13.0**, 65,942 bytes (md5
  `3d891eb27e30ff6c61ff989e1c5c7cc9`), copied verbatim from that release's
  `dist/bugbottle.js` and md5-verified against `git show v0.13.0:dist/bugbottle.js`.
  `LIB_VERSION` is `0.13.0`, which is what busts the cache on both enqueued
  files.
- **`assets/bugbottle-screenshot.js` was rebuilt** against `bugbottle@0.13.0`
  with `bin/build-screenshot-bundle.sh`, whose `LIB_VERSION` is pinned to
  match: 15,000 bytes, md5 `5c617d79e0fb52110ad116193dde7b52`. As at 0.9.0 the
  only byte that changed is the version in the licence notice — the library's
  `bugbottle/html-to-image` entry is one expression and has not moved since
  0.7.0 — but the two bundles are enqueued with one version string and must
  come from one release.
- `tests/test-report-parity.php` grew twelve checks and its fixture grew a
  `notes` array carrying a note to keep, a blank one, one that is not a string
  and one that needs trimming. The expected Markdown and the expected validated
  JSON were regenerated from `v0.13.0:src/markdown.ts` and
  `v0.13.0:src/report-core.ts` with `node --experimental-strip-types`; both
  compare byte for byte against the PHP output. Fifty-one checks, none failing.
- Nothing in the mount script changed. `data-network` and `data-perf` are
  unchanged for the script-tag build, `bugbottle/locales-extra` — the four
  languages 0.11.0 added as an entry you import on purpose — is deliberately
  not in it, and every function the inline script calls (`mount`,
  `initConsoleBuffer`, `initBreadcrumbs`, `initNetwork`, `initPerf`,
  `createQueue`, `resolveLocale`, `scrubReport`, `createSigner`, `onShake`) is
  still on `window.bugbottle` in 0.13.0.
- No setting changed, so the settings screenshot in `.wordpress-org/` is
  unchanged.

### Verified

- A round trip in a real Chrome against `php -S` and the plugin's own
  validators: the panel opens from its button, refuses an empty message, and
  sends a signed report with a contact line that verifies against
  `Signature::verify()` and stores as `anna@example.test`. Then a queue built
  from the bundled library, against a `localStorage` filled to its quota,
  drops a megabyte of picture, writes the note, delivers the report, and the
  PHP endpoint validates and stores it with its note and without the picture.
  Thirteen checks, none failing.

## 0.5.0 — 2026-09-08

Follows the library to **bugbottle 0.9.0**, and the one thing that release
brings a WordPress site is a way of answering the person who wrote the report.
"The save button does nothing" is worth a reply, and until now there was
nobody to send it to.

Also here: the email fix that was sitting unreleased since 0.4.1, and a
decision written down — the plugin drops the session replay bugbottle 0.8.0
added rather than storing it.

### Added

- **A Contact field setting**, off by default, with three states rather than a
  checkbox because that is the shape the library's option has: *Do not ask*,
  *Ask, but let them send without it*, and *Ask, and refuse to send without
  it*. On, the panel puts one field under the message; required, it refuses to
  send an empty one through the same inline error an empty message gets.
  Nothing checks what is typed — "ring me on 12345678" is a good answer to
  "how do we reach you" — and the line arrives as `contact` on the report,
  trimmed, null bytes stripped, clipped at 200 characters, exactly as
  `normaliseContact` does it in the library. The setting says plainly that the
  contact field is personal data you asked for: it is kept where the rest of
  the report is kept, it goes when the report goes, and everyone who can read
  a report sees it.
- The contact line is a `Contact` row in the Markdown summary, directly under
  the type, which is where `toMarkdown` puts it — so an issue pasted from the
  email looks like every other bugbottle report. It is also a section of its
  own on the report detail screen, as a `mailto:` link when it looks like an
  address and as plain text when it does not, with a note saying nobody
  checked it.
- **The notification email sets `Reply-To`** when the contact line looks like
  an email address, so replying to the mail answers the reporter rather than
  the site. The test is the permissive one the library uses — a line is only
  refused when it plainly is not an address — ported as
  `Validator::looks_like_email()` rather than delegated to `is_email()`, so
  both sides agree. A phone number is left in the body and never becomes a
  header: `Reply-To: ring me on 12345678` is a malformed header, and Resend,
  which the library sends through, refuses one outright.
- `tests/test-report-parity.php` grew nineteen checks: the contact line rule by
  rule, `looks_like_email` against eight inputs, and the replay divergence
  below. `tests/test-email.php` grew eleven, pinning the `Reply-To`, the `Contact`
  row, and the reason a contact line carrying a CR or an LF cannot become a
  second header — `looks_like_email` excludes whitespace in every character
  class, so such a line never matches. `Validator::contact` deliberately does
  not strip newlines, because it is a byte-for-byte port of `normaliseContact`
  and the library does not either; the defence is where the address is chosen,
  and it is now a test rather than a property somebody has to notice. The parity fixture now carries a contact line and was
  regenerated against bugbottle v0.9.0's `src/markdown.ts` and
  `src/report-core.ts` with `node --experimental-strip-types`; `diff -u`
  against the PHP output is empty for both the Markdown and the validated JSON.

### Changed

- A contact line of exactly `"0"` is kept. `empty( '0' )` is true in PHP, so
  `Storage::insert` skipped the meta write for a line that is one character
  long and a real answer — an extension, a room number — and the report then
  lost its `Contact` row and its `Reply-To` as well, because the email re-reads
  what was stored. Found in review before the release and pinned in
  `tests/test-email.php`.

- **`assets/bugbottle.js` is bugbottle 0.9.0**, 65,103 bytes (md5
  `d081721b55b18de4b473ef40c4152820`), copied verbatim from that release's
  `dist/bugbottle.js`. `LIB_VERSION` is `0.9.0`, which is what busts the cache
  on both enqueued files.
- **`assets/bugbottle-screenshot.js` was rebuilt** against `bugbottle@0.9.0`
  with `bin/build-screenshot-bundle.sh`, whose `LIB_VERSION` is pinned to match:
  14,999 bytes, md5 `9affad9a82bded0f0bddb5b5773f5a7a`. The only byte that
  changed is the version in the licence notice — the library's
  `bugbottle/html-to-image` entry is one expression and has not moved since
  0.7.0 — but the two bundles are enqueued with one version string and must
  come from one release, so it is rebuilt rather than left.
- 0.8.0 added a second script-tag build, `dist/bugbottle.slim.js`, without the
  annotator, the timings snapshot, the shake gesture and the network log. The
  plugin keeps the full build: three of those four are settings here, and a
  site that turns one on should not need a different file. `bin/build-zip.sh`
  ships one bundle, and it is the one that can do everything the settings
  screen offers.
- The 0.9.0 renames — `onError` for `onFailure`, `maxEntries` for `maxItems`,
  `store` for the three store names — touch nothing in the mount script, which
  passes none of the three. The names the mount call does use (`endpoint`,
  `headers`, `queue`, `shortcut`, `openOnError`, `scrub`, `sign`, `shake`,
  `screenshot`, `extra`) are unchanged in 0.9.0, and `contact` is new beside
  them.

### Fixed

- **The notification email's link to the screenshot always answered `401`.**
  It pointed straight at `GET /wp-json/bugbottle/v1/screenshot/<id>`, which
  wants `manage_options` through a cookie session plus a REST nonce — neither
  of which an inbox has, so the link was broken for every recipient, signed in
  or not, and had been since 0.1.0. The email no longer carries it. A report
  that has a picture says so as a fact ("attached, in admin") and the "In
  admin" link, which has always worked, is how the picture is reached: the
  same capability guards both. Attaching the PNG to the email is a possible
  setting later, but the picture would then leave the site, which is exactly
  what [Please read this part](README.md#please-read-this-part) warns about,
  so it needs that text beside the box. (Issue #5.)
- `tests/test-email.php` is new and pins this: the body carries no REST URL,
  and the admin link resolves to that report's own detail screen.
  (Both landed after 0.4.1 was tagged and ship here.)

### Not stored

- **The session replay bugbottle 0.8.0 added is dropped at the door.**
  `bugbottle/rrweb` lets an application attach the last thirty seconds of an
  rrweb recording as `replay`, capped at a megabyte. Post meta is the wrong
  place for a megabyte of nested JSON: every read of the row would carry it,
  `wp_postmeta` is not a blob store, and nothing in wp-admin can play a
  recording back. So `Rest::receive_report()` names `replay` as a known field
  and keeps none of it — the report is stored without it and is never refused
  for carrying one. The bundled panel never sends one either: the plugin ships
  no rrweb adapter, and rrweb is the application's own dependency. The
  consequence for the Markdown is one row the library renders and this port
  does not, which `tests/test-report-parity.php` pins rather than leaves to be
  rediscovered.

## 0.4.1 — 2026-09-08

**The panel had never taken a screenshot.** Not in 0.1.0, not in 0.4.0. The
bundled `assets/bugbottle.js` is the library's one-script-tag build, and that
build carries no renderer on purpose — a picture means `html-to-image`, which
is larger than the rest of the panel put together. Without a renderer the panel
hides the screenshot row, so no report the panel sent ever had a picture on it,
however plainly the readme, the intro and the privacy section said otherwise.
The route accepted and stored one all along, which is why nothing looked
broken: a picture only ever arrived from a form somebody wrote themselves.

This release ships the renderer and makes it a setting, so the plugin does what
it says. (Reported as issue #4.)

### Added

- **`assets/bugbottle-screenshot.js`**, 14,999 bytes (md5
  `7f729536c46c40e2c7f95b356ddc01f8`), about 6 kB over the wire. It is the
  library's `bugbottle/html-to-image` entry — one expression, `toPng` with the
  mask filter and pixel ratio the panel passes — bundled together with
  `html-to-image` 1.11.13 by esbuild 0.28.2 as an IIFE that sets
  `window.bugbottleScreenshot`. `bin/build-screenshot-bundle.sh` is the exact
  command, with all three versions pinned; running it twice gives the same
  bytes, so the md5 above is checkable. Both bundled files are MIT, and the
  notice is now in the file header, in `assets/LICENSE-bugbottle.txt` and in
  `readme.txt`'s source-and-licence section.
- **Screenshots**, a setting, **off by default**. The renderer is enqueued only
  when it is on, with the panel bundle as its dependency, so a site that leaves
  it off downloads nothing extra and no report can carry a picture at all —
  which is a complete answer to the privacy question, and the reason the
  default is off. When it is on, `Assets::config_script()` passes
  `window.bugbottleScreenshot.htmlToImage` as `screenshot`, the panel shows the
  row, and because the bundled `mount()` already hands `createAnnotator` in,
  "Edit picture" — rectangle, arrow, and a blur that reads the region back out
  of the canvas so the original pixels leave with it — appears under the
  preview by itself. Verified end to end in a real Chrome against a real
  WordPress served by `php -S`: with the setting on the report carried a
  1280×1358 PNG that `getimagesize` accepts, stored under a random name in the
  uploads directory; with it off there was no second script tag, no
  `window.bugbottleScreenshot`, no screenshot row and no picture on the report.
- The settings text says what a picture of the page contains, that everyone who
  can read a report sees it, that field values are bulleted before the render,
  and that `data-bugbottle-mask` and `data-bugbottle-block` are how anything
  else is kept out of it. That text is load-bearing; do not soften it.
- `.gitattributes`, marking both bundles `-text` and the compiled catalogue
  binary. Without it a checkout on Windows rewrites the line endings of a file
  whose md5 this changelog asks you to verify.
- `tests/test-screenshot.php`: fifteen checks over `decode_screenshot()` and
  the setting. The decoder was already correct — it reads the PNG signature out
  of the **decoded bytes** rather than trusting the `data:` label, exactly as
  the library's TypeScript does, so nothing needed porting — but nothing pinned
  it. A JPEG wearing a PNG label, an HTML login page returned in a renderer's
  place, a buffer shorter than the signature, and a data URL past the ceiling
  are all refused, and screenshots stay off through a form that does not
  mention them.

### Fixed

- **The screenshot on the report detail screen never loaded.** An `<img>` is
  fetched by the browser and carries no `X-WP-Nonce` header, and
  `rest_cookie_check_errors()` treats a cookie request with no nonce as
  anonymous — so `may_read_screenshot()` refused an administrator looking at
  their own report, and the picture came back `401`. `Rest::screenshot_src()`
  puts a REST nonce in the query string, where WordPress looks second. The
  `manage_options` check is untouched: the nonce authorises nothing, it only
  keeps the request from being thrown away before the check runs.
- The picture on that screen has alt text now, naming the report it belongs to,
  rather than `alt=""`.

### Changed

- The prose that described a picture the plugin could not take: the README
  intro, its "Please read this part" (which grew a fourth rule — what is hidden
  before the render — and now opens with the setting being off), "What a report
  carries", "The bundled panel", `readme.txt`'s intro, its screenshot list, its
  privacy section and the FAQ. The 0.4.0 annotator line in both changelogs now
  points here rather than implying there was ever a picture to mark.

## 0.4.0 — 2026-09-08

Follows the library to bugbottle 0.7.0. That is the release signing arrives
in, so the signing key setting below — written and tested against the server
side first — works from this version on: the bundled panel signs what it
sends. Two more things 0.7.0 added are settings here, both off by default, and
one of them — marking the screenshot before it is sent — needed nothing here at
all, though there was no picture to mark until 0.4.1.

### Added

- **Signing key(s)**, one key per line. With at least one key set,
  `POST /wp-json/bugbottle/v1/report` requires the library's
  `X-Bugbottle-Signature` header — `t=<unix milliseconds>,v1=<hex>`, where the
  hex is `HMAC-SHA-256(key, "<t>.<body>")` — and refuses the report without it.
  `includes/class-signature.php` verifies it over the **raw** bytes
  (`WP_REST_Request::get_body()`, which `WP_REST_Server::serve_request()` fills
  from `php://input` before it parses anything), inside a five-minute window in
  **both** directions, with `hash_equals`, against every configured key so a
  key can be rotated, and refuses a digest already accepted inside the window —
  remembered in a transient that lives for twice the skew, because a timestamp
  five minutes ahead is still fresh five minutes from now. Missing, malformed,
  wrong, expired and replayed all answer `401 {"error":"Bad signature"}`
  alike: saying which part was wrong says how to get it right. The check runs
  before the anonymous rate limit, so a caller who cannot sign cannot spend
  somebody else's allowance trying. A site with no key configured verifies
  nothing and is unaffected.
- The settings screen says, beside the field, that **a key sent to the browser
  is public** — it is in the page source — and that signing is spam deterrence
  beside the rate limit rather than authentication. That text is load-bearing;
  do not soften it.
- **Timings and storage snapshot**, a setting, off by default. It starts the
  library's `initPerf`, so a report carries `perf` — largest contentful paint,
  cumulative layout shift, interaction to next paint, time to first byte,
  `DOMContentLoaded`, load, the count and total of long tasks and, on Chromium,
  the JavaScript heap — and `storage`, which lists the key names in
  `localStorage` and `sessionStorage` with the **length** of each value, and the
  **names** of the cookies. Never a value, and never a cookie value at all. The
  setting text says so, because a key name is still a fact about the visit and
  the person ticking the box should know what they are turning on.
- `Validator::perf()` and `Validator::storage()`, the ports of the library's
  `normalisePerf` and `normaliseStorage`, with the same ceilings
  (`MAX_STORAGE_KEYS` 50, `MAX_COOKIE_NAMES` 100, `MAX_STORAGE_KEY_LENGTH` 100,
  `MAX_STORAGE_VALUE_LENGTH` 200, `MAX_STORAGE_VALUES` 20, `MAX_PERF_MS` an
  hour) and the same "a section with nothing usable in it is null, not an empty
  object" rule. `Markdown::render()` grew the **Performance** table and the
  collapsed **Storage** block to match `toMarkdown`, and both blocks are stored
  in meta of their own (`_bugbottle_perf`, `_bugbottle_storage`) and rendered as
  tables on the report detail screen.
- **Shake to report**, a setting, off by default: `mountBugbottle` is handed the
  library's `onShake`, so shaking the phone opens the panel. iOS is the reason
  this is two sentences on the settings screen rather than one: Safari reports
  no motion until the visitor has agreed, and it will only ask from a button the
  visitor pressed. The plugin **enables the gesture and explains it, and never
  puts the prompt up itself** — a permission dialog nobody asked for is worse
  than a missing feature. A theme that wants it on iOS calls
  `window.bugbottle.requestShakePermission()` from a button of its own.
- `tests/test-report-parity.php`: one report carrying every section, and the
  Markdown and the validated JSON the library produces from it, pinned. Both
  expectations came out of bugbottle v0.7.0's own `src/markdown.ts` and
  `src/report-core.ts` under `node --experimental-strip-types`, and `diff -u`
  against the PHP output was empty — 2002 bytes of Markdown, identical, and the
  validated JSON with it. 20 checks, `php tests/test-report-parity.php`.
- `tests/test-signature.php`, the rules without WordPress (21 checks,
  `php tests/test-signature.php`), and `tests/test-rest-signature.php`, the
  REST route through `rest_do_request` against real settings and transients
  (14 checks, `wp eval-file`). The first pins a vector against Node's
  `crypto.createHmac` so the PHP and the library agree byte for byte:
  `hash_hmac("sha256", '1757260800000.{"a":1}', "bugbottle-test-key")` is
  `f358148d3bf2ba334ce21bbafb5c3cc088dbd007e9773682e9a8fdc9f2ccaf07`.
- `.distignore`, so the wordpress.org deploy — which ships everything not
  listed there — leaves `tests/`, `bin/`, the repo docs and the Composer files
  out of SVN trunk. `bin/build-zip.sh` works from an allowlist and never
  needed one; the deploy workflow always did.

### Changed

- `assets/bugbottle.js` is the unmodified `dist/bugbottle.js` from bugbottle
  0.7.0 (md5 `94bda51f99a6a4bee5973a39012234a2`), and `LIB_VERSION` says so.
- **The signing setting works now.** The mount script hands the first
  configured key straight to `api.createSigner`; the `typeof` guard that kept
  it inert on the 0.6.0 bundle is gone, and so are the three warnings — on the
  settings screen, in the README and in `readme.txt` — that said it could not
  be switched on yet. The caveat that stays is the one that matters: a key in
  the browser is public, and this is spam deterrence, not authentication.
  Verified end to end in a real Chrome against the shipped bundle: the panel
  signs, the route accepts, a tampered body is refused with `401 Bad
  signature`, and so is a replay of the untouched bytes.
- The mount still calls `window.bugbottle.mount()` rather than the library's
  `mountBugbottle()`, and that now matters for a second reason. In 0.7.0 the
  panel takes the annotator as a function you hand in, so an application that
  never marks a picture does not ship a canvas editor; the script-tag build's
  `mount()` is the wrapper that hands it in. Calling it is what puts "Edit
  picture" — rectangle, arrow, and a blur that reads the region back out of the
  canvas so the original pixels leave with it — in the panel wherever there is a
  picture to mark, with nothing added here. There was none in this release: the
  one-script-tag build carries no `html-to-image`, so the panel hid the
  screenshot row. 0.4.1 is where the renderer arrives.
- The panel's Escape handling and its annotator fixes came with the bundle and
  needed no change in the plugin.

## 0.3.0 — 2026-09-08

Follows the library to bugbottle 0.6.0, and lets the settings screen turn on
what 0.6.0 added.

### Added

- Six optional facts on the report context — `language`, `timezone`, `screen`,
  `colorScheme`, `online` and `connection`. `Validator::context()` clips them
  to the ceilings the TypeScript `normaliseContext` uses (35, 64, 32 and 16
  characters), accepts only `dark` or `light` for the colour scheme, and keeps
  `online: false`, which is an answer rather than a missing value. Anything of
  the wrong type is dropped rather than stored.
- `console[].stack`: up to ten `{ file, line, col, fn? }` frames on an uncaught
  error or a rejection, validated by `Validator::stack()` with the library's
  `MAX_STACK_FRAMES` and `MAX_STACK_STRING_LENGTH`. A frame without a string
  `file` is dropped rather than failing the entry. A frame is a position, never
  source text, and none is accepted if it appears.
- `Validator::network()`, the port of `normaliseNetwork`: requests that failed
  or were slow, as `{ ts, method, url, status, ms, error? }`, thirty at most.
  Stored in its own `_bugbottle_network` meta key and rendered as the
  **Requests** table.
- Five settings, each wired into the inline mount config: **Keyboard
  shortcut** (`mod+shift+b` by default, empty for none, passed as `shortcut`),
  **Open on error** (off, `openOnError`), **Offline queue** (on,
  `createQueue({ endpoint, headers })` so a queued report still carries the
  REST nonce), **Network log** (on, `initNetwork({ endpoint })`) and
  **Breadcrumbs** (on, `initBreadcrumbs()`). Breadcrumbs and the network log
  had no switch before; the panel simply started them.
- The report detail screen shows the timeline and the requests as tables of
  their own, beside the Markdown summary — the textarea is for pasting, not
  for reading.
- Danish for every new setting, label and column.

### Changed

- `assets/bugbottle.js` is the unmodified `dist/bugbottle.js` from bugbottle
  0.6.0, and `LIB_VERSION` says so.
- `Markdown::render()` matches the 0.6.0 `toMarkdown` exactly: **Screen**
  between Viewport and Browser, then **Language**, **Time zone**, **Colour
  scheme**, **Online** (`yes`/`no`) and **Connection** after it; the
  **Requests** table between the timeline and the console; and the top three
  frames of a stack indented under their console entry. Verified by rendering
  a fixture carrying all of it through both `src/markdown.ts` (with
  `node --experimental-strip-types`) and the PHP port and diffing the two —
  byte-identical, as is the validated JSON each side produces.

## 0.2.0 — 2026-09-07

Ready for the WordPress.org plugin directory.

### Changed

- Relicensed from MIT to **GPL-2.0-or-later**, in the plugin header,
  `LICENSE`, `composer.json` and `readme.txt`. The bundled
  `assets/bugbottle.js` stays MIT-licensed — its notice now lives in
  `assets/LICENSE-bugbottle.txt` — which is GPL-compatible, so the plugin as a
  whole is distributable under the GPL.
- `Author URI` changed from `mahope.dk` to `mahoje.dk`.
- The plugin directory (and the zip it ships in) is now `bugbottle`, matching
  the reserved wordpress.org slug. If you installed 0.1.0 from a GitHub zip it
  landed in `bugbottle-wordpress`; delete that copy after installing this one,
  or reports will be split across two entries in the plugin list.
- `readme.txt` rewritten: a fuller description, a "For developers" section,
  an FAQ with the three screenshot-privacy rules, a screenshots section, and
  `Tested up to: 7.1`.
- `bin/build-zip.sh` replaces the inline rsync step in the release workflow,
  building the same `slug/` layout locally and in CI from an explicit
  allowlist of shipped files.

### Fixed

- The official Plugin Check now passes with zero errors and zero warnings:
  - The inline mount script in `includes/class-assets.php` is assembled from
    an array of single-quoted lines instead of a heredoc, which Plugin Check
    forbids outright.
  - `$_GET['paged']`, `$_GET['status']` (`includes/class-reports-list-table.php`)
    and `$_SERVER['REMOTE_ADDR']` (`includes/class-rest.php`) are unslashed
    before sanitising.
  - The `load_plugin_textdomain()` call is removed: WordPress.org loads
    translations for hosted plugins automatically, so the manual call was
    flagged as discouraged and no longer does anything useful.

### Added

- `.wordpress-org/` directory assets: banner (1544×500 and 772×250) and icon
  (256×256 and 128×128), plus four screenshots (front-end panel, admin list,
  report detail, settings).
- `SUBMIT.md`: the submission steps for wordpress.org, and the release
  checklist that keeps GitHub and the plugin SVN repository in step.
- `.github/workflows/deploy-wporg.yml` and `bin/deploy-wporg.sh`: ship a
  tagged release to the wordpress.org SVN repository, once `SVN_USERNAME` and
  `SVN_PASSWORD` exist as repository secrets.

## 0.1.0 — first release

REST endpoint, private `bugbottle_report` post type, admin list and detail
screens, settings, email via `wp_mail`, screenshots behind an admin-only
route, Danish and English.
