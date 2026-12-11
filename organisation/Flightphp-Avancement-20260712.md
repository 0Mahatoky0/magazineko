# Suivi d'avancement du binôme

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.

## Identité du binôme

| Champ                                       | Valeur                                   |
| ------------------------------------------- | ---------------------------------------- |
| Membre 1 (nom, prénom)                      | 0Mahatoky0                               |
| ETU 1 (numéro étudiant du membre 1)         | ETU004241                                |
| Membre 2 (nom, prénom)                      | Conquerant2135                           |
| ETU 2 (numéro étudiant du membre 2)         | ETU003951                                |
| Contexte choisi (gargote, papeterie, autre) | Papeterie                                |
| Nom du projet                               | papeteko                                 |
| Adresse du dépôt Git                        | https://github.com/0Mahatoky0/magazineko |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Vue d'ensemble

| #   | Étape                                                | Statut  | Date de fin      |
| --- | ---------------------------------------------------- | ------- | ---------------- |
| 1   | Organisation du binôme                               | Terminé | 2026-12-07 15:00 |
| 2   | Environnement installé                               | Terminé | 2026-12-07 15:30 |
| 3   | Premier « Hello » avec Flight                        | Terminé | 2026-12-07 16:00 |
| 4   | Cahier des charges lu et note de recherche commencée | Terminé | 2026-12-07 16:15 |
| 5   | Modèle de données et base SQLite                     | Terminé | 2026-12-07 23:10 |
| 6   | Première entité de bout en bout (clients)            | À faire | …                |
| 7   | Authentification et rôles                            | Terminé | 2026-12-08 00:57 |
| 8   | Maquettes et retours visuels                         | À faire | …                |
| 9   | Jalon de fin de séance                               | À faire | …                |

---

## Étape 1 : Organisation du binôme

- [x] Contexte et nom du projet choisis
- [x] Dépôt Git partagé créé, les deux membres y ont accès
- [x] `.gitignore` en place (au minimum `vendor/`)
- [x] Règles de travail écrites (branches, messages de commit)

**Répartition du travail pour cette étape :** …

**Difficultés rencontrées :** …

---

## Étape 2 : Environnement

- [x] PHP installé (version : …)
- [x] Composer installé (version : …)
- [x] Extension `pdo_sqlite` présente (vérifiée avec `php -m`)
- [x] Environnement identique ou comparable chez les deux membres

**Difficultés rencontrées et solutions trouvées :** …

---

## Étape 3 : Premier « Hello » avec Flight

- [x] FlightPHP installé
- [x] Une première route répond dans le navigateur
- [x] Choix de départ : ~~minimal~~ / squelette (barrer la mention inutile)
- [x] Le rôle de chaque dossier ou fichier principal est compris

**Explication, en 3 lignes, du chemin parcouru par une requête (navigateur, route, réponse) :**

Une requete arvie

---

## Étape 4 : Cahier des charges et note de recherche

- [x] Cahier des charges lu par les deux membres
- [x] Rôles et droits de chaque rôle définis (tableau ci-dessous)
- [x] Réponses aux pistes de recherche commencées

**Droits par rôle :**

| Action                                                      | Visiteur | Utilisateur | Gestionnaire | Administrateur |
| ----------------------------------------------------------- | -------- | ----------- | ------------ | -------------- |
| Inscription                                                 | x        |             |              |                |
| Connexion                                                   | x        | x           | x            | x              |
| Déconnexion                                                 |          | x           | x            | x              |
| Mot de passe oublié (e-mail)                                | x        | x           | x            | x              |
| Voir la liste des clients                                   |          | x           | x            | x              |
| Voir la fiche d'un client                                   |          | x           | x            | x              |
| Créer / modifier un client                                  |          | x           | x            | x              |
| Supprimer un client                                         |          |             | x            | x              |
| Voir la liste / fiche des produits                          |          | x           | x            | x              |
| Créer / modifier un produit ou une catégorie                |          |             | x            | x              |
| Supprimer un produit ou une catégorie                       |          |             | x            | x              |
| Voir ses propres commandes                                  |          | x           | x            | x              |
| Voir toutes les commandes                                   |          |             | x            | x              |
| Créer une commande                                          |          | x           | x            | x              |
| Modifier ses commandes (tant qu'elles ne sont pas validées) |          | x           | x            | x              |
| Modifier toutes les commandes                               |          |             | x            | x              |
| Supprimer / annuler une commande                            |          |             | x            | x              |
| Tableau de bord                                             |          |             | x            | x              |
| Modifier son profil et son mot de passe                     |          | x           | x            | x              |
| Gérer les comptes (créer, désactiver, réinitialiser)        |          |             |              | x              |
| Attribuer / changer les rôles                               |          |             |              | x              |
| Consulter la corbeille et le journal des actions (niveau 3) |          |             | x            | x              |
| Restaurer / purger la corbeille (niveau 3)                  |          |             |              | x              |
 
**Pistes de recherche traitées :**

| Piste                 | Réponse en 3 à 5 lignes                                                                                                                                                                                                                                                                                                                                                                                                 | Source consultée                                                                                       |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| Authentification      | Ne jamais stocker le mot de passe en clair.On stocke seulement une empreinte produite par un algorithme.Il faut qu'il soit hashe avec un algorithme encore fiable. La différence entre une session et un token est que le token c'est une clé (laisser passer) pour pouvoir accéder a un serveur et la session c'est cela mais avec persistance server side                                                             | [GeeksForGeek](https://www.geeksforgeeks.org/computer-networks/session-vs-token-based-authentication/) |
| Autorisation          | L'authentification c'est vérifier mon identité alors que l’autorisation c'est voir si j'ai les droits pour effectuer une action ou accéder a une ressource. On vérifier les droits dans le backend on essaie de voir avec nos middleware / filtre / guard si la personne a les droits ou bien avec nos propres moyens sur les routes exposées et les pages                                                              | [Fortinet](https://www.fortinet.com/fr/resources/cyberglossary/authentication-vs-authorization)        |
| Navigation            | Une route désigne une page ou bien une ressource . On traite une adresse inexistante en faisant une page 404                                                                                                                                                                                                                                                                                                            |                                                                                                        |
| Liste                 | Le mieux est de faire une pagination dans le client side vu que ça permet de ménager les ressources serveurs mais ici si il y a trop de données il est mieux de le faire au niveau du serveur. On peut trier et filtrer sans tout recharger si on garde les informations chez le client par exemples les informations de filtre et la pagination                                                                        |                                                                                                        |
| Detail                | Le problème N + 1 se base sur les représentations master-détails , on peut faire une requête pour récupérer l’élément principal , mais après on fait N requête pour récupérer les détails ça fait N + 1 query . On fait une erreur 404 pour dire que l’élément n'existe pas                                                                                                                                             | [PlanetScale](https://planetscale.com/blog/what-is-n-1-query-problem-and-how-to-solve-it)              |
| Formulaire            | On valide les données du formulaire dans le backend on ne fais jamais confiance a ce que le client envoie JAMAAAIIIIIISSSS. Pour éviter les doubles envoi on peut désactiver le bouton mais ce n'est pas 100% fiable , on peut utiliser un identifiant unique qu'on génère a la création d'un formulaire on le met en hidden et on vérifie si on a déjà consulte une fois dans le backend , ou bien juste un token csrf | Mr Rojo                                                                                                |
| Suppression           | Les 2 dépendent de l'importance des données pour nous on veut opter pour une suppression définitive si cela n'a pas d'effet sur notre système mais on veut faire une logique si notre système en dépend comme par exemple un dashboard. Si c'est une suppression définitive alors on peut avoir une suppression en cascade, mais si c'est une suppression logique on peut garder les détails pour l'utilisation         |                                                                                                        |
| Tableau de bord       | Les indicateurs sont des KPI et des graphiques. Pour les données continues on veut un graphe , pour voir des données discrètes on peut avoir un diagramme en bâton , pour des infos de difference on peut avoir une pie chart                                                                                                                                                                                           |                                                                                                        |
| Profil et parametres  | Les informations sensibles comme les mot de passe , adresse mail et informations personnelle tel que CIN et tout ca                                                                                                                                                                                                                                                                                                     |                                                                                                        |
| Retour et utilisateur | Il faut des états de : chargement , erreur , idéal , partiel , vide . On peut montrer les erreurs au client avec des popup qui lui disent ce qui ne vas pas sans lui dire des details trop technique                                                                                                                                                                                                                    | [Note](https://note.com/tohfu_tronica/n/n1d1f9e5e3fdd?hl=en)                                           |

---

## Étape 5 : Modèle de données et base SQLite

- [x] Attributs, types, clés et contraintes définis pour chaque entité
- [x] Schéma du modèle dessiné (image ou fichier ajouté au dépôt)
- [x] Fichier `schema.sql` écrit
- [x] Fichier `seed.sql` avec des données de démonstration
- [x] Base SQLite créée à partir des scripts
- [x] Connexion PDO fonctionnelle

**Entités retenues et choix importants (clés, contraintes, suppression logique ou non) :**



**Difficultés rencontrées :** Pas trop

---

## Étape 6 : Première entité de bout en bout (clients)

| Fonction                                            | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
| --------------------------------------------------- | ---- | ---- | -------------------------------------- |
| Liste                                               | [ ]  | …    | …                                      |
| Pagination                                          | [ ]  | …    | …                                      |
| Détail                                              | [ ]  | …    | …                                      |
| Page 404 pour un identifiant inexistant             | [ ]  | …    | …                                      |
| Formulaire de création avec validation côté serveur | [ ]  | …    | …                                      |
| Modification                                        | [ ]  | …    | …                                      |
| Suppression avec confirmation                       | [ ]  | …    | …                                      |

**Choix techniques justifiés (organisation du code, gestion des erreurs, validation) :**

…

---

## Étape 7 : Authentification et rôles

| Fonction                             | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
| ------------------------------------ | ---- | ---- | -------------------------------------- |
| Inscription                          | [ ]  | …    | …                                      |
| Connexion avec mot de passe haché    | [ ]  | …    | …                                      |
| Déconnexion                          | [ ]  | …    | …                                      |
| Protection des pages selon le rôle   | [ ]  | …    | …                                      |
| Contrôle des droits sur chaque route | [ ]  | …    | …                                      |

**Test de sécurité réalisé (exemple : changer l'identifiant dans l'adresse) et résultat :**

…

---

## Étape 8 : Maquettes et retours visuels

- [ ] Croquis ou maquettes des écrans principaux ajoutés au dépôt
- [ ] Messages de succès et d'erreur présents
- [ ] État « liste vide » présent
- [ ] Indicateur de chargement ou retour après une action

**Décisions de design prises (couleurs, polices, composants) :** …

---

## Étape 9 : Jalon de fin de séance

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` expliquant comment installer et lancer le projet
- [ ] Base SQLite créée par script
- [ ] Liste des clients affichée depuis la base

**Adresse du dernier commit : …**

---

## Journal de séance

Une ligne par séance de travail.

| Date | Durée | Réalisé | Reste à faire | Blocages |
|---|---|---|---|---|
| … | … | … | … | … |

---

## Répartition globale du travail

| Membre | Principales contributions |
|---|---|
| Membre 1 | … |
| Membre 2 | … |

---

## Bilan du binôme

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Points à reprendre avec l'enseignant :** …
