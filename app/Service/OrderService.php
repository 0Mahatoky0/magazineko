<?php

declare(strict_types=1);

namespace App\Service;

use App\Model\Order;
use App\Model\OrderItem;
use App\Model\OrderStatusHistory;
use App\Model\User;
use InvalidArgumentException;
use PDO;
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

    private PDO $db;
    private Order $orderModel;
    private OrderItem $orderItemModel;
    private OrderStatusHistory $orderStatusHistoryModel;
    private CustomerService $customerService;
    private ProductService $productService;

    public function __construct(
        PDO $db,
        CustomerService $customerService,
        ProductService $productService
    ) {
        $this->db = $db;
        $this->orderModel = new Order($db);
        $this->orderItemModel = new OrderItem($db);
        $this->orderStatusHistoryModel = new OrderStatusHistory($db);
        $this->customerService = $customerService;
        $this->productService = $productService;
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
        string $direction = 'DESC'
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

        if (!in_array($orderBy, self::SORTABLE_COLUMNS, true)) {
            $orderBy = 'created_at';
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }

        $ownerId = $this->isManager($userId) ? null : $userId;
        $total = $this->countOrders($ownerId, $term);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        $orders = [];
        foreach (
            $this->orderModel->findAllWithDetails(
                $ownerId,
                $orderBy,
                $direction,
                $perPage,
                ($page - 1) * $perPage,
                $term
            ) as $order
        ) {
            $orders[] = $order->getData();
        }

        return [
            'data' => $orders,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
        ];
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
     */
    public function createOrder(array $data, int $userId): int
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('Utilisateur invalide.');
        }

        $user = new User($this->db);
        $user->find($userId);
        if (!$user->isHydrated()) {
            throw new InvalidArgumentException('Utilisateur introuvable.');
        }

        $header = $this->validateHeader($data, true);
        $items = $this->normalizeItems($data['items'] ?? null, []);
        $total = $this->calculateTotal($items);

        $this->orderModel->reset();

        return (int) $this->orderModel->transaction(function () use (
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

            $orderId = (int) $this->orderModel->id;
            $this->orderModel->updateAttribute(
                'order_number',
                sprintf('CMD-%06d', $orderId)
            );
            $this->recordStatusHistory($orderId, null, $header['status'], $userId);
            $this->insertItems($orderId, $items);

            return $orderId;
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateOrder(int $id, int $userId, array $data): bool
    {
        $order = $this->findOrderForUser($id, $userId);
        if (!$order) {
            throw new InvalidArgumentException('Commande introuvable.');
        }

        $existingItems = $this->orderItemModel->findForOrder($id);
        $header = $this->validateHeader($data);
        $items = $this->normalizeItems($data['items'] ?? null, $existingItems);
        $total = $this->calculateTotal($items);
        $previousStatus = (string) $order->status;

        return (bool) $order->transaction(function () use (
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
    }

    public function deleteOrder(int $id, int $userId): bool
    {
        $order = $this->findOrderForUser($id, $userId);
        if (!$order) {
            throw new InvalidArgumentException('Commande introuvable.');
        }

        return $order->delete();
    }

    public function changeStatus(int $id, int $userId, string $status): bool
    {
        if ($status === 'CANCELLED') {
            throw new InvalidArgumentException(
                'Seul un gestionnaire peut annuler une commande.'
            );
        }
        if (!array_key_exists($status, self::USER_STATUSES)) {
            throw new InvalidArgumentException('Sélectionne un statut de commande valide.');
        }

        $order = $this->findOrderForUser($id, $userId);
        if (!$order) {
            throw new InvalidArgumentException('Commande introuvable.');
        }

        $previousStatus = (string) $order->status;
        if ($previousStatus === $status) {
            return true;
        }

        return (bool) $order->transaction(function () use (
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
    }

    public function cancelOrder(int $id, int $managerId): bool
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Identifiant de commande invalide.');
        }
        if (!$this->isManager($managerId)) {
            throw new InvalidArgumentException('Annulation réservée au gestionnaire.');
        }

        $order = $this->orderModel->findWithDetails($id);
        if (!$order) {
            throw new InvalidArgumentException('Commande introuvable.');
        }

        $previousStatus = (string) $order->status;
        if (!in_array($previousStatus, ['PENDING', 'CONFIRMED'], true)) {
            throw new InvalidArgumentException(
                'Seules les commandes en attente ou confirmées peuvent être annulées.'
            );
        }

        return (bool) $order->transaction(function () use (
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

    private function countOrders(?int $ownerId, string $term): int
    {
        $sql = 'SELECT COUNT(*)
                FROM sales_order
                INNER JOIN customer ON customer.id = sales_order.customer_id
                INNER JOIN `user` AS app_user ON app_user.id = sales_order.user_id';
        $conditions = [];
        $parameters = [];
        if ($ownerId !== null) {
            $conditions[] = 'sales_order.user_id = :user_id';
            $parameters['user_id'] = $ownerId;
        }
        if ($term !== '') {
            $conditions[] = '(
                sales_order.order_number LIKE :search_order
                OR customer.customer_code LIKE :search_code
                OR customer.first_name LIKE :search_first_name
                OR customer.last_name LIKE :search_last_name
                OR app_user.username LIKE :search_username
                OR sales_order.status LIKE :search_status
                OR sales_order.payment_status LIKE :search_payment_status
            )';
            $searchTerm = '%' . $term . '%';
            $parameters['search_order'] = $searchTerm;
            $parameters['search_code'] = $searchTerm;
            $parameters['search_first_name'] = $searchTerm;
            $parameters['search_last_name'] = $searchTerm;
            $parameters['search_username'] = $searchTerm;
            $parameters['search_status'] = $searchTerm;
            $parameters['search_payment_status'] = $searchTerm;
        }
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $statement = $this->db->prepare($sql);
        if ($statement === false) {
            throw new RuntimeException('Impossible de compter les commandes.');
        }

        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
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
     */
    private function validateHeader(array $data, bool $isCreating = false): array
    {
        $customerId = $this->positiveInteger(
            $data['customer_id'] ?? null,
            'Sélectionne un client valide.'
        );

        if (!$this->customerService->getCustomerById($customerId)) {
            throw new InvalidArgumentException('Le client sélectionné est introuvable.');
        }

        $status = 'PENDING';
        if (!$isCreating) {
            $status = $data['status'] ?? '';
            if ($status === 'CANCELLED') {
                throw new InvalidArgumentException(
                    'Seul un gestionnaire peut annuler une commande.'
                );
            }
            if (!is_string($status) || !array_key_exists($status, self::USER_STATUSES)) {
                throw new InvalidArgumentException('Sélectionne un statut de commande valide.');
            }
        }

        $paymentStatus = 'UNPAID';
        if (!$isCreating) {
            $paymentStatus = $data['payment_status'] ?? '';
            if (
                !is_string($paymentStatus)
                || !array_key_exists($paymentStatus, self::PAYMENT_STATUSES)
            ) {
                throw new InvalidArgumentException('Sélectionne un statut de paiement valide.');
            }
        }

        $paymentMethod = $isCreating ? '' : ($data['payment_method'] ?? '');
        if (!is_string($paymentMethod)) {
            throw new InvalidArgumentException('Sélectionne un mode de paiement valide.');
        }

        if ($paymentStatus === 'PAID') {
            if (!array_key_exists($paymentMethod, self::PAYMENT_METHODS)) {
                throw new InvalidArgumentException(
                    'Un mode de paiement est obligatoire pour une commande payée.'
                );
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
     * @param mixed $submittedItems
     * @param array<int, OrderItem> $existingItems
     * @return array<int, array{product_id: int, product_name: string, quantity: int, unit_price: int}>
     */
    private function normalizeItems($submittedItems, array $existingItems): array
    {
        if (!is_array($submittedItems)) {
            throw new InvalidArgumentException('Ajoute au moins une ligne de commande.');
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
                throw new InvalidArgumentException('Une ligne de commande est invalide.');
            }

            $productValue = $line['product_id'] ?? '';
            $itemIdValue = $line['id'] ?? '';

            if ($productValue === '' && $itemIdValue === '') {
                continue;
            }

            $productId = $this->positiveInteger(
                $productValue,
                'Sélectionne un produit valide pour chaque ligne.'
            );
            $quantity = $this->positiveInteger(
                $line['quantity'] ?? null,
                'La quantité doit être un entier supérieur à zéro.'
            );

            $existing = null;
            if ($itemIdValue !== '') {
                $itemId = $this->positiveInteger(
                    $itemIdValue,
                    'Une ligne de commande est invalide.'
                );
                if (!isset($existingById[$itemId]) || isset($usedItemIds[$itemId])) {
                    throw new InvalidArgumentException('Une ligne ne correspond pas à cette commande.');
                }

                $usedItemIds[$itemId] = true;
                $existing = $existingById[$itemId];
            }

            if (isset($usedProductIds[$productId])) {
                throw new InvalidArgumentException(
                    'Un même produit ne peut apparaître qu’une fois dans une commande.'
                );
            }
            $usedProductIds[$productId] = true;

            $product = $this->productService->getProductById($productId);
            if (!$product) {
                throw new InvalidArgumentException('Un produit sélectionné est introuvable.');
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
                throw new InvalidArgumentException('Le montant de cette ligne est trop élevé.');
            }

            $normalized[] = [
                'product_id' => $productId,
                'product_name' => $productName,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
            ];
        }

        if ($normalized === []) {
            throw new InvalidArgumentException('Ajoute au moins une ligne de commande.');
        }

        return $normalized;
    }

    /**
     * @param array<int, array{product_id: int, product_name: string, quantity: int, unit_price: int}> $items
     */
    private function calculateTotal(array $items): int
    {
        $total = 0;
        foreach ($items as $item) {
            $subtotal = $item['quantity'] * $item['unit_price'];
            if ($total > PHP_INT_MAX - $subtotal) {
                throw new InvalidArgumentException('Le montant total de la commande est trop élevé.');
            }
            $total += $subtotal;
        }

        return $total;
    }

    /**
     * @param array<int, array{product_id: int, product_name: string, quantity: int, unit_price: int}> $items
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
     * @param mixed $value
     */
    private function positiveInteger($value, string $message): int
    {
        if (!is_scalar($value) || $value === '') {
            throw new InvalidArgumentException($message);
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if ($integer === false || $integer <= 0) {
            throw new InvalidArgumentException($message);
        }

        return $integer;
    }
}
