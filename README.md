# Del001 Translation Manager V0.4.0

Module Magento 2 pour consulter, modifier, importer, exporter et comparer les traductions de chaque Store View.

Nouveautés V0.4.0 : comparaison en lecture seule de deux Store Views et préférences d'affichage par administrateur.

## Installation

1. Copier le module dans `app/code/Del001/TranslationManager`, sans le dossier `qa/` (tests).
2. Lancer `bin/magento setup:upgrade`, puis `bin/magento setup:di:compile`.
3. Ouvrir Contenu > Translation Manager.

Les assets React compilés sont inclus ; leurs sources sont dans `ui/`. Pour une mise à jour, lire d'abord `docs/v040/UPDATE_ROLLBACK.md` : les rôles administrateur limités doivent être ré-enregistrés.

## État

Testé sur Magento Open Source 2.4.8 et PHP 8.4. Les autres versions n'ont pas été testées. Résultats et limites : `docs/v040/TEST_REPORT.md`.

## Tests

    php qa/regressions_v040.php
    php qa/snapshots_v040.php
    node --test ui/tests/*.mjs

## Documentation

- `docs/v040/` : version courante.
- `docs/v034/API_EXPORT.md` : contrat d'export, toujours valable.
- `docs/v031/` à `docs/v034/` : historique.
- `docs/JOURNAL_REPRISE.md` : état du chantier.
