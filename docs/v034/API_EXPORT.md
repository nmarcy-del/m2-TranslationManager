# Export explicite V0.3.4 — contrat et limites

Base exclusive : archive V0.3.3 complète fournie, SHA-256 `f7d41063458ed92333eaeb5a3b2fa66b96dd01ba96fc5bd190ab28ae9bc7a93f`.

## Quatre notions distinctes

- Langue d'administration : environnement d'interface ; ni l'état de session ni document.lang ne choisissent une colonne.
- Locale configurée de la Store View : obtenue par WebsiteScope/Magento, avec thème actif et héritage.
- Locale exportée : celle de la colonne, naturelle par défaut ; une autre nécessite une confirmation avancée.
- Store View source : explicitement identifiée pour chaque colonne, y compris lorsque quatre vues partagent en_US.

Le sélecteur affiche Website, nom/code Store View, locale et thème. Le défaut est la vue courante lorsqu'elle est disponible ; dans les contextes avancés sans vue frontend unique, le premier choix proposé reste visible et modifiable. Les colonnes et leur ordre persistent entre les étapes. Un changement du périmètre de grille réinitialise l'assistant, les sources et les caches de préparation. Les réponses tardives de préparation sont annulées/ignorées.

## Sources disponibles

POST `workspaceExportSources`, ACL export et form_key existants, champ request JSON :

```json
{"area":"frontend","website_id":1}
```

Réponse habituelle `{ok:true,data:{sources:[...],max_columns:12}}`. Chaque source contient website_id, website, store_view_id, store_code, store_name, locale, theme_id, theme, area. En frontend, les vues des Websites disponibles sont proposées ; les colonnes peuvent venir de Websites différents. En zone adminhtml explicitement sélectionnée, un contexte administratif store_view_id=0 est proposé pour le Website demandé : ce n'est pas la langue de session admin. Le parcours normal demeure frontend.

## Aperçu

POST `workspaceExportPreview`, ACL export, request JSON :

```json
{
  "token":"TOKEN_GRILLE_ACTUELLE",
  "origin":{"website_id":1,"store_id":2,"area":"frontend","controller_module":"","index_module":""},
  "columns":[
    {"locale":"fr_FR","store_view_id":2,"website_id":1},
    {"locale":"nl_NL","store_view_id":4,"website_id":1}
  ],
  "mode":"all",
  "format":"matrix",
  "spreadsheet_safe":true,
  "prepared_contexts":[]
}
```

1 à 12 colonnes. locale est une chaîne valide ; store_view_id est un entier explicite. website_id est optionnel en frontend (IDs de stores globalement uniques), vérifié lorsqu'il est fourni. Deux couples identiques sont refusés ; deux locales identiques de Store Views différentes sont autorisées. Les thèmes/locale configurée sont redéduits côté serveur ; aucun thème proposé par le client n'est pris comme autorité.

origin doit correspondre au token de grille pour Website, Store View, zone, contrôleur et limitation de module. Un token de l'ancienne sélection est refusé avec demande de relire le périmètre, sans choix arbitraire d'une nouvelle origine.

Les contextes de colonnes sont déterminés par store_id/locale/theme_id/area, plus les options contrôleur/module. Un contexte exact présent dans le catalogue actuel est réutilisé. prepared_contexts contient uniquement des suggestions de tokens privés pour éviter de rescanner lors du réordonnancement ou d'un nouvel aperçu. Les suggestions absentes/expirées/obsolètes/étrangères sont écartées, jamais utilisées comme autre source ; le token de grille, lui, reste strictement validé. Les autres suggestions doivent correspondre exactement au contexte demandé avant réutilisation.

Si le contexte manque, Reading/Catalog le prépare. Avec un catalogue d'origine indexé, un index exact disponible peut être ouvert ; sinon une lecture directe explicite dans les métadonnées de retour est utilisée. Aucun discover ou index SQL n'est créé automatiquement. Les valeurs sont produites uniquement par Catalog::value, jamais par une nouvelle logique de priorité.

Retour : preview_token, columns (en-têtes), source_columns (sources effectives, locale exportée, locale configurée, forced, mode réel, préparation/réutilisation, génération), prepared_contexts, sample, count, missing et avertissements. Le frontend montre les sources effectives dans l'aperçu.

## Formats et périmètres

- matrix, plusieurs Store Views : `key,fr_FR@tm_fr_fr,nl_NL@tm_nl`, ou `key,en_US@store_c,en_US@store_d`. Tous les en-têtes source sont non ambigus ; collisions refusées.
- matrix, une seule Store View : en-têtes locaux classiques possibles, par exemple `key,fr_FR,nl_NL` avec locale forcée explicitement confirmée. C'est un format matriciel de consultation.
- standard : exactement une colonne source, deux colonnes key/value **sans en-tête**, CSV Magento inchangé.
- enriched : exactement une source, en-tête et métadonnées enrichies existants conservés.

Les fichiers matriciels multistore ne sont pas des dictionnaires Magento, ni un format d'import multistore automatique. Le mapping d'import existant exige toujours une cible explicite. Les en-têtes contenant @ ne sont pas une locale valide à mapper aveuglément.

mode all : union des clés des sources exportées, sans ajouter un catalogue d'origine non exporté. Le tri utilise le premier enregistrement de colonne contenant chaque clé. mode filtered : jeu exact de la grille d'origine, filtres/tri communs à Catalog, toutes les pages. mode selected : clés cochées vérifiées contre cette grille, sans filtres actifs ni pagination. Les valeurs de chaque colonne restent celles de sa source, même si une clé n'y est pas définie (cellule vide, pas de traduction inventée).

## Locale forcée

Une locale différente de la configuration exige dans la colonne :

```json
{"locale":"nl_NL","store_view_id":2,"force_locale":true,"force_confirmed":true}
```

Cela demande les dictionnaires de nl_NL avec le même Store View et son thème/héritage, par le collecteur existant ; la configuration de Store View n'est pas modifiée. L'interface présente cette option dans les détails avancés avec une confirmation propre à la colonne. Une source naturellement néerlandaise ne porte pas l'étiquette « forcée ». L'ancien mécanisme avancé de préparation d'une locale pour les imports reste accessible dans leur mapping.

## Confirmation, génération et cycle de vie

`workspaceExport` continue de recevoir preview_token et de créer le job export existant. La génération finale ne choisit pas de nouvelles sources et ne reconstruit pas les colonnes : elle écrit les lignes figées de l'aperçu. Avant et après écriture, les catalogues liés, contextes/générations et empreintes d'overrides sont vérifiés. Un changement détecté invalide le fichier et exige un nouvel aperçu. Les empreintes correspondent aux overrides réellement utilisés pour construire les lignes.

L'aperçu privé contient catalog_token (ancre), catalog_tokens (toutes les sources), bindings et métadonnées. SnapshotLifecycle V0.3.3 est étendu seulement pour suivre cette liste, lors du scan et de l'allocation. Un aperçu vivant ou un job actif retient toutes ses dépendances du même administrateur après expiration nominale ; les limites 256 Mio/64 Mio/500 fichiers et le cron de nettoyage restent inchangés.

Le contrat sans columns de V0.3.3 reste disponible pour compatibilité API ; il conserve sa validation et ses règles de locale/référence. Le nouvel assistant utilise toujours columns. Les anciens aperçus restent lisibles par le worker V0.3.4 ; un rollback V0.3.3 ne doit pas exécuter les nouveaux aperçus.

## Temps et limites

Préparation synchrone, sans job de découverte caché. Limite de 12 colonnes, 24 suggestions de cache, budget global souple d'environ 35 secondes et interruption navigateur à 65 secondes. Le collecteur existant garde ses limites par contexte ; il ne peut pas être préempté entre deux instructions natives : le budget global n'est pas un arrêt temps réel. Une erreur demande de réduire le périmètre/colonnes ou de préparer des index volontairement. Les contextes déjà valides sont réutilisés ; une locale forcée suit le mécanisme existant qui peut aussi collecter la locale naturelle du même Store View.

Les catalogues et lignes restent en mémoire ; ce travail n'ajoute pas de pagination SQL ni de garantie de performance sur 12 grands catalogues. Les snapshots directs sont des lectures figées, pas une transaction simultanée entre Websites ; les changements natifs de CSV/DB après cette lecture ne sont pas tous détectés par les signatures existantes. Aucune certification de Magento réel n'est déduite des tests locaux.
