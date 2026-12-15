<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\CustomerController;
use App\Service\Csrf;
use App\Service\Flash;
use Flight;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CustomerControllerTest extends TestCase
{
    private SimplePdo $db;

    protected function setUp(): void
    {
        Flight::register('session', Session::class, [[
            'start_session' => false,
            'test_mode' => true,
        ]]);

        $this->db = new SimplePdo('sqlite::memory:');
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->exec(
            "CREATE TABLE role (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL UNIQUE
            );
            CREATE TABLE customer (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_code TEXT NOT NULL UNIQUE,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                phone TEXT,
                email TEXT,
                address TEXT,
                created_at TEXT DEFAULT (datetime('now')),
                updated_at TEXT DEFAULT (datetime('now')),
                delete_at DATE DEFAULT NULL
            );
            CREATE TABLE sales_order (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                FOREIGN KEY (customer_id) REFERENCES customer(id) ON DELETE RESTRICT
            );
            INSERT INTO role (id, name) VALUES (1, 'ADMIN'), (2, 'MANAGER'), (3, 'USER');
            INSERT INTO customer (id, customer_code, first_name, last_name)
            VALUES (1, 'CLI-00001', 'Aina', 'Rakoto'),
                   (2, 'CLI-00002', 'Bera', 'Rabe');
            INSERT INTO sales_order (id, customer_id) VALUES (1, 1);"
        );
    }

    protected function tearDown(): void
    {
        Flight::unregister('session');
    }

    public function testNormalDeletePerformsSoftDeleteEvenForAdmin(): void
    {
        $token = Csrf::token();
        $app = $this->createApp([], ['csrf_token' => $token]);
        $app->expects($this->once())->method('redirect')->with('/customers');

        $controller = new CustomerController(
            $app,
            $this->db,
            $this->createSession(1),
            $this->createFlash()
        );
        $controller->delete(2);

        $statement = $this->db->query('SELECT delete_at FROM customer WHERE id = 2');
        self::assertNotFalse($statement);
        $row = $statement->fetch();
        self::assertIsArray($row);
        self::assertNotNull($row['delete_at']);
    }

    public function testForceDeleteIsForbiddenForNonAdmin(): void
    {
        $token = Csrf::token();
        $app = $this->createApp([], ['csrf_token' => $token]);
        $app->expects($this->once())
            ->method('halt')
            ->with(403, 'Accès interdit : permissions insuffisantes.');
        $app->expects($this->never())->method('redirect');

        $controller = new CustomerController(
            $app,
            $this->db,
            $this->createSession(3),
            $this->createFlash()
        );
        $controller->forceDelete(2);

        self::assertSame(1, $this->countCustomer(2));
    }

    public function testTrashAndRestoreAreForbiddenForNonAdmin(): void
    {
        $app = $this->createApp();
        $app->expects($this->exactly(2))
            ->method('halt')
            ->with(403, 'Accès interdit : permissions insuffisantes.');

        $controller = new CustomerController(
            $app,
            $this->db,
            $this->createSession(2),
            $this->createFlash()
        );
        $controller->trash();
        $controller->restore(2);
    }

    public function testForceDeleteDeletesUnlinkedCustomerForAdminAndBlocksLinkedCustomer(): void
    {
        $token1 = Csrf::token();
        $app = $this->createApp([], [
            'csrf_token' => $token1,
            'redirect_to' => '/customers/trash',
        ]);
        $app->expects($this->once())->method('redirect')->with('/customers/trash');

        $controller = new CustomerController(
            $app,
            $this->db,
            $this->createSession(1),
            $this->createFlash()
        );
        $controller->forceDelete(2);

        self::assertSame(0, $this->countCustomer(2));

        // Client 1 est lié à une commande : la suppression définitive est bloquée.
        $token2 = Csrf::token();
        $flash = $this->createFlash();
        $flash->expects($this->once())
            ->method('error')
            ->with($this->stringContains('associé à une ou plusieurs commandes'));

        $app2 = $this->createApp([], [
            'csrf_token' => $token2,
            'redirect_to' => '/customers',
        ]);
        $app2->expects($this->once())->method('redirect')->with('/customers');

        $controller2 = new CustomerController(
            $app2,
            $this->db,
            $this->createSession(1),
            $flash
        );
        $controller2->forceDelete(1);

        self::assertSame(1, $this->countCustomer(1));
    }

    private function countCustomer(int $id): int
    {
        $statement = $this->db->query('SELECT COUNT(*) FROM customer WHERE id = ' . $id);
        self::assertNotFalse($statement);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $data
     * @return Engine&MockObject
     */
    private function createApp(array $query = [], array $data = []): Engine
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'render', 'redirect', 'halt'])
            ->getMock();
        $app->method('request')->willReturn((object) [
            'query' => $query,
            'data' => $data,
        ]);

        return $app;
    }

    private function createSession(int $roleId): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $session->method('get')->willReturnCallback(
            static fn (string $key): mixed => $key === 'role_id' ? $roleId : null
        );

        return $session;
    }

    /**
     * @return Flash&MockObject
     */
    private function createFlash(): Flash
    {
        return $this->getMockBuilder(Flash::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['success', 'error', 'setErrors', 'setOld'])
            ->getMock();
    }
}
