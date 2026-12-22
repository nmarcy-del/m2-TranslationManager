# Cycle de vie V0.3.3

## Origine et politique

Base exclusive : del001-translation-manager-v0.3.2-complete(4).zip, SHA-256 `c666b391b1aa8bc4339295e32593b3ba0920a53f3b27b7ffc8824304f155e40c`. Le quota s'applique aux instantanés privés de workspaces/, pas aux CSV de sources, aux index SQL ni aux caches Magento.

`SnapshotLifecycle` centralise les méthodes de stockage utilisées par Catalog. Le répertoire et le format JSON restent compatibles V0.3.2. Chaque instantané garde owner et expires ; TTL nominal 3 600 s, plafond de fichier 64 Mio, total 256 Mio, maximum 500 fichiers inchangés. Le nouveau statut de nettoyage est un petit fichier privé situé à côté de workspaces/, hors quota des charges utiles. Les fichiers incomplets de publication reconnus `.json.tmp-<16 hex>` sont comptabilisés comme illisibles dans le quota, pour éviter une occupation cachée après arrêt brutal.

Toute allocation commence par un nettoyage sous Gate, avant l'évaluation des limites et la publication atomique en 0600. Le répertoire est créé en 0700. La fermeture et la suppression d'un temporaire sont tentées en finally si la publication échoue. Les JSON malformés, métadonnées manquantes/non typées et fichiers instables ne sont pas supprimés automatiquement. Ils restent comptabilisés et signalés : une anomalie d'écriture ne déclenche pas de purge massive.

## Expiration réelle et rétention

L'expiration s'appuie sur expires (borne expirée quand expires <= maintenant), jamais sur mtime. Un fichier ancien dont expires est futur est préservé ; un fichier récemment copié dont expires est passé peut être éligible.

Les aperçus import/export vivants retiennent leurs catalog_token et file_token du **même propriétaire**, transitivement. Lors de la création d'un aperçu, ses dépendances sont aussi protégées pendant le nettoyage préalable à publication, y compris au passage de la frontière d'expiration. Le fichier dépendant n'est pas réécrit et son TTL nominal n'est pas prolongé : c'est une rétention effective dérivée du graphe des références.

Les jobs queued/running/cancelling/preview retiennent les tokens référencés par leur payload, pour leur user_id et leurs dépendances. Un job terminal ne retient plus ces JSON. Un token nominalement expiré mais retenu reste lisible par son propriétaire pour permettre la confirmation/l'exécution ; il redevient immédiatement expiré dès que son dernier utilisateur réel cesse de le retenir. Un token expiré non retenu est refusé, même si son fichier n'est pas encore supprimé. Un autre administrateur ne peut ni le lire ni prolonger sa rétention avec une référence étrangère.

Une attente très longue ou un job bloqué peut donc conserver du stockage au-delà d'une heure : cela est volontaire et visible dans maintenance. Terminer/annuler ces jobs libère leur rétention au prochain nettoyage, sauf autre aperçu encore valide. Les règles existantes du worker pour un running interrompu restent inchangées ; si un job est classé failed après le nettoyage d'un tick, les JSON correspondants deviennent nettoyables au tick suivant.

Si un payload de job actif ou un instantané référencé est illisible, il est impossible de prouver l'absence de références. Le nettoyage échoue alors **de façon conservatrice** : aucun instantané potentiellement utilisé n'est supprimé ; l'état est signalé et journalisé. La rétention n'annule pas les contrôles de génération, révision et contexte existants des imports/exports.

## Synchronisation et fichiers concurrents

Le même service Gate est réutilisé pour allocations, lectures, nettoyage, inventaire et cibles manuelles. Il est réentrant dans une opération HTTP/worker existante. Aucun second fournisseur de lock ni changement de SQL/DI XML n'est ajouté. Le cron del001_tm_jobs appelle le nettoyage même sans job en attente. En cas d'exclusion mutuelle occupée, le comportement existant diffère le tick ; en cas d'erreur de nettoyage, le worker journalise sans supprimer massivement ni masquer la panne.

La publication utilise un fichier temporaire puis rename. La suppression vérifie type régulier, identité inode/dev, taille, dates et SHA-256 ; une cible absente ou réécrite est ignorée et signalée. Les symlinks ne sont ni lus comme instantanés ni supprimés. Cela couvre les participants respectant Gate et les modifications observables avant suppression. Un administrateur externe qui réécrit continuellement ce répertoire privé sans prendre le verrou peut toujours créer une course entre dernière vérification et unlink : aucune garantie de transaction filesystem n'est revendiquée contre un écrivain hors protocole.

## Maintenance manuelle

purge_expired utilise exactement les critères d'expiration/rétention du nettoyage automatique. clear_direct conserve les catalogues référencés par un aperçu vivant ou un job actif, même si l'action est explicite ; les autres caches directs du scope restent supprimables. Les règles existantes d'ACL, confirmation, plan propriétaire et blocage de maintenance pendant des jobs sont conservées. Une modification des cibles entre aperçu et confirmation exige de recalculer l'aperçu.

Le plan stocke des signatures renforcées ; il faut recalculer les plans ouverts avant mise à jour. Les suppressions de cache passent par le même vérificateur de fichier que le nettoyage. L'audit de maintenance manuelle demeure distinct du petit statut du **dernier nettoyage automatique** (avant allocation/cron).

## Erreurs et visibilité

`CapacityException` : HTTP 409 avec error_code TEMPORARY_STORAGE_FULL, retryable=true si la capacité restante ne suffit pas après nettoyage ; HTTP 413/retryable=false si l'instantané dépasse 64 Mio. L'interface affiche une explication sans chemins, tokens ni contenu privé. Les détails chiffrés de capacité et les problèmes de nettoyage sont dans les logs Magento.

Maintenance expose snapshots, bytes, valid (TTL futur), expired (TTL nominal passé), retained (sous-ensemble expiré encore utilisé), invalid, cleanup_blocked et last_cleanup (date, suppressions, octets libérés, échecs). Le petit panneau existant affiche les comptes et le bilan, sans nouvelle page. Les données utilisateur et les chemins ne sont pas exposés. Les fichiers illisibles doivent être diagnostiqués par l'opérateur ; l'outil ne suggère pas de les effacer tous.

## Coût et limites

Le graphe est construit depuis les JSON et les payloads de jobs actifs. Les fichiers sont décodés un par un ; les charges utiles complètes ne sont pas conservées dans l'inventaire. Un nettoyage doit néanmoins lire les JSON présents, puis vérifier le contenu avant suppression. Une allocation nettoie puis recompte ; le coût est proportionnel aux octets actuellement stockés et peut être significatif à 256 Mio. Il n'y a pas de nouvel index de métadonnées ni migration SQL. Les tests de saturation sont exécutés avec PHP memory_limit=512M ; aucun benchmark de mémoire/bootstrap Magento réel n'est extrapolé.

Un quota rempli par des instantanés réellement actifs continue de refuser de nouvelles allocations. Les limites ne sont ni augmentées ni contournées. Aucune nouvelle politique d'éviction LRU de données encore valides.
