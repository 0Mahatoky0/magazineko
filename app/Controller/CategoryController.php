<?php

namespace App\Controller;

use App\Model\Category;
use App\Service\CategoryService;
use App\Service\Csrf;
use App\Service\Flash;
use App\Service\ListService;
use App\Service\ValidationException;
use Flight;
use InvalidArgumentException;
use PDOException;

class CategoryController
{
    private CategoryService $categoryService;
    private Flash $flash;

    public function __construct(Flash $flash)
    {
        $this->flash = $flash;
        $db = Flight::db();
        $categoryModel = new Category($db);
        $this->categoryService = new CategoryService(
            $categoryModel,
            new ListService($db),
            $db,
            $this->flash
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
            'csrf_token' => Csrf::token(),
            'error' => null
        ]);
    }

    public function create()
    {
        Flight::render('categories/create.twig', [
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
            'flash_errors' => $this->flash->consumeErrors(),
            'flash_old' => $this->flash->consumeOld(),
            'errors' => [],
        ]);
    }

    public function show(string $id): void
    {
        $category = $this->categoryService->getCategoryById((int) $id);

        if (!$category) {
            Flight::halt(404, 'Catégorie introuvable.');
            return;
        }

        Flight::render('categories/show.twig', [
            'category' => $category,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
        ]);
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->getCategoryOldValues());

            Flight::redirect('/categories/create');
            return;
        }

        try {
            $this->categoryService->createCategory($_POST);

            Flight::redirect('/categories');
            return;
        } catch (ValidationException $e) {
            Flight::redirect('/categories/create');
            return;
        } catch (InvalidArgumentException $e) {
            Flight::redirect('/categories/create');
            return;
        } catch (PDOException $e) {
            error_log('[CategoryController::store] ' . $e->getMessage());
            $this->flash->setOld($this->getCategoryOldValues());
            $this->flash->error('Une erreur technique est survenue lors de la création de la catégorie.');

            Flight::redirect('/categories/create');
            return;
        }
    }

    public function edit($id)
    {
        $category = $this->categoryService->getCategoryById((int) $id);

        if (!$category) {
            Flight::halt(404, 'Catégorie introuvable.');
            return;
        }

        Flight::render('categories/edit.twig', [
            'category' => $category,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
            'flash_errors' => $this->flash->consumeErrors(),
            'flash_old' => $this->flash->consumeOld(),
            'errors' => [],
        ]);
    }

    public function update($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->getCategoryOldValues());

            Flight::redirect("/categories/{$id}/edit");
            return;
        }

        try {
            $this->categoryService->updateCategory((int) $id, $_POST);

            Flight::redirect('/categories');
            return;
        } catch (ValidationException $e) {
            Flight::redirect("/categories/{$id}/edit");
            return;
        } catch (InvalidArgumentException $e) {
            Flight::redirect("/categories/{$id}/edit");
            return;
        } catch (PDOException $e) {
            error_log('[CategoryController::update] ' . $e->getMessage());
            $this->flash->setOld($this->getCategoryOldValues());
            $this->flash->error('Une erreur technique est survenue lors de la modification de la catégorie.');

            Flight::redirect("/categories/{$id}/edit");
            return;
        }
    }

    public function delete($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');

            Flight::redirect('/categories');
            return;
        }

        try {
            $this->categoryService->deleteCategory((int) $id);

            Flight::redirect('/categories');
            return;
        } catch (InvalidArgumentException $e) {
            $orderBy = 'name';
            $direction = 'ASC';
            $pagination = $this->categoryService->searchCategories(
                '',
                1,
                10,
                $orderBy,
                $direction
            );
            Flight::render('categories/index.twig', [
                'categories' => $pagination['data'],
                'pagination' => $pagination,
                'search' => '',
                'order_by' => $orderBy,
                'order_direction' => $direction,
                'csrf_token' => Csrf::token(),
                'error' => $e->getMessage()
            ]);
        } catch (PDOException $e) {
            error_log('[CategoryController::delete] ' . $e->getMessage());
            $this->flash->error('Une erreur technique est survenue lors de la suppression de la catégorie.');

            Flight::redirect('/categories');
            return;
        }
    }

    private function getCategoryOldValues(): array
    {
        return [
            'name' => $_POST['name'] ?? '',
            'description' => $_POST['description'] ?? '',
        ];
    }
}