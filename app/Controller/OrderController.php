<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Category;
use App\Model\Customer;
use App\Model\Product;
use App\Service\Csrf;
use App\Service\CustomerService;
use App\Service\Flash;
use App\Service\ListService;
use App\Service\OrderService;
use App\Service\ProductService;
use App\Service\ValidationException;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use Flight;
use InvalidArgumentException;
use PDO;
use PDOException;

class OrderController
{
    private Engine $app;
    private Session $session;
    private Flash $flash;
    private Category $categoryModel;
    private CustomerService $customerService;
    private ProductService $productService;
    private OrderService $orderService;

    public function __construct(Engine $app, SimplePdo $db, Session $session, Flash $flash)
    {
        $this->app = $app;
        $this->session = $session;
        $this->flash = $flash;

        $pdo = $this->resolvePdo($db);
        $listService = new ListService($db);
        $this->categoryModel = new Category($db);

        $this->customerService = new CustomerService(
            new Customer($db),
            $listService,
            $pdo,
            $this->flash
        );
        $this->productService = new ProductService(
            new Product($db),
            $this->categoryModel,
            $pdo,
            $this->flash
        );
        $this->orderService = new OrderService(
            $db,
            $this->customerService,
            $this->productService,
            $pdo,
            $this->flash,
            $listService
        );
    }

    public function index(): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $query = $this->app->request()->query;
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
            && in_array($orderByValue, OrderService::SORTABLE_COLUMNS, true)
            ? $orderByValue
            : 'created_at';
        $directionValue = $query['direction'] ?? null;
        $direction = is_string($directionValue)
            && strtoupper($directionValue) === 'ASC'
            ? 'ASC'
            : 'DESC';

        $statusValue = $query['status'] ?? '';
        $status = is_string($statusValue)
            && array_key_exists($statusValue, OrderService::STATUSES)
            ? $statusValue
            : '';
        $dateFrom = $this->dateFilter($query['date_from'] ?? '');
        $dateTo = $this->dateFilter($query['date_to'] ?? '');
        $categories = $this->categoryModel->findAll();
        $categoryValue = filter_var(
            $query['category_id'] ?? null,
            FILTER_VALIDATE_INT
        );
        $categoryId = $categoryValue !== false && $categoryValue !== null
            && $categoryValue > 0
            && $this->categoryModel->findById($categoryValue) !== null
            ? $categoryValue
            : null;

        $pagination = $this->orderService->searchOrders(
            $userId,
            $search,
            $page,
            10,
            $orderBy,
            $direction,
            $status !== '' ? $status : null,
            $dateFrom !== '' ? $dateFrom : null,
            $dateTo !== '' ? $dateTo : null,
            $categoryId
        );

        $this->app->render('orders/index', [
            'orders' => $pagination['data'],
            'pagination' => $pagination,
            'search' => $search,
            'order_by' => $orderBy,
            'order_direction' => $direction,
            'filter_status' => $status,
            'filter_date_from' => $dateFrom,
            'filter_date_to' => $dateTo,
            'filter_category_id' => $categoryId,
            'categories' => $categories,
            'current_user_id' => $userId,
            'is_manager' => $this->orderService->isManager($userId),
            'statuses' => OrderService::STATUSES,
            'user_statuses' => OrderService::USER_STATUSES,
            'payment_statuses' => OrderService::PAYMENT_STATUSES,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
            'flash_errors' => $this->flash->consumeErrors(),
            'flash_old' => $this->flash->consumeOld(),
        ]);
    }

    /**
     * @param mixed $value
     */
    private function dateFilter($value): string
    {
        if (!is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return '';
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : '';
    }

    public function create(): void
    {
        $this->renderForm('orders/create', [
            'customer_id' => '',
            'status' => 'PENDING',
            'payment_status' => 'UNPAID',
            'payment_method' => '',
            'items' => [[
                'product_id' => '',
                'quantity' => 1,
                'unit_price' => '',
            ]],
        ], []);
    }

    public function store(): void
    {
        $data = $this->requestData();
        if (!Csrf::verify(is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->formValues($data));
            $this->app->redirect('/orders/create');
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        try {
            $orderId = $this->orderService->createOrder($data, $userId);
            $this->app->redirect('/orders/' . $orderId);
        } catch (ValidationException $e) {
            $this->app->redirect('/orders/create');
        } catch (InvalidArgumentException $e) {
            $this->flash->setOld($this->formValues($data));
            $this->flash->error($e->getMessage());
            $this->app->redirect('/orders/create');
        } catch (PDOException $e) {
            error_log('[OrderController::store] ' . $e->getMessage());
            $this->flash->setOld($this->formValues($data));
            $this->flash->error('Erreur lors de la création de la commande.');
            $this->app->redirect('/orders/create');
        }
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $order = $this->orderService->getOrderById((int) $id, $userId);
        if (!$order) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $this->app->render('orders/show', [
            'order' => $order,
            'current_user_id' => $userId,
            'is_manager' => $this->orderService->isManager($userId),
            'statuses' => OrderService::STATUSES,
            'user_statuses' => OrderService::USER_STATUSES,
            'payment_statuses' => OrderService::PAYMENT_STATUSES,
            'payment_methods' => OrderService::PAYMENT_METHODS,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function changeStatus($id): void
    {
        $data = $this->requestData();
        if (!Csrf::verify(is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect('/orders/' . (int) $id);
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $status = $data['status'] ?? null;
        if (!is_string($status) || !array_key_exists($status, OrderService::USER_STATUSES)) {
            $this->flash->error('Sélectionne un statut de commande valide.');
            $this->app->redirect('/orders/' . (int) $id);
            return;
        }

        $orderId = (int) $id;
        try {
            $this->orderService->changeStatus($orderId, $userId, $status);
            $this->app->redirect('/orders/' . $orderId);
        } catch (InvalidArgumentException $e) {
            $this->app->redirect('/orders/' . $orderId);
        } catch (PDOException $e) {
            error_log('[OrderController::changeStatus] ' . $e->getMessage());
            $this->flash->error('Erreur lors de la modification du statut de la commande.');
            $this->app->redirect('/orders/' . $orderId);
        }
    }

    /**
     * @param string|int $id
     */
    public function cancel($id): void
    {
        $data = $this->requestData();
        if (!Csrf::verify(is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect('/orders/' . (int) $id);
            return;
        }

        $managerId = $this->currentUserId();
        if ($managerId === null) {
            return;
        }
        if (!$this->orderService->isManager($managerId)) {
            $this->flash->error('Annulation réservée au gestionnaire.');
            $this->app->redirect('/orders/' . (int) $id);
            return;
        }

        $orderId = (int) $id;
        if (!$this->orderService->getOrderById($orderId, $managerId)) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        try {
            $this->orderService->cancelOrder($orderId, $managerId);
            $this->app->redirect('/orders/' . $orderId);
        } catch (InvalidArgumentException $e) {
            $this->app->redirect('/orders/' . $orderId);
        } catch (PDOException $e) {
            error_log('[OrderController::cancel] ' . $e->getMessage());
            $this->flash->error('Erreur lors de l’annulation de la commande.');
            $this->app->redirect('/orders/' . $orderId);
        }
    }

    /**
     * @param string|int $id
     */
    public function edit($id): void
    {
        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $order = $this->orderService->getOrderById((int) $id, $userId);
        if (!$order) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        $this->renderForm('orders/edit', $order, []);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $orderId = (int) $id;
        $data = $this->requestData();
        if (!Csrf::verify(is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->flash->setOld($this->formValues($data));
            $this->app->redirect('/orders/' . $orderId . '/edit');
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $order = $this->orderService->getOrderById($orderId, $userId);
        if (!$order) {
            $this->app->halt(404, 'Commande introuvable.');
            return;
        }

        try {
            $this->orderService->updateOrder($orderId, $userId, $data);
            $this->app->redirect('/orders/' . $orderId);
        } catch (ValidationException $e) {
            $this->app->redirect('/orders/' . $orderId . '/edit');
        } catch (InvalidArgumentException $e) {
            $this->flash->setOld($this->formValues($data, $order));
            $this->flash->error($e->getMessage());
            $this->app->redirect('/orders/' . $orderId . '/edit');
        } catch (PDOException $e) {
            error_log('[OrderController::update] ' . $e->getMessage());
            $this->flash->setOld($this->formValues($data, $order));
            $this->flash->error('Erreur lors de la modification de la commande.');
            $this->app->redirect('/orders/' . $orderId . '/edit');
        }
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $data = $this->requestData();
        if (!Csrf::verify(is_string($data['csrf_token'] ?? null) ? $data['csrf_token'] : null)) {
            $this->flash->error('Votre session a expiré. Veuillez réessayer.');
            $this->app->redirect('/orders');
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        try {
            $this->orderService->deleteOrder((int) $id, $userId);
            $this->app->redirect('/orders');
        } catch (InvalidArgumentException $e) {
            $this->app->redirect('/orders');
        } catch (PDOException $e) {
            error_log('[OrderController::delete] ' . $e->getMessage());
            $this->flash->error('Erreur lors de la suppression de la commande.');
            $this->app->redirect('/orders');
        }
    }

    /**
     * @param array<string, mixed> $order
     * @param array<int, string> $errors
     */
    private function renderForm(string $template, array $order, array $errors): void
    {
        $flashErrors = $this->flash->consumeErrors();
        $flashOld = $this->flash->consumeOld();

        $mergedOrder = $order;
        if ($flashOld !== []) {
            $mergedOrder = array_merge($order, $this->formValues($flashOld, $order));
        }

        $this->app->render($template, [
            'order' => $mergedOrder,
            'customers' => $this->customerService->getAllCustomers(),
            'products' => $this->productService->getAllProducts(),
            'statuses' => OrderService::USER_STATUSES,
            'payment_statuses' => OrderService::PAYMENT_STATUSES,
            'payment_methods' => OrderService::PAYMENT_METHODS,
            'csrf_token' => Csrf::token(),
            'flash_messages' => $this->flash->consumeMessages(),
            'flash_errors' => $flashErrors,
            'flash_old' => $flashOld,
            'errors' => $errors,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requestData(): array
    {
        $data = $this->app->request()->data->getData();
        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $fallback
     * @return array<string, mixed>
     */
    private function formValues(array $data, array $fallback = []): array
    {
        return [
            'customer_id' => $data['customer_id'] ?? $fallback['customer_id'] ?? '',
            'status' => $data['status'] ?? $fallback['status'] ?? 'PENDING',
            'payment_status' => $data['payment_status']
                ?? $fallback['payment_status']
                ?? 'UNPAID',
            'payment_method' => $data['payment_method']
                ?? $fallback['payment_method']
                ?? '',
            'items' => $this->formItems(
                $data['items'] ?? null,
                $fallback['items'] ?? []
            ),
        ];
    }

    /**
     * @param mixed $submittedItems
     * @param mixed $fallback
     * @return array<int, array<string, string>>
     */
    private function formItems($submittedItems, $fallback): array
    {
        foreach ([$submittedItems, $fallback] as $source) {
            if (!is_array($source)) {
                continue;
            }

            $items = [];
            foreach ($source as $submittedItem) {
                if (!is_array($submittedItem)) {
                    continue;
                }

                $item = [];
                foreach (['product_id', 'quantity', 'unit_price'] as $field) {
                    $value = $submittedItem[$field] ?? '';
                    $item[$field] = is_scalar($value) ? (string) $value : '';
                }
                if (array_key_exists('id', $submittedItem)) {
                    $item['id'] = is_scalar($submittedItem['id'])
                        ? (string) $submittedItem['id']
                        : '';
                }
                $items[] = $item;
            }

            if ($items !== []) {
                return $items;
            }
        }

        return [[
            'product_id' => '',
            'quantity' => '1',
            'unit_price' => '',
        ]];
    }

    private function currentUserId(): ?int
    {
        $userId = filter_var($this->session->get('user_id'), FILTER_VALIDATE_INT);
        if ($userId === false || $userId <= 0) {
            $this->app->halt(401, 'Utilisateur non authentifié.');
            return null;
        }

        return $userId;
    }

    private function resolvePdo(SimplePdo $db): ?PDO
    {
        if ($db instanceof PDO) {
            return $db;
        }

        if (method_exists($db, 'getPdo')) {
            $native = $db->getPdo();
            if ($native instanceof PDO) {
                return $native;
            }
        }

        if (method_exists($db, 'pdo')) {
            $native = $db->pdo();
            if ($native instanceof PDO) {
                return $native;
            }
        }

        $flightDb = Flight::db();
        return $flightDb instanceof PDO ? $flightDb : null;
    }
}
