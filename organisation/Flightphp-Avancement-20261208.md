# Suivi d'avancement du binôme : niveau 2 

> Fichier à remplir au fil du projet et à rendre au format Markdown.
> Garder la structure telle quelle : remplacer uniquement les champs `…` et cocher les cases `[x]`.
> L'usage de l'IA est autorisé. Chaque usage se déclare dans la section « Usage de l'IA » et chaque code généré doit être compris, testé et expliqué par les deux membres.

## Identité du binôme

| Champ | Valeur |
|---|---|
| Membre 1 (user git) | … |
| ETU 1 (numéro étudiant du membre 1) | … |
| Membre 2 (user git) | … |
| ETU 2 (numéro étudiant du membre 2) | … |
| Contexte choisi (gargote, papeterie, autre) | … |
| Nom du projet | … |
| Adresse du dépôt Git | … |

**Légende des statuts :** `À faire` · `En cours` · `Terminé` · `Bloqué`

---

## Prérequis : niveau 1 validé

- [ ] Inscription, connexion et déconnexion fonctionnent (mot de passe haché)
- [ ] Les rôles et la protection des routes fonctionnent
- [ ] Les clients : liste, détail, création, modification et suppression avec confirmation
- [ ] La base SQLite se recrée à partir de `schema.sql` et `seed.sql`
- [ ] Le `README` permet de lancer le projet

**Points du niveau 1 encore fragiles à corriger avant de continuer :** …

---

## Vue d'ensemble

| # | Étape | Statut | Date de fin |
|---|---|---|---|
| 1 | Produits et catégories | À faire | … |
| 2 | Commandes et lignes de commande | À faire | … |
| 3 | Tri, recherche et filtres | À faire | … |
| 4 | Formulaires complets | À faire | … |
| 5 | Suppression logique et suppression définitive | À faire | … |
| 6 | Tableau de bord | À faire | … |
| 7 | Profil et paramètres | À faire | … |
| 8 | Navigation et retours à l'utilisateur | À faire | … |
| 9 | Design finalisé | À faire | … |
| 10 | Jalon final et démonstration | À faire | … |

---

## Étape 1 : Produits et catégories

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `Category` et `Product` ajoutées au schéma | [ ] | … | … |
| Liste des produits avec leur catégorie | [ ] | … | … |
| Détail d'un produit | [ ] | … | … |
| Création et modification d'un produit (prix, stock, catégorie) | [ ] | … | … |
| Droits : lecture pour l'utilisateur, écriture pour le gestionnaire | [ ] | … | … |

**Choix de modélisation justifiés (clés étrangères, contraintes sur le prix et le stock) :**

…

---

## Étape 2 : Commandes et lignes de commande

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tables `Order` et `OrderLine` ajoutées au schéma | [x] | 2026-12-08 | ETU004241 |
| Création d'une commande avec plusieurs lignes | [x] | 2026-12-08 | ETU004241 |
| Prix unitaire copié dans la ligne (`unit_price`) | [x] | 2026-12-08 | ETU004241 |
| Total de la commande recalculé à chaque modification des lignes | [x] | 2026-12-08 | ETU004241 |
| Statuts (en attente, confirmée, terminée, annulée) modifiables depuis la fiche | [x] | 2026-12-09 | ETU004241 |
| Liste et détail d'une commande avec le client et les lignes | [x] | 2026-12-09 | ETU004241 |
| Un utilisateur ne modifie que ses propres commandes | [x] | 2026-12-09 | ETU004241 |
| Annulation d'une commande par le gestionnaire | [x] | 2026-12-09 | ETU004241 |

**Explication en 3 lignes : comment le total d'une commande est calculé et pourquoi le prix unitaire est copié :**

Via la fonction `calculateTotal()`. Le total d'une commande est calculé en additionnant le prix unitaire de chaque ligne multiplié par la quantité. Le prix unitaire est copié dans la ligne pour garantir que le total reste constant même si le prix du produit change dans le futur.

**Test réalisé pour vérifier la règle des droits (exemple : un utilisateur ouvre la commande d'un autre) et résultat :**

…

---

## Étape 3 : Tri, recherche et filtres

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Tri par colonne sur l'ensemble des données (côté serveur) | [x] | 2026-12-10 | ETU004241 |
| Recherche textuelle avec délai de déclenchement | [x] | 2026-12-11 | ETU004241 |
| Filtres (statut, date, catégorie) | [x ] | 2026-12-11 | ETU004241 |
| Paramètres de tri, de recherche et de filtre conservés dans l'adresse | [ x] | 2026-12-11 | ETU004241 |
| Message clair quand aucun résultat ne correspond | [x] | 2026-12-11 | ETU004241 |

**Explication en 3 lignes : chemin d'un filtre depuis la page jusqu'à la requête SQL :**

La page affiche la liste des initialement . 
Le controlleur recois les data de filtre ,
il apelle le service de l objet conserne,
cette service appele le listService aui permet de generaliser les requelle liste avec fitlre rechereche .
Le ListService cree le requete vers la base de donne en fonction des data recus.

**Test avec un grand nombre de lignes (nombre utilisé, temps constaté) :** …

---

## Étape 4 : Formulaires complets

- [ ] Message d'erreur affiché près du champ concerné
- [ ] Saisie conservée après une erreur
- [ ] Protection contre le double envoi (bouton désactivé ou jeton)
- [ ] Validation côté serveur au moins aussi stricte que côté client
- [ ] Règles de validation de chaque formulaire listées dans le tableau ci-dessous

| Formulaire | Règles de validation | Message d'erreur affiché |
|---|---|---|
| … | … | … |

---

## Étape 5 : Suppression logique et suppression définitive

- [x] Champ `deleted_at` présent sur les entités concernées
- [x] La suppression normale remplit `deleted_at` au lieu d'effacer la ligne
- [x] Les listes et les recherches ignorent les lignes supprimées
- [x] Suppression définitive réservée à l'administrateur
- [x] Règle appliquée aux données liées (blocage, cascade ou autre) documentée

**Règle choisie pour les données liées et justification :**

*(Appliqué à l'entité `customer` — colonne `delete_at`)*
- **Suppression logique (normale, `POST /customers/{id}/delete`) :** autorisée même si le client possède des commandes (`sales_order`). La ligne reste en base avec `delete_at = datetime('now')` : le client disparaît des listes actives, recherches et sélections de nouvelles commandes, tout en préservant l'intégrité des commandes existantes (`INNER JOIN customer` et clé étrangère `sales_order.customer_id`).
- **Suppression définitive (`POST /customers/{id}/force-delete`, réservée au rôle `ADMIN`) :** **blocage** si le client est lié à au moins une commande (`sales_order.customer_id` en `ON DELETE RESTRICT` + vérification explicite `Customer::hasOrders()`), avec affichage d'un message explicite sans trace technique. En l'absence de commande liée, la ligne est physiquement supprimée (`DELETE FROM customer`). Une suppression en cascade détruirait l'historique des ventes et fausserait le chiffre d'affaires.

---

## Étape 6 : Tableau de bord

| Fonction | Fait | Date | Réalisé par (ETU 1, ETU 2 ou les deux) |
|---|---|---|---|
| Commandes du jour | [ ] | … | … |
| Chiffre d'affaires | [ ] | … | … |
| Commandes en attente | [ ] | … | … |
| Choix de la période | [ ] | … | … |
| Graphique d'évolution adapté à la donnée | [ ] | … | … |
| Totaux identiques à ceux des listes | [ ] | … | … |

**Type de graphique choisi et justification :** …

**Requête SQL principale du tableau de bord (à coller) :**

```sql
…
```

---

## Étape 7 : Profil et paramètres

- [ ] Modification du nom et de l'e-mail
- [ ] Changement de mot de passe avec saisie de l'ancien
- [ ] Aucun champ « rôle » accepté dans une requête de profil
- [ ] Test réalisé pour vérifier que le rôle ne peut pas être modifié depuis le profil

**Résultat du test :** …

---

## Étape 8 : Navigation et retours à l'utilisateur

- [ ] Fil d'Ariane sur les écrans de détail et de formulaire
- [ ] Retour arrière et rafraîchissement sans perte de contexte
- [ ] Message de succès et d'erreur après chaque action
- [ ] Indicateur de chargement ou retour visuel après une action
- [ ] État « liste vide » avec consigne
- [ ] Aucune trace technique affichée à l'utilisateur
- [ ] Messages accompagnés d'un texte ou d'une icône, pas seulement de la couleur

**Écrans testés avec le bouton « retour » du navigateur et le rafraîchissement :** …

---

## Étape 9 : Design finalisé

- [ ] Charte d'une page (logo, couleur principale, couleur d'accent, ton des messages)
- [ ] Composants cohérents (trois niveaux de boutons au maximum, champs et tableaux homogènes)
- [ ] Contraste du texte vérifié avec un outil (valeur mesurée : …)
- [ ] Affichage correct sur téléphone
- [ ] Parcours « prendre une commande » testé auprès d'au moins une personne extérieure au binôme

**Remarques de la personne qui a testé et corrections apportées :**

…

---

## Étape 10 : Jalon final et démonstration

- [ ] Dépôt Git propre, avec un historique de commits lisible
- [ ] `README` à jour (installation, lancement, comptes de démonstration)
- [ ] `schema.sql` et `seed.sql` à jour
- [ ] Maquettes et charte ajoutées au dépôt
- [ ] Note de recherche complète, sources incluses

**Scénario de démonstration réalisé sans erreur :**

- [ ] S'inscrire, puis se connecter
- [ ] Créer un client avec une erreur volontaire dans le formulaire, puis la corriger
- [ ] Créer une commande de deux lignes pour ce client
- [ ] Filtrer et trier la liste des commandes, puis ouvrir le détail de l'une d'elles
- [ ] Tenter une action interdite avec un compte utilisateur et obtenir un refus clair
- [ ] Supprimer un élément avec confirmation et vérifier le comportement des données liées
- [ ] Consulter le tableau de bord et vérifier la cohérence des totaux avec les listes
- [ ] Changer son mot de passe en saisissant l'ancien

**Adresse du dernier commit : …**

---

## Usage de l'IA

Une ligne par usage significatif (génération de code, correction d'erreur, explication, idée de conception).

| Étape | Outil utilisé | Demande faite (résumée) | Vérification effectuée | Modifications apportées au résultat |
|---|---|---|---|---|
| … | … | … | … | … |

**Un exemple où la réponse de l'IA était fausse ou inadaptée, et la façon de le repérer :**

…

**Une notion comprise grâce à l'IA et expliquée ici avec les mots du binôme :**

…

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
| Membre 1 (ETU 1) | … |
| Membre 2 (ETU 2) | … |

---

## Bilan du binôme

**Points réussis :** …

**Difficultés principales du projet :** …

**Notions apprises sur les fondamentaux du web (routes, données envoyées, accès à la base) :** …

**Points à reprendre avec l'enseignant :** …
