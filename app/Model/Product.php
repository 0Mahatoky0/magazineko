<?php

namespace App\Model;

use PDO;
use RuntimeException;

class Product
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findAll(string $orderBy = 'name', string $direction = 'ASC'): array
    {
        $columns = [
            'sku' => 'p.sku',
            'name' => 'p.name',
            'category_name' => 'c.name',
            'purchase_price' => 'p.purchase_price',
            'selling_price' => 'p.selling_price',
            'stock_quantity' => 'p.stock_quantity',
            'stock_status' => 'CASE WHEN p.stock_quantity <= p.stock_alert_threshold THEN 0 ELSE 1 END',
            'is_active' => 'p.is_active',
        ];
        $direction = strtoupper($direction);
        if (!isset($columns[$orderBy]) || !in_array($direction, ['ASC', 'DESC'], true)) {
            throw new \InvalidArgumentException('Tri des produits invalide.');
        }

        $query = $this->db->query(
            'SELECT p.*, c.name AS category_name
             FROM product p
             INNER JOIN category c ON c.id = p.category_id
             ORDER BY ' . $columns[$orderBy] . ' ' . $direction . ', p.id ASC'
        );

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findActive(): array
    {
        $query = $this->db->query(
            'SELECT p.*, c.name AS category_name
             FROM product p
             INNER JOIN category c ON c.id = p.category_id
             WHERE p.is_active = 1
             ORDER BY p.name ASC'
        );

        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function search(
        string $term,
        int $page,
        int $perPage,
        string $orderBy,
        string $direction
    ): array {
        $columns = [
            'sku' => 'p.sku',
            'name' => 'p.name',
            'category_name' => 'c.name',
            'purchase_price' => 'p.purchase_price',
            'selling_price' => 'p.selling_price',
            'stock_quantity' => 'p.stock_quantity',
            'stock_status' => 'CASE WHEN p.stock_quantity <= p.stock_alert_threshold THEN 0 ELSE 1 END',
            'is_active' => 'p.is_active',
        ];
        $direction = strtoupper($direction);
        if (
            !isset($columns[$orderBy])
            || !in_array($direction, ['ASC', 'DESC'], true)
            || $page < 1
            || $perPage < 1
            || $perPage > 100
            || ($page - 1) > intdiv(PHP_INT_MAX, $perPage)
        ) {
            throw new \InvalidArgumentException('Recherche de produits invalide.');
        }

        $where = '';
        $parameters = [];
        if ($term !== '') {
            $where = ' WHERE p.sku LIKE :search_sku'
                . ' OR p.name LIKE :search_name'
                . ' OR p.description LIKE :search_description'
                . ' OR c.name LIKE :search_category';
            $searchTerm = '%' . $term . '%';
            $parameters = [
                'search_sku' => $searchTerm,
                'search_name' => $searchTerm,
                'search_description' => $searchTerm,
                'search_category' => $searchTerm,
            ];
        }

        $countQuery = $this->db->prepare(
            'SELECT COUNT(*)
             FROM product p
             INNER JOIN category c ON c.id = p.category_id'
            . $where
        );
        if ($countQuery === false) {
            throw new RuntimeException('Impossible de compter les produits.');
        }

        $countQuery->execute($parameters);
        $total = (int) $countQuery->fetchColumn();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        $query = $this->db->prepare(
            'SELECT p.*, c.name AS category_name
             FROM product p
             INNER JOIN category c ON c.id = p.category_id'
            . $where
            . ' ORDER BY ' . $columns[$orderBy] . ' ' . $direction
            . ', p.id ASC LIMIT :limit OFFSET :offset'
        );
        if ($query === false) {
            throw new RuntimeException('Impossible de récupérer les produits.');
        }

        foreach ($parameters as $parameter => $value) {
            $query->bindValue(':' . $parameter, $value, PDO::PARAM_STR);
        }
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $query->execute();

        return [
            'data' => $query->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
    }

    public function findById(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT p.*, c.name AS category_name
             FROM product p
             INNER JOIN category c ON c.id = p.category_id
             WHERE p.id = :id
             LIMIT 1'
        );

        $query->execute(['id' => $id]);

        $product = $query->fetch(PDO::FETCH_ASSOC);

        return $product ?: null;
    }

    public function create(array $data, int $userId): int
    {
        $this->db->beginTransaction();

        try {
            $query = $this->db->prepare(
                'INSERT INTO product (
                    category_id,
                    sku,
                    name,
                    description,
                    purchase_price,
                    selling_price,
                    stock_quantity,
                    stock_alert_threshold,
                    is_active
                ) VALUES (
                    :category_id,
                    :sku,
                    :name,
                    :description,
                    :purchase_price,
                    :selling_price,
                    0,
                    :stock_alert_threshold,
                    1
                )'
            );

            $query->execute([
                'category_id' => $data['category_id'],
                'sku' => $data['sku'],
                'name' => $data['name'],
                'description' => $data['description'] ?: null,
                'purchase_price' => $data['purchase_price'],
                'selling_price' => $data['selling_price'],
                'stock_alert_threshold' => $data['stock_alert_threshold']
            ]);

            $productId = (int) $this->db->lastInsertId();

            // Le stock initial passe par le système de mouvements.
            if ($data['initial_stock'] > 0) {
                $movement = $this->db->prepare(
                    'INSERT INTO stock_movement (
                        product_id,
                        user_id,
                        movement_type,
                        quantity,
                        reason
                    ) VALUES (
                        :product_id,
                        :user_id,
                        :movement_type,
                        :quantity,
                        :reason
                    )'
                );

                $movement->execute([
                    'product_id' => $productId,
                    'user_id' => $userId,
                    'movement_type' => 'IN',
                    'quantity' => $data['initial_stock'],
                    'reason' => 'Stock initial'
                ]);
            }

            $this->db->commit();

            return $productId;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $e;
        }
    }

    public function update(int $id, array $data): bool
    {
        $query = $this->db->prepare(
            'UPDATE product SET
                category_id = :category_id,
                sku = :sku,
                name = :name,
                description = :description,
                purchase_price = :purchase_price,
                selling_price = :selling_price,
                stock_alert_threshold = :stock_alert_threshold,
                updated_at = datetime(\'now\')
             WHERE id = :id'
        );

        return $query->execute([
            'category_id' => $data['category_id'],
            'sku' => $data['sku'],
            'name' => $data['name'],
            'description' => $data['description'] ?: null,
            'purchase_price' => $data['purchase_price'],
            'selling_price' => $data['selling_price'],
            'stock_alert_threshold' => $data['stock_alert_threshold'],
            'id' => $id
        ]);
    }

    public function updateStatus(int $id, int $isActive): bool
    {
        $query = $this->db->prepare(
            'UPDATE product
             SET is_active = :is_active,
                 updated_at = datetime(\'now\')
             WHERE id = :id'
        );

        return $query->execute([
            'is_active' => $isActive,
            'id' => $id
        ]);
    }

    public function delete(int $id): bool
    {
        $query = $this->db->prepare(
            'DELETE FROM product WHERE id = :id'
        );

        $query->execute(['id' => $id]);

        return $query->rowCount() > 0;
    }
}
