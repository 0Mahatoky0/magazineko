<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Category;
use App\Model\Customer;
use App\Model\Product;
use App\Service\CustomerService;
use App\Service\ListService;
use App\Service\OrderService;
use App\Service\ProductService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use InvalidArgumentException;
use PDOException;

class OrderController
{
    /** @var Engine */
    private $app;

    private Session $session;
    private CustomerService $customerService;
    private ProductService $productService;
    private OrderService $orderService;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->session = $session;

        $this->customerService = new CustomerService(
            new Customer($db),
            new ListService($db)
        );
        $this->productService = new ProductService(
            new Product($db),
            new Category($db)
        );
        $this->orderService = new OrderService(
            $db,
            $this->customerService,
            $this->productService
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

        $pagination = $this->orderService->searchOrders(
            $userId,
            $search,
            $page,
            10,
            $orderBy,
            $direction
        );

        $this->app->render('orders/index', [
            'orders' => $pagination['data'],
            'pagination' => $pagination,
            'search' => $search,
            'order_by' => $orderBy,
            'order_direction' => $direction,
            'current_user_id' => $userId,
            'is_manager' => $this->orderService->isManager($userId),
            'statuses' => OrderService::STATUSES,
            'user_statuses' => OrderService::USER_STATUSES,
            'payment_statuses' => OrderService::PAYMENT_STATUSES,
            'csrf_token' => $this->generateCsrfToken(),
        ]);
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
        if (!$this->verifyCsrfToken($data['csrf_token'] ?? null)) {
            $this->app->halt(403, 'Jeton CSRF invalide.');
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        try {
            $orderId = $this->orderService->createOrder($data, $userId);
            $this->app->redirect('/orders/' . $orderId);
        } catch (InvalidArgumentException $e) {
            $this->renderForm('orders/create', $this->formValues($data), [$e->getMessage()]);
        } catch (PDOException $e) {
            $this->app->halt(500, 'Erreur lors de la création de la commande.');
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
            'payment_statuses' => OrderService::PAYMENT_STATUSES,
            'payment_methods' => OrderService::PAYMENT_METHODS,
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function changeStatus($id): void
    {
        $data = $this->requestData();
        if (!$this->verifyCsrfToken($data['csrf_token'] ?? null)) {
            $this->app->halt(403, 'Jeton CSRF invalide.');
            return;
        }

        $userId = $this->currentUserId();
        if ($userId === null) {
            return;
        }

        $status = $data['status'] ?? null;
        if (!is_string($status) || !array_key_exists($status, OrderService::USER_STATUSES)) {
            $this->app->halt(400, 'Sélectionne un statut de commande valide.');
            return;
        }

        $orderId = (int) $id;
        try {
            $this->orderService->changeStatus($orderId, $userId, $status);
            $this->app->redirect('/orders/' . $orderId);
        } catch (InvalidArgumentException $e) {
            $this->app->halt(404, $e->getMessage());
        } catch (PDOException $e) {
            $this->app->halt(500, 'Erreur lors de la modification du statut de la commande.');
        }
    }

    /**
     * @param string|int $id
     */
    public function cancel($id): void
    {
        $data = $this->requestData();
        if (!$this->verifyCsrfToken($data['csrf_token'] ?? null)) {
            $this->app->halt(403, 'Jeton CSRF invalide.');
            return;
        }

        $managerId = $this->currentUserId();
        if ($managerId === null) {
            return;
        }
        if (!$this->orderService->isManager($managerId)) {
            $this->app->halt(403, 'Annulation réservée au gestionnaire.');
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
            $this->app->halt(409, $e->getMessage());
        } catch (PDOException $e) {
            $this->app->halt(500, 'Erreur lors de l’annulation de la commande.');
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
        if (!$this->verifyCsrfToken($data['csrf_token'] ?? null)) {
            $this->app->halt(403, 'Jeton CSRF invalide.');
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
        } catch (InvalidArgumentException $e) {
            $this->renderForm(
                'orders/edit',
                array_merge($order, $this->formValues($data)),
                [$e->getMessage()]
            );
        } catch (PDOException $e) {
            $this->app->halt(500, 'Erreur lors de la modification de la commande.');
        }
    }

    /**
     * @param string|int $id
     */
    public function delete($id): void
    {
        $data = $this->requestData();
        if (!$this->verifyCsrfToken($data['csrf_token'] ?? null)) {
            $this->app->halt(403, 'Jeton CSRF invalide.');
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
            $this->app->halt(404, $e->getMessage());
        } catch (PDOException $e) {
            $this->app->halt(
                409,
                'Cette commande ne peut pas être supprimée car elle possède des mouvements de stock associés.'
            );
        }
    }

    /**
     * @param array<string, mixed> $order
     * @param array<int, string> $errors
     */
    private function renderForm(string $template, array $order, array $errors): void
    {
        $this->app->render($template, [
            'order' => $order,
            'customers' => $this->customerService->getAllCustomers(),
            'products' => $this->productService->getAllProducts(),
            'statuses' => OrderService::USER_STATUSES,
            'payment_statuses' => OrderService::PAYMENT_STATUSES,
            'payment_methods' => OrderService::PAYMENT_METHODS,
            'csrf_token' => $this->generateCsrfToken(),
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

    private function generateCsrfToken(): string
    {
        $token = $this->session->get('csrf_token');
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set('csrf_token', $token);
        }

        return $token;
    }

    /**
     * @param mixed $token
     */
    private function verifyCsrfToken($token): bool
    {
        $sessionToken = $this->session->get('csrf_token');

        return is_string($token)
            && is_string($sessionToken)
            && $token !== ''
            && hash_equals($sessionToken, $token);
    }
}
