<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Order;
use App\Model\OrderItem;
use App\Model\OrderStatusHistory;
use App\Model\User;
use flight\database\SimplePdo;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

class OrderService
{
    public const SORTABLE_COLUMNS = [
        'order_number',
        'customer',
        'status',
        'payment_status',
        'total_amount',
        'created_at',
    ];

    public const STATUSES = [
        'PENDING' => 'En attente',
        'CONFIRMED' => 'Confirmée',
        'COMPLETED' => 'Terminée',
        'CANCELLED' => 'Annulée',
    ];

    public const USER_STATUSES = [
        'PENDING' => 'En attente',
        'CONFIRMED' => 'Confirmée',
        'COMPLETED' => 'Terminée',
    ];

    public const PAYMENT_STATUSES = [
        'UNPAID' => 'Non payée',
        'PAID' => 'Payée',
    ];

    public const PAYMENT_METHODS = [
        'CASH' => 'Espèces',
        'MOBILE_MONEY' => 'Mobile money',
        'BANK_TRANSFER' => 'Virement bancaire',
        'BANK_CARD' => 'Carte bancaire',
    ];

    private PDO|SimplePdo $db;
    private Order $orderModel;
    private OrderItem $orderItemModel;
    private OrderStatusHistory $orderStatusHistoryModel;
    private CustomerService $customerService;
    private ProductService $productService;
    private ?Flash $flash;
    private ?ListService $listService;

    public function __construct(
        PDO|SimplePdo $db,
        CustomerService $customerService,
        ProductService $productService,
        ?PDO $pdo = null,
        ?Flash $flash = null,
        ?ListService $listService = null
    ) {
        $this->db = $db;
        $this->orderModel = new Order($db);
        $this->orderItemModel = new OrderItem($db);
        $this->orderStatusHistoryModel = new OrderStatusHistory($db);
        $this->customerService = $customerService;
        $this->productService = $productService;
        $this->flash = $flash;
        $this->listService = $listService
            ?? ($pdo !== null ? new ListService($pdo) : null);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAllOrders(
        int $userId,
        ?string $orderBy = null,
        string $direction = 'DESC'
    ): array
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Utilisateur invalide.');
        }

        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true)) {
            $orderBy = 'created_at';
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }

        $ownerId = $this->isManager($userId) ? null : $userId;
        $orders = [];
        foreach (
            $this->orderModel->findAllWithDetails($ownerId, $orderBy, $direction)
            as $order
        ) {
            $orders[] = $order->getData();
        }

        return $orders;
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function searchOrders(
        int $userId,
        string $term = '',
        int $page = 1,
        int $perPage = 10,
        ?string $orderBy = null,
        string $direction = 'DESC',
        ?string $status = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?int $categoryId = null
    ): array {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Utilisateur invalide.');
        }

        if (
            $page < 1
            || $perPage < 1
            || $perPage > 100
            || ($page - 1) > intdiv(PHP_INT_MAX, $perPage)
        ) {
            throw new InvalidArgumentException('Pagination de commandes invalide.');
        }

        $orderColumns = [
            'order_number' => 'sales_order.order_number',
            'customer' => 'customer.last_name',
            'status' => 'sales_order.status',
            'payment_status' => 'sales_order.payment_status',
            'total_amount' => 'sales_order.total_amount',
            'created_at' => 'sales_order.created_at',
        ];
        if ($orderBy === null || !isset($orderColumns[$orderBy])) {
            $orderBy = 'created_at';
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }

        if (
            ($status !== null && !array_key_exists($status, self::STATUSES))
            || ($categoryId !== null && $categoryId <= 0)
        ) {
            throw new InvalidArgumentException('Filtres de commandes invalides.');
        }

        $ownerId = $this->isManager($userId) ? null : $userId;
        if ($this->listService === null) {
            throw new RuntimeException('Le service de liste des commandes n’est pas configuré.');
        }

        $joins = [
            [
                'table' => 'customer',
                'left' => 'customer.id',
                'right' => 'sales_order.customer_id',
            ],
            [
                'table' => 'user',
                'alias' => 'app_user',
                'left' => 'app_user.id',
                'right' => 'sales_order.user_id',
            ],
        ];
        $filters = [];
        if ($ownerId !== null) {
            $filters[] = [
                'column' => 'sales_order.user_id',
                'operator' => '=',
                'value' => $ownerId,
            ];
        }
        if ($status !== null) {
            $filters[] = [
                'column' => 'sales_order.status',
                'operator' => '=',
                'value' => $status,
            ];
        }
        if ($dateFrom !== null) {
            $filters[] = [
                'column' => 'sales_order.created_at',
                'operator' => '>=',
                'value' => $dateFrom . ' 00:00:00',
            ];
        }
        if ($dateTo !== null) {
            $filters[] = [
                'column' => 'sales_order.created_at',
                'operator' => '<=',
                'value' => $dateTo . ' 23:59:59',
            ];
        }
        if ($categoryId !== null) {
            $joins[] = [
                'table' => 'order_item',
                'left' => 'order_item.order_id',
                'right' => 'sales_order.id',
            ];
            $joins[] = [
                'table' => 'product',
                'left' => 'product.id',
                'right' => 'order_item.product_id',
            ];
            $filters[] = [
                'column' => 'product.category_id',
                'operator' => '=',
                'value' => $categoryId,
            ];
        }

        // Plusieurs lignes peuvent appartenir à la catégorie d’une même commande.
        return $this->listService->search(
            'sales_order',
            [
                'sales_order.order_number',
                'customer.customer_code',
                'customer.first_name',
                'customer.last_name',
                'app_user.username',
                'sales_order.status',
                'sales_order.payment_status',
            ],
            $term,
            $page,
            $perPage,
            $orderColumns[$orderBy],
            $direction,
            [
                'joins' => $joins,
                'filters' => $filters,
                'select' => [
                    'sales_order.*',
                    'customer.customer_code',
                    'customer.last_name',
                    'customer.first_name AS customer_first_name',
                    'customer.last_name AS customer_last_name',
                    'app_user.username',
                ],
                'distinct' => true,
                'count_column' => 'sales_order.id',
                'clamp_page' => true,
                'order_by_secondary' => 'sales_order.id',
            ]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getOrderById(int $id, int $userId): ?array
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Identifiant de commande invalide.');
        }

        $order = $this->isManager($userId)
            ? $this->orderModel->findWithDetails($id)
            : $this->findOrderForUser($id, $userId);
        if (!$order) {
            return null;
        }

        $data = $order->getData();
        $data['items'] = [];
        foreach ($this->orderItemModel->findForOrder($id) as $item) {
            $data['items'][] = $item->getData();
        }
        $data['status_history'] = [];
        foreach ($this->orderStatusHistoryModel->findForOrder($id) as $history) {
            $data['status_history'][] = $history->getData();
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function createOrder(array $data, int $userId): int
    {
        if ($userId <= 0) {
            $message = 'Utilisateur invalide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $user = new User($this->db);
        $user->find($userId);
        if (!$user->isHydrated()) {
            $message = 'Utilisateur introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $header = $this->validateHeader($data, true);
        $items = $this->normalizeItems($data, $data['items'] ?? null, []);
        $total = $this->calculateTotal($data, $items);

        $this->orderModel->reset();

        $orderId = (int) $this->orderModel->transaction(function () use (
            $header,
            $items,
            $total,
            $userId
        ): int {
            $this->orderModel->copyFrom([
                'order_number' => 'TEMP-' . bin2hex(random_bytes(8)),
                'customer_id' => $header['customer_id'],
                'user_id' => $userId,
                'status' => $header['status'],
                'payment_status' => $header['payment_status'],
                'payment_method' => $header['payment_method'],
                'total_amount' => $total,
            ])->insert();

            $id = (int) $this->orderModel->id;
            $this->orderModel->updateAttribute(
                'order_number',
                sprintf('CMD-%06d', $id)
            );
            $this->recordStatusHistory($id, null, $header['status'], $userId);
            $this->insertItems($id, $items);

            return $id;
        });

        $this->flash?->success('Commande créée avec succès.');

        return $orderId;
    }

    /**
     * @param array<string, mixed> $data
     * @throws ValidationException
     * @throws InvalidArgumentException
     */
    public function updateOrder(int $id, int $userId, array $data): bool
    {
        $order = $this->findOrderForUser($id, $userId);
        if (!$order) {
            $message = 'Commande introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $existingItems = $this->orderItemModel->findForOrder($id);
        $header = $this->validateHeader($data, false);
        $items = $this->normalizeItems($data, $data['items'] ?? null, $existingItems);
        $total = $this->calculateTotal($data, $items);
        $previousStatus = (string) $order->status;

        $updated = (bool) $order->transaction(function () use (
            $order,
            $id,
            $userId,
            $header,
            $items,
            $total,
            $previousStatus
        ): bool {
            $order->copyFrom([
                'customer_id' => $header['customer_id'],
                'status' => $header['status'],
                'payment_status' => $header['payment_status'],
                'payment_method' => $header['payment_method'],
                'total_amount' => $total,
                'updated_at' => date('Y-m-d H:i:s'),
            ])->update();

            if ($previousStatus !== $header['status']) {
                $this->recordStatusHistory(
                    $id,
                    $previousStatus,
                    $header['status'],
                    $userId
                );
            }

            $this->replaceItems($id, $items);

            return true;
        });

        if ($updated) {
            $this->flash?->success('Commande mise à jour avec succès.');
        }

        return $updated;
    }

    public function deleteOrder(int $id, int $userId): bool
    {
        $order = $this->findOrderForUser($id, $userId);
        if (!$order) {
            $message = 'Commande introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        try {
            $deleted = $order->delete();
            if ($deleted) {
                $this->flash?->success('Commande supprimée avec succès.');
            }

            return $deleted;
        } catch (PDOException $e) {
            $message = $e->getMessage();
            if (
                $e->getCode() === '23000'
                || stripos($message, 'FOREIGN KEY constraint failed') !== false
                || stripos($message, 'Cannot delete or update a parent row') !== false
            ) {
                $friendly = 'Cette commande ne peut pas être supprimée car elle possède des mouvements de stock associés.';
                $this->flash?->error($friendly);

                throw new InvalidArgumentException($friendly);
            }

            throw $e;
        }
    }

    public function changeStatus(int $id, int $userId, string $status): bool
    {
        if ($status === 'CANCELLED') {
            $message = 'Seul un gestionnaire peut annuler une commande.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }
        if (!array_key_exists($status, self::USER_STATUSES)) {
            $message = 'Sélectionne un statut de commande valide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $order = $this->findOrderForUser($id, $userId);
        if (!$order) {
            $message = 'Commande introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $previousStatus = (string) $order->status;
        if ($previousStatus === $status) {
            return true;
        }

        $updated = (bool) $order->transaction(function () use (
            $order,
            $id,
            $userId,
            $previousStatus,
            $status
        ): bool {
            $order->copyFrom([
                'status' => $status,
                'updated_at' => date('Y-m-d H:i:s'),
            ])->update();

            $this->recordStatusHistory($id, $previousStatus, $status, $userId);

            return true;
        });

        if ($updated) {
            $this->flash?->success('Statut de la commande mis à jour.');
        }

        return $updated;
    }

    public function cancelOrder(int $id, int $managerId): bool
    {
        if ($id <= 0) {
            $message = 'Identifiant de commande invalide.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }
        if (!$this->isManager($managerId)) {
            $message = 'Annulation réservée au gestionnaire.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $order = $this->orderModel->findWithDetails($id);
        if (!$order) {
            $message = 'Commande introuvable.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $previousStatus = (string) $order->status;
        if (!in_array($previousStatus, ['PENDING', 'CONFIRMED'], true)) {
            $message = 'Seules les commandes en attente ou confirmées peuvent être annulées.';
            $this->flash?->error($message);

            throw new InvalidArgumentException($message);
        }

        $cancelled = (bool) $order->transaction(function () use (
            $order,
            $id,
            $managerId,
            $previousStatus
        ): bool {
            $order->copyFrom([
                'status' => 'CANCELLED',
                'updated_at' => date('Y-m-d H:i:s'),
            ])->update();

            $this->recordStatusHistory(
                $id,
                $previousStatus,
                'CANCELLED',
                $managerId
            );

            return true;
        });

        if ($cancelled) {
            $this->flash?->success('Commande annulée.');
        }

        return $cancelled;
    }

    public function isManager(int $userId): bool
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Utilisateur invalide.');
        }

        $statement = $this->db->prepare(
            'SELECT app_role.name
             FROM `user` AS app_user
             INNER JOIN role AS app_role ON app_role.id = app_user.role_id
             WHERE app_user.id = :user_id
             LIMIT 1'
        );
        if ($statement === false) {
            throw new RuntimeException('Impossible de vérifier le rôle utilisateur.');
        }

        $statement->execute(['user_id' => $userId]);

        return $statement->fetchColumn() === 'MANAGER';
    }

    private function recordStatusHistory(
        int $orderId,
        ?string $oldStatus,
        string $newStatus,
        int $userId
    ): void {
        $this->orderStatusHistoryModel->reset();
        $this->orderStatusHistoryModel->copyFrom([
            'order_id' => $orderId,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'user_id' => $userId,
        ])->insert();
    }

    private function findOrderForUser(int $id, int $userId): ?Order
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Identifiant de commande invalide.');
        }

        if ($userId <= 0) {
            throw new InvalidArgumentException('Utilisateur invalide.');
        }

        return $this->orderModel->findWithDetails($id, $userId);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{customer_id: int, status: string, payment_status: string, payment_method: string|null}
     * @throws ValidationException
     */
    private function validateHeader(array $data, bool $isCreating = false): array
    {
        $validator = (new Validator($data, $this->db))
            ->required('customer_id', 'Le client')
            ->numeric('customer_id', 'Le client')
            ->minValue('customer_id', 1, 'Le client');

        if (!$isCreating) {
            $validator
                ->required('status', 'Le statut')
                ->required('payment_status', 'Le statut de paiement');
        }

        if ($validator->fails()) {
            $this->failValidation($data, $validator->errors());
        }

        $customerId = (int) $data['customer_id'];
        if (!$this->customerService->getCustomerById($customerId)) {
            $this->failValidation($data, [
                'customer_id' => ['Le client sélectionné est introuvable.'],
            ]);
        }

        $status = 'PENDING';
        if (!$isCreating) {
            $status = $data['status'] ?? '';
            if ($status === 'CANCELLED') {
                $this->failValidation($data, [
                    'status' => ['Seul un gestionnaire peut annuler une commande.'],
                ]);
            }
            if (!is_string($status) || !array_key_exists($status, self::USER_STATUSES)) {
                $this->failValidation($data, [
                    'status' => ['Sélectionne un statut de commande valide.'],
                ]);
            }
        }

        $paymentStatus = 'UNPAID';
        if (!$isCreating) {
            $paymentStatus = $data['payment_status'] ?? '';
            if (
                !is_string($paymentStatus)
                || !array_key_exists($paymentStatus, self::PAYMENT_STATUSES)
            ) {
                $this->failValidation($data, [
                    'payment_status' => ['Sélectionne un statut de paiement valide.'],
                ]);
            }
        }

        $paymentMethod = $isCreating ? '' : ($data['payment_method'] ?? '');
        if (!is_string($paymentMethod)) {
            $this->failValidation($data, [
                'payment_method' => ['Sélectionne un mode de paiement valide.'],
            ]);
        }

        if ($paymentStatus === 'PAID') {
            if (!array_key_exists($paymentMethod, self::PAYMENT_METHODS)) {
                $this->failValidation($data, [
                    'payment_method' => ['Un mode de paiement est obligatoire pour une commande payée.'],
                ]);
            }
        } else {
            $paymentMethod = '';
        }

        return [
            'customer_id' => $customerId,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'payment_method' => $paymentMethod !== '' ? $paymentMethod : null,
        ];
    }

    /**
     * @param array<string, mixed> $rawData
     * @param mixed $submittedItems
     * @param array<int, OrderItem> $existingItems
     * @return array<int, array{product_id: int, product_name: string, quantity: int, unit_price: int}>
     * @throws ValidationException
     */
    private function normalizeItems(array $rawData, $submittedItems, array $existingItems): array
    {
        if (!is_array($submittedItems)) {
            $this->failValidation($rawData, [
                'items' => ['Ajoute au moins une ligne de commande.'],
            ]);
        }

        /** @var array<int, array<string, mixed>> $existingById */
        $existingById = [];
        foreach ($existingItems as $existingItem) {
            $existingById[(int) $existingItem->id] = $existingItem->getData();
        }

        $normalized = [];
        $usedItemIds = [];
        $usedProductIds = [];

        foreach ($submittedItems as $line) {
            if (!is_array($line)) {
                $this->failValidation($rawData, [
                    'items' => ['Une ligne de commande est invalide.'],
                ]);
            }

            $productValue = $line['product_id'] ?? '';
            $itemIdValue = $line['id'] ?? '';

            if ($productValue === '' && $itemIdValue === '') {
                continue;
            }

            $productId = $this->positiveIntegerOrFail(
                $rawData,
                $productValue,
                'items',
                'Sélectionne un produit valide pour chaque ligne.'
            );
            $quantity = $this->positiveIntegerOrFail(
                $rawData,
                $line['quantity'] ?? null,
                'items',
                'La quantité doit être un entier supérieur à zéro.'
            );

            $existing = null;
            if ($itemIdValue !== '') {
                $itemId = $this->positiveIntegerOrFail(
                    $rawData,
                    $itemIdValue,
                    'items',
                    'Une ligne de commande est invalide.'
                );
                if (!isset($existingById[$itemId]) || isset($usedItemIds[$itemId])) {
                    $this->failValidation($rawData, [
                        'items' => ['Une ligne ne correspond pas à cette commande.'],
                    ]);
                }

                $usedItemIds[$itemId] = true;
                $existing = $existingById[$itemId];
            }

            if (isset($usedProductIds[$productId])) {
                $this->failValidation($rawData, [
                    'items' => ['Un même produit ne peut apparaître qu’une fois dans une commande.'],
                ]);
            }
            $usedProductIds[$productId] = true;

            $product = $this->productService->getProductById($productId);
            if (!$product) {
                $this->failValidation($rawData, [
                    'items' => ['Un produit sélectionné est introuvable.'],
                ]);
            }

            $sameProduct = $existing !== null
                && (int) $existing['product_id'] === $productId;
            $unitPrice = $sameProduct
                ? (int) $existing['unit_price']
                : (int) $product['selling_price'];
            $productName = $sameProduct
                ? (string) $existing['product_name']
                : (string) $product['name'];

            if ($unitPrice > intdiv(PHP_INT_MAX, $quantity)) {
                $this->failValidation($rawData, [
                    'items' => ['Le montant de cette ligne est trop élevé.'],
                ]);
            }

            $normalized[] = [
                'product_id' => $productId,
                'product_name' => $productName,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
            ];
        }

        if ($normalized === []) {
            $this->failValidation($rawData, [
                'items' => ['Ajoute au moins une ligne de commande.'],
            ]);
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $rawData
     * @param array<int, array{product_id: int, product_name: string, quantity: int, unit_price: int}> $items
     * @throws ValidationException
     */
    private function calculateTotal(array $rawData, array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $subtotal = $item['quantity'] * $item['unit_price'];
            if ($total > PHP_INT_MAX - $subtotal) {
                $this->failValidation($rawData, [
                    'items' => ['Le montant total de la commande est trop élevé.'],
                ]);
            }
            $total += $subtotal;
        }

        return $total;
    }

    /**
     * @param array<string, mixed> $items
     */
    private function insertItems(int $orderId, array $items): void
    {
        foreach ($items as $item) {
            $this->orderItemModel->reset();
            $this->orderItemModel->copyFrom([
                'order_id' => $orderId,
                'product_id' => $item['product_id'],
                'product_name' => $item['product_name'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
            ])->insert();
        }
    }

    /**
     * @param array<int, array{product_id: int, product_name: string, quantity: int, unit_price: int}> $items
     */
    private function replaceItems(int $orderId, array $items): void
    {
        $this->orderItemModel->reset();
        $this->orderItemModel->eq('order_id', $orderId)->deleteAll();
        $this->insertItems($orderId, $items);
    }

    /**
     * @param array<string, mixed> $rawData
     * @param mixed $value
     * @param string $field
     * @param string $message
     * @throws ValidationException
     */
    private function positiveIntegerOrFail(
        array $rawData,
        $value,
        string $field,
        string $message
    ): int {
        if (!is_scalar($value) || $value === '') {
            $this->failValidation($rawData, [$field => [$message]]);
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer <= 0) {
            $this->failValidation($rawData, [$field => [$message]]);
        }

        return $integer;
    }

    /**
     * @param array<string, mixed> $rawData
     * @param array<string, list<string>> $errors
     * @throws ValidationException
     */
    private function failValidation(array $rawData, array $errors): never
    {
        $this->flash?->setErrors($errors);
        $this->flash?->setOld($rawData);
        $this->flash?->error('Veuillez corriger les erreurs du formulaire.');

        throw new ValidationException($errors);
    }
}
