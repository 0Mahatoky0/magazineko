<?php

namespace App\Service;

use App\Model\Category;
use RuntimeException;
use InvalidArgumentException;
use PDOException;

class CategoryService
{
    public const SORTABLE_COLUMNS = [
        'name',
        'description',
        'created_at',
    ];

    private Category $categoryModel;
    private ?ListService $listService;

    public function __construct(
        Category $categoryModel,
        ?ListService $listService = null
    )
    {
        $this->categoryModel = $categoryModel;
        $this->listService = $listService;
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

    public function getCategoryById(int $id): ?array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de catégorie invalide.'
            );
        }

        return $this->categoryModel->findById($id);
    }

    public function createCategory(array $data): int
    {
        $data = $this->validate($data);

        try {
            return $this->categoryModel->create($data);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                throw new InvalidArgumentException(
                    'Cette catégorie existe déjà.'
                );
            }

            throw $e;
        }
    }

    public function updateCategory(int $id, array $data): bool
    {
        if (!$this->categoryModel->findById($id)) {
            throw new InvalidArgumentException(
                'Catégorie introuvable.'
            );
        }

        $data = $this->validate($data);

        try {
            return $this->categoryModel->update($id, $data);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'UNIQUE constraint failed') !== false) {
                throw new InvalidArgumentException(
                    'Une autre catégorie possède déjà ce nom.'
                );
            }

            throw $e;
        }
    }

    public function deleteCategory(int $id): bool
    {
        if (!$this->categoryModel->findById($id)) {
            throw new InvalidArgumentException(
                'Catégorie introuvable.'
            );
        }

        try {
            return $this->categoryModel->delete($id);
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), 'FOREIGN KEY constraint failed') !== false) {
                throw new InvalidArgumentException(
                    'Impossible de supprimer cette catégorie : elle contient des produits.'
                );
            }

            throw $e;
        }
    }

    private function validate(array $data): array
    {
        $name = trim($data['name'] ?? '');
        $description = trim($data['description'] ?? '');

        if ($name === '') {
            throw new InvalidArgumentException(
                'Le nom de la catégorie est obligatoire.'
            );
        }

        return [
            'name' => $name,
            'description' => $description
        ];
    }
}
