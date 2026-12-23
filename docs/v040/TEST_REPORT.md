# Rapport de tests V0.4.0

Environnement, sauf mention contraire : Magento Open Source 2.4.8, PHP 8.4, MariaDB 11.4, sessions Redis, thème Luma, deux Store Views (en_US, fr_FR), 22/12/2026.

| Contrôle | Résultat |
|---|---|
| `setup:upgrade`, `setup:db:status`, `setup:di:compile` | PASS |
| Services : comparaison directe et indexée, surcharge qui périme la session, job d'indexation, préférences | PASS |
| HTTP admin : 2FA, menu, assets, comparaison, `form_key`, jetons, sauvegardes concurrentes, droits complet / lecture seule / aucun | PASS |
| Navigateur (Chromium) : connexion, comparaison, détail, Échap, préférence gardée après rechargement, console sans erreur | PASS |
| Export standard, enrichi, matriciel : fichier relu par le lecteur CSV de Magento, valeurs comparées à `Magento\Framework\Translate` | PASS ; 0 écart sans `js-translation.json` déployé, 4 sur 228 avec : textes JavaScript du module PayPal, absents de ce dictionnaire, exportés en anglais. Les 3 affichés par la recette viennent d'un écran d'administration |
| Import : doublon, cellule vide, caractères spéciaux, aperçu périmé, suppression, rapport, droits | PASS |
| Import visible sur la page d'accueil de la Store View visée seulement, puis retiré | PASS |
| Aller-retour export → import dans les quatre variantes | PASS, rien à changer |
| Assistants Exporter et Importer dans Chromium, téléchargements compris | PASS |
| Dictionnaire JS en boutique (Chromium, Luma, 2 Store Views) : `$t`, `$.mage.__`, `_.i18n`, mini-panier, validation du formulaire de connexion | PASS, avec les surcharges puis après leur retrait |
| Dictionnaire JS versionné : première visite, page suivante, visiteur qui revient, puis enregistrement d'une surcharge | PASS : lu dans le cache du navigateur, nouveau texte visible dès la page suivante |
| `js-translation.json` généré à la demande avec des surcharges actives | PASS, aucune n'y figure |
| `deploy:mode:set production` avec des surcharges actives, puis boutique et administration dans Chromium | PASS, aucune surcharge figée, console sans erreur |
| `setup:static-content:deploy` (Luma, stratégies `quick`, `standard`, `compact`) | PASS si `js-translation.json` est supprimé avant ; sans la correction, la surcharge y est figée dans les trois cas |
| 10 000 changements en un import | PASS : aperçu 0,2 s, application 13,4 s |
| Cron Magento réel (`cron:install`, démon `cron`) : une indexation, un export, un import, sans lancement manuel | PASS : chaque tâche traitée au passage suivant (une minute au plus), export identique (sha256) à celui du worker manuel |
| Commande invité en HTTP (Luma, fr_FR, surcharges actives) : page panier, totaux REST, commande, page de succès | PASS après correction ; avant, titres des totaux REST non surchargés |
| E-mail de commande, envoyé par l'API REST puis renvoyé dans le contexte de l'administration | PASS après correction ; avant, aucune surcharge dans l'e-mail de l'API REST |
| Même commande dans Chromium : bouton produit, mini-panier, panier, tunnel, champs vides, page de succès, e-mail | PASS, console sans erreur JavaScript ; une balise HTML dans la surcharge du bouton de commande s'affiche en texte |
| Retour en 0.3.4 puis mise à jour en 0.4.0, avec surcharges, historique, index et rôle limité | PASS, données identiques à chaque étape ; index et surcharge créés en 0.3.4 conservés en 0.4.0 |
| Même aller-retour en mode production (2.4.8, 23/12/2026), avec `setup:upgrade`, `setup:di:compile` et `setup:static-content:deploy` à chaque bascule | PASS après correction de la procédure : `setup:upgrade` vers la 0.4.0 échouait tant que les classes compilées de la 0.3.4 étaient en place. Refait sans la table des préférences, comme une première mise à jour : table créée, données identiques, fichiers statiques à jour, aucune surcharge figée, boutique et administration PASS |
| Commande d'un client connecté, en HTTP : compte, panier, API `carts/mine`, succès, historique, détail, e-mails | PASS ; la même commande vue sur l'autre Store View n'a aucune surcharge |
| E-mails de commande asynchrones : commandes FR et EN envoyées par la tâche cron de Magento, dans un même processus | PASS, surcharges en FR seulement, dans les deux ordres d'envoi ; tâche lancée directement, sans l'ordonnanceur |
| E-mails de facture, d'expédition et d'avoir (2.4.8, commandes invité FR et EN) : création, commentaires, puis envoi par les tâches cron | PASS, surcharges en FR seulement ; pour les commentaires, seul le sujet surchargé est vérifié |
| Vrai Varnish 7.7.3 devant la 2.4.8 (TLS nginx, Varnish, nginx, PHP) : édition, import, retrait, deux Store Views à la même adresse, dictionnaire JS | PASS : page recalculée puis servie par Varnish avec le bon texte, aucun mélange entre FR et EN, dictionnaire jamais gardé par Varnish. Administration, imports et commande d'un client connecté refaits à travers Varnish : PASS |
| Interface refondue, dans Chromium sur la vraie page d'administration : tous les écrans, modification, brouillon protégé, historique, retrait, export, import, rapport, aperçu de maintenance | PASS, console sans erreur. Bundle servi par interception du navigateur |
| Interface refondue et `Del001_AdminUiColorSwap` 2.0.2 (avec `Del001_Core`) installés ensemble : `setup:upgrade`, `setup:di:compile`, puis Chromium en palettes `legacy` bleue et `dark` : recherche, modification, brouillon protégé, retrait, restauration depuis l'historique, comparaison, export jusqu'à l'aperçu, import complet avec une ligne exclue, liste mise à jour à la fin de l'import, maintenance (sans suppression) | PASS, console sans erreur ; contraste d'au moins 4,5 mesuré en `dark` sur les six onglets |
| Trois onglets et source automatique, dans Chromium, palettes `dark` et `legacy` : ancien index ignoré, index à jour utilisé, dictionnaire ajouté après l'indexation repéré et lu, retour à l'index une fois retiré, limite de module affichée puis retirée, comparateur avec une source par côté, aperçu d'export depuis l'index ; index créé en ligne de commande reconnu, avec les mêmes 4 523 empreintes que celui de l'écran | PASS. Import, rapport, export filtré, indexation depuis l'écran, index devenu obsolète liste ouverte (relecture automatique) et vue de toutes les Store Views : PASS. Sous 1024 px, l'administration Magento défile horizontalement ; volet utilisable. Message de retrait corrigé ensuite, non revu à l'écran |
| Couleurs : natif, `dark`, `green`, `nord-snow-blue`, `native-extended-blue`, avec le CSS produit par `Del001_AdminUiColorSwap` 2.0.2 | PASS, contraste d'au moins 4,5 mesuré sur tous les textes actifs, sauf le bouton principal orange natif de Magento (3,66). CSS injecté, module non installé pour cet essai |
| 10 appels `jobs` pendant 2 lectures directes | PASS (6 erreurs 500 avant correction) |
| Ancien et nouveau détail sur 20 clés réelles | PASS, 0 écart |
| Droits partiels dans Chromium, rôles « view », « view, import » et « view, export » : onglets et boutons limités aux droits du rôle, traduction en lecture seule, et refus 403 du serveur pour les actions non permises (modification, import, export, index, maintenance) | PASS |
| Cases à cocher de la liste, dans Chromium : présentes avec le droit d'export, absentes sans, menu « Colonnes » inchangé | PASS |
| Retrait d'une surcharge à l'écran : message « Surcharge retirée », traduction d'origine de retour dans la liste | PASS |
| `node --test ui/tests/*.mjs` | PASS, 47/47 |
| `php qa/regressions_v040.php`, `php qa/snapshots_v040.php` | PASS |

## Versions de Magento (22/12/2026)

Mêmes recettes sur quatre instances Open Source, mode `default`, thème Luma, sessions Redis. Les trois autres instances ont ensuite été remises dans leur état d'avant.

| Contrôle | 2.4.6, PHP 8.2, MariaDB 10.6 | 2.4.7, PHP 8.3, MariaDB 10.6 | 2.4.8, PHP 8.4, MariaDB 11.4 | 2.4.9, PHP 8.5, MariaDB 11.8 |
|---|---|---|---|---|
| `setup:upgrade`, `setup:db:status`, `setup:di:compile` | PASS | PASS | PASS | PASS |
| Services : comparaison, index, préférences | PASS | PASS | PASS | PASS |
| HTTP admin : 2FA, droits, `form_key`, jetons | PASS | PASS | PASS | PASS |
| Import et export | PASS | PASS | PASS | PASS |
| Commandes invité, client et e-mails asynchrones | PASS | PASS | PASS | PASS |
| Chromium, boutique : dictionnaire JS sur deux Store Views | PASS | PASS | PASS | PASS |
| Chromium, administration : liste, surcharge posée puis retirée, onglets, comparaison | PASS | PASS | PASS | PASS |
| Emoji | refusé | refusé | refusé | accepté, relu à l'identique |

- **Emoji** : sur ces instances, connexion et tables sont en `utf8mb4` en 2.4.9 ; en 2.4.8, seules les tables le sont ; en 2.4.6 et 2.4.7, ni l'une ni les autres. Avec la connexion seule en `utf8mb4` (essayé en 2.4.7), l'emoji devenait `?` ; le module vérifie maintenant aussi la table.
- **E-mails en 2.4.6** : l'émulation de boutique n'y active pas elle-même les traductions, contrairement aux versions suivantes. Les pages, l'API et le cron de Magento s'en chargent. Un script PHP autonome qui envoie un e-mail doit le faire (`Area::PART_TRANSLATE`), sinon il part sans aucune traduction, même native.

## Temps de la comparaison (CLI, avant optimisation du détail)

| Clés par côté | Page | Détail | Mémoire max | JSON par côté |
|---|---|---|---|---|
| 1 000 | 0,24 s | 0,23 s | — | — |
| 10 000 | 1,51 s | 1,25 s | 368 Mio | 18 Mio |
| 25 000 | 4,06 s | 2,92 s | 630 Mio | 29 Mio |
| 50 000 | 7,53 s | 6,47 s | 1 092 Mio | 48 Mio |

La Store View réelle testée compte environ 10 000 clés. Les paliers supérieurs répliquent ce catalogue.

## Stockage temporaire (vue réelle d'environ 10 000 clés)

| | Avant | Après compression |
|---|---|---|
| Taille d'un instantané | 18,2 Mio | 5,1 Mio |
| Instantanés dans le quota | 14 | environ 50 |
| Écriture avec 12 instantanés présents | 4,33 s | 0,88 s |
| Écriture avec 40 instantanés présents | impossible | 1,38 s |
| Lecture | 0,14 s | 0,24 s |

## Limites connues

- **Quota temporaire** : 256 Mio partagés par tous les administrateurs, conservés une heure. À 5,1 Mio par vue, environ 50 lectures directes ou 25 comparaisons dans l'heure le remplissent ; les suivantes reçoivent un 409.
- Au-delà de 25 000 clés par côté, prévoir plus de 756 Mio de `memory_limit` PHP.
- Import limité à 10 000 lignes : un export matriciel de plusieurs Store Views peut dépasser (10 025 clés ici) et doit être découpé.
- L'en-tête `locale@store_code` d'un matriciel multistore n'est pas associé à une locale : l'écran affiche « Invalid locale column mapping » tant que la colonne n'est pas choisie à la main.
- Le dictionnaire JS reste un script bloquant : une requête PHP (50 à 70 ms côté serveur sur cette instance) à la première visite, puis après chaque changement de surcharge. Côté administration, il n'est pas mis en cache.
- Varnish : chaque enregistrement ou import vide toutes les pages de Varnish, pas seulement celles qui contiennent le texte. Vérifié avec un seul serveur Varnish et la VCL de docker-magento, dérivée de celle de Magento.
- Stratégie de traduction JS « embedded » de Magento (`dev/js/translate_strategy`, « dictionary » par défaut) : non testée. À la lecture du code, les textes sont écrits dans les fichiers JS au déploiement, donc une surcharge y serait figée.
- La validation de formulaire de Magento affiche les messages comme du HTML : une balise dans une surcharge JS y est interprétée. Le mini-panier l'affiche en texte.
- Sélecteur de langue avec le cache de page intégré : si une page est déjà en cache, elle reste dans la langue précédente. Le module n'est pas en cause : même résultat avec le module désactivé.
- Cron Magento : une tâche à la fois, en mode `default`. Les volumes et les autres recettes sont passés par `bin/magento del001:translation:jobs`.

## Non testé

Interface refondue : Firefox et Safari, lecteur d'écran, rôles « edit », « index » ou « maintenance » isolés. Magento 2.4.5, Adobe Commerce, PHP 8.1 ; mode production, vrai passage du cron et volumes ailleurs que sur la 2.4.8 ; rendu dans un navigateur pour un client connecté, API SOAP et GraphQL (sans surcharges) ; CSP en mode bloquant ; sessions en fichiers ou en base.
