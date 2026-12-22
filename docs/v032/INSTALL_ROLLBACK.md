# Installation et rollback — Magento 2.4.8 / Docker Mark Shust

## Avant de commencer

Procédure fournie pour votre copie de recette ; aucune commande ci-dessous n'a été exécutée sur votre Magento. L'absence de recette réelle V0.3.2 est détaillée dans TEST_REPORT.md.

La livraison complète contient module/, qa/, scripts/ et documents/. Seul **module/** va dans app/code/Del001/TranslationManager. Le ZIP module seul possède registration.php directement à sa racine. Ne conserver aucun ancien module/backup ou test PHP sous app/code ; Magento peut les découvrir pendant la compilation DI. Vérifier SHA256SUMS.txt et les manifestes.

Dans une arborescence Mark Shust habituelle, le code Magento est dans `src/` et les wrappers sont dans `bin/` à la racine du projet Docker. Les exemples `bin/magento` désignent le wrapper de ce projet, exécuté dans l'environnement PHP du conteneur. Adapter au layout réel ; ne pas utiliser le PHP hôte par inadvertance. Un Python hôte suffit au script code-only.

Faire une sauvegarde DB cohérente selon la procédure de votre stack, ainsi qu'une copie complète du module installé, de ses permissions, de la configuration et des fichiers privés du module sous var/. La sauvegarde DB n'est pas vérifiée par le script : son existence ne garantit ni son intégrité ni sa fraîcheur. Conserver le backup de code **hors de app/code et hors de la racine Magento**.

Finir ou annuler les jobs en attente, y compris export/import, et laisser expirer les anciens aperçus avant le basculement. Activer la maintenance et suspendre le cron/worker du projet selon votre procédure. Cela évite que PHP ou le worker lisent le code pendant son remplacement. Arrêter l'accès admin aux anciennes pages.

## Remplacer le code, sans commande Magento implicite

Depuis la racine de la livraison complète, simulation (aucune écriture) :

```bash
python3 scripts/install_code.py \
  --magento-root /chemin/projet-markshust/src \
  --backup-dir /chemin/sauvegardes/tm-avant-032
```

Le parent du répertoire de backup doit déjà exister. Après contrôle du chemin et des sauvegardes, ajouter `--db-backup /chemin/backup.sql.gz --apply-code`. Le script vérifie les empreintes de module/, refuse les symlinks et les versions inconnues, prépare une copie, sauvegarde le module existant complet, puis le remplace. En cas d'exception de copie il tente de restaurer le backup. Il n'exécute ni SQL, ni Docker, ni Magento, ni purge de caches/classes générées. Un arrêt brutal du processus exige une restauration manuelle du code sauvegardé.

L'installateur attend une installation existante V0.3.0, V0.3.1 ou V0.3.2. Il est aussi possible de remplacer manuellement le dossier entier par le contenu de module/ après sauvegarde ; éviter une superposition qui conserverait de vieux tests PHP ou anciens fichiers.

Tous les fichiers du module sont livrés en **0644**, répertoires **0755**. registration.php n'a pas besoin d'être exécutable. Les scripts exécutables de la livraison sont 0755, hors module. Vérifier le propriétaire/groupe depuis le conteneur PHP : la lecture par PHP-FPM et l'écriture dans les emplacements Magento habituels doivent fonctionner. Ne pas appliquer chmod 777 ou un chown global à la boutique. Les fichiers privés créés par le module restent en 0600/0700 selon ses mécanismes existants.

## DI générée et assets statiques

V0.3.1 corrigée → V0.3.2 : **aucun constructeur ne change**. L'incident V0.3.0 → V0.3.1 peut cependant persister si d'anciennes classes générées ont été conservées. Sur la copie de recette, services arrêtés et sauvegarde faite, retirer uniquement `generated/code/Del001/TranslationManager` si ce dossier existe ; ne jamais y recopier les classes d'une autre version.

En mode developer, Magento peut régénérer les classes et les assets. Ne pas imposer `setup:di:compile` ou `setup:static-content:deploy` à chaque modification. Si une métadonnée DI compilée d'une ancienne version est encore utilisée, ou si la boutique tourne en mode production, effectuer **une compilation DI complète dans le cadre du déploiement** avec `bin/magento setup:di:compile`, puis conserver son code de sortie et son journal. Ne pas modifier manuellement les métadonnées DI partagées. Une erreur DI restante bloque la remise en service.

Les sources ui/ et les nouveaux app.js/app.css sont déjà compilés. Ne pas lancer npm dans le conteneur Magento actif. En developer, supprimer les anciennes copies statiques **du seul module** sous pub/static/adminhtml et var/view_preprocessed si elles masquent les nouveaux fichiers ; préserver .htaccess et tous les fichiers des autres modules. Utiliser le mécanisme standard de déploiement statique de la boutique en production.

Nettoyer les types nécessaires, par exemple `bin/magento cache:clean config layout block_html translate`, pas `cache:flush` global. Recharger la page admin et vérifier dans le navigateur les requêtes réelles JS/CSS, leur HTTP 200, le contenu V0.3.2 et les éventuelles erreurs CSP/session. Si OPcache ne vérifie pas les timestamps, redémarrer PHP-FPM selon la procédure de votre stack. L'URL Magento réellement servie n'a pas été testée ici.

## Schéma et migration

Depuis la V0.3.1 corrigée déjà migrée : db_schema.xml est strictement identique, aucun patch SQL ni nouvelle colonne. Vérifier `bin/magento setup:db:status`. Le module n'utilise pas de setup_version à incrémenter. Une installation dont l'état DB est déjà à jour ne nécessite pas de migration inventée pour la seule version Composer.

Depuis V0.3.0 : reprendre docs/v031/INDEX_MIGRATION.md. Le seul delta attendu est `del001_tm_context.index_module`, non nullable, défaut vide, et la clé unique `(scope_hash, controller_module, index_module)`. Les tables override/history ne changent pas. Sur **clone DB**, inspecter et exécuter `bin/magento setup:upgrade` selon votre procédure Magento ; contrôler le remplacement de l'ancienne clé unique à deux colonnes et la politique whitelist de votre installation. Ne pas forcer une opération destructive ni régénérer une whitelist à l'aveugle. Ce chemin MySQL/Magento n'a pas été exécuté ici ; le succès V0.3.1 communiqué par l'utilisateur est une preuve externe.

Contrôle manuel sur une copie, depuis le conteneur où le chemin de livraison est monté : `php /chemin/livraison/qa/magento-check.php /chemin/magento`. Il utilise le vrai ObjectManager, inspecte colonne/clé unique et les associations MSI. Il n'effectue pas d'écriture SQL mais le bootstrap peut générer les classes/caches habituels.

## Fixture multistore et MSI

Aucune archive de fixture MSI n'est jointe à cette mission : aucun Website ou stock n'est créé/modifié par la V0.3.2. Si MSI est activé, chaque Website frontend de la fixture doit être associé au stock attendu dans les sales channels. Le vérificateur liste les codes manquants dans inventory_stock_sales_channel ; corriger les associations par l'administration Magento ou votre script de fixture contrôlé, sur recette. Ne pas insérer des associations devinées dans les données existantes. Tester ensuite les pages produit, stock, panier et checkout : non exécuté ici.

## Recette réelle avant remise en service

Vérifier DI réelle, les deux commandes présentes avec `bin/magento list`, `bin/magento del001:translation:index --help` et `bin/magento del001:translation:jobs --help`. L'exécution du worker ou d'une indexation doit être volontaire, sur copie de recette avec vos IDs réels ; elle écrit dans les tables du module. Rejouer vos 17 vérifications multistore, lecture directe sans job/cron, index explicite, parité, filtres/tri/export, import sec puis confirmé, historique, purge ciblée et maintien des overrides. Capturer les URLs statiques, logs DI, migration et résultats. Réactiver cron puis sortir de maintenance seulement après réussite.

## Rollback

Remettre maintenance, arrêter les requêtes admin et le worker. Sauvegarder l'état courant et terminer/annuler les jobs V0.3.2. Restaurer le dossier de code V0.3.1 corrigé complet, y compris ses assets, depuis le backup ; ne pas mélanger sources d'une version et bundle d'une autre. Retirer les classes générées du seul module et ses anciens assets statiques, puis appliquer la même règle DI/developer/production et contrôler les URLs.

V0.3.2 → V0.3.1 : schéma identique ; pas de downgrade SQL ni d'effacement des traductions. Les formats d'overrides/historique ne changent pas. Préparer de nouveaux aperçus temporaires après retour arrière.

Retour à V0.3.0 : les variantes d'index partiel V0.3.1 ne sont pas interprétées par l'ancien code. Avant retour, purger les seuls index du module (jamais overrides/history) via maintenance avec confirmation, ou restaurer le backup DB cohérent prévu. Ne pas lancer automatiquement un downgrade déclaratif susceptible de supprimer la colonne ou des données. Une restauration DB complète peut perdre les commandes/modifications créées depuis la sauvegarde : la décision et la procédure appartiennent à l'opérateur. Valider à nouveau les parcours avant remise en service.
