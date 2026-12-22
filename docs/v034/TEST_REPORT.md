# Rapport V0.3.4 — PASS / FAIL / NON TESTÉ

Date : 1 novembre 2026. Base exclusive : archive V0.3.3 fournie, SHA-256 `f7d41063458ed92333eaeb5a3b2fa66b96dd01ba96fc5bd190ab28ae9bc7a93f`. Aucun accès à la boutique, DB ou dépôt utilisateur.

| Contrôle | Résultat | Preuve et portée |
|---|---|---|
| Admin en_US / sélection FR après EN / export FR | PASS local/simulé | Vrai bundle avec document admin en-US et API simulée ; export034.php vérifie la source FR explicite |
| FR + NL | PASS local/simulé | Préparation du contexte NL naturel manquant, une seule collecte puis réutilisation ; valeurs issues des sources exactes |
| Quatre vues en_US / deux colonnes en_US | PASS local/simulé | Choix store_c/store_d, valeurs distinctes, en-têtes en_US@store_code, ordre préservé |
| Changement Website/Store View et token ancien | PASS | Réinitialisation navigateur, réponse tardive ignorée, origine ancienne refusée côté service ; suggestions de cache obsolètes écartées |
| Locale forcée avancée | PASS services | Refus sans confirmation, acceptation explicite sur le même Store View/thème ; aucune configuration modifiée |
| Contextes directs/indexés | PASS services | Ancre exacte réutilisée ; index exact réutilisé ; préparation manquante directe sans job ni index SQL |
| Aperçu / CSV final | PASS services | Colonnes et lignes finales identiques à l'aperçu ; format Magento classique mono-source identique, sans en-tête ; multi-source refusé en standard |
| Génération en worker et rétention | PASS local/simulé | Nouveau job export exécuté après expiration nominale de l'aperçu et des sources, dépendances retenues transitivement |
| Contexte/override modifié après aperçu | PASS services | Changement de thème ou surcharge d'une source invalide l'export avant création du fichier |
| Clés filtrées et sélection | PASS local | Même définition de grille/tri/pagination qu'en V0.3.3 ; ensemble filtré stable avec colonnes multistore |
| ACL / HTTP / propriétaire | PASS simulé | Vrai contrôleur avec doubles de session/infrastructure, source discovery sous ACL export, réponse identifie les sources, refus de token d'un autre administrateur |
| Non-régression import/export/historique/maintenance | PASS local/simulé | Suites services.php, http.php, di_cli.php conservées/adaptées ; même writer, import, stockage et historique |
| Cycle de vie V0.3.3 | PASS filesystem/SQLite | Allocations, saturation 239/256 Mio, 64 Mio/500 fichiers, aperçus, jobs, nettoyage périodique, isolation et absence de mutation SQL métier par nettoyage ; lifecycle033.log |
| Concurrence V0.3.3 | PASS locale réelle | Quatre processus avec Gate et flock ; ce n'est pas le fournisseur de lock MySQL Magento |
| Conservation du moteur et du schéma | PASS octets/structure | Huit gardes originales, Catalog entier inchangé, tous les XML inchangés ; source_guards.log et schema_compatibility.log |
| PHP / XSD / ACL | PASS | Lint module/templates/QA ; 12 XML avec 44 XSD transitifs inclus depuis la base, contrôle négatif ACL 51 caractères |
| DI et CLI | PASS simulé | Graphe de constructeurs, factories et Console doubles ; vraie compilation Magento non exécutée |
| Contrats frontend | PASS | 22 tests Node, dont correspondance des sources/configs avec les assets |
| Build reproductible | PASS | Deux arbres propres, deux npm ci puis TS strict/Vite ; JS/CSS identiques octet pour octet ; BUILD_PROVENANCE.json |
| Navigateur | PASS sur API simulée | Suite existante et nouvelle suite export : chacune six parcours + absence d'erreur/form_key ; journaux browser-checks et browser-export034 |
| ZIP finaux extraits | PASS | Manifestes SHA, chaque permission, version, assets, sources, absence de test PHP déployé ; packaging.log |
| Installateur et rollback code | PASS dossiers synthétiques | Dry-run, backup requis, retrait anciens stubs, restauration après erreur de copie injectée ; deployment.log |

Résultats et codes de retour finaux : qa/evidence/results.json et release-checks.json. Ne pas additionner les catégories comme des tests indépendants ou une certification Magento. Les valeurs natives de la fixture sont **rejouées**, pas recalculées par un faux moteur Magento. Les échecs intermédiaires du harness navigateur ne sont pas une recette de la boutique ; les sorties finales font foi.

## NON TESTÉ

- Installation Magento 2.4.8 / Docker Mark Shust réelle : absente dans l'environnement de réalisation.
- setup:di:compile, vrai ObjectManager/factories/interceptors et vraie CLI Magento : seules les frontières simulées sont exécutées.
- MySQL, migration/rollback DB et lock distribué : pas de nouvel SQL, schéma conservé ; SQLite et flock locaux uniquement.
- Session admin en_US réelle, CSRF/CSP réels, URL Magento des nouveaux assets, storefront/MSI/checkout.
- Nouvelle recette native multistore V0.3.4 et vos 17/17 antérieurs : preuve externe V0.3.0, moteur conservé mais pas recertifié ici.
- Débit/mémoire sur douze grands catalogues réels. Les catalogues restent en mémoire et le budget global est souple ; limites documentées dans API_EXPORT.md.

Outils observés : PHP 8.3.6 avec 512 Mio pour les tests, Node 24.22.1, npm 11.9.0, TypeScript 5.9.3, Vite 6.4.5 ; Chromium headless 133 / Playwright 1.62.1. Les sources/configurations et assets de cette version sont liés par SHA-256. Aucune V0.4 ni modification de l'environnement utilisateur.
