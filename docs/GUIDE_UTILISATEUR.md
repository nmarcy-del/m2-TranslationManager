# Guide utilisateur

Pour la personne qui corrige, importe ou exporte des textes depuis l'administration Magento. Version 0.4.0. Installation, cron et dépannage serveur : [GUIDE_TECHNIQUE.md](GUIDE_TECHNIQUE.md).

- [L'essentiel](#lessentiel)
- [Choisir la boutique](#choisir-la-boutique)
- [Trouver et modifier un texte](#trouver-et-modifier-un-texte)
- [Comparer deux Store Views](#comparer-deux-store-views)
- [Importer un CSV](#importer-un-csv)
- [Exporter un CSV](#exporter-un-csv)
- [Suivre les tâches](#suivre-les-tâches)
- [Maintenance](#maintenance)
- [Que faire si…](#que-faire-si)
- [Vocabulaire](#vocabulaire)

## L'essentiel

L'écran s'ouvre par **Contenu > Del001 > Translation Manager**. Il liste les textes trouvés dans Magento, ses modules et ses thèmes, avec leur traduction dans une Store View.

Pour changer un texte :

1. Choisir la Store View en haut de l'écran.
2. Chercher le texte dans l'onglet **Traductions** et cliquer dessus.
3. Écrire la nouvelle traduction, puis **Enregistrer**.

La traduction ainsi enregistrée s'appelle une **surcharge**. Elle passe avant toutes les autres et ne modifie aucun fichier. **Retirer la surcharge** rend la traduction d'origine.

> **Une surcharge vaut pour une Store View, avec sa langue et son thème.** Si la Store View change de thème ou de langue, ses surcharges restent enregistrées mais ne s'appliquent plus. Avant un tel changement, voir [Changer de thème ou de langue](#changer-de-thème-ou-de-langue).

## Choisir la boutique

![Onglet Traductions](images/traductions.jpg)

| Champ | Rôle |
|---|---|
| Website, Store View | La boutique consultée et modifiée |
| Relire les fichiers | Refait la lecture, par exemple après une mise à jour d'un module |
| Créer un index / Actualiser l'index | Prépare une copie plus rapide à ouvrir ; le travail se suit dans **Historique des tâches** |

La source est choisie toute seule, et l'écran l'indique : « Lu dans l'index du… » ou « Lu dans les fichiers ». L'index sert seulement s'il est à jour, sinon les fichiers sont lus directement. Il est utile sur un gros catalogue ou quand la lecture est trop longue.

L'index ne voit pas deux changements : un nouveau texte ajouté dans le code d'un module sans traduction, et une traduction modifiée dans la base de Magento (traduction en ligne). Dans ces deux cas, cliquer sur **Relire les fichiers**.

Changer de boutique vide la sélection, les filtres et les aperçus en cours.

**Options avancées** permet aussi de :

- passer de la **Boutique** à l'**Administration** (les textes de l'interface d'administration) ;
- voir toutes les Store Views du Website ensemble. Cette vue montre seulement les sources communes, **sans les surcharges**, et lit toujours les fichiers ; un bandeau le rappelle. Pour modifier un texte dans ce mode, choisir d'abord une Store View de référence ;
- limiter la liste et les exports à un module, ou calculer les priorités pour le contrôleur d'un module. Un bandeau le rappelle tant que la limite est active ; **Tout afficher** la retire.

## Trouver et modifier un texte

### Chercher

La recherche porte sur le texte original et sur la traduction. Quatre boutons couvrent les cas courants : **Tous les textes**, **Sans traduction**, **Surchargés**, **En conflit**. **Filtres** ajoute l'état, le type, l'origine, le module, le chemin de fichier, le thème et le pack linguistique.

| État | Signification |
|---|---|
| Sans traduction | Le texte est utilisé, mais aucune traduction n'a été trouvée |
| Traduction identique | La traduction est la même que le texte original. Normal pour une boutique en anglais |
| Traduite | Une traduction différente existe |
| Valeur vide explicite | La traduction est volontairement vide : rien ne s'affiche |
| Surchargée | Une surcharge du module s'applique |

**En conflit** signale que plusieurs sources donnent des traductions différentes. Ce n'est pas une erreur : Magento en retient une, visible dans **Sources et priorité**.

Le **type** indique où le texte sert : pages générées par le serveur (PHP), code exécuté dans le navigateur (JS), ou les deux.

### Modifier

![Volet de modification](images/modifier.jpg)

- **Enregistrer** applique la traduction à cette Store View et vide le cache de page de Magento. Les autres Store Views ne changent pas.
- **Abandonner le brouillon** rétablit le texte affiché à l'ouverture.
- **Retirer la surcharge** revient à la traduction d'origine.
- **Valeur par Store View** montre la traduction dans chaque Store View chargée.
- **Sources et priorité** liste les fichiers où le texte a été trouvé et indique celui qui gagne.
- **Historique** montre les 200 derniers changements du texte. **Restaurer cette valeur** remet l'une d'elles ; ce retour est lui aussi noté dans l'historique.

À respecter en écrivant :

- Garder les repères comme `%1`, `%2` ou `%name` : Magento les remplace par une valeur (un prix, un nom).
- Garder les balises HTML présentes dans l'original et ne pas en ajouter. Certains messages de formulaire les interprètent.
- Éviter les emojis : selon la configuration de la base, ils sont refusés avec un message.

Enregistrer un champ vide n'est pas la même chose que retirer la surcharge : un champ vide n'affiche **rien** en boutique.

### Vérifier en boutique

Recharger la page. Si l'ancien texte reste affiché, voir [Que faire si…](#que-faire-si).

## Comparer deux Store Views

![Comparaison de deux Store Views](images/comparer.jpg)

Ouvrir par le lien **Comparer deux Store Views**, à droite des onglets. Rien n'est modifié ici. Choisir A et B, puis **Comparer**. **Inverser A et B** échange les deux côtés.

| Montrer les textes qui diffèrent par | Signification |
|---|---|
| Valeur | Le texte affiché n'est pas le même. Seuls les textes présents des deux côtés comptent |
| Présence | Le texte n'existe que d'un côté |
| Définition | Les traductions disponibles diffèrent, même si le résultat affiché est le même |
| Provenance | Les traductions ne viennent pas des mêmes fichiers |

Entre deux langues différentes, presque tout diffère par la valeur : c'est attendu. La comparaison sert surtout entre deux Store Views de même langue, ou à trouver ce qui manque avec **Présence**.

**Pourquoi cette traduction ?** détaille un texte des deux côtés. Dans **Filtres, tri et affichage**, **Enregistrer mon affichage** garde vos réglages pour votre compte.

## Importer un CSV

Onglet **CSV**, puis **Importer**.

![Choix du fichier à importer](images/importer.jpg)

### Préparer le fichier

UTF-8, séparateur virgule, point-virgule ou tabulation (reconnu tout seul), 10 Mio et 10 000 lignes au plus. Une colonne pour le texte original, puis une par langue :

```csv
key,en_US
Add to Cart,Add to basket
Proceed to Checkout,Checkout now
```

- La première ligne est reconnue comme en-tête seulement si la première colonne s'appelle `key` ou `phrase` et la deuxième `translation`, `value` ou un code de langue comme `fr_FR`. Sinon elle est lue comme une traduction : la décocher à l'étape **Vérification**.
- Le texte original doit être recopié exactement, majuscules et ponctuation comprises. Un texte inconnu est accepté, mais ne sert à rien si Magento ne l'utilise pas.
- Le plus sûr est de partir d'un export et de n'y garder que les lignes à changer.

### Les quatre étapes

1. **Fichier** : choisir le CSV. Rien n'est encore enregistré.
2. **Colonnes** : vérifier la Store View de destination, la colonne du texte original et la langue de chaque colonne. Choisir le sort des cellules vides :
   - *Ignorer* (recommandé) : rien ne change ;
   - *Enregistrer une traduction vide* : le texte disparaît de la boutique ;
   - *Supprimer la surcharge existante* : retour à la traduction d'origine.
3. **Vérification** : comparer les colonnes **Actuelle** et **Proposée**. Décocher ce qui ne doit pas être importé.
4. **Rapport** : suivre l'import et télécharger son rapport.

| Décision | Effet |
|---|---|
| Ajout, Mise à jour | La surcharge sera créée ou remplacée |
| Suppression explicite | La surcharge sera retirée |
| Inchangée, Vide ignoré, Exclue | Rien ne sera fait |
| Invalide, Doublon, En conflit | Bloque l'import : corriger le fichier ou décocher la ligne |

L'import se fait en une seule fois : tout passe ou rien ne passe. Si quelqu'un a modifié une surcharge entre la vérification et l'import, celui-ci est refusé et il faut refaire la vérification. Un import démarré ne s'annule pas.

**Pour pouvoir revenir en arrière**, exporter les textes concernés avant un gros import. L'historique permet aussi de restaurer, mais texte par texte.

## Exporter un CSV

Onglet **CSV**, puis **Exporter**.

![Aperçu avant export](images/exporter.jpg)

1. **Textes** : tous, votre sélection, ou les résultats filtrés de l'onglet Traductions (toutes les pages).
2. **Colonnes** : de 1 à 12, une par Store View, dans l'ordre voulu.
3. **Format** : voir le tableau.
4. **Aperçu et génération** : contrôler l'échantillon, puis générer. Le fichier se télécharge dans **Historique des tâches**.

| Format | Pour quoi faire | Contenu |
|---|---|---|
| Tableau multilingue | Relire ou faire traduire plusieurs langues dans un tableur | `key`, puis une colonne par Store View. Une traduction absente reste vide |
| CSV standard Magento | Alimenter un pack linguistique ou un thème | Une seule langue, deux colonnes, sans en-tête |
| CSV enrichi | Contrôler ou archiver | Une seule langue, avec Store View, thème, état et provenance |

Dans le tableau multilingue, **Protéger les cellules pour Excel ou LibreOffice** ajoute une apostrophe devant les cellules que le tableur prendrait pour une formule. Elle est retirée automatiquement à la réimportation.

### Faire traduire puis réimporter

1. Filtrer **Sans traduction**, puis exporter **les résultats filtrés** en tableau multilingue avec la seule Store View à traduire.
2. Faire remplir la colonne vide, en gardant le format CSV UTF-8.
3. Importer dans la même Store View. Si l'en-tête est de la forme `fr_FR@code`, choisir la langue à la main à l'étape **Colonnes**.

Plusieurs Store Views ne s'importent pas en une fois : faire un import par Store View. Au-delà de 10 000 lignes, découper le fichier.

### Changer de thème ou de langue

Les surcharges ne suivent pas une Store View qui change de thème ou de langue. Pour les reprendre après un changement de thème :

1. **Avant**, filtrer **Surchargés** et exporter les résultats en tableau multilingue.
2. Changer le thème.
3. Importer le fichier dans la même Store View, puis vérifier la boutique.

## Suivre les tâches

L'onglet **Historique des tâches** montre vos 30 dernières tâches : indexations, imports et exports. Celles des autres comptes n'y figurent pas.

| État | Signification |
|---|---|
| Prévisualisation | Aperçu d'import pas encore confirmé |
| En attente | Sera traité par la tâche planifiée de Magento, normalement en une minute environ |
| En cours | Traitement en cours |
| Terminé | Le fichier ou le rapport peut être téléchargé |
| Échec | Le message en donne la raison ; corriger, puis recommencer |
| Annulation demandée, Annulé | L'arrêt se fait au prochain point sûr |

Les tâches terminées et leurs fichiers sont **supprimés après 7 jours** : télécharger ce qui doit être gardé.

## Maintenance

Lien à droite des onglets, réservé aux comptes qui en ont le droit. On peut y supprimer l'index d'une Store View ou tous les index, les lectures directes gardées en mémoire et les fichiers temporaires expirés. Chaque action montre d'abord ce qui sera supprimé, puis demande de recopier une phrase.

Ces actions ne touchent jamais aux surcharges, à l'historique, aux fichiers CSV ni aux caches de Magento. Elles sont refusées tant qu'une opération est en attente, en cours ou à l'état Prévisualisation.

## Que faire si…

| Situation | Que faire |
|---|---|
| La boutique affiche encore l'ancien texte | Vérifier la Store View modifiée, recharger la page, puis essayer en navigation privée. Vérifier dans **Sources et priorité** qu'il s'agit du bon texte : un même mot peut exister sous plusieurs formes |
| Un texte visible en boutique est introuvable | Il vient peut-être d'une page CMS, d'un bloc, d'un produit ou d'une configuration : ces contenus se modifient dans leur propre écran. Un texte assemblé par le code n'est pas listé non plus |
| Un onglet ou le bouton Modifier manque | Le compte n'a pas le droit correspondant. Demander à un administrateur |
| « Translation changed concurrently » | Quelqu'un a modifié ce texte entre-temps. Copier votre brouillon, recharger, puis recommencer |
| « Une opération Translation Manager est en cours » | Attendre la fin de l'opération, puis réessayer |
| Une opération reste **En attente** | La tâche planifiée de Magento ne tourne pas. Prévenir l'équipe technique |
| « Index obsolète » | Les fichiers ont changé pendant le travail : **Relire les fichiers**, puis recommencer |
| « Lecture directe interrompue » | **Créer un index** : il sera utilisé dès qu'il est prêt |
| « Data changed since dry-run » | Une surcharge a changé depuis la vérification : la refaire |
| « Translations changed since preview » | Refaire l'aperçu de l'export |
| « Invalid locale column mapping » | Choisir la langue de la colonne à l'étape **Colonnes** |
| « Workspace expired » | L'aperçu a plus d'une heure. Relire les fichiers |
| « TEMPORARY_STORAGE_FULL » ou message sur l'espace temporaire | Attendre l'expiration (une heure), ou demander un nettoyage dans **Maintenance** |
| « Failed to fetch » | La connexion au serveur a été coupée. Cliquer sur **Relire les fichiers** |

## Vocabulaire

| Terme | Sens |
|---|---|
| Texte original | Le texte écrit dans le code, le plus souvent en anglais. Il sert de clé |
| Traduction d'origine | Celle fournie par Magento, un module, un pack ou un thème |
| Surcharge | Traduction enregistrée avec ce module ; elle passe avant les autres |
| Store View | Une version de la boutique, avec sa langue et son thème |
| Index | Copie enregistrée de la liste des textes, plus rapide à ouvrir |
