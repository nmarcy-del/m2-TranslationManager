# Audit ciblé de livraison V0.3.2

## Périmètre inspecté

Lecture des classes du contrôleur/API, services Workspace, writer/dictionary/import/export, configuration Website/Store/theme, collecteur et inventaire, plugin runtime, commandes et templates ; revue des points d'entrée React, effets de changement de scope, endpoints/payloads, cache temporaire, modes et état serveur ; examen de composer.json, lockfile, Vite/TS, tous les XML et modes d'archive.

Les contrôles automatisés ne sont pas un audit de sécurité exhaustif : ils visent les incidents de livraison signalés et les anomalies reproductibles. Aucun identifiant, dépôt privé ou accès Magento n'a été recherché.

## Résultats

- Les deux archives source sont identiques. Leur correction ACL existe déjà et respecte le XSD. Les fichiers y sont marqués 0644 ; l'incident d'une ancienne archive n'est donc pas reproduit dans cette base. La nouvelle archive matérialise aussi les modes des répertoires et les teste à l'extraction.
- Tous les XML de configuration et layout passent les XSD officiels du tag 2.4.8, imports/includes/redefines compris. Un titre ACL volontairement trop long est rejeté : le test ne se limite pas à parser le XML.
- Aucun constructeur n'est changé par V0.3.2. Les racines du graphe DI local s'instancient avec frontières Magento simulées ; la compilation des interceptors/factories réellement générés exige une installation Magento absente ici.
- Le nouveau bundle reconstruit contient exactement la révision livrée. Les dépendances npm gardent leurs versions verrouillées ; seul le numéro de package et la déclaration du gestionnaire sont actualisés. Le graphe de dépendances reste celui fourni.
- Les deux fuites de périmètre de clés et le retri d'export ont des cas avant/après consignés ; seuls Catalog::entries et l'ordre des résultats sont ajustés. Aucune anomalie native reproductible n'a motivé de changement du moteur.
- Aucun patch DB nouveau. Les formats de jobs, snapshots, overrides et historique sont conservés. Ne pas réutiliser un ancien aperçu export/import pendant un déploiement ; terminer les jobs et préparer un nouvel aperçu.
- La fixture multistore/MSI n'est pas jointe : sa correction ne peut pas être produite à partir de fichiers absents. Un contrôle des sales channels est fourni à exécuter manuellement, sans écriture SQL implicite.

## Limites et vérifications restantes

Pas d'environnement Magento/MySQL/Docker compatible accessible. Pas de `setup:di:compile`, migration MySQL, vraie résolution native, session/CSRF/CSP, URL statique Magento ou checkout exécutés. PHP testé : 8.3.6 ; la plage PHP historique déclarée dans Composer n'est pas une certification de toutes ces versions pour Magento 2.4.8. Aucune nouvelle certification de performance sur catalogue réel n'est revendiquée.

La consultation directe conserve le premier scan complet par contexte et son cache privé d'une heure, les limites de temps et l'annulation existantes ; elle n'est pas devenue une lecture SQL paginée. Le chargement des lignes et le tri restent en mémoire. Les signatures de fraîcheur mtime/taille existantes ne détectent pas toutes les modifications possibles (taille/date identiques, nouvelles sources ou DB native). Ces mécanismes ne sont pas réécrits dans cette stabilisation.

Les documents historiques docs/v031 sont conservés pour traçabilité. Utiliser uniquement les rapports docs/v032 pour évaluer cette livraison.
