# Impact prévu avant modification du schéma (V0.3.1)

Le moteur de résolution V0.3.0 reste inchangé. Pour isoler un index de clés limité à un module d'un index complet du même contexte, ajouter `del001_tm_context.index_module` (varchar, défaut chaîne vide), et inclure cette colonne dans l'unicité `(scope_hash, controller_module, index_module)`.

Les lignes V0.3.0 conservent leurs IDs, générations, entrées et occurrences ; leur nouvelle colonne vaut `''` (index complet). Aucune migration des surcharges ou de l'historique, aucun changement des hashes de portée. La persistance de l'index passe par un orchestrateur qui utilise exactement le collecteur V0.3.0 en mode transitoire ; le filtre de module limite les clés stockées, jamais la résolution native de leurs valeurs. Un premier scan reste complet.

Avant application sur Magento : backup cohérent DB + code, arrêt des workers/écritures administratives, examen du plan declarative schema sur une copie. Migration réelle MySQL/DI à recetter, non prétendue exécutée ici.

Rollback : supprimer d'abord les seuls index partiels (maintenance ciblée avec le même module sélectionné) ou tous les index, jamais overrides/history. Finir/annuler les jobs V0.3.1, arrêter cron, restaurer le code V0.3.0 et recompiler uniquement si nécessaire au mode d'exécution. Garder provisoirement la colonne additionnelle vide est compatible avec les insertions V0.3.0 ; ne pas lancer un downgrade automatique du schéma sans en vérifier le plan. Pour un état strictement identique, restaurer la sauvegarde DB avec la procédure de la boutique, en tenant compte des commandes/données créées depuis.
