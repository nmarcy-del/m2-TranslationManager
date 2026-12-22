> **SOURCE CANDIDATE V0.4.0 — NON INSTALLABLE :** les assets React `app.js` / `app.css` sont volontairement absents tant que `scripts/build_release_v040.py` (à la racine du paquet source) n’a pas effectué la double compilation, la preuve et tous les tests. La V0.3.4 reste la référence installée. Voir `README_LOT_C.md`.

# Del001 Translation Manager V0.3.4

Base exclusive : V0.3.3 fournie. Correctif d'export multilingue/multistore : chaque colonne possède une locale et une Store View explicites. La locale d'administration ne détermine jamais les valeurs exportées. Les contextes manquants sont préparés sans job de découverte ; les contextes valides peuvent être réutilisés.

Le moteur natif, Catalog, les priorités de thèmes, le writer, l'historique, le schéma SQL et les limites de stockage V0.3.3 restent conservés. La rétention des aperçus est étendue à toutes leurs sources. Aucune fonctionnalité V0.4.

Installer uniquement module/ dans app/code/Del001/TranslationManager, ou utiliser le ZIP module plat. Ne jamais déployer qa/ : il contient des doubles PHP et des fixtures. Les sources React, configurations, lockfile et assets correspondants sont inclus, sans node_modules.

Lire docs/v034/UPDATE_ROLLBACK.md avant installation : le constructeur Transfers reçoit une nouvelle dépendance et les anciennes classes DI doivent être traitées. Contrats et limites dans API_EXPORT.md ; résultats PASS/FAIL/NON TESTÉ dans TEST_REPORT.md ; fichiers dans CHANGES.md et FILE_CHANGES.json ; compilation dans BUILD_PROVENANCE.json. Les documents V0.3.1/2/3 sont historiques.

Aucun Magento ou dépôt utilisateur modifié. Les tests locaux et simulés ne constituent pas une recette Magento réelle.
