<?php

namespace App\Service;

use App\Model\Category;
use App\Model\Product;
use InvalidArgumentException;
use PDO;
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
    private ?PDO $db;
    private ?Flash $flash;

    public function __construct(
        Product $productModel,
        Category $categoryModel,
        ?PDO $db = null,
        ?Flash $flash = null
    ) {
        $this->productModel = $productModel;
        $this->categoryModel = $categoryModel;
        $this->db = $db;
        $this->flash = $flash;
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

    /**
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function createProduct(array $data, int $userId): int
    {
        if ($userId <= 0) {
            $message = 'Utilisateur invalide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $cleanData = $this->validate($data, true);

        try {
            $id = $this->productModel->create($cleanData, $userId);
            $this->flash?->success('Produit ajouté avec succès.');

            return $id;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'UNIQUE constraint failed') !== false
                || stripos($message, 'Duplicate entry') !== false
            ) {
                $friendly = 'Ce SKU est déjà utilisé.';
                $this->flash?->setErrors(['sku' => [$friendly]]);
                $this->flash?->setOld($data);
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function updateProduct(int $id, array $data): bool
    {
        if (!$this->productModel->findById($id)) {
            $message = 'Produit introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $cleanData = $this->validate($data, false, $id);

        try {
            $updated = $this->productModel->update($id, $cleanData);
            if ($updated) {
                $this->flash?->success('Produit mis à jour avec succès.');
            }

            return $updated;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'UNIQUE constraint failed') !== false
                || stripos($message, 'Duplicate entry') !== false
            ) {
                $friendly = 'Ce SKU est déjà utilisé par un autre produit.';
                $this->flash?->setErrors(['sku' => [$friendly]]);
                $this->flash?->setOld($data);
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    public function changeStatus(int $id): bool
    {
        $product = $this->productModel->findById($id);

        if (!$product) {
            $message = 'Produit introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $newStatus = $product['is_active'] ? 0 : 1;
        $updated = $this->productModel->updateStatus($id, $newStatus);

        if ($updated) {
            $this->flash?->success(
                $newStatus === 1 ? 'Produit activé.' : 'Produit désactivé.'
            );
        }

        return $updated;
    }

    public function deleteProduct(int $id): bool
    {
        if (!$this->productModel->findById($id)) {
            $message = 'Produit introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        try {
            $deleted = $this->productModel->delete($id);
            if ($deleted) {
                $this->flash?->success('Produit supprimé avec succès.');
            }

            return $deleted;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'FOREIGN KEY constraint failed') !== false
                || stripos($message, 'Cannot delete or update a parent row') !== false
            ) {
                $friendly = 'Impossible de supprimer ce produit : il possède un historique de mouvements ou de commandes. Désactive-le plutôt.';
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * @throws ValidationException
     */
    private function validate(array $data, bool $creating = true, ?int $ignoreId = null): array
    {
        $normalizedData = $data;
        $normalizedData['sku'] = strtoupper(trim((string) ($data['sku'] ?? '')));

        $validator = (new Validator($normalizedData, $this->db))
            ->required('category_id', 'La catégorie')
            ->numeric('category_id', 'La catégorie')
            ->minValue('category_id', 1, 'La catégorie')
            ->required('sku', 'Le SKU')
            ->min('sku', 2, 'Le SKU')
            ->max('sku', 50, 'Le SKU')
            ->required('name', 'Le nom du produit')
            ->min('name', 2, 'Le nom du produit')
            ->max('name', 150, 'Le nom du produit')
            ->max('description', 1000, 'La description')
            ->required('purchase_price', 'Le prix d’achat')
            ->numeric('purchase_price', 'Le prix d’achat')
            ->minValue('purchase_price', 0, 'Le prix d’achat')
            ->required('selling_price', 'Le prix de vente')
            ->numeric('selling_price', 'Le prix de vente')
            ->minValue('selling_price', 0, 'Le prix de vente')
            ->numeric('stock_alert_threshold', 'Le seuil d’alerte')
            ->minValue('stock_alert_threshold', 0, 'Le seuil d’alerte');

        if ($creating) {
            $validator
                ->numeric('initial_stock', 'Le stock initial')
                ->minValue('initial_stock', 0, 'Le stock initial');
        }

        if ($this->db !== null) {
            $validator->unique('product', 'sku', 'sku', 'Ce SKU', $ignoreId);
        }

        if ($validator->fails()) {
            $errors = $validator->errors();
            $this->flash?->setErrors($errors);
            $this->flash?->setOld($data);
            $this->flash?->error('Veuillez corriger les erreurs du formulaire.');

            throw new ValidationException($errors);
        }

        $categoryId = (int) $normalizedData['category_id'];
        if (!$this->categoryModel->findById($categoryId)) {
            $errors = ['category_id' => ['Sélectionne une catégorie valide.']];
            $this->flash?->setErrors($errors);
            $this->flash?->setOld($data);
            $this->flash?->error('Veuillez corriger les erreurs du formulaire.');

            throw new ValidationException($errors);
        }

        $thresholdRaw = $normalizedData['stock_alert_threshold'] ?? 5;
        $threshold = ($thresholdRaw === '' || $thresholdRaw === null)
            ? 5
            : (int) $thresholdRaw;

        $initialStockRaw = $normalizedData['initial_stock'] ?? 0;
        $initialStock = ($creating && $initialStockRaw !== '' && $initialStockRaw !== null)
            ? (int) $initialStockRaw
            : 0;

        return [
            'category_id' => $categoryId,
            'sku' => $normalizedData['sku'],
            'name' => trim((string) $normalizedData['name']),
            'description' => trim((string) ($normalizedData['description'] ?? '')),
            'purchase_price' => (int) $normalizedData['purchase_price'],
            'selling_price' => (int) $normalizedData['selling_price'],
            'stock_alert_threshold' => $threshold,
            'initial_stock' => $initialStock,
        ];
    }
}