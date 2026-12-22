# Lot B — UX / recherche / statuts — 1 novembre 2026

Paquet cumulatif incluant A. Parcours principal : Website → Store View concrète par défaut → lecture directe. Locale et thème affichés en lecture seule, zone/parents/contrôleur/comparaison dans les détails avancés. Aucun panneau de bienvenue massif ; grille plus compacte, clés et valeurs HTML échappées limitées à trois lignes en grille, détail complet au clic.

Deux modes explicites. Le serveur fournit read_mode ; il peut aussi signaler mixed uniquement pour des locales forcées lues directement en complément d'index. Les états de préparation sont ambre, la consultation directe est neutre, le succès d'index est vert, les erreurs rouges. Le retour au direct ne supprime pas l'index.

Filtres visibles, raccourcis non traduites/surcharges, puces, total filtré/global, recherche insensible à la casse sur clé/valeur, filtres de provenance/module/thème/chemin et mêmes prédicats pour l'export. Source principale lisible (nom du thème/module/DB), association des thèmes vendor par le registre Magento plutôt que par une supposition de chemin.

Vérifications : 11 scénarios Chromium du vrai bundle sur API simulée, build TypeScript/Vite, 9 nouveaux contrôles HTTP avec stubs, et suite cumulative de services 92 contrôles. Les 17/17 Magento V0.3.0 sont des résultats externes communiqués, non réexécutés ici. Captures dans screenshots ; jamais présentées comme une session Magento réelle.

Migration des index par module : lire INDEX_MIGRATION.md. Ce ZIP reste sans tests ni QA déployés. C consolidera les contrôles de maintenance, les régressions multilingues, le packaging et la procédure finale.
