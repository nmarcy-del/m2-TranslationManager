# Del001 Translation Manager — V0.4, lot A (backend, candidat de développement)

**État : non installable comme version V0.4 finale.** Le module et l'interface existante restent **étiquetés V0.3.4** pendant ce lot source uniquement ; le basculement cohérent des versions et le build React attendent le lot B. Ne pas déployer tel quel en production. Aucun dépôt distant n'a été modifié.

**Base source stricte :** `del001-translation-manager-v0.3.4-module.zip` SHA-256 `9343fe2b2c1db697e39d864539e8e5521a96694ebbabd2c33995fafa0e347bbf`. Le ZIP source complet V0.3.4 a également été conservé séparément.

## Inclus

- `Model/Workspace/Comparison.php` : lecture seule et préparation séquentielle A/B ; source Website + Store View explicite (même Website ou non), `frontend`, locale naturelle, modes `direct` / `indexed` choisis indépendamment. Ne crée jamais de job d'indexation et ne bascule pas de mode.
- `comparePrepare`, `comparePage`, `compareDetail` dans le contrôleur admin API existant : permission `view` à chaque requête, propriétaire déduit de la session. `form_key`/ACL restent gérés par Magento.
- `type=compare-session` dans le cycle de vie des snapshots, avec rétention des **deux** catalogues tant que la session de comparaison est valide ; expiration normale respectée.
- Invalidation optimiste sur changement de configuration, génération/index, et surcharges DB ; pour chaque page et détail, les signatures d'overrides sont contrôlées avant/après la génération de la réponse. **Pas de transaction SQL de photographie figée** : les modifications concurrentes restent un sujet à étudier en conditions de charge.
- Union par `key_hash` et phrase identique (collision divergente = erreur), différences distinctes `value`, `definition`, `presence`, `provenance`, champ `inventory_present` indépendant de `has_definition`, `null` distinct de chaîne vide.
- Filtres côté serveur, axes de différences en OU, autres filtres en ET, tri serveur et pagination stable `1..200` ; détail des sources uniquement à la demande. Les libellés de source affichés ne valent **pas** preuve d'une priorité gagnante.

## Contrat API provisoire (JSON dans POST `request`)

La route **reste** `del001_tm/api/request` dans l'admin, avec `form_key` Magento. L'administrateur ne fournit jamais `user_id`.

Préparation (`op=comparePrepare`) :

```json
{
  "a": {"website_id": 2, "store_id": 31, "mode": "indexed"},
  "b": {"website_id": 2, "store_id": 32, "mode": "direct"}
}
```

Les ID sont **illustratifs** ; ils doivent être déduits des Websites réels. `controller_module` et `index_module` sont des filtres facultatifs. `area`, locales forcées, store implicite, `mode=index` ne sont pas acceptés dans cette API.

La réponse contient `token`, métadonnées `a/b`, `expires_in`, avertissements. Si un index demandé est absent/obsolète, l'appel **échoue explicitement** ; il n'indexe pas silencieusement.

Page (`op=comparePage`, champ POST `token`, et `request`) :

```json
{
  "page": 1,
  "size": 50,
  "sort": "phrase",
  "direction": "ASC",
  "filters": {
    "axes": ["value", "definition", "presence", "provenance"],
    "q": "TM Fixture Override",
    "kind": "",
    "status_a": "",
    "status_b": "",
    "source_a": "",
    "source_b": ""
  }
}
```

Sans `filters.axes` : `['value']`. Avec `axes:[]` : **toutes les lignes**, sans filtrage par différence. Plusieurs axes = OU ; autres critères = ET. `q` est recherché dans phrase et valeurs résolues A/B. `source_a/b` cherche dans les sources *observées* propres au côté. Valeurs de tri : `phrase`, `value_a`, `value_b`, `difference`. La réponse expose `items`, `total`, `unfiltered_total`, `counts`, `page`, `size`, contextes publics A/B.

Détail (`op=compareDetail`, champs POST : `token`, `key_hash`, `phrase`) : valeurs A/B, `native_php`, `native_js`, état de déploiement JS, override révision, sources observées avec `order` / `effective` si renseignés. Le hash et la phrase doivent correspondre.

Codes d'erreur : validation `400`, contexte ou overrides périmés `409`, ACL `403` selon Magento ; erreurs internes `500` assainies par le contrôleur. Quota via `CapacityException` du cycle existant.

## Hors de ce lot

- **Interface React A/B** et intégration du menu Explorer (lot B).
- **Préférences persistantes par admin**, migration SQL éventuelle (lot C).
- Rapport CSV comparatif (reporté, format non importable éventuel).
- Résolution native Magento : `Catalog::value()`, `Catalog::entries()`, `WebsiteScope`, SQL et tous les exports V0.3.4 inchangés.
- Tests d'intégration réels HTTP/form_key/ACL/CSRF et Playwright V0.4. Aucune conclusion de déployabilité production.

## Limites connues / décisions à prendre

1. Les deux préparations synchrones directes peuvent dépasser un timeout PHP-FPM. Prévoir au lot B un parcours de préparation explicite/progressif plutôt qu'un lancement automatique. Les deux modes sont indépendants.
2. La jointure et le tri reconstruisent la totalité de l'union à chaque `comparePage` ; **pas encore benchmarkés** à 1k/10k/50k. L'optimisation et les budgets restent ouverts.
3. La stratégie d'overrides est un contrôle de cohérence **optimiste** (empreinte des surcharges avant/après), pas un snapshot DB transactionnel.
4. Les définitions sont comparées par flags, valeurs natives PHP/JS, déploiement JS, override actif/valeur, et valeurs/ordre/marqueurs des sources observées. La provenance compare chemins/stades/catégories/modules/marqueurs ; les libellés « source principale » ne doivent pas être interprétés comme preuve absolue.
5. Les révisions et champs non destinés aux admins ne sont pas stockés dans les préférences (non implémentées).

## QA et reprise

Tests locaux : `php tests/comparison_contract.php` sur fake Catalog/Reading et `SnapshotLifecycle` réel ; `php -l` sur tous les fichiers, Node tests UI V0.3.4 inchangés. Un test Magento CLI supplémentaire est fourni en `qa/` ; **non exécuté dans cet environnement**, car aucun Magento Docker effectif n'est disponible ici.

Lors d'une intégration contrôlée dans la fixture test : gérer la mise à jour de classe DI (`Request` a un nouvel argument constructeur `Comparison`), puis vérifier la **version et les opérations PHP servies en HTTP**, y compris OPcache PHP-FPM, avant d'attribuer un défaut à React. Un script QA peut être exécuté sur le labo **après** intégration et validation des autres lots ; ne pas réinstaller en aveugle.
