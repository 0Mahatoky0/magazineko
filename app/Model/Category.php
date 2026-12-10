<?php

namespace App\Model;

use PDO;

class Category
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findAll(string $orderBy = 'name', string $direction = 'ASC'): array
    {
        $columns = [
            'name' => 'name',
            'description' => 'description',
            'created_at' => 'created_at',
        ];
        $direction = strtoupper($direction);
        if (!isset($columns[$orderBy]) || !in_array($direction, ['ASC', 'DESC'], true)) {
            throw new \InvalidArgumentException('Tri des catégories invalide.');
        }

        $query = $this->db->query(
            'SELECT * FROM category ORDER BY ' . $columns[$orderBy]
            . ' ' . $direction . ', id ASC'
        );

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT * FROM category WHERE id = :id'
        );

        $query->execute(['id' => $id]);

        $category = $query->fetch(PDO::FETCH_ASSOC);

        return $category ?: null;
    }

    public function create(array $data): int
    {
        $query = $this->db->prepare(
            'INSERT INTO category (name, description)
             VALUES (:name, :description)'
        );

        $query->execute([
            'name' => $data['name'],
            'description' => $data['description'] ?: null
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $query = $this->db->prepare(
            'UPDATE category
             SET name = :name, description = :description
             WHERE id = :id'
        );

        return $query->execute([
            'name' => $data['name'],
            'description' => $data['description'] ?: null,
            'id' => $id
        ]);
    }

    public function delete(int $id): bool
    {
        $query = $this->db->prepare(
            'DELETE FROM category WHERE id = :id'
        );

        $query->execute(['id' => $id]);

        return $query->rowCount() > 0;
    }
}
