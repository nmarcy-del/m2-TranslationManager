# Technical guide

Installing, operating and developing `Del001_TranslationManager` 0.5.0. How to use the screen: [USER_GUIDE.md](USER_GUIDE.md).

- [Install and update](#install-and-update)
- [Permissions](#permissions)
- [Tasks and commands](#tasks-and-commands)
- [Where a translation comes from](#where-a-translation-comes-from)
- [Data and files](#data-and-files)
- [Limits](#limits)
- [Troubleshooting](#troubleshooting)
- [Write overrides in PHP](#write-overrides-in-php)
- [Develop](#develop)

## Install and update

Requirements declared in `composer.json`: [Del001 Core](https://github.com/nmarcy-del/m2-modules-core) 1.x (`Del001_Core`, shared menu and configuration tab), PHP 8.1 to 8.5, `ext-zlib`, `magento/framework` ≥ 103.0.6 and < 103.0.10. Tested versions: Magento 2.4.6 (PHP 8.2), 2.4.7 (PHP 8.3), 2.4.8 (PHP 8.4) and 2.4.9 (PHP 8.5); PHP 8.1 has not been tested.

Without Composer, copy Core to `app/code/Del001/Core` first, unless `bin/magento module:status Del001_Core` already finds it: a second copy stops Magento. Then copy the module to `app/code/Del001/TranslationManager`, **without `qa/`**: `setup:di:compile` fails on that folder. `git archive` already excludes it. The compiled interface is provided, Node is not needed on the server.

```bash
bin/magento module:enable Del001_Core Del001_TranslationManager
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy <locales>   # production mode
bin/magento cache:flush
```

Checks after installation:

1. Del001 > Translation Manager opens and shows "Translation Manager 0.5.0" at the bottom of the page.
2. The Magento cron is running: an indexing run started from the screen reaches **Done**.
3. A test override appears in the store, then disappears once removed.

From 0.4.0: [v050/CHANGES.md](v050/CHANGES.md#updating-from-040). From 0.3.4, update and rollback: [v040/UPDATE_ROLLBACK.md](v040/UPDATE_ROLLBACK.md). Three points not to miss: clear `generated/code` and `generated/metadata` before `setup:upgrade`, save the restricted roles again, and delete the old `js-translation.json` files before redeploying ([v040/CHANGES.md](v040/CHANGES.md#updating-an-existing-site)).

Uninstallation has not been tested. Back up the `del001_tm_*` tables before removing the module.

## Permissions

In the role tree, under **Del001 menu > Translation Manager** (ticking a permission also ticks the menu):

| Resource `Del001_TranslationManager::` | Gives access to |
|---|---|
| `view` | The screen, the Translations and Task history tabs, the comparison |
| `edit` | Editing, removing and restoring an override |
| `import` | The CSV tab, Import part |
| `export` | The CSV tab, Export part |
| `index` | Starting an indexing run |
| `maintenance` | The Maintenance link |

`view` is needed to open the screen: grant it together with each of the other permissions. The server checks the permission on every call; hiding the tabs is only a convenience. A task and its file are accessible only to the account that created it.

## Tasks and commands

Indexing, imports and exports requested on the screen go through the cron job `del001_tm_jobs` (`default` group, every minute, up to five tasks per run). Without cron they stay queued.

```bash
# Process the queued tasks without waiting for the cron
bin/magento del001:translation:jobs

# Index a Store View: Store View ID, language, theme ID
bin/magento del001:translation:index --store=1 --locale=fr_FR --theme=4
```

| Option of `del001:translation:index` | Value |
|---|---|
| `--store` | Store View ID (`bin/magento store:list`), `0` for the admin panel |
| `--locale` | Language, for example `fr_FR` |
| `--theme` | Numeric theme ID (`theme_id` column of the `theme` table) |
| `--area` | `frontend` (default) or `adminhtml` |
| `--controller-module` | Optional: applies the priority a module gets on its own pages |

`del001:translation:jobs` always answers "Worker finished": read the result of each task in the Task history tab. `del001:translation:index` prints a JSON result and exits with code 1 on error.

A shared lock prevents two operations at the same time. Web requests wait up to 30 seconds, then answer 409; the cron and the commands do not wait.

After a deployment that changes translations, index again the Store Views that use the index. An index whose source files have changed is reported as obsolete and refused.

The screen chooses the source by itself: it calls `indexState`, opens the index if the state is `available` **and** `source_check` is `metadata`, otherwise it reads the files. The view of a whole Website always reads the files. The check compares the date and size of the indexed files. It also detects a new `<locale>.csv` dictionary in a module, language pack or theme, a new `js-translation.json`, and a change of `app/etc/config.php`. It sees neither the `translation` table, nor a new text in a code file that contained none. Indexes created from the screen and from the command line are checked in the same way; those created before this check existed are ignored by the screen until they are refreshed. Run the command as the web server user, otherwise the screen cannot read the fingerprints.

## Where a translation comes from

Magento loads its sources in this order, the last one wins:

| Rank | Source |
|---|---|
| 1 | `i18n/<locale>.csv` of the enabled modules, in module order |
| 2 | Language packs |
| 3 | Themes, from parent to child |
| 4 | Translations in Magento's database (`translation` table) and deployed configuration |
| 5 | **Overrides of this module**, added on top of Magento's result |

On a real page, Magento applies the CSV of the module that serves the page last among the modules. The list does not do so by default: the native translation shown may therefore differ on a given page. An override wins in every case.

### Scope of an override

The key is the combination of Store View, language, theme and area, plus the exact original text. As a result:

- changing the theme or language of a Store View puts its overrides to sleep, without deleting them; the screen reports them (`Model/Workspace/Dormant.php`);
- a theme applied as an exception (User-Agent, scheduled design) has its own overrides, which the screen does not offer: it only knows the configured theme;
- an override in the Admin panel area is stored on Store View 0 and on the default language of the configuration, not on the language chosen by the administrator.

Only the hash of this combination is stored. To report the overrides that no longer apply, `Dormant` computes the hashes of the existing Store Views, languages and themes and compares them; a hash found nowhere means that one of them was deleted. Overrides written in PHP for a theme applied as an exception are reported too, although they do apply. Those of the Admin panel are reported only if the admin theme changed. A Website whose theme cannot be resolved is not checked.

### Server side

`Plugin/Translate` adds the overrides to the result of `Magento\Framework\Translate::getData()`, in the `frontend`, `adminhtml` and `webapi_rest` areas. The REST API uses those of the storefront, which covers the checkout. Order emails are covered. **GraphQL and SOAP are not.**

### Browser side

Every page loads `translationmanager/dictionary/index`, a script that contains the overrides of the Store View. A mixin of `mage/translate` applies them before `js-translation.json`. The URL contains the fingerprint of the overrides (`v`): the browser keeps the script for a year and loads it again as soon as an override changes.

`js-translation.json` is generated without the overrides (`Plugin/JsDictionary`). **Changing an override therefore never requires redeploying the static files.**

Magento's "embedded" JS strategy (`dev/js/translate_strategy`) has not been tested; keep "dictionary".

### Cache

Every write clears the whole page cache (`full_page`), once per import. On a busy store, group the corrections in one import rather than saving them text by text.

## Data and files

| Table | Content | Back up |
|---|---|---|
| `del001_tm_override` | Overrides, with their revision number | **Yes** |
| `del001_tm_history` | History of the changes and their author | **Yes** |
| `del001_tm_admin_preference` | Display of the comparison, per account | Optional |
| `del001_tm_job` | Tasks, deleted 7 days after they finish | No |
| `del001_tm_context`, `_entry`, `_occurrence` | Index, can be rebuilt | No |

Removing an override keeps its row with `is_deleted = 1`: the revision keeps counting. Do not change these tables in SQL: that would bypass the history, the revision check and the cache purge.

Files in `var/del001_translation_manager/`:

| Item | Content | Lifetime |
|---|---|---|
| `workspaces/` | Direct reads and previews, compressed | 1 hour, longer if a task uses them |
| `maintenance_plans/` | Maintenance previews | 15 minutes |
| `index_metadata/` | Dates and sizes of the indexed files | As long as the index |
| CSV files of the tasks | Exports and reports | 7 days |
| `maintenance-audit.jsonl` | Maintenance log | Permanent |

This folder must be writable by the web server **and** by the cron user, and shared if several servers serve the admin panel or the cron. The latter setup has not been tested. Retention rules: [v033/LIFECYCLE.md](v033/LIFECYCLE.md) (in French); file format: [v040/CHANGES.md](v040/CHANGES.md#snapshot-format).

## Limits

| Subject | Limit |
|---|---|
| Original text or translation | 65,535 bytes |
| Import | 10 MiB, 10,000 rows, 2 to 32 columns, 10,000 changed cells |
| Export | 12 columns |
| Tasks | 10 queued per account, 12 MiB of data per task |
| Direct read | About 35 s and 384 MiB; the browser gives up after 65 s |
| Temporary storage | 256 MiB and 500 files in total, 64 MiB per read before compression |

The temporary quota amounts to about fifty direct reads or 25 comparisons per hour for 10,000 texts, all accounts together.

The text search only finds strings written out in `__()`, `Phrase`, `$t`, `translate`, `i18n:` and `data-bind`. A text assembled by code does not appear, unless it is listed in a CSV. It can still be overridden by an import, with its exact key.

Measurements, known limits and what has not been tested: [v050/TEST_REPORT.md](v050/TEST_REPORT.md) and [v040/TEST_REPORT.md](v040/TEST_REPORT.md).

## Troubleshooting

| Symptom | Probable cause | Action |
|---|---|---|
| Tasks stay queued | Cron stopped | `bin/magento cron:install`, or `del001:translation:jobs` to unblock them |
| Task failed with "Worker interrupted" | Process stopped: no news for an hour | Read the logs, then preview again and restart |
| A restricted account loops on `admin/denied` | The role lacks the menu that contains Translation Manager | Save the role again with **Del001 menu** ticked |
| 409 "Another Translation Manager operation is running" | Lock held by another operation | Wait for it to finish, check the running tasks and commands |
| 409 `TEMPORARY_STORAGE_FULL` | Temporary quota reached | Maintenance link, or wait one hour |
| 413 | Read too large | Limit it to one Store View |
| 504 or "Direct read interrupted" | Time or memory limit | Create an index from the screen |
| Override missing everywhere | Other Store View, theme or language; module disabled | Compare the scope with the theme and language actually configured |
| Override missing in JS texts only | Dictionary script blocked or failing | Open the `translationmanager/dictionary/index` URL found in the page. A blocking CSP policy has not been tested |
| JS text still overridden after removal | Old `js-translation.json` | Delete it, then redeploy |
| Emoji refused | MySQL connection or `del001_tm_*` tables in 3-byte `utf8` (the default for the connection before Magento 2.4.9) | Remove it, or switch the connection **and** the tables to `utf8mb4` |
| Admin screen empty or unstyled | Static files not deployed, or old compiled classes (`Type Error occurred when creating object` in `system.log`) | `setup:static-content:deploy`, or clear `generated/` and compile again; then flush the caches |
| Interface in English for a French-speaking account | Account locale without a dictionary, such as `fr_CH` | See [Languages of the interface](#languages-of-the-interface) |

Detailed errors are in Magento's logs (`var/log/exception.log` and `var/log/system.log`); search for "Del001" or "Translation Manager".

## Write overrides in PHP

`Del001\TranslationManager\Api\TranslationWriterInterface` applies 1 to 10,000 changes for a single scope, in one transaction, with history and cache purge.

```php
use Del001\TranslationManager\Model\Scope;

// $writer: TranslationWriterInterface, injected through the constructor
$scope = new Scope(storeId: 1, locale: 'fr_FR', themeId: 4);
$writer->apply($scope, [
    ['phrase' => 'Add to Cart', 'value' => 'Ajouter au panier', 'revision' => 0],
    ['phrase' => 'My Cart', 'value' => null, 'revision' => 3], // null: removes the override
], $adminUserId, 'edit');
```

- `revision` is the current revision in `del001_tm_override`, or `0` if the text has never been overridden.
- An outdated revision throws `DomainException`, invalid data `InvalidArgumentException`. In both cases nothing is saved.
- For many texts, make a single call: each call clears the page cache.

HTTP contract of the export: [v034/API_EXPORT.md](v034/API_EXPORT.md). The other calls of the screen are internal and may change without notice.

## Develop

| Folder | Role |
|---|---|
| `Model/Inventory/` | Text search and replay of Magento's priorities |
| `Model/Workspace/` | Reading, comparison, import, export, maintenance |
| `Model/OverrideWriter.php` | The only place that writes overrides |
| `Plugin/`, `view/base/`, `Controller/Dictionary/` | Applying the overrides in the store |
| `Controller/Adminhtml/Api/Request.php` | Entry point of the screen |
| `ui/src/` | React interface; `view/adminhtml/web/app/` is its compiled result |
| `i18n/` | Texts of the interface and server messages |
| `qa/` | Standalone PHP tests, not to be deployed |

```bash
# Tests, without Magento
php qa/regressions_v040.php
php qa/snapshots_v040.php
node --test ui/tests/*.mjs

# Interface
cd ui && npm ci && npm run build
```

- After a change in `ui/`, compile again and update `docs/v050/BUILD_PROVENANCE.json`: a test compares the fingerprints.
- Use the classes of the Magento admin and no hardcoded colour, to stay compatible with `Del001_AdminUiColorSwap`: a test checks it.
- `MANIFEST.sha256` lists the files of the package. Update it after any change, documentation included, then check:

```bash
sha256sum -c --quiet MANIFEST.sha256
```

### Languages of the interface

English is the source language, in PHP and in React. `i18n/en_US.csv` lists every text and `i18n/fr_FR.csv` translates it into French. The screen follows the language of the admin account.

- `Block/Adminhtml/App.php` runs every key of `en_US.csv` through `__()` and passes the result to the interface. Magento's `js-translation.json` is not used: it does not find the texts of the compiled bundle.
- In React, `t('Text %1', value)` translates, `count(n, '%1 text', '%1 texts')` chooses the plural form.
- The server and the cron always answer in English, either with a fixed text or as `Fixed text: detail`. `server(message)` translates it on display: a task run by the cron is therefore shown in the language of the person reading it. Write new messages in one of these two forms.
- A new text goes into both CSV files: a test checks it.
- To add a language, translate `en_US.csv` into `i18n/<locale>.csv` and flush the cache. Nothing to compile.
- Magento reads only the file of the exact locale: an account in `fr_CH` or `fr_BE` sees the interface in English until `i18n/fr_CH.csv` or `i18n/fr_BE.csv` exists. A copy of `fr_FR.csv` is enough.
