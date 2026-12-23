# Test report V0.4.0

Environment, unless stated otherwise: Magento Open Source 2.4.8, PHP 8.4, MariaDB 11.4, Redis sessions, Luma theme, two Store Views (en_US, fr_FR), 22 December 2026.

| Check | Result |
|---|---|
| `setup:upgrade`, `setup:db:status`, `setup:di:compile` | PASS |
| Services: direct and indexed comparison, override that expires the session, indexing job, preferences | PASS |
| Admin HTTP: 2FA, menu, assets, comparison, `form_key`, tokens, concurrent saves, full / read-only / no permissions | PASS |
| Browser (Chromium): login, comparison, detail, Escape, preference kept after reload, console without errors | PASS |
| Standard, enriched and matrix export: file read back by Magento's CSV reader, values compared with `Magento\Framework\Translate` | PASS; 0 differences without a deployed `js-translation.json`, 4 out of 228 with it: JavaScript texts of the PayPal module, missing from that dictionary, exported in English. The 3 shown by the test come from an admin screen |
| Import: duplicate, empty cell, special characters, outdated preview, deletion, report, permissions | PASS |
| Import visible on the home page of the target Store View only, then removed | PASS |
| Export → import round trip in the four variants | PASS, nothing to change |
| Export and Import wizards in Chromium, downloads included | PASS |
| JS dictionary in the store (Chromium, Luma, 2 Store Views): `$t`, `$.mage.__`, `_.i18n`, mini-cart, login form validation | PASS, with the overrides and after their removal |
| Versioned JS dictionary: first visit, next page, returning visitor, then saving an override | PASS: read from the browser cache, new text visible from the next page |
| `js-translation.json` generated on demand with active overrides | PASS, it contains none of them |
| `deploy:mode:set production` with active overrides, then store and admin panel in Chromium | PASS, no frozen override, console without errors |
| `setup:static-content:deploy` (Luma, `quick`, `standard`, `compact` strategies) | PASS if `js-translation.json` is deleted first; without the fix, the override is frozen in it in all three cases |
| 10,000 changes in one import | PASS: preview 0.2 s, application 13.4 s |
| Real Magento cron (`cron:install`, `cron` daemon): one indexing run, one export, one import, without a manual start | PASS: each task processed at the next run (one minute at most), export identical (sha256) to that of the manual worker |
| Guest order over HTTP (Luma, fr_FR, active overrides): cart page, REST totals, order, success page | PASS after a fix; before, REST totals titles not overridden |
| Order email, sent by the REST API then sent again from the admin context | PASS after a fix; before, no override in the REST API email |
| Same order in Chromium: product button, mini-cart, cart, checkout, empty fields, success page, email | PASS, console without JavaScript errors; an HTML tag in the override of the order button is displayed as text |
| Back to 0.3.4, then update to 0.4.0, with overrides, history, index and restricted role | PASS, identical data at each step; index and override created in 0.3.4 kept in 0.4.0 |
| Same round trip in production mode (2.4.8, 23 December 2026), with `setup:upgrade`, `setup:di:compile` and `setup:static-content:deploy` at each switch | PASS after correcting the procedure: `setup:upgrade` to 0.4.0 failed as long as the compiled classes of 0.3.4 were in place. Repeated without the preferences table, as in a first update: table created, identical data, static files up to date, no frozen override, store and admin panel PASS |
| Order by a logged-in customer, over HTTP: account, cart, `carts/mine` API, success, history, detail, emails | PASS; the same order seen on the other Store View has no override |
| Asynchronous order emails: FR and EN orders sent by Magento's cron job, in a single process | PASS, overrides in FR only, in both sending orders; job started directly, without the scheduler |
| Invoice, shipment and credit memo emails (2.4.8, FR and EN guest orders): creation, comments, then sending by the cron jobs | PASS, overrides in FR only; for the comments, only the overridden subject is checked |
| Real Varnish 7.7.3 in front of 2.4.8 (TLS nginx, Varnish, nginx, PHP): edit, import, removal, two Store Views at the same address, JS dictionary | PASS: page computed again then served by Varnish with the right text, no mix between FR and EN, dictionary never kept by Varnish. Admin panel, imports and order by a logged-in customer repeated through Varnish: PASS |
| Redesigned interface, in Chromium on the real admin page: all screens, editing, protected draft, history, removal, export, import, report, maintenance preview | PASS, console without errors. Bundle served by browser interception |
| Redesigned interface and `Del001_AdminUiColorSwap` 2.0.2 (with `Del001_Core`) installed together: `setup:upgrade`, `setup:di:compile`, then Chromium with the blue `legacy` and `dark` palettes: search, editing, protected draft, removal, restoration from the history, comparison, export up to the preview, full import with one excluded row, list updated at the end of the import, maintenance (without deletion) | PASS, console without errors; contrast of at least 4.5 measured in `dark` on the six tabs |
| Three tabs and automatic source, in Chromium, `dark` and `legacy` palettes: old index ignored, up-to-date index used, dictionary added after indexing detected and read, back to the index once it is removed, module limit shown then removed, comparison with one source per side, export preview from the index; index created from the command line recognised, with the same 4,523 fingerprints as the one from the screen | PASS. Import, report, filtered export, indexing from the screen, index that became obsolete while the list was open (automatic new read) and view of all Store Views: PASS. Below 1024 px, the Magento admin panel scrolls horizontally; panel usable. Removal message corrected afterwards |
| Colours: native, `dark`, `green`, `nord-snow-blue`, `native-extended-blue`, with the CSS produced by `Del001_AdminUiColorSwap` 2.0.2 | PASS, contrast of at least 4.5 measured on all active texts, except Magento's native orange primary button (3.66). CSS injected, module not installed for this test |
| 10 `jobs` calls during 2 direct reads | PASS (6 errors 500 before the fix) |
| Old and new detail on 20 real keys | PASS, 0 differences |
| Partial permissions in Chromium, roles "view", "view, import" and "view, export": tabs and buttons limited to the permissions of the role, translation read only, and 403 refusal by the server for actions not allowed (edit, import, export, index, maintenance) | PASS |
| Checkboxes of the list, in Chromium: present with the export permission, absent without it, "Columns" menu unchanged | PASS |
| Removing an override on the screen: "Override removed" message, original translation back in the list | PASS |
| Interface in English (`en_US` account) and in French (`fr_FR` account), in Chromium on 2.4.8, 23 December 2026: list, override saved then removed, CSV tab, task history, comparison. In English, also the import check and the export preview | PASS, console without errors |
| Package built by `git archive` from `develop` (the content of the GitHub ZIP), 23 December 2026: `setup:upgrade`, `setup:di:compile`, then the same Chromium run with an `en_US` and an `fr_FR` account, on 2.4.8 in production mode, 2.4.6 and 2.4.9 in `default` mode | PASS, console without errors. Some first attempts failed before the module was reached or on a lost network response (Magento sign-in on an instance just started, connection cut in the test browser) and passed when repeated |
| `node --test ui/tests/*.mjs` | PASS, 53/53 |
| `php qa/regressions_v040.php`, `php qa/snapshots_v040.php` | PASS |

## Magento versions (22 December 2026)

Same tests on four Open Source instances, `default` mode, Luma theme, Redis sessions. The three other instances were then restored to their previous state. These runs predate the translation of the interface, which was then checked on 2.4.6, 2.4.8 and 2.4.9 (see above).

| Check | 2.4.6, PHP 8.2, MariaDB 10.6 | 2.4.7, PHP 8.3, MariaDB 10.6 | 2.4.8, PHP 8.4, MariaDB 11.4 | 2.4.9, PHP 8.5, MariaDB 11.8 |
|---|---|---|---|---|
| `setup:upgrade`, `setup:db:status`, `setup:di:compile` | PASS | PASS | PASS | PASS |
| Services: comparison, index, preferences | PASS | PASS | PASS | PASS |
| Admin HTTP: 2FA, permissions, `form_key`, tokens | PASS | PASS | PASS | PASS |
| Import and export | PASS | PASS | PASS | PASS |
| Guest and customer orders, asynchronous emails | PASS | PASS | PASS | PASS |
| Chromium, store: JS dictionary on two Store Views | PASS | PASS | PASS | PASS |
| Chromium, admin panel: list, override saved then removed, tabs, comparison | PASS | PASS | PASS | PASS |
| Emoji | refused | refused | refused | accepted, read back identically |

- **Emoji**: on these instances, connection and tables are in `utf8mb4` in 2.4.9; in 2.4.8, only the tables are; in 2.4.6 and 2.4.7, neither. With only the connection in `utf8mb4` (tried in 2.4.7), the emoji became `?`; the module now also checks the table.
- **Emails in 2.4.6**: store emulation does not load the translations by itself there, unlike later versions. Magento's pages, API and cron take care of it. A standalone PHP script that sends an email must do it (`Area::PART_TRANSLATE`), otherwise the email leaves without any translation, native ones included.

## Comparison times (CLI, before the detail optimisation)

| Keys per side | Page | Detail | Peak memory | JSON per side |
|---|---|---|---|---|
| 1,000 | 0.24 s | 0.23 s | — | — |
| 10,000 | 1.51 s | 1.25 s | 368 MiB | 18 MiB |
| 25,000 | 4.06 s | 2.92 s | 630 MiB | 29 MiB |
| 50,000 | 7.53 s | 6.47 s | 1,092 MiB | 48 MiB |

The real Store View tested has about 10,000 keys. The higher levels replicate this catalogue.

## Temporary storage (real view of about 10,000 keys)

| | Before | After compression |
|---|---|---|
| Size of a snapshot | 18.2 MiB | 5.1 MiB |
| Snapshots within the quota | 14 | about 50 |
| Write with 12 snapshots present | 4.33 s | 0.88 s |
| Write with 40 snapshots present | impossible | 1.38 s |
| Read | 0.14 s | 0.24 s |

## Known limits

- **Temporary quota**: 256 MiB shared by all administrators, kept for one hour. At 5.1 MiB per view, about 50 direct reads or 25 comparisons within the hour fill it; the next ones receive a 409.
- Above 25,000 keys per side, plan for more than 756 MiB of PHP `memory_limit`.
- Import limited to 10,000 rows: a matrix export of several Store Views may exceed it (10,025 keys here) and must be split.
- The `locale@store_code` header of a multistore matrix is not associated with a locale: the screen shows "Invalid locale column mapping" until the column is chosen by hand.
- The interface is translated for the exact locale of the account only: `fr_CH` or `fr_BE` gets English without a dedicated file in `i18n/`.
- The JS dictionary remains a blocking script: one PHP request (50 to 70 ms on the server on this instance) at the first visit, then after each override change. In the admin panel, it is not cached.
- Varnish: each save or import clears all the pages of Varnish, not only those that contain the text. Verified with a single Varnish server and the VCL of docker-magento, derived from Magento's.
- Magento's "embedded" JS translation strategy (`dev/js/translate_strategy`, "dictionary" by default): not tested. From reading the code, the texts are written into the JS files at deployment, so an override would be frozen there.
- Magento's form validation displays messages as HTML: a tag in a JS override is interpreted there. The mini-cart displays it as text.
- Language switcher with the built-in page cache: if a page is already cached, it stays in the previous language. The module is not the cause: same result with the module disabled.
- Magento cron: one task at a time, in `default` mode. The volumes and the other tests went through `bin/magento del001:translation:jobs`.

## Not tested

Redesigned interface: Firefox and Safari, screen reader, "edit", "index" or "maintenance" roles on their own. Translated interface on Magento 2.4.7. Magento 2.4.5, Adobe Commerce, PHP 8.1; production mode, real cron run and volumes on versions other than 2.4.8; browser rendering for a logged-in customer, SOAP and GraphQL APIs (without overrides); CSP in blocking mode; sessions in files or in the database.
