# Changes in V0.4.0

Content of the version: A/B comparison (`LOT_A_BACKEND.md`), interface (`LOT_B_UI.md`), preferences per administrator (`LOT_C_PREFERENCES.md`). These three documents, in French, date from development; their statements "not installable" and "bundle still V0.3.4" are no longer true.

Fixes from the acceptance tests on a real Magento 2.4.8 (22 December 2026):

| File | Problem found | Fix |
|---|---|---|
| `etc/acl.xml` | A role restricted to Translation Manager looped endlessly on `admin/denied` at login: menu under Content, permissions at the root | Permissions moved under `Magento_Backend::content` |
| `Controller/Adminhtml/Api/Request.php`, `Model/Workspace/Gate.php` | A long read kept the session lock: the other calls of the screen piled up, then 500 errors (Redis limit of 6 waiting) | Session released on entry; web requests wait up to 30 s for the module lock before the 409. Worker, CLI and cron: still no waiting |
| `Controller/Adminhtml/Api/Request.php`, `Model/WebsiteScope.php` | The comparison always showed the themes as unavailable | `bootstrap` returns the theme chain of each Store View |
| `view/adminhtml/layout/admin_login.xml` (added) | Console error on the login and 2FA pages: the JS dictionary received HTML there | Dictionary removed from these pages |
| `Model/Workspace/Comparison.php` | The detail of one key rebuilt the whole comparison | Computation limited to the key: 0.88 s → 0.30 s, identical results |
| `Model/Workspace/SnapshotLifecycle.php`, `composer.json` | 14 direct reads in an hour filled the 256 MiB quota, and each write decoded all existing snapshots again | Compressed snapshots (18.2 → 5.1 MiB), with a header readable without decompressing. `ext-zlib` declared |
| `Model/CsvCodec.php`, `Model/Workspace/CsvMatrix.php`, `Model/Workspace/Transfers.php` | A "spreadsheet-protected" matrix CSV kept its apostrophes when imported again: `=SOMME()` became `'=SOMME()` | Importing a matrix removes the added apostrophe, in keys and values. The import report is protected in the same way |
| `Model/ResourceModel/Storage.php`, `Model/OverrideWriter.php`, `Model/Workspace/Transfers.php` | An emoji was stored as `?` without an error: Magento opens its MySQL connection with `SET NAMES utf8` (3 bytes) | Refused with a message, from the import preview and when editing. Accepted if the connection and the override table are in `utf8mb4`, which is the case on a new Magento 2.4.9 installation. The table check was added later: with only the connection in `utf8mb4`, the emoji still became `?` |
| `Controller/Adminhtml/Download/Index.php` | Downloading another administrator's task gave a 500 error | 404, as for a task that does not exist |
| `Plugin/JsDictionary.php` (added), `Plugin/Translate.php`, `etc/di.xml` | An override active while `js-translation.json` was generated stayed frozen in it: removing it no longer changed anything in the store | This static file is generated without the overrides, which are served only by the module's dictionary |
| `Block/Dictionary.php` | On a page opened through a `?___store=…` link, the script loaded the overrides of the default Store View | The Store View code is in the script URL |
| `Block/Dictionary.php`, `Controller/Dictionary/Index.php`, `Model/RuntimeDictionary.php` | The JS dictionary cost a blocking PHP request on every page | The script URL contains the fingerprint of the overrides (`v`) and the browser caches it. An outdated fingerprint receives the current content, not cached |
| `Plugin/Translate.php`, `Model/CurrentScope.php` | The store's overrides were missing in the REST API of the checkout (totals titles) and in order emails | The area requested by Magento takes precedence over that of the request, and the REST API uses the overrides and theme of the Store View |
| `qa/regressions_v040.php`, `qa/snapshots_v040.php` (added) | — | Standalone tests: ACL/menu, detail, storage, import/export, JS dictionary, REST API and emails |

## Languages of the interface (23 December 2026)

The interface, the server messages and the configuration labels were written in French in the code, whatever the language of the admin account.

- English is now the source language. Every text goes through Magento's translation, with `i18n/en_US.csv` and `i18n/fr_FR.csv`.
- The interface follows the language of the admin account. An account in another language, `fr_CH` and `fr_BE` included, sees it in English until a file for its exact locale is added: see [TECHNICAL_GUIDE.md](../TECHNICAL_GUIDE.md#languages-of-the-interface).
- The API and the cron answer in English; the screen translates their messages.
- `Block/Adminhtml/App.php` has a new constructor dependency, so clear `generated/` and run `setup:di:compile`.
- The confirmation phrases of the maintenance are now `CONFIRM n` and `DELETE n INDEXES`.
- The guides, the README and the screenshots are in English.

## Admin interface (22 December 2026)

Redesign of the screens, without any change to the API, the permissions or the schema:

- Buttons, fields, grids, tabs, messages, panel and dialog use Magento's native classes. `Del001_AdminUiColorSwap` therefore recolours them like the rest of the admin panel. The few surfaces specific to the module read its `--del001-*` variables, with Magento's native colour as a fallback.
- `ui/src/style.css` and `ui/src/compare.css` now contain only the layout.
- "Explorer" tab renamed "Translations"; "Maintenance" becomes a tab.
- Editing in a panel: field just below the original text, sources and history collapsed.
- In the wizards, a step stays closed as long as a prerequisite is missing. Export goes from five to four steps, import from five to four.
- Comparison: one "Compare" button; filters, sorting and preferences are collapsed and appear only with a result. The index buttons for A and B appear only if the index is used.
- The list of translations updates when an import finishes; it stayed outdated until the next search.
- Vocabulary: current files and stored index instead of the direct and indexed modes, statuses and types translated.

### Simplification (same day)

- Three tabs instead of six: "Translations", "CSV" (Import and Export) and "Task history". "Compare two Store Views" and "Maintenance" are links to the right of the tabs.
- The data source is no longer asked for, either in the list or in the comparison: the index if it is verified as up to date, otherwise the files. The index buttons of the comparison disappear; create the index from "Translations".
- `Model/Workspace/Reading.php`: an index becomes obsolete when a dictionary appears after indexing, which went unnoticed before. New constructor dependency, so `setup:di:compile` is mandatory.
- `del001:translation:index` stores the same file fingerprints as the screen. Without them, its index would have been ignored.
- "Limit to one module" and "Controller module" were placed among the operations but also restricted the list and the exports without saying so. They move to "Advanced options", with a banner and a "Show all" button.
- View of all Store Views: a banner says that the overrides are not included, and the index button, which has no effect in this mode, is hidden.
- Removing an override shows "Override removed" instead of the message for a saved translation.
- Export: choosing "The filtered results" or "My selection" before the Store Views had finished loading blocked the "Columns" step on "Loading source Store Views…". Fixed (`ui/src/main.tsx`).
- Without the export permission, the checkbox column of the list, which was only used for exporting, is hidden.
- Denser layout: underlined tabs, thin separators, technical values in a fixed-width font. Colours unchanged.

`LOT_B_UI.md` describes the old interface.

## Updating an existing site

A `js-translation.json` generated by an earlier version may contain old overrides. `setup:static-content:deploy` does not replace this file if it already exists: delete it first.

Full procedure: `UPDATE_ROLLBACK.md`. Clear `generated/code` and `generated/metadata` before `setup:upgrade`, then:

```bash
php bin/magento setup:di:compile
find pub/static -name js-translation.json -delete
php bin/magento setup:static-content:deploy <locales>   # with -f outside production mode
php bin/magento cache:clean full_page
```

`deploy:mode:set production` empties `pub/static` itself: nothing to delete in that case.

## Snapshot format

File `workspaces/<token>.json`: the line `DEL001TM1`, one JSON line (`owner`, `expires`, `references`, `direct_scopes`, `sha256` of the compressed content), then the gzipped JSON. Old files in plain JSON are still read and cleaned up. The 64 MiB limit applies to the decompressed JSON, to bound the memory; the 256 MiB quota counts the bytes on disk. The expiry and retention rules of `docs/v033/LIFECYCLE.md` (in French) do not change.

No SQL schema change.
