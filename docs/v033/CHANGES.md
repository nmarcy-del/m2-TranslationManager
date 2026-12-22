# V0.3.3 — correctifs et fichiers

Base exclusive V0.3.2 complète : `c666b391b1aa8bc4339295e32593b3ba0920a53f3b27b7ffc8824304f155e40c`. Le scénario original est reproduit avec le Catalog exact extrait de cette archive dans qa/fixtures/Catalog_v032.php : 23 fichiers/239 Mio dont 22 expirés, allocation 20 Mio refusée. La V0.3.3 libère les expirés avant allocation et conserve le valide.

## Fichiers fonctionnels

| Fichier | Justification |
|---|---|
| Model/Workspace/SnapshotLifecycle.php (ajout) | Cycle de vie privé unique : expiration metadata, dépendances/jobs, Gate, nettoyage, quota inchangé, publication atomique, vérification de suppression, inventaire et bilan |
| Model/Workspace/CapacityException.php (ajout) | Échec de capacité attendu, message sans chemin/contenu privé, distinction quota et taille |
| Model/Workspace/Catalog.php | Délégation put/read/cleanup et cibles/inventaire au service ; injection de la dépendance. Tout le reste, notamment prepare/value/entries/sort/page, reste inchangé |
| Model/Jobs.php | Appel au nettoyage périodique dans runUnlocked sous les verrous existants, même sans jobs ; erreur journalisée sans nouvelle suppression SQL |
| Model/Workspace/Maintenance.php | Même politique pour purge_expired/clear_direct, signatures et suppression vérifiées ; comptes et bilan de nettoyage |
| Controller/Adminhtml/Api/Request.php | Réponses 409/413 et code de capacité stable ; bootstrap 0.3.3 |
| ui/src/maintenance.tsx | Quelques compteurs et dernier bilan dans le panneau existant ; aucune nouvelle navigation |
| ui/src/main.tsx | Affichage de version uniquement |
| composer.json, ui/package.json, ui/package-lock.json | Version 0.3.3 ; graphe des dépendances inchangé |
| ui/tests/source-contracts.test.mjs | Version et contrats quota/maintenance |
| ui/tests/build-contract.test.mjs | Preuve de compilation V0.3.3 |
| view/adminhtml/web/app/app.js et app.css | Assets recompilés depuis les sources livrées ; deux builds propres identiques |
| README.md, docs/v033/*, MANIFEST.sha256 | Documentation, preuves et intégrité |

Tous les XML, db_schema.xml, le moteur natif, le scanner, les priorités, WebsiteScope, Gate, les transferts CSV, le writer, l'historique, les commandes CLI et les signatures SQL restent inchangés. Aucune migration, aucune augmentation de quota, aucune V0.4.

## QA, livraison et traçabilité exhaustive

FILE_CHANGES.json recense **tous** les ajouts/modifications/suppressions de la livraison complète et leurs empreintes avant/après, sauf les deux manifestes et le fichier d'inventaire lui-même (pour éviter l'auto-référence). Les changements QA incluent setup/constructeur, garde de base V0.3.2, assertions HTTP, cycle de vie/saturation, concurrence multi-processus, runner, contrats et navigateur ; les scripts d'assemblage/installation/tests de livraison portent la version 0.3.3. Les preuves finales sont dans qa/evidence ; les documents V0.3.2 et leurs anciennes preuves restantes sont historiques, non annoncés comme réexécutés.

Les scripts restent hors du module Magento. Le paquet module est plat ; le paquet complet sépare module/, qa/, scripts/ et documents/. Les permissions et manifestes sont revérifiés sur les ZIP finaux après extraction.
