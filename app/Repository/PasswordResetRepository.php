<?php

declare(strict_types=1);

namespace App\Repository;

use flight\database\SimplePdo;
use PDO;
use Throwable;

class PasswordResetRepository
{
    private SimplePdo $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{id: int, email: string, first_name: string, last_name: string, is_active: int}|null
     */
    public function findUserByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, email, first_name, last_name, is_active
             FROM user
             WHERE LOWER(email) = LOWER(:email)
             LIMIT 1'
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'first_name' => (string) $row['first_name'],
            'last_name' => (string) $row['last_name'],
            'is_active' => (int) $row['is_active'],
        ];
    }

    public function countRecentAttemptsByEmail(string $email, string $sinceUtc): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM password_reset_attempt
             WHERE email = :email
               AND created_at >= :since'
        );
        $stmt->execute([
            'email' => $email,
            'since' => $sinceUtc,
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function countRecentAttemptsByIp(string $ipAddress, string $sinceUtc): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM password_reset_attempt
             WHERE ip_address = :ip_address
               AND created_at >= :since'
        );
        $stmt->execute([
            'ip_address' => $ipAddress,
            'since' => $sinceUtc,
        ]);

        return (int) $stmt->fetchColumn();
    }

    public function recordAttempt(string $email, ?string $ipAddress, string $createdAtUtc): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO password_reset_attempt (email, ip_address, created_at)
             VALUES (:email, :ip_address, :created_at)'
        );
        $stmt->execute([
            'email' => $email,
            'ip_address' => ($ipAddress !== null && $ipAddress !== '') ? $ipAddress : null,
            'created_at' => $createdAtUtc,
        ]);
    }

    public function invalidateActiveTokensForUser(int $userId, string $usedAtUtc): void
    {
        $stmt = $this->db->prepare(
            'UPDATE password_reset
             SET used_at = :used_at
             WHERE user_id = :user_id
               AND used_at IS NULL'
        );
        $stmt->execute([
            'used_at' => $usedAtUtc,
            'user_id' => $userId,
        ]);
    }

    public function createToken(
        int $userId,
        string $email,
        string $tokenHash,
        string $expiresAtUtc,
        string $createdAtUtc
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO password_reset (user_id, email, token_hash, expires_at, used_at, created_at)
             VALUES (:user_id, :email, :token_hash, :expires_at, NULL, :created_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'email' => $email,
            'token_hash' => $tokenHash,
            'expires_at' => $expiresAtUtc,
            'created_at' => $createdAtUtc,
        ]);
    }

    /**
     * @return array{
     *     id: int,
     *     user_id: int,
     *     email: string,
     *     token_hash: string,
     *     expires_at: string,
     *     used_at: ?string,
     *     is_active: int
     * }|null
     */
    public function findByTokenHash(string $tokenHash): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT pr.id, pr.user_id, pr.email, pr.token_hash, pr.expires_at, pr.used_at, u.is_active
             FROM password_reset pr
             INNER JOIN user u ON u.id = pr.user_id
             WHERE pr.token_hash = :token_hash
             LIMIT 1'
        );
        $stmt->execute(['token_hash' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'email' => (string) $row['email'],
            'token_hash' => (string) $row['token_hash'],
            'expires_at' => (string) $row['expires_at'],
            'used_at' => $row['used_at'] !== null ? (string) $row['used_at'] : null,
            'is_active' => (int) $row['is_active'],
        ];
    }

    /**
     * Atomically consumes a reset token and updates the user's password hash.
     * Returns false if the token was already marked as used concurrently.
     */
    public function markTokenAsUsedAndUpdatePassword(
        int $tokenId,
        int $userId,
        string $newPasswordHash,
        string $nowUtc
    ): bool {
        $this->db->beginTransaction();

        try {
            $consumeStmt = $this->db->prepare(
                'UPDATE password_reset
                 SET used_at = :used_at
                 WHERE id = :id
                   AND used_at IS NULL'
            );
            $consumeStmt->execute([
                'used_at' => $nowUtc,
                'id' => $tokenId,
            ]);

            if ($consumeStmt->rowCount() !== 1) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }

                return false;
            }

            $userStmt = $this->db->prepare(
                'UPDATE user
                 SET password_hash = :password_hash,
                     updated_at = :updated_at
                 WHERE id = :user_id'
            );
            $userStmt->execute([
                'password_hash' => $newPasswordHash,
                'updated_at' => $nowUtc,
                'user_id' => $userId,
            ]);

            $invalidateStmt = $this->db->prepare(
                'UPDATE password_reset
                 SET used_at = :used_at
                 WHERE user_id = :user_id
                   AND used_at IS NULL'
            );
            $invalidateStmt->execute([
                'used_at' => $nowUtc,
                'user_id' => $userId,
            ]);

            $this->db->commit();

            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }
}
