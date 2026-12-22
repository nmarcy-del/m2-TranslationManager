# V0.3.2 — corrections et fichiers modifiés

Date : 1 novembre 2026. Deux archives ACL corrigées fournies, identiques : SHA-256 `ff51cf5eb10d91df28598ea3919a846df352e07576fa83f67dc944aae50cf5f1`. Aucune source de module provenant d'un dépôt distant ou d'une autre version intermédiaire n'est utilisée comme base.

## Défauts confirmés et corrections limitées

| Défaut reproduit dans la base fournie | Correction | Preuve |
|---|---|---|
| Une clé uniquement nl_NL entre dans la grille fr_FR et y devient faussement « sans traduction » | Construire les clés de la grille à partir des contextes de la locale affichée. L'export explicite Toutes/Sélection peut demander l'union multilingue | qa/evidence/services-before.log puis services.log |
| Une surcharge sans source d'un module réapparaît dans un catalogue limité à ce module | Conserver le périmètre de clés connu du module ; ne pas ajouter une surcharge de clé étrangère à ce périmètre | services-module-before.log puis services.log |
| L'export filtré reçoit un tri effectif DESC mais retrie alphabétiquement les phrases | Partager le même tri entre grille et export ; conserver cet ordre lors de la création des lignes | services-sort-before.log puis services.log |
| Les sources fournies ne sont pas certifiées pour l'ancien bundle lot B | Recompiler les sources fournies, deux fois en arbres propres, livrer les nouveaux assets et la preuve des octets | build.log, BUILD_PROVENANCE.json et tests de correspondance |

Aucun remplacement des traductions absentes par une valeur inventée. `Catalog::value()` et les huit gardes du moteur livrés dans la base sont inchangés. Le scanner, la résolution native, l'héritage, les priorités, le writer et son historique restent inchangés.

## Fichiers de module modifiés par rapport à l'archive corrigée

| Fichier | Modification |
|---|---|
| Model/Workspace/Catalog.php | Périmètre des clés dans entries() ; méthode sortEntries() commune ; page() l'utilise. Aucune modification de value() ni de constructeur |
| Model/Workspace/Transfers.php | Union explicitée pour export Toutes/Sélection ; même tri que la grille, suppression du retri alphabétique forcé |
| Controller/Adminhtml/Api/Request.php | Version bootstrap 0.3.2 uniquement |
| ui/src/main.tsx | Affichage/data-version 0.3.2 uniquement ; aucun composant réécrit |
| composer.json | Version 0.3.2 |
| ui/package.json | Version 0.3.2 et packageManager npm@11.9.0 ; versions de dépendances inchangées |
| ui/package-lock.json | Version racine 0.3.2 uniquement ; graphe et versions de dépendances conservés |
| ui/tests/source-contracts.test.mjs | Cohérence des versions manifeste/lock au lieu de la constante 0.3.1 |
| view/adminhtml/web/app/app.js, app.css | Nouveaux assets issus des sources livrées, pas de l'ancien lot B |
| README.md | Instructions et limites de la présente livraison |
| MANIFEST.sha256 | Recalcul intégral des fichiers réellement livrés |

Ajouts : ui/.nvmrc, ui/tests/build-contract.test.mjs, docs/v032/* (rapports, preuve et inventaire SHA détaillé). Tous les autres fichiers du module sont conservés ; notamment **tous les XML et tous les constructeurs**. `FILE_CHANGES.json` donne l'inventaire exhaustif ajouté/modifié/supprimé avec les empreintes avant/après.

## Stabilisation de la livraison

La base jointe possède déjà des modes ZIP 0644 corrects et le titre ACL corrigé : aucune nouvelle correction XML arbitraire. Les 12 XML sont maintenant validés contre leurs vrais XSD du tag 2.4.8, avec un contrôle négatif du titre ACL. L'archive V0.3.2 fixe explicitement les modes POSIX des répertoires et fichiers et les vérifie après extraction.

Les incidents DI et MSI signalés concernent aussi le déploiement et la fixture : procédure ciblée et vérificateur réel fournis ; pas de mutation de l'installation ou de la fixture non fournie. Aucun nouveau constructeur, patch SQL, ou changement de mécanisme de résolution n'est ajouté pour les contourner.

QA et scripts ajoutés hors module : nouvelles suites PHP services/HTTP/DI/CLI avec doubles explicitement identifiés, XSD et validation hors ligne, contrôles de migration structurels, gardes de sources, build reproductible, navigateur/API simulée, audits d'archive et tests du déploiement dans des répertoires factices. Ils ne sont jamais découverts par l'autoload Magento du module.
