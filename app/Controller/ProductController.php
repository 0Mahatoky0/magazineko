<?php

namespace App\Controller;

use App\Model\Product;
use App\Model\Category;
use App\Service\ProductService;
use Flight;
use InvalidArgumentException;
use PDOException;

class ProductController
{
    private ProductService $productService;
    private Category $categoryModel;

    public function __construct()
    {
        $db = Flight::db();

        $productModel = new Product($db);
        $this->categoryModel = new Category($db);

        $this->productService = new ProductService(
            $productModel,
            $this->categoryModel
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
            'csrf_token' => $this->generateCsrfToken(),
            'error' => null
        ]);
    }

    public function create()
    {
        Flight::render('products/create.twig', [
            'categories' => $this->categoryModel->findAll(),
            'csrf_token' => $this->generateCsrfToken(),
            'errors' => [],
            'old' => []
        ]);
    }

    public function store()
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $userId = (int) Flight::session()->get('user_id');

            $this->productService->createProduct($_POST, $userId);

            Flight::redirect('/products');
        } catch (InvalidArgumentException $e) {
            Flight::render('products/create.twig', [
                'categories' => $this->categoryModel->findAll(),
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => [$e->getMessage()],
                'old' => $_POST
            ]);
        } catch (PDOException $e) {
            Flight::halt(500, 'Erreur lors de la création du produit.');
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
            'csrf_token' => $this->generateCsrfToken()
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
            'csrf_token' => $this->generateCsrfToken(),
            'errors' => []
        ]);
    }

    public function update($id)
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->productService->updateProduct((int) $id, $_POST);

            Flight::redirect('/products');
        } catch (InvalidArgumentException $e) {
            $product = $this->productService->getProductById((int) $id);

            if (!$product) {
                Flight::halt(404, 'Produit introuvable.');
                return;
            }

            foreach ([
                'category_id',
                'sku',
                'name',
                'description',
                'purchase_price',
                'selling_price',
                'stock_alert_threshold'
            ] as $field) {
                if (isset($_POST[$field])) {
                    $product[$field] = $_POST[$field];
                }
            }

            Flight::render('products/edit.twig', [
                'product' => $product,
                'categories' => $this->categoryModel->findAll(),
                'csrf_token' => $this->generateCsrfToken(),
                'errors' => [$e->getMessage()]
            ]);
        } catch (PDOException $e) {
            Flight::halt(500, 'Erreur lors de la modification du produit.');
        }
    }

    public function changeStatus($id)
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->productService->changeStatus((int) $id);
            Flight::redirect('/products');
        } catch (InvalidArgumentException $e) {
            Flight::halt(404, $e->getMessage());
        }
    }

    public function delete($id)
    {
        if (!$this->verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            Flight::halt(403, 'Jeton CSRF invalide.');
            return;
        }

        try {
            $this->productService->deleteProduct((int) $id);
            Flight::redirect('/products');
        } catch (InvalidArgumentException $e) {
            Flight::render('products/index.twig', [
                'products' => $this->productService->getAllProducts(),
                'order_by' => 'name',
                'order_direction' => 'ASC',
                'csrf_token' => $this->generateCsrfToken(),
                'error' => $e->getMessage()
            ]);
        } catch (PDOException $e) {
            Flight::halt(500, 'Erreur lors de la suppression du produit.');
        }
    }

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

    private function verifyCsrfToken(string $token): bool
    {
        $sessionToken = Flight::session()->get('csrf_token');

        return $sessionToken !== null
            && $token !== ''
            && hash_equals($sessionToken, $token);
    }
}
