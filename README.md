# Del001 Translation Manager pour Magento 2

[![Buy me a coffee](https://img.shields.io/badge/Buy_me_a_coffee-FFDD00?style=flat&logo=buymeacoffee&logoColor=black)](https://www.buymeacoffee.com/del001)

Corriger les textes d'une boutique Magento 2 depuis l'administration, Store View par Store View, sans toucher aux fichiers CSV du thème ni redéployer.

![Liste des traductions d'une Store View](docs/images/traductions.jpg)

## Fonctions

- **Chercher et modifier** un texte par son original ou sa traduction. Le changement est visible en boutique dès l'enregistrement, dans les pages, le JavaScript, l'API REST et les e-mails de vente.
- **Voir d'où vient un texte** : module, thème, pack de langue ou surcharge, et lequel l'emporte.
- **Revenir en arrière** : chaque texte garde son historique, et aucun fichier n'est modifié.
- **Importer un CSV** avec vérification ligne par ligne avant d'écrire.
- **Exporter en CSV**, au format standard de Magento ou en tableau multilingue.
- **Comparer deux Store Views** en lecture seule.
- **Donner des droits séparés** : consulter, modifier, importer, exporter, indexer, maintenance.

L'interface est en français.

| Modifier un texte | Vérifier un import |
|---|---|
| ![Volet de modification d'un texte](docs/images/modifier.jpg) | ![Vérification avant import](docs/images/importer.jpg) |
| **Exporter** | **Comparer deux Store Views** |
| ![Aperçu avant export](docs/images/exporter.jpg) | ![Comparaison de deux Store Views](docs/images/comparer.jpg) |

## Compatibilité

| Magento Open Source | PHP testé |
|---|---|
| 2.4.6 | 8.2 |
| 2.4.7 | 8.3 |
| 2.4.8 | 8.4 |
| 2.4.9 | 8.5 |

Testé avec le thème Luma. Hyvä et Adobe Commerce ne sont pas testés. Résultats et limites : [rapport de tests](docs/v040/TEST_REPORT.md).

## Installation

1. Télécharger le ZIP du dépôt et copier son contenu dans `app/code/Del001/TranslationManager`. Avec un `git clone`, supprimer le dossier `qa/` : `setup:di:compile` échoue dessus.
2. Installer :

   ```bash
   bin/magento module:enable Del001_TranslationManager
   bin/magento setup:upgrade
   bin/magento setup:di:compile
   bin/magento setup:static-content:deploy <locales>   # mode production
   bin/magento cache:flush
   ```

3. Ouvrir **Contenu > Del001 > Translation Manager**.

Le cron de Magento doit tourner : il traite les imports, les exports et les index. L'interface est déjà compilée, Node n'est pas nécessaire.

**Mise à jour depuis la 0.3.4** : suivre [la procédure](docs/v040/UPDATE_ROLLBACK.md). Il faut vider les classes compilées avant `setup:upgrade`, puis ré-enregistrer les rôles administrateur limités.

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

## Tests

    php qa/regressions_v040.php
    php qa/snapshots_v040.php
    node --test ui/tests/*.mjs

## Soutenir le projet

Si ce module vous fait gagner du temps, vous pouvez soutenir son développement avec un café. Merci !

[![Buy me a coffee](https://img.shields.io/badge/Buy_me_a_coffee-FFDD00?style=flat&logo=buymeacoffee&logoColor=black)](https://www.buymeacoffee.com/del001)

## Licence

Copyright © nmarcy-del001. Module sous [licence MIT avec Commons Clause](LICENSE) : utilisation, modification et partage libres, y compris pour une boutique marchande, à condition de conserver la mention de l'auteur et la licence. Il est interdit de vendre le module, ou un service dont la valeur vient surtout de lui. Le code source est donc disponible, mais ce n'est pas une licence open source au sens de l'OSI.

Les composants tiers du bundle gardent leur propre licence : voir [THIRD_PARTY_NOTICES.txt](THIRD_PARTY_NOTICES.txt).
