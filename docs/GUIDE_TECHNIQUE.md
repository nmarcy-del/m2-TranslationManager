# Guide technique

Installation, exploitation et développement de `Del001_TranslationManager` 0.4.0. Utilisation de l'écran : [GUIDE_UTILISATEUR.md](GUIDE_UTILISATEUR.md).

- [Installer et mettre à jour](#installer-et-mettre-à-jour)
- [Droits](#droits)
- [Tâches et commandes](#tâches-et-commandes)
- [D'où vient une traduction](#doù-vient-une-traduction)
- [Données et fichiers](#données-et-fichiers)
- [Limites](#limites)
- [Dépannage](#dépannage)
- [Écrire des surcharges en PHP](#écrire-des-surcharges-en-php)
- [Développer](#développer)

## Installer et mettre à jour

Prérequis déclarés dans `composer.json` : PHP 8.1 à 8.5, `ext-zlib`, `magento/framework` ≥ 103.0.6 et < 103.0.10. Versions testées : Magento 2.4.6 (PHP 8.2), 2.4.7 (PHP 8.3), 2.4.8 (PHP 8.4) et 2.4.9 (PHP 8.5) ; PHP 8.1 n'a pas été testé.

Copier le module dans `app/code/Del001/TranslationManager`, **sans `qa/`** : `setup:di:compile` échoue sur ce dossier. `git archive` l'exclut déjà. L'interface compilée est fournie, Node n'est pas nécessaire sur le serveur.

```bash
bin/magento module:enable Del001_TranslationManager
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy <locales>   # mode production
bin/magento cache:flush
```

Contrôles après installation :

1. Contenu > Del001 > Translation Manager s'ouvre et affiche « Translation Manager 0.4.0 » en bas de page.
2. Le cron de Magento tourne : une indexation lancée depuis l'écran passe à **Terminé**.
3. Une surcharge de test apparaît en boutique, puis disparaît une fois retirée.

Mise à jour et retour arrière : [v040/UPDATE_ROLLBACK.md](v040/UPDATE_ROLLBACK.md). Trois points à ne pas manquer : vider `generated/code` et `generated/metadata` avant `setup:upgrade`, ré-enregistrer les rôles limités, et supprimer les anciens `js-translation.json` avant de redéployer ([v040/CHANGES.md](v040/CHANGES.md#mise-à-jour-dun-site-existant)).

La désinstallation n'a pas été testée. Sauvegarder les tables `del001_tm_*` avant de retirer le module.

## Droits

Dans l'arbre des rôles, sous **Contenu > Translation Manager** :

| Ressource `Del001_TranslationManager::` | Donne accès à |
|---|---|
| `view` | L'écran, les onglets Traductions et Historique des tâches, le comparateur |
| `edit` | Modifier, retirer et restaurer une surcharge |
| `import` | L'onglet CSV, partie Importer |
| `export` | L'onglet CSV, partie Exporter |
| `index` | Le lancement d'une indexation |
| `maintenance` | Le lien Maintenance |

`view` est nécessaire pour ouvrir l'écran : l'accorder avec chacun des autres droits. Le serveur contrôle le droit à chaque appel ; masquer les onglets n'est qu'un confort. Une tâche et son fichier ne sont accessibles qu'au compte qui l'a créée.

## Tâches et commandes

Les indexations, imports et exports demandés dans l'écran passent par la tâche cron `del001_tm_jobs` (groupe `default`, chaque minute, cinq tâches au plus par passage). Sans cron, ils restent en attente.

```bash
# Traiter les tâches en attente sans attendre le cron
bin/magento del001:translation:jobs

# Indexer une Store View : ID de Store View, langue, ID du thème
bin/magento del001:translation:index --store=1 --locale=fr_FR --theme=4
```

| Option de `del001:translation:index` | Valeur |
|---|---|
| `--store` | ID de la Store View (`bin/magento store:list`), `0` pour l'administration |
| `--locale` | Langue, par exemple `fr_FR` |
| `--theme` | ID numérique du thème (colonne `theme_id` de la table `theme`) |
| `--area` | `frontend` (défaut) ou `adminhtml` |
| `--controller-module` | Facultatif : applique la priorité donnée à un module sur ses propres pages |

`del001:translation:jobs` répond toujours « Worker finished » : le résultat de chaque tâche se lit dans l'onglet Historique des tâches. `del001:translation:index` affiche un résultat JSON et sort avec le code 1 en cas d'erreur.

Un verrou commun empêche deux opérations simultanées. Les requêtes web attendent jusqu'à 30 secondes puis répondent 409 ; le cron et les commandes n'attendent pas.

Après un déploiement qui change des traductions, relancer l'indexation des Store Views qui utilisent l'index. Un index dont les fichiers sources ont changé est signalé obsolète et refusé.

L'écran choisit la source seul : il demande `indexState`, ouvre l'index si l'état est `available` **et** `source_check` vaut `metadata`, sinon lit les fichiers. La vue de tout un Website lit toujours les fichiers. Le contrôle compare la date et la taille des fichiers indexés. Il repère aussi l'apparition d'un dictionnaire `<langue>.csv` dans un module, un pack ou un thème, de `js-translation.json`, et un changement de `app/etc/config.php`. Il ne voit ni la table `translation`, ni un texte nouveau dans un fichier de code qui n'en contenait aucun. Les index créés depuis l'écran ou en ligne de commande sont contrôlés de la même façon ; ceux d'avant ce contrôle sont ignorés par l'écran jusqu'à leur actualisation. Lancer la commande avec l'utilisateur du serveur web, sinon l'écran ne peut pas lire les empreintes.

## D'où vient une traduction

Magento charge ses sources dans cet ordre, la dernière l'emporte :

| Rang | Source |
|---|---|
| 1 | `i18n/<locale>.csv` des modules actifs, dans l'ordre des modules |
| 2 | Packs linguistiques |
| 3 | Thèmes, du parent vers l'enfant |
| 4 | Traductions en base de Magento (table `translation`) et configuration déployée |
| 5 | **Surcharges du module**, ajoutées par-dessus le résultat de Magento |

Sur une page réelle, Magento fait repasser en dernier le CSV du module qui sert la page, parmi les modules. La liste ne le fait pas par défaut : la traduction native affichée peut donc différer sur une page précise. Une surcharge l'emporte dans tous les cas.

### Portée d'une surcharge

La clé est le quadruplet Store View, langue, thème, zone, plus le texte original exact. Conséquences :

- changer le thème ou la langue d'une Store View met ses surcharges en sommeil, sans les supprimer ;
- un thème appliqué par exception (User-Agent, design planifié) a ses propres surcharges, que l'écran ne propose pas : il ne connaît que le thème configuré ;
- une surcharge de la zone Administration s'enregistre sur la Store View 0 et sur la langue par défaut de la configuration, pas sur celle choisie par l'administrateur.

### Côté serveur

`Plugin/Translate` ajoute les surcharges au résultat de `Magento\Framework\Translate::getData()`, dans les zones `frontend`, `adminhtml` et `webapi_rest`. L'API REST utilise celles de la boutique, ce qui couvre le tunnel de commande. Les e-mails de commande sont couverts. **GraphQL et SOAP ne le sont pas.**

### Côté navigateur

Chaque page charge `translationmanager/dictionary/index`, un script qui contient les surcharges de la Store View. Un mixin de `mage/translate` les applique avant `js-translation.json`. L'URL contient l'empreinte des surcharges (`v`) : le navigateur garde le script un an et le recharge dès qu'une surcharge change.

`js-translation.json` est généré sans les surcharges (`Plugin/JsDictionary`). **Modifier une surcharge ne demande donc jamais de redéployer les fichiers statiques.**

La stratégie JS « embedded » de Magento (`dev/js/translate_strategy`) n'a pas été testée ; garder « dictionary ».

### Cache

Chaque écriture vide tout le cache de page (`full_page`), une seule fois par import. Sur une boutique très visitée, regrouper les corrections dans un import plutôt que d'enregistrer texte par texte.

## Données et fichiers

| Table | Contenu | À sauvegarder |
|---|---|---|
| `del001_tm_override` | Surcharges, avec leur numéro de révision | **Oui** |
| `del001_tm_history` | Historique des changements et leur auteur | **Oui** |
| `del001_tm_admin_preference` | Affichage du comparateur, par compte | Facultatif |
| `del001_tm_job` | Tâches, supprimées 7 jours après leur fin | Non |
| `del001_tm_context`, `_entry`, `_occurrence` | Index, à reconstruire au besoin | Non |

Retirer une surcharge garde sa ligne avec `is_deleted = 1` : la révision continue de compter. Ne pas modifier ces tables en SQL, sous peine de contourner l'historique, le contrôle de révision et la purge du cache.

Fichiers dans `var/del001_translation_manager/` :

| Élément | Contenu | Durée |
|---|---|---|
| `workspaces/` | Lectures directes et aperçus compressés | 1 heure, prolongée si une tâche s'en sert |
| `maintenance_plans/` | Aperçus de maintenance | 15 minutes |
| `index_metadata/` | Dates et tailles des fichiers indexés | Vie de l'index |
| Fichiers CSV des tâches | Exports et rapports | 7 jours |
| `maintenance-audit.jsonl` | Journal des maintenances | Permanent |

Ce dossier doit être accessible en écriture au serveur web **et** à l'utilisateur du cron, et partagé si plusieurs serveurs servent l'administration ou le cron. Cette dernière configuration n'a pas été testée. Règles de conservation : [v033/LIFECYCLE.md](v033/LIFECYCLE.md) ; format des fichiers : [v040/CHANGES.md](v040/CHANGES.md#format-des-instantanés).

## Limites

| Sujet | Limite |
|---|---|
| Texte original ou traduction | 65 535 octets |
| Import | 10 Mio, 10 000 lignes, 2 à 32 colonnes, 10 000 cellules modifiées |
| Export | 12 colonnes |
| Tâches | 10 en attente par compte, 12 Mio de données par tâche |
| Lecture directe | Environ 35 s et 384 Mio ; le navigateur abandonne à 65 s |
| Espace temporaire | 256 Mio et 500 fichiers en tout, 64 Mio par lecture avant compression |

Le quota temporaire correspond à une cinquantaine de lectures directes ou 25 comparaisons par heure pour 10 000 textes, tous comptes confondus.

La recherche des textes ne repère que les chaînes écrites en toutes lettres dans `__()`, `Phrase`, `$t`, `translate`, `i18n:` et `data-bind`. Un texte assemblé par le code n'apparaît pas, sauf s'il figure dans un CSV. On peut tout de même le surcharger par import, avec sa clé exacte.

Mesures, limites connues et ce qui n'a pas été testé : [v040/TEST_REPORT.md](v040/TEST_REPORT.md).

## Dépannage

| Symptôme | Cause probable | Action |
|---|---|---|
| Tâches bloquées en attente | Cron arrêté | `bin/magento cron:install`, ou `del001:translation:jobs` pour débloquer |
| Tâche en échec « Worker interrupted » | Processus arrêté : plus de nouvelles depuis une heure | Lire les journaux, puis refaire l'aperçu et relancer |
| Un compte limité tourne en boucle sur `admin/denied` | Rôle enregistré avant la 0.4.0 | Ré-enregistrer le rôle avec **Contenu** coché |
| 409 « Une opération… est en cours » | Verrou pris par une autre opération | Attendre la fin, vérifier les tâches et commandes en cours |
| 409 `TEMPORARY_STORAGE_FULL` | Quota temporaire atteint | Lien Maintenance, ou attendre une heure |
| 413 | Lecture trop grosse | Limiter à une Store View |
| 504 ou « Lecture directe interrompue » | Limite de temps ou de mémoire | Créer un index depuis l'écran |
| Surcharge absente partout | Autre Store View, thème ou langue ; module désactivé | Comparer la portée avec le thème et la langue réellement configurés |
| Surcharge absente dans les textes JS seulement | Script du dictionnaire bloqué ou en erreur | Ouvrir l'URL `translationmanager/dictionary/index` trouvée dans la page. Une politique CSP bloquante n'a pas été testée |
| Texte JS toujours surchargé après retrait | Ancien `js-translation.json` | Le supprimer, puis redéployer |
| Emoji refusé | Connexion MySQL ou tables `del001_tm_*` en `utf8` sur 3 octets (avant Magento 2.4.9, la connexion l'est par défaut) | L'enlever, ou passer la connexion **et** les tables en `utf8mb4` |
| Écran d'administration vide ou sans style | Fichiers statiques non déployés | `setup:static-content:deploy`, puis vider les caches |

Les erreurs détaillées sont dans les journaux de Magento (`var/log/exception.log` et `var/log/system.log`) ; chercher « Del001 » ou « Translation Manager ».

## Écrire des surcharges en PHP

`Del001\TranslationManager\Api\TranslationWriterInterface` applique de 1 à 10 000 changements pour une même portée, en une transaction, avec historique et purge du cache.

```php
use Del001\TranslationManager\Model\Scope;

// $writer : TranslationWriterInterface, injecté par le constructeur
$scope = new Scope(storeId: 1, locale: 'fr_FR', themeId: 4);
$writer->apply($scope, [
    ['phrase' => 'Add to Cart', 'value' => 'Ajouter au panier', 'revision' => 0],
    ['phrase' => 'My Cart', 'value' => null, 'revision' => 3], // null : retire la surcharge
], $adminUserId, 'edit');
```

- `revision` est la révision actuelle dans `del001_tm_override`, ou `0` si le texte n'a jamais été surchargé.
- Une révision dépassée lève `DomainException`, une donnée invalide `InvalidArgumentException`. Dans les deux cas, rien n'est enregistré.
- Pour de nombreux textes, faire un seul appel : chaque appel vide le cache de page.

Contrat HTTP de l'export : [v034/API_EXPORT.md](v034/API_EXPORT.md). Les autres appels de l'écran sont internes et peuvent changer sans préavis.

## Développer

| Dossier | Rôle |
|---|---|
| `Model/Inventory/` | Recherche des textes et rejeu des priorités de Magento |
| `Model/Workspace/` | Lecture, comparaison, import, export, maintenance |
| `Model/OverrideWriter.php` | Seul point d'écriture des surcharges |
| `Plugin/`, `view/base/`, `Controller/Dictionary/` | Application des surcharges en boutique |
| `Controller/Adminhtml/Api/Request.php` | Point d'entrée de l'écran |
| `ui/src/` | Interface React ; `view/adminhtml/web/app/` en est le résultat compilé |
| `qa/` | Tests PHP autonomes, à ne pas déployer |

```bash
# Tests, sans Magento
php qa/regressions_v040.php
php qa/snapshots_v040.php
node --test ui/tests/*.mjs

# Interface
cd ui && npm ci && npm run build
```

- Après un changement dans `ui/`, recompiler et mettre à jour `docs/v040/BUILD_PROVENANCE.json` : un test compare les empreintes.
- Utiliser les classes de l'administration Magento et aucune couleur en dur, pour rester compatible avec `Del001_AdminUiColorSwap` : un test le vérifie.
- `MANIFEST.sha256` liste les fichiers du paquet. Le mettre à jour après toute modification, y compris de la documentation, puis contrôler :

```bash
sha256sum -c --quiet MANIFEST.sha256
```
