# Rapport V0.3.2 — PASS / FAIL / NON TESTÉ

Date : 1 novembre 2026. Base : archive V0.3.1 ACL corrigée, SHA-256 `ff51cf5eb10d91df28598ea3919a846df352e07576fa83f67dc944aae50cf5f1`. Double joint identique. Aucun accès à l'installation, à la base ou aux dépôts utilisateur.

## Résultats exécutés

| Contrôle | Résultat | Preuve et portée |
|---|---|---|
| Réception et intégrité de la base | PASS | Deux archives identiques ; empreintes des fichiers dans qa/fixtures/source-provenance.json |
| PHP et templates | PASS | PHP 8.3.6 lint du module, des templates et des scripts QA ; php-lint.log |
| Tous les XML Magento | PASS | 12 fichiers validés avec 44 XSD officiels transitifs du tag 2.4.8, hors réseau lors de la validation ; validate_xml.log et référence SHA-256 |
| Titre ACL trop long | PASS | Contrôle négatif 51 caractères rejeté par le vrai XSD, titre livré valide |
| DI locale et CLI | PASS simulé | Graphe de 23 types du module, dont factory simulée, sept racines ; options/JSON/code retour des deux vraies commandes avec double Console ; di_cli.log |
| Contrôleur/API/worker | PASS simulé | Bootstrap, direct/index absent, page, POST admission, ACL index/maintenance, index explicite, worker et JSON invalide ; http.log |
| Services et non-régression | PASS simulé | Vrais services et writer, PDO SQLite avec adaptateur minimal, collecteur natif remplacé par rejeu de lignes attendues ; services.log |
| Contrats frontend/backend | PASS | 18 tests Node, dont correspondance de toutes les sources/configs et des assets ; frontend-contracts.log |
| Installation npm et TS/Vite | PASS | Deux arbres propres, deux npm ci, tsc --noEmit strict puis Vite ; build.log |
| Reproductibilité des assets | PASS | JS et CSS identiques octet pour octet entre les deux builds ; sources/versions/outils et SHA dans BUILD_PROVENANCE.json |
| Navigateur sur assets compilés | PASS simulé | Six parcours critiques plus absence d'erreur React/form_key ; réponses API simulées issues de données des services ; browser-checks.log, browser-complete.json, browser-calls.json et capture étiquetée |
| Schéma V0.3.1 → V0.3.2 | PASS structurel | db_schema.xml identique, aucune nouvelle DDL ; schema_compatibility.log |
| Delta V0.3.0 / clé peuplée | PASS structurel/modèle | Delta limité à index_module et clé unique ; préservation id/génération et variante de module en SQLite ; ce n'est pas une migration Magento |
| Conservation du moteur | PASS octets | Huit gardes originales, tous les autres PHP/XML de base inchangés hors trois fichiers documentés ; source_guards.log |
| Permissions/structure/manifestes ZIP | PASS | Audit de chaque entrée et extraction réelle, fichiers 0644, dossiers 0755, scripts 0755, aucun stub/test PHP dans module/ ; packaging.log |
| Script de remplacement de code | PASS répertoires factices | Dry-run sans écriture, backup DB requis, retrait des anciens stubs, backup/rollback de code et refus de chemins dangereux ; deployment.log |

Ces lignes sont des catégories de preuves ; ne pas additionner les comptes comme une certification globale indépendante. Les fichiers qa/evidence/results.json et release-checks.json détaillent les sorties finales et codes de retour. Les dépendances n'ont pas été actualisées pour ajouter des fonctionnalités.

## Échecs reproduits puis corrigés

| Cas de la base V0.3.1 fournie | Résultat initial | Résultat final |
|---|---|---|
| Clé présente seulement dans une locale forcée faussement affichée dans la locale courante | FAIL reproduit, services-before.log | PASS |
| Surcharge de clé étrangère à un module réintroduite dans son catalogue limité | FAIL reproduit, services-module-before.log | PASS |
| Export filtré ne respectant pas le tri effectif DESC | FAIL reproduit, services-sort-before.log | PASS |

Ces FAIL décrivent la base, pas une assertion finale laissée en échec. Détails et fichiers modifiés dans CHANGES.md et FILE_CHANGES.json.

## Non exécuté sur Magento réel

| Contrôle | Résultat | Motif / suite à donner |
|---|---|---|
| `setup:di:compile`, factories/interceptors, vrai ObjectManager et vraie CLI Magento | NON TESTÉ | Magento absent ; qa/magento-check.php et procédure fournis |
| `setup:upgrade` depuis V0.3.0 sur MySQL et rollback DB | NON TESTÉ | Pas de clone MySQL/Magento ; seulement analyse de schéma et modèle local |
| Recette multistore native V0.3.2, priorités et héritage | NON TESTÉ | Vos 17/17 V0.3.0 sont une preuve externe ; à rejouer sur cette version |
| Migration SQL V0.3.1 déjà réussie chez l'utilisateur | INFORMATION EXTERNE | Aucune nouvelle exécution revendiquée ici |
| MSI, stock, pages produit, panier/checkout | NON TESTÉ | Fixture MSI non jointe, installation absente ; contrôle read-only fourni |
| Vraies sessions/CSRF/CSP, serveur admin et URL JS/CSS Magento | NON TESTÉ | Navigateur local sur API simulée uniquement |
| Concurrence MySQL/distribuée, cron réel, mémoire/CPU sur ~10 000 sources réelles | NON TESTÉ | Infrastructure et catalogue réels absents ; aucune extrapolation de la fixture locale |
| PHP 8.4, autres OS/versions Node et navigateur Chromium actuel par défaut | NON TESTÉ | Outillage observé : PHP 8.3.6, Node 24.22.1, npm 11.9.0, TypeScript 5.9.3, Vite 6.4.5, Chromium headless 133 avec Playwright 1.62.1 |

La V0.3.2 fournit un candidat installable et reproductible localement. Elle n'est pas annoncée comme certifiée par une recette Magento réelle. Voir NON_REGRESSION.md et INSTALL_ROLLBACK.md avant adoption.
