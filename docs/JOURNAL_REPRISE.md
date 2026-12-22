# Journal de reprise

## Contexte stable

- Module `Del001_TranslationManager`, dépôt GitHub `nmarcy-del/m2-TranslationManager`, branche de travail `develop`.
- Tout changement sous `ui/` impose de recompiler le bundle et de mettre à jour `docs/v040/BUILD_PROVENANCE.json` (vérifié par les tests Node).
- `MANIFEST.sha256` liste les fichiers du paquet : le régénérer après chaque modification.
- Licence : MIT + Commons Clause (décision de Nathan, 22/12/2026). Usage en boutique permis, revente interdite.
- Pas de dossier `tests/` à la racine (interdit par un test) : les tests PHP vont dans `qa/`.
- `scripts/build_release_v040.py`, `tests/comparison_contract.php` et l'ancien `qa/`, cités par les documents historiques, ne sont pas dans le dépôt.
- Interface d'administration : classes natives de Magento d'abord. Aucune couleur en dur ; à défaut de classe, `var(--del001-<jeton>, <valeur native>)` (vérifié par les tests Node). Éléments communs dans `ui/src/common.tsx`.
- Instance de test : `~/projects/magento-compat/magento-248` (`magento248.test`). Le profil 248 de `magento-test-lab` pointe vers une instance qui n'a plus ni conteneur ni volume.

## État évolutif (22/12/2026)

**Fait**
- V0.4.0 installée et testée sur Magento 2.4.8. Défauts corrigés et résultats : `docs/v040/CHANGES.md`, `docs/v040/TEST_REPORT.md`. Commité sur `develop`. Dépôt GitHub public ; Nathan pousse lui-même avec sa clé (GitHub refuse celle de Bis).
- Testés : comparaison, import et export de bout en bout, dictionnaire JS en boutique, mode production et déploiement statique.
- URL versionnée du dictionnaire JS, gardé en cache par le navigateur. Tests du dépôt, Chromium et recettes services et import/export : PASS.
- Cron Magento réel : indexation, export et import traités par `del001_tm_jobs` sans lancement manuel, PASS. Recette : `recette_transferts.php taches cron` (sans `cron` : worker manuel).
- Commande invité en HTTP avec surcharges : les surcharges manquaient en REST et dans les e-mails, corrigé (`Plugin/Translate.php`, `Model/CurrentScope.php`), PASS. Recette : `recette_commande.php`.
- Même parcours dans Chromium par le plugin Claude in Chrome : PASS. Données de test : `nav_commande.php set|mail|clean`. L'extension est dans le Chromium de Debian (`/usr/bin/chromium`), qui doit être ouvert ; pas dans les Chrome Flatpak.
- Aller-retour 0.4.0 → 0.3.4 → 0.4.0 : PASS, procédure corrigée. Scripts dans `backups/tm040-scripts/maj/` ; code 0.3.4 dans `~/projects/backups/tm-v040-preinstall-20261110-073823/`.
- Sélecteur de langue qui reste sur l'ancienne langue avec le cache de page intégré : même résultat module désactivé, donc hors module.
- Commande d'un client connecté en HTTP : PASS. Recette : `recette_commande.php client` (sans `client` : invité).
- E-mails de commande asynchrones, FR et EN dans le même processus : PASS. Recette : `recette_commande.php async`.
- Interface d'administration refondue avec les classes Magento, compatible avec le module couleur : PASS dans Chromium avec cinq palettes. Installée sur l'instance avec `Del001_Core` et `Del001_AdminUiColorSwap`. Ne pas copier `qa/` dans `app/code` : `setup:di:compile` échoue dessus (`git archive` l'exclut). Détail dans `docs/v040/CHANGES.md`.
- Suite du lot 1 : bandeau « sources communes, pas les surcharges » dans la vue de toutes les Store Views, bouton d'index masqué dans cette vue, message de retrait corrigé. Bundle installé sur l'instance. Import, export et index périmé testés : PASS.
- Simplification de l'interface (lot 1) : trois onglets, source automatique, limite de module visible. PASS dans Chromium. Proposés ensuite, non validés : édition de plusieurs Store Views, export sur une page, alerte sur les surcharges dormantes, suppressions.
- Documentation : `docs/GUIDE_UTILISATEUR.md` et `docs/GUIDE_TECHNIQUE.md`, écrits d'après le code, captures dans `docs/images/`. À tenir à jour avec l'écran. L'exemple d'écriture en PHP n'a pas été exécuté.
- Décision : pas de tâche cron pour réécrire `js-translation.json`, commun à toutes les Store Views d'un même thème et d'une même langue.

**Prochaine étape** : finir la recette du lot 1, dans un onglet à soi (ne pas toucher à celui de Nathan) :
1. Droits partiels, avec le rôle jetable `tm_recette_nav` : `php /tmp/tmdemo/tm_role.php view` (puis `view,import` et `view,export`), recharger l'écran, vérifier onglets et boutons, puis **toujours** `php /tmp/tmdemo/tm_role.php restore`, qui doit répondre « identique : true ».
2. Revoir à l'écran le message « Surcharge retirée ».
3. Reporter le résultat dans `TEST_REPORT.md`, régénérer `MANIFEST.sha256`, commiter, donner à Nathan la commande de push.

Ensuite, à confirmer par Nathan : une autre version de Magento.

**État de démo à nettoyer quand Nathan dit avoir fini de jouer** : compte et rôle `tm_recette_nav`, surcharge « Add to Cart » → « Hop, au panier ! », tâches 69 à 72. Se déconnecter d'abord dans l'onglet, puis `php /tmp/tmdemo/ui_data.php end`, `php /tmp/tmdemo/nav_account.php delete`, supprimer `/tmp/tmdemo` et `/tmp/tm_state.php` du conteneur. Vérifier avant que les lignes au-dessus de `ui_base.json` viennent bien de ce compte. Palette `dark` et modules installés : à garder.

**Piège** : la première visite de la boutique génère `js-translation.json` et rend l'index périmé, ce qui est normal.

**Non testé** : interface refondue avec des droits partiels, stratégie JS « embedded », vrai Varnish, client connecté dans un navigateur, e-mails de facture, d'expédition et d'avoir, GraphQL et SOAP (sans surcharges), Magento 2.4.5 à 2.4.7 et 2.4.9, mise à jour et retour arrière en mode production.

**Reporté** : rapport CSV comparatif ; association des colonnes `locale@store_code` (recompilation de l'UI) ; réutiliser un instantané encore valide si le quota gêne (environ 50 lectures directes par heure).

**Instance de test**
- Conteneurs `magento_248-*` démarrés, mode `default`, cron arrêté et crontab retirée (`bin/magento cron:install` puis `service cron start` en root pour le relancer ; à l'arrêt, tuer aussi les `queue:consumers:start` restants), module à la version de `develop`, aucune surcharge active. Store View `tm_recette_fr` conservée, `nginx.conf` vide reconstruit.
- Nginx de `magento_248-app-1` : tout envoi de plus de 16 Ko échoue en 500 si le conteneur est recréé. Refaire `chown app` sur `/var/cache/nginx/client_temp` et `fastcgi_temp`.
- Sauvegardes d'avant dans `backups/tm040-*` de l'instance, scripts de recette dans `backups/tm040-scripts/` (à copier dans `/tmp/tm040` du conteneur `magento_248-phpfpm-1`).

**Commandes**

```bash
php qa/regressions_v040.php && php qa/snapshots_v040.php && node --test ui/tests/*.mjs
sha256sum -c --quiet MANIFEST.sha256
```
