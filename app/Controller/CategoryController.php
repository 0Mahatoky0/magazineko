<?php

namespace App\Controller;

use App\Model\Category;
use App\Service\CategoryService;
use App\Service\ListService;
use Flight;
use InvalidArgumentException;
use PDOException;

class CategoryController
{
    private CategoryService $categoryService;

    public function __construct()
    {
        $db = Flight::db();
        $categoryModel = new Category($db);
        $this->categoryService = new CategoryService(
            $categoryModel,
            new ListService($db)
        );
    }

    /**
     * Affiche toutes les catégories.
     */
    public function index()
    {
        $query = Flight::request()->query;
        $searchValue = $query['search'] ?? '';
        $search = is_string($searchValue) ? trim($searchValue) : '';
        $requestedPage = filter_var(
            $query['page'] ?? 1,
            FILTER_VALIDATE_INT
        );
        $maxPage = intdiv(PHP_INT_MAX, 10) + 1;
        $page = $requestedPage !== false
            && $requestedPage > 0
            && $requestedPage <= $maxPage
            ? $requestedPage
            : 1;

        $orderByValue = $query['order_by'] ?? null;
        $orderBy = is_string($orderByValue)
            && in_array($orderByValue, CategoryService::SORTABLE_COLUMNS, true)
            ? $orderByValue
            : 'name';
        $directionValue = $query['direction'] ?? null;
        $direction = is_string($directionValue)
            && strtoupper($directionValue) === 'DESC'
            ? 'DESC'
            : 'ASC';
        $pagination = $this->categoryService->searchCategories(
            $search,
            $page,
            10,
            $orderBy,
            $direction
        );

        Flight::render('categories/index.twig', [
            'categories' => $pagination['data'],
            'pagination' => $pagination,
            'search' => $search,
            'order_by' => $orderBy,
            'order_direction' => $direction,
            'csrf_token' => $this->generateCsrfToken(),
            'error' => null
        ]);
    }

    /**
     * Affiche le formulaire de création.
     */
    public function create()
    {
        Flight::render('categories/create.twig', [
            'csrf_token' => $this->generateCsrfToken(),
            'errors' => []
        ]);
    }

    /**
     * Affiche les détails d'une catégorie.
     */
    public function show(string $id): void
    {
        $category = $this->categoryService->getCategoryById((int) $id);

        if (!$category) {
            Flight::halt(404, 'Catégorie introuvable.');
            return;
        }

        Flight::render('categories/show.twig', [
            'category' => $category,
            'csrf_token' => $this->generateCsrfToken()
        ]);
    }

    /**
     * Enregistre une catégorie.
     */
    public function store()
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->categoryService->createCategory($_POST);

            Flight::redirect('/categories');
        } catch (InvalidArgumentException $e) {
            Flight::render('categories/create.twig', [
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => [$e->getMessage()],
                'old' => $_POST
            ]);
        } catch (PDOException $e) {
            Flight::halt(500, 'Une erreur est survenue lors de la création de la catégorie.');
        }
    }

    /**
     * Affiche le formulaire de modification.
     */
    public function edit($id)
    {
        $category = $this->categoryService->getCategoryById((int) $id);

        if (!$category) {
            Flight::halt(404, 'Catégorie introuvable.');
            return;
        }

        Flight::render('categories/edit.twig', [
            'category' => $category,
            'csrf_token' => $this->generateCsrfToken(),
            'errors' => []
        ]);
    }

    /**
     * Met à jour une catégorie.
     */
    public function update($id)
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->categoryService->updateCategory((int) $id, $_POST);

            Flight::redirect('/categories');
        } catch (InvalidArgumentException $e) {
            $category = $this->categoryService->getCategoryById((int) $id);

            if (!$category) {
                Flight::halt(404, 'Catégorie introuvable.');
                return;
            }

            $category['name'] = $_POST['name'] ?? $category['name'];
            $category['description'] = $_POST['description'] ?? $category['description'];

            Flight::render('categories/edit.twig', [
                'category' => $category,
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => [$e->getMessage()]
            ]);
        } catch (PDOException $e) {
            Flight::halt(500, 'Une erreur est survenue lors de la modification de la catégorie.');
        }
    }

    /**
     * Supprime une catégorie.
     */
    public function delete($id)
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->categoryService->deleteCategory((int) $id);

            Flight::redirect('/categories');
        } catch (InvalidArgumentException $e) {
            Flight::render('categories/index.twig', [
                'categories' => $this->categoryService->getAllCategories(),
                'order_by' => 'name',
                'order_direction' => 'ASC',
                'csrf_token' => $this->generateCsrfToken(),
                'error' => $e->getMessage()
            ]);
        } catch (PDOException $e) {
            Flight::halt(500, 'Une erreur est survenue lors de la suppression de la catégorie.');
        }
    }

    /**
     * Génère un jeton CSRF.
     */
    private function generateCsrfToken(): string
    {
        $session = Flight::session();
        $token = $session->get('csrf_token');

        if (!$token) {
            $token = bin2hex(random_bytes(32));
            $session->set('csrf_token', $token);
        }

        return $token;
    }

    /**
     * Vérifie le jeton CSRF.
     */
    private function verifyCsrfToken(string $token): bool
    {
        $sessionToken = Flight::session()->get('csrf_token');

        return $sessionToken !== null
            && $token !== ''
            && hash_equals($sessionToken, $token);
    }
}
