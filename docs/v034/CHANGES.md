# Corrections et fichiers V0.3.4

Base exclusive : V0.3.3 jointe, SHA-256 `f7d41063458ed92333eaeb5a3b2fa66b96dd01ba96fc5bd190ab28ae9bc7a93f`. Aucune source d'un dépôt distant ou d'une autre version de travail utilisée.

Cause confirmée par lecture et tests : initialLocales initialisait une seule fois la liste d'export, y compris si la première vue était anglaise. Un changement de Store View ne réinitialisait pas cette liste. L'API V0.3.3 nécessitait ensuite que ces locales soient déjà préparées et choisissait une référence par locale, ce qui ne permettait pas deux colonnes en_US issues de vues différentes.

| Fichier de module | Modification / justification |
|---|---|
| Model/Workspace/ExportColumns.php (ajout) | Contrat de colonnes explicites, sources configurées, validation de l'origine et des contextes, préparation/réutilisation, choix exact par colonne, en-têtes, aperçu figé et validation finale des empreintes |
| Model/Workspace/Transfers.php | Délégation du nouveau contrat ; API historique sans columns conservée ; même writer CSV avec validation adaptée au contrat de l'aperçu |
| Model/Workspace/SnapshotLifecycle.php | Deux points de collecte des références étendus à catalog_tokens, pour retenir toutes les sources d'un aperçu ; reste du nettoyage inchangé |
| Controller/Adminhtml/Api/Request.php | Endpoint workspaceExportSources sous ACL export, version bootstrap 0.3.4 ; protections existantes conservées |
| ui/src/export-sources.tsx (ajout) | Éditeur de colonnes : source détaillée, ajout/suppression/ordre, locale avancée avec confirmation |
| ui/src/main.tsx | Suppression d'initialLocales, réinitialisation au changement de périmètre, cache et révisions/annulation, nouveau contrat et affichage des sources ; préparation forcée d'import conservée dans son mapping |
| composer.json, ui/package.json, ui/package-lock.json | Version 0.3.4, dépendances identiques |
| ui/tests/source-contracts.test.mjs, ui/tests/build-contract.test.mjs | Version/contrats sources-explicites et preuve de compilation |
| view/adminhtml/web/app/app.js, app.css | Assets reconstruits depuis les sources livrées |
| README.md, docs/v034/*, MANIFEST.sha256 | Documentation, inventaire et preuves |

Les fichiers Catalog, Reading, Indexer, AuditTranslator, WebsiteScope, Gate, Jobs, CsvMatrix, CsvCodec, writer, historique, stockage SQL et tous les XML sont conservés octet pour octet. Pas de migration SQL ni de nouvelle fonctionnalité V0.4. Aucun changement CSS, Vite ou TypeScript de configuration.

QA : nouveaux export034.php et browser_export034.cjs, contrôles HTTP d'ACL et de réponse, adaptation des constructeurs de tests, gardes contre la base fournie, maintien des tests de saturation/concurrence V0.3.3 et mise à jour du runner/assembleur/installateur. Les anciennes preuves sont historiques ; les résultats courants sont dans qa/evidence/results.json et release-checks.json.

FILE_CHANGES.json donne la liste exhaustive de tous les ajouts/modifications/suppressions de la livraison complète, avec SHA avant/après. Seuls les deux manifestes et le fichier d'inventaire lui-même sont exclus de cette liste auto-référentielle. Les modifications des journaux sont également recensées.
