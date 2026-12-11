# Contexte & Architecture — Projet Magazineko

Ce document synthétise l'architecture technique, les règles de développement, les flux métier et les points d'attention critiques du projet **Magazineko**, basé sur **FlightPHP** (micro-framework PHP), **Dice** (Injection de Dépendances), **Twig** (moteur de templates) et **Runway** (CLI).

---

## 1. Stack Technique & Bibliothèques Principales

* **Framework Web :** FlightPHP (`flight\Engine`)
* **Conteneur DI (Injection de Dépendances) :** Dice (`Dice\Dice`)
* **Base de données :** SQLite (par défaut) ou MySQL via `flight\database\SimplePdo` (extension de PDO) et `flight\ActiveRecord`
* **Moteur de Templates :** Twig (`Twig\Environment`) avec auto-échappement activé
* **Sessions & Flash :** `flight\Session` encapsulé par `App\Service\Flash`
* **CLI & Migrations :** Flight Runway (`flight\commands\AbstractBaseCommand`)
* **Débogage & Logs :** Tracy (`Tracy\Debugger`) en mode développement/production dans `app/log`

---

## 2. Architecture et Structure des Dossiers (`app/`)

| Dossier / Fichier | Namespace | Rôle et Responsabilités |
| :--- | :--- | :--- |
| `app/config/` | — | Configuration, démarrage (`bootstrap.php`), routage (`routes.php`), et câblage DI (`services.php`). |
| `app/commands/` | `App\Command` | Commandes CLI découvertes par Runway (ex. `MigrateCommand.php` → `php runway migrate`). |
| `app/Controller/` | `App\Controller` | Contrôleurs HTTP web (rendu Twig, redirections, gestion CSRF/Flash). |
| `app/Controller/Api/`| `App\Controller\Api` | Contrôleurs API JSON (recherche, tri et pagination dynamiques pour les listes). |
| `app/Middleware/` | `App\Middleware` | Filtres transversaux HTTP (`SecurityHeadersMiddleware`, `AuthMiddleware`, `RoleMiddleware`). |
| `app/Model/` | `App\Model` | Entités base de données (mixte : `ActiveRecord` pour les commandes/utilisateurs et `PDO` brut pour catégories/clients/produits). |
| `app/Service/` | `App\Service` | Logique métier, validation (`Validator`), sécurité (`Csrf`), messages (`Flash`), pagination générique (`ListService`). |
| `app/Utils/` | `App\Utils` | Classes utilitaires système (`Config`, `Env`, `DatabaseFactory`) sans dépendance HTTP. |
| `app/views/` | — | Templates Twig (`.twig`). Layout principal de l'application : `layouts/base.twig`. |

---

## 3. Cycle de Vie d'une Requête (Bootstrap & Services)

1. **`public/index.php` → `app/config/bootstrap.php` :**
   * Charge `vendor/autoload.php`.
   * Charge les variables d'environnement via `Env::load('.env')` (les variables système réelles restent prioritaires).
   * Charge `app/config/config.php` (tableau statique de littéraux) et applique `Config::mergeEnv()` selon la liste blanche `Config::ENV_MAP`.
   * Configure l'encodage UTF-8, le fuseau horaire, les options `flight.*` et génère un **nonce CSP unique par requête** (`csp_nonce`).
2. **`app/config/services.php` :**
   * *Note CLI :* Si chargé depuis Runway sans instance `Engine`, le script s'arrête immédiatement (`return;`).
   * Initialise **Tracy**, **SimplePdo**, **Twig** (avec les globales `csp_nonce`, `app_env`, `base_url`) et **Session**.
   * Configure **Dice** : substitue `Engine::class` par l'instance `$app` courante et déclare en `shared => true` les services `Config`, `Environment`, `Session`, `Flash` et `SimplePdo`.
   * Mappe `$app->render()` pour injecter automatiquement `flash_messages`, `flash_errors` et `flash_old` dans chaque vue Twig.
3. **`app/config/routes.php` :**
   * Définit les groupes de routes et attache les middlewares (`SecurityHeadersMiddleware`, `AuthMiddleware`, `RoleMiddleware`).
   * Démarre l'application via `$app->start()`.

---

## 4. Domaines Fonctionnels & Règles Métier

L'application **Magazineko** est un système de gestion commerciale (devise : Ariary `Ar`) articulé autour des modules suivants :

* **Authentification & Rôles (`AuthController`, `AuthService`, `RoleMiddleware`) :**
  * Connexion par nom d'utilisateur ou email (`password_verify`), régénération de l'ID de session à la connexion/déconnexion.
  * Inscription avec attribution automatique du rôle `USER`.
  * Contrôle d'accès par rôles (`USER`, `MANAGER`, `ADMIN`) via `RoleMiddleware`.
* **Catégories (`CategoryController`, `CategoryService`, `Category`) :**
  * CRUD complet. Suppression bloquée si des produits sont rattachés (contrainte de clé étrangère).
* **Clients (`CustomerController`, `CustomerService`, `Customer`) :**
  * CRUD complet avec génération automatique d'un code client séquentiel (`CLI-00001`). Suppression bloquée si lié à une commande.
* **Produits & Stock (`ProductController`, `ProductService`, `Product`) :**
  * CRUD complet, normalisation automatique du `SKU` en majuscules, activation/désactivation (`is_active`).
  * Lors de la création, si `initial_stock > 0`, un mouvement d'entrée (`IN`, motif `'Stock initial'`) est enregistré dans `stock_movement` au sein d'une transaction.
  * Calcul d'alerte de stock (`stock_quantity <= stock_alert_threshold`).
* **Commandes (`OrderController`, `OrderService`, `Order`, `OrderItem`, `OrderStatusHistory`) :**
  * Utilise `flight\ActiveRecord` et les transactions SQL.
  * Numérotation automatique au format `CMD-000001`.
  * **Isolation des données :** Un utilisateur standard (`USER`) ne voit et ne modifie que ses propres commandes (`user_id`). Un `MANAGER` voit toutes les commandes et est le seul habilité à annuler une commande (`POST /orders/@id/cancel`) si elle est `PENDING` ou `CONFIRMED`.
  * **Traçabilité :** Chaque changement de statut est enregistré dans `order_status_history`. Le prix unitaire et le nom du produit sont figés dans `order_item` au moment de l'ajout.
  * **Filtres avancés :** Recherche textuelle, statut, plage de dates (`date_from`, `date_to`) et catégorie de produits.
* **API Listes (`Controller\Api\*`, `ListService`) :**
  * Endpoints JSON (`/api/customers`, `/api/products`, `/api/categories`, `/api/orders`) sécurisés par session (`AuthMiddleware`) permettant le chargement asynchrone (JS modules dans `public/js/`) avec recherche, tri et pagination.

---

## 5. Sécurité & Bonnes Pratiques Critiques

### Règles de Sécurité Strictes
* **Protection CSRF :** Tous les formulaires `POST` doivent inclure `<input type="hidden" name="csrf_token" value="{{ csrf_token }}">` et être vérifiés via `Csrf::verify(...)` (token à usage unique en session).
* **Content Security Policy (CSP) :** `SecurityHeadersMiddleware` applique des en-têtes stricts (`X-Frame-Options`, `X-Content-Type-Options`, `HSTS`, `CSP`). Tout `<script>` ou `<style>` inline dans Twig doit impérativement porter l'attribut `nonce="{{ csp_nonce }}"`.
* **Protection SQL :** `ListService` valide strictement les noms de tables, colonnes et opérateurs via regex/listes blanches (`SORTABLE_COLUMNS`) avant de construire les requêtes préparées.

### Conventions Architecturales (À respecter impérativement)
1. **Pas de `$_ENV` dans le code applicatif :** Toujours injecter `App\Utils\Config`.
2. **Fichier `app/config/config.php` :** Ne doit contenir **que des valeurs littérales** (jamais d'appels à `$_ENV` ou de fonctions), car `php runway config:set` réécrit ce fichier sur le disque.
3. **Injection de Dépendances vs Facade statique :**
   * *Standard cible (ex. `HomeController`, `OrderController`, `Api\*`) :* Injecter `flight\Engine $app`, `SimplePdo $db`, `Session $session` via le constructeur et utiliser `$this->app->render()`, `$this->app->json()`, `$this->app->request()`.
   * *Code existant (ex. `AuthController`, `ProductController`) :* Utilise encore la facade statique `Flight::db()`, `Flight::render()`, `$_POST`. Lors d'une refactorisation ou création de nouveaux contrôleurs, privilégier l'injection de `Engine` et `SimplePdo`.
4. **Dossier `app/commands/` :** Doit rester en minuscules (`commands`) pour la découverte par Runway, tandis que le namespace PHP est `App\Command` (au singulier).
5. **Dossier `app/Utils/` :** Ne jamais créer `app/Config/` pour éviter tout conflit de casse avec `app/config/` sur Windows/macOS.
6. **Migrations SQL :**
   * SQLite (défaut) : `migrations/{YYYYMMDDHHMMSS}_{description}.sql`
   * MySQL : `migrations/{YYYYMMDDHHMMSS}_{description}.mysql.sql`
   * Exécution : `php runway migrate` (suivi via la table `_migrations`).