# Update V0.3.4 → V0.4.0 and rollback

Update and rollback were run on Magento 2.4.8 in `default` and `production` modes, with overrides, history, an index and a restricted role: no data was lost. In production mode, the admin interface was opened in Chromium in both versions.

## Update

1. Back up the database, the module code and `var/del001_translation_manager`. Let the tasks finish or cancel them, enable maintenance mode, suspend the cron.
2. Replace the whole `app/code/Del001/TranslationManager` folder, do not copy over it. Do not deploy `qa/`.
3. Delete the compiled classes of the old version, then upgrade the database. Otherwise `setup:upgrade` stops on "Too few arguments to function … IndexCommand::__construct()" and the table added since V0.3.4, `del001_tm_admin_preference`, is not created.

   ```bash
   rm -rf generated/code generated/metadata
   php bin/magento setup:upgrade
   ```

4. Compile again, then redeploy the static files in production mode:

   ```bash
   php bin/magento setup:di:compile
   find pub/static -name js-translation.json -delete
   php bin/magento setup:static-content:deploy <locales>
   php bin/magento cache:flush
   ```

5. **Restricted admin roles**: open and save every role that gives access to Translation Manager, checking that "Content" is ticked. The permissions moved in the tree and Magento does not update existing roles.
6. Restart the cron, disable maintenance mode, open Content > Del001 > Translation Manager and check that the version is 0.4.0.

## Rollback

1. Maintenance mode on, cron stopped, tasks finished or cancelled.
2. Put the V0.3.4 code back (the whole folder), then run the commands of update steps 3 and 4, static files included.
3. `setup:upgrade` with the old code leaves `del001_tm_admin_preference` in place (verified). It only holds display preferences, which V0.3.4 ignores.
4. Empty `var/del001_translation_manager/workspaces/` before running the old code again. V0.3.4 cannot read compressed snapshots: it would keep them forever and they would fill the quota. This folder only contains temporary previews.
5. The defects fixed in V0.4.0 come back with the old code: see `CHANGES.md`.
