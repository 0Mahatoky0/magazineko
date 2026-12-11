#!/usr/bin/env bash
# =============================================================
# setup_profil.sh — Magazineko : fonctionnalité "Profil"
#
# Génère :
#   app/Controller/ProfilController.php
#   app/Service/ProfilService.php
#   app/Repository/ProfilRepository.php
#   app/views/profils/{index,edit,edit-password}.twig
#   tests/Unit/ProfilServiceTest.php
# et ajoute les routes /profil* à app/config/routes.php.
#
# Usage :
#   ./setup_profil.sh [racine_du_projet]      (défaut : dossier courant)
#   FORCE=1 ./setup_profil.sh                 (écrase, avec sauvegarde .bak)
#
# Prérequis : la table password_history existe déjà (créée à la main).
# =============================================================
set -euo pipefail

ROOT="${1:-.}"
FORCE="${FORCE:-0}"
ROUTES="$ROOT/app/config/routes.php"

if [[ ! -f "$ROUTES" ]]; then
    echo "Erreur : $ROUTES introuvable. Lance le script depuis la racine du projet" >&2
    echo "ou passe-la en argument : ./setup_profil.sh /chemin/projet" >&2
    exit 1
fi

# write_file <chemin relatif> : lit le contenu sur stdin
write_file() {
    local rel="$1"
    local path="$ROOT/$rel"
    mkdir -p "$(dirname "$path")"
    if [[ -e "$path" ]]; then
        if [[ "$FORCE" != "1" ]]; then
            echo "  [ignoré]  $rel (existe déjà, FORCE=1 pour écraser)"
            cat > /dev/null
            return
        fi
        cp "$path" "$path.bak"
        echo "  [écrasé]  $rel (sauvegarde : $rel.bak)"
    else
        echo "  [créé]    $rel"
    fi
    cat > "$path"
}

echo "== Repository =="
write_file "app/Repository/ProfilRepository.php" <<'PHP'
<?php

namespace App\Repository;

use PDO;
use Throwable;

class ProfilRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Informations du profil (sans le hash du mot de passe).
     */
    public function findById(int $userId): ?array
    {
        $query = $this->db->prepare(
            'SELECT id, username, email, first_name, last_name, role_id, created_at, updated_at
             FROM user
             WHERE id = :id'
        );
        $query->execute(['id' => $userId]);

        $user = $query->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    public function findPasswordHash(int $userId): ?string
    {
        $query = $this->db->prepare(
            'SELECT password_hash FROM user WHERE id = :id'
        );
        $query->execute(['id' => $userId]);

        $hash = $query->fetchColumn();

        return $hash === false ? null : (string) $hash;
    }

    public function emailExistsForOtherUser(string $email, int $userId): bool
    {
        $query = $this->db->prepare(
            'SELECT 1 FROM user WHERE email = :email AND id != :id LIMIT 1'
        );
        $query->execute(['email' => $email, 'id' => $userId]);

        return $query->fetchColumn() !== false;
    }

    /**
     * Met à jour UNIQUEMENT first_name, last_name et email.
     * Le rôle (et tout autre champ) n'est jamais touché ici.
     */
    public function updateProfil(int $userId, array $data): bool
    {
        $query = $this->db->prepare(
            'UPDATE user SET
                first_name = :first_name,
                last_name = :last_name,
                email = :email,
                updated_at = datetime(\'now\')
            WHERE id = :id'
        );

        return $query->execute([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $data['email'],
            'id' => $userId,
        ]);
    }

    public function changePassword(int $userId, string $newPasswordHash): bool
    {
        $query = $this->db->prepare(
            'UPDATE user SET
                password_hash = :password_hash,
                updated_at = datetime(\'now\')
            WHERE id = :id'
        );

        return $query->execute([
            'password_hash' => $newPasswordHash,
            'id' => $userId,
        ]);
    }

    /**
     * Enregistre un ANCIEN hash dans password_history (jamais de clair).
     */
    public function saveInHistoryPassword(int $userId, string $oldPasswordHash): bool
    {
        $query = $this->db->prepare(
            'INSERT INTO password_history (user_id, password_hash)
             VALUES (:user_id, :password_hash)'
        );

        return $query->execute([
            'user_id' => $userId,
            'password_hash' => $oldPasswordHash,
        ]);
    }

    /**
     * Exécute $callback dans une transaction (tout ou rien).
     */
    public function transaction(callable $callback): void
    {
        $this->db->beginTransaction();

        try {
            $callback();
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
PHP

echo "== Service =="
write_file "app/Service/ProfilService.php" <<'PHP'
<?php

namespace App\Service;

use App\Repository\ProfilRepository;

class ProfilService
{
    private const PASSWORD_MIN_LENGTH = 8;
    private const NAME_MAX_LENGTH = 100;

    private ProfilRepository $repository;

    public function __construct(ProfilRepository $repository)
    {
        $this->repository = $repository;
    }

    public function getProfil(int $userId): ?array
    {
        return $this->repository->findById($userId);
    }

    /**
     * Seuls first_name, last_name et email sont lus dans $data :
     * toute autre clé (role_id, role, is_active...) est ignorée.
     *
     * @return array{success: bool, errors: array<string,string>, values: array<string,string>}
     */
    public function updateProfil(int $userId, array $data): array
    {
        $values = [
            'first_name' => trim((string) ($data['first_name'] ?? '')),
            'last_name' => trim((string) ($data['last_name'] ?? '')),
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
        ];

        $errors = [];

        if ($values['first_name'] === '') {
            $errors['first_name'] = 'Le prénom est obligatoire.';
        } elseif (mb_strlen($values['first_name']) > self::NAME_MAX_LENGTH) {
            $errors['first_name'] = 'Le prénom est trop long.';
        }

        if ($values['last_name'] === '') {
            $errors['last_name'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($values['last_name']) > self::NAME_MAX_LENGTH) {
            $errors['last_name'] = 'Le nom est trop long.';
        }

        if ($values['email'] === '') {
            $errors['email'] = "L'email est obligatoire.";
        } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = "Le format de l'email est invalide.";
        } elseif ($this->repository->emailExistsForOtherUser($values['email'], $userId)) {
            $errors['email'] = 'Cet email est déjà utilisé.';
        }

        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors, 'values' => $values];
        }

        $this->repository->updateProfil($userId, $values);

        return ['success' => true, 'errors' => [], 'values' => $values];
    }

    /**
     * Clés attendues dans $data :
     * current_password, new_password, confirm_new_password.
     *
     * @return array{success: bool, errors: array<string,string>}
     */
    public function changePassword(int $userId, array $data): array
    {
        $current = (string) ($data['current_password'] ?? '');
        $new = (string) ($data['new_password'] ?? '');
        $confirm = (string) ($data['confirm_new_password'] ?? '');

        $currentHash = $this->repository->findPasswordHash($userId);

        if ($currentHash === null) {
            return ['success' => false, 'errors' => ['general' => 'Utilisateur introuvable.']];
        }

        if (!password_verify($current, $currentHash)) {
            return [
                'success' => false,
                'errors' => ['current_password' => 'Mot de passe actuel incorrect.'],
            ];
        }

        $errors = [];

        if (mb_strlen($new) < self::PASSWORD_MIN_LENGTH) {
            $errors['new_password'] = sprintf(
                'Le nouveau mot de passe doit contenir au moins %d caractères.',
                self::PASSWORD_MIN_LENGTH
            );
        } elseif ($new === $current) {
            $errors['new_password'] = "Le nouveau mot de passe doit être différent de l'actuel.";
        }

        if ($new !== $confirm) {
            $errors['confirm_new_password'] = 'La confirmation ne correspond pas.';
        }

        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        $newHash = password_hash($new, PASSWORD_DEFAULT);

        // Historique (ancien hash) + nouveau hash : tout ou rien.
        $this->repository->transaction(function () use ($userId, $currentHash, $newHash): void {
            $this->repository->saveInHistoryPassword($userId, $currentHash);
            $this->repository->changePassword($userId, $newHash);
        });

        return ['success' => true, 'errors' => []];
    }
}
PHP

echo "== Controller =="
write_file "app/Controller/ProfilController.php" <<'PHP'
<?php

namespace App\Controller;

use App\Service\ProfilService;
use flight\Engine;
use flight\Session;

class ProfilController
{
    private Engine $app;
    private ProfilService $service;
    private Session $session;

    public function __construct(Engine $app, ProfilService $service, Session $session)
    {
        $this->app = $app;
        $this->service = $service;
        $this->session = $session;
    }

    public function index(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $this->renderIndex($userId);
    }

    public function edit(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $profil = $this->loadProfil($userId);

        $this->app->render('profils/edit', [
            'title' => 'Modifier mon profil',
            'profil' => $profil,
            'values' => [
                'first_name' => $profil['first_name'],
                'last_name' => $profil['last_name'],
                'email' => $profil['email'],
            ],
            'errors' => [],
        ]);
    }

    public function updateProfil(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $request = $this->app->request()->data;

        // Liste blanche explicite : aucun champ "rôle" n'est lu depuis la requête.
        $result = $this->service->updateProfil($userId, [
            'first_name' => (string) ($request->first_name ?? ''),
            'last_name' => (string) ($request->last_name ?? ''),
            'email' => (string) ($request->email ?? ''),
        ]);

        if (!$result['success']) {
            $this->app->render('profils/edit', [
                'title' => 'Modifier mon profil',
                'profil' => $this->loadProfil($userId),
                'values' => $result['values'],
                'errors' => $result['errors'],
            ]);

            return;
        }

        $this->renderIndex($userId, 'Profil mis à jour avec succès.');
    }

    public function editPassword(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $this->app->render('profils/edit-password', [
            'title' => 'Changer le mot de passe',
            'errors' => [],
        ]);
    }

    public function changePassword(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $request = $this->app->request()->data;

        $result = $this->service->changePassword($userId, [
            'current_password' => (string) ($request->current_password ?? ''),
            'new_password' => (string) ($request->new_password ?? ''),
            'confirm_new_password' => (string) ($request->confirm_new_password ?? ''),
        ]);

        if (!$result['success']) {
            $this->app->render('profils/edit-password', [
                'title' => 'Changer le mot de passe',
                'errors' => $result['errors'],
            ]);

            return;
        }

        $this->renderIndex($userId, 'Mot de passe modifié avec succès.');
    }

    /**
     * L'identifiant vient exclusivement de la session (jamais du formulaire).
     */
    private function currentUserId(): ?int
    {
        $userId = $this->session->get('user_id');

        if (!$userId) {
            $this->app->redirect('/login');

            return null;
        }

        return (int) $userId;
    }

    private function loadProfil(int $userId): array
    {
        $profil = $this->service->getProfil($userId);

        if ($profil === null) {
            $this->app->halt(404, 'Profil introuvable.');
        }

        return $profil;
    }

    private function renderIndex(int $userId, ?string $success = null): void
    {
        $this->app->render('profils/index', [
            'title' => 'Mon profil',
            'profil' => $this->loadProfil($userId),
            'success' => $success,
        ]);
    }
}
PHP

echo "== Vues =="
write_file "app/views/profils/index.twig" <<'TWIG'
{% extends "layouts/base.twig" %}

{% block title %}Mon profil - Magazineko{% endblock %}

{% block content %}
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>Mon profil</h1>
                <p><a href="/dashboard">Retour au dashboard</a></p>
            </div>

            {% if success|default(null) %}
                <div class="alert alert-success" role="status">{{ success|e }}</div>
            {% endif %}

            <p><strong>Nom d'utilisateur :</strong> {{ profil.username|e }}</p>
            <p><strong>Prénom :</strong> {{ profil.first_name|e }}</p>
            <p><strong>Nom :</strong> {{ profil.last_name|e }}</p>
            <p><strong>Email :</strong> {{ profil.email|e }}</p>

            <p>
                <a href="/profil/edit" class="btn btn-primary" style="display:block;text-align:center;">
                    Modifier le profil
                </a>
            </p>
        </div>
    </div>
{% endblock %}
TWIG

write_file "app/views/profils/edit.twig" <<'TWIG'
{% extends "layouts/base.twig" %}

{% block title %}Modifier mon profil - Magazineko{% endblock %}

{% block content %}
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>Modifier mon profil</h1>
                <p><a href="/profil">Retour au profil</a></p>
            </div>

            <form action="/profil/edit" method="POST">
                <input type="hidden" name="csrf_token" value="{{ csrf_token|e('html_attr') }}">

                <div class="form-group">
                    <label for="first_name">Prénom</label>
                    <input id="first_name" type="text" name="first_name" required
                           value="{{ values.first_name|default('')|e('html_attr') }}">
                    {% if errors.first_name|default(null) %}
                        <div class="alert alert-danger" role="alert">{{ errors.first_name|e }}</div>
                    {% endif %}
                </div>

                <div class="form-group">
                    <label for="last_name">Nom</label>
                    <input id="last_name" type="text" name="last_name" required
                           value="{{ values.last_name|default('')|e('html_attr') }}">
                    {% if errors.last_name|default(null) %}
                        <div class="alert alert-danger" role="alert">{{ errors.last_name|e }}</div>
                    {% endif %}
                </div>

                <div class="form-group">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" required
                           value="{{ values.email|default('')|e('html_attr') }}">
                    {% if errors.email|default(null) %}
                        <div class="alert alert-danger" role="alert">{{ errors.email|e }}</div>
                    {% endif %}
                </div>

                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </form>

            <p style="margin-top:20px;">
                <a href="/profil/password" class="btn btn-primary" style="display:block;text-align:center;">
                    Changer le mot de passe
                </a>
            </p>
        </div>
    </div>
{% endblock %}
TWIG

write_file "app/views/profils/edit-password.twig" <<'TWIG'
{% extends "layouts/base.twig" %}

{% block title %}Changer le mot de passe - Magazineko{% endblock %}

{% block content %}
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <h1>Changer le mot de passe</h1>
                <p><a href="/profil/edit">Retour</a></p>
            </div>

            {% if errors.general|default(null) %}
                <div class="alert alert-danger" role="alert">{{ errors.general|e }}</div>
            {% endif %}

            <form action="/profil/password" method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="{{ csrf_token|e('html_attr') }}">

                <div class="form-group">
                    <label for="current_password">Mot de passe actuel</label>
                    <input id="current_password" type="password" name="current_password"
                           required autocomplete="current-password">
                    {% if errors.current_password|default(null) %}
                        <div class="alert alert-danger" role="alert">{{ errors.current_password|e }}</div>
                    {% endif %}
                </div>

                <div class="form-group">
                    <label for="new_password">Nouveau mot de passe</label>
                    <input id="new_password" type="password" name="new_password"
                           required minlength="8" autocomplete="new-password">
                    {% if errors.new_password|default(null) %}
                        <div class="alert alert-danger" role="alert">{{ errors.new_password|e }}</div>
                    {% endif %}
                </div>

                <div class="form-group">
                    <label for="confirm_new_password">Confirmer le nouveau mot de passe</label>
                    <input id="confirm_new_password" type="password" name="confirm_new_password"
                           required minlength="8" autocomplete="new-password">
                    {% if errors.confirm_new_password|default(null) %}
                        <div class="alert alert-danger" role="alert">{{ errors.confirm_new_password|e }}</div>
                    {% endif %}
                </div>

                <button type="submit" class="btn btn-primary">Changer le mot de passe</button>
            </form>
        </div>
    </div>
{% endblock %}
TWIG

echo "== Tests =="
write_file "tests/Unit/ProfilServiceTest.php" <<'PHP'
<?php

namespace Tests\Unit;

use App\Repository\ProfilRepository;
use App\Service\ProfilService;
use PDO;
use PHPUnit\Framework\TestCase;

final class ProfilServiceTest extends TestCase
{
    private PDO $db;
    private ProfilService $service;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('PRAGMA foreign_keys = ON');

        $this->db->exec(
            'CREATE TABLE role (id INTEGER PRIMARY KEY, name TEXT NOT NULL UNIQUE, description TEXT)'
        );
        $this->db->exec(
            'CREATE TABLE user (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                role_id INTEGER NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                updated_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                FOREIGN KEY (role_id) REFERENCES role(id)
            )'
        );
        $this->db->exec(
            'CREATE TABLE password_history (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\')),
                FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE ON UPDATE CASCADE
            )'
        );

        $this->db->exec("INSERT INTO role (id, name) VALUES (1, 'ADMIN'), (2, 'USER')");

        $insert = $this->db->prepare(
            'INSERT INTO user (id, role_id, username, email, password_hash, first_name, last_name)
             VALUES (:id, :role_id, :username, :email, :hash, :first, :last)'
        );
        $insert->execute([
            'id' => 1, 'role_id' => 2, 'username' => 'alice', 'email' => 'alice@example.com',
            'hash' => password_hash('ancien-mdp-123', PASSWORD_DEFAULT),
            'first' => 'Alice', 'last' => 'Martin',
        ]);
        $insert->execute([
            'id' => 2, 'role_id' => 2, 'username' => 'bob', 'email' => 'bob@example.com',
            'hash' => password_hash('autre-mdp-123', PASSWORD_DEFAULT),
            'first' => 'Bob', 'last' => 'Durand',
        ]);

        $this->service = new ProfilService(new ProfilRepository($this->db));
    }

    public function testUpdateProfilChangesNameAndEmail(): void
    {
        $result = $this->service->updateProfil(1, [
            'first_name' => 'Alicia',
            'last_name' => 'Dupont',
            'email' => 'Alicia@Example.com',
        ]);

        self::assertTrue($result['success']);

        $user = $this->fetchUser(1);
        self::assertSame('Alicia', $user['first_name']);
        self::assertSame('Dupont', $user['last_name']);
        self::assertSame('alicia@example.com', $user['email']);
    }

    public function testRoleCannotBeModifiedFromProfil(): void
    {
        $this->service->updateProfil(1, [
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'email' => 'alice@example.com',
            'role_id' => 1,
            'role' => 'ADMIN',
        ]);

        self::assertSame(2, (int) $this->fetchUser(1)['role_id']);
    }

    public function testUpdateProfilRejectsEmailUsedByAnotherUser(): void
    {
        $result = $this->service->updateProfil(1, [
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'email' => 'bob@example.com',
        ]);

        self::assertFalse($result['success']);
        self::assertArrayHasKey('email', $result['errors']);
        self::assertSame('alice@example.com', $this->fetchUser(1)['email']);
    }

    public function testUpdateProfilRejectsInvalidEmail(): void
    {
        $result = $this->service->updateProfil(1, [
            'first_name' => 'Alice',
            'last_name' => 'Martin',
            'email' => 'pas-un-email',
        ]);

        self::assertFalse($result['success']);
        self::assertArrayHasKey('email', $result['errors']);
    }

    public function testChangePasswordWithWrongCurrentPasswordFails(): void
    {
        $before = $this->fetchUser(1)['password_hash'];

        $result = $this->service->changePassword(1, [
            'current_password' => 'mauvais',
            'new_password' => 'nouveau-mdp-123',
            'confirm_new_password' => 'nouveau-mdp-123',
        ]);

        self::assertFalse($result['success']);
        self::assertArrayHasKey('current_password', $result['errors']);
        self::assertSame($before, $this->fetchUser(1)['password_hash']);
        self::assertSame(0, $this->historyCount(1));
    }

    public function testChangePasswordSavesOldHashInHistory(): void
    {
        $oldHash = $this->fetchUser(1)['password_hash'];

        $result = $this->service->changePassword(1, [
            'current_password' => 'ancien-mdp-123',
            'new_password' => 'nouveau-mdp-123',
            'confirm_new_password' => 'nouveau-mdp-123',
        ]);

        self::assertTrue($result['success']);

        $newHash = $this->fetchUser(1)['password_hash'];
        self::assertNotSame($oldHash, $newHash);
        self::assertTrue(password_verify('nouveau-mdp-123', $newHash));

        $history = $this->db->query('SELECT password_hash FROM password_history WHERE user_id = 1')
            ->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([$oldHash], $history);
    }

    public function testChangePasswordRejectsMismatchedConfirmation(): void
    {
        $result = $this->service->changePassword(1, [
            'current_password' => 'ancien-mdp-123',
            'new_password' => 'nouveau-mdp-123',
            'confirm_new_password' => 'different-123',
        ]);

        self::assertFalse($result['success']);
        self::assertArrayHasKey('confirm_new_password', $result['errors']);
        self::assertSame(0, $this->historyCount(1));
    }

    public function testChangePasswordRejectsTooShortPassword(): void
    {
        $result = $this->service->changePassword(1, [
            'current_password' => 'ancien-mdp-123',
            'new_password' => 'court',
            'confirm_new_password' => 'court',
        ]);

        self::assertFalse($result['success']);
        self::assertArrayHasKey('new_password', $result['errors']);
    }

    private function fetchUser(int $id): array
    {
        $query = $this->db->prepare('SELECT * FROM user WHERE id = :id');
        $query->execute(['id' => $id]);

        return $query->fetch(PDO::FETCH_ASSOC);
    }

    private function historyCount(int $userId): int
    {
        $query = $this->db->prepare('SELECT COUNT(*) FROM password_history WHERE user_id = :id');
        $query->execute(['id' => $userId]);

        return (int) $query->fetchColumn();
    }
}
PHP

echo "== Routes =="
if grep -q 'ProfilController' "$ROUTES"; then
    echo "  [ignoré]  routes déjà présentes dans app/config/routes.php"
else
    cp "$ROUTES" "$ROUTES.bak"
    cat >> "$ROUTES" <<'PHP'


// --- Profil (connecté uniquement) ---
$profilController = $app->make(\App\Controller\ProfilController::class);

$router->group('', function (Router $router) use ($profilController) {
    $router->get('/profil', [$profilController, 'index']);
    $router->get('/profil/edit', [$profilController, 'edit']);
    $router->post('/profil/edit', [$profilController, 'updateProfil']);
    $router->get('/profil/password', [$profilController, 'editPassword']);
    $router->post('/profil/password', [$profilController, 'changePassword']);
}, [
    SecurityHeadersMiddleware::class,
    AuthMiddleware::class
]);
PHP
    echo "  [modifié] app/config/routes.php (sauvegarde : routes.php.bak)"
fi

echo
echo "Terminé. Vérifie ensuite :"
echo "  composer test && composer analyse"
echo "puis ouvre http://localhost:8000/profil"