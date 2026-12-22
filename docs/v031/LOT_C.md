# Lot C — Consolidation et QA indépendante (1er novembre 2026)

Ce paquet **cumulatif** reprend le lot B, lui-même cumulatif du lot A. La seule modification de code/packaging dans ce lot C est la suppression du script Composer `test` qui pointait vers un répertoire `tests/` volontairement absent du ZIP de déploiement. Les classes métier, PHP de maintenance, API, moteur de résolution et bundles React sont **identiques aux sources du lot B**, sauf ce changement de manifeste Composer.

## Vérifications effectuées ici

- **15 assertions isolées** sur les vraies classes de maintenance avec DB simulée (suppression ciblée, variantes par module, purge globale, prévention des purges pendant un job actif, dérive des cibles, propriété et confirmation des plans, conservation des surcharges/historiques, nettoyage des fichiers et journal d'audit).
- **7 assertions** sur le vrai catalogue PHP avec 10 003 clés **synthétiques** : pagination, recherche, états, filtres de provenance, mode de lecture. Pic mesuré avec PHP 8.4 CLI et 512 Mio : **80 Mio** pour ce banc; ce n'est **pas** une mesure du chargement Magento réel.
- **13 assertions** sur la logique réelle d'export/import avec des snapshots en mémoire : export matriciel multi-locale, sélection et filtres, absence de locale préparée, sûreté tableur, import avec colonne ignorée, dry-run, décision de changement et refus d'une prévisualisation invalide. L'écriture de surcharges est simulée, non exécutée sur Magento.
- Syntaxe PHP, syntaxe JS et XML, intégrité du manifeste et empreintes du moteur de résolution.

Le dossier `qa/` et ses stubs sont livrés **séparément**, hors du module installable. Les **17/17** de l'audit multistore V0.3.0 viennent de la recette de l'utilisateur et **n'ont pas été réexécutés sur V0.3.1**.

## NON TESTÉ / points bloquants avant validation de production

1. **Magento 2.4.8 réel** : exécuter `setup:upgrade` sur une copie, vérifier l'évolution déclarative de `del001_tm_context` (`index_module` + unicité), `setup:di:compile` si désiré, navigation admin, ACL et HTTP.
2. **UI Chrome/Firefox réelle** : les captures des lots A et B reposent sur une API simulée; pas de test contre le Magento de l'utilisateur dans cet environnement.
3. **Concurrence sur MySQL réel** : tests actuels en mémoire avec verrou admission par stubs; rejouer avec jobs cron et requêtes concurrentes.
4. **Import transactionnel réel, régression Magento multistore, suppression d'index** : contrôler conservation de `del001_tm_override` et `del001_tm_history` par comparaison SQL avant/après.
5. **Sources TypeScript/React absentes** des seuls ZIP A/B reçus. Le bundle compilé fourni par Work est conservé à l'identique. Exiger les sources correspondantes avant une maintenance frontend ultérieure.

Voir `INDEX_MIGRATION.md` pour les sauvegardes et le retour arrière, et le rapport QA externe pour les commandes de recette.
