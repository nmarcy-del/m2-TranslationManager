# Lot C — contrat de préférences par administrateur

**API JSON existante :** `POST` admin `op=displayPreferencesGet|displayPreferencesSave|displayPreferencesReset`, `request` JSON si nécessaire, session admin et `form_key` Magento. ACL `Del001_TranslationManager::view`. Le client ne choisit jamais l'ID administrateur.

**Get** -> `{schema_version:1, revision:0, preferences: defaults}` pour un admin sans ligne ; sinon révision persistante, préférences filtrées et typées.

**Save** -> `request:{schema_version:1,revision:N,preferences:{density, page_size, sort, direction, axes, columns}}` -> nouvelle révision N+1. Rejet explicite `409` si autre onglet a enregistré N+1 entre-temps. La première insertion utilise la clé primaire admin_user_id pour rejeter une course concurrente.

**Reset** -> `request:{schema_version:1,revision:N}` -> valeurs par défaut enregistrées avec révision N+1 (reset n'efface pas le contrôle de concurrence).

**Whitelist :** `density=comfortable|compact`, `page_size=25|50|100|200`, `sort=phrase|value_a|value_b|difference`, `direction=ASC|DESC`, `axes` liste unique d'un sous-ensemble de `value,definition,presence,provenance`, `columns:{differences:boolean,explanation:boolean}`. Requêtes inconnues, champs supplémentaires, payload dépassant 8 Kio, révision/schema incorrects refusés. Les colonnes clé/A/B ne sont jamais masquables ; aucune donnée traduite ni token sauvegardé.

**Persistance :** table déclarative additive `del001_tm_admin_preference` ; clé primaire user_id, FK vers `admin_user(user_id)` avec ON DELETE CASCADE, timestamp mis à jour. Le rollback de code ne doit pas supprimer tacitement les préférences ; sauvegarder DB avant migration.

**Validation :** PHP en mémoire (pas MySQL) et tests de contrat statique React. E2E et concurrence HTTP réels restent à exécuter après compilation et installation sur environnement de recette.
