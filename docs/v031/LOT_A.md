# Lot A — direct / index — 1 novembre 2026

Sources exclusivement issues du ZIP V0.3.0 livré (SHA-256 ea0154153134282305ca81242b9a4a6eaf62755f1e2b49defc91d2b80d8f8875).

- Lecture directe synchrone, aucun job discover créé, cache temporaire privé et pagination distincte du scan.
- Ouverture explicite d'un index existant ou état absent/obsolète structuré ; indexation via job index explicite. Provenance retournée par le serveur.
- Store View concrète par défaut, locale déduite, comparaison avancée secondaire. Édition/import restent liés au contexte exact.
- Le collecteur Indexer, AuditTranslator, packs, scanner, runtime et Catalog::value sont identiques à la V0.3.0 : voir RESOLUTION_GUARD.json. Les 17/17 Magento sont les résultats de recette communiqués par l'utilisateur, pas une nouvelle exécution ici.
- Contrôles locaux : suite cumulative 92 vérifications (56 existantes + 36 correctives) réussie avec services réels / SQLite / fixtures ; 11 parcours navigateur réussis sur le bundle réel et API simulée. TypeScript/build réussis. Les validations finales et la maintenance restent à relire dans les lots B/C.

Le ZIP est un paquet de déploiement plat : registration.php à la racine, aucun tests/, qa/, ui/node_modules ni stub Magento déployé. L'évolution additive des index par module nécessite setup:upgrade une fois ; lire INDEX_MIGRATION.md AVANT mise à niveau. Pas de DI/SCD imposée à chaque modification en mode developer. Ne pas recopier simplement sur un ancien dossier contenant les tests V0.3.0 : mettre cet ancien code en sauvegarde hors app/code.
