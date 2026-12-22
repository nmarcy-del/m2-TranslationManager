# Lot C - seconde passe apres restitution des sources React/TypeScript

Date : 2026-11-01. Base : candidate V0.3.1 avec sources React recuperees APRES le lot B.

## Resultats independants

- Suite PHP initiale : 15 maintenance + 7 catalogue synthétique + 13 import/export = 35 PASS, 0 FAIL (vraies classes PHP, infrastructure simulee).
- Sources frontend : `npm test` execute 15 tests de contrats statiques, 15 PASS, 0 FAIL (Node natif, sans modules npm).
- TSX : transpilation syntaxique de `main.tsx` et `maintenance.tsx` avec TypeScript global : 0 diagnostic de syntaxe. Ceci ne vaut PAS verification des types ni compilation Vite.
- Les appels frontend explicites ont tous leur operation dans `Controller/Adminhtml/Api/Request.php`.
- Les endpoints direct / indexed sont distincts, la lecture directe n'appelle pas `Jobs::create` dans le controleur, et l'indexation est explicite.
- Les actions de maintenance demandent un preview et une confirmation ; ces faits sont controles par assertions de code source et par la suite PHP isolee.
- Controle SHA-256 du manifeste et des assets JS/CSS d'origine : conserves octet pour octet.

## Modifications du paquet

- Ajout de `ui/tests/source-contracts.test.mjs` : `npm test` est maintenant executable avec Node sans telecharger les dependances. Avant : script `npm test` present mais ses tests absents.
- Ajout de ce document, mise a jour des manifestes et du README pour signaler la seconde passe.
- Aucun changement dans `ui/src/**`, le lockfile, `vite.config.mjs`, les fichiers PHP, SQL ou les assets compiles.
- La nouvelle suite QA est jointe separement hors du module deploiement, sans stubs PHP dans `app/code`.

## Non teste / limites

- Build TS complet `tsc --noEmit && vite build` non valide : `npm ci` n'aboutit pas ici ; `npm ci --offline` retourne ENOTCACHED (`vite-6.4.5.tgz`).
- Les sources Work proviennent d'une revision posterieure au lot B, et la correspondance exacte avec le bundle JS/CSS livre n'est toujours pas etablie. **Ne pas recompiler en production sans revue et recette.**
- Aucun navigateur reel, aucun Magento 2.4.8 avec MySQL en execution, aucune migration `setup:upgrade`, aucune concurrence cron/HTTP sur base reelle.
- Tests de contrats statiques : ils verifient la presence/liaison de mecanismes, pas leur rendu fonctionnel de bout en bout.
- Test 10 003 cles = catalogue PHP synthetique en memoire, pas scanner Magento complet.
- Les 17/17 de la fixture multistore provenaient de la V0.3.0 ; ils doivent etre rejoues en V0.3.1.

## Commandes pour continuer sur une copie

```
bash qa/run.sh /chemin/vers/module
cd /chemin/vers/module/ui
npm test
npm ci
npm run build
```

**ATTENTION** : `npm run build` remplace `../view/adminhtml/web/app/app.js` et `app.css`. Ne le lancer que dans une COPIE du module, puis comparer les nouveaux assets avec la version fournie avant deployment.
