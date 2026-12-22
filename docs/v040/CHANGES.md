# Changements V0.4.0

Contenu de la version : comparaison A/B (`LOT_A_BACKEND.md`), interface (`LOT_B_UI.md`), préférences par administrateur (`LOT_C_PREFERENCES.md`). Ces trois documents datent du développement ; leurs mentions « non installable » ou « bundle encore V0.3.4 » ne sont plus vraies.

Corrections issues de la recette sur un vrai Magento 2.4.8 (22/12/2026) :

| Fichier | Problème constaté | Correction |
|---|---|---|
| `etc/acl.xml` | Un rôle limité à Translation Manager bouclait sans fin sur `admin/denied` à la connexion : menu sous Contenu, droits à la racine | Droits déplacés sous `Magento_Backend::content` |
| `Controller/Adminhtml/Api/Request.php`, `Model/Workspace/Gate.php` | Une lecture longue gardait le verrou de session : les autres appels de l'écran s'empilaient, puis erreurs 500 (limite Redis de 6 en attente) | Session libérée dès l'entrée ; les requêtes web attendent le verrou du module jusqu'à 30 s avant le 409. Worker, CLI et cron : toujours sans attente |
| `Controller/Adminhtml/Api/Request.php`, `Model/WebsiteScope.php` | Le comparateur affichait toujours « Thèmes : indisponibles » | `bootstrap` renvoie la chaîne de thèmes de chaque Store View |
| `view/adminhtml/layout/admin_login.xml` (ajout) | Erreur console sur les pages de connexion et de 2FA : le dictionnaire JS y recevait du HTML | Dictionnaire retiré de ces pages |
| `Model/Workspace/Comparison.php` | Le détail d'une clé reconstruisait toute la comparaison | Calcul limité à la clé : 0,88 s → 0,30 s, résultats identiques |
| `Model/Workspace/SnapshotLifecycle.php`, `composer.json` | 14 lectures directes en une heure remplissaient le quota de 256 Mio, et chaque écriture redécodait tous les instantanés présents | Instantanés compressés (18,2 → 5,1 Mio), avec un en-tête lisible sans décompresser. `ext-zlib` déclarée |
| `qa/regressions_v040.php`, `qa/snapshots_v040.php` (ajouts) | — | Tests autonomes : ACL/menu, détail, stockage |

## Format des instantanés

Fichier `workspaces/<jeton>.json` : la ligne `DEL001TM1`, une ligne JSON (`owner`, `expires`, `references`, `direct_scopes`, `sha256` du contenu compressé), puis le JSON en gzip. Les anciens fichiers en JSON simple restent lus et nettoyés. La limite de 64 Mio porte sur le JSON décompressé, pour borner la mémoire ; le quota de 256 Mio compte les octets sur disque. Les règles d'expiration et de rétention de `docs/v033/LIFECYCLE.md` ne changent pas.

Aucun changement de schéma SQL, de constructeur ni de fichier sous `ui/` : le bundle livré reste celui de `BUILD_PROVENANCE.json`.
