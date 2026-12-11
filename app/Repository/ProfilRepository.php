<?php

namespace App\Repository;
use flight\database\SimplePdo;
use PDO;
use Throwable;

class ProfilRepository
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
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
