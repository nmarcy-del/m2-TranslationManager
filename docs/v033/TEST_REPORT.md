# Rapport V0.3.3 — PASS / FAIL / NON TESTÉ

Base exclusive : archive V0.3.2 jointe, SHA-256 `c666b391b1aa8bc4339295e32593b3ba0920a53f3b27b7ffc8824304f155e40c`. Date : 1 novembre 2026. Aucune installation, DB ou dépôt utilisateur modifié.

| Contrôle | Résultat | Preuve / portée |
|---|---|---|
| Incident dans le Catalog V0.3.2 exact | PASS — échec attendu reproduit | incident_baseline.log : 239 Mio/23 fichiers, 22 expirés non libérés, allocation 20 Mio refusée |
| Allocation vide, nettoyage avant quota, répétition | PASS | lifecycle033.log ; vraie logique et filesystem local |
| Saturation proche avec expirés | PASS | 22 fichiers supprimés, valide 19 Mio conservé, allocation suivante réussie |
| Saturation réelle par fichiers valides | PASS | 4 × 64 Mio ; erreur de capacité, aucune éviction de valide |
| Limites individuelles / nombre | PASS | 64 Mio et 500 fichiers conservés |
| Expiration, owner et confidentialité | PASS | expires autoritaire, mtime ancien non décisif, refus de token expiré non retenu/owner étranger, 0600/0700 |
| Aperçus et jobs | PASS local/simulé | Dépendances transitives, passage de frontière d'expiration, job import réellement exécuté sur infrastructure simulée après expiration nominale ; CSV de rapport conservé ; libération après job terminal |
| Fichiers incomplets, absents, réécrits | PASS | Conservation/signalement des illisibles et temporaires, vérification du contenu, nettoyage idempotent ; job illisible bloque conservativement |
| Concurrence | PASS locale réelle | 4 processus OS avec Gate et fournisseur flock ; 20 expirés supprimés, 90 valides, JSON atomiques et permissions. Ce n'est pas le fournisseur Magento/MySQL |
| Maintenance et cron indépendant | PASS local/simulé | Purge expirés metadata, clear_direct préserve les dépendances ; worker nettoie même sans consultation ni job en attente |
| Données SQL métier / CSV source | PASS local | Contenu des six tables inchangé par nettoyage/allocation/lecture ; CSV source inchangé. Import confirmé conserve ses écritures attendues |
| HTTP saturation et maintenance | PASS simulé | Vrai contrôleur : 409, code TEMPORARY_STORAGE_FULL, retryable et absence de chemin privé ; inventaire enrichi ; http.log |
| Non-régression V0.3.2 | PASS locale/simulée | services.log, http.log, di_cli.log ; direct/index, valeurs/statuts, import/export/historique/ACL et CLI selon les frontières décrites dans qa/README.md |
| Conservation du moteur | PASS octets | Huit gardes d'origine et tous les PHP/XML de base hors quatre fichiers existants documentés ; Catalog valeur/filtrage inchangés ; source_guards.log |
| PHP, XML/XSD, ACL | PASS | Lint module/templates/QA ; 12 XML / 44 XSD transitifs inclus depuis la base, titre ACL 51 caractères rejeté ; validate_xml.log |
| Frontend / build | PASS | 20 contrats Node ; deux npm ci et compilations TypeScript strict/Vite propres, JS/CSS identiques ; build.log et docs/v033/BUILD_PROVENANCE.json |
| Navigateur | PASS sur API simulée | Vrai bundle, six parcours + absence d'erreur/form_key ; bilan maintenance vérifié ; browser-checks.log et capture étiquetée |
| Schéma SQL | PASS structurel | db_schema.xml identique ; aucune nouvelle migration ; schema_compatibility.log |
| ZIP finaux après extraction | PASS | Manifestes complets, permissions 0644/0755, version, sources/assets, aucun test PHP dans module ; packaging.log |
| Script de mise à jour / retour de code | PASS sur dossiers factices | Dry-run, backup requis, isolation des anciens stubs, restauration sur erreur de copie injectée ; deployment.log |

Les sorties et codes de retour des contrôles finaux figurent dans qa/evidence/results.json et release-checks.json. Les fichiers logs suffixés « avant » ou historiques ne décrivent pas des échecs du candidat final. Les catégories ne s'additionnent pas en une certification de recette Magento.

## Non exécuté

| Contrôle | Résultat / limite |
|---|---|
| Véritable Magento 2.4.8 / Docker Mark Shust | NON TESTÉ — aucun environnement compatible accessible |
| setup:di:compile, vrai ObjectManager/factories et CLI Magento | NON TESTÉ — graphe/CLI locaux avec doubles ; dépendance Catalog nouvelle, régénération à prévoir |
| Fournisseur de verrou MySQL/distribué et vrai cron | NON TESTÉ — concurrence réelle seulement avec flock local |
| MySQL, setup:upgrade, vraie DB utilisateur | NON TESTÉ — schéma inchangé, SQLite et contrôles structurels uniquement |
| Résolution native multistore, thèmes et 17/17 | NON TESTÉ V0.3.3 — moteur conservé ; résultats antérieurs utilisateur externes |
| Vraie session/CSRF/CSP, URL des assets Magento, storefront/MSI/checkout | NON TESTÉ — API navigateur simulée et fichiers locaux |
| Performance/mémoire du scan des sources Magento réel | NON TESTÉ — tests de stockage en PHP 8.3.6 avec 512 Mio ; pas d'extrapolation à la boutique |

Outils observés : PHP 8.3.6, Node 24.22.1, npm 11.9.0, TypeScript 5.9.3, Vite 6.4.5 ; Chromium headless 133 / Playwright 1.62.1. Les tests de saturation utilisent les vraies limites, sans les abaisser artificiellement. La politique et ses limites sont décrites dans LIFECYCLE.md ; procédure dans UPDATE_ROLLBACK.md. Aucun travail V0.4.
