# V0.3.1 - provenance des sources React/TypeScript

## Origine

Sources recuperees de l'espace de travail Work, apres la livraison du lot B.
Elles ont ete transmises par l'utilisateur et leurs octets n'ont pas ete modifies.
Le rapport de Work indique explicitement que l'etat exact des sources ayant servi au bundle du lot B n'a pas ete retrouve.

## Ce qui est garanti

- `ui/src/main.tsx`, `ui/src/maintenance.tsx`, `ui/src/style.css`, `ui/vite.config.mjs`, `ui/tsconfig.json`, `ui/package.json`, `ui/package-lock.json` sont inclus.
- Les assets deployes `view/adminhtml/web/app/app.js` et `app.css` proviennent du lot B V0.3.1 et restent STRICTEMENT identiques (aucune recompilation, aucun remplacement).
- Les sources PHP du candidat precedent restent STRICTEMENT identiques.
- La correspondance exact source -> bundle n'est PAS certifiee. Les bundles actuels de Work apres le lot B ont des hashes differents : voir `CORRESPONDANCE.json` dans l'archive de recuperation initiale.

## Limitations des controles

- La structure des imports locaux est verifiee, le manifeste SHA-256 est verifie.
- Une tentative `npm ci` dans l'environnement d'audit a echoue parce que l'acces au registre npm etait indisponible (EAI_AGAIN). Aucun build React/TS n'a donc ete valide.
- Le script `npm test` du package.json reference des fichiers `tests/*.test.mjs` qui n'ont pas ete fournis ; ce n'est pas une suite de tests livree dans ce paquet.
- Il serait incorrect d'affirmer que ce zip reconstruit octet pour octet le bundle du lot B.

## Pour compiler en securite plus tard

1. Extraire une COPIE du module dans un repertoire de test, pas directement dans l'installation Magento active.
2. Depuis `ui/` : `npm ci`, puis `npm run build`.
3. Le outDir Vite cible `../view/adminhtml/web/app` dans cette COPIE : verifier le resultat compile avant de le substituer aux assets livrables.
4. Si le rendu ou le comportement differencie la version compilee et la version livree, effectuer une recette ciblee avant remplacement.

La simple presence de `ui/` dans le module n'oblige pas Magento a compiler les assets, et `node_modules` n'est pas fourni.
