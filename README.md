# Del001 Translation Manager for Magento 2

[![Buy me a coffee](https://img.shields.io/badge/Buy_me_a_coffee-FFDD00?style=flat&logo=buymeacoffee&logoColor=black)](https://www.buymeacoffee.com/del001)

Fix the texts of a Magento 2 store from the admin panel, one Store View at a time, without touching the theme's CSV files or redeploying.

![Translations of a Store View](docs/images/translations.jpg)

## Features

- **Find and edit** a text by its original wording or its translation. The change is live as soon as it is saved, in pages, JavaScript, the REST API and sales emails.
- **See where a text comes from**: module, theme, language pack or override, and which one wins.
- **Go back**: every text keeps its history, and no file is modified.
- **Import a CSV** with a row-by-row check before anything is written.
- **Export to CSV**, in Magento's standard format or as a multilingual table.
- **Compare two Store Views**, read only.
- **Grant separate permissions**: view, edit, import, export, index, maintenance.

The interface is in English and French, and follows the language of the admin account. Other languages can be added with a CSV file in `i18n/`.

| Edit a text | Check an import |
|---|---|
| ![Panel to edit a text](docs/images/edit.jpg) | ![Check before importing](docs/images/import.jpg) |
| **Export** | **Compare two Store Views** |
| ![Preview before exporting](docs/images/export.jpg) | ![Comparison of two Store Views](docs/images/compare.jpg) |

## Compatibility

| Magento Open Source | Tested PHP |
|---|---|
| 2.4.6 | 8.2 |
| 2.4.7 | 8.3 |
| 2.4.8 | 8.4 |
| 2.4.9 | 8.5 |

Tested with the Luma theme. Hyvä and Adobe Commerce are not tested. Results and limits: [0.5.0 test report](docs/v050/TEST_REPORT.md), [0.4.0 test report](docs/v040/TEST_REPORT.md).

## Installation

1. Install [Del001 Core](https://github.com/nmarcy-del/m2-modules-core) 1.0, which provides the shared **Del001** menu: copy its content to `app/code/Del001/Core`, unless another Del001 module already installed it.
2. Download the repository ZIP and copy its content to `app/code/Del001/TranslationManager`. With a `git clone`, delete the `qa/` folder: `setup:di:compile` fails on it.
3. Install:

   ```bash
   bin/magento module:enable Del001_Core Del001_TranslationManager
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy <locales>   # production mode
   bin/magento cache:flush
   ```

4. Open **Del001 > Translation Manager**.

The Magento cron must be running: it processes imports, exports and indexes. The interface is already compiled, Node is not needed.

**Updating from 0.4.0**: install Del001 Core first: see [the procedure](docs/v050/CHANGES.md#updating-from-040).

**Updating from 0.3.4**: follow [the procedure](docs/v040/UPDATE_ROLLBACK.md). Clear the compiled classes before `setup:upgrade`, then save the restricted admin roles again.

## Documentation

| To | Read |
|---|---|
| Fix, import or export texts | [User guide](docs/USER_GUIDE.md) |
| Install, operate, troubleshoot or develop | [Technical guide](docs/TECHNICAL_GUIDE.md) |
| Update or roll back | [Update and rollback](docs/v040/UPDATE_ROLLBACK.md) |
| Know what changed, what is tested and what is not | [Changes since 0.4.0](docs/v050/CHANGES.md), [changes in 0.4.0](docs/v040/CHANGES.md), test reports [0.5.0](docs/v050/TEST_REPORT.md) and [0.4.0](docs/v040/TEST_REPORT.md) |
| Call the export over HTTP | [Export contract](docs/v034/API_EXPORT.md) |

The other documents in `docs/v031/` to `docs/v034/` and `docs/v040/LOT_*` are historical, and `docs/JOURNAL_REPRISE.md` is the maintainers' work log. They are in French.

## Tests

    php qa/regressions_v040.php
    php qa/snapshots_v040.php
    node --test ui/tests/*.mjs

## Support the project

If this module saves you time, you can support its development with a coffee. Thank you!

[![Buy me a coffee](https://img.shields.io/badge/Buy_me_a_coffee-FFDD00?style=flat&logo=buymeacoffee&logoColor=black)](https://www.buymeacoffee.com/del001)

## License

Copyright © 2026 nmarcy-del001. From version 0.5.0, the module is under the [GNU General Public License, version 3 only](LICENSE), like Del001 Core: you may use, modify, share and sell it. If you distribute it, modified or not, you must do so under the same license and provide the source code. Version 0.4.0 remains under the license it was published with (MIT with Commons Clause).

The third-party components of the bundle keep their own licenses: see [THIRD_PARTY_NOTICES.txt](THIRD_PARTY_NOTICES.txt).
