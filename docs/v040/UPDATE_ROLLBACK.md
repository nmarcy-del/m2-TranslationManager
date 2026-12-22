# Mise à jour V0.3.4 → V0.4.0 et retour arrière

Procédure exécutée sur Magento 2.4.8 en installation neuve du module. La mise à jour depuis une V0.3.4 déjà en place et le retour arrière n'ont pas été testés.

## Mise à jour

1. Sauvegarder la base, le code du module et `var/del001_translation_manager`. Terminer ou annuler les jobs, activer la maintenance, suspendre le cron.
2. Remplacer tout le dossier `app/code/Del001/TranslationManager`, sans superposer. Ne pas déployer `qa/`.
3. `bin/magento setup:upgrade` : une table ajoutée depuis la V0.3.4, `del001_tm_admin_preference`.
4. `bin/magento setup:di:compile`, puis déployer les fichiers statiques si l'installation est en mode production.
5. **Rôles administrateur limités** : ouvrir et enregistrer chaque rôle qui donne accès à Translation Manager, en vérifiant que « Contenu » est coché. Les droits ont changé de place dans l'arbre et Magento ne met pas à jour les rôles existants.
6. Relancer le cron, désactiver la maintenance, ouvrir Contenu > Translation Manager et vérifier la version 0.4.0.

## Retour arrière

1. Maintenance activée, cron arrêté, jobs terminés ou annulés.
2. Remettre le code V0.3.4 et relancer `setup:di:compile`.
3. Avant tout `setup:upgrade` avec l'ancien code, sauvegarder `del001_tm_admin_preference` : le schéma déclaratif peut supprimer une table absente de `db_schema.xml`. Elle ne contient que des préférences d'affichage.
4. Vider `var/del001_translation_manager/workspaces/` avant de relancer l'ancien code. La V0.3.4 ne sait pas lire les instantanés compressés : elle les garderait indéfiniment et ils occuperaient le quota. Ce dossier ne contient que des aperçus temporaires.
