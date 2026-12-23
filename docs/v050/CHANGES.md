# Changes since V0.4.0

Work in progress for 0.5.0, not released. The module still shows version 0.4.0.

## Shared Del001 menu

Translation Manager now uses [Del001 Core](https://github.com/nmarcy-del/m2-modules-core) (`Del001_Core`), like the other Del001 modules. It had its own "Del001" group in Content, so the menu appeared twice.

- The entry is **Del001 > Translation Manager**, no longer Content > Del001.
- The permissions are under **Del001 menu** in the role tree, no longer under Content. Their identifiers do not change.
- `setup:upgrade` grants "Del001 menu" to every role that could already view Translation Manager (`Setup/Patch/Data/GrantDel001Menu.php`). Without it, a restricted account loops on "access denied" at login. The other permissions do not change.
- The "Del001" tab of the configuration comes from Core.
- `Del001_Core` 1.x is required.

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
