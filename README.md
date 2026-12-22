# Del001 Translation Manager V0.4.0

Module Magento 2 pour consulter, modifier, importer, exporter et comparer les traductions de chaque Store View.

Nouveautés V0.4.0 : comparaison en lecture seule de deux Store Views et préférences d'affichage par administrateur.

## Installation

1. Copier le module dans `app/code/Del001/TranslationManager`, sans le dossier `qa/` (tests).
2. Lancer `bin/magento setup:upgrade`, puis `bin/magento setup:di:compile`.
3. Ouvrir Contenu > Del001 > Translation Manager.

Les assets React compilés sont inclus ; leurs sources sont dans `ui/`. Pour une mise à jour, lire d'abord `docs/v040/UPDATE_ROLLBACK.md` : les rôles administrateur limités doivent être ré-enregistrés.

## État

Testé sur Magento Open Source 2.4.6 (PHP 8.2), 2.4.7 (PHP 8.3), 2.4.8 (PHP 8.4) et 2.4.9 (PHP 8.5). La recette complète a été faite sur la 2.4.8. Résultats et limites : `docs/v040/TEST_REPORT.md`.

## Tests

    php qa/regressions_v040.php
    php qa/snapshots_v040.php
    node --test ui/tests/*.mjs

## Documentation

| Pour | Lire |
|---|---|
| Corriger, importer ou exporter des textes | [Guide utilisateur](docs/GUIDE_UTILISATEUR.md) |
| Installer, exploiter, dépanner ou développer | [Guide technique](docs/GUIDE_TECHNIQUE.md) |
| Mettre à jour ou revenir en arrière | [Mise à jour et retour arrière](docs/v040/UPDATE_ROLLBACK.md) |
| Savoir ce qui a changé, ce qui est testé et ce qui ne l'est pas | [Changements](docs/v040/CHANGES.md), [rapport de tests](docs/v040/TEST_REPORT.md) |
| Appeler l'export en HTTP | [Contrat d'export](docs/v034/API_EXPORT.md) |
| Reprendre le chantier | [Journal de reprise](docs/JOURNAL_REPRISE.md) |

`docs/v031/` à `docs/v034/` et `docs/v040/LOT_*` sont des documents historiques.

## Licence

Copyright © nmarcy-del001. Module sous [licence MIT avec Commons Clause](LICENSE) : utilisation, modification et partage libres, y compris pour une boutique marchande, à condition de conserver la mention de l'auteur et la licence. Il est interdit de vendre le module, ou un service dont la valeur vient surtout de lui. Le code source est donc disponible, mais ce n'est pas une licence open source au sens de l'OSI.

Les composants tiers du bundle gardent leur propre licence : voir [THIRD_PARTY_NOTICES.txt](THIRD_PARTY_NOTICES.txt).
