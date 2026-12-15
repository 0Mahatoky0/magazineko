<?php

namespace App\Model;

use PDO;

class Customer
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findAll(): array
    {
        $query = $this->db->query(
            'SELECT * FROM customer ORDER BY last_name ASC, first_name ASC WHERE delete_at IS NULL'
        );

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT * FROM customer WHERE id = :id'
        );

        $query->execute(['id' => $id]);

        $customer = $query->fetch(PDO::FETCH_ASSOC);

        return $customer ?: null;
    }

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
            WHERE id = :id'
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
            'UPDATE customer SET delete_at = datetime(\'now\') WHERE id = :id'
        );

        $query->execute(['id' => $id]);

        return $query->rowCount() > 0;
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
