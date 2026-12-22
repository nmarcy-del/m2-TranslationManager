# Rapport de tests V0.4.0

Environnement : Magento Open Source 2.4.8, PHP 8.4, MariaDB 11.4, sessions Redis, thème Luma, deux Store Views (en_US, fr_FR), 22/12/2026.

| Contrôle | Résultat |
|---|---|
| `setup:upgrade`, `setup:db:status`, `setup:di:compile` | PASS |
| Services : comparaison directe et indexée, surcharge qui périme la session, job d'indexation, préférences | PASS |
| HTTP admin : 2FA, menu, assets, comparaison, `form_key`, jetons, sauvegardes concurrentes, droits complet / lecture seule / aucun | PASS |
| Navigateur (Chromium) : connexion, comparaison, détail, Échap, préférence gardée après rechargement, console sans erreur | PASS |
| 10 appels `jobs` pendant 2 lectures directes | PASS (6 erreurs 500 avant correction) |
| Ancien et nouveau détail sur 20 clés réelles | PASS, 0 écart |
| `node --test ui/tests/*.mjs` | PASS, 42/42 |
| `php qa/regressions_v040.php` | PASS |

## Temps de la comparaison (CLI, avant optimisation du détail)

| Clés par côté | Page | Détail | Mémoire max | Instantané par côté |
|---|---|---|---|---|
| 1 000 | 0,24 s | 0,23 s | — | — |
| 10 000 | 1,51 s | 1,25 s | 368 Mio | 18 Mio |
| 25 000 | 4,06 s | 2,92 s | 630 Mio | 29 Mio |
| 50 000 | 7,53 s | 6,47 s | 1 092 Mio | 48 Mio |

La Store View réelle testée compte environ 10 000 clés. Les paliers supérieurs répliquent ce catalogue.

## Limites connues

- **Quota temporaire** : 256 Mio partagés par tous les administrateurs, conservés une heure. À 18 Mio par vue, 14 lectures directes ou 7 comparaisons dans l'heure le remplissent ; les suivantes reçoivent un 409.
- Au-delà de 25 000 clés par côté, prévoir plus de 756 Mio de `memory_limit` PHP.

## Non testé

Magento 2.4.5, 2.4.6, 2.4.7 et 2.4.9 ; import et export sur un vrai Magento ; storefront ; CSP en mode bloquant ; sessions en fichiers ou en base ; rollback.
