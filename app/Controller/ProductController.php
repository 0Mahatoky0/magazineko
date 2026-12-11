<?php

namespace App\Controller;

use App\Model\Category;
use App\Model\Product;
use App\Service\Csrf;
use App\Service\Flash;
use App\Service\ProductService;
use App\Service\ValidationException;
use Flight;
use InvalidArgumentException;
use PDOException;

class ProductController
{
    private ProductService $productService;
    private Category $categoryModel;
    private Flash $flash;

    public function __construct(Flash $flash)
    {
        $this->flash = $flash;
        $db = Flight::db();

        $productModel = new Product($db);
        $this->categoryModel = new Category($db);

        $this->productService = new ProductService(
            $productModel,
            $this->categoryModel,
            $db,
            $this->flash
        );
    }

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
            && in_array($orderByValue, ProductService::SORTABLE_COLUMNS, true)
            ? $orderByValue
            : 'name';
        $directionValue = $query['direction'] ?? null;
        $direction = is_string($directionValue)
            && strtoupper($directionValue) === 'DESC'
            ? 'DESC'
            : 'ASC';
        $pagination = $this->productService->searchProducts(
            $search,
            $page,
            10,
            $orderBy,
            $direction
        );

        Flight::render('products/index.twig', [
            'products' => $pagination['data'],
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
        Flight::render('products/create.twig', [
            'categories' => $this->categoryModel->findAll(),
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
            'flash_errors' => $this->flash->consumeErrors(),
            'flash_old' => $this->flash->consumeOld(),
            'errors' => [],
            'old' => [],
        ]);
    }

    public function store()
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->getProductOldValues());

            Flight::redirect('/products/create');
            return;
        }

        try {
            $userId = (int) Flight::session()->get('user_id');

            $this->productService->createProduct($_POST, $userId);

            Flight::redirect('/products');
            return;
        } catch (ValidationException $e) {
            Flight::redirect('/products/create');
            return;
        } catch (InvalidArgumentException $e) {
            Flight::redirect('/products/create');
            return;
        } catch (PDOException $e) {
            error_log('[ProductController::store] ' . $e->getMessage());
            $this->flash->setOld($this->getProductOldValues());
            $this->flash->error('Erreur lors de la création du produit.');

            Flight::redirect('/products/create');
            return;
        }
    }

    public function show($id)
    {
        $product = $this->productService->getProductById((int) $id);

        if (!$product) {
            Flight::halt(404, 'Produit introuvable.');
            return;
        }

        Flight::render('products/show.twig', [
            'product' => $product,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
        ]);
    }

    public function edit($id)
    {
        $product = $this->productService->getProductById((int) $id);

        if (!$product) {
            Flight::halt(404, 'Produit introuvable.');
            return;
        }

        Flight::render('products/edit.twig', [
            'product' => $product,
            'categories' => $this->categoryModel->findAll(),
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
            $this->flash->setOld($this->getProductOldValues());

            Flight::redirect('/products/' . (int) $id . '/edit');
            return;
        }

        try {
            $this->productService->updateProduct((int) $id, $_POST);

            Flight::redirect('/products');
            return;
        } catch (ValidationException $e) {
            Flight::redirect('/products/' . (int) $id . '/edit');
            return;
        } catch (InvalidArgumentException $e) {
            Flight::redirect('/products/' . (int) $id . '/edit');
            return;
        } catch (PDOException $e) {
            error_log('[ProductController::update] ' . $e->getMessage());
            $this->flash->setOld($this->getProductOldValues());
            $this->flash->error('Erreur lors de la modification du produit.');

            Flight::redirect('/products/' . (int) $id . '/edit');
            return;
        }
    }

    public function changeStatus($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');

            Flight::redirect('/products');
            return;
        }

        try {
            $this->productService->changeStatus((int) $id);

            Flight::redirect('/products');
            return;
        } catch (InvalidArgumentException $e) {
            Flight::redirect('/products');
            return;
        } catch (PDOException $e) {
            error_log('[ProductController::changeStatus] ' . $e->getMessage());
            $this->flash->error('Erreur lors de la modification du statut du produit.');

            Flight::redirect('/products');
            return;
        }
    }

    public function delete($id)
    {
        if (!Csrf::verify($_POST['csrf_token'] ?? null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');

            Flight::redirect('/products');
            return;
        }

        try {
            $this->productService->deleteProduct((int) $id);

            Flight::redirect('/products');
            return;
        } catch (InvalidArgumentException $e) {
            $orderBy = 'name';
            $direction = 'ASC';
            Flight::render('products/index.twig', [
                'products' => $this->productService->getAllProducts($orderBy, $direction),
                'order_by' => $orderBy,
                'order_direction' => $direction,
                'csrf_token' => Csrf::token(),
                'error' => $e->getMessage()
            ]);
        } catch (PDOException $e) {
            error_log('[ProductController::delete] ' . $e->getMessage());
            $this->flash->error('Erreur lors de la suppression du produit.');

            Flight::redirect('/products');
            return;
        }
    }

    /**
     * @return array<string, string>
     */
    private function getProductOldValues(): array
    {
        return [
            'category_id' => $_POST['category_id'] ?? '',
            'sku' => $_POST['sku'] ?? '',
            'name' => $_POST['name'] ?? '',
            'description' => $_POST['description'] ?? '',
            'purchase_price' => $_POST['purchase_price'] ?? '',
            'selling_price' => $_POST['selling_price'] ?? '',
            'stock_alert_threshold' => $_POST['stock_alert_threshold'] ?? '',
            'initial_stock' => $_POST['initial_stock'] ?? '',
        ];
    }
}