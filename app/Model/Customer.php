<?php

declare(strict_types=1);

namespace App\Model;

use PDO;
use PDOException;

class Customer
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findAll(bool $includeDeleted = false): array
    {
        $sql = 'SELECT * FROM customer';
        if (!$includeDeleted) {
            $sql .= ' WHERE delete_at IS NULL';
        }
        $sql .= ' ORDER BY last_name ASC, first_name ASC';

        $query = $this->db->query($sql);
        if ($query === false) {
            return [];
        }

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id, bool $includeDeleted = false): ?array
    {
        $sql = 'SELECT * FROM customer WHERE id = :id';
        if (!$includeDeleted) {
            $sql .= ' AND delete_at IS NULL';
        }

        $query = $this->db->prepare($sql);
        $query->execute(['id' => $id]);

        $customer = $query->fetch(PDO::FETCH_ASSOC);

        return is_array($customer) ? $customer : null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $query = $this->db->prepare(
            'INSERT INTO customer (
                customer_code,
                first_name,
                last_name,
                phone,
                email,
                address
            ) VALUES (
                :customer_code,
                :first_name,
                :last_name,
                :phone,
                :email,
                :address
            )'
        );

        $query->execute([
            'customer_code' => $data['customer_code'],
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'phone' => $data['phone'] ?: null,
            'email' => $data['email'] ?: null,
            'address' => $data['address'] ?: null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        $query = $this->db->prepare(
            'UPDATE customer SET
                first_name = :first_name,
                last_name = :last_name,
                phone = :phone,
                email = :email,
                address = :address,
                updated_at = datetime(\'now\')
            WHERE id = :id AND delete_at IS NULL'
        );

        return $query->execute([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'phone' => $data['phone'] ?: null,
            'email' => $data['email'] ?: null,
            'address' => $data['address'] ?: null,
            'id' => $id,
        ]);
    }

    public function delete(int $id): bool
    {
        $query = $this->db->prepare(
            'UPDATE customer SET delete_at = datetime(\'now\') WHERE id = :id AND delete_at IS NULL'
        );

        $query->execute(['id' => $id]);

        return $query->rowCount() > 0;
    }

    public function restore(int $id): bool
    {
        $query = $this->db->prepare(
            'UPDATE customer SET delete_at = NULL WHERE id = :id AND delete_at IS NOT NULL'
        );

        $query->execute(['id' => $id]);

        return $query->rowCount() > 0;
    }

    public function hasOrders(int $id): bool
    {
        try {
            $query = $this->db->prepare(
                'SELECT 1 FROM sales_order WHERE customer_id = :id LIMIT 1'
            );
            $query->execute(['id' => $id]);

            return $query->fetchColumn() !== false;
        } catch (PDOException $e) {
            if (stripos($e->getMessage(), 'no such table') !== false) {
                return false;
            }

            throw $e;
        }
    }

    public function deleteDefinitve(int $id): bool
    {
        $query = $this->db->prepare(
            'DELETE FROM customer WHERE id = :id'
        );

        $query->execute(['id' => $id]);

        return $query->rowCount() > 0;
    }
}
