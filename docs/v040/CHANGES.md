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
| `Model/CsvCodec.php`, `Model/Workspace/CsvMatrix.php`, `Model/Workspace/Transfers.php` | Un CSV matriciel « protégé tableur » ré-importé gardait ses apostrophes : `=SOMME()` devenait `'=SOMME()` | L'import d'un matriciel retire l'apostrophe ajoutée, sur les clés et les valeurs. Le rapport d'import est protégé de la même façon |
| `Model/ResourceModel/Storage.php`, `Model/OverrideWriter.php`, `Model/Workspace/Transfers.php` | Un emoji était enregistré en `?` sans erreur : Magento ouvre sa connexion MySQL avec `SET NAMES utf8` (3 octets) | Refusé avec un message, dès l'aperçu d'import et à l'édition. Accepté si la connexion et la table des surcharges sont en `utf8mb4`, ce qui est le cas sur une installation neuve de Magento 2.4.9. Le contrôle de la table a été ajouté ensuite : avec la connexion seule en `utf8mb4`, l'emoji devenait encore `?` |
| `Controller/Adminhtml/Download/Index.php` | Télécharger la tâche d'un autre administrateur donnait une erreur 500 | 404, comme pour une tâche inexistante |
| `Plugin/JsDictionary.php` (ajout), `Plugin/Translate.php`, `etc/di.xml` | Une surcharge active pendant la génération de `js-translation.json` y restait figée : la supprimer ne changeait plus rien en boutique | Ce fichier statique est généré sans les surcharges, servies seulement par le dictionnaire du module |
| `Block/Dictionary.php` | Sur une page ouverte par un lien `?___store=…`, le script chargeait les surcharges de la Store View par défaut | Le code de la Store View est dans l'URL du script |
| `Block/Dictionary.php`, `Controller/Dictionary/Index.php`, `Model/RuntimeDictionary.php` | Le dictionnaire JS coûtait une requête PHP bloquante à chaque page | L'URL du script contient l'empreinte des surcharges (`v`) et le navigateur le garde en cache. Une empreinte dépassée reçoit le contenu actuel, sans mise en cache |
| `Plugin/Translate.php`, `Model/CurrentScope.php` | Les surcharges de la boutique manquaient dans l'API REST du tunnel de commande (titres des totaux) et dans les e-mails de commande | La zone demandée par Magento passe avant celle de la requête, et l'API REST utilise les surcharges et le thème de la Store View |
| `qa/regressions_v040.php`, `qa/snapshots_v040.php` (ajouts) | — | Tests autonomes : ACL/menu, détail, stockage, import/export, dictionnaire JS, API REST et e-mails |

## Interface d'administration (22/12/2026)

Refonte des écrans, sans changement d'API, de droits ni de schéma :

- Boutons, champs, grilles, onglets, messages, volet et fenêtre utilisent les classes natives de Magento. `Del001_AdminUiColorSwap` les recolore donc comme le reste de l'administration. Les quelques surfaces propres au module lisent ses variables `--del001-*`, avec la couleur native de Magento en repli.
- `ui/src/style.css` et `ui/src/compare.css` ne contiennent plus que la mise en page.
- Onglet « Explorer » renommé « Traductions » ; « Maintenance » devient un onglet.
- Modification dans un volet : champ juste sous le texte original, sources et historique repliés.
- Dans les assistants, une étape reste fermée tant qu'il lui manque un prérequis. L'export passe de cinq à quatre étapes, l'import de cinq à quatre.
- Comparateur : un bouton « Comparer » ; filtres, tri et préférences sont repliés et n'apparaissent qu'avec un résultat. « Indexer A / B » n'apparaît que si l'index est utilisé.
- La liste des traductions se met à jour quand un import se termine ; elle restait périmée jusqu'à la recherche suivante.
- Vocabulaire : « Fichiers actuels » / « Index enregistré » au lieu des modes direct et indexé, états et types traduits.

### Simplification (même jour)

- Trois onglets au lieu de six : « Traductions », « CSV » (Importer et Exporter) et « Historique des tâches ». « Comparer deux Store Views » et « Maintenance » sont des liens à droite des onglets.
- La source des données n'est plus demandée, ni dans la liste ni dans le comparateur : index s'il est vérifié à jour, sinon fichiers. Les boutons « Indexer A / B » du comparateur disparaissent ; l'index se crée depuis « Traductions ».
- `Model/Workspace/Reading.php` : un index devient obsolète quand un dictionnaire apparaît après l'indexation, ce qui passait inaperçu. Nouvelle dépendance de constructeur, donc `setup:di:compile` obligatoire.
- `del001:translation:index` enregistre les mêmes empreintes de fichiers que l'écran. Sans elles, son index aurait été ignoré.
- « Limiter à un module » et « Module du contrôleur » étaient rangés dans « Opérations » mais restreignaient aussi la liste et les exports sans le dire. Ils passent dans « Options avancées », avec un bandeau et un bouton « Tout afficher ».
- Vue de toutes les Store Views : un bandeau dit que les surcharges n'y figurent pas, et le bouton d'index, sans effet dans ce mode, est masqué.
- Retirer une surcharge affiche « Surcharge retirée » au lieu de « Traduction enregistrée ».
- Export : choisir « Les résultats filtrés » ou « Ma sélection » avant la fin du chargement des Store Views bloquait l'étape « Colonnes » sur « Chargement des Store Views sources… ». Corrigé (`ui/src/main.tsx`).
- Sans le droit d'export, la colonne de cases à cocher de la liste, qui ne servait qu'à exporter, est masquée.
- Présentation plus dense : onglets soulignés, séparateurs fins, valeurs techniques à chasse fixe. Couleurs inchangées.

`LOT_B_UI.md` décrit l'ancienne interface.

## Mise à jour d'un site existant

Un `js-translation.json` généré par une version précédente peut contenir d'anciennes surcharges. `setup:static-content:deploy` ne remplace pas ce fichier s'il existe déjà : il faut le supprimer d'abord.

Procédure complète : `UPDATE_ROLLBACK.md`. Vider `generated/code` et `generated/metadata` avant `setup:upgrade`, puis :

```bash
php bin/magento setup:di:compile
find pub/static -name js-translation.json -delete
php bin/magento setup:static-content:deploy <locales>   # avec -f hors mode production
php bin/magento cache:clean full_page
```

`deploy:mode:set production` vide lui-même `pub/static` : rien à supprimer dans ce cas.

## Format des instantanés

Fichier `workspaces/<jeton>.json` : la ligne `DEL001TM1`, une ligne JSON (`owner`, `expires`, `references`, `direct_scopes`, `sha256` du contenu compressé), puis le JSON en gzip. Les anciens fichiers en JSON simple restent lus et nettoyés. La limite de 64 Mio porte sur le JSON décompressé, pour borner la mémoire ; le quota de 256 Mio compte les octets sur disque. Les règles d'expiration et de rétention de `docs/v033/LIFECYCLE.md` ne changent pas.

Aucun changement de schéma SQL.
