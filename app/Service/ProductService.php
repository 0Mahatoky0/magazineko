<?php

namespace App\Service;

use App\Model\Product;
use App\Model\Category;
use InvalidArgumentException;
use PDOException;

class ProductService
{
    public const SORTABLE_COLUMNS = [
        'sku',
        'name',
        'category_name',
        'purchase_price',
        'selling_price',
        'stock_quantity',
        'stock_status',
        'is_active',
    ];

    private Product $productModel;
    private Category $categoryModel;

    public function __construct(Product $productModel, Category $categoryModel)
    {
        $this->productModel = $productModel;
        $this->categoryModel = $categoryModel;
    }

    public function getAllProducts(?string $orderBy = null, string $direction = 'ASC'): array
    {
        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true)) {
            $orderBy = 'name';
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        return $this->productModel->findAll($orderBy, $direction);
    }

    public function getActiveProducts(): array
    {
        return $this->productModel->findActive();
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function searchProducts(
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $direction = 'ASC'
    ): array {
        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true)) {
            $orderBy = 'name';
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        return $this->productModel->search(
            $term,
            $page,
            $perPage,
            $orderBy,
            $direction
        );
    }

    public function getProductById(int $id): ?array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Identifiant invalide.');
        }

        return $this->productModel->findById($id);
    }

    public function createProduct(array $data, int $userId): int
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Utilisateur invalide.');
        }

        $data = $this->validate($data);

        try {
            return $this->productModel->create($data, $userId);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                throw new InvalidArgumentException(
                    'Ce SKU est déjà utilisé.'
                );
            }

            throw $e;
        }
    }

    public function updateProduct(int $id, array $data): bool
    {
        if (!$this->productModel->findById($id)) {
            throw new InvalidArgumentException('Produit introuvable.');
        }

        $data = $this->validate($data, false);

        try {
            return $this->productModel->update($id, $data);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                throw new InvalidArgumentException(
                    'Ce SKU est déjà utilisé par un autre produit.'
                );
            }

            throw $e;
        }
    }

    public function changeStatus(int $id): bool
    {
        $product = $this->productModel->findById($id);

        if (!$product) {
            throw new InvalidArgumentException('Produit introuvable.');
        }

        $newStatus = $product['is_active'] ? 0 : 1;

        return $this->productModel->updateStatus($id, $newStatus);
    }

    public function deleteProduct(int $id): bool
    {
        if (!$this->productModel->findById($id)) {
            throw new InvalidArgumentException('Produit introuvable.');
        }

        try {
            return $this->productModel->delete($id);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'FOREIGN KEY constraint failed') !== false) {
                throw new InvalidArgumentException(
                    'Impossible de supprimer ce produit : il possède un historique de mouvements ou de commandes. Désactive-le plutôt.'
                );
            }

            throw $e;
        }
    }

    private function validate(array $data, bool $creating = true): array
    {
        $categoryId = filter_var(
            $data['category_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $sku = strtoupper(trim($data['sku'] ?? ''));
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');

        $purchasePrice = filter_var(
            $data['purchase_price'] ?? null,
            FILTER_VALIDATE_INT
        );

        $sellingPrice = filter_var(
            $data['selling_price'] ?? null,
            FILTER_VALIDATE_INT
        );

        $threshold = filter_var(
            $data['stock_alert_threshold'] ?? 5,
            FILTER_VALIDATE_INT
        );

        $initialStock = $creating
            ? filter_var($data['initial_stock'] ?? 0, FILTER_VALIDATE_INT)
            : 0;

        if (!$categoryId || !$this->categoryModel->findById($categoryId)) {
            throw new InvalidArgumentException('Sélectionne une catégorie valide.');
        }

        if ($sku === '') {
            throw new InvalidArgumentException('Le SKU est obligatoire.');
        }

        if ($name === '') {
            throw new InvalidArgumentException('Le nom du produit est obligatoire.');
        }

        if ($purchasePrice === false || $purchasePrice < 0) {
            throw new InvalidArgumentException('Le prix d’achat doit être un entier positif ou nul.');
        }

        if ($sellingPrice === false || $sellingPrice < 0) {
            throw new InvalidArgumentException('Le prix de vente doit être un entier positif ou nul.');
        }

        if ($threshold === false || $threshold < 0) {
            throw new InvalidArgumentException('Le seuil d’alerte doit être positif ou nul.');
        }

        if ($initialStock === false || $initialStock < 0) {
            throw new InvalidArgumentException('Le stock initial doit être positif ou nul.');
        }

        return [
            'category_id' => $categoryId,
            'sku' => $sku,
            'name' => $name,
            'description' => $description,
            'purchase_price' => $purchasePrice,
            'selling_price' => $sellingPrice,
            'stock_alert_threshold' => $threshold,
            'initial_stock' => $initialStock
        ];
    }
}
