# Non-régression V0.3.2

Base exclusive de code : V0.3.1 ACL corrigée fournie, empreinte dans CHANGES.md. Les deux pièces jointes sont identiques. Le schéma V0.3.0 de référence vient uniquement du ZIP fourni lors de la mission précédente ; aucun test PHP d'une ancienne copie de travail n'a été réutilisé. Les XSD officiels Magento sont des outils de validation de plateforme, pas une base alternative du module.

| Comportement | Preuve locale V0.3.2 | Portée et limite |
|---|---|---|
| Résolution native, priorités modules/packs/thèmes/DB | Huit gardes SHA-256 de la base, dont Indexer/AuditTranslator et Catalog::value ; tous les PHP hors trois fichiers documentés restent inchangés | Conservation du code, pas revalidation du moteur dans Magento |
| Héritage et surcharge des enfants Belgium/France/base | Rejeu déterministe des lignes attendues par les services, puis vrai bundle navigateur | Les valeurs attendues ne sont pas recalculées par un Magento simulé ; les 17/17 utilisateur restent une preuve externe V0.3.0 |
| Sélection Store View et isolation | Défaut concret, membership rejeté, France/Belgium différents dans la suite et le navigateur | Résolveur de configuration remplacé dans la fixture locale ; vraie configuration à rejouer |
| Direct sans index/job | Vrais Reading/Catalog, absence de lignes SQL index/job, HTTP directRead sans job | Collecteur de sources remplacé par le rejeu ; temps/bootstrap Magento non mesurés |
| Index explicite et parité | Vrai Indexing, worker Jobs et contrôleur ; parité des lignes/états/provenance/comptes ; retour direct conserve l'index | PDO SQLite via adaptateur minimal ; pas de MySQL ni cron réel |
| Traduction identique / absence / valeur vide | Statuts distincts vérifiés sur les vraies méthodes Catalog | Résolution des lignes natives en entrée non rejouée |
| Filtrage et export | Recherche effective insensible à la casse, statuts, pagination ; tri effectif DESC identique export/grille ; union explicite multilingue | Deux défauts de périmètre et un défaut d'ordre reproduits dans la base et corrigés |
| Import / historique / conflits | Dry-run sans override, colonne ignorée, application propre au scope, historique, révision obsolète refusée, rollback multi-scope exact | Vrai writer et vraies transactions SQLite ; concurrence MySQL non testée |
| Maintenance | Confirmation/propriétaire, purge ciblée et replay idempotent ; conservation exacte overrides/history ; direct après purge | Pas de purge sur la boutique ; doubles d'infrastructure |
| ACL / CSRF / fichiers privés | Vrai XSD ACL, refus de permissions côté contrôleur, propriétaire/token et traversée ; navigateur envoie form_key | Vraie session, routeur, CSRF, CSP et fournisseur de lock Magento non testés |
| Sources/compilation | Deux npm ci et builds isolés, TS strict, 18 contrats Node dont empreintes des sources et assets | Node 24.22.1/npm 11.9.0/Linux observés ; autres toolchains non certifiées |
| Schéma V0.3.1 | Identique ; aucun constructeur changé | Pas de nouvelle DDL attendue ; état réel de la DB à contrôler |

Les nouvelles assertions complètent les tests statiques fournis ; elles ne transforment pas une simulation en recette de bout en bout Magento. La liste exacte des checks et journaux est dans qa/evidence du paquet complet.

Le bundle V0.3.2 est volontairement reconstruit depuis les sources incluses dans la base corrigée. Son identité avec l'ancien lot B n'est pas revendiquée : cet ancien lien de provenance manque toujours. Les composants fournis n'ont subi qu'un changement d'affichage de version ; styles et composant maintenance sont inchangés. La recette du nouveau bundle dans le véritable shell admin Magento reste obligatoire avant adoption.
