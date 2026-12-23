# Changes since V0.4.0

Work in progress for 0.5.0, not released. The module still shows version 0.4.0.

## Shared Del001 menu

Translation Manager now uses [Del001 Core](https://github.com/nmarcy-del/m2-modules-core) (`Del001_Core`), like the other Del001 modules. It had its own "Del001" group in Content, so the menu appeared twice.

- The entry is **Del001 > Translation Manager**, no longer Content > Del001.
- The permissions are under **Del001 menu** in the role tree, no longer under Content. Their identifiers do not change.
- `setup:upgrade` grants "Del001 menu" to every role that could already view Translation Manager (`Setup/Patch/Data/GrantDel001Menu.php`). Without it, a restricted account loops on "access denied" at login. The other permissions do not change.
- The "Del001" tab of the configuration comes from Core.
- `Del001_Core` 1.x is required.

## Alert on overrides that no longer apply

An override belongs to one Store View, with its language and its theme. When the Store View changed theme or language, its overrides stopped applying without any message.

- A banner in the **Translations** tab gives the number of these overrides, for all the Store Views, and opens their list (Store View, language, theme, original text, translation).
- Read only: nothing is moved or deleted, and no email is sent.
- No change to the database (`Model/Workspace/Dormant.php`).
- Checked on Magento 2.4.8 in `default` mode: old theme, other language, deleted Store View, Admin panel, 25 rows per page, screen in English and French in Chromium.

## License

The module moves from MIT with Commons Clause to **GPL-3.0-only**, like Del001 Core, which it now requires. Selling it is no longer forbidden, but any distributed copy must stay under the GPL with its source code. Version 0.4.0 keeps its original license.

## Updating from 0.4.0

1. Back up the database and the module code, and enable maintenance mode.
2. Install Core in `app/code/Del001/Core`, then replace the whole `app/code/Del001/TranslationManager` folder. Do not deploy `qa/`.
3. Run:

   ```bash
   rm -rf generated/code generated/metadata
   php bin/magento module:enable Del001_Core
   php bin/magento setup:upgrade
   php bin/magento setup:di:compile
   php bin/magento cache:flush
   ```

4. Disable maintenance mode, then open Del001 > Translation Manager. The roles do not need to be saved again.

Apart from this permission, no change to the database. The overrides and the static files do not change.
