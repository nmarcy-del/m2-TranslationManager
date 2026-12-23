# Archive du journal de reprise

Détail des travaux de la 0.4.0 et du début de la 0.5.0, sorti du journal le 23/12/2026. À ne lire que pour une question précise.

- V0.4.0 installée et testée sur Magento 2.4.8. Défauts corrigés et résultats : `docs/v040/CHANGES.md`, `docs/v040/TEST_REPORT.md`. Commité sur `develop`. Dépôt GitHub public ; Nathan pousse lui-même avec sa clé (GitHub refuse celle de Bis), depuis son terminal : lancé dans Claude Code, le push a échoué, agent SSH vide.
- Testés : comparaison, import et export de bout en bout, dictionnaire JS en boutique, mode production et déploiement statique.
- URL versionnée du dictionnaire JS, gardé en cache par le navigateur. Tests du dépôt, Chromium et recettes services et import/export : PASS.
- Cron Magento réel : indexation, export et import traités par `del001_tm_jobs` sans lancement manuel, PASS. Recette : `recette_transferts.php taches cron` (sans `cron` : worker manuel).
- Commande invité en HTTP avec surcharges : les surcharges manquaient en REST et dans les e-mails, corrigé (`Plugin/Translate.php`, `Model/CurrentScope.php`), PASS. Recette : `recette_commande.php`.
- Même parcours dans Chromium par le plugin Claude in Chrome : PASS. Données de test : `nav_commande.php set|mail|clean`. L'extension est dans le Chromium de Debian (`/usr/bin/chromium`), qui doit être ouvert ; pas dans les Chrome Flatpak.
- Aller-retour 0.4.0 → 0.3.4 → 0.4.0 : PASS, procédure corrigée. Scripts dans `backups/tm040-scripts/maj/` ; code 0.3.4 dans `~/projects/backups/tm-v040-preinstall-20261110-073823/`.
- Sélecteur de langue qui reste sur l'ancienne langue avec le cache de page intégré : même résultat module désactivé, donc hors module.
- Commande d'un client connecté en HTTP : PASS. Recette : `recette_commande.php client` (sans `client` : invité).
- E-mails de commande asynchrones, FR et EN dans le même processus : PASS. Recette : `recette_commande.php async`.
- E-mails de facture, d'expédition, d'avoir et de commentaire : PASS sur la 2.4.8. Recette : `recette_emails.php [async]`.
- Vrai Varnish 7.7.3 devant la 2.4.8 : PASS, instance remise comme avant (image Docker conservée). Recette : `recette_varnish.php`, avec `template/varnish/` monté, `http_cache_hosts=varnish` et `caching_application=2`. Un dictionnaire demandé sans le cookie `X-Magento-Vary` de sa boutique est en `no-store` : c'est le cœur de Magento.
- Interface d'administration refondue avec les classes Magento, compatible avec le module couleur : PASS dans Chromium avec cinq palettes. Installée sur l'instance avec `Del001_Core` et `Del001_AdminUiColorSwap`. Ne pas copier `qa/` dans `app/code` : `setup:di:compile` échoue dessus (`git archive` l'exclut). Détail dans `docs/v040/CHANGES.md`.
- Suite du lot 1 : bandeau « sources communes, pas les surcharges » dans la vue de toutes les Store Views, bouton d'index masqué dans cette vue, message de retrait corrigé. Bundle installé sur l'instance. Import, export et index périmé testés : PASS.
- Simplification de l'interface (lot 1) : trois onglets, source automatique, limite de module visible. PASS dans Chromium. Proposés ensuite, non validés : édition de plusieurs Store Views, export sur une page, alerte sur les surcharges dormantes, suppressions.
- Documentation : `docs/USER_GUIDE.md` et `docs/TECHNICAL_GUIDE.md`, écrits d'après le code, captures dans `docs/images/`. À tenir à jour avec l'écran. L'exemple d'écriture en PHP n'a pas été exécuté.
- Décision : pas de tâche cron pour réécrire `js-translation.json`, commun à toutes les Store Views d'un même thème et d'une même langue.
- Recette du lot 1 terminée : droits partiels (`view`, `view,import`, `view,export`) à l'écran et côté serveur, message « Surcharge retirée » : PASS. Droits du rôle de démo restaurés. Sans droit d'export, les cases à cocher de la liste ne servaient à rien : elles sont maintenant masquées.

- Démo nettoyée sur la 2.4.8 (compte, rôle, surcharges, tâches et historique de recette).
- Compatibilité 2.4.6, 2.4.7, 2.4.8 et 2.4.9 : toutes les recettes et Chromium PASS. Tableau dans `docs/v040/TEST_REPORT.md`. Un défaut trouvé et corrigé : le contrôle des emojis ne regardait que la connexion, pas la table (`Model/ResourceModel/Storage.php`).

- Aller-retour 0.4.0 → 0.3.4 → 0.4.0 en mode production sur la 2.4.8 : PASS, après correction de la procédure (`docs/v040/UPDATE_ROLLBACK.md`) : vider `generated/code` et `generated/metadata` avant `setup:upgrade`. Aucun changement de code. Scripts `prod.sh` et `fr.sh` dans `backups/tm040-scripts/maj/`. Instance remise comme avant.

- README refait pour la publication (lien Buy Me a Coffee, captures au thème natif). Les captures ont révélé un blocage de l'export, corrigé et recompilé ; bundle installé sur la 2.4.8. Pour les refaire : `backups/tm040-scripts/captures/` (`demo.php set`, `nav_account.php create`, `shots.cjs`, puis `delete` et `clean`).

- Interface traduisible (23/12/2026) : l'anglais est la langue source en PHP et en React, `i18n/en_US.csv` et `i18n/fr_FR.csv`. Le serveur et le cron répondent en anglais (texte fixe, ou « Texte fixe: détail »), l'écran traduit. Parcours Chromium PASS sur la 2.4.8 avec un compte `en_US` et un compte `fr_FR`. Scripts : `nav_ui.cjs` (anglais), `nav_ui_fr.cjs` (français), compte `captures/nav_account.php create <langue>`. Un compte `fr_CH` voit l'anglais tant que `i18n/fr_CH.csv` n'existe pas (Magento ne lit que la langue exacte). Règles pour ajouter un texte : `docs/TECHNICAL_GUIDE.md`.
- Documentation en vigueur et captures en anglais ; documents historiques et ce journal laissés en français (décision de Nathan).
- Constat sur `m2-AdminUiColorTheme` (lecture du code, non testé) : textes du studio de thème en anglais, mais pas de dossier `i18n/`, et le bundle appelle `t("…")`, que Magento ne devrait pas repérer pour `js-translation.json`. Non corrigé.

- Recette finale avant publication (23/12/2026), avec l'archive `git archive` de `d8a9a64` : installation, compilation et parcours Chromium `en_US` et `fr_FR` PASS sur la 2.4.8 en production, la 2.4.6 et la 2.4.9. Les trois instances ont été remises comme avant (base et fichiers comparés à la sauvegarde). Scripts : `backups/tm040-scripts/version/` (`r.sh`, `db.sh`, `clean.php`, `nav.cjs`), qui marchent avec ou sans 2FA.

- **0.4.0 publiée le 23/12/2026** : étiquette `v0.4.0` et `master` sur `1d54f08`, release GitHub en ligne. ZIP public conforme au manifeste, README et liens vérifiés en ligne.

- Passage à `Del001_Core` (23/12/2026, pour la 0.5.0, numéro de version pas encore changé) : entrée « Del001 > Translation Manager », droits sous « Del001 menu », onglet de configuration fourni par Core, dépendance obligatoire. Un rôle restreint de la 0.4.0 tournait en boucle à la connexion : corrigé par la migration `Setup/Patch/Data/GrantDel001Menu.php`. Recette sur la 2.4.8 en mode `default` : installation, compilation, droits (`recette_http.php`, ancien rôle compris) et Chromium EN et FR PASS. À refaire avant publication sur les autres versions et en production. Détail : `docs/v050/CHANGES.md`.

- Alerte sur les surcharges dormantes (23/12/2026, forme validée par Nathan) : bandeau et liste paginée dans l'onglet Traductions, lecture seule, sans réaffectation ni e-mail (`Model/Workspace/Dormant.php`, `ui/src/dormant.tsx`). Aucun changement de base : la portée est retrouvée en recalculant les empreintes. Services réels et Chromium EN et FR PASS sur la 2.4.8 en mode `default`, données de recette retirées, version laissée installée. Limite : une surcharge écrite en PHP pour un thème d'exception (User-Agent, design planifié) est signalée à tort.
