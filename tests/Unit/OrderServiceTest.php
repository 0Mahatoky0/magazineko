<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Category;
use App\Model\Customer;
use App\Model\Product;
use App\Service\CustomerService;
use App\Service\ListService;
use App\Service\OrderService;
use App\Service\ProductService;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

class OrderServiceTest extends TestCase
{
    private PDO $db;
    private OrderService $service;

    protected function setUp(): void
    {
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->createReferenceTables();

        $migration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261208110000_create_sales_orders.sql'
        );
        self::assertNotFalse($migration);
        $this->db->exec($migration);
        $historyMigration = file_get_contents(
            dirname(__DIR__, 2) . '/migrations/20261209180600_create_order_status_history.sql'
        );
        self::assertNotFalse($historyMigration);
        $this->db->exec($historyMigration);

        $this->db->exec(
            "INSERT INTO role (id, name) VALUES
                (1, 'USER'),
                (2, 'MANAGER');
             INSERT INTO user (id, username, role_id) VALUES
                (1, 'user_one', 1),
                (2, 'user_two', 1),
                (3, 'manager', 2);
             INSERT INTO customer (id, customer_code, first_name, last_name)
                VALUES (1, 'CLI-00001', 'Aina', 'Rakoto');
             INSERT INTO category (id, name) VALUES (1, 'Papeterie');
             INSERT INTO product (
                id, category_id, sku, name, selling_price, stock_quantity
             ) VALUES
                (1, 1, 'STY-001', 'Stylo bleu', 3500, 20),
                (2, 1, 'CAH-001', 'Cahier', 8000, 12);"
        );

        $listService = new ListService($this->db);
        $customerService = new CustomerService(
            new Customer($this->db),
            $listService
        );
        $productService = new ProductService(
            new Product($this->db),
            new Category($this->db)
        );
        $this->service = new OrderService(
            $this->db,
            $customerService,
            $productService,
            null,
            null,
            $listService
        );
    }

    public function testOrderAndItemsCanBeCreatedUpdatedAndDeletedWithoutStockChanges(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '2', 'unit_price' => '1'],
                ['product_id' => '2', 'quantity' => '1'],
            ],
        ], 1);

        $order = $this->service->getOrderById($orderId, 1);
        self::assertNotNull($order);
        self::assertSame('CMD-000001', $order['order_number']);
        self::assertSame('PENDING', $order['status']);
        self::assertSame('UNPAID', $order['payment_status']);
        self::assertNull($order['payment_method']);
        self::assertCount(1, $order['status_history']);
        self::assertNull($order['status_history'][0]['old_status']);
        self::assertSame('PENDING', $order['status_history'][0]['new_status']);
        self::assertSame(15000, (int) $order['total_amount']);
        self::assertSame(3500, (int) $order['items'][0]['unit_price']);
        self::assertSame(1, count($this->service->getAllOrders(1)));

        $this->service->updateOrder($orderId, 1, [
            'customer_id' => '1',
            'status' => 'CONFIRMED',
            'payment_status' => 'PAID',
            'payment_method' => 'CASH',
            'items' => [
                [
                    'id' => $order['items'][0]['id'],
                    'product_id' => '1',
                    'quantity' => '4',
                ],
                ['product_id' => '2', 'quantity' => '2'],
            ],
        ]);

        $updated = $this->service->getOrderById($orderId, 1);
        self::assertNotNull($updated);
        self::assertSame('CONFIRMED', $updated['status']);
        self::assertSame('PAID', $updated['payment_status']);
        self::assertSame('CASH', $updated['payment_method']);
        self::assertSame(30000, (int) $updated['total_amount']);
        self::assertCount(2, $updated['items']);
        self::assertCount(2, $updated['status_history']);
        self::assertSame('PENDING', $updated['status_history'][1]['old_status']);
        self::assertSame('CONFIRMED', $updated['status_history'][1]['new_status']);

        self::assertSame(20, $this->queryInteger(
            'SELECT stock_quantity FROM product WHERE id = 1'
        ));
        self::assertSame(0, $this->queryInteger('SELECT COUNT(*) FROM stock_movement'));

        self::assertTrue($this->service->deleteOrder($orderId, 1));
        self::assertNull($this->service->getOrderById($orderId, 1));
        self::assertSame(0, $this->queryInteger('SELECT COUNT(*) FROM order_item'));
        self::assertSame(0, $this->queryInteger('SELECT COUNT(*) FROM order_status_history'));
    }

    public function testCreateRejectsOrdersWithoutLines(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->service->createOrder([
            'customer_id' => '1',
            'items' => [],
        ], 1);
    }

    public function testCreationIgnoresSubmittedStatusesAndPaymentMethod(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'status' => 'CONFIRMED',
            'payment_status' => 'PAID',
            'payment_method' => 'CASH',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        $order = $this->service->getOrderById($orderId, 1);
        self::assertNotNull($order);
        self::assertSame('PENDING', $order['status']);
        self::assertSame('UNPAID', $order['payment_status']);
        self::assertNull($order['payment_method']);
        self::assertCount(1, $order['status_history']);
    }

    public function testUserCannotReadAnotherUsersOrderThroughOwnerScopedLookup(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        self::assertNull($this->service->getOrderById($orderId, 2));
    }

    public function testUsersOnlySeeTheirOwnOrdersInTheList(): void
    {
        $firstOrderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);
        $secondOrderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '2', 'quantity' => '1'],
            ],
        ], 2);

        $firstUserOrders = $this->service->getAllOrders(1);
        $secondUserOrders = $this->service->getAllOrders(2);

        self::assertCount(1, $firstUserOrders);
        self::assertSame($firstOrderId, (int) $firstUserOrders[0]['id']);
        self::assertCount(1, $secondUserOrders);
        self::assertSame($secondOrderId, (int) $secondUserOrders[0]['id']);
    }

    public function testSearchOrdersReturnsPagesWithinTheUsersAccessScope(): void
    {
        $firstOrderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);
        $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '2', 'quantity' => '1'],
            ],
        ], 2);

        $userPage = $this->service->searchOrders(1, 'CMD-', 1, 10);
        self::assertSame(1, $userPage['total']);
        self::assertSame($firstOrderId, (int) $userPage['data'][0]['id']);

        $managerFirstPage = $this->service->searchOrders(3, 'CMD-', 1, 1);
        $managerSecondPage = $this->service->searchOrders(3, 'CMD-', 2, 1);
        self::assertSame(2, $managerFirstPage['total']);
        self::assertSame(2, $managerFirstPage['last_page']);
        self::assertSame(1, $managerFirstPage['page']);
        self::assertSame(2, $managerSecondPage['page']);
        self::assertCount(1, $managerFirstPage['data']);
        self::assertCount(1, $managerSecondPage['data']);
    }

    public function testSearchOrdersCombinesStatusDateCategoryAndTextSearchFilters(): void
    {
        $this->db->exec(
            "INSERT INTO category (id, name) VALUES (2, 'Accessoires');
             INSERT INTO product (
                id, category_id, sku, name, selling_price, stock_quantity
             ) VALUES (3, 2, 'ACC-001', 'Trousse', 5000, 8);"
        );

        $matchingOrderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [['product_id' => '3', 'quantity' => '1']],
        ], 1);
        $wrongCategoryOrderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [['product_id' => '1', 'quantity' => '1']],
        ], 1);
        $wrongStatusOrderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [['product_id' => '3', 'quantity' => '1']],
        ], 1);

        $update = $this->db->prepare(
            'UPDATE sales_order SET status = :status, created_at = :created_at WHERE id = :id'
        );
        foreach ([
            [$matchingOrderId, 'CONFIRMED', '2026-12-10 12:00:00'],
            [$wrongCategoryOrderId, 'CONFIRMED', '2026-12-10 12:00:00'],
            [$wrongStatusOrderId, 'CANCELLED', '2026-12-10 12:00:00'],
        ] as [$id, $status, $createdAt]) {
            $update->execute([
                'id' => $id,
                'status' => $status,
                'created_at' => $createdAt,
            ]);
        }

        $result = $this->service->searchOrders(
            3,
            'CMD-',
            1,
            10,
            'created_at',
            'DESC',
            'CONFIRMED',
            '2026-12-10',
            '2026-12-10',
            2
        );

        self::assertSame(1, $result['total']);
        self::assertSame($matchingOrderId, (int) $result['data'][0]['id']);
    }

    public function testManagerCanSeeAllOrders(): void
    {
        $firstOrderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);
        $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '2', 'quantity' => '1'],
            ],
        ], 2);

        self::assertCount(2, $this->service->getAllOrders(3));
        self::assertNotNull($this->service->getOrderById($firstOrderId, 3));
    }

    public function testOrdersCanBeSortedByTotalAmount(): void
    {
        $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);
        $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '2', 'quantity' => '1'],
            ],
        ], 1);

        $orders = $this->service->getAllOrders(1, 'total_amount', 'ASC');

        self::assertSame(3500, (int) $orders[0]['total_amount']);
        self::assertSame(8000, (int) $orders[1]['total_amount']);
    }

    public function testUserCanChangeTheirOwnOrderStatus(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        self::assertTrue($this->service->changeStatus($orderId, 1, 'CONFIRMED'));

        $order = $this->service->getOrderById($orderId, 1);
        self::assertNotNull($order);
        self::assertSame('CONFIRMED', $order['status']);
        self::assertCount(2, $order['status_history']);
        self::assertSame('PENDING', $order['status_history'][1]['old_status']);
        self::assertSame('CONFIRMED', $order['status_history'][1]['new_status']);
        self::assertSame('user_one', $order['status_history'][1]['changed_by_username']);

        self::assertTrue($this->service->changeStatus($orderId, 1, 'CONFIRMED'));
        $unchanged = $this->service->getOrderById($orderId, 1);
        self::assertNotNull($unchanged);
        self::assertCount(2, $unchanged['status_history']);
    }

    public function testUserCannotChangeAnotherUsersOrderStatus(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        try {
            $this->service->changeStatus($orderId, 2, 'CONFIRMED');
            self::fail('Changing another user’s order status should be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commande introuvable.', $exception->getMessage());
        }

        $order = $this->service->getOrderById($orderId, 1);
        self::assertNotNull($order);
        self::assertSame('PENDING', $order['status']);
        self::assertCount(1, $order['status_history']);
    }

    public function testChangeStatusRejectsUnknownStatuses(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        $this->expectException(InvalidArgumentException::class);
        $this->service->changeStatus($orderId, 1, 'UNKNOWN');
    }

    public function testOnlyManagerCanCancelAnotherUsersOrderAndHistoryIsRecorded(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);
        $this->service->changeStatus($orderId, 1, 'CONFIRMED');

        try {
            $this->service->cancelOrder($orderId, 1);
            self::fail('A non-manager must not cancel an order.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(
                'Annulation réservée au gestionnaire.',
                $exception->getMessage()
            );
        }

        self::assertTrue($this->service->cancelOrder($orderId, 3));

        $order = $this->service->getOrderById($orderId, 3);
        self::assertNotNull($order);
        self::assertSame('CANCELLED', $order['status']);
        self::assertSame('CONFIRMED', $order['status_history'][2]['old_status']);
        self::assertSame('CANCELLED', $order['status_history'][2]['new_status']);
        self::assertSame(3, (int) $order['status_history'][2]['user_id']);
        self::assertSame('manager', $order['status_history'][2]['changed_by_username']);
    }

    public function testManagerCannotCancelCompletedOrder(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);
        $this->service->changeStatus($orderId, 1, 'COMPLETED');

        $this->expectException(InvalidArgumentException::class);
        $this->service->cancelOrder($orderId, 3);
    }

    public function testUserCannotChangeTheirOrderToCancelled(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        $this->expectException(InvalidArgumentException::class);
        $this->service->changeStatus($orderId, 1, 'CANCELLED');
    }

    public function testUserCannotUpdateAnotherUsersOrder(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        try {
            $this->service->updateOrder($orderId, 2, [
                'customer_id' => '1',
                'status' => 'CANCELLED',
                'payment_status' => 'UNPAID',
                'payment_method' => '',
                'items' => [
                    ['product_id' => '1', 'quantity' => '1'],
                ],
            ]);
            self::fail('Updating another user’s order should be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commande introuvable.', $exception->getMessage());
        }

        $order = $this->service->getOrderById($orderId, 1);
        self::assertNotNull($order);
        self::assertSame('PENDING', $order['status']);
    }

    public function testUserCannotDeleteAnotherUsersOrder(): void
    {
        $orderId = $this->service->createOrder([
            'customer_id' => '1',
            'items' => [
                ['product_id' => '1', 'quantity' => '1'],
            ],
        ], 1);

        try {
            $this->service->deleteOrder($orderId, 2);
            self::fail('Deleting another user’s order should be rejected.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame('Commande introuvable.', $exception->getMessage());
        }

        self::assertNotNull($this->service->getOrderById($orderId, 1));
    }

    private function createReferenceTables(): void
    {
        $this->db->exec(
            'CREATE TABLE role (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL UNIQUE
             );
             CREATE TABLE user (
                id INTEGER PRIMARY KEY,
                username TEXT NOT NULL,
                role_id INTEGER NOT NULL,
                FOREIGN KEY (role_id) REFERENCES role(id)
             );
             CREATE TABLE customer (
                id INTEGER PRIMARY KEY,
                customer_code TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                delete_at DATE DEFAULT NULL
             );
             CREATE TABLE category (id INTEGER PRIMARY KEY, name TEXT NOT NULL);
             CREATE TABLE product (
                id INTEGER PRIMARY KEY,
                category_id INTEGER NOT NULL,
                sku TEXT NOT NULL,
                name TEXT NOT NULL,
                selling_price INTEGER NOT NULL,
                stock_quantity INTEGER NOT NULL DEFAULT 0,
                FOREIGN KEY (category_id) REFERENCES category(id)
             );
             CREATE TABLE stock_movement (
                id INTEGER PRIMARY KEY,
                order_id INTEGER,
                FOREIGN KEY (order_id) REFERENCES sales_order(id)
             );'
        );
    }

    private function queryInteger(string $sql): int
    {
        $statement = $this->db->query($sql);
        if ($statement === false) {
            self::fail('Database query failed.');
        }

        return (int) $statement->fetchColumn();
    }
}
