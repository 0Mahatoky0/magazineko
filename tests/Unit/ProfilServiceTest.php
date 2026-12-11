<?php

namespace Tests\Unit;

use App\Repository\ProfilRepository;
use flight\database\SimplePdo;
use App\Service\ProfilService;
use PDO;
use PHPUnit\Framework\TestCase;

final class ProfilServiceTest extends TestCase
{
    private SimplePdo $db;
    private ProfilService $service;

    protected function setUp(): void
    {
        $this->db = new SimplePdo('sqlite::memory:');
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
