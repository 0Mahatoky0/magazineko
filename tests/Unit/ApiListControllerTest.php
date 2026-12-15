<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\Api\CustomerControllerApi;
use App\Controller\Api\CategoryControllerApi;
use App\Controller\Api\OrderControllerApi;
use App\Controller\Api\ProductControllerApi;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ApiListControllerTest extends TestCase
{
    public function testCustomerListReturnsSearchResultsAndPagination(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec(
            'CREATE TABLE customer (
                id INTEGER PRIMARY KEY,
                customer_code TEXT,
                first_name TEXT,
                last_name TEXT,
                phone TEXT,
                email TEXT,
                address TEXT,
                delete_at DATE DEFAULT NULL
            )'
        );
        $db->exec(
            "INSERT INTO customer (customer_code, first_name, last_name, delete_at)
             VALUES ('CLI-00001', 'Alice', 'Rabe', NULL),
                    ('CLI-00002', 'Alain', 'Rasoanaivo', NULL),
                    ('CLI-00003', 'Bera', 'Andry', NULL),
                    ('CLI-00004', 'Albert', 'Supprime', '2026-12-15 08:00:00')"
        );

        $app = $this->createApp([
            'search' => 'Al',
            'page' => '1',
            'per_page' => '1',
        ]);
        $app->expects($this->once())
            ->method('json')
            ->with($this->callback(static function (array $result): bool {
                return $result['total'] === 2
                    && $result['page'] === 1
                    && $result['per_page'] === 1
                    && $result['data'][0]['first_name'] === 'Alice';
            }));

        $controller = new CustomerControllerApi($app, $db);
        $controller->index();
    }

    public function testOrderListOnlyReturnsOrdersOwnedByTheCurrentUser(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec(
            "CREATE TABLE role (id INTEGER PRIMARY KEY, name TEXT NOT NULL);
             CREATE TABLE user (
                 id INTEGER PRIMARY KEY,
                 role_id INTEGER NOT NULL,
                 username TEXT NOT NULL
             );
             CREATE TABLE customer (
                 id INTEGER PRIMARY KEY,
                 customer_code TEXT NOT NULL,
                 first_name TEXT NOT NULL,
                 last_name TEXT NOT NULL
             );
             CREATE TABLE sales_order (
                 id INTEGER PRIMARY KEY,
                 order_number TEXT NOT NULL,
                 customer_id INTEGER NOT NULL,
                 user_id INTEGER NOT NULL,
                 status TEXT NOT NULL,
                 payment_status TEXT NOT NULL,
                 payment_method TEXT,
                 total_amount INTEGER NOT NULL,
                 created_at TEXT NOT NULL,
                 updated_at TEXT NOT NULL
             );
             INSERT INTO role (id, name) VALUES (1, 'USER');
             INSERT INTO user (id, role_id, username) VALUES
                 (1, 1, 'alice'),
                 (2, 1, 'bob');
             INSERT INTO customer (id, customer_code, first_name, last_name)
                 VALUES (1, 'CLI-00001', 'Client', 'Test');
             INSERT INTO sales_order (
                 id, order_number, customer_id, user_id, status,
                 payment_status, total_amount, created_at, updated_at
             ) VALUES
                 (1, 'CMD-000001', 1, 1, 'PENDING', 'UNPAID', 100, '2026-01-01', '2026-01-01'),
                 (2, 'CMD-000002', 1, 2, 'PENDING', 'UNPAID', 200, '2026-01-02', '2026-01-02')"
        );

        $app = $this->createApp([]);
        $app->expects($this->once())
            ->method('json')
            ->with($this->callback(static function (array $result): bool {
                return count($result['data']) === 1
                    && $result['data'][0]['order_number'] === 'CMD-000001';
            }));

        $controller = new OrderControllerApi($app, $db, $this->createSession(1));
        $controller->index();
    }

    public function testCategoryListReturnsPaginatedResults(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec(
            'CREATE TABLE category (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                description TEXT,
                created_at TEXT
            );
            INSERT INTO category (name, description) VALUES
                ("Papeterie", "Fournitures"),
                ("Bureau", "Accessoires")'
        );

        $app = $this->createApp(['per_page' => '1']);
        $app->expects($this->once())
            ->method('json')
            ->with($this->callback(static function (array $result): bool {
                return $result['total'] === 2
                    && $result['per_page'] === 1
                    && count($result['data']) === 1;
            }));

        (new CategoryControllerApi($app, $db))->index();
    }

    public function testProductListReturnsMatchingResults(): void
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec(
            'CREATE TABLE category (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL
            );
            CREATE TABLE product (
                id INTEGER PRIMARY KEY,
                category_id INTEGER NOT NULL,
                sku TEXT NOT NULL,
                name TEXT NOT NULL,
                description TEXT,
                purchase_price INTEGER NOT NULL,
                selling_price INTEGER NOT NULL,
                stock_quantity INTEGER NOT NULL,
                stock_alert_threshold INTEGER NOT NULL,
                is_active INTEGER NOT NULL
            );
            INSERT INTO category (id, name) VALUES (1, "Papeterie");
            INSERT INTO product (
                category_id, sku, name, description, purchase_price, selling_price,
                stock_quantity, stock_alert_threshold, is_active
            ) VALUES (1, "SKU-1", "Cahier", "Papier", 100, 150, 5, 1, 1)'
        );

        $app = $this->createApp(['search' => 'Cahier']);
        $app->expects($this->once())
            ->method('json')
            ->with($this->callback(static function (array $result): bool {
                return $result['total'] === 1
                    && $result['data'][0]['sku'] === 'SKU-1'
                    && $result['data'][0]['category_name'] === 'Papeterie';
            }));

        (new ProductControllerApi($app, $db))->index();
    }

    /**
     * @param array<string, string> $query
     * @return Engine&MockObject
     */
    private function createApp(array $query): Engine
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'json'])
            ->getMock();
        $app->method('request')->willReturn((object) ['query' => $query]);

        return $app;
    }

    private function createSession(int $userId): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $session->method('get')->with('user_id')->willReturn($userId);

        return $session;
    }
}
