<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Customer;
use App\Service\CustomerService;
use App\Service\ListService;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\TestCase;

class CustomerServiceTest extends TestCase
{
    public function testSearchCustomersReturnsPagedMatchesAndIgnoresDeleted(): void
    {
        $db = $this->createCustomerDatabase();

        $insert = $db->prepare(
            'INSERT INTO customer (
                customer_code, first_name, last_name, phone, email, address, delete_at
            ) VALUES (
                :customer_code, :first_name, :last_name, :phone, :email, :address, :delete_at
            )'
        );

        foreach ([
            ['CLI-00001', 'Mada', 'Andry', null],
            ['CLI-00002', 'Mada', 'Rabe', null],
            ['CLI-00003', 'Mada', 'Supprime', '2026-12-15 09:00:00'],
            ['CLI-00004', 'Jean', 'Zafy', null],
        ] as $customer) {
            $insert->execute([
                'customer_code' => $customer[0],
                'first_name' => $customer[1],
                'last_name' => $customer[2],
                'phone' => null,
                'email' => null,
                'address' => null,
                'delete_at' => $customer[3],
            ]);
        }

        $service = new CustomerService(
            new Customer($db),
            new ListService($db)
        );

        $result = $service->searchCustomers('Mada', 2, 1);

        $this->assertSame(2, $result['total']);
        $this->assertSame(2, $result['page']);
        $this->assertSame(1, $result['per_page']);
        $this->assertSame(2, $result['last_page']);
        $this->assertSame('Rabe', $result['data'][0]['last_name']);
    }

    public function testSearchCustomersCanSortBySelectedColumnAndDirection(): void
    {
        $db = $this->createCustomerDatabase();
        $db->exec(
            "INSERT INTO customer (customer_code, first_name, last_name)
             VALUES ('CLI-00001', 'Mada', 'Andry'),
                    ('CLI-00002', 'Jean', 'Zafy'),
                    ('CLI-00003', 'Lova', 'Rabe')"
        );

        $service = new CustomerService(
            new Customer($db),
            new ListService($db)
        );

        $result = $service->searchCustomers('', 1, 10, 'first_name', 'DESC');

        $this->assertSame('Mada', $result['data'][0]['first_name']);
        $this->assertSame('Lova', $result['data'][1]['first_name']);
        $this->assertSame('Jean', $result['data'][2]['first_name']);
    }

    public function testSearchCustomersFallsBackForNonSortableColumn(): void
    {
        $db = $this->createCustomerDatabase();
        $db->exec(
            "INSERT INTO customer (customer_code, first_name, last_name)
             VALUES ('CLI-00001', 'Mada', 'Zafy'),
                    ('CLI-00002', 'Jean', 'Andry')"
        );

        $service = new CustomerService(
            new Customer($db),
            new ListService($db)
        );

        $result = $service->searchCustomers('', 1, 10, 'id');

        $this->assertSame('Andry', $result['data'][0]['last_name']);
    }

    public function testSoftDeleteMarksDeleteAtHidesFromListsAndAllowsRestore(): void
    {
        $db = $this->createCustomerDatabase(true);
        $db->exec(
            "INSERT INTO customer (id, customer_code, first_name, last_name, email)
             VALUES (1, 'CLI-00001', 'Aina', 'Rakoto', 'aina@example.test'),
                    (2, 'CLI-00002', 'Bera', 'Rabe', 'bera@example.test');
             INSERT INTO sales_order (id, customer_id) VALUES (10, 1);"
        );

        $service = new CustomerService(
            new Customer($db),
            new ListService($db),
            $db
        );

        // Suppression logique autorisée même si le client a des commandes liées.
        self::assertTrue($service->deleteCustomer(1));

        self::assertNull($service->getCustomerById(1));
        self::assertNotNull($service->getCustomerById(1, true));
        self::assertCount(1, $service->getAllCustomers());

        $activeSearch = $service->searchCustomers('', 1, 10);
        self::assertSame(1, $activeSearch['total']);
        self::assertSame('CLI-00002', $activeSearch['data'][0]['customer_code']);

        $trashSearch = $service->searchDeletedCustomers('', 1, 10);
        self::assertSame(1, $trashSearch['total']);
        self::assertSame('CLI-00001', $trashSearch['data'][0]['customer_code']);

        // Le code généré ne réutilise pas un code d'un client supprimé logiquement.
        $newId = $service->createCustomer([
            'first_name' => 'Celine',
            'last_name' => 'Rasoa',
            'phone' => '',
            'email' => 'celine@example.test',
            'address' => '',
        ]);
        $created = $service->getCustomerById($newId);
        self::assertNotNull($created);
        self::assertSame('CLI-00003', $created['customer_code']);

        // Restauration.
        self::assertTrue($service->restoreCustomer(1));
        self::assertNotNull($service->getCustomerById(1));
        self::assertSame(0, $service->searchDeletedCustomers('', 1, 10)['total']);
    }

    public function testDeleteDefinitiveBlocksWhenOrdersExistAndDeletesWhenUnlinked(): void
    {
        $db = $this->createCustomerDatabase(true);
        $db->exec(
            "INSERT INTO customer (id, customer_code, first_name, last_name, delete_at)
             VALUES (1, 'CLI-00001', 'Aina', 'Rakoto', '2026-12-15 09:00:00'),
                    (2, 'CLI-00002', 'Bera', 'Rabe', '2026-12-15 09:00:00');
             INSERT INTO sales_order (id, customer_id) VALUES (10, 1);"
        );

        $service = new CustomerService(
            new Customer($db),
            new ListService($db),
            $db
        );

        try {
            $service->deleteDefinitive(1);
            self::fail('La suppression définitive doit être bloquée si des commandes existent.');
        } catch (InvalidArgumentException $e) {
            self::assertStringContainsString('associé à une ou plusieurs commandes', $e->getMessage());
        }

        // Le client lié existe toujours en base.
        self::assertNotNull($service->getCustomerById(1, true));

        // Le client sans commande peut être supprimé définitivement même depuis la corbeille.
        self::assertTrue($service->deleteDefinitive(2));
        self::assertNull($service->getCustomerById(2, true));
    }

    private function createCustomerDatabase(bool $withOrdersTable = false): PDO
    {
        $db = new PDO('sqlite::memory:');
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA foreign_keys = ON');
        $db->exec(
            'CREATE TABLE customer (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_code TEXT NOT NULL UNIQUE,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                phone TEXT,
                email TEXT,
                address TEXT,
                created_at TEXT DEFAULT (datetime(\'now\')),
                updated_at TEXT DEFAULT (datetime(\'now\')),
                delete_at DATE DEFAULT NULL
            )'
        );

        if ($withOrdersTable) {
            $db->exec(
                'CREATE TABLE sales_order (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    customer_id INTEGER NOT NULL,
                    FOREIGN KEY (customer_id) REFERENCES customer(id) ON DELETE RESTRICT
                )'
            );
        }

        return $db;
    }
}
