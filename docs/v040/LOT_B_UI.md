# V0.4 — Lot B, interface Comparer (SOURCE NON COMPILÉE)

Base : candidat lot A. La logique PHP `Comparison`, le service d'indexation natif, la base SQL, le résolveur de traductions et les exports V0.3.4 restent inchangés dans le lot B.

## Flux fonctionnel

1. `bootstrap` → Websites et Store Views existants (`permissions.view`, `permissions.index`).
2. Onglet **Comparer** → choisir A et B indépendamment ; modes directs ou index existants, sans fallback silencieux.
3. Clic sur **Préparer la comparaison** → `comparePrepare` avec `{request:{a,b}}`; aucune préparation implicite au changement d'un sélecteur.
4. Si préparation réussie : liaison au token privé et chargement des pages par `comparePage` `{token,request:{page,size,sort,direction,filters}}`. Recherche explicite ; filtres et pagination côté serveur.
5. Clic **Pourquoi cette traduction ?** → `compareDetail` avec `{token,key_hash,phrase}` ; sources des deux Store Views affichées à la demande seulement.
6. Changement d'un sélecteur A/B, changement de mode ou planification d'indexation → invalidation immédiate du token et des résultats.
7. Surcharge modifiée, index expiré, comparaison expirée → erreur serveur affichée et re-préparation demandée. Pas de mélange volontaire de générations.

## Conception et sémantique

- `filters.axes=[]` montre toutes les clés ; plusieurs axes donnent l'OU, les autres filtres l'ET, appliqués par le backend.
- Absence dans l'inventaire, absence de définition, `null`, chaîne vide explicite et chaîne traduite sont distinguées.
- Les sources et chemins sont rendus comme **texte React échappé**, pas avec `innerHTML`.
- Les sources « effectives » ne sont annoncées telles que lorsqu'elles sont explicitement marquées par les données serveur ; pas de « gagnante certaine » inventée.
- Le détail est une boîte de dialogue accessible (Escape, retour du focus, Tab dans le dialogue).
- Indexation A/B : opération distincte par clic, droit `index` requis. `prepareWorkspace` crée alors un job Magento ; aucune création automatique lors de `comparePrepare`/`comparePage`.
- Le périmètre d'Explorer et son bouton d'indexation ne pilotent pas la comparaison ; pendant l'onglet Comparer, les contrôles Explorer sont masqués/désactivés.

## Limites documentées

- Les deux lectures backend sont séquentielles dans **une seule requête**. Aucun pourcentage de progression fiable A/B n'est exposé : l'UI affiche « A puis B », pas une progression simulée.
- Le backend peut dépasser le timeout HTTP sur grands catalogues ; la mesure réelle est reportée à la recette/benchmark.
- Une annulation navigateur n'arrête pas nécessairement l'exécution PHP déjà commencée.
- Pas de préférences par administrateur (lot C), pas de rapport CSV comparatif, pas de typecheck ni build final dans ce paquet.
- Le bundle `view/adminhtml/web/app/app.js` est encore celui de la V0.3.4 ; **ne pas installer comme release**.
