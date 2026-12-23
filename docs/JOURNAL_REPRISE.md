# Journal de reprise

## Contexte stable

- Module `Del001_TranslationManager`, dépôt GitHub `nmarcy-del/m2-TranslationManager`, branche de travail `develop`.
- Tout changement sous `ui/` impose de recompiler le bundle et de mettre à jour `docs/v040/BUILD_PROVENANCE.json` (vérifié par les tests Node).
- `MANIFEST.sha256` liste les fichiers du paquet : le régénérer après chaque modification.
- Licence : GPL-3.0-only comme Core, à partir de la 0.5.0 (décision de Nathan, 23/12/2026). La 0.4.0 publiée reste en MIT + Commons Clause.
- Pas de dossier `tests/` à la racine (interdit par un test) : les tests PHP vont dans `qa/`.
- `scripts/build_release_v040.py`, `tests/comparison_contract.php` et l'ancien `qa/`, cités par les documents historiques, ne sont pas dans le dépôt.
- Interface d'administration : classes natives de Magento d'abord. Aucune couleur en dur ; à défaut de classe, `var(--del001-<jeton>, <valeur native>)` (vérifié par les tests Node). Éléments communs dans `ui/src/common.tsx`.
- Instance de test : `~/projects/magento-compat/magento-248` (`magento248.test`). Le profil 248 de `magento-test-lab` pointe vers une instance qui n'a plus ni conteneur ni volume.

## État évolutif (23/12/2026)

**Fait**
- 0.4.0 publiée le 23/12/2026 : étiquette `v0.4.0` et `master` sur `1d54f08`. Recettes PASS de la 2.4.6 à la 2.4.9 : `docs/v040/TEST_REPORT.md`. Détail des travaux : `docs/JOURNAL_ARCHIVE.md`.
- 0.5.0 en cours sur `develop`, version encore à 0.4.0 dans le code, détail dans `docs/v050/CHANGES.md` :
  - `4bda304` : menu et droits communs de `Del001_Core`, dépendance obligatoire, migration des rôles.
  - `1fd05cd` : alerte sur les surcharges dormantes, en lecture seule. Limite : une surcharge écrite en PHP pour un thème d'exception (User-Agent, design planifié) est signalée à tort.
  - `1234ac3` : licence GPL-3.0-only.
- Tests du dépôt PASS (54 Node, deux scripts PHP). Les deux premiers lots ont passé la recette sur la 2.4.8 en mode `default`, services réels et Chromium EN et FR.
- Décision : pas de tâche cron pour réécrire `js-translation.json`, commun à toutes les Store Views d'un même thème et d'une même langue.
- Nathan pousse lui-même depuis son terminal : GitHub refuse la clé de Bis.

**Recettes** (`backups/tm040-scripts/` de l'instance 2.4.8)
- `recette_services.php`, `recette_transferts.php [taches cron]`, `recette_http.php` (droits), `recette_commande.php [client|async]`, `recette_emails.php [async]`, `recette_varnish.php`.
- `version/` : installation, production, comptes et parcours Chromium sur une archive (`r.sh`, `db.sh`, `clean.php`, `en/nav.cjs`, `fr/nav.cjs`), avec ou sans 2FA. `maj/` : aller-retour de version. `captures/` : captures du README.
- L'alerte sur les surcharges dormantes n'y a pas de script : la recette jetable a été supprimée.
- Ne pas copier `qa/` dans `app/code` : `setup:di:compile` échoue dessus (`git archive` l'exclut).

**Prochaine étape** : préparer la 0.5.0, à lancer par Nathan :
1. numéro de version (`composer.json`, `ui/package.json` et son lockfile, `Request.php`, `main.tsx`, tests), bundle recompilé avec Node 24.22.x, `BUILD_PROVENANCE.json` et manifeste ;
2. recette sur la 2.4.6, la 2.4.7 et la 2.4.9, et en mode production, alerte comprise ;
3. rapport de tests, puis étiquette et release.

Proposés, non validés : édition de plusieurs Store Views, export sur une page, suppressions. Cible : Luma ; Hyvä hors périmètre et non testé.

**À signaler** : le `LICENSE` de `m2-modules-core` porte encore le nom de `m2-AdminUiColorTheme` ; non corrigé, autre dépôt.

**Piège** : la première visite de la boutique génère `js-translation.json` et rend l'index périmé, ce qui est normal.

**Non testé** : droits `edit`, `index` ou `maintenance` isolés, stratégie JS « embedded », client connecté dans un navigateur, GraphQL et SOAP (sans surcharges), Magento 2.4.5, PHP 8.1, mode production ailleurs que sur la 2.4.8, interface traduite sur la 2.4.7.

**Reporté** : rapport CSV comparatif ; association des colonnes `locale@store_code` (recompilation de l'UI) ; réutiliser un instantané encore valide si le quota gêne (environ 50 lectures directes par heure).

**Instance de test**
- Conteneurs `magento_248-*` démarrés, mode `default`, cron arrêté et crontab retirée (`bin/magento cron:install` puis `service cron start` en root pour le relancer ; à l'arrêt, tuer aussi les `queue:consumers:start` restants), code du module égal à `1fd05cd` (licence GPL et derniers documents non recopiés), aucune surcharge de recette. Store View `tm_recette_fr` conservée, `nginx.conf` vide reconstruit.
- Nginx de `magento_248-app-1` : tout envoi de plus de 16 Ko échoue en 500 si le conteneur est recréé. Refaire `chown app` sur `/var/cache/nginx/client_temp` et `fastcgi_temp`.
- Sauvegardes d'avant dans `backups/tm040-*` de l'instance, scripts de recette dans `backups/tm040-scripts/` (à copier dans `/tmp/tm040` du conteneur `magento_248-phpfpm-1`).

**Autres instances** (`~/projects/magento-compat/magento-24{6,7,9}`, arrêtées, module retiré, base et `config.php` d'origine)
- Une seule instance à la fois peut avoir son conteneur `app` démarré : elles partagent les ports 80 et 443.
- `app/code` appartient à root : faire `chown 1000:1000` avant d'installer le module.
- `nginx.conf` était vide sur la 2.4.6 et la 2.4.7 (tout répondait 404) : reconstruit depuis `nginx.conf.sample`, avec `fastcgi_pass $fastcgi_backend;`. Laissé en place.
- La 2FA est désactivée sur la 2.4.9 : `module:enable Magento_TwoFactorAuth` avant les recettes. `db:status` y demande déjà un `setup:upgrade` sans le module.
- Scripts : remplacer `magento248` par l'hôte voulu dans `recette_*.php` ; Chromium avec `H=magento247.test node nav_ui.cjs` (compte `nav_account.php`) et `nav_shop.cjs set`. La toute première connexion peut échouer (« Invalid Form Key ») : relancer.

**Commandes**

```bash
php qa/regressions_v040.php && php qa/snapshots_v040.php && node --test ui/tests/*.mjs
sha256sum -c --quiet MANIFEST.sha256
```
