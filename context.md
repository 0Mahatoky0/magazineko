# Contexte IA — Magazineko

- Application de gestion de papeterie : PHP 8.2+, FlightPHP, Twig, SQLite.
- Démarrage local : `php -S localhost:8000 -t public/`. Voir `README.md`.
- Lire `AGENTS.md` avant le code; les règles locales `app/*/AGENTS.md` et `SECURITY.md` priment pour leur périmètre.
- Structure : `app/Controller`, `app/Service`, `app/Model`, `app/views`, routes dans `app/config/routes.php`; tests PHPUnit dans `tests/Unit`.
- Modèles ActiveRecord; `SimplePdo` pour SQL/migrations. Namespace applicatif `App\…`.
- Utiliser l’injection `flight\Engine`, `$app->request()`, les formulaires CSRF et Twig auto-échappé. Pas de `Flight::` ni de superglobales dans le code applicatif.

## Authentification et profil

- `user` contient `first_name`, `last_name`, `username`, `email`, `password_hash`, `role_id`, `is_active`.
- `AuthService` attribue le rôle `USER` à l’inscription et vérifie les mots de passe avec `password_verify`; session : `user_id`, `username`, `role_id`.
- Aucun contrôleur/service/vue de profil ni historique de mots de passe n’existe encore.
- Fonctionnalité prévue (`temp_prompt.md`) : modifier prénom/nom et email; changer le mot de passe avec vérification de l’ancien et confirmation du nouveau.
- L’identifiant ciblé vient exclusivement de la session. N’accepter ni formulaire ni mise à jour du rôle; valider l’unicité et le format de l’email côté serveur.
- Hasher le nouveau mot de passe avec `password_hash`. Ne jamais stocker de mot de passe en clair; si l’historique demandé est ajouté, n’y stocker que des hashes et créer une migration.
- Suivre les conventions existantes avant d’ajouter un Repository; les formulaires Twig ont l’extension `.twig`.
- Après tout changement PHP : ajouter des tests ciblés, puis lancer `composer test` et `composer analyse`.
