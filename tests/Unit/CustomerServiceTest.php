<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\Customer;
use App\Service\CustomerService;
use App\Service\ListService;
use PDO;
use PHPUnit\Framework\TestCase;

class CustomerServiceTest extends TestCase
{
    public function testSearchCustomersReturnsPagedMatches(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec(
            'CREATE TABLE customer (
                id INTEGER PRIMARY KEY,
                customer_code TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                phone TEXT,
                email TEXT,
                address TEXT
            )'
        );

        $insert = $db->prepare(
            'INSERT INTO customer (
                customer_code, first_name, last_name, phone, email, address
            ) VALUES (
                :customer_code, :first_name, :last_name, :phone, :email, :address
            )'
        );

        foreach ([
            ['CLI-00001', 'Mada', 'Andry'],
            ['CLI-00002', 'Mada', 'Rabe'],
            ['CLI-00003', 'Jean', 'Zafy'],
        ] as $customer) {
            $insert->execute([
                'customer_code' => $customer[0],
                'first_name' => $customer[1],
                'last_name' => $customer[2],
                'phone' => null,
                'email' => null,
                'address' => null,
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
        $db = new PDO('sqlite::memory:');
        $db->exec(
            'CREATE TABLE customer (
                id INTEGER PRIMARY KEY,
                customer_code TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                phone TEXT,
                email TEXT,
                address TEXT
            )'
        );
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
        $db = new PDO('sqlite::memory:');
        $db->exec(
            'CREATE TABLE customer (
                id INTEGER PRIMARY KEY,
                customer_code TEXT NOT NULL,
                first_name TEXT NOT NULL,
                last_name TEXT NOT NULL,
                phone TEXT,
                email TEXT,
                address TEXT
            )'
        );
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
}
