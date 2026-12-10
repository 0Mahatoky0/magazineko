<?php

namespace App\Service;

use App\Model\Category;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

class CategoryService
{
    public const SORTABLE_COLUMNS = [
        'name',
        'description',
        'created_at',
    ];

    private Category $categoryModel;
    private ?ListService $listService;
    private ?PDO $db;
    private ?Flash $flash;

    public function __construct(
        Category $categoryModel,
        ?ListService $listService = null,
        ?PDO $db = null,
        ?Flash $flash = null
    ) {
        $this->categoryModel = $categoryModel;
        $this->listService = $listService;
        $this->db = $db;
        $this->flash = $flash;
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function searchCategories(
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $direction = 'ASC'
    ): array {
        if ($this->listService === null) {
            throw new RuntimeException('Le service de liste des catégories n’est pas configuré.');
        }

        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true)) {
            $orderBy = 'name';
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'ASC';
        }

        $pagination = $this->listService->search(
            'category',
            ['name', 'description'],
            $term,
            $page,
            $perPage,
            $orderBy,
            $direction
        );

        if ($page > $pagination['last_page']) {
            $pagination = $this->listService->search(
                'category',
                ['name', 'description'],
                $term,
                $pagination['last_page'],
                $perPage,
                $orderBy,
                $direction
            );
        }

        return $pagination;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllCategories(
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

        return $this->categoryModel->findAll($orderBy, $direction);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getCategoryById(int $id): ?array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de catégorie invalide.'
            );
        }

        return $this->categoryModel->findById($id);
    }

    /**
     * @param array<string, mixed> $data
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function createCategory(array $data): int
    {
        $cleanData = $this->validate($data);

        try {
            $id = $this->categoryModel->create($cleanData);
            $this->flash?->success('Catégorie ajoutée avec succès.');

            return $id;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'UNIQUE constraint failed') !== false
                || stripos($message, 'Duplicate entry') !== false
            ) {
                $friendly = 'Cette catégorie existe déjà.';
                $this->flash?->setOld($data);
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function updateCategory(int $id, array $data): bool
    {
        if (!$this->categoryModel->findById($id)) {
            $message = 'Catégorie introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $cleanData = $this->validate($data, $id);

        try {
            $updated = $this->categoryModel->update($id, $cleanData);
            if ($updated) {
                $this->flash?->success('Catégorie mise à jour avec succès.');
            }

            return $updated;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'UNIQUE constraint failed') !== false
                || stripos($message, 'Duplicate entry') !== false
            ) {
                $friendly = 'Une autre catégorie possède déjà ce nom.';
                $this->flash?->setOld($data);
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    public function deleteCategory(int $id): bool
    {
        if (!$this->categoryModel->findById($id)) {
            $message = 'Catégorie introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        try {
            $deleted = $this->categoryModel->delete($id);
            if ($deleted) {
                $this->flash?->success('Catégorie supprimée avec succès.');
            }

            return $deleted;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'FOREIGN KEY constraint failed') !== false
                || stripos($message, 'Cannot delete or update a parent row') !== false
            ) {
                $friendly = 'Impossible de supprimer cette catégorie : elle contient des produits.';
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array{name: string, description: string}
     * @throws ValidationException
     */
    private function validate(array $data, ?int $ignoreId = null): array
    {
        $validator = (new Validator($data, $this->db))
            ->required('name', 'Le nom de la catégorie')
            ->min('name', 2, 'Le nom de la catégorie')
            ->max('name', 100, 'Le nom de la catégorie')
            ->max('description', 500, 'La description');

        if ($this->db !== null) {
            $validator->unique('category', 'name', 'name', 'Ce nom de catégorie', $ignoreId);
        }

        if ($validator->fails()) {
            $errors = $validator->errors();
            $this->flash?->setErrors($errors);
            $this->flash?->setOld($data);
            $this->flash?->error('Veuillez corriger les erreurs du formulaire.');

            throw new ValidationException($errors);
        }

        return [
            'name' => trim((string) $data['name']),
            'description' => trim((string) ($data['description'] ?? '')),
        ];
    }
}