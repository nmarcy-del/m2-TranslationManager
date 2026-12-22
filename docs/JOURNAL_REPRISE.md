# Journal de reprise

## Contexte stable

- Module `Del001_TranslationManager`, dépôt GitHub `nmarcy-del/m2-TranslationManager`, branche de travail `develop`.
- Tout changement sous `ui/` impose de recompiler le bundle et de mettre à jour `docs/v040/BUILD_PROVENANCE.json` (vérifié par les tests Node).
- `MANIFEST.sha256` liste les fichiers du paquet : le régénérer après chaque modification.
- Pas de dossier `tests/` à la racine (interdit par un test) : les tests PHP vont dans `qa/`.
- `scripts/build_release_v040.py`, `tests/comparison_contract.php` et l'ancien `qa/`, cités par les documents historiques, ne sont pas dans le dépôt.
- Instance de test : `~/projects/magento-compat/magento-248` (`magento248.test`). Le profil 248 de `magento-test-lab` pointe vers une instance qui n'a plus ni conteneur ni volume.

## État évolutif (22/12/2026)

- V0.4.0 installée et testée sur Magento 2.4.8, six défauts corrigés : voir `docs/v040/CHANGES.md` et `docs/v040/TEST_REPORT.md`.
- Instance de test modifiée : module installé et activé, `nginx.conf` vide reconstruit depuis le modèle, Store View `tm_recette_fr` conservée. Sauvegardes d'avant dans `backups/tm040-*`.
- Instantanés compressés : environ 50 lectures directes par heure au lieu de 14. Piste si cela ne suffit pas : réutiliser l'instantané encore valide d'une même vue au lieu d'en créer un à chaque ouverture de l'écran.
- Reporté : rapport CSV comparatif.
- À tester : import et export réels, storefront, autres versions de Magento.
